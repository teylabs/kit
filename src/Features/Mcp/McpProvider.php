<?php

namespace Tey\Kit\Features\Mcp;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Auth\StatefulGuard;
use Illuminate\Contracts\Http\Kernel as KernelContract;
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

    /** The Agent Integration page's own sections (kit.mcp.page.order), in their default order: Approve, the connections, the way to add one, the "Let agents connect" switch. */
    public const array PAGE_ORDER = ['approve' => 100, 'connections' => 200, 'add' => 300, 'access' => 400];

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

    /**
     * The Agent Integration page's sections in order (`kit.mcp.page.order` and `kit.mcp.page.sections`): the kit's, `component` null, and each of the app's, a
     * component in `resources/js/agent-sections/` with the props its `props` rule gives for this workspace. A rule that answers null leaves its section out.
     * Equal orders keep the kit's first, then the app's in the order listed.
     *
     * @return list<array{key: string, component: ?string, props: array<string, mixed>}>
     */
    public static function pageSections(int $workspaceId): array
    {
        $order = array_merge(self::PAGE_ORDER, array_intersect_key((array) config('kit.mcp.page.order', []), self::PAGE_ORDER));
        $sections = [];
        foreach ($order as $key => $at) {
            $sections[] = [(int) $at, ['key' => $key, 'component' => null, 'props' => []]];
        }
        foreach ((array) config('kit.mcp.page.sections', []) as $section) {
            $component = is_array($section) ? ($section['component'] ?? null) : null;
            if (! is_string($component) || ! preg_match('/\A[A-Z][A-Za-z0-9]*\z/', $component) || ! is_int($section['order'] ?? 0)) {
                throw new RuntimeException('Each kit.mcp.page.sections entry is [\'component\' => \'StudlyName\', \'order\' => int, \'props\' => null|callable|class-string].');
            }
            if (in_array($component, array_column(array_column($sections, 1), 'key'), true)) {
                throw new RuntimeException('kit.mcp.page.sections lists '.$component.' twice.');
            }
            $props = ($rule = $section['props'] ?? null) === null ? [] : self::rule($rule, 'kit.mcp.page.sections.props')($workspaceId);
            if ($props !== null) {
                $sections[] = [(int) ($section['order'] ?? 0), ['key' => $component, 'component' => $component, 'props' => (array) $props]];
            }
        }
        usort($sections, fn (array $a, array $b): int => $a[0] <=> $b[0]);

        return array_column($sections, 1);
    }

    /** The app's setter for the "Let agents connect" switch (`kit.mcp.page.toggle`, `fn (int $workspaceId, bool $allowed): void`), or null: no switch on the page. */
    public static function toggle(): ?\Closure
    {
        $toggle = config('kit.mcp.page.toggle');

        return $toggle === null ? null : \Closure::fromCallable(self::rule($toggle, 'kit.mcp.page.toggle'));
    }

    /** A config rule: a callable, or an invokable class-string resolved from the container. Anything else is a configuration error. */
    private static function rule(mixed $rule, string $name): callable
    {
        $rule = is_string($rule) && class_exists($rule) ? app($rule) : $rule;
        if (! is_callable($rule)) {
            throw new RuntimeException($name.' must be null, a callable or an invokable class-string.');
        }

        return $rule;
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
        // Every workspace may write through its assistants until the host binds its own WriteGuard (a workspace locked read only).
        $this->app->bindIf(WriteGuard::class, AllowWrites::class);
        // One listener instance per request, so the access tokens a refresh revokes are seen by the token it issues next, and never by a later request.
        $this->app->scoped(RebindConnection::class);
        $this->app->when(KitAuthorizationController::class)->needs(StatefulGuard::class)->give(fn () => Auth::guard(config('passport.guard', null)));
        // kit:preflight's advisory: the instructions assistants get while the app words none of its own, or null once it does.
        $this->app->instance('kit.mcp-default-instructions', fn (): ?string => WorkspaceServer::hasOwnInstructions() ? null : WorkspaceServer::defaultInstructions());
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
        // A guest on an MCP route gets the 401 whatever it accepts: KitServiceProvider renders it, for the app's own laravel/mcp routes too.
        $this->commands([ClientsCommand::class]);
    }
}
