<?php

namespace Tey\Kit\Features\SessionUi\Http;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Actions\ConfirmTwoFactorAuthentication;
use Laravel\Fortify\Actions\DisableTwoFactorAuthentication;
use Laravel\Fortify\Actions\EnableTwoFactorAuthentication;
use Tey\Kit\Features\Core\Users;
use Tey\Kit\Features\SessionUi\Account\PasswordConfirmation;

/**
 * Two-factor authentication on /me/security, through Fortify's own actions. Turning it on, confirming it and turning it off each ask for the password
 * again; the code from the authenticator app turns it on for real (until then it is only waiting), and the recovery codes are shown once.
 */
class TwoFactorController
{
    /** The session key Turn on stamps, so Security shows the new secret for `auth.password_timeout`. The kit's own: never Laravel's or Fortify's password confirmation. */
    public const SHOWN_AT = 'kit.two_factor.shown_at';

    /** Start: a secret and its QR code, waiting for a code. Never over a confirmed one: a new secret would no longer match the person's app. */
    public function store(Request $request, EnableTwoFactorAuthentication $enable): mixed
    {
        $user = $this->user($request);
        PasswordConfirmation::require($request, $user);
        if ($user->two_factor_confirmed_at !== null) {
            return $request->expectsJson() ? response()->json(['state' => 'on'], 409) : back();
        }
        $enable($user, true);
        $request->session()->put(self::SHOWN_AT, time());

        return $request->expectsJson() ? response()->json(['state' => 'pending'], 201) : back();
    }

    /** Whether Turn on ran with the password within `auth.password_timeout` seconds (Laravel's default, 10800) in this session; no stamp, false. */
    public static function revealed(Request $request): bool
    {
        $at = $request->hasSession() ? (int) $request->session()->get(self::SHOWN_AT, 0) : 0;

        return $at > 0 && time() - $at <= (int) config('auth.password_timeout', 10800);
    }

    /** Confirm: the password again, and the code proves the app is set up; then it is on, and the recovery codes are shown. */
    public function update(Request $request, ConfirmTwoFactorAuthentication $confirm): mixed
    {
        $user = $this->user($request);
        PasswordConfirmation::require($request, $user);
        $request->validate(['code' => ['required', 'string', 'max:20']]);
        try {
            $confirm($user, str_replace(' ', '', (string) $request->input('code')));
        } catch (ValidationException $e) {
            // Fortify names an error bag for its own forms; the page's form reads the default one.
            throw ValidationException::withMessages($e->errors());
        }
        $request->session()->flash('recovery_codes', $user->fresh()->recoveryCodes());

        return $request->expectsJson() ? response()->json(['state' => 'on', 'recovery_codes' => $user->fresh()->recoveryCodes()]) : back();
    }

    public function destroy(Request $request, DisableTwoFactorAuthentication $disable): mixed
    {
        $user = $this->user($request);
        PasswordConfirmation::require($request, $user);
        $disable($user);

        return $request->expectsJson() ? response()->json(['state' => 'off']) : back();
    }

    private function user(Request $request): Model
    {
        $user = $request->user('web');
        abort_unless(Users::is($user) && method_exists($user, 'twoFactorQrCodeSvg'), 404);

        return $user;
    }
}
