<?php

use Illuminate\Support\Facades\Route;
use Tey\Kit\Features\SessionUi\Http\SessionStatusController;

// Whether this browser is still signed in (SessionStatusController), for a kit form whose save came back 419. Its own file, so `kit.routes.session-ui`'s
// prefix never moves it: the client asks /kit/session. No `auth` middleware: a signed-out answer is the point.
Route::get('kit/session', SessionStatusController::class)->middleware('throttle:60,1')->name('kit.session');
