<?php

namespace Tey\Kit\Features\Workspaces;

use Closure;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\ServiceProvider;
use Spatie\Multitenancy\Contracts\IsTenant;
use Tey\Concierge\Concierge;
use Tey\Concierge\Tenancy\Tasks\ConciergeContextTask;
use Tey\Concierge\Tenancy\Tasks\FlushFeatureCacheTask;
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
        self::rls($this->app->make('config'));
    }

    /**
     * Row-level security runs on Concierge's Rls, from the kit's config: `kit.tenancy.rls` becomes `concierge.tenancy.rls` before Concierge boots, so
     * Concierge's provider is the one that binds the queue's RLS job runner, grants the runtime role after every migrate and keeps the transaction
     * setting's cache honest. On when either config turns it on, and then both say so. The setting and policy stay the kit's (`kit.workspace_id`, `kit_workspace`), which
     * its migrations created; no tenant tables are stamped (the kit never stamped `media` or `activity_log`). The kit's deprecated switch task names
     * become Concierge's, so inWorkspace() sees the context task configured and enters the workspace once.
     */
    private static function rls(Repository $config): void
    {
        $kit = (array) $config->get('kit.tenancy.rls', []);
        $concierge = (array) $config->get('concierge.tenancy.rls', []);
        // One answer each to "is RLS on" and "on which connections": written back to the kit's keys too, so its migrations, protect() and the
        // preflight never skip what the runtime enforces, nor check another connection.
        $effective = [
            'enabled' => (bool) ($kit['enabled'] ?? false) || (bool) ($concierge['enabled'] ?? false),
            'connection' => $kit['connection'] ?? $concierge['connection'] ?? null,
            'admin_connection' => $kit['admin_connection'] ?? $concierge['admin_connection'] ?? null,
        ];
        $config->set('kit.tenancy.rls', array_replace($kit, $effective));
        $config->set('concierge.tenancy.rls', array_replace($concierge, $effective, [
            'setting' => Rls::SETTING,
            'policy' => Rls::POLICY,
            'except' => (array) ($kit['except'] ?? $concierge['except'] ?? []),
            'tenant_tables' => [],
            'grant_in_tests' => (bool) $config->get('kit.deploy.sync_in_tests', false) || (bool) ($concierge['grant_in_tests'] ?? false),
        ]));
        $renamed = [Tasks\ConciergeContextTask::class => ConciergeContextTask::class, Tasks\FlushFeatureCacheTask::class => FlushFeatureCacheTask::class];
        $tasks = $config->get('multitenancy.switch_tenant_tasks');
        if (is_array($tasks)) {
            $config->set('multitenancy.switch_tenant_tasks', array_map(fn (mixed $task): mixed => is_string($task) ? ($renamed[ltrim($task, '\\')] ?? $task) : $task, $tasks));
        }
        // The deprecated names are aliases, defined when their files load; loaded now, so `instanceof RlsQueuedHandler` (which never autoloads) holds.
        class_exists(RlsQueuedHandler::class);
        class_exists(RuntimeGrants::class);
    }

    public function boot(): void
    {
        Resolved::configure($this->app, Concierge::class, fn (Concierge $concierge) => $concierge->provisionWorkspaceUsing(fn ($owner, $invitation) => app(ProvisionWorkspace::class)->handle($owner, $invitation)));
        // A row in operators, on a verified, active account: the one source of truth (Operators), replacing Concierge's platform_owners default.
        Gate::define('concierge.manage-tenants', fn (Authenticatable $user): bool => Operators::allows($user));
        $this->commands([SeedOperatorsCommand::class, RlsRoleCommand::class]);
        // Row-level security (opt-in, PostgreSQL only): the deploy preflight asks why it is not enforced. Concierge binds the queue's job runner (rls()).
        $this->app->instance('kit.rls-problems', fn (): array => Rls::problems());
        // The shell's notification centre, when the app turns it on: each inbox is scoped to the workspace the person is in.
        InboxContext::register();
        // Local and testing only, so production boot never queries for it; Operators::warning() never throws on a missing table or connection.
        if ($this->app->environment('local', 'testing') && ($warning = Operators::warning()) !== null) {
            Log::warning($warning);
        }
    }
}
