<?php

// Security and kit.two_factor.required on an auth-only host (core, shell and session-ui): the person enrols an authenticator, confirms it and sees recovery
// codes at /me/security with no workspace-ui; with the setting on, every app page sends them there until it is confirmed, then lets them through; with it
// off nothing changes. Synthetic host, SQLite memory, real Fortify (its TOTP provider), Inertia and the kit's `web` middleware; no network, no browser.
use Illuminate\Auth\AuthServiceProvider;
use Illuminate\Auth\Middleware\Authenticate;
use Illuminate\Auth\Middleware\RedirectIfAuthenticated;
use Illuminate\Auth\Middleware\RequirePassword;
use Illuminate\Auth\Passwords\PasswordResetServiceProvider;
use Illuminate\Bus\BusServiceProvider;
use Illuminate\Cache\CacheServiceProvider;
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
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Facade;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Translation\TranslationServiceProvider;
use Illuminate\Validation\ValidationServiceProvider;
use Illuminate\View\ViewServiceProvider;
use Inertia\ServiceProvider;
use Laravel\Fortify\Fortify;
use Laravel\Fortify\FortifyServiceProvider;
use Laravel\Fortify\TwoFactorAuthenticatable;
use PragmaRX\Google2FA\Google2FA;
use Monolog\Handler\NullHandler;
use Spatie\LaravelData\LaravelDataServiceProvider;
use Tey\Kit\Features\FeaturesServiceProvider;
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

/** The host's own user, with Fortify's two-factor trait: no Concierge member and no workspaces. */
class CoreUser extends Authenticatable
{
    use TwoFactorAuthenticatable;

    protected $table = 'users';

    protected $guarded = [];
}

