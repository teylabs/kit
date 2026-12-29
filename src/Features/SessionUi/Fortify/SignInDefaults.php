<?php

namespace Tey\Kit\Features\SessionUi\Fortify;

use Illuminate\Auth\Middleware\RequirePassword;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Http\Request;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\RateLimiter;
use Laravel\Fortify\Features;
use Laravel\Fortify\Fortify;
use Laravel\Fortify\LoginRateLimiter as FortifyLoginRateLimiter;
use Tey\Kit\Features\SessionUi\Http\Middleware\NoIndex;

/**
 * What the sign-in holds to whatever Fortify config the app has. The kit's Fortify defaults (config/defaults/fortify.php) are skipped whole when the app has its
 * own config/fortify.php, so a partial one (only `middleware`, say) left every other key to Fortify's package defaults: registration on and no rate limits.
 *
 * - Registration is on only when the app's own config/fortify.php lists Features::registration() in `features`.
 * - Sign-in, two-factor and passkeys are rate limited: an empty fortify.limiters.<name> names the kit's limiter, defined as Fortify's install stub defines it
 *   (5 a minute for login and two-factor, 10 for passkeys), sign-in keyed by the typed email alone. An app's own limiter name, or its own RateLimiter::for()
 *   of that name, wins. Fortify's own LoginRateLimiter, which still counts failed sign-ins, is keyed the same way (LoginRateLimiter), unless the app binds its own.
 * - Fortify's routes send `X-Robots-Tag: noindex, nofollow` (NoIndex, appended to fortify.middleware), unless the response already has one.
 * - With two-factor on, Fortify's own setup routes (turn on and off, confirm, the QR code, the secret key, recovery codes) ask for a fresh password
 *   (`password.confirm`): fortify-options.two-factor-authentication.confirmPassword is true whatever the app's Features::twoFactorAuthentication() passed,
 *   an explicit false included. Those routes do what the Security page does behind a password since 0.192.0, so a stolen session must not reach them on
 *   sign-in alone. kit:preflight fails in production on any of them still without it (unconfirmedTwoFactorRoutes(): an app's own copies of the routes).
 *
 * Settled as the app boots (session-ui's provider), after every provider has registered and before Fortify defines its routes in its boot.
 */
final class SignInDefaults
{
    public static function settle(Application $app): void
    {
        $config = $app->make('config');
        if (! in_array(Features::registration(), self::ownFeatures($app), true)) {
            $config->set('fortify.features', array_values(array_filter((array) $config->get('fortify.features', []), fn (mixed $feature): bool => $feature !== Features::registration())));
        }
        // After ownFeatures(), whose require of the app's file runs its Features::twoFactorAuthentication($options) again and so rewrites fortify-options.
        if (Features::enabled(Features::twoFactorAuthentication())) {
            $config->set('fortify-options.two-factor-authentication.confirmPassword', true);
        }
        foreach (['login', 'two-factor', 'passkeys'] as $name) {
            if (! $config->get('fortify.limiters.'.$name)) {
                $config->set('fortify.limiters.'.$name, $name);
            }
        }
        // Fortify still counts each failed sign-in on its own LoginRateLimiter, keyed by account (`user:<id>`) or by the raw typed email: keyed as the kit's
        // limiter instead, so a custom pipeline's EnsureLoginIsNotThrottled or a limiter on throttleKeyFor() gets it too. An app's own binding wins.
        if (! $app->bound(FortifyLoginRateLimiter::class)) {
            $app->bind(FortifyLoginRateLimiter::class, LoginRateLimiter::class);
        }
        $middleware = (array) $config->get('fortify.middleware', ['web']);
        if (! in_array(NoIndex::class, $middleware, true)) {
            $config->set('fortify.middleware', [...$middleware, NoIndex::class]);
        }
    }

