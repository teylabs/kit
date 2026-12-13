<?php

namespace Tey\Kit\Features\Mcp;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Contracts\Auth\StatefulGuard;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Contracts\Http\Kernel as KernelContract;
use Illuminate\Foundation\Exceptions\Handler;
use Illuminate\Foundation\Http\Kernel as HttpKernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Laravel\Passport\Bridge\ClientRepository as BridgeClientRepository;
use Laravel\Passport\Events\AccessTokenCreated;
use Laravel\Passport\Events\AccessTokenRevoked;
use Laravel\Passport\Http\Controllers\AuthorizationController;
use Laravel\Passport\Passport;
use RuntimeException;
use Tey\Kit\Features\Core\Contributes;
use Tey\Kit\Features\Core\Registry;
use Tey\Kit\Features\Mcp\Bridge\LoopbackClientRepository;
use Tey\Kit\Features\Mcp\Console\ClientsCommand;
use Tey\Kit\Features\Mcp\Http\AuthorizationView;
use Tey\Kit\Features\Mcp\Http\KitAuthorizationController;
use Tey\Kit\Features\Mcp\Http\Middleware\AdvertiseScope;
use Tey\Kit\Features\Mcp\Listeners\RebindConnection;
use Tey\Kit\Features\Mcp\Operations\WorkspaceConnection;
use Tey\Kit\Features\Mcp\Runs\ReadRun;

final class McpProvider extends ServiceProvider implements Contributes
{
    public const string REGISTRATION_LIMITER = 'kit-mcp-register';

    public static function contribute(Registry $registry, array $features, array $routes): void
    {
        $registry->routes(__DIR__.'/routes/connections.php', 'web', $routes)
            ->routes(__DIR__.'/routes/mcp.php', null, $routes)
            ->scopes(['mcp:use' => 'Act as you in the workspaces you approve, with what your role there allows', WorkspaceConnection::ACTS_AS_ME => 'Act as you in the workspaces you approve'])
            // Revoking another member's connection: owners and admins by default, its own permission so it stays apart from settings.write.
            // Gated on workspace.settings, which mcp declares itself: a host without the settings feature still lets owners and admins manage connections.
            ->abilities([WorkspaceConnection::MANAGE => 'workspace.settings'])
            ->capabilities(['workspace.settings'])
            ->permission('workspace.connections.manage', ['owner', 'admin'], null, [WorkspaceConnection::MANAGE])
            ->connectionGuard(WorkspaceConnection::guard(...))
            ->capabilityToolCheck(Capability::check(...))
            // runs_read, for queued tools' runs: Registry::mcpTools() (so the server, calls, consent and an app's index) has it only while a queued tool is served.
            ->tools([ReadRun::class, \Tey\Kit\Features\Mcp\Tools\ListWorkspaces::class])
            ->mcpResourceCheck(Capability::checkResource(...), fn (array $descriptor): DescriptorResource => new DescriptorResource($descriptor))
            ->explicitGrantsUsing(fn (string $tool): ?array => ($capability = Capability::of($tool)) !== null && $capability->explicit() && $capability->scope !== null ? ['scope' => $capability->scope, 'explains' => (string) $capability->explains] : null)
            ->errors(['connection_denied' => 403, 'connection_intent_conflict' => 409, 'connection_revoked' => 409, 'connection_active' => 409, 'confirmation_invalid' => 409, 'scope_required' => 403]);
        // The AI assistants page is hidden until the MCP connection rework (one address, workspace picked at consent): off by default, so it is neither in the settings nav nor reachable.
        // `kit.mcp.page.section` off: the page stays reachable at its address, linked from wherever the app places it (`kit.mcp.page.parent`), not listed as a settings section.
        if (config('kit.mcp.ui', false) && (bool) config('kit.mcp.page.section', true)) {
            $registry->settingsSection('workspace', 'connections', 'Agent Integration', 'Connect agents like Claude or ChatGPT to this workspace.', 'settings.read', 'Workspace', 20, 'plug', keywords: ['mcp', 'api', 'agent', 'agents', 'token', 'oauth', 'claude', 'chatgpt', 'assistant', 'integration']);
        }
    }

