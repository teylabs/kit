<?php

namespace Tey\Kit\Features\Shell;

use Tey\Kit\Features\Core\Registry;

/**
 * The shell's notification centre (`kit.notification_centre.enabled`, docs/notification-centre.md): inertiaui/notifications' inbox behind a bell in the
 * shell's top bar. Off (the default) the kit registers no route, shares no prop and sets no resolver, so the package's `inertiauiInbox` prop stays null
 * (it is null until the package's index route exists) and the bell never renders. On, the shell feature registers the package's routes behind the
 * signed-in middleware and shares `kitNotificationCentre`; with workspaces adopted, that feature makes the current workspace the inbox's context
 * (Workspaces\InboxContext), so a person sees their own notifications for the workspace they are in and those sent for no workspace.
 */
final class NotificationCentre
{
    /** The package's own path for its JSON endpoints, kept so its docs and its Rust twin read the same. */
    public const PREFIX = '_inertia-notifications';

    public static function enabled(): bool
    {
        return (bool) config('kit.notification_centre.enabled', false);
    }

    /** The middleware in front of the package's endpoints: a signed-in session, and an active account where workspaces are adopted (as the kit's own `/me` pages). */
    public static function middleware(): array
    {
        return app(Registry::class)->adopts('workspaces') ? ['auth:web', 'concierge.active'] : ['auth:web'];
    }
}
