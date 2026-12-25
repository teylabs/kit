<?php

namespace Tey\Kit\Features\Shell;

use Illuminate\Support\Facades\Broadcast;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\ServiceProvider;
use Inertia\Inertia;
use Tey\Kit\Features\Core\Contributes;
use Tey\Kit\Features\Core\KitShares;
use Tey\Kit\Features\Core\Registry;
use Tey\Kit\Features\Core\SchedulePace;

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
            // Real-time updates and the notifications page, each only when the app turns it on; off, neither prop exists.
            if (($live = NotificationCentre::live()) !== null) {
                KitShares::provide(['kitNotificationCentreLive' => fn (): array => $live]);
            }
            if (NotificationCentre::hasPage()) {
                KitShares::provide(['kitNotificationCentrePage' => fn (): string => '/'.NotificationCentre::PAGE]);
            }
            // The preferences page's address, for the notifications page's link to it.
            if (NotificationCentre::preferences()) {
                KitShares::provide(['kitNotificationPreferences' => fn (): string => '/'.NotificationCentre::PREFERENCES]);
            }
        }
        // Broadcasting: the package's arrivals and other-session changes go out on the person's private channel, and the kit authorizes it for that person
        // only. Registered once the app has booted, after the app's routes/channels.php, so the kit's check replaces the starter's own line for the same channel.
        if (NotificationCentre::broadcasts()) {
            config(['inertia-notifications.inbox.broadcast_notifications' => true, 'inertia-notifications.inbox.broadcast_changes' => true]);
            $this->app->booted(fn () => Broadcast::channel(NotificationCentre::channel(), NotificationCentre::authorize(...), ['guards' => ['web']]));
        }
        // On, the package's push follows `kit.notification_centre.push` and the VAPID keys. With preferences, its digests go out on `kit.notification_centre.digests`
        // ('hourly' or 'daily'; null, the default, schedules nothing); a pace faster than hourly refuses to boot.
        if (NotificationCentre::enabled()) {
            NotificationCentre::configurePackage();
        }
        $digests = SchedulePace::of('kit.notification_centre.digests');
        if ($digests !== null && NotificationCentre::preferences()) {
            $this->callAfterResolving(Schedule::class, fn (Schedule $schedule) => SchedulePace::apply($schedule->command(NotificationCentre::DIGESTS_COMMAND), $digests)->withoutOverlapping()->onOneServer());
        }
    }
}
