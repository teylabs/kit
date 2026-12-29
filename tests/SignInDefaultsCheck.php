<?php

// The sign-in's defaults on a core, shell and session-ui host, whatever Fortify config it has: registration off unless the app's own config/fortify.php lists it,
// the 6th sign-in and the 6th two-factor attempt in a minute refused with a 429, and noindex on the sign-in pages. Each host boots in its own process:
// `none` (no config/fortify.php), `partial` (a config/fortify.php with only `middleware`, which left every other key to Fortify's defaults before 0.138.1), and
// `own` (the app opts in to registration, names its own login limiter, defines its own `two-factor` one and sends its own X-Robots-Tag: each is kept),
// `confirm` (Features::twoFactorAuthentication(['confirm' => true]) without confirmPassword) and `opt-out` (confirmPassword false). On every host with
// two-factor on, Fortify's own two-factor setup routes refuse a stolen session (signed in, no fresh password) with a 423; on v0.193.0 every host but `none`
// answered it, and kit:preflight's probe names an app's own copy of one without `password.confirm`, or with it taken off by withoutMiddleware().
// Fortify registers before the kit, as package discovery orders them. SQLite memory, real Fortify and Inertia, synthetic users; no network, no browser.
use Illuminate\Auth\AuthServiceProvider;
use Illuminate\Auth\Middleware\Authenticate;
use Illuminate\Auth\Middleware\RedirectIfAuthenticated;
use Illuminate\Auth\Middleware\RequirePassword;
use Illuminate\Auth\Passwords\PasswordResetServiceProvider;
use Illuminate\Bus\BusServiceProvider;
use Illuminate\Cache\CacheServiceProvider;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Config\Repository;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Cookie\CookieServiceProvider;
use Illuminate\Database\DatabaseServiceProvider;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Encryption\EncryptionServiceProvider;
use Illuminate\Events\EventServiceProvider;
use Illuminate\Filesystem\FilesystemServiceProvider;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Foundation\Exceptions\Handler;
use Illuminate\Foundation\Providers\FoundationServiceProvider;
use Illuminate\Hashing\HashServiceProvider;
use Illuminate\Http\Request;
use Illuminate\Mail\MailServiceProvider;
use Illuminate\Notifications\NotificationServiceProvider;
use Illuminate\Pipeline\PipelineServiceProvider;
use Illuminate\Queue\QueueServiceProvider;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Routing\RoutingServiceProvider;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Session\SessionServiceProvider;
use Illuminate\Support\Facades\Facade;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Illuminate\Translation\TranslationServiceProvider;
use Illuminate\Validation\ValidationServiceProvider;
use Illuminate\View\ViewServiceProvider;
use Inertia\ServiceProvider;
use Laravel\Fortify\Contracts\CreatesNewUsers;
use Laravel\Fortify\Features;
use Laravel\Fortify\FortifyServiceProvider;
use Laravel\Fortify\TwoFactorAuthenticatable;
use Monolog\Handler\NullHandler;
use PragmaRX\Google2FA\Google2FA;
use Spatie\LaravelData\LaravelDataServiceProvider;
use Symfony\Component\HttpFoundation\Response;
use Tey\Kit\Features\FeaturesServiceProvider;
use Tey\Kit\Features\SessionUi\Fortify\SignInDefaults;
use Tey\Kit\Features\SessionUi\Http\Middleware\HandleInertiaRequests;
use Tey\Mod\ModServiceProvider;

$loader = require $argv[1];
$loader->addPsr4('Tey\\Kit\\', dirname(__DIR__).'/src', true);

function check(bool $ok, string $message): void
{
    if (! $ok) {
        throw new RuntimeException($message);
    }
    echo 'PASS '.$message."\n";
}

// The runner: each host in its own process, so no Fortify, facade or rate limiter state crosses from one host to the next.
if (! isset($argv[2])) {
    foreach (['none', 'partial', 'own', 'confirm', 'opt-out'] as $host) {
        passthru(escapeshellarg(PHP_BINARY).' '.escapeshellarg(__FILE__).' '.escapeshellarg($argv[1]).' '.$host, $status);
        if ($status !== 0) {
            fwrite(STDERR, 'FAIL the '.$host." host\n");
            exit(1);
        }
    }
    echo "Sign-in defaults: five synthetic hosts (no Fortify config, a partial one, the app's own, two-factor without confirmPassword, and with it false), HTTP on SQLite memory with real Fortify and Inertia. No browser or consumer acceptance.\n";
    exit(0);
}

