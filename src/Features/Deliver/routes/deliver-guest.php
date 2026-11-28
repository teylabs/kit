<?php

use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Support\Facades\Route;
use Tey\Kit\Features\Deliver\Http\CustomerActionController;
use Tey\Kit\Features\Deliver\Http\CustomerLinkController;

// The customer's link: signed, with a per-delivery token stored only as a hash. Outside any workspace route: the delivery names its own workspace.
Route::controller(CustomerLinkController::class)->group(function (): void {
    Route::get('d/{delivery}/{token}', 'show')->where(['delivery' => '[0-9]+', 'token' => '[^/]+'])->name('kit.deliver.view');
});

// A customer action (Delivery::customerAction()). Its signed URL and the token are the credential, so it is outside the CSRF check: the customer has no session.
Route::controller(CustomerActionController::class)->group(function (): void {
    Route::post('d/{delivery}/{token}/{action}', 'store')->where(['delivery' => '[0-9]+', 'token' => '[^/]+', 'action' => '[a-z][a-z-]*'])->withoutMiddleware(ValidateCsrfToken::class)->name('kit.deliver.act');
});
