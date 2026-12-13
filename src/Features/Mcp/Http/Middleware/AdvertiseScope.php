<?php

namespace Tey\Kit\Features\Mcp\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Laravel\Mcp\Server\Middleware\AddWwwAuthenticateHeader;
use Laravel\Mcp\Server\Registrar;
use Symfony\Component\HttpFoundation\Response;

/**
 * The scope an assistant should ask for, on the 401 that starts its sign-in (RFC 6750 §3; the MCP spec's scope selection reads it before `scopes_supported`).
 * laravel/mcp's global middleware writes the challenge with the resource metadata URL; this runs outside it (prepended to the kernel) and adds `scope` to that
 * challenge, on MCP routes only.
 */
final class AdvertiseScope
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        if ($response->getStatusCode() !== 401 || ! self::serves($request)) {
            return $response;
        }
        $challenge = (string) $response->headers->get('WWW-Authenticate', '');
        if ($challenge === '' || str_contains($challenge, 'scope=')) {
            return $response;
        }
        $response->headers->set('WWW-Authenticate', $challenge.', scope="'.self::scope().'"');

        return $response;
    }

    /**
     * Whether the request is on an MCP route (one laravel/mcp's challenge middleware runs on), at whatever path the app serves it. A request that matched no
     * route (a 405 for a method the MCP route has not) is on one when an MCP route serves its path under another method.
     */
    public static function serves(Request $request): bool
    {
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

    public static function scope(): string
    {
        return Registrar::OAUTH_SCOPE;
    }
}
