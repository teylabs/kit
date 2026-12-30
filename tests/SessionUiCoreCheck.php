<?php

// session-ui on a core and shell host: no workspaces, access, Concierge, Pennant or multitenancy installed or configured. The app lists core, shell and
// session-ui in kit.features, the sign-in page renders, a user signs in and the session is authenticated, and no workspace, access or Concierge class, and
// no tey/mod maintenance class (install history), is ever loaded. Synthetic host app in a temp directory, SQLite memory, real Fortify and Inertia, synthetic
// users; no network, no browser.
use Illuminate\Auth\AuthServiceProvider;
use Illuminate\Auth\Middleware\Authenticate;
use Illuminate\Auth\Middleware\RedirectIfAuthenticated;
use Illuminate\Auth\Passwords\PasswordResetServiceProvider;
use Illuminate\Bus\BusServiceProvider;
use Illuminate\Cache\CacheServiceProvider;
use Illuminate\Config\Repository;
use Illuminate\Contracts\Console\Kernel;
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
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Facade;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Translation\TranslationServiceProvider;
use Illuminate\Validation\ValidationServiceProvider;
use Illuminate\View\ViewServiceProvider;
use Inertia\Inertia;
use Inertia\ServiceProvider;
use Laravel\Fortify\FortifyServiceProvider;
use Monolog\Handler\NullHandler;
use Spatie\LaravelData\LaravelDataServiceProvider;
use Symfony\Component\HttpFoundation\Response;
use Tey\Kit\Features\Core\Registry;
use Tey\Kit\Features\FeaturesServiceProvider;
use Tey\Kit\Features\SessionUi\Http\Middleware\HandleInertiaRequests;
use Tey\Kit\Features\SessionUi\PageShell;
use Tey\Kit\Features\SessionUi\SessionUiPageLayouts;
use Tey\Kit\Features\SessionUi\SessionUiProvider;
use Tey\Kit\Features\SessionUi\Welcome\Onboarding;
use Tey\Kit\Features\Shell\ShellProvider;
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

/** The host's own user: a plain Laravel user, no Concierge member and no workspaces. */
class CoreUser extends Authenticatable
{
    protected $table = 'users';

    protected $guarded = [];
}

/** Classes a core and shell host must never load: the workspace, access and workspace-ui features, Concierge, Pennant, multitenancy, spatie's permissions, and tey/mod's install history. */
function forbidden(): array
{
    $prefixes = ['Tey\\Mod\\Maintenance\\', 'Tey\\Concierge\\', 'Tey\\Kit\\Features\\Workspaces\\', 'Tey\\Kit\\Features\\Access\\', 'Tey\\Kit\\Features\\WorkspaceUi\\', 'Tey\\Kit\\Features\\Settings\\', 'Laravel\\Pennant\\', 'Spatie\\Multitenancy\\', 'Spatie\\Permission\\'];

    return array_values(array_filter([...get_declared_classes(), ...get_declared_interfaces(), ...get_declared_traits()], function (string $class) use ($prefixes): bool {
        foreach ($prefixes as $prefix) {
            if (str_starts_with($class, $prefix)) {
                return true;
            }
        }

        return false;
    }));
}

