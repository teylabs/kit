<?php

namespace Tey\Kit\Features\Workspaces;

use Closure;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Queue\CallQueuedHandler;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\ServiceProvider;
use Spatie\Multitenancy\Contracts\IsTenant;
use Tey\Concierge\Concierge;
use Tey\Kit\Features\Core\Contributes;
use Tey\Kit\Features\Core\Defaults;
use Tey\Kit\Features\Core\Registry;
use Tey\Kit\Features\Core\Resolved;
use Tey\Kit\Features\Workspaces\Console\RlsRoleCommand;
use Tey\Kit\Features\Workspaces\Console\SeedOperatorsCommand;
use Tey\Kit\Features\Workspaces\Operations\ProvisionWorkspace;

final class WorkspacesProvider extends ServiceProvider implements Contributes
{
    public static function contribute(Registry $registry, array $features, array $routes): void
    {
        $registry->routes(__DIR__.'/routes/workspaces.php', 'web', $routes)
            ->permission('workspace.members.manage', ['owner', 'admin'], null, ['members.manage'])
            ->settingsSection('personal', 'workspaces', 'Workspaces', 'The workspaces you belong to.', group: 'Account', icon: 'building-2', keywords: ['switch', 'leave', 'teams', 'organisations'])
            // Concerns\GuardsStaleWrites refuses a write from an old version: a 409 on the web and the same code over MCP.
            ->errors(['stale_write' => 409], ['stale_write' => 'This record changed since you opened it. Reload to see the latest, then try again.'])
            ->mcpRefusalCodes(['stale_write'])
            // Core enters a given workspace through this (Clock::for() reading a workspace's clock from a queued job), with the tenant and RLS as run() sets them.
            ->workspaceRunnerUsing(fn (object|int $workspace, Closure $fn): mixed => Workspaces::run($workspace, $fn));
    }

    public function register(): void
    {
        Defaults::apply($this->app, 'concierge', 'tey/concierge');
        Defaults::apply($this->app, 'multitenancy', 'spatie/laravel-multitenancy');
        Defaults::apply($this->app, 'permission', 'spatie/laravel-permission');
        // The multitenancy provider may have bound its tenant model before these defaults applied.
        $this->app->bind(IsTenant::class, config('multitenancy.tenant_model'));
    }

    public function boot(): void
    {
        Resolved::configure($this->app, Concierge::class, fn (Concierge $concierge) => $concierge->provisionWorkspaceUsing(fn ($owner, $invitation) => app(ProvisionWorkspace::class)->handle($owner, $invitation)));
        // A row in operators, on a verified, active account: the one source of truth (Operators), replacing Concierge's platform_owners default.
        Gate::define('concierge.manage-tenants', fn (Authenticatable $user): bool => Operators::allows($user));
        $this->commands([SeedOperatorsCommand::class, RlsRoleCommand::class]);
        // Row-level security (opt-in, PostgreSQL only): queued jobs run in a transaction carrying their workspace id, and the deploy preflight asks why it is not enforced.
        if (config('kit.tenancy.rls.enabled', false)) {
            $this->app->bind(CallQueuedHandler::class, RlsQueuedHandler::class);
        }
        $this->app->instance('kit.rls-problems', fn (): array => Rls::problems());
        // The shell's notification centre, when the app turns it on: each inbox is scoped to the workspace the person is in.
        InboxContext::register();
        // Local and testing only, so production boot never queries for it; Operators::warning() never throws on a missing table or connection.
        if ($this->app->environment('local', 'testing') && ($warning = Operators::warning()) !== null) {
            Log::warning($warning);
        }
    }
}
