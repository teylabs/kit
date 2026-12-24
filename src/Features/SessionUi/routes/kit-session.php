<?php

use Illuminate\Support\Facades\Route;
use Tey\Kit\Features\SessionUi\Http\SessionStatusController;
use Tey\Kit\Features\SessionUi\SessionUiRoutes;

// Whether this browser is still signed in (SessionStatusController), for a kit form whose save came back 419. Its own file, so `kit.routes.session-ui`'s
// prefix never moves it: the path is `kit.routes.session-ui.check_path` (`/session`), which the client reads from the `pageSession` share. No `auth`
// middleware: a signed-out answer is the point. A host route that holds the path stops the boot; one that answers it first is logged (SessionUiRoutes::assertCheckRoute).
$existing = Route::getRoutes()->get('GET')[ltrim($path = SessionUiRoutes::checkPath(), '/')] ?? null;
Route::get(ltrim($path, '/'), SessionStatusController::class)->middleware('throttle:60,1')->name('kit.session');
SessionUiRoutes::assertCheckRoute(app('router'), $existing);
// Deprecated: the path before 0.187, for a tab opened before an upgrade whose client still asks it. Removed in the next release.
if ($path !== SessionUiRoutes::LEGACY_CHECK_PATH) {
    Route::get(ltrim(SessionUiRoutes::LEGACY_CHECK_PATH, '/'), SessionStatusController::class)->middleware('throttle:60,1')->name('kit.session.legacy');
}
