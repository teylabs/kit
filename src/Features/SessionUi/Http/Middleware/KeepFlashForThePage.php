<?php

namespace Tey\Kit\Features\SessionUi\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/**
 * Keeps a visit's flash (its toast) for the page it was meant for. Laravel's flash lives for one more request, so a background request on the same
 * session (polling, a heartbeat, another tab) between a write's redirect and the page's own GET would use it up. Only a request that renders a page
 * uses the flash: an Inertia visit, partial reloads included, or a document load. A browser fetch or XHR (Sec-Fetch-Dest: empty without X-Inertia)
 * passes it on. A request without Sec-Fetch-Dest (tests, older clients) behaves as before.
 */
final class KeepFlashForThePage
{
    public function handle(Request $request, Closure $next): mixed
    {
        $response = $next($request);
        if ($request->hasSession() && $request->header('X-Inertia') === null && $request->header('Sec-Fetch-Dest') === 'empty') {
            $request->session()->reflash();
        }

        return $response;
    }
}
