<?php

use Illuminate\Support\Facades\Route;
use Tey\Kit\Features\Core\Registry;
use Tey\Kit\Features\Settings\Http\MailDomainCheckController;
use Tey\Kit\Features\Settings\Http\MailIdentityController;
use Tey\Kit\Features\Settings\Http\PlatformMailController;
use Tey\Kit\Features\Settings\Http\PlatformMailStopController;
use Tey\Kit\Features\Settings\Http\SettingsController;
use Tey\Kit\Features\Settings\Http\SetupController;
use Tey\Kit\Features\Settings\Http\SetupTestMailController;
use Tey\Kit\Features\Settings\Integrations\SessionUi\Http\SettingFixModalController;
use Tey\Kit\Features\Workspaces\WorkspaceRoutes;

// The General section of a workspace's settings; the landing page that lists the sections is session-ui's.
WorkspaceRoutes::define(function (bool $full): void {
    Route::controller(SettingsController::class)->prefix('settings/general')->group(function () use ($full): void {
        WorkspaceRoutes::page(Route::get('', 'show'), $full, 'settings', 'workspaces.settings.general', fn (): string => app(Registry::class)->settingsSectionLabel('workspace', 'general') ?? 'General', ['session-ui', 'workspaces.settings.index']);
        Route::put('', 'update');
    });
    Route::controller(MailIdentityController::class)->prefix('settings/email')->group(function () use ($full): void {
        WorkspaceRoutes::page(Route::get('', 'show'), $full, 'settings', 'workspaces.settings.email', fn (): string => app(Registry::class)->settingsSectionLabel('workspace', 'email') ?? 'Email sending', ['session-ui', 'workspaces.settings.index']);
        Route::put('', 'update');
    });
    Route::controller(MailDomainCheckController::class)->prefix('settings/email/domain-checks')->group(function (): void {
        Route::post('', 'store');
    });
    // The platform's mail footer, for its operators only (a 404 for anyone else).
    Route::controller(PlatformMailController::class)->prefix('settings/platform-mail')->group(function () use ($full): void {
        WorkspaceRoutes::page(Route::get('', 'show'), $full, 'settings', 'workspaces.settings.platform-mail', fn (): string => app(Registry::class)->settingsSectionLabel('workspace', 'platform-mail') ?? 'Platform mail', ['session-ui', 'workspaces.settings.index']);
        Route::put('', 'update');
    });
    // Send them again: an operator removes one "Stop these emails" stop for a person who asked to get the emails again (a 404 for anyone else).
    Route::controller(PlatformMailStopController::class)->prefix('settings/platform-mail/stops')->group(function (): void {
        Route::delete('', 'destroy');
    });
    Route::controller(SetupController::class)->prefix('settings/setup')->group(function () use ($full): void {
        WorkspaceRoutes::page(Route::get('', 'show'), $full, 'settings', 'workspaces.settings.setup', fn (): string => app(Registry::class)->settingsSectionLabel('workspace', 'setup') ?? 'Setup', ['session-ui', 'workspaces.settings.index']);
    });
    Route::controller(SetupTestMailController::class)->prefix('settings/setup/test-mail')->group(function (): void {
        Route::post('', 'store');
    });
    // A setup row's inline fix in a modal over the page it was opened from, and Dismiss on a suggestion (docs/settings-blockers.md); with session-ui only.
    if (app(Registry::class)->adopts('session-ui')) {
        Route::controller(SettingFixModalController::class)->group(function (): void {
            Route::get('settings/fix/{key}', 'edit')->where('key', '[a-z0-9]+(?:[.-][a-z0-9]+)*');
            Route::delete('settings/suggestions/{key}', 'destroy')->where('key', '[a-z0-9]+(?:[.-][a-z0-9]+)*')->middleware('throttle:30,1');
        });
    }
});