    /**
     * Who runs the OAuth consent: 'kit' (the kit's Authorize page, workspace picked there, the kit's connection row) or 'host' (an app with its own consent page and
     * grants; the kit leaves Passport's authorize and approve as Passport ships them). Any other value is refused rather than guessed.
     */
    public static function consent(): string
    {
        $mode = config('kit.mcp.consent') ?? 'kit';
        if (! in_array($mode, ['kit', 'host'], true)) {
            throw new RuntimeException('kit.mcp.consent must be \'kit\' or \'host\', not '.var_export($mode, true).'.');
        }

        return $mode;
    }

    /**
     * Whether agents may connect to this workspace at all (`kit.mcp.allowed`): null allows every workspace; otherwise a callable or an invokable class-string given the
     * workspace id. Asked on every consent, approval and /mcp request, never cached, so an app's answer (a plan, a switch) takes effect on the next request.
     */
    public static function allowed(int $workspaceId): bool
    {
        $allowed = config('kit.mcp.allowed');
        if ($allowed === null) {
            return true;
        }
        $class = is_string($allowed) && class_exists($allowed);
        if (! $class && ! is_callable($allowed)) {
            throw new RuntimeException('kit.mcp.allowed must be null, a callable or an invokable class-string.');
        }

        // A security gate fails closed: a rule that throws, in its construction or its answer (a lapsed service, a bug), denies, as the workspace-create rule
        // does, rather than a 500. A value that is no rule at all stays a configuration error, above.
        try {
            $rule = $class ? app($allowed) : $allowed;

            return is_callable($rule) && $rule($workspaceId) === true;
        } catch (\Throwable) {
            return false;
        }
    }

    /** Whether assistants may register themselves as OAuth clients (`kit.mcp.registration`, RFC 7591). Off by default: the route does not exist. */
    public static function registration(): bool
    {
        return filter_var(config('kit.mcp.registration', false), FILTER_VALIDATE_BOOL);
    }

    public function register(): void
    {
        // Passport's client bridge with loopback port matching for localhost, so a native client's per-session port passes exact redirect matching (RFC 8252 §7.3).
        $this->app->bind(BridgeClientRepository::class, LoopbackClientRepository::class);
        // Passport's authorize, with the kit's rule for when consent may be skipped (see KitAuthorizationController). A host running its own consent keeps Passport's.
        if (self::consent() === 'kit') {
            $this->app->bind(AuthorizationController::class, KitAuthorizationController::class);
        }
        // One listener instance per request, so the access tokens a refresh revokes are seen by the token it issues next, and never by a later request.
        $this->app->scoped(RebindConnection::class);
        $this->app->when(KitAuthorizationController::class)->needs(StatefulGuard::class)->give(fn () => Auth::guard(config('passport.guard', null)));
    }

    public function boot(): void
    {
        $this->loadViewsFrom(dirname(__DIR__, 3).'/resources/views', 'kit');
        Passport::tokensCan(app(Registry::class)->tokenScopes());
        Passport::tokensExpireIn(now()->addHour());
        if (self::consent() === 'kit') {
            Passport::authorizationView(fn (array $parameters) => app(AuthorizationView::class)($parameters));
        }
        Event::listen(AccessTokenRevoked::class, [RebindConnection::class, 'revoked']);
        Event::listen(AccessTokenCreated::class, RebindConnection::class);
        // Registration is per IP: a registering assistant sends one request per fresh connection, so a burst is a scan, not a person.
        RateLimiter::for(self::REGISTRATION_LIMITER, fn (Request $request) => Limit::perMinute(max(1, (int) config('kit.mcp.registration_per_minute', 10)))->by('kit-mcp-register|'.(string) $request->ip()));
        // The scope an assistant should ask for, added to laravel/mcp's 401 challenge; prepended so it runs outside the middleware that writes the challenge.
        $this->callAfterResolving(KernelContract::class, function (mixed $kernel): void {
            if ($kernel instanceof HttpKernel) {
                $kernel->prependMiddleware(AdvertiseScope::class);
            }
        });
        // A guest on an MCP route gets the 401 that carries the challenge, whatever it accepts: Laravel would send a request not asking for JSON (`Accept: */*`,
        // or none, as Slack sends) to the login page, and the assistant would never see the challenge or its scope. Other routes keep the app's handling.
        $this->callAfterResolving(ExceptionHandler::class, function (mixed $handler): void {
            if ($handler instanceof Handler) {
                $handler->renderable(fn (AuthenticationException $exception, Request $request) => AdvertiseScope::serves($request) ? response()->json(['message' => $exception->getMessage()], 401) : null);
            }
        });
        $this->commands([ClientsCommand::class]);
    }
}