try {
    $root = sys_get_temp_dir().'/kit-session-security-'.bin2hex(random_bytes(8));
    register_shutdown_function(fn () => exec('rm -rf '.escapeshellarg($root)));
    foreach (['bootstrap/cache', 'storage/framework/views'] as $dir) {
        mkdir($root.'/'.$dir, 0700, true);
    }
    $app = new Application($root);
    $app->useStoragePath($root.'/storage');
    $app->singleton(Illuminate\Contracts\Http\Kernel::class, Illuminate\Foundation\Http\Kernel::class);
    $app->singleton(Illuminate\Contracts\Console\Kernel::class, Illuminate\Foundation\Console\Kernel::class);
    $app->singleton(ExceptionHandler::class, Handler::class);
    $app->instance('env', 'testing');
    $app->instance('config', $config = new Repository([
        'app' => ['name' => 'Northwind Ops', 'url' => 'https://kit.test', 'locale' => 'en', 'key' => 'base64:'.base64_encode(random_bytes(32)), 'cipher' => 'AES-256-CBC', 'debug' => false, 'env' => 'testing'],
        'auth' => ['defaults' => ['guard' => 'web', 'passwords' => 'users'], 'guards' => ['web' => ['driver' => 'session', 'provider' => 'users']], 'providers' => ['users' => ['driver' => 'eloquent', 'model' => CoreUser::class]]],
        'cache' => ['default' => 'array', 'stores' => ['array' => ['driver' => 'array']], 'prefix' => ''],
        'session' => ['driver' => 'array', 'lifetime' => 120, 'cookie' => 's', 'path' => '/', 'domain' => null, 'secure' => false, 'http_only' => true, 'same_site' => 'lax', 'partitioned' => false, 'lottery' => [0, 100], 'expire_on_close' => false, 'encrypt' => false],
        'view' => ['paths' => [], 'compiled' => $root.'/storage/framework/views'],
        'database' => ['default' => 'testing', 'connections' => ['testing' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '', 'foreign_key_constraints' => true]]],
        'kit' => ['features' => ['core', 'shell', 'session-ui'], 'models' => ['user' => CoreUser::class]],
        'queue' => ['default' => 'sync', 'connections' => ['sync' => ['driver' => 'sync']]], 'mail' => ['default' => 'array', 'mailers' => ['array' => ['transport' => 'array']], 'from' => ['address' => 'kit@example.test', 'name' => 'Kit']],
        'logging' => ['default' => 'null', 'channels' => ['null' => ['driver' => 'monolog', 'handler' => NullHandler::class]]],
    ]));
    $app->instance('request', Request::create('https://kit.test'));
    Facade::clearResolvedInstances();
    Facade::setFacadeApplication($app);
    foreach ([
        EventServiceProvider::class, FoundationServiceProvider::class, FilesystemServiceProvider::class, CacheServiceProvider::class,
        DatabaseServiceProvider::class, RoutingServiceProvider::class, AuthServiceProvider::class,
        SessionServiceProvider::class, ViewServiceProvider::class, TranslationServiceProvider::class,
        ValidationServiceProvider::class, EncryptionServiceProvider::class, CookieServiceProvider::class,
        BusServiceProvider::class, HashServiceProvider::class, PipelineServiceProvider::class, QueueServiceProvider::class,
        ModServiceProvider::class, LaravelDataServiceProvider::class, FeaturesServiceProvider::class, FortifyServiceProvider::class, ServiceProvider::class,
        NotificationServiceProvider::class, MailServiceProvider::class, PasswordResetServiceProvider::class,
    ] as $provider) {
        $app->register($provider);
    }
    $app->make(Illuminate\Contracts\Http\Kernel::class)->setMiddlewareGroups(['web' => [StartSession::class, HandleInertiaRequests::class]]);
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
    (require dirname(__DIR__).'/vendor/spatie/laravel-medialibrary/database/migrations/create_media_table.php.stub')->up();
    $migrations = glob(dirname(__DIR__).'/database/migrations/{core,shell,session-ui}/*.php', GLOB_BRACE);
    usort($migrations, fn (string $a, string $b): int => strcmp(basename($a), basename($b)));
    foreach ($migrations as $file) {
        (require $file)->up();
    }
    // The app's own pages, in `web` as an app's routes are: one to read, one to post to.
    $app['router']->middleware('web')->group(function ($router): void {
        $router->get('reports', fn () => 'the reports page')->name('app.reports');
        $router->post('reports', fn () => 'saved')->name('app.reports.store');
    });
    $app['router']->getRoutes()->refreshNameLookups();
    check(! $app->make(Tey\Kit\Features\Core\Registry::class)->adopts('workspace-ui'), 'the host adopts core, shell and session-ui, and not workspace-ui');

    $password = 'a long passphrase';
    $ada = CoreUser::create(['name' => 'Ada Operator', 'email' => 'ada@example.test', 'email_verified_at' => now(), 'password' => Hash::make($password)]);
    // One request as $user (null: a guest): `page` is an Inertia visit, `json` a fetch, `browser` a plain visit. Returns the status, Location and body.
    $send = function (?CoreUser $user, string $method, string $path, array $data = [], string $as = 'json') use ($app): array {
        Auth::guard('web')->logout();
        if ($user !== null) {
            Auth::guard('web')->setUser($user->fresh());
        }
        $server = match ($as) {
            'page' => ['HTTP_X_INERTIA' => 'true', 'HTTP_ACCEPT' => 'text/html, application/xhtml+xml', 'HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest'],
            'json' => ['HTTP_ACCEPT' => 'application/json'],
            default => ['HTTP_ACCEPT' => 'text/html'],
        };
        $request = Request::create('https://kit.test'.$path, $method, $data, server: $server);
        $request->setUserResolver(fn () => Auth::guard('web')->user());
        $app->instance('request', $request);
        try {
            $response = $app['router']->dispatch($request);
        } catch (Throwable $error) {
            $response = $app->make(ExceptionHandler::class)->render($request, $error);
        }

        return [$response->getStatusCode(), $response->headers->get('Location'), json_decode((string) $response->getContent(), true) ?? (string) $response->getContent()];
    };
    $code = fn (CoreUser $user): string => app(Google2FA::class)->getCurrentOtp(Fortify::currentEncrypter()->decrypt($user->fresh()->two_factor_secret));

    // With it off (the default), nothing changes: an app page opens for a person with no authenticator.
    check(config('kit.two_factor.required') === false, 'kit.two_factor.required is off by default');
    check($send($ada, 'GET', '/reports', as: 'browser')[0] === 200 && $send($ada, 'GET', '/reports')[0] === 200 && $send($ada, 'POST', '/reports', as: 'page')[0] === 200, 'off: an app page opens and posts for a person without two-factor');

    // Security is session-ui's on this host: the page, then enrol, confirm and recovery codes.
    [$status, , $page] = $send($ada, 'GET', '/me/security', as: 'page');
    check($status === 200 && ($page['component'] ?? null) === 'Workspace/Account/Security/Page' && ($page['props']['two_factor']['state'] ?? null) === 'off', 'auth-only: GET /me/security is the Security page, two-factor off ('.$status.')');
    check(($page['props']['two_factor_url'] ?? null) === '/me/security/two-factor' && ($page['props']['recovery_codes_url'] ?? null) === '/me/security/recovery-codes', 'and its forms post to routes this host serves');
    check(array_column($page['props']['layout']['breadcrumbs'] ?? [], 'label') === ['Security'], 'Security is its own root here (no workspace-ui Account page above it)');
    check($send(null, 'GET', '/me/security', as: 'browser')[0] === 401 && $send(null, 'POST', '/me/security/two-factor', ['password' => $password])[0] === 401, 'a guest gets neither the page nor enrolment (401: auth:web)');

    // Required on: every app page sends Ada to Security until her authenticator is confirmed.
    config(['kit.two_factor.required' => true]);
    check($send(null, 'GET', '/reports', as: 'browser')[0] === 200, 'on: a guest is not stopped (sign-in is the app\'s concern)');
    check(array_slice($send($ada, 'GET', '/reports', as: 'browser'), 0, 2) === [302, 'https://kit.test/me/security'], 'on: a plain visit to an app page redirects to /me/security');
    check($app['session']->driver()->get('account_notice') === 'Turn on two-factor authentication to continue.', 'and flashes the notice Security shows (account_notice)');
    check(array_slice($send($ada, 'GET', '/reports', as: 'page'), 0, 2) === [302, 'https://kit.test/me/security'], 'on: an Inertia visit to an app page redirects there too');
    check(array_slice($send($ada, 'POST', '/reports', as: 'page'), 0, 2) === [303, 'https://kit.test/me/security'], 'on: a post to an app page is sent there with a 303, and nothing is saved');
    [$status, , $body] = $send($ada, 'GET', '/reports');
    check($status === 403 && ($body['message'] ?? null) === 'Turn on two-factor authentication to continue.', 'on: a JSON request is refused with a 403 that says why');
    check(array_slice($send($ada, 'GET', '/welcome', as: 'page'), 0, 2) === [302, 'https://kit.test/me/security'], 'on: the kit\'s own pages (the welcome steps) are held too');
    check($send($ada, 'GET', '/me/security', as: 'page')[0] === 200, 'on: the Security page itself opens (no loop)');
    check($send($ada, 'POST', '/me/security/two-factor', [])[0] === 422, 'on: enrolling still asks for the password');
    check($send($ada, 'POST', '/me/security/two-factor', ['password' => $password])[0] === 201, 'on: enrolling passes through (201)');
    $ada->refresh();
    check($ada->two_factor_secret !== null && $ada->two_factor_confirmed_at === null, 'a secret is stored, waiting for a code');
    [$status, , $page] = $send($ada, 'GET', '/me/security', as: 'page');
    $secret = Fortify::currentEncrypter()->decrypt($ada->two_factor_secret);
    check($status === 200 && ($page['props']['two_factor']['state'] ?? null) === 'pending' && str_contains((string) ($page['props']['two_factor']['qr_svg'] ?? ''), '<svg') && ($page['props']['two_factor']['secret_key'] ?? null) === $secret, 'right after Turn on (the password just confirmed), the page shows the QR code and the setup key');
    // A session alone (a stolen one) never reads the secret: with no Turn on stamp (kit.two_factor.shown_at), or one older than auth.password_timeout, the
    // page is pending with no QR code or key, in the Inertia props and as JSON.
    $shownAt = $app['session']->driver()->get('kit.two_factor.shown_at');
    $hidden = function (string $when) use ($send, $ada): void {
        foreach (['page', 'json'] as $as) {
            [$status, , $body] = $send($ada, 'GET', '/me/security', as: $as);
            $two = $as === 'page' ? ($body['props']['two_factor'] ?? null) : ($body['two_factor'] ?? null);
            check($status === 200 && ($two['state'] ?? null) === 'pending' && array_key_exists('qr_svg', $two) && $two['qr_svg'] === null && $two['secret_key'] === null, $when.', GET /me/security ('.$as.') is pending with no qr_svg or secret_key ('.json_encode($two).')');
        }
    };
    check(is_int($shownAt) && abs(time() - $shownAt) <= 5 && ! $app['session']->driver()->has('auth.password_confirmed_at'), 'Turn on stamps the kit\'s own kit.two_factor.shown_at, never Laravel\'s auth.password_confirmed_at');
    $app['session']->driver()->forget('kit.two_factor.shown_at');
    $hidden('with no Turn on stamp');
    $app['session']->driver()->put('kit.two_factor.shown_at', time() - config('auth.password_timeout', 10800) - 1);
    $hidden('with one older than auth.password_timeout');
    check(array_slice($send($ada, 'GET', '/reports', as: 'browser'), 0, 2) === [302, 'https://kit.test/me/security'], 'on: while it only waits for a code, app pages still redirect');
    // Confirming asks for the password too, so a session with a code can't turn it on: refused before the code is read, and it stays unconfirmed.
    $typed = $code($ada);
    [$status, , $body] = $send($ada, 'PUT', '/me/security/two-factor', ['code' => $typed]);
    check($status === 422 && isset($body['errors']['password']) && $ada->fresh()->two_factor_confirmed_at === null, 'confirming without the password, even with the right code, is refused (422 on password) and does not confirm it ('.$status.')');
    [$status, , $body] = $send($ada, 'PUT', '/me/security/two-factor', ['password' => 'not the passphrase', 'code' => $typed]);
    check($status === 422 && isset($body['errors']['password']) && $ada->fresh()->two_factor_confirmed_at === null, 'confirming with a wrong password, even with the right code, is refused (422 on password) and does not confirm it ('.$status.')');
    check($send($ada, 'PUT', '/me/security/two-factor', ['password' => $password, 'code' => 'abcdef'])[0] === 422 && $ada->fresh()->two_factor_confirmed_at === null, 'a wrong code (never a TOTP: not digits) is refused (422) and does not confirm it');
    check($send($ada, 'GET', '/reports', as: 'browser')[0] === 302, 'and app pages still redirect after a wrong code');
    [$status, , $body] = $send($ada, 'PUT', '/me/security/two-factor', ['password' => $password, 'code' => substr($typed, 0, 3).' '.substr($typed, 3)]);
    check($status === 200 && ($body['state'] ?? null) === 'on' && count($body['recovery_codes'] ?? []) === 8, 'on: confirming passes through, and the eight recovery codes are shown');
    $ada->refresh();
    check($ada->two_factor_confirmed_at !== null, 'the authenticator is confirmed');
    // Turn on again, password and all, never replaces a confirmed secret (the person's app would stop matching): 409, nothing rotated.
    [$secretBefore, $codesBefore, $confirmedBefore] = [Fortify::currentEncrypter()->decrypt($ada->two_factor_secret), $ada->recoveryCodes(), (string) $ada->two_factor_confirmed_at];
    [$status, , $body] = $send($ada, 'POST', '/me/security/two-factor', ['password' => $password]);
    $ada->refresh();
    check($status === 409 && ($body['state'] ?? null) === 'on' && Fortify::currentEncrypter()->decrypt($ada->two_factor_secret) === $secretBefore && $ada->recoveryCodes() === $codesBefore && (string) $ada->two_factor_confirmed_at === $confirmedBefore, 'Turn on over a confirmed authenticator is refused (409 { state: on }); the secret, recovery codes and confirmation are unchanged ('.$status.')');
    $status = $send($ada, 'POST', '/me/security/two-factor', ['password' => $password], as: 'page')[0];
    $ada->refresh();
    check($status === 302 && Fortify::currentEncrypter()->decrypt($ada->two_factor_secret) === $secretBefore, 'and from the page it goes back with the secret unchanged ('.$status.')');
    check($send($ada, 'GET', '/reports', as: 'browser')[0] === 200 && $send($ada, 'GET', '/reports')[0] === 200 && $send($ada, 'POST', '/reports', as: 'page')[0] === 200, 'on: once confirmed, app pages open and post');
    $before = $ada->recoveryCodes();
    [$status, , $body] = $send($ada, 'POST', '/me/security/recovery-codes', ['password' => $password]);
    check($status === 201 && count($body['recovery_codes'] ?? []) === 8 && array_intersect($before, $body['recovery_codes']) === [], 'new recovery codes replace the old ones');
    // A password typed on Security is that action's alone: it never stands in for Laravel's password confirmation, so Fortify's own password.confirm
    // routes (and anything else reading auth.password_confirmed_at) still ask. Without the password, Fortify's DELETE is refused and two-factor stays on.
    $fortifyOff = $app['router']->getRoutes()->match(Request::create('https://kit.test/user/two-factor-authentication', 'DELETE'));
    check(in_array('password.confirm', $fortifyOff->gatherMiddleware(), true), 'Fortify\'s DELETE /user/two-factor-authentication is behind password.confirm here ('.json_encode($fortifyOff->gatherMiddleware()).')');
    check(! $app['session']->driver()->has('auth.password_confirmed_at'), 'after Turn on, Confirm and Regenerate with the password, the session holds no auth.password_confirmed_at');
    [$status] = $send($ada, 'DELETE', '/user/two-factor-authentication');
    check($status === 423 && $ada->fresh()->two_factor_secret !== null && $ada->fresh()->two_factor_confirmed_at !== null, 'so Fortify\'s DELETE /user/two-factor-authentication without the password is refused (423 Password confirmation required) and two-factor stays on ('.$status.')');
    check(array_slice($send($ada, 'DELETE', '/user/two-factor-authentication', as: 'browser'), 0, 2) === [302, 'https://kit.test/user/confirm-password'] && $ada->fresh()->two_factor_confirmed_at !== null, 'and a plain visit is sent to confirm the password, two-factor still on');
    [, , $page] = $send($ada, 'GET', '/me/security', as: 'page');
    check(($page['props']['two_factor']['state'] ?? null) === 'on' && ($page['props']['two_factor']['codes_left'] ?? null) === 8, 'Security shows two-factor on, with eight recovery codes left');

    // Signing out every other device works without Concierge: it rotates the remember-me token itself (409 here only because `array` sessions can't be listed).
    $ada->forceFill(['remember_token' => 'before'])->save();
    check($send($ada, 'DELETE', '/me/security/sessions', ['password' => $password])[0] === 409 && $ada->fresh()->remember_token !== 'before', 'signing out other devices passes and cycles the remember-me token');
    check(! class_exists('Tey\\Concierge\\Support\\UserSessions', false), 'without loading Concierge');

    // A second person, never enrolled: signing out and switching account still pass, so they are never stuck.
    $grace = CoreUser::create(['name' => 'Grace', 'email' => 'grace@example.test', 'email_verified_at' => now(), 'password' => Hash::make($password)]);
    check($send($grace, 'GET', '/reports', as: 'browser')[0] === 302, 'on: an unenrolled person is held');
    [$status, $location] = $send($grace, 'POST', '/logout', as: 'browser');
    check($status === 302 && $location !== 'https://kit.test/me/security', 'on: signing out passes through ('.$status.' '.$location.')');
    [$status, $location] = $send($grace, 'POST', '/switch-account', as: 'browser');
    check($status === 302 && $location !== 'https://kit.test/me/security', 'on: switching account passes through ('.$status.' '.$location.')');
    // Turning it off again releases her.
    config(['kit.two_factor.required' => false]);
    check($send($grace, 'GET', '/reports', as: 'browser')[0] === 200, 'off again: the unenrolled person opens app pages');

    // Fail closed: a setting that isn't true or false stops the request.
    config(['kit.two_factor.required' => 'yes']);
    check($send($grace, 'GET', '/reports', as: 'browser')[0] === 500 && $send($ada, 'GET', '/reports', as: 'browser')[0] === 500, 'kit.two_factor.required \'yes\' is refused (500), never read as on or off');
    config(['kit.two_factor.required' => false]);
    // KIT_TWO_FACTOR_REQUIRED that isn't a boolean reads as null (refused above), never as off.
    $env = getenv('KIT_TWO_FACTOR_REQUIRED');
    try {
        $read = [];
        foreach (['garbage', 'true', 'false'] as $value) {
            putenv('KIT_TWO_FACTOR_REQUIRED='.$value);
            $_ENV['KIT_TWO_FACTOR_REQUIRED'] = $_SERVER['KIT_TWO_FACTOR_REQUIRED'] = $value;
            $read[$value] = (require dirname(__DIR__).'/config/kit.php')['two_factor']['required'];
        }
        check($read === ['garbage' => null, 'true' => true, 'false' => false], 'KIT_TWO_FACTOR_REQUIRED=garbage reads as null (refused), true and false as themselves');
    } finally {
        $env === false ? putenv('KIT_TWO_FACTOR_REQUIRED') : putenv('KIT_TWO_FACTOR_REQUIRED='.$env);
        unset($_ENV['KIT_TWO_FACTOR_REQUIRED'], $_SERVER['KIT_TWO_FACTOR_REQUIRED']);
    }
    config(['kit.two_factor.required' => null]);
    check($send($ada, 'GET', '/reports', as: 'browser')[0] === 500, 'and a null setting stops the request');
    config(['kit.two_factor.required' => false]);
    echo "Security and kit.two_factor.required on a core, shell and session-ui host: HTTP on SQLite memory with real Fortify and Inertia. No browser.\n";
} catch (Throwable $error) {
    fwrite(STDERR, 'FAIL '.$error->getMessage()."\n".$error->getTraceAsString()."\n");
    exit(1);
}
