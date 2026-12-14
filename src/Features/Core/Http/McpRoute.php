<?php

namespace Tey\Kit\Features\Core\Http;

use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Laravel\Mcp\Server\Middleware\AddWwwAuthenticateHeader;

/**
 * Whether a request is on an MCP route: one laravel/mcp's challenge middleware runs on (every `Mcp::web()` POST route, the kit's or the app's own, at any path).
 * Core's, so its error pages and the exception handler's JSON rule read it without the mcp feature. False without laravel/mcp.
 */
final class McpRoute
{
    /** A request that matched no route (a 405 for a method the MCP route has not) is on one when an MCP route serves its path under another method. */
    public static function matches(Request $request): bool
    {
        if (! class_exists(AddWwwAuthenticateHeader::class)) {
            return false;
        }
        $router = app('router');
        $route = $request->route();
        if ($route instanceof Route) {
            return in_array(AddWwwAuthenticateHeader::class, $router->gatherRouteMiddleware($route), true);
        }
        foreach ($router->getRoutes()->getRoutes() as $candidate) {
            if ($candidate->matches($request, false) && in_array(AddWwwAuthenticateHeader::class, $router->gatherRouteMiddleware($candidate), true)) {
                return true;
            }
        }

        return false;
    }
}
