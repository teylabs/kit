<?php

use Illuminate\Support\Facades\Route;
use Tey\Kit\Features\Core\PersonalPages;
use Tey\Kit\Features\Core\Registry;
use Tey\Kit\Features\Shell\Http\NotificationsPageController;
use Tey\Kit\Features\Shell\NotificationCentre;

// inertiaui/notifications' JSON endpoints for the shell's bell (`kit.notification_centre.enabled`), at the package's own path. Registered only when it is on;
// an app that registered `Route::inertiaNotifications()` itself keeps its own and gets none twice.
if (! Route::has('inertia-notifications.index')) {
    Route::inertiaNotifications(NotificationCentre::PREFIX, NotificationCentre::middleware());
}

// The full-page list (`kit.notification_centre.page`), behind the same middleware as the endpoints it reads. An account page: its trail runs home, Account,
// Notifications with workspace-ui (as Security's), else it is its own root.
if (NotificationCentre::hasPage() && ! Route::has(NotificationCentre::PAGE_ROUTE)) {
    PersonalPages::page(
        Route::get(NotificationCentre::PAGE, NotificationsPageController::class)->middleware(NotificationCentre::middleware())->name(NotificationCentre::PAGE_ROUTE),
        'Notifications',
        app(Registry::class)->adopts('workspace-ui') ? ['session-ui', 'me.index'] : null,
    );
}
