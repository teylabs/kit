<?php

namespace Tey\Kit\Features\SessionUi;

use Composer\InstalledVersions;
use Illuminate\Support\Facades\Route;
use Tey\Kit\Features\Core\PersonalPages;
use Tey\Kit\Features\SessionUi\Http\DevicesController;
use Tey\Kit\Features\SessionUi\Http\PasskeysController;
use Tey\Kit\Features\SessionUi\Http\RecoveryCodesController;
use Tey\Kit\Features\SessionUi\Http\SecurityController;
use Tey\Kit\Features\SessionUi\Http\SessionsController;
use Tey\Kit\Features\SessionUi\Http\TwoFactorController;

/**
 * Security at /me/security: two-factor authentication through Fortify's actions, recovery codes, the signed-in devices and passkeys. The password is asked
 * for again. One definition, loaded once: inside workspace-ui's account routes where it is adopted, else by session-ui itself (an auth-only host).
 */
final class SecurityRoutes
{
    /** @param  ?array{0: string, 1: string}  $parent  the Security crumb's parent page (workspace-ui's Account), or null on an auth-only host, where Security is its own root */
    public static function define(?array $parent): void
    {
        Route::prefix('me/security')->group(function () use ($parent): void {
            Route::controller(SecurityController::class)->group(function () use ($parent): void {
                PersonalPages::page(Route::get('', 'show')->name('me.security'), 'Security', $parent);
            });
            Route::controller(TwoFactorController::class)->prefix('two-factor')->middleware('throttle:10,1')->group(function (): void {
                Route::post('', 'store');
                Route::put('', 'update');
                Route::delete('', 'destroy');
            });
            Route::controller(RecoveryCodesController::class)->prefix('recovery-codes')->middleware('throttle:10,1')->group(function (): void {
                Route::post('', 'store');
            });
            // Signing devices out cycles the remember-me token through Concierge: without Concierge (core, shell and session-ui alone) these two are left out.
            if (InstalledVersions::isInstalled('tey/concierge')) {
                Route::controller(SessionsController::class)->prefix('sessions')->middleware('throttle:10,1')->group(function (): void {
                    Route::delete('', 'destroy');
                });
                // One signed-in device signed out, with the current password: another person's id is a 404, this device a 422.
                Route::controller(DevicesController::class)->prefix('devices')->middleware('throttle:10,1')->group(function (): void {
                    Route::delete('{device}', 'destroy')->whereNumber('device');
                });
            }
            // Passkeys: rename, or remove with the current password. Adding one is Fortify's registration (/user/passkeys). 404 without Fortify's passkeys feature.
            Route::controller(PasskeysController::class)->prefix('passkeys')->middleware('throttle:10,1')->group(function (): void {
                Route::patch('{passkey}', 'update')->whereNumber('passkey');
                Route::delete('{passkey}', 'destroy')->whereNumber('passkey');
            });
        });
    }
}
