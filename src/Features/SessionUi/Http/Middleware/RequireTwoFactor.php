<?php

namespace Tey\Kit\Features\SessionUi\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use InvalidArgumentException;
use Laravel\Fortify\Features;
use RuntimeException;
use Tey\Kit\Features\Core\Users;

/**
 * `kit.two_factor.required`: a signed-in person without a confirmed authenticator is sent to Security first, from every page. Off (the default), and for a guest,
 * it does nothing. What enrolment needs still passes, so it can't loop: Security itself, its two-factor and recovery-code actions, signing out, switching
 * account, password confirmation, and Fortify's own two-factor and email-verification routes. A JSON request is refused with a 403. Fails closed: a setting that
 * isn't true or false, Fortify's two-factor feature off, a user model without its trait, or no Security route stops the request.
 */
final class RequireTwoFactor
{
    /** Routes that pass by name: Fortify's (under any prefix it has), and session-ui's switch account. */
    private const array NAMES = ['logout', 'account.switch', 'password.confirm', 'password.confirm.store', 'password.confirmation', 'two-factor.*', 'verification.*'];

    /** Security's own paths that pass, below its page. */
    private const array ACTIONS = ['two-factor', 'recovery-codes'];

    public function handle(Request $request, Closure $next): mixed
    {
        $required = config('kit.two_factor.required', false);
        if (! is_bool($required)) {
            throw new InvalidArgumentException('kit.two_factor.required must be true or false, '.get_debug_type($required).' given.');
        }
        if (! $required) {
            return $next($request);
        }
        $user = $request->user('web');
        if (! Users::is($user)) {
            return $next($request);
        }
        if (! Features::enabled(Features::twoFactorAuthentication()) || ! method_exists($user, 'twoFactorQrCodeSvg')) {
            throw new RuntimeException('kit.two_factor.required needs Fortify\'s twoFactorAuthentication feature and the TwoFactorAuthenticatable trait on the user model.');
        }
        if ($user->two_factor_secret !== null && $user->two_factor_confirmed_at !== null) {
            return $next($request);
        }
        $name = config('kit.routes.session-ui.name', '').'me.security';
        if (! app('router')->has($name)) {
            throw new RuntimeException('kit.two_factor.required needs the Security page (route '.$name.'), and session-ui\'s routes are off.');
        }
        $security = '/'.trim((string) parse_url(route($name), PHP_URL_PATH), '/');
        $path = '/'.trim($request->path(), '/');
        if ($path === $security || (str_starts_with($path, $security.'/') && in_array(substr($path, strlen($security) + 1), self::ACTIONS, true)) || $request->routeIs(...self::NAMES)) {
            return $next($request);
        }
        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['message' => 'Turn on two-factor authentication to continue.'], 403);
        }
        $request->session()->flash('account_notice', 'Turn on two-factor authentication to continue.');

        return redirect()->to($security, $request->isMethod('GET') ? 302 : 303);
    }
}
