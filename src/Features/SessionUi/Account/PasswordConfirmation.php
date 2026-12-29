<?php

namespace Tey\Kit\Features\SessionUi\Account;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/** The password asked for again before a sensitive account change (two-factor, recovery codes, signing out other sessions). */
final class PasswordConfirmation
{
    /** Refuses the request unless it carries the person's password; when it does, the session remembers when (Laravel's `auth.password_confirmed_at`). */
    public static function require(Request $request, Authenticatable $user): void
    {
        $password = (string) $request->input('password', '');

        if ($password === '' || ! Hash::check($password, (string) $user->getAuthPassword())) {
            throw ValidationException::withMessages(['password' => $password === '' ? 'Enter your password to continue.' : 'That password is not right.']);
        }
        if ($request->hasSession()) {
            $request->session()->passwordConfirmed();
        }
    }

    /** Whether the password was confirmed within `auth.password_timeout` seconds (Laravel's default, 10800), as RequirePassword reads it. No time, no session: false. */
    public static function recent(Request $request): bool
    {
        if (! $request->hasSession()) {
            return false;
        }
        $at = (int) $request->session()->get('auth.password_confirmed_at', 0);

        return $at > 0 && time() - $at <= (int) config('auth.password_timeout', 10800);
    }
}
