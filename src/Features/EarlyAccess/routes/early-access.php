<?php

use Illuminate\Support\Facades\Route;
use Tey\Kit\Features\EarlyAccess\Http\EarlyAccessController;

// The early-access form's POST: anyone may ask, a few times a minute from one address (kit.early_access.per_minute).
Route::controller(EarlyAccessController::class)->group(function (): void {
    Route::post((string) config('kit.early_access.path', 'early-access'), 'store')
        ->middleware('throttle:'.(int) config('kit.early_access.per_minute', 5).',1')
        ->name('kit.early-access.store');
});
