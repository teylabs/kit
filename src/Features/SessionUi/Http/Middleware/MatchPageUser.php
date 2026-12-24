<?php

namespace Tey\Kit\Features\SessionUi\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Tey\Kit\Features\Core\StalePage;
use Tey\Kit\Features\Core\Users;

/**
 * A write (not a GET) from a page drawn for another person than the session's (the `X-Kit-Page-User` header, from the `kitSession` share) is refused 409
 * `session_changed` (StalePage), before any route runs: someone signed in as another person in another tab of the same browser, so the page's form must
 * not be saved as them. With no one signed in the request goes on, so `auth` decides (core answers an Inertia write there 419) and a public route stays
 * public. A request without the header is not checked. Sign out (Fortify's `logout` route) from such a tab is refused too, so a stale tab never signs the
 * other person out, with its own line: nothing was being saved there.
 */
final class MatchPageUser
{
    private const SIGN_OUT_MESSAGE = 'This tab belongs to another sign-in, so it didn\'t sign anyone out. Reload the page.';

    public function handle(Request $request, Closure $next): mixed
    {
        $drawn = StalePage::drawn($request, StalePage::USER_HEADER);
        $user = $drawn === null || ! $request->hasSession() ? null : $request->user('web');
        if (Users::is($user) && ! hash_equals((string) $user->getAuthIdentifier(), $drawn)) {
            return StalePage::refuse(StalePage::SESSION_CHANGED, $request, $request->routeIs('logout') ? self::SIGN_OUT_MESSAGE : null);
        }

        return $next($request);
    }
}