try {
    // The host: a synthetic app in a temp directory.
    $root = sys_get_temp_dir().'/kit-session-ui-core-'.bin2hex(random_bytes(8));
    register_shutdown_function(fn () => exec('rm -rf '.escapeshellarg($root)));
    mkdir($root, 0700, true);
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(__DIR__.'/fixtures/host-app', FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::SELF_FIRST) as $entry) {
        $path = $root.substr($entry->getPathname(), strlen(__DIR__.'/fixtures/host-app'));
        $entry->isDir() ? mkdir($path, 0700) : file_put_contents($path, file_get_contents($entry->getPathname()));
    }
    // The fixture's own User is a Concierge member: this host's is the plain one above.
    unlink($root.'/app/Models/User.php');
    foreach (['bootstrap/cache', 'storage/logs', 'storage/framework/views'] as $dir) {
        mkdir($root.'/'.$dir, 0700, true);
    }
    $root = realpath($root);

    // The host boots from kit.features, with only the framework, Fortify, Inertia, laravel-data and medialibrary.
    $app = new Application($root);
    $app->useStoragePath($root.'/storage');
    $app->singleton(Illuminate\Contracts\Http\Kernel::class, Illuminate\Foundation\Http\Kernel::class);
    $app->singleton(Kernel::class, Illuminate\Foundation\Console\Kernel::class);
    $app->singleton(ExceptionHandler::class, Handler::class);
    $app->instance('env', 'testing');
    $app->instance('config', $config = new Repository([
        'app' => ['name' => 'Northwind Farms', 'url' => 'https://kit.test', 'locale' => 'en', 'key' => 'base64:'.base64_encode(random_bytes(32)), 'cipher' => 'AES-256-CBC', 'debug' => false, 'env' => 'testing'],
        'auth' => ['defaults' => ['guard' => 'web', 'passwords' => 'users'], 'guards' => ['web' => ['driver' => 'session', 'provider' => 'users']], 'providers' => ['users' => ['driver' => 'eloquent', 'model' => CoreUser::class]], 'passwords' => ['users' => ['provider' => 'users', 'table' => 'password_reset_tokens', 'expire' => 60, 'throttle' => 60]]],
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
    $registry = $app->make(Registry::class);
    // The host's `web` group, with an Inertia middleware (the kit's plain one): session-ui's props are shared by its provider, not by a middleware.
    $app->make(Illuminate\Contracts\Http\Kernel::class)->setMiddlewareGroups(['web' => [StartSession::class, HandleInertiaRequests::class]]);
    $app->boot();
    foreach (['auth' => Authenticate::class, 'throttle' => ThrottleRequests::class, 'guest' => RedirectIfAuthenticated::class] as $alias => $middleware) {
        $app['router']->aliasMiddleware($alias, $middleware);
    }
    $app['translator']->addNamespace('kit', dirname(__DIR__).'/lang');
    $adopted = array_values(array_filter(array_keys(FeaturesServiceProvider::FEATURES), fn (string $id): bool => $registry->adopts($id)));
    check($adopted === ['core', 'shell', 'session-ui'] && $app->getProvider(SessionUiProvider::class) !== null && $app->getProvider(ShellProvider::class) !== null, 'the host boots core, shell and session-ui from kit.features, and nothing else');

    // Its tables: the host's users, password resets and media, then the kit's migrations for its features.
    Schema::create('users', function (Blueprint $table) {
        $table->id();
        $table->string('name');
        $table->string('email')->unique();
        $table->timestamp('email_verified_at')->nullable();
        $table->string('password')->nullable();
        $table->rememberToken();
        $table->timestamps();
    });
    Schema::create('password_reset_tokens', function (Blueprint $table) {
        $table->string('email')->primary();
        $table->string('token');
        $table->timestamp('created_at')->nullable();
    });
    // session-ui's avatars are medialibrary items (it requires spatie/laravel-medialibrary): the host runs its media migration.
    (require dirname(__DIR__).'/vendor/spatie/laravel-medialibrary/database/migrations/create_media_table.php.stub')->up();
    $migrations = glob(dirname(__DIR__).'/database/migrations/{core,shell,session-ui}/*.php', GLOB_BRACE);
    usort($migrations, fn (string $a, string $b): int => strcmp(basename($a), basename($b)));
    foreach ($migrations as $file) {
        (require $file)->up();
    }
    check(Schema::hasTable('kit_security_events') && Schema::hasTable('user_state') && ! Schema::hasTable('workspaces') && ! Schema::hasTable('roles'), 'migrate creates session-ui\'s tables and no workspace or permission table');
    $app['router']->getRoutes()->refreshNameLookups();

    $user = CoreUser::create(['name' => 'Ada Example', 'email' => 'ada@example.test', 'email_verified_at' => now(), 'password' => Hash::make('a long passphrase')]);
    $dispatch = function (Request $request) use ($app): Response {
        $request->setLaravelSession($app['session']->driver());
        $app->instance('request', $request);
        try {
            return $app['router']->dispatch($request);
        } catch (Throwable $error) {
            return $app->make(ExceptionHandler::class)->render($request, $error);
        }
    };
    $inertia = ['HTTP_X_INERTIA' => 'true', 'HTTP_ACCEPT' => 'text/html, application/xhtml+xml', 'HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest'];

    // The sign-in page: the kit's Auth/Login, with the shell feature's `shell` prop (a guest's: the product and the footer).
    $response = $dispatch(Request::create('https://kit.test/login', 'GET', server: $inertia));
    $body = json_decode((string) $response->getContent(), true) ?? [];
    check($response->getStatusCode() === 200 && ($body['component'] ?? null) === 'Auth/Login/Page', 'GET /login renders the kit\'s Auth/Login page ('.$response->getStatusCode().')');
    check(($body['props']['shell']['kind'] ?? null) === 'guest' && ($body['props']['shell']['product']['name'] ?? null) === 'Northwind Farms' && isset($body['props']['shell']['footer']), 'the sign-in page carries the shared `shell` prop: a guest\'s, with the product and the footer');
    check(is_array($body['props']['kitPassword'] ?? null) && array_key_exists('passkeyOffer', $body['props']) && array_key_exists('environment', $body['props']), 'and session-ui\'s own props: kitPassword, passkeyOffer and environment');

    // "Forgot your password?" only while Fortify's resetPasswords feature is on: with it off there is no /forgot-password route, so no link to a 404.
    check(($body['props']['forgot'] ?? null) === '/forgot-password', 'with password reset on, the sign-in page links to /forgot-password');
    $features = config('fortify.features', []);
    config(['fortify.features' => array_values(array_diff($features, [Laravel\Fortify\Features::resetPasswords()]))]);
    $noReset = json_decode((string) $dispatch(Request::create('https://kit.test/login', 'GET', server: $inertia))->getContent(), true) ?? [];
    config(['fortify.features' => $features]);
    check(array_key_exists('forgot', $noReset['props'] ?? []) && $noReset['props']['forgot'] === null, 'with it off, the page offers no "Forgot your password?" link (forgot: '.json_encode($noReset['props']['forgot'] ?? 'missing').')');
    check(str_contains((string) file_get_contents(__DIR__.'/../resources/features/session-ui/pages/Auth/Login/Page.vue.stub'), '<Link v-if="forgot" :href="forgot"'), 'and the sign-in page draws the link only from that prop');

    // Signing in: Fortify's POST /login with the right password authenticates the session and lands on the app's own home (kit.home).
    Auth::guard('web')->logout();
    $wrong = $dispatch(Request::create('https://kit.test/login', 'POST', ['email' => 'ada@example.test', 'password' => 'not the passphrase']));
    check(Auth::guard('web')->guest() && $wrong->getStatusCode() === 302, 'a wrong password does not sign in');
    $response = $dispatch(Request::create('https://kit.test/login', 'POST', ['email' => 'ada@example.test', 'password' => 'a long passphrase']));
    check($response->getStatusCode() === 302 && $response->headers->get('Location') === 'https://kit.test' && Auth::guard('web')->id() === $user->id && Auth::guard('web')->check(), 'the right password signs in: the session is authenticated as the user and lands on the app\'s home ('.$response->getStatusCode().' '.$response->headers->get('Location').')');
    check(DB::table('kit_security_events')->where('user_id', $user->id)->exists(), 'the sign-in is in the user\'s security log');

    // Signed in, the shell prop is the app shell with no workspace (session-ui's PageShell), shared once.
    $request = Request::create('https://kit.test/login', 'GET', server: $inertia);
    $request->setUserResolver(fn () => $user);
    $app->instance('request', $request);
    $shell = Inertia::getShared('shell');
    $shared = is_callable($shell) ? $shell() : null;
    check(is_array($shared) && ($shared['kind'] ?? null) === 'app' && $shared['workspace'] === null && $shared['switcher'] === null && $shared['navigation'] === [] && ($shared['user']['name'] ?? null) === 'Ada Example', 'signed in, the shared `shell` is the app shell with the user and no workspace, switcher or navigation');

    // Without workspaces the shell still carries the app's own registered pages: root URLs, each allowed by its Gate ability (undefined or denied: absent),
    // and `user-menu` links in the account menu.
    Gate::define('app.dashboard', fn () => true);
    Gate::define('app.settings', fn () => true);
    Gate::define('app.admin', fn () => false);
    $registry->navigation('app.dashboard', 'Dashboard', 'dashboard')->navigation('app.admin', 'Admin', 'admin')->navigation('app.undefined', 'Hidden', 'hidden')->navigation('app.settings', 'Settings', 'settings', 'user-menu')
        // A `visible` callback is asked with a workspace; without workspaces there is none, so the link is hidden, even one whose callback would say yes.
        ->navigation('app.dashboard', 'Crew', 'crew', visible: fn (): bool => true)->navigation('app.settings', 'Crew menu', 'crew-menu', 'user-menu', visible: fn (): bool => true);
    $request = Request::create('https://kit.test/dashboard', 'GET', server: $inertia);
    $request->setUserResolver(fn () => $user);
    $app->instance('request', $request);
    $app['router']->get('dashboard', fn () => 'ok')->name('app.dashboard.page');
    $request->setRouteResolver(fn () => $app['router']->getRoutes()->match($request));
    $navigated = (new PageShell)->forRequest($request)->toArray();
    check($navigated['navigation'] === [['label' => 'Dashboard', 'url' => '/dashboard', 'current' => true, 'group' => 'workspace']], 'without workspaces the shell lists the registered pages the Gate allows, root-relative and current by path; a denied or undefined ability is absent, and so is a link with a `visible` callback (fail closed)');
    check(array_column($navigated['user']['items'], 'label')[0] === 'Settings' && $navigated['user']['items'][0]['url'] === '/settings' && ! in_array('Crew menu', array_column($navigated['user']['items'], 'label'), true), 'a registered user-menu link (Settings) joins the account menu; one with a `visible` callback does not');

    // kit.brand.lockup (set in config/brand.php): a path (it has a slash) is the full lockup image, on in both shell sources; `true` and `false` keep their meaning with no image.
    $lockupBefore = getenv('KIT_BRAND_LOCKUP');
    $configBefore = config('kit.brand.lockup');
    try {
        $parsed = [];
        foreach (['/brand/lockup.svg', 'true', 'false'] as $value) {
            putenv('KIT_BRAND_LOCKUP='.$value);
            $_ENV['KIT_BRAND_LOCKUP'] = $_SERVER['KIT_BRAND_LOCKUP'] = $value;
            $parsed[$value] = (require dirname(__DIR__).'/config/kit.php')['brand']['lockup'];
        }
        check($parsed === ['/brand/lockup.svg' => false, 'true' => false, 'false' => false], 'config/kit.php no longer reads KIT_BRAND_LOCKUP (removed in 0.17): the lockup stays at its default, off');
        $guest = Request::create('https://kit.test/login', 'GET');
        foreach (['/brand/lockup.svg' => ['/brand/lockup.svg', true], true => [null, true], false => [null, false]] as $value => [$image, $on]) {
            config(['kit.brand.lockup' => $value === '/brand/lockup.svg' ? $value : (bool) $value]);
            $page = (new PageShell)->forRequest($guest)->toArray()['product'];
            $plain = (new \Tey\Kit\Features\Shell\PlainShell)->forRequest($guest)->toArray()['product'];
            check($page['lockup_image'] === $image && $page['lockup'] === $on && $plain['lockup_image'] === $image && $plain['lockup'] === $on, 'kit.brand.lockup '.var_export($value, true).': PageShell and PlainShell carry lockup '.var_export($on, true).' and lockup_image '.var_export($image, true));
        }
    } finally {
        $lockupBefore === false ? putenv('KIT_BRAND_LOCKUP') : putenv('KIT_BRAND_LOCKUP='.$lockupBefore);
        unset($_ENV['KIT_BRAND_LOCKUP'], $_SERVER['KIT_BRAND_LOCKUP']);
        config(['kit.brand.lockup' => $configBefore]);
    }

    // The root crumb is the home icon by path: gretel's URLs are absolute, so `https://host/` and `https://host/@slug` are home, and a page below is not.
    $home = [SessionUiPageLayouts::class, 'isHome'];
    check($home('https://kit.test') && $home('https://kit.test/') && $home('https://kit.test/@acme') && $home('/@acme') && $home('/') && ! $home('https://kit.test/@acme/settings') && ! $home('https://kit.test/settings'), 'the home crumb is recognised by path, whether gretel gives an absolute URL or a path');

    // A crumb's tooltip: the host's crumbTitleUsing() text when it says more than the label, else none (the label shows). Restored in finally.
    if (Illuminate\Routing\Route::hasMacro('breadcrumb')) {
        $app['router']->get('cases/a', fn () => 'ok')->name('app.case.page')->breadcrumb('Leaking roof');
        $app['router']->getRoutes()->refreshNameLookups();
        $crumbRequest = Request::create('/cases/a');
        $crumbRequest->setRouteResolver(fn () => $app['router']->getRoutes()->match($crumbRequest));
        $trail = fn (): array => array_map(fn ($crumb): array => [$crumb->label, $crumb->title], $app->make(SessionUiPageLayouts::class, ['request' => $crumbRequest])->layout('Leaking roof', null)->breadcrumbs);
        try {
            check($trail() === [['Leaking roof', null]], 'without a host tooltip a crumb has no title, so the label is its tooltip');
            SessionUiPageLayouts::crumbTitleUsing(fn ($crumb, int $index, Request $request): ?string => $crumb->current ? 'A-8364' : null);
            check($trail() === [['Leaking roof', 'A-8364']], "crumbTitleUsing() sets the current crumb's tooltip (a case's reference under its subject)");
            SessionUiPageLayouts::crumbTitleUsing(fn (): string => '  Leaking roof ');
            check($trail() === [['Leaking roof', null]], 'a tooltip that only repeats the label (or is blank) is dropped');
        } finally {
            SessionUiPageLayouts::crumbTitleUsing(null);
        }
    } else {
        throw new RuntimeException('gretel is not booted here, so the crumb tooltip is not checked');
    }

    // The welcome steps are the person's own: the timezone and the photo, never the workspace's.
    Onboarding::context((int) $user->id);
    check(array_column(Onboarding::steps(), 'id') === ['timezone', 'photo'], 'the welcome steps are the timezone and the photo');
    $names = array_filter(array_map(fn ($route): ?string => $route->getName(), $app['router']->getRoutes()->getRoutes()));
    check(! in_array('invitations.show', $names, true) && ! in_array('demo.login', $names, true) && ! in_array('home', $names, true) && in_array('login', $names, true) && in_array('focus.welcome', $names, true), 'the routes are the sign-in\'s: no invitation, demo sign-in or kit home');
    // Deletion (kit.lifecycle.*, off by default) needs workspaces and Concierge, so its routes are workspace-ui's: a session-ui-only host has none.
    $deletion = array_filter(array_map(fn ($route): string => $route->getActionName(), $app['router']->getRoutes()->getRoutes()), fn (string $action): bool => str_contains($action, 'DeletionController'));
    check($deletion === [], 'there is no workspace or account deletion route: deletion comes with workspace-ui');

    // The kit's error page without workspace-ui (since 0.152.0; Laravel's bare views before): a 404, a 405 and an expired form (419), in production, for a
    // signed-in person and a guest, on a full page load and an Inertia visit. Through the HTTP kernel, so a URL no route matches goes through the `web` group.
    $app['router']->middleware(['web', Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class])->post('notes', fn () => 'saved');
    $app['router']->middleware('web')->get('kit-forbidden', fn () => abort(403));
    $app['router']->middleware(['web', Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class, 'auth:web'])->match(['GET', 'PUT'], 'kit-save', fn () => 'saved');
    $app['router']->getRoutes()->refreshNameLookups();
    file_put_contents($root.'/app.blade.php', '<div id="app" data-page="{{ json_encode($page) }}"></div>');
    Illuminate\Support\Facades\View::addLocation($root);
    $app->bootstrapWith([]);
    $kernel = $app->make(Illuminate\Contracts\Http\Kernel::class);
    $environment = $app['env'];
    $app['env'] = 'production';
    $error = function (?object $viewer, string $method, string $uri, array $server) use ($app, $kernel): array {
        Auth::guard('web')->logout();
        if ($viewer !== null) {
            Auth::guard('web')->setUser($viewer);
        }
        $request = Request::create('https://kit.test'.$uri, $method, server: $server);
        $app->instance('request', $request);
        $response = $kernel->handle($request);
        $kernel->terminate($request, $response);
        $body = (string) $response->getContent();
        $page = $response->headers->get('X-Inertia') === 'true' ? json_decode($body, true) : (preg_match('/data-page="([^"]*)"/', $body, $match) === 1 ? json_decode(html_entity_decode($match[1]), true) : null);

        return [$response->getStatusCode(), $page ?? [], (string) $response->headers->get('X-Robots-Tag'), $body];
    };
    $html = ['HTTP_ACCEPT' => 'text/html'];
    try {
        foreach ([null, '/next'] as $homeUrl) {
            config(['kit.errors.home_url' => $homeUrl]);
            $home = $homeUrl ?? '/';
            foreach (['GET /nowhere' => 404, 'PUT /login' => 405] as $call => $status) {
                [$method, $uri] = explode(' ', $call);
                foreach (['a full page load' => $html, 'an Inertia visit' => $inertia] as $how => $server) {
                    [$got, $page, $robots, $body] = $error($user, $method, $uri, $server);
                    $props = $page['props'] ?? [];
                    check($got === $status && ($page['component'] ?? null) === 'Workspace/Error/Page' && ($props['status'] ?? null) === $status && ($props['recovery_url'] ?? null) === $home && ($props['recovery_label'] ?? null) === 'Go to the home page' && ($props['home_url'] ?? null) === $home
                        && str_contains($robots, 'noindex') && ($props['breadcrumbs'] ?? null) === [] && ($props['layout']['breadcrumbs'] ?? null) === [] && ($props['shell']['kind'] ?? null) === 'app',
                        'kit.errors.home_url '.json_encode($homeUrl).': '.$call.' as '.$how.', signed in, is the kit\'s error page ('.$status.') with noindex, no trail, the app shell and "Go to the home page" to '.$home.' (got '.$got.' '.($page['component'] ?? substr($body, 0, 60)).' '.json_encode(array_intersect_key($props, array_flip(['recovery_url', 'recovery_label']))).' robots '.json_encode($robots).')');
                }
            }
        }
        [$got, $page, $robots] = $error(null, 'GET', '/nowhere', $html);
        check($got === 404 && ($page['component'] ?? null) === 'Workspace/Error/Page' && ($page['props']['shell']['kind'] ?? null) === 'guest' && str_contains($robots, 'noindex'), 'a guest\'s 404 is the same page, with the guest shell and noindex');
        // A 404 says the page isn't there; a 403 keeps the refusal's copy. A signed-in viewer and a guest get the same server message.
        $notFound = 'This page doesn’t exist. It may have moved, or the link may be wrong.';
        $refused = 'This request is unavailable. Your access or the resource may have changed.';
        foreach (['signed in' => $user, 'a guest' => null] as $who => $viewer) {
            foreach (['/nowhere' => [404, $notFound], '/kit-forbidden' => [403, $refused]] as $uri => [$status, $copy]) {
                [$got, $page] = $error($viewer, 'GET', $uri, $inertia);
                check($got === $status && ($page['props']['message'] ?? null) === $copy, $who.': a '.$status.' says '.json_encode($copy).' (got '.$got.' '.json_encode($page['props']['message'] ?? null).')');
            }
        }
        // A guest's way home is the public home, kit.errors.guest_home_url ("/" when unset), never the signed-in home_url, which would send them to sign in.
        foreach ([[null, null, '/'], ['/next', null, '/'], ['/next', '/site', '/site']] as [$homeUrl, $guestHome, $expected]) {
            config(['kit.errors.home_url' => $homeUrl, 'kit.errors.guest_home_url' => $guestHome]);
            foreach (['GET /nowhere' => 404, 'GET /kit-forbidden' => 403] as $call => $status) {
                [, $uri] = explode(' ', $call);
                [$got, $page] = $error(null, 'GET', $uri, $inertia);
                check($got === $status && ($page['props']['home_url'] ?? null) === $expected && ($page['props']['recovery_url'] ?? null) === $expected,
                    'home_url '.json_encode($homeUrl).', guest_home_url '.json_encode($guestHome).': a guest\'s '.$status.' goes home to '.$expected.' (got '.json_encode(array_intersect_key($page['props'] ?? [], array_flip(['home_url', 'recovery_url']))).')');
            }
        }
        config(['kit.errors.home_url' => null, 'kit.errors.guest_home_url' => null]);
        // An expired form: a real CSRF mismatch (ValidateCsrfToken runs outside unit tests, so in production here) is the "Page expired" page with Reload the page.
        foreach (['signed in' => $user, 'a guest' => null] as $who => $viewer) {
            [$got, $page, $robots] = $error($viewer, 'POST', '/notes', $inertia);
            $props = $page['props'] ?? [];
            check($got === 419 && ($page['component'] ?? null) === 'Workspace/Error/Page' && ($props['title'] ?? null) === 'Page expired' && ($props['recovery_label'] ?? null) === 'Reload the page' && ($props['message'] ?? null) === 'This page was open too long, so it expired. Reload it and try again.' && str_contains($robots, 'noindex') && ($props['breadcrumbs'] ?? null) === [],
                'a POST with no CSRF token, '.$who.', is the 419 "Page expired" page with Reload the page and noindex (got '.$got.' '.json_encode(array_intersect_key($props, array_flip(['title', 'recovery_label']))).')');
        }
        // A save sent after the session ended, from a current browser: `Sec-Fetch-Site: same-origin` passes Laravel 13's CSRF check before the token is read,
        // so `auth` answers. With the host's default guest redirect (bootstrap/app.php), an Inertia PUT would follow it to sign in and lose the form; it is
        // the 419 "Page expired" page instead, as the stale token's mismatch is without the header. A GET, a plain form post and JSON keep auth's answers.
        Authenticate::redirectUsing(fn () => route('login'));
        try {
            $sameOrigin = ['HTTP_SEC_FETCH_SITE' => 'same-origin', 'HTTP_X_XSRF_TOKEN' => 'stale-token-from-the-ended-session'];
            foreach (['no Sec-Fetch-Site' => [], 'Sec-Fetch-Site: same-origin' => $sameOrigin, 'Sec-Fetch-Site: cross-site' => [...$sameOrigin, 'HTTP_SEC_FETCH_SITE' => 'cross-site']] as $how => $extra) {
                [$got, $page] = $error(null, 'PUT', '/kit-save', [...$inertia, ...$extra]);
                check($got === 419 && ($page['component'] ?? null) === 'Workspace/Error/Page' && ($page['props']['title'] ?? null) === 'Page expired' && ($page['props']['recovery_label'] ?? null) === 'Reload the page',
                    'an Inertia PUT after the session ended, with a stale XSRF token and '.$how.', is the 419 "Page expired" page, never sign-in\'s redirect (got '.$got.' '.json_encode($page['component'] ?? null).')');
            }
            $plain = function (string $method, array $server) use ($app, $kernel): Symfony\Component\HttpFoundation\Response {
                Auth::guard('web')->logout();
                $request = Request::create('https://kit.test/kit-save', $method, server: $server);
                $app->instance('request', $request);

                return tap($kernel->handle($request), fn ($response) => $kernel->terminate($request, $response));
            };
            // The shell's Sign out and the focus shell's Switch account from a tab whose session already ended: an Inertia POST to Fortify's /logout or to
            // /switch-account goes to sign in, while another save is the 419.
            foreach (['/logout' => 'Sign out', '/switch-account' => 'Switch account'] as $uri => $what) {
                Auth::guard('web')->logout();
                $request = Request::create('https://kit.test'.$uri, 'POST', server: [...$inertia, ...$sameOrigin]);
                $app->instance('request', $request);
                $response = tap($kernel->handle($request), fn ($response) => $kernel->terminate($request, $response));
                [$save] = $error(null, 'PUT', '/kit-save', [...$inertia, ...$sameOrigin]);
                check(in_array($response->getStatusCode(), [302, 303], true) && $response->headers->get('Location') === 'https://kit.test/login' && $save === 419, 'a signed-out Inertia POST '.$uri.' (the shell\'s '.$what.') goes to sign in, not the 419, while an Inertia PUT is still the 419 (got '.$response->getStatusCode().' '.$response->headers->get('Location').', '.$save.')');
            }
            $response = $plain('GET', [...$inertia, 'HTTP_SEC_FETCH_SITE' => 'same-origin']);
            check(in_array($response->getStatusCode(), [302, 303], true) && $response->headers->get('Location') === 'https://kit.test/login', 'an Inertia GET after the session ended still goes to sign in (got '.$response->getStatusCode().' '.$response->headers->get('Location').')');
            $response = $plain('PUT', ['HTTP_ACCEPT' => 'text/html', ...$sameOrigin]);
            check(in_array($response->getStatusCode(), [302, 303], true) && $response->headers->get('Location') === 'https://kit.test/login', 'a plain form PUT (no X-Inertia) after the session ended still goes to sign in (got '.$response->getStatusCode().' '.$response->headers->get('Location').')');
            $response = $plain('PUT', ['HTTP_ACCEPT' => 'application/json', ...$sameOrigin]);
            check($response->getStatusCode() === 401, 'a JSON PUT after the session ended is still 401 (got '.$response->getStatusCode().')');
            $response = $plain('PUT', ['HTTP_ACCEPT' => 'application/json', 'HTTP_X_INERTIA' => 'true', ...$sameOrigin]);
            check($response->getStatusCode() === 401, 'a PUT that asks for JSON is still 401 even with X-Inertia: only a visit that wants a page is the 419 (got '.$response->getStatusCode().')');
        } finally {
            Authenticate::redirectUsing(fn () => null);
        }
        // JSON callers keep JSON, and the MCP and API paths never get the page.
        [$got, $page, , $body] = $error($user, 'GET', '/nowhere', ['HTTP_ACCEPT' => 'application/json']);
        check($got === 404 && is_string(json_decode($body, true)['message'] ?? null), 'a JSON request\'s 404 is still JSON');
        foreach (['/mcp/nowhere', '/api/nowhere'] as $uri) {
            [$got, $page, , $body] = $error($user, 'GET', $uri, ['HTTP_ACCEPT' => '*/*']);
            check($got === 404 && $page === [] && ! str_contains($body, 'Workspace/Error/Page'), 'GET '.$uri.' is not the kit\'s error page');
        }
    } finally {
        $app['env'] = $environment;
        config(['kit.errors.home_url' => null, 'kit.errors.guest_home_url' => null]);
        Auth::guard('web')->logout();
    }

    // An app that took 0.152 without scaffolding the error page: its root view loads each page's own Vite entry, and the build has no Workspace/Error/Page.vue.
    // Rendering the kit's page there would throw (the manifest refuses the entry) and turn every error into a 500; instead the error keeps its status as
    // Laravel's own page, and kit:preflight's probe says the page is missing. Once the page is scaffolded and built, the kit's page is back.
    mkdir($root.'/vite', 0700);
    file_put_contents($root.'/vite/app.blade.php', '@vite([\'resources/js/app.ts\', "resources/js/pages/{$page[\'component\']}.vue"])<div id="app" data-page="{{ json_encode($page) }}"></div>');
    $entry = fn (string $src): array => [$src => ['file' => 'assets/'.basename($src, '.'.pathinfo($src, PATHINFO_EXTENSION)).'.js', 'src' => $src, 'isEntry' => true]];
    foreach (['build-bare' => $entry('resources/js/app.ts'), 'build-page' => $entry('resources/js/app.ts') + $entry('resources/js/pages/Workspace/Error/Page.vue')] as $directory => $manifest) {
        mkdir($root.'/public/'.$directory, 0700, true);
        file_put_contents($root.'/public/'.$directory.'/manifest.json', json_encode($manifest));
    }
    $vite = $app->make(Illuminate\Foundation\Vite::class);
    $app['env'] = 'production';
    $finder = Illuminate\Support\Facades\View::getFinder();
    $paths = $finder->getPaths();
    $finder->setPaths([$root.'/vite', ...$paths]);
    $finder->flush();
    // An exception out of the exception handler is a 500 in a real app (its HandleExceptions answers it).
    $statusOf = function (string $method, string $uri) use ($error, $user, $html): array {
        try {
            [$got, $page] = $error($user, $method, $uri, $html);

            return [$got, $page['component'] ?? null];
        } catch (Throwable $thrown) {
            return [500, get_class($thrown).': '.$thrown->getMessage()];
        }
    };
    try {
        $vite->useBuildDirectory('build-bare');
        foreach (['GET /nowhere' => 404, 'POST /notes' => 419] as $call => $status) {
            [$got, $component] = $statusOf(...explode(' ', $call));
            check($got === $status && $component === null, 'without the error page in the Vite build, '.$call.' on a full page load is Laravel\'s own '.$status.' page, not a 500 (got '.$got.' '.$component.')');
        }
        check(app('kit.error-page-missing')() === true, 'kit:preflight\'s probe reports the error page missing from the app and its build');
        // No build at all (public/ has no manifest and no hot file): ErrorPages::built() can't tell, so the kit's page renders and its root view's @vite
        // throws. The error keeps its status as Laravel's own page (a registered code, its message), and the failure is reported, never a 500.
        $publicPath = $app->publicPath();
        mkdir($root.'/public-empty', 0700);
        $app->usePublicPath($root.'/public-empty');
        $reported = [];
        $app->make(ExceptionHandler::class)->reportable(function (Throwable $thrown) use (&$reported) {
            for (; $thrown !== null; $thrown = $thrown->getPrevious()) {
                $reported[] = $thrown::class;
            }
        });
        $app['router']->middleware('web')->get('gone', fn () => abort(404));
        $app['router']->middleware('web')->get('closed', fn () => throw new RuntimeException('test.closed'));
        $app['router']->getRoutes()->refreshNameLookups();
        $app->make(Registry::class)->errors(['test.closed' => 410], ['test.closed' => 'This is closed.']);
        try {
            foreach (['GET /gone' => 404, 'GET /nowhere' => 404, 'POST /notes' => 419] as $call => $status) {
                [$got, $component] = $statusOf(...explode(' ', $call));
                check($got === $status && $component === null, 'with no Vite manifest and no hot file, '.$call.' on a full page load is Laravel\'s own '.$status.' page, not a 500 (got '.$got.' '.$component.')');
            }
            [$got, , , $body] = $error($user, 'GET', '/closed', $html);
            check($got === 410 && $body === 'test.closed', 'with no Vite manifest, a registered code is its message at its status (got '.$got.' '.substr($body, 0, 60).')');
            check(in_array(Illuminate\Foundation\ViteManifestNotFoundException::class, $reported, true), 'the error page\'s failure to render is reported');
        } finally {
            $app->usePublicPath($publicPath);
        }
        mkdir($root.'/resources/js/pages/Workspace/Error', 0700, true);
        file_put_contents($root.'/'.Tey\Kit\Features\SessionUi\ErrorPages::PAGE, '<template><div /></template>');
        check(app('kit.error-page-missing')() === true, 'kit:preflight\'s probe still reports a scaffolded page the build lacks');
        $vite->useBuildDirectory('build-page');
        check(app('kit.error-page-missing')() === false, 'with the page scaffolded and built, the probe is quiet');
        [$got, $component] = $statusOf('GET', '/nowhere');
        check($got === 404 && $component === 'Workspace/Error/Page', 'with the page in the Vite build, a 404 is the kit\'s error page again (got '.$got.' '.$component.')');
        unlink($root.'/'.Tey\Kit\Features\SessionUi\ErrorPages::PAGE);
        $app->make(Registry::class)->errorPages(fn () => null);
        check(app('kit.error-page-missing')() === false, 'with the host\'s own errorPages() renderer, the probe is quiet though the kit\'s page is missing');
    } finally {
        $app['env'] = $environment;
        $finder->setPaths($paths);
        $finder->flush();
        $vite->useBuildDirectory('build');
        Auth::guard('web')->logout();
    }

    $loaded = forbidden();
    check($loaded === [], 'no workspace, access, workspace-ui, settings, Concierge, Pennant, multitenancy, spatie permission or tey/mod maintenance class was loaded'.($loaded === [] ? '' : ': '.implode(', ', $loaded)));
    echo "session-ui on a core and shell host: a synthetic host app, then HTTP on SQLite memory with real Fortify and Inertia. No browser or consumer acceptance.\n";
} catch (Throwable $error) {
    fwrite(STDERR, 'FAIL '.$error->getMessage()."\n".$error->getTraceAsString()."\n");
    exit(1);
}