    /** The kit's limiters, once every provider has booted: a name the app defined itself is left alone. */
    public static function defineLimiters(): void
    {
        $limits = [
            // By the typed username, trimmed and lowercased (any with a character outside a-z0-9@._+- as `*`), and the address (loginKey); never by the account it names. Fortify 1.45's throttleKeyFor() keys a
            // registered email by user id and an unknown one by the typed string, so with an exact-match lookup (PostgreSQL) a case variant reached a fresh
            // bucket only for a real account, which told the two apart, and a typed `user:<id>` filled that person's bucket. The `email:` prefix keeps any
            // typed value apart from every other key.
            'login' => fn (Request $request): Limit => Limit::perMinute(5)->by(self::loginKey($request)),
            // By the person being challenged, as Fortify's stub keys it; with no sign-in pending (no login.id) by the address instead, never an empty key, which
            // every such request would share: a few junk requests would then lock everyone out of two-factor.
            'two-factor' => fn (Request $request): Limit => Limit::perMinute(5)->by(self::twoFactorKey($request)),
            'passkeys' => fn (Request $request): Limit => Limit::perMinute(10)->by(($request->input('credential.id') ?: $request->session()->getId()).'|'.$request->ip()),
        ];
        foreach ($limits as $name => $limit) {
            if (RateLimiter::limiter($name) === null) {
                RateLimiter::for($name, $limit);
            }
        }
    }

    /**
     * The sign-in's throttle key, for the `login` limiter and Fortify's own LoginRateLimiter alike: the typed username, trimmed and lowercased, when it is a
     * plain email (a-z, 0-9 and @._+-), any other as `*`, and the address, hashed. MySQL's and MariaDB's *_ci collations ignore marks such as U+200B, U+034F
     * and U+064E and match symbols such as U+212C to `b`, so such a variant finds the account yet no PHP folding is sure to give it the plain email's key:
     * each would get 5 fresh tries. The cost is that every other try from one address (non-ASCII, or ASCII such as o'brien@) shares one bucket, and an
     * account gets up to 10 a minute per address (its own bucket and `*`). Empty input keeps its own per-address bucket. Hashed so no typed length reaches
     * a cache key (Fortify's LoginRateLimiter uses it as one; a database store's key column is 255 characters). Not covered: Lithuanian collations (i = y)
     * and Roman ones (i = j, u = v) match plain ASCII variants such as kim@ and kym@ to one account, which key apart there; no default Laravel, MySQL or
     * MariaDB collation does.
     */
    public static function loginKey(Request $request): string
    {
        $username = $request->input(Fortify::username());
        $email = strtolower(trim(is_string($username) ? $username : ''));

        return 'kit-login:'.hash('sha256', 'email:'.(preg_match('/\A[a-z0-9@._+-]*\z/', $email) === 1 ? $email : '*').'|'.$request->ip());
    }

    private static function twoFactorKey(Request $request): string
    {
        $id = $request->hasSession() ? $request->session()->get('login.id') : null;

        return is_scalar($id) && (string) $id !== '' ? 'login:'.$id : 'ip:'.($request->ip() ?: 'unknown');
    }

    /** @return list<string> Fortify's two-factor setup routes (by name, wherever they are defined) that take no `password.confirm`, as "METHOD /uri". */
    public static function unconfirmedTwoFactorRoutes(Router $router): array
    {
        $names = ['two-factor.enable', 'two-factor.confirm', 'two-factor.disable', 'two-factor.qr-code', 'two-factor.secret-key', 'two-factor.recovery-codes', 'two-factor.regenerate-recovery-codes'];
        $unconfirmed = [];
        foreach ($router->getRoutes()->getRoutes() as $route) {
            // As the router runs it: groups expanded, aliases resolved, withoutMiddleware() taken out (gatherMiddleware() keeps what that removes).
            $confirmed = array_filter($router->gatherRouteMiddleware($route), fn (mixed $middleware): bool => is_string($middleware) && in_array(explode(':', $middleware)[0], ['password.confirm', RequirePassword::class], true));
            if (in_array($route->getName(), $names, true) && $confirmed === []) {
                $unconfirmed[] = implode('|', array_diff($route->methods(), ['HEAD'])).' /'.ltrim($route->uri(), '/');
            }
        }

        return $unconfirmed;
    }

    /** @return list<mixed> The `features` the app's own config/fortify.php lists (none without the file or the key). */
    private static function ownFeatures(Application $app): array
    {
        $path = $app->configPath('fortify.php');
        $own = is_file($path) ? require $path : null;

        return is_array($own) ? array_values((array) ($own['features'] ?? [])) : [];
    }
}
