<?php

namespace Tey\Kit\Features\SessionUi\Fortify;

use Illuminate\Http\Request;
use Laravel\Fortify\LoginRateLimiter as FortifyLoginRateLimiter;

/**
 * Fortify's LoginRateLimiter keyed as the kit's `login` limiter (SignInDefaults::loginKey()): never by the account the email names, and never by the typed
 * text itself. Fortify's own looks the account up (a `user:<id>` key, an existence signal) and keys an unknown email by its raw text, which a long one turns
 * into a cache key too long for a database store. Bound in its place by SignInDefaults unless the app binds its own.
 */
final class LoginRateLimiter extends FortifyLoginRateLimiter
{
    protected function throttleKey(Request $request)
    {
        return SignInDefaults::loginKey($request);
    }
}
