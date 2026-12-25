<?php

// session-ui's account home on a core and shell host (`kit.routes.session-ui.account` on, no workspace-ui): Account at /me lists Profile, Password and
// Security, each page renders in the Account frame with its own section current and a trail under Account, the time format offers the language's own clock
// (no workspace's), the clock saves, and the account menu links Account settings. GET /session?as=<id> (and the deprecated /kit/session) answers { signed_in, workspace_matches, guest } (signed_in true only for that
// person, guest true only signed out) with a fresh XSRF-TOKEN, behind no auth, and the page's `pageSession` share names who it was rendered for. No workspace, access or Concierge class is loaded. Synthetic host app in a
// temp directory, SQLite memory, real Fortify and Inertia, synthetic users; no network, no browser.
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
    $root = sys_get_temp_dir().'/kit-session-ui-account-'.bin2hex(random_bytes(8));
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
        'kit' => ['features' => ['core', 'shell', 'session-ui'], 'models' => ['user' => CoreUser::class], 'routes' => ['session-ui' => ['account' => true]]],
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
    $send = function (?CoreUser $viewer, string $method, string $uri, array $data = []) use ($app, $dispatch, $inertia): array {
        Auth::guard('web')->logout();
        if ($viewer !== null) {
            Auth::guard('web')->login($viewer);
        }
        $request = Request::create('https://kit.test'.$uri, $method, $data, server: $inertia);
        $request->setUserResolver(fn () => Auth::guard('web')->user());
        $response = $dispatch($request);

        return [$response->getStatusCode(), json_decode((string) $response->getContent(), true) ?? [], $response->headers->get('Location'), $response->headers->get('Cache-Control')];
    };
    $crumbs = fn (array $page): array => array_column($page['props']['layout']['breadcrumbs'] ?? [], 'label');
    // The section sidebar: each item's label, and which one is current.
    $nav = fn (array $page): array => array_merge(...array_map(fn (array $group): array => array_map(fn (array $item): string => $item['label'].($item['current'] ? '*' : ''), $group['items']), $page['props']['layout']['navigation'] ?? [['items' => []]]));

    $names = array_count_values(array_filter(array_map(fn ($route): ?string => $route->getName(), $app['router']->getRoutes()->getRoutes())));
    check(array_intersect_key($names, array_flip(['me.index', 'me.profile', 'me.password', 'me.security'])) === ['me.index' => 1, 'me.profile' => 1, 'me.password' => 1, 'me.security' => 1], 'the account home\'s routes are there, each once: me.index, me.profile, me.password and me.security');
    check(! isset($names['me.delete']) && ! isset($names['workspaces.index']), 'and no Delete account or workspace list (workspace-ui\'s)');
    check(array_column($registry->settingsSections('personal'), 'key') === ['profile', 'password', 'security'], 'session-ui registers the personal sections: Profile, Password, Security');

    [$status, $page] = $send($user, 'GET', '/me');
    check($status === 200 && ($page['component'] ?? null) === 'Workspace/Sections/Index/Page', 'GET /me is the account landing (Workspace/Sections/Index/Page) ('.$status.')');
    $listed = array_merge(...array_map(fn (array $group): array => array_column($group['sections'], 'label'), $page['props']['groups'] ?? [['sections' => []]]));
    check($listed === ['Profile', 'Password', 'Security'] && $crumbs($page) === ['Account'], 'it lists Profile, Password and Security, and Account is its own root ('.json_encode([$listed, $crumbs($page)]).')');

    // Each account page names itself in the document title (WCAG 2.4.2), Account included: with no workspaces its crumb is the trail's root, at /me, not the home icon.
    foreach (['/me' => 'Account · Northwind Farms', '/me/profile' => 'Profile · Account · Northwind Farms', '/me/password' => 'Password · Account · Northwind Farms', '/me/security' => 'Security · Account · Northwind Farms'] as $uri => $expected) {
        [, $titled] = $send($user, 'GET', $uri);
        check(($titled['props']['layout']['documentTitle'] ?? null) === $expected && str_starts_with($expected, ($titled['props']['layout']['title'] ?? '?').' · '), 'GET '.$uri.' is titled "'.$expected.'", its heading first ('.json_encode($titled['props']['layout']['documentTitle'] ?? null).')');
    }

    [$status, $page] = $send($user, 'GET', '/me/profile');
    check($status === 200 && ($page['component'] ?? null) === 'Workspace/Account/Profile/Page' && $crumbs($page) === ['Account', 'Profile'] && $nav($page) === ['Profile*', 'Password', 'Security'], 'GET /me/profile is Profile, under Account, with its own section current in the sidebar ('.json_encode([$crumbs($page), $nav($page)]).')');
    check(($page['props']['workspace_clock'] ?? null) === false && ($page['props']['clock'] ?? null) === 'workspace', 'with no workspaces, its default time format is the language\'s own, not a workspace\'s (workspace_clock false)');
    check(str_contains((string) file_get_contents(dirname(__DIR__).'/resources/features/workspace-ui/pages/Workspace/Account/Profile/Page.vue.stub'), "props.workspace_clock\n        ? { value: 'workspace', label: 'Use workspace setting'"), 'and the page names the workspace only while workspace_clock is true');

    [$status, $page] = $send($user, 'GET', '/me/password');
    check($status === 200 && ($page['component'] ?? null) === 'Workspace/Account/Password/Page' && $crumbs($page) === ['Account', 'Password'] && $nav($page) === ['Profile', 'Password*', 'Security'], 'GET /me/password is Password, under Account, with its section current ('.json_encode([$crumbs($page), $nav($page)]).')');

    [$status, $page] = $send($user, 'GET', '/me/security');
    check($status === 200 && ($page['component'] ?? null) === 'Workspace/Account/Security/Page' && $crumbs($page) === ['Account', 'Security'] && $nav($page) === ['Profile', 'Password', 'Security*'], 'GET /me/security is Security, now under Account (Account › Security), with its section current ('.json_encode([$crumbs($page), $nav($page)]).')');
    // While two-factor setup is pending the page carries the secret (qr_svg, secret_key), so no cache keeps it and Telescope's kit filter drops its body.
    $views = sys_get_temp_dir().'/kit-account-views-'.bin2hex(random_bytes(4));
    mkdir($views);
    file_put_contents($views.'/app.blade.php', '<div data-page="{{ json_encode($page) }}"></div>');
    app('view')->addLocation($views);
    $first = $dispatch(tap(Request::create('https://kit.test/me/security', 'GET', server: ['HTTP_ACCEPT' => 'text/html']), fn (Request $r) => $r->setUserResolver(fn () => Auth::guard('web')->user())));
    $json = $dispatch(tap(Request::create('https://kit.test/me/security', 'GET', server: ['HTTP_ACCEPT' => 'application/json']), fn (Request $r) => $r->setUserResolver(fn () => Auth::guard('web')->user())));
    $noStore = fn (?string $header): bool => str_contains((string) $header, 'no-store') && str_contains((string) $header, 'private');
    check($noStore($send($user, 'GET', '/me/security')[3]) && $noStore($first->headers->get('Cache-Control')) && $noStore($json->headers->get('Cache-Control')), 'GET /me/security sends Cache-Control: no-store, private on an Inertia visit, a first load ('.$first->getStatusCode().') and as JSON ('.$json->getStatusCode().')');

    [$status, , $location] = $send($user, 'PUT', '/me/profile/clock', ['clock' => '24h', 'timezone' => 'America/Toronto']);
    check($status === 303 && Tey\Kit\Features\SessionUi\ClientClock::own($user->id) === '24h' && Tey\Kit\Features\SessionUi\UserState::get($user->id, 'timezone') === 'America/Toronto', 'PUT /me/profile/clock saves the time format and time zone ('.$status.')');
    $send($user, 'PUT', '/me/profile/clock', ['clock' => 'workspace']);
    check(Tey\Kit\Features\SessionUi\ClientClock::own($user->id) === null, 'and the default choice forgets the person\'s own clock');

    [, $page] = $send($user, 'GET', '/me/profile');
    $items = $page['props']['shell']['user']['items'] ?? [];
    check(in_array(['label' => 'Account settings', 'url' => '/me/profile', 'current' => true, 'group' => 'account'], $items, true), 'the account menu links Account settings to /me/profile, current there ('.json_encode($items).')');

    [$status] = $send(null, 'GET', '/me/profile');
    check($status !== 200 && Auth::guard('web')->guest(), 'a guest does not get the page ('.$status.')');

    // GET /session (SessionStatusController, `kit.routes.session-ui.check_path`), which a kit form asks after a save comes back 419: in the `web` group,
    // throttled, never behind `auth`, never cached; the deprecated GET /kit/session beside it, the same. Signed in, signed out, and signed back in by a
    // remember-me cookie; through the CSRF middleware its answer carries a fresh XSRF-TOKEN cookie.
    foreach (['kit.session' => 'session', 'kit.session.legacy' => 'kit/session'] as $name => $uri) {
        $route = $app['router']->getRoutes()->getByName($name);
        $middleware = $route?->gatherMiddleware() ?? [];
        check($route !== null && $route->uri() === $uri && $route->methods() === ['GET', 'HEAD'] && in_array('web', $middleware, true) && in_array('throttle:60,1', $middleware, true), 'GET /'.$uri.' is in the web group and throttled ('.json_encode($middleware).')');
        check(array_filter($middleware, fn ($name): bool => is_string($name) && (str_starts_with($name, 'auth') || str_starts_with($name, 'guest') || str_contains($name, 'Authenticate'))) === [], 'GET /'.$uri.' has no auth or guest middleware');
    }
    $app['router']->middlewareGroup('web', [StartSession::class, Illuminate\Foundation\Http\Middleware\PreventRequestForgery::class, HandleInertiaRequests::class]);
    $session = function (array $cookies = [], ?string $as = null, string $path = '/session') use ($dispatch, $user): array {
        $as ??= (string) $user->id;
        $response = $dispatch(Request::create('https://kit.test'.$path.($as === '' ? '' : '?as='.$as), 'GET', cookies: $cookies, server: ['HTTP_ACCEPT' => 'application/json']));
        $xsrf = array_values(array_filter($response->headers->getCookies(), fn ($cookie): bool => $cookie->getName() === 'XSRF-TOKEN'));

        return [$response->getStatusCode(), json_decode((string) $response->getContent(), true), (string) $response->headers->get('Cache-Control'), $xsrf[0] ?? null];
    };
    Auth::guard('web')->login($user);
    [$status, $body, $cache, $xsrf] = $session();
    check($status === 200 && $body === ['signed_in' => true, 'workspace_matches' => true, 'guest' => false], 'signed in, asked as that person, it answers { signed_in: true, workspace_matches: true, guest: false } ('.$status.' '.json_encode($body).')');
    check(str_contains($cache, 'no-store'), 'never cached ('.$cache.')');
    check($xsrf !== null && $xsrf->getValue() === $app['session']->driver()->token() && ! $xsrf->isHttpOnly(), 'its answer sets the XSRF-TOKEN cookie to the session\'s token, readable by the page\'s script');
    // The deprecated /kit/session (a tab opened before the upgrade) answers the same, with the same fresh token and no-store.
    [$legacyStatus, $legacyBody, $legacyCache, $legacyXsrf] = $session([], null, '/kit/session');
    check($legacyStatus === 200 && $legacyBody === $body && str_contains($legacyCache, 'no-store') && $legacyXsrf !== null, 'the deprecated GET /kit/session answers as /session does ('.$legacyStatus.' '.json_encode($legacyBody).')');
    $other = CoreUser::create(['name' => 'Bea Example', 'email' => 'bea@example.test', 'email_verified_at' => now(), 'password' => Hash::make('another passphrase')]);
    [, $asOther] = $session([], (string) $other->id);
    [, $asNobody] = $session([], '');
    check($asOther === ['signed_in' => false, 'workspace_matches' => true, 'guest' => false] && $asNobody === ['signed_in' => false, 'workspace_matches' => true, 'guest' => false], 'asked as someone else, or with no `as`, it answers { signed_in: false } (and workspace_matches true: it says nothing about another person\'s session; guest false: someone is signed in, so a guest page never retries): the page\'s person is not the one signed in ('.json_encode([$asOther, $asNobody]).')');
    Auth::guard('web')->logout();
    Auth::guard('web')->login($other);
    [, $swapped] = $session();
    check($swapped === ['signed_in' => false, 'workspace_matches' => true, 'guest' => false], 'signed out and back in as another person, a page rendered for the first person is told signed out ('.json_encode($swapped).')');
    [, $asSelf] = $session([], (string) $other->id);
    $request = Request::create('https://kit.test/session?as='.$other->id.'&in=3', 'GET', server: ['HTTP_ACCEPT' => 'application/json']);
    $inSomewhere = json_decode((string) $dispatch($request)->getContent(), true);
    check($inSomewhere === ['signed_in' => false, 'workspace_matches' => false, 'guest' => false], 'with no workspaces, a page that names one (`in`) never matches: not retried there ('.json_encode($inSomewhere).')');
    check($asSelf === ['signed_in' => true, 'workspace_matches' => true, 'guest' => false], 'and that other person, asking as themselves, is told signed in');
    Auth::guard('web')->logout();
    Auth::guard('web')->login($user);
    Auth::guard('web')->logout();
    $app['session']->driver()->flush();
    [$status, $body, , $xsrf] = $session();
    check($status === 200 && $body === ['signed_in' => false, 'workspace_matches' => true, 'guest' => true] && $xsrf !== null, 'signed out, it answers { signed_in: false, guest: true } with a 200, not a redirect to sign in, and still sets XSRF-TOKEN ('.$status.' '.json_encode($body).')');
    // A page drawn for a guest (a public form) asks with no `as`: `guest` says no one has signed in since, so its 419 may be retried once.
    [, $asGuest] = $session([], '');
    check($asGuest === ['signed_in' => false, 'workspace_matches' => true, 'guest' => true], 'signed out, asked with no `as` (a guest page), it answers { guest: true } ('.json_encode($asGuest).')');
    Auth::forgetGuards();
    $user->forceFill(['remember_token' => str_repeat('r', 60)])->save();
    [, $body] = $session([Auth::guard('web')->getRecallerName() => $user->id.'|'.str_repeat('r', 60).'|'.$user->password]);
    check($body === ['signed_in' => true, 'workspace_matches' => true, 'guest' => false] && Auth::guard('web')->id() === $user->id, 'a remember-me cookie with no session signs back in, and it answers { signed_in: true } ('.json_encode($body).')');
    Auth::guard('web')->logout();
    Auth::forgetGuards();
    [, $page] = $send($user, 'GET', '/me/profile');
    [, $guestPage] = $send(null, 'GET', '/login');
    check(($page['props']['pageSession'] ?? null) === ['user' => $user->id, 'workspace' => null, 'path' => '/session'] && ($guestPage['props']['pageSession'] ?? null) === ['user' => null, 'workspace' => null, 'path' => '/session'], 'the `pageSession` share names the page\'s person ('.$user->id.'), null for a guest, and the session check\'s path ('.json_encode([$page['props']['pageSession'] ?? null, $guestPage['props']['pageSession'] ?? null]).')');
    // Deprecated for this release: `kitSession`, the same ids for a tab still on 0.186's client (which reads it and sends X-Kit-Page-*), no path.
    check(($page['props']['kitSession'] ?? null) === ['user' => $user->id, 'workspace' => null] && ($guestPage['props']['kitSession'] ?? null) === ['user' => null, 'workspace' => null], 'the deprecated `kitSession` share still carries the same { user, workspace } ('.json_encode([$page['props']['kitSession'] ?? null, $guestPage['props']['kitSession'] ?? null]).')');

    $loaded = forbidden();
    check($loaded === [], 'no workspace, access, workspace-ui, settings, Concierge, Pennant, multitenancy, spatie permission or tey/mod maintenance class was loaded'.($loaded === [] ? '' : ': '.implode(', ', $loaded)));
    echo "session-ui's account home on a core and shell host: a synthetic host app, then HTTP on SQLite memory with real Fortify and Inertia. No browser or consumer acceptance.\n";
} catch (Throwable $error) {
    fwrite(STDERR, 'FAIL '.$error->getMessage()."\n".$error->getTraceAsString()."\n");
    exit(1);
}
