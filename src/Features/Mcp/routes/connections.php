<?php

use Illuminate\Support\Facades\Route;
use Tey\Kit\Features\Mcp\Http\ConnectionAccessController;
use Tey\Kit\Features\Mcp\Http\ConnectionController;
use Tey\Kit\Features\Mcp\Http\ConnectionGrantController;
use Tey\Kit\Features\Workspaces\WorkspaceRoutes;

// The Connections section of a workspace's settings. kit.mcp.page names its heading and its breadcrumb parent (a route name, as the app named it).
WorkspaceRoutes::define(function (bool $full): void {
    Route::controller(ConnectionController::class)->prefix('settings/connections')->group(function () use ($full): void {
        Route::post('', 'store');
        WorkspaceRoutes::page(Route::get('', 'index'), $full, 'mcp', 'workspaces.connections.index', (string) (config('kit.mcp.page.title') ?: 'Agent Integration'), is_string($parent = config('kit.mcp.page.parent')) && $parent !== '' ? ['', $parent] : ['session-ui', 'workspaces.settings.index']);
        Route::delete('{connection}', 'destroy')->whereNumber('connection');
        // One explicit grant off a connection, the connection kept.
        // The "Let agents connect" switch, through the app's own setter (kit.mcp.page.toggle).
        Route::put('allowed', ConnectionAccessController::class);
        Route::delete('{connection}/grants/{scope}', ConnectionGrantController::class)->whereNumber('connection')->where('scope', '[A-Za-z0-9:._-]+');
    });
});
