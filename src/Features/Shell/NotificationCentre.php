<?php

namespace Tey\Kit\Features\Shell;

use Illuminate\Database\Eloquent\Model;
use Tey\Concierge\Contracts\Member;
use Illuminate\Support\Facades\Log;
use InertiaUI\Notifications\Push;
use InertiaUI\Notifications\WebPush\VapidException;
use Tey\Kit\Features\Core\Registry;
use Tey\Kit\Features\Core\RequestMemo;
use Tey\Kit\Features\Core\Users;

/**
 * The shell's notification centre (`kit.notification_centre.enabled`, docs/notification-centre.md): inertiaui/notifications' inbox behind a bell in the
 * shell's top bar. Off (the default) the kit registers no route, shares no prop and sets no resolver, so the package's `inertiauiInbox` prop stays null
 * (it is null until the package's index route exists) and the bell never renders. On, the shell feature registers the package's routes behind the
 * signed-in middleware and shares `kitNotificationCentre`; with workspaces adopted, that feature makes the current workspace the inbox's context
 * (Workspaces\InboxContext), so a person sees their own notifications for the workspace they are in and those sent for no workspace.
 * Two more switches, each off by default and only while the centre is on: `broadcast` (the package's arrivals and changes over Echo on the person's private
 * channel, which the kit authorizes) or `poll` (count refreshes), shared as `kitNotificationCentreLive`; and `page` (the full list at /me/notifications,
 * shared as `kitNotificationCentrePage`, the panel's "View all notifications").
 */
final class NotificationCentre
{
    /** The package's own path for its JSON endpoints, kept so its docs and its Rust twin read the same. */
    public const PREFIX = '_inertia-notifications';

    /** The notifications page's path and route name: an account page, so the shell offers the way back to the workspace the person was in. */
    public const PAGE = 'me/notifications';

    public const PAGE_ROUTE = 'me.notifications';

    /** The preferences page's path and route name (`preferences`), under the notifications page; listed among the Account settings as Notifications. */
    public const PREFERENCES = 'me/notifications/preferences';

    public const PREFERENCES_ROUTE = 'me.notifications.preferences';

    /** The package's console command that sends the digests that are due; with preferences on, the kit schedules it on `kit.notification_centre.digests`. */
    public const DIGESTS_COMMAND = 'inertia-notifications:send-digests';

    public static function enabled(): bool
    {
        return (bool) config('kit.notification_centre.enabled', false);
    }

    public static function broadcasts(): bool
    {
        return self::enabled() && (bool) config('kit.notification_centre.broadcast', false);
    }

    /** Seconds between the bell's count refreshes, or null: off, or not a whole number of at least 5. */
    public static function pollSeconds(): ?int
    {
        $seconds = config('kit.notification_centre.poll');

        return self::enabled() && is_numeric($seconds) && (int) $seconds >= 5 ? (int) $seconds : null;
    }

    public static function hasPage(): bool
    {
        return self::enabled() && (bool) config('kit.notification_centre.page', false);
    }

    /** The Notifications section of each person's account settings (`kit.notification_centre.preferences`): only with the centre on, whose endpoints it uses. */
    public static function preferences(): bool
    {
        return self::enabled() && (bool) config('kit.notification_centre.preferences', false);
    }

    /** Whether the app asked for web push (`kit.notification_centre.push`), whose control lives in the Notifications section. Push itself also needs valid VAPID keys (pushProblem()). */
    public static function pushRequested(): bool
    {
        return self::preferences() && (bool) config('kit.notification_centre.push', false);
    }

    /**
     * Why push stays off although the app asked for it, or null when it is on or was not asked for. The package's own check (Push::vapid()) decides: a missing
     * key or subject, keys that are not one P-256 pair, or a subject that is not a mailto: or https:// URL.
     */
    public static function pushProblem(): ?string
    {
        if (! self::pushRequested()) {
            return null;
        }
        try {
            Push::vapid();
        } catch (VapidException $error) {
            return $error->getMessage();
        }

        return null;
    }

    /**
     * Hands the kit's switches to the package, as the shell boots with the centre on. The kit owns the package's `push.enabled`: true only with push asked for and
     * VAPID keys that pass, so a missing or broken key fails closed (no push endpoints, a null `push` in the shared inbox, no device control) instead of the
     * package's exception on every page. With preferences on, the digest mail links to the section unless the app set `digests.preferences_url` itself.
     */
    public static function configurePackage(): void
    {
        $problem = self::pushProblem();
        config(['inertia-notifications.push.enabled' => self::pushRequested() && $problem === null]);
        if ($problem !== null && app()->isLocal()) {
            Log::warning('kit.notification_centre.push is on, but web push stays off: '.$problem.' Run php artisan inertia-notifications:vapid (docs/notification-centre.md#web-push).');
        }
        if (self::preferences() && config('inertia-notifications.digests.preferences_url') === null) {
            config(['inertia-notifications.digests.preferences_url' => '/'.self::PREFERENCES]);
        }
    }

    /** The middleware in front of the package's endpoints: a signed-in session, and an active account where workspaces are adopted (as the kit's own `/me` pages). */
    public static function middleware(): array
    {
        return app(Registry::class)->adopts('workspaces') ? ['auth:web', 'concierge.active'] : ['auth:web'];
    }

    /**
     * The private channel the package broadcasts a person's inbox on (Inbox::channel(): Laravel's own notification channel, the user model's class with dots
     * and the key, such as `App.Models.User.{id}`). A user model with its own `receivesBroadcastNotificationsOn()` authorizes its own channel.
     */
    public static function channel(): string
    {
        return str_replace('\\', '.', Users::model()).'.{id}';
    }

    /**
     * Who may listen on a person's inbox channel: that person only, signed in on the web guard, and with workspaces adopted only while their account is
     * active (as `concierge.active` in front of the endpoints). Which workspace an arrival shows in is the package's: each carries its workspace's key and the
     * bell keeps only those of the workspace the page is in, and those sent for no workspace.
     */
    public static function authorize(mixed $user, int|string $id): bool
    {
        if (! Users::is($user) || ! $user instanceof Model || (string) $user->getKey() !== (string) $id) {
            return false;
        }

        return ! app(Registry::class)->adopts('workspaces') || ! $user instanceof Member || RequestMemo::account($user)->isActive();
    }

    /** What the bell configures in the package's client: Echo while broadcasting, and the poll interval in milliseconds. Null with neither. */
    public static function live(): ?array
    {
        $poll = self::pollSeconds();

        return self::broadcasts() || $poll !== null ? ['broadcast' => self::broadcasts(), 'poll' => $poll === null ? null : $poll * 1000] : null;
    }
}