/** The host's own user: a plain Laravel user with Fortify's two-factor columns. */
class SignInUser extends Authenticatable
{
    use TwoFactorAuthenticatable;

    protected $table = 'users';

    protected $guarded = [];
}

/** The `own` host's robots header, on fortify.middleware. */
class AppRobots
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        $response->headers->set('X-Robots-Tag', 'noarchive');

        return $response;
    }
}

$host = $argv[2];
try {
    $root = sys_get_temp_dir().'/kit-sign-in-defaults-'.bin2hex(random_bytes(8));
    register_shutdown_function(fn () => exec('rm -rf '.escapeshellarg($root)));
    foreach (['bootstrap/cache', 'config', 'storage/framework/views'] as $dir) {
        mkdir($root.'/'.$dir, 0700, true);
    }
    // The app's Inertia root view: a refused POST (a 429) renders the kit's error page, session-ui's since 0.152.0, as a full page.
    mkdir($root.'/resources/views', 0700, true);
    file_put_contents($root.'/resources/views/app.blade.php', '<div id="app" data-page="{{ json_encode($page) }}"></div>');
    // The app's config/fortify.php, as the app wrote it (none for `none`): the kit's own defaults are skipped beside it.
    $fortify = match ($host) {
        'none' => null,
        'partial' => ['middleware' => ['web']],
        'own' => ['middleware' => ['web', AppRobots::class], 'limiters' => ['login' => 'app-login', 'two-factor' => 'two-factor'], 'features' => [Features::registration(), Features::twoFactorAuthentication()]],
        'confirm', 'opt-out' => null,
    };
    if ($fortify !== null) {
        file_put_contents($root.'/config/fortify.php', '<?php return '.var_export($fortify, true).';');
    }
    // `confirm` and `opt-out` write theirs as an app does: Features::twoFactorAuthentication($options) records the options in fortify-options as the file loads.
    $twoFactorOptions = match ($host) {
        'confirm' => "['confirm' => true]",
        'opt-out' => "['confirm' => true, 'confirmPassword' => false]",
        default => null,
    };
    if ($twoFactorOptions !== null) {
        file_put_contents($root.'/config/fortify.php', '<?php use Laravel\\Fortify\\Features; return [\'middleware\' => [\'web\'], \'features\' => [Features::resetPasswords(), Features::updatePasswords(), Features::twoFactorAuthentication('.$twoFactorOptions.')]];');
    }

    $app = new Application($root);
    $app->useStoragePath($root.'/storage');
    $app->singleton(Illuminate\Contracts\Http\Kernel::class, Illuminate\Foundation\Http\Kernel::class);
    $app->singleton(ExceptionHandler::class, Handler::class);
    $app->instance('env', 'testing');
    $app->instance('config', new Repository([
        'app' => ['name' => 'Northwind Farms', 'url' => 'https://kit.test', 'locale' => 'en', 'key' => 'base64:'.base64_encode(random_bytes(32)), 'cipher' => 'AES-256-CBC', 'debug' => false, 'env' => 'testing'],
        'auth' => ['defaults' => ['guard' => 'web', 'passwords' => 'users'], 'guards' => ['web' => ['driver' => 'session', 'provider' => 'users']], 'providers' => ['users' => ['driver' => 'eloquent', 'model' => SignInUser::class]], 'passwords' => ['users' => ['provider' => 'users', 'table' => 'password_reset_tokens', 'expire' => 60, 'throttle' => 60]]],
        // The database store, as CACHE_STORE=database: its key column is 255 characters (PostgreSQL and MySQL refuse a longer key; SQLite stores it).
        'cache' => ['default' => 'database', 'stores' => ['database' => ['driver' => 'database', 'connection' => 'testing', 'table' => 'cache', 'lock_table' => 'cache_locks']], 'prefix' => ''],
        'session' => ['driver' => 'array', 'lifetime' => 120, 'cookie' => 's', 'path' => '/', 'domain' => null, 'secure' => false, 'http_only' => true, 'same_site' => 'lax', 'partitioned' => false, 'lottery' => [0, 100], 'expire_on_close' => false, 'encrypt' => false],
        'view' => ['paths' => [$root.'/resources/views'], 'compiled' => $root.'/storage/framework/views'],
        'database' => ['default' => 'testing', 'connections' => ['testing' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '', 'foreign_key_constraints' => true]]],
        'kit' => ['features' => ['core', 'shell', 'session-ui'], 'models' => ['user' => SignInUser::class]],
        'queue' => ['default' => 'sync', 'connections' => ['sync' => ['driver' => 'sync']]], 'mail' => ['default' => 'array', 'mailers' => ['array' => ['transport' => 'array']], 'from' => ['address' => 'kit@example.test', 'name' => 'Kit']],
        'logging' => ['default' => 'null', 'channels' => ['null' => ['driver' => 'monolog', 'handler' => NullHandler::class]]],
        ...($fortify === null ? [] : ['fortify' => $fortify]),
    ]));
    if ($twoFactorOptions !== null) {
        $app['config']->set('fortify', require $root.'/config/fortify.php');
    }
    $app->instance('request', Request::create('https://kit.test'));
    Facade::clearResolvedInstances();
    Facade::setFacadeApplication($app);
    foreach ([
        EventServiceProvider::class, FoundationServiceProvider::class, FilesystemServiceProvider::class, CacheServiceProvider::class,
        DatabaseServiceProvider::class, RoutingServiceProvider::class, AuthServiceProvider::class,
        SessionServiceProvider::class, ViewServiceProvider::class, TranslationServiceProvider::class,
        ValidationServiceProvider::class, EncryptionServiceProvider::class, CookieServiceProvider::class,
        BusServiceProvider::class, HashServiceProvider::class, PipelineServiceProvider::class, QueueServiceProvider::class,
        ModServiceProvider::class, LaravelDataServiceProvider::class, FortifyServiceProvider::class, FeaturesServiceProvider::class, ServiceProvider::class,
        NotificationServiceProvider::class, MailServiceProvider::class, PasswordResetServiceProvider::class,
    ] as $provider) {
        $app->register($provider);
    }
    $app->make(Illuminate\Contracts\Http\Kernel::class)->setMiddlewareGroups(['web' => [StartSession::class, HandleInertiaRequests::class]]);
    if ($host === 'own') {
        // The app's own sign-up action and limiters, as Fortify's install stub has its FortifyServiceProvider define them: a provider that boots after the kit's.
        $app->booted(function (): void {
            app()->singleton(CreatesNewUsers::class, fn () => new class implements CreatesNewUsers
            {
                public function create(array $input)
                {
                    return SignInUser::create(['name' => $input['name'], 'email' => $input['email'], 'password' => Hash::make($input['password'])]);
                }
            });
            RateLimiter::for('app-login', fn (Request $request): Limit => Limit::perMinute(2)->by((string) $request->input('email')));
            RateLimiter::for('two-factor', fn (Request $request): Limit => Limit::perMinute(3)->by((string) $request->session()->get('login.id')));
        });
    }
    $app->boot();
    foreach (['auth' => Authenticate::class, 'throttle' => ThrottleRequests::class, 'guest' => RedirectIfAuthenticated::class, 'password.confirm' => RequirePassword::class] as $alias => $middleware) {
        $app['router']->aliasMiddleware($alias, $middleware);
    }
    $app['translator']->addNamespace('kit', dirname(__DIR__).'/lang');

    Schema::create('users', function (Blueprint $table) {
        $table->id();
        $table->string('name');
        $table->string('email')->unique();
        $table->timestamp('email_verified_at')->nullable();
        $table->string('password')->nullable();
        $table->text('two_factor_secret')->nullable();
        $table->text('two_factor_recovery_codes')->nullable();
        $table->timestamp('two_factor_confirmed_at')->nullable();
        $table->rememberToken();
        $table->timestamps();
    });
    Schema::create('cache', function (Blueprint $table) {
        $table->string('key')->primary();
        $table->mediumText('value');
        $table->integer('expiration')->index();
    });
    Schema::create('cache_locks', function (Blueprint $table) {
        $table->string('key')->primary();
        $table->string('owner');
        $table->integer('expiration')->index();
    });
    (require dirname(__DIR__).'/vendor/spatie/laravel-medialibrary/database/migrations/create_media_table.php.stub')->up();
    $migrations = glob(dirname(__DIR__).'/database/migrations/{core,shell,session-ui}/*.php', GLOB_BRACE);
    usort($migrations, fn (string $a, string $b): int => strcmp(basename($a), basename($b)));
    foreach ($migrations as $file) {
        (require $file)->up();
    }
    $app['router']->getRoutes()->refreshNameLookups();
    $user = SignInUser::create(['name' => 'Ada Example', 'email' => 'ada@example.test', 'email_verified_at' => now(), 'password' => Hash::make('a long passphrase'), 'two_factor_secret' => encrypt((new Google2FA)->generateSecretKey()), 'two_factor_confirmed_at' => now()]);

    $session = $app['session']->driver();
    $dispatch = function (string $method, string $uri, array $data = [], array $put = [], string $ip = '127.0.0.1', array $server = []) use ($app, $session): Response {
        $session->flush();
        foreach ($put as $key => $value) {
            $session->put($key, $value);
        }
        $request = Request::create('https://kit.test'.$uri, $method, $data, server: $server + ['REMOTE_ADDR' => $ip] + ($method === 'GET' && $server === [] ? ['HTTP_X_INERTIA' => 'true', 'HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest'] : []));
        $request->setLaravelSession($session);
        $app->instance('request', $request);
        try {
            return $app['router']->dispatch($request);
        } catch (Throwable $error) {
            return $app->make(ExceptionHandler::class)->render($request, $error);
        }
    };
    // The statuses of `$times` attempts in a row: a refused one is a 429.
    $attempts = function (int $times, string $uri, array $data, array $put = [], string $ip = '127.0.0.1') use ($dispatch): array {
        $statuses = [];
        for ($i = 0; $i < $times; $i++) {
            $statuses[] = $dispatch('POST', $uri, $data, $put, $ip)->getStatusCode();
        }

        return $statuses;
    };
    $wrongPassword = ['email' => 'ada@example.test', 'password' => 'not the passphrase'];
    $wrongCode = ['code' => '000000'];
    $challenged = ['login.id' => $user->id, 'login.remember' => false];

    // A stolen session: signed in, with no password confirmed in it, or one confirmed longer ago than the 3-hour timeout. Every Fortify two-factor setup
    // route answers it with a 423 (JSON) and changes nothing; with a fresh confirmation each answers, and turning two-factor off works.
    check(Features::enabled(Features::twoFactorAuthentication()), $host.': two-factor is on');
    $app['auth']->forgetGuards();
    $signedIn = [auth('web')->getName() => $user->id];
    $json = ['HTTP_ACCEPT' => 'application/json'];
    $setup = [['GET', '/user/two-factor-qr-code'], ['GET', '/user/two-factor-secret-key'], ['GET', '/user/two-factor-recovery-codes'], ['POST', '/user/two-factor-recovery-codes'], ['POST', '/user/confirmed-two-factor-authentication'], ['POST', '/user/two-factor-authentication'], ['DELETE', '/user/two-factor-authentication']];
    $before = $user->fresh()->only(['two_factor_secret', 'two_factor_recovery_codes', 'two_factor_confirmed_at']);
    foreach (['none' => $signedIn, 'stale' => $signedIn + ['auth.password_confirmed_at' => time() - 3 * 3600 - 60]] as $confirmed => $put) {
        $statuses = array_map(fn (array $route): int => $dispatch($route[0], $route[1], ['code' => '000000'], $put, '127.0.0.1', $json)->getStatusCode(), $setup);
        check($statuses === array_fill(0, count($setup), 423) && $user->fresh()->only(array_keys($before)) == $before, $host.': a stolen session with '.($confirmed === 'none' ? 'no password confirmed' : 'a password confirmed over 3 hours ago').' gets a 423 from each of Fortify\'s two-factor setup routes, and two-factor is unchanged ('.json_encode($statuses).')');
    }
    $fresh = array_map(fn (array $route): int => $dispatch($route[0], $route[1], ['code' => '000000'], $signedIn + ['auth.password_confirmed_at' => time()], '127.0.0.1', $json)->getStatusCode(), $setup);
    check(array_filter($fresh, fn (int $status): bool => $status === 423 || $status >= 500) === [] && $user->fresh()->two_factor_secret === null, $host.': with the password just confirmed each answers, and DELETE turns two-factor off ('.json_encode($fresh).')');
    SignInUser::query()->whereKey($user->id)->update($before);
    $app['auth']->forgetGuards();
    $probe = $app->make('kit.two-factor-unconfirmed');
    check($probe() === [] && SignInDefaults::unconfirmedTwoFactorRoutes($app['router']) === [], $host.': kit:preflight\'s probe finds every two-factor setup route behind password.confirm');
    $app['router']->delete('/account/two-factor', fn () => 'off')->middleware('auth:web')->name('two-factor.disable');
    check($probe() === ['DELETE /account/two-factor'], $host.': and names an app\'s own copy of one without it ('.json_encode($probe()).')');
    $app['router']->get('/account/two-factor-secret', fn () => 'secret')->middleware(['auth:web', 'password.confirm'])->withoutMiddleware('password.confirm')->name('two-factor.secret-key');
    check($probe() === ['DELETE /account/two-factor', 'GET /account/two-factor-secret'], $host.': and one that lists password.confirm but takes it off with withoutMiddleware() ('.json_encode($probe()).')');
    if ($host === 'confirm' || $host === 'opt-out') {
        exit(0);
    }

    if ($host === 'own') {
        check(Features::enabled(Features::registration()) && $dispatch('GET', '/register')->getStatusCode() === 200, 'an app that lists registration in its own config/fortify.php keeps /register (200)');
        $created = $dispatch('POST', '/register', ['name' => 'Grace Example', 'email' => 'grace@example.test', 'password' => 'another long passphrase', 'password_confirmation' => 'another long passphrase']);
        check($created->getStatusCode() === 302 && SignInUser::query()->where('email', 'grace@example.test')->exists(), 'and signing up there creates the account with its CreatesNewUsers action ('.$created->getStatusCode().')');
        auth('web')->logout();
        $login = $attempts(3, '/login', $wrongPassword);
        check(config('fortify.limiters.login') === 'app-login' && $login === [302, 302, 429], 'its own login limiter (app-login, 2 a minute) is the one sign-in uses: the 3rd attempt is a 429 ('.json_encode($login).')');
        $twoFactor = $attempts(4, '/two-factor-challenge', $wrongCode, $challenged);
        check($twoFactor === [302, 302, 302, 429], 'its own `two-factor` limiter (3 a minute) wins over the kit\'s: the 4th code is a 429 ('.json_encode($twoFactor).')');
        $robots = $dispatch('GET', '/login')->headers->get('X-Robots-Tag');
        check($robots === 'noarchive', 'its own X-Robots-Tag on the sign-in page is kept ('.json_encode($robots).')');
        exit(0);
    }

    // No config/fortify.php, or one with only `middleware`: the kit's defaults hold.
    $register = $dispatch('GET', '/register')->getStatusCode();
    check(! Features::enabled(Features::registration()) && $register === 404 && $dispatch('POST', '/register', ['name' => 'Eve', 'email' => 'eve@example.test', 'password' => 'x', 'password_confirmation' => 'x'])->getStatusCode() !== 200 && SignInUser::query()->count() === 1, $host.': registration is off: GET /register is a 404 and posting it creates nothing ('.$register.')');
    $login = $attempts(6, '/login', $wrongPassword);
    check($login === [302, 302, 302, 302, 302, 429], $host.': the 6th sign-in attempt in a minute is a 429 ('.json_encode($login).')');
    check($dispatch('POST', '/login', ['email' => 'other@example.test', 'password' => 'x'])->getStatusCode() === 302, $host.': keyed by the typed email and address: another email still gets an answer');
    // Keyed by the typed email only, folded, never by the account it names: Fortify 1.45's throttleKeyFor() keys a registered email by user id and an
    // unknown one by the typed string, so with an exact-match lookup (SQLite here, PostgreSQL in production) case variants told the two apart, and a typed
    // `user:<id>` landed in that person's bucket. Each case from its own address, so no bucket carries over.
    $variants = fn (string $local): array => [strtoupper($local).'@EXAMPLE.TEST', ucfirst($local).'@Example.test', $local.'@Example.TEST', $local[0].strtoupper(substr($local, 1)).'@example.test', $local.'@EXAMPLE.test'];
    $folded = function (string $local, string $ip) use ($variants, $dispatch): array {
        $statuses = array_map(fn (string $email): int => $dispatch('POST', '/login', ['email' => $email, 'password' => 'not the passphrase'], [], $ip)->getStatusCode(), $variants($local));
        $statuses[] = $dispatch('POST', '/login', ['email' => $local.'@example.test', 'password' => 'not the passphrase'], [], $ip)->getStatusCode();

        return $statuses;
    };
    $registered = $folded('ada', '198.51.100.1');
    $unknown = $folded('aby', '198.51.100.2');
    check($registered === [302, 302, 302, 302, 302, 429] && $unknown === $registered, $host.': a registered and an unknown email throttle alike, case variants sharing one bucket ('.json_encode([$registered, $unknown]).')');
    // MySQL's and MariaDB's *_ci collations find bea@example.test from each of these (a zero-weight U+200B, U+05B1, U+064E or U+034F; U+212C or É matching b or e),
    // which no PHP folding is sure to match: on v0.186.0 each got its own 5 tries. Every non-ASCII email now shares one `*` bucket per address, apart from
    // the plain email's own (up to 10 tries in all, as the CHANGELOG says).
    SignInUser::create(['name' => 'Bea Example', 'email' => 'bea@example.test', 'password' => Hash::make('a long passphrase')]);
    $marked = function (string $local, string $ip) use ($dispatch, $attempts): array {
        [$b, $e, $rest] = str_split($local);
        $tries = ['ℬ'.$e.$rest, $b.$e."\u{200B}".$rest, $b."\u{05B1}".$e.$rest, $b.$e."\u{064E}".$rest, $b.'É'.$rest, $b.$e."\u{034F}".$rest, strtoupper($local)."\u{200B}"];
        $statuses = array_map(fn (string $email): int => $dispatch('POST', '/login', ['email' => $email.'@example.test', 'password' => 'not the passphrase'], [], $ip)->getStatusCode(), $tries);

        return [$statuses, $attempts(6, '/login', ['email' => $local.'@example.test', 'password' => 'not the passphrase'], [], $ip)];
    };
    $registered = $marked('bea', '198.51.100.6');
    $unknown = $marked('bez', '198.51.100.7');
    check($registered === [[302, 302, 302, 302, 302, 429, 429], [302, 302, 302, 302, 302, 429]] && $unknown === $registered, $host.': zero-weight marks and look-alike symbols share one `*` bucket, registered or not, and the plain email keeps its own ('.json_encode([$registered, $unknown]).')');
    $empty = $attempts(6, '/login', ['email' => '', 'password' => 'x'], [], '198.51.100.8');
    $elsewhere = $attempts(1, '/login', ['email' => '', 'password' => 'x'], [], '198.51.100.9');
    $star = $attempts(1, '/login', ['email' => "bea\u{200B}@example.test", 'password' => 'x'], [], '198.51.100.8');
    check($empty === [302, 302, 302, 302, 302, 429] && $elsewhere === [302] && $star === [302], $host.': an empty email has its own bucket per address, apart from `*` ('.json_encode([$empty, $elsewhere, $star]).')');
    $padded = $attempts(5, '/login', ['email' => ' ada@example.test ', 'password' => 'x'], [], '198.51.100.4');
    $plain = $attempts(1, '/login', $wrongPassword, [], '198.51.100.4');
    check($padded === [302, 302, 302, 302, 302] && $plain === [429], $host.': spaces around the email are trimmed: 5 padded tries fill the plain email\'s bucket ('.json_encode([$padded, $plain]).')');
    $typed = $attempts(5, '/login', ['email' => 'user:'.$user->id, 'password' => 'x'], [], '198.51.100.3');
    $ada = $attempts(1, '/login', $wrongPassword, [], '198.51.100.3');
    check($typed === [302, 302, 302, 302, 302] && $ada === [302], $host.': typing `user:'.$user->id.'` as the email does not fill that person\'s bucket ('.json_encode([$typed, $ada]).')');
    // Fortify still counts each failed sign-in on its own LoginRateLimiter (a cache key of its own, not through ThrottleRequests): resolved as the kit's,
    // keyed as the `login` limiter, hashed, never `user:<id>`. Fortify's keyed a registered email by account and an unknown one by its raw text.
    $expected = fn (string $email, string $ip): string => 'kit-login:'.hash('sha256', 'email:'.$email.'|'.$ip);
    $keyFor = fn (string $email, string $ip): string => app(Laravel\Fortify\LoginRateLimiter::class)->throttleKeyFor(Request::create('https://kit.test/login', 'POST', ['email' => $email], server: ['REMOTE_ADDR' => $ip]));
    $keys = [$keyFor(' ADA@Example.test ', '198.51.100.10'), $keyFor('nobody@example.test', '198.51.100.10'), $keyFor("ada\u{034F}@example.test", '198.51.100.10')];
    check($keys === [$expected('ada@example.test', '198.51.100.10'), $expected('nobody@example.test', '198.51.100.10'), $expected('*', '198.51.100.10')], $host.': Fortify\'s LoginRateLimiter gives the kit\'s key, a registered email\'s as an unknown one\'s ('.json_encode($keys).')');
    $cached = $app['db']->table('cache')->pluck('key')->all();
    check($cached !== [] && array_filter($cached, fn (string $key): bool => str_contains($key, 'user:') || str_contains($key, '@')) === [], $host.': after the failed sign-ins above no cache key names an account or a typed email ('.count($cached).' keys)');
    $long = str_repeat('x', 288).'@example.test';
    $status = $dispatch('POST', '/login', ['email' => $long, 'password' => 'x'], [], '198.51.100.11')->getStatusCode();
    $longest = max(array_map('strlen', $app['db']->table('cache')->pluck('key')->all()));
    check($status === 302 && $longest <= 255, $host.': a 300-character email is an ordinary failed sign-in, and every cache key fits the database store\'s 255 characters ('.$status.', longest '.$longest.')');
    $twoFactor = $attempts(6, '/two-factor-challenge', $wrongCode, $challenged);
    check($twoFactor === [302, 302, 302, 302, 302, 429], $host.': the 6th two-factor code in a minute is a 429 ('.json_encode($twoFactor).')');
    // With no sign-in pending (no login.id), Fortify's stub keys every request alike (an empty key): 5 junk requests from one address would lock out everyone.
    $junk = $attempts(5, '/two-factor-challenge', $wrongCode, [], '203.0.113.7');
    $other = $attempts(1, '/two-factor-challenge', $wrongCode, [], '203.0.113.8');
    $sixth = $attempts(1, '/two-factor-challenge', $wrongCode, [], '203.0.113.7');
    check($junk === [302, 302, 302, 302, 302] && $other === [302] && $sixth === [429], $host.': with no sign-in pending, 5 two-factor requests from one address do not throttle another, and that address\'s 6th is a 429 ('.json_encode([$junk, $other, $sixth]).')');
    $limiters = (array) config('fortify.limiters');
    ksort($limiters);
    check($limiters === ['login' => 'login', 'passkeys' => 'passkeys', 'two-factor' => 'two-factor'], $host.': fortify.limiters names the kit\'s login, two-factor and passkeys limiters ('.json_encode($limiters).')');
    $passkeyRequest = Request::create('https://kit.test/passkeys/login', 'POST', ['credential' => ['id' => 'credential-1']]);
    $passkeyRequest->setLaravelSession($session);
    $passkeys = RateLimiter::limiter('passkeys')($passkeyRequest);
    $route = $app['router']->getRoutes()->getByName('passkey.login');
    check($route !== null && in_array('throttle:passkeys', $route->gatherMiddleware(), true) && $passkeys instanceof Limit && $passkeys->maxAttempts === 10 && $passkeys->decaySeconds === 60 && $passkeys->key === 'credential-1|127.0.0.1', $host.': and passkey sign-in at 10 a minute, by credential and address');
    foreach (['/login', '/forgot-password', '/two-factor-challenge'] as $uri) {
        $put = $uri === '/two-factor-challenge' ? $challenged : [];
        $response = $dispatch('GET', $uri, [], $put);
        check($response->getStatusCode() === 200 && $response->headers->get('X-Robots-Tag') === 'noindex, nofollow', $host.': GET '.$uri.' carries X-Robots-Tag: noindex, nofollow ('.$response->getStatusCode().' '.json_encode($response->headers->get('X-Robots-Tag')).')');
    }
    $refused = $dispatch('POST', '/login', $wrongPassword);
    check($refused->getStatusCode() === 429 && $refused->headers->get('X-Robots-Tag') === 'noindex, nofollow', $host.': and so does a refused sign-in');
} catch (Throwable $error) {
    fwrite(STDERR, 'FAIL '.$error->getMessage()."\n".$error->getTraceAsString()."\n");
    exit(1);
}
