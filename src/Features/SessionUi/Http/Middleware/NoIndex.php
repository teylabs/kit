<?php

namespace Tey\Kit\Features\SessionUi\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Keeps the sign-in pages out of search results: Fortify's routes answer with `X-Robots-Tag: noindex, nofollow` (SignInDefaults puts this on fortify.middleware).
 * A response that already carries an X-Robots-Tag (the app's own middleware, or a controller's) keeps it.
 */
final class NoIndex
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        if (! $response->headers->has('X-Robots-Tag')) {
            $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
        }

        return $response;
    }
}
