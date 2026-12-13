<?php

namespace Tey\Kit\Features\Shell;

use Illuminate\Database\Eloquent\Model;
use Tey\Concierge\Contracts\Member;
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
