<?php

namespace Tey\Kit\Features\Shell\Http;

use Inertia\Inertia;
use Inertia\Response;
use InertiaUI\Notifications\Inbox;
use Tey\Kit\Features\Core\ViewModels\AdHocViewModel;

/**
 * The notification centre's full page (`kit.notification_centre.page`, docs/notification-centre.md#the-notifications-page): the package's own page props
 * (Inbox::page(): `filter`, `category` and the `notifications` scroll prop, the signed-in person's own, in the inbox's context) in the shell, which
 * pages/Workspace/Notifications/Page.vue renders with the package's NotificationList: the panel's tabs, Mark all as read, and paging by infinite scroll.
 */
final class NotificationsPageController
{
    public function __invoke(): Response
    {
        return Inertia::render('Workspace/Notifications/Page', [Inbox::page(), ...AdHocViewModel::make()->title('Notifications')->toArray()]);
    }
}
