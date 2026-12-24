<?php

namespace Tey\Kit\Features\SessionUi\Fortify;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Laravel\Fortify\Features;
use Laravel\Fortify\Fortify;
use Tey\Kit\Features\SessionUi\Http\Middleware\NoIndex;

/**
 * What the sign-in holds to whatever Fortify config the app has. The kit's Fortify defaults (config/defaults/fortify.php) are skipped whole when the app has its
 * own config/fortify.php, so a partial one (only `middleware`, say) left every other key to Fortify's package defaults: registration on and no rate limits.
 *
 * - Registration is on only when the app's own config/fortify.php lists Features::registration() in `features`.
 * - Sign-in, two-factor and passkeys are rate limited: an empty fortify.limiters.<name> names the kit's limiter, defined as Fortify's install stub defines it
 *   (5 a minute for login and two-factor, 10 for passkeys), sign-in keyed by the typed email alone. An app's own limiter name, or its own RateLimiter::for()
 *   of that name, wins.
 * - Fortify's routes send `X-Robots-Tag: noindex, nofollow` (NoIndex, appended to fortify.middleware), unless the response already has one.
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
        foreach (['login', 'two-factor', 'passkeys'] as $name) {
            if (! $config->get('fortify.limiters.'.$name)) {
                $config->set('fortify.limiters.'.$name, $name);
            }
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
            // By the typed username, trimmed and case- and accent-folded, and the address; never by the account it names. Fortify 1.45's throttleKeyFor() keys a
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

    private static function loginKey(Request $request): string
    {
        $username = $request->input(Fortify::username());

        return 'email:'.Str::transliterate(Str::lower(trim(is_string($username) ? $username : ''))).'|'.$request->ip();
    }

    private static function twoFactorKey(Request $request): string
    {
        $id = $request->hasSession() ? $request->session()->get('login.id') : null;

        return is_scalar($id) && (string) $id !== '' ? 'login:'.$id : 'ip:'.($request->ip() ?: 'unknown');
    }

    /** @return list<mixed> The `features` the app's own config/fortify.php lists (none without the file or the key). */
    private static function ownFeatures(Application $app): array
    {
        $path = $app->configPath('fortify.php');
        $own = is_file($path) ? require $path : null;

        return is_array($own) ? array_values((array) ($own['features'] ?? [])) : [];
    }
}
