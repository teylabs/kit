<?php

namespace Tey\Kit\Features\SessionUi;

use Illuminate\Support\Facades\Route;
use Tey\Kit\Features\Core\PersonalPages;
use Tey\Kit\Features\Core\Registry;
use Tey\Kit\Features\SessionUi\Http\ClockController;
use Tey\Kit\Features\SessionUi\Http\PasswordController;
use Tey\Kit\Features\SessionUi\Http\PersonalSectionsController;
use Tey\Kit\Features\SessionUi\Http\ProfileController;

/**
 * The account home: `/me` (the personal sections), Profile with its clock, and Password, and their three settings sections with Security. One definition,
 * loaded once: by workspace-ui where it is adopted, else by session-ui itself once `kit.routes.session-ui.account` is on (SessionUiRoutes::accountPages()).
 * Neither needs a workspace. Security's own routes are SecurityRoutes, which take Account as their parent wherever these are loaded.
 */
final class AccountRoutes
{
    /** @param  ?array{0: string, 1: string}  $home  Account's parent page (the kit's home, workspace-ui's), or null without workspace-ui, where Account is its own root */
    public static function define(?array $home): void
    {
        Route::controller(PersonalSectionsController::class)->prefix('me')->group(function () use ($home): void {
            PersonalPages::page(Route::get('', 'index')->name('me.index'), 'Account', $home);
        });
        Route::controller(ProfileController::class)->prefix('me/profile')->group(function (): void {
            PersonalPages::page(Route::get('', 'show')->name('me.profile'), 'Profile', ['session-ui', 'me.index']);
        });
        // The person's own clock (12h, 24h, or the default), kept in user_state.
        Route::controller(ClockController::class)->prefix('me/profile/clock')->group(function (): void {
            Route::put('', 'update')->middleware('throttle:30,1');
        });
        Route::controller(PasswordController::class)->prefix('me/password')->group(function (): void {
            PersonalPages::page(Route::get('', 'show')->name('me.password'), 'Password', ['session-ui', 'me.index']);
        });
    }

    /** The personal sections these pages and Security are listed as, on `/me` and in its sidebar. */
    public static function sections(Registry $registry): Registry
    {
        return $registry
            ->settingsSection('personal', 'profile', 'Profile', 'Your name, email address and photo.', null, 'Account', -20, 'user', keywords: ['name', 'email', 'avatar', 'photo', 'account'])
            ->settingsSection('personal', 'password', 'Password', 'Change your password.', null, 'Account', -15, 'key-round', keywords: ['change', 'reset', 'login', 'sign in'])
            ->settingsSection('personal', 'security', 'Security', 'Two-factor authentication, signed-in devices and your security log.', null, 'Account', -10, 'shield-check', keywords: ['2fa', 'mfa', 'two-factor', 'sessions', 'devices', 'passkey', 'log']);
    }
}
