<?php

namespace Tey\Kit\Features\Shell;

use Illuminate\Support\ServiceProvider;
use Inertia\Inertia;
use Tey\Kit\Features\Core\Contributes;
use Tey\Kit\Features\Core\KitShares;
use Tey\Kit\Features\Core\Registry;

/**
 * The shell: the generated `pages/Workspace/Layout.vue` and its `Partials/`, rendering a server-built ShellData. It needs only core and
 * contributes no users, memberships or workspaces, and no routes unless the app turns on the notification centre (NotificationCentre). It shares the `shell` prop every page reads (the PublicShell's footer and CTA too),
 * built by the bound ShellSource: PlainShell here, session-ui's PageShell when that is adopted, through KitShares (re-shared after a flush, never
 * over the host's own `shell`). Nothing in the kit flushes Inertia's shared props or shares `shell` anywhere else, so the prop has one producer whichever features are adopted, alongside the host's own HandleInertiaRequests.
 */
final class ShellProvider extends ServiceProvider implements Contributes
{
    /** The notification centre's routes (inertiaui/notifications' endpoints), only with `kit.notification_centre.enabled` on. */
    public static function contribute(Registry $registry, array $features, array $routes): void
    {
        $registry->routes(__DIR__.'/routes/notification-centre.php', 'web', ['enabled' => NotificationCentre::enabled()]);
    }

    public function register(): void
    {
        $this->app->bindIf(ShellSource::class, PlainShell::class);
    }

    public function boot(): void
    {
        if (class_exists(Inertia::class)) {
            KitShares::provide(['shell' => fn (): array => app(ShellSource::class)->forRequest(request())->toArray()]);
        }
        // Off, nothing. On, the Layout's bell reads `kitNotificationCentre` beside the package's own `inertiauiInbox` (the workspaces feature scopes the inbox).
        if (NotificationCentre::enabled() && class_exists(Inertia::class)) {
            KitShares::provide(['kitNotificationCentre' => fn (): bool => true]);
        }
    }
}
