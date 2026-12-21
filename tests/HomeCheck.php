<?php

// The kit's home (kit.home, workspace-ui's HomeController): one workspace is its dashboard; several go to the workspace last used while the person is still an
// active member who may open it, else the workspace list; a stale session workspace never leaks; a guest signs in first; and sign-in lands there.
// SQLite memory, real Concierge, Fortify and Inertia, synthetic users and workspaces (Northwind Farms, Acme Travel); no network.
use Illuminate\Auth\AuthServiceProvider;
use Illuminate\Auth\Middleware\Authenticate;
use Illuminate\Auth\Middleware\RedirectIfAuthenticated;
use Illuminate\Auth\Passwords\PasswordResetServiceProvider;
use Illuminate\Bus\BusServiceProvider;
use Illuminate\Cache\CacheServiceProvider;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Config\Repository;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Contracts\Http\Kernel;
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
use Tey\Kit\Features\Workspaces\WorkspaceUrl;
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
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Illuminate\Translation\TranslationServiceProvider;
use Illuminate\Validation\ValidationServiceProvider;
use Illuminate\View\ViewServiceProvider;
use Inertia\ServiceProvider;
use Laravel\Fortify\Fortify;
use Laravel\Fortify\FortifyServiceProvider;
use Laravel\Passport\HasApiTokens;
use Laravel\Passport\PassportServiceProvider;
use Laravel\Pennant\Feature;
use Laravel\Pennant\PennantServiceProvider;
use Monolog\Handler\NullHandler;
use Spatie\LaravelData\LaravelDataServiceProvider;
use Spatie\LaravelSettings\LaravelSettingsServiceProvider;
use Spatie\Multitenancy\MultitenancyServiceProvider;
use Spatie\Permission\PermissionServiceProvider;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\NullOutput;
use Tey\Concierge\Actions\SyncRoleDefinitions;
use Tey\Concierge\Concierge;
use Tey\Concierge\ConciergeServiceProvider;
use Tey\Concierge\Contracts\Member;
use Tey\Concierge\Enums\MembershipStatus;
use Tey\Concierge\Support\ConciergeModels;
use Tey\Kit\Features\Access\Capabilities;
use Tey\Kit\Features\Access\Console\SyncPermissionsCommand;
use Tey\Kit\Features\Core\Registry;
use Tey\Kit\Features\Core\RequestMemo;
use Tey\Kit\Features\FeaturesServiceProvider;
use Tey\Kit\Features\SessionUi\Http\Middleware\HandleInertiaRequests;
use Tey\Kit\Features\SessionUi\PageShell;
use Tey\Kit\Features\Workspaces\Concerns\HasWorkspaces;
use Tey\Kit\Features\Workspaces\Models\Workspace;
use Tey\Mod\ModServiceProvider;

$loader = require $argv[1];
$loader->addPsr4('Tey\\Kit\\', dirname(__DIR__).'/src', true);

function httpCheck(bool $ok, string $message): void
{
    if (! $ok) {
        throw new RuntimeException($message);
    }
    echo 'PASS '.$message."\n";
}

class HttpUser extends Authenticatable implements Member, MustVerifyEmail
{
    use HasApiTokens, HasWorkspaces, Illuminate\Auth\MustVerifyEmail, Illuminate\Notifications\Notifiable, Laravel\Fortify\TwoFactorAuthenticatable;

    protected $table = 'users';

    protected $guarded = [];
}

// The kit's concierge defaults name the host's App\Models\User.
class_alias(HttpUser::class, 'App\Models\User');

try {
    $base = sys_get_temp_dir().'/kit-home-'.bin2hex(random_bytes(4));
    register_shutdown_function(fn () => exec('rm -rf '.escapeshellarg($base)));
    mkdir($base.'/bootstrap/cache', 0777, true);
    mkdir($base.'/storage/framework/views', 0777, true);
    $app = new Application($base);
    $app->useStoragePath($base.'/storage');
    $app->singleton(Kernel::class, Illuminate\Foundation\Http\Kernel::class);
    $app->singleton(Illuminate\Contracts\Console\Kernel::class, Illuminate\Foundation\Console\Kernel::class);
    $app->singleton(ExceptionHandler::class, Handler::class);
    $app->instance('env', 'testing');
    $app->instance('config', $config = new Repository([
        'app' => ['name' => 'Kit', 'url' => 'https://kit.test', 'locale' => 'en', 'key' => 'base64:'.base64_encode(random_bytes(32)), 'cipher' => 'AES-256-CBC', 'debug' => false, 'env' => 'testing'],
        'auth' => ['defaults' => ['guard' => 'web', 'passwords' => 'users'], 'guards' => ['web' => ['driver' => 'session', 'provider' => 'users']], 'providers' => ['users' => ['driver' => 'eloquent', 'model' => HttpUser::class]]],
        'cache' => ['default' => 'array', 'stores' => ['array' => ['driver' => 'array']], 'prefix' => ''],
        'session' => ['driver' => 'array', 'lifetime' => 120, 'cookie' => 's', 'path' => '/', 'domain' => null, 'secure' => false, 'http_only' => true, 'same_site' => 'lax', 'partitioned' => false, 'lottery' => [0, 100], 'expire_on_close' => false, 'encrypt' => false, 'files' => $base.'/storage'],
        'view' => ['paths' => [], 'compiled' => $base.'/storage/framework/views'],
        'database' => ['default' => 'testing', 'connections' => ['testing' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '', 'foreign_key_constraints' => false]]],
        'kit' => ['app_id' => null, 'features' => ['core', 'workspaces', 'access', 'settings', 'session-ui', 'workspace-ui'], 'models' => ['user' => HttpUser::class], 'capabilities' => ['workspace.settings' => true, 'workspace.dashboard' => true, 'workspace.search' => true]],
        'concierge' => ['invitations' => ['deliver' => true]], 'queue' => ['default' => 'sync', 'connections' => ['sync' => ['driver' => 'sync']]], 'mail' => ['default' => 'array', 'mailers' => ['array' => ['transport' => 'array']], 'from' => ['address' => 'kit@example.test', 'name' => 'Kit']],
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
        ModServiceProvider::class, PermissionServiceProvider::class, MultitenancyServiceProvider::class, LaravelSettingsServiceProvider::class, LaravelDataServiceProvider::class,
        PennantServiceProvider::class, FeaturesServiceProvider::class, ConciergeServiceProvider::class, PassportServiceProvider::class, FortifyServiceProvider::class, ServiceProvider::class, NotificationServiceProvider::class, MailServiceProvider::class, PasswordResetServiceProvider::class,
    ] as $provider) {
        $app->register($provider);
    }
    $app->make(Registry::class);
    // The host's `web` group, with an Inertia middleware (the kit's plain one): session-ui's props are shared by its provider, not by a middleware.
    $app->make(Kernel::class)->setMiddlewareGroups(['web' => [StartSession::class, HandleInertiaRequests::class]]);
    $app->boot();
    // This host signs the same people in more often than the kit's login limiter allows in a minute: its own limiter of that name wins.
    RateLimiter::for('login', fn (): Limit => Limit::none());
    $app['router']->aliasMiddleware('auth', Authenticate::class);
    // The kit's lang, as KitServiceProvider loads it: the plain breach message comes from kit::validation.
    $app['translator']->addNamespace('kit', dirname(__DIR__).'/lang');
    $app['router']->aliasMiddleware('throttle', ThrottleRequests::class);
    $app['router']->aliasMiddleware('guest', RedirectIfAuthenticated::class);

    // Real tables: the host's users, Concierge's, spatie's, and the kit's own migration stubs.
    Schema::create('users', function (Blueprint $table) {
        $table->id();
        $table->string('name');
        $table->string('email')->unique();
        $table->timestamp('email_verified_at')->nullable();
        $table->string('password')->nullable();
        $table->rememberToken();
        $table->timestamps();
    });
    foreach (glob(dirname(__DIR__).'/database/migrations/*/*.php') as $file) {
        $stubs[basename($file)] = $file;
    }
    ksort($stubs);
    foreach (glob(dirname(__DIR__).'/vendor/tey/concierge/database/migrations/*.php') as $file) {
        (require $file)->up();
    }
    foreach (glob(dirname(__DIR__).'/vendor/laravel/passport/database/migrations/*.php') as $file) {
        (require $file)->up();
    }
    // The shell reads avatars through medialibrary.
    (require dirname(__DIR__).'/vendor/spatie/laravel-medialibrary/database/migrations/create_media_table.php.stub')->up();
    foreach ($stubs as $file) {
        (require $file)->up();
    }
    $app['router']->getRoutes()->refreshNameLookups();

    $config->set('concierge.roles', ['owner' => ['label' => 'Owner', 'grantable_by' => []], 'admin' => ['label' => 'Admin', 'grantable_by' => ['owner']], 'member' => ['label' => 'Member', 'grantable_by' => ['owner', 'admin']]]);
    SyncRoleDefinitions::run();
    // The console kernel would bootstrap the app again and reload its config, so the command runs on its own.
    $sync = new SyncPermissionsCommand;
    $sync->setLaravel($app);
    $registry = $app->make(Registry::class);

    $provision = function (string $name, string $slug) use ($registry): Workspace {
        $workspace = Workspace::create(['name' => $name, 'slug' => $slug]);
        $workspace->execute(function () use ($registry, $workspace): void {
            foreach ($registry->provisioners() as $provision) {
                $provision($workspace);
            }
        });

        return $workspace;
    };
    $join = function (HttpUser $user, Workspace $workspace) use ($sync): void {
        ConciergeModels::membership()::query()->create(['workspace_id' => $workspace->id, 'user_id' => $user->id, 'status' => MembershipStatus::Active, 'joined_at' => now()]);
        app(Concierge::class)->context()->run($workspace, fn () => $user->assignRole('owner'), [$user]);
        $sync->run(new ArrayInput([]), new NullOutput);
    };
    $northwind = $provision('Northwind Farms', 'northwind');
    $acme = $provision('Acme Travel', 'acme');
    $solo = HttpUser::create(['name' => 'Solo Person', 'email' => 'solo@example.test', 'email_verified_at' => now()]);
    $join($solo, $northwind);
    $many = HttpUser::create(['name' => 'Many Person', 'email' => 'many@example.test', 'email_verified_at' => now(), 'password' => Hash::make('a long passphrase')]);
    $join($many, $northwind);
    $join($many, $acme);

    // One request through the router, with a session the array handler keeps between requests (cookie `s`): [status, Location, Inertia component, session id].
    $handler = $app['session']->driver()->getHandler();
    $send = function (?object $user, string $method, string $path, array $session = [], array $data = []) use ($app, $handler): array {
        Auth::guard('web')->logout();
        if ($user !== null) {
            Auth::guard('web')->setUser($user);
        }
        // The session manager keeps one store, which would merge the last request's attributes into this one: emptied first.
        $app['session']->driver()->flush();
        $id = bin2hex(random_bytes(20));
        $handler->write($id, serialize(['_token' => 'token', ...$session]));
        $request = Request::create('https://kit.test'.$path, $method, $data, ['s' => $id], server: ['HTTP_X_INERTIA' => 'true', 'HTTP_ACCEPT' => 'text/html, application/xhtml+xml', 'HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest']);
        $request->setUserResolver(fn () => Auth::guard('web')->user());
        $app->instance('request', $request);
        RequestMemo::instance()->flush();
        try {
            $response = $app['router']->dispatch($request);
        } catch (Throwable $error) {
            $response = $app->make(ExceptionHandler::class)->render($request, $error);
        }
        Feature::flushCache();

        return [$response->getStatusCode(), $response->headers->get('Location'), json_decode((string) $response->getContent(), true)['component'] ?? null, $request->hasSession() ? $request->session()->getId() : null];
    };
    $home = fn (?object $user, array $session = []): array => array_slice($send($user, 'GET', '/', $session), 0, 3);
    // Anyone signed in with no workspace to go to lands on the workspace list.
    $list = [302, 'https://kit.test/me/workspaces', null];

    // One workspace: "/" redirects to its dashboard in the full form, temporary and never cached (it varies by session).
    httpCheck($home($solo) === [302, 'https://kit.test/@northwind', null], 'one workspace: "/" redirects to /@northwind ('.json_encode($home($solo)).')');
    // Its links to the dashboard point there too, not at "/" (one redirect per click); other pages keep the short form.
    $links = (function () use ($app, $solo, $northwind): array {
        Auth::guard('web')->setUser($solo);
        $request = Request::create('https://kit.test/projects');
        $request->setUserResolver(fn () => $solo);
        $app->instance('request', $request);
        $links = [WorkspaceUrl::to($northwind->id, '', null, $request), WorkspaceUrl::localise('https://kit.test/@northwind', $request), WorkspaceUrl::to($northwind->id, 'projects', null, $request), WorkspaceUrl::localise('/@northwind/projects?x=1', $request)];
        Auth::guard('web')->logout();

        return $links;
    })();
    httpCheck($links === ['/@northwind', '/@northwind', '/projects', '/projects?x=1'], 'one workspace: the dashboard\'s link is /@northwind, other pages stay short ('.json_encode($links).')');
    $headers = (function () use ($app, $solo): array {
        Auth::guard('web')->setUser($solo);
        $request = Request::create('https://kit.test/');
        $request->setLaravelSession($app['session']->driver());
        $app->instance('request', $request);
        $response = $app['router']->dispatch($request);
        Auth::guard('web')->logout();

        return [str_contains((string) $response->headers->get('Cache-Control'), 'no-store'), str_contains((string) $response->headers->get('Vary'), 'Cookie')];
    })();
    httpCheck($headers === [true, true], 'the signed-in redirect is no-store and varies by Cookie ('.json_encode($headers).')');

    // Several, with a current one: "/" sends the person to it.
    httpCheck($home($many, ['kit' => ['workspace' => $acme->id]]) === [302, 'https://kit.test/@acme', null], 'several workspaces with Acme Travel current: "/" redirects to /@acme ('.json_encode($home($many, ['kit' => ['workspace' => $acme->id]])).')');
    httpCheck($home($many, ['kit' => ['workspace' => $northwind->id]]) === [302, 'https://kit.test/@northwind', null], 'several workspaces with Northwind Farms current: "/" redirects to /@northwind');
    // Opening a workspace page is what makes it current: the session's kit.workspace, kept by ResolveWorkspace.
    $opened = $send($many, 'GET', '/@acme');
    httpCheck($opened[0] === 200 && $handler->read($opened[3]) !== '' && data_get(unserialize($handler->read($opened[3])), 'kit.workspace') === $acme->id, 'opening /@acme makes it the session\'s current workspace (kit.workspace)');

    // Several, none current: the list.
    httpCheck($home($many) === $list, 'several workspaces, none current: "/" redirects to /me/workspaces ('.json_encode($home($many)).')');

    // A workspace the person is not a member of, named in the session: never followed.
    $other = $provision('Other Org', 'other-org');
    httpCheck($home($many, ['kit' => ['workspace' => $other->id]]) === $list, 'a session workspace the person was never a member of falls back to the list');
    httpCheck($home($many, ['kit' => ['workspace' => 999999]]) === $list, 'a session workspace that does not exist falls back to the list');

    // Stale memberships: suspended, then removed. Each falls back to the list and never names the workspace.
    $membership = fn (): object => ConciergeModels::membership()::query()->where('user_id', $many->id)->where('workspace_id', $acme->id)->firstOrFail();
    $third = $provision('Third Co', 'third-co');
    $join($many, $third);
    foreach ([MembershipStatus::Suspended, MembershipStatus::Removed] as $stale) {
        $membership()->update(['status' => $stale]);
        httpCheck($home($many, ['kit' => ['workspace' => $acme->id]]) === $list, 'a '.$stale->value.' membership in the session\'s workspace falls back to the list');
    }
    $membership()->update(['status' => MembershipStatus::Active]);
    httpCheck($home($many, ['kit' => ['workspace' => $acme->id]]) === [302, 'https://kit.test/@acme', null], 'restored to active, it is followed again');

    // Not admitted: still an active member, but the workspace's pages refuse (admission_required), so "/" does not send the person there.
    $acme->forceFill(['admitted' => false])->save();
    httpCheck($home($many, ['kit' => ['workspace' => $acme->id]]) === $list, 'a workspace that is not admitted falls back to the list');
    $acme->forceFill(['admitted' => true])->save();

    // Deleted: the row is gone.
    $third->delete();
    httpCheck($home($many, ['kit' => ['workspace' => $third->id]]) === $list, 'a deleted session workspace falls back to the list');

    // The dashboard turned off is not a refusal of the workspace: "/" still sends the person to its root, which opens its first page (test:workspace-root).
    app(Capabilities::class)->setForWorkspace('workspace.dashboard', $acme, false);
    try {
        httpCheck($home($many, ['kit' => ['workspace' => $acme->id]]) === [302, 'https://kit.test/@acme', null], 'dashboard off: "/" still sends a person with several workspaces to their last one, not the list ('.json_encode($home($many, ['kit' => ['workspace' => $acme->id]])).')');
        $root = $send($many, 'GET', '/@acme');
        httpCheck($root[0] === 302 && $root[1] !== 'https://kit.test/@acme', 'and that root opens another page instead of a 404 ('.json_encode(array_slice($root, 0, 2)).')');
    } finally {
        app(Capabilities::class)->setForWorkspace('workspace.dashboard', $acme, null);
    }

    // A guest: sign-in when the app has no marketing page, else that page, served at "/" and varying by Cookie.
    httpCheck($home(null)[0] === 302 && $home(null)[1] === 'https://kit.test/login', 'with no kit.home_guest, a guest at "/" is sent to sign in ('.json_encode($home(null)).')');
    config(['kit.home_guest' => HomeMarketingPage::class]);
    $marketing = $app['router']->dispatch(tap(Request::create('https://kit.test/'), fn ($r) => $r->setLaravelSession($app['session']->driver())));
    config(['kit.home_guest' => null]);
    httpCheck($marketing->getStatusCode() === 200 && $marketing->getContent() === 'marketing' && str_contains((string) $marketing->headers->get('Vary'), 'Cookie'), 'with kit.home_guest, a guest at "/" gets the app\'s marketing page, varying by Cookie');

    // Sign-in lands on kit.home, which sends the person to the workspace they last used.
    httpCheck(Fortify::redirects('login') === '/' && config('fortify.home') === config('kit.home'), 'with workspace-ui, Fortify\'s home is kit.home');
    [$status, $location, , $session] = $send(null, 'POST', '/login', ['kit' => ['workspace' => $acme->id]], ['email' => 'many@example.test', 'password' => 'a long passphrase']);
    httpCheck($status === 302 && $location === 'https://kit.test/@acme' && Auth::guard('web')->id() === $many->id, 'signing in with Acme Travel last used redirects straight to /@acme, in one hop ('.$status.' '.$location.')');
    $after = unserialize($handler->read($session));
    // Replayed under a new session id, after this harness's logout() between requests ended that device (its row): without its device key it is a
    // session from before signed-in devices, which gets a new row, rather than a copy of an ended one, which is signed out.
    unset($after['kit']['device']);
    httpCheck($home($many, $after) === [302, 'https://kit.test/@acme', null], 'and kit.home, with the signed-in session, redirects to the last-used workspace, /@acme');
    // Sign-in decides the destination once (HomeDestination), as "/" and the list would: one redirect, never through either.
    $signIn = function (string $email, array $session = []) use ($send): array {
        [$status, $location] = $send(null, 'POST', '/login', $session, ['email' => $email, 'password' => 'a long passphrase']);

        return [$status, $location];
    };
    $solo->forceFill(['password' => Hash::make('a long passphrase')])->save();
    httpCheck($signIn('solo@example.test') === [302, 'https://kit.test/@northwind'], 'one workspace: sign-in lands on its dashboard in one hop ('.json_encode($signIn('solo@example.test')).')');
    httpCheck($signIn('many@example.test', ['url' => ['intended' => 'https://kit.test/me/profile']]) === [302, 'https://kit.test/me/profile'], 'an intended URL still wins over the workspace');
    httpCheck($signIn('many@example.test') === [302, 'https://kit.test/me/workspaces'], 'several workspaces, none last used: sign-in lands on the list');
    $none = HttpUser::create(['name' => 'No Workspace', 'email' => 'none@example.test', 'email_verified_at' => now(), 'password' => Hash::make('a long passphrase')]);
    httpCheck($signIn('none@example.test') === [302, 'https://kit.test/me/workspaces'], 'no workspaces: sign-in lands on the list');
    // Fail closed: a last-used workspace the person may no longer open is never the destination.
    $acme->forceFill(['admitted' => false])->save();
    $lost = $signIn('many@example.test', ['kit' => ['workspace' => $acme->id]]);
    httpCheck($lost === [302, 'https://kit.test/@northwind'], 'a last-used workspace that lost admission is not chosen: the one workspace still reachable, as the list would pick ('.json_encode($lost).')');
    $acme->forceFill(['admitted' => true])->save();
    $membership()->update(['status' => MembershipStatus::Suspended]);
    $suspended = $signIn('many@example.test', ['kit' => ['workspace' => $acme->id]]);
    httpCheck($suspended === [302, 'https://kit.test/@northwind'], 'a last-used workspace with a suspended membership is not chosen: the one active workspace, /@northwind ('.json_encode($suspended).')');
    $membership()->update(['status' => MembershipStatus::Active]);
    $many->forceFill(['email_verified_at' => null])->save();
    $unverified = $signIn('many@example.test', ['kit' => ['workspace' => $acme->id]]);
    httpCheck($unverified === [302, 'https://kit.test/me/workspaces'], 'no dashboard access (email unverified): the last-used workspace is not chosen ('.json_encode($unverified).')');
    $many->forceFill(['email_verified_at' => now()])->save();
    // The two-factor challenge after the password lands as the password path does.
    Schema::table('users', function (Blueprint $table) {
        $table->text('two_factor_secret')->nullable();
        $table->text('two_factor_recovery_codes')->nullable();
        $table->timestamp('two_factor_confirmed_at')->nullable();
    });
    $many->forceFill(['two_factor_secret' => encrypt('SECRET'), 'two_factor_recovery_codes' => encrypt(json_encode(['recovery-one', 'recovery-two'])), 'two_factor_confirmed_at' => now()])->save();
    [$status, $location] = $send(null, 'POST', '/two-factor-challenge', ['kit' => ['workspace' => $acme->id], 'login' => ['id' => $many->id, 'remember' => false]], ['recovery_code' => 'recovery-one']);
    httpCheck($status === 302 && $location === 'https://kit.test/@acme' && Auth::guard('web')->id() === $many->id, 'the two-factor challenge redirects straight to /@acme too ('.$status.' '.$location.')');
    $many->forceFill(['two_factor_secret' => null, 'two_factor_recovery_codes' => null, 'two_factor_confirmed_at' => null])->save();
    // Passkey sign-in (Laravel Passkeys' login response, replaced by the kit's) lands as the password path does, also when the login page asks for JSON.
    if (! app()->bound(Laravel\Passkeys\Contracts\PasskeyLoginResponse::class)) {
        app()->singleton(Laravel\Passkeys\Contracts\PasskeyLoginResponse::class, Laravel\Passkeys\Http\Responses\PasskeyLoginResponse::class);
    }
    $passkey = function (array $session, bool $json = false) use ($many): array {
        $request = Request::create('https://kit.test/passkeys/login', 'POST', server: $json ? ['HTTP_ACCEPT' => 'application/json'] : []);
        $store = app('session')->driver();
        $store->flush();
        foreach ($session as $key => $value) {
            $store->put($key, $value);
        }
        $request->setLaravelSession($store);
        $request->setUserResolver(fn () => $many);
        app()->instance('request', $request);
        Auth::guard('web')->setUser($many);
        $response = app(Laravel\Passkeys\Contracts\PasskeyLoginResponse::class)->toResponse($request);

        return $json ? [$response->getStatusCode(), $response->getData(true)['redirect'] ?? null] : [$response->getStatusCode(), $response->headers->get('Location')];
    };
    httpCheck($passkey(['kit' => ['workspace' => $acme->id]]) === [302, 'https://kit.test/@acme'], 'passkey sign-in redirects straight to /@acme too ('.json_encode($passkey(['kit' => ['workspace' => $acme->id]])).')');
    httpCheck($passkey(['kit' => ['workspace' => $acme->id]], json: true) === [200, 'https://kit.test/@acme'], 'and its JSON answer names /@acme as the redirect');
    httpCheck($passkey(['kit' => ['workspace' => $acme->id], 'url' => ['intended' => 'https://kit.test/me/profile']]) === [302, 'https://kit.test/me/profile'], 'an intended URL still wins for a passkey sign-in');
    Auth::guard('web')->logout();
    // An app that sends sign-in to its own page keeps it.
    $config->set('fortify.home', '/dashboard');
    httpCheck($signIn('many@example.test', ['kit' => ['workspace' => $acme->id]]) === [302, 'https://kit.test/dashboard'], 'an app\'s own fortify.home is kept');
    // An app whose fortify.home is the list gets the same single hop.
    $config->set('fortify.home', '/me/workspaces');
    httpCheck($signIn('many@example.test', ['kit' => ['workspace' => $acme->id]]) === [302, 'https://kit.test/@acme'], 'fortify.home at /me/workspaces: sign-in also goes straight to /@acme');
    $config->set('fortify.home', '/');

    // The landing, end to end: with Fortify's home at "/", each path is followed to the page that finally answers: [status, path, Inertia component].
    $follow = function (?object $user, string $location, array $session = []) use ($send): array {
        for ($hop = 0; $hop < 5; $hop++) {
            $path = str_starts_with($location, 'https://kit.test') ? (substr($location, strlen('https://kit.test')) ?: '/') : $location;
            [$status, $next, $component] = $send($user, 'GET', $path, $session);
            $session = [];
            if ($status < 300 || $status >= 400 || $next === null) {
                return [$status, $path, $component];
            }
            $location = $next;
        }
        throw new RuntimeException('more than five redirects from '.$location);
    };
    $chooser = [200, '/me/workspaces', 'Workspace/Index/Page'];
    httpCheck(Fortify::redirects('login') === '/' && Fortify::redirects('register') === '/' && Fortify::redirects('email-verification') === '/', 'Fortify\'s home, and so its login, register and email-verification redirects, is "/"');
    httpCheck($follow($none, '/') === $chooser, 'no workspace: "/" ends on the workspace chooser, /me/workspaces ('.json_encode($follow($none, '/')).')');
    httpCheck($follow($many, '/') === $chooser, 'two workspaces, none last used: "/" ends on /me/workspaces ('.json_encode($follow($many, '/')).')');
    $inSolo = $follow($solo, '/');
    httpCheck($inSolo[0] === 200 && $inSolo[1] === '/@northwind', 'one workspace: "/" ends in it, /@northwind ('.json_encode($inSolo).')');
    $signedIn = fn (string $email, object $user, array $session = []): array => $follow($user, $signIn($email, $session)[1]);
    httpCheck($signedIn('none@example.test', $none) === $chooser, 'no workspace: sign-in ends on /me/workspaces');
    httpCheck($signedIn('many@example.test', $many) === $chooser, 'two workspaces: sign-in ends on /me/workspaces');
    httpCheck($signedIn('solo@example.test', $solo)[1] === '/@northwind', 'one workspace: sign-in ends in /@northwind');
    // Registration and email verification are Fortify's own responses, which redirect to its home ("/"): from there the same landing.
    $fortifyResponse = function (string $contract, object $user) use ($app): string {
        $request = Request::create('https://kit.test/register', 'POST');
        $store = $app['session']->driver();
        $store->flush();
        $request->setLaravelSession($store);
        $request->setUserResolver(fn () => $user);
        $app->instance('request', $request);
        Auth::guard('web')->setUser($user);

        return (string) $app->make($contract)->toResponse($request)->headers->get('Location');
    };
    foreach ([Laravel\Fortify\Contracts\RegisterResponse::class => 'registration', Laravel\Fortify\Contracts\VerifyEmailResponse::class => 'email verification'] as $contract => $flow) {
        httpCheck($follow($none, $fortifyResponse($contract, $none)) === $chooser, 'no workspace: '.$flow.' ends on /me/workspaces ('.json_encode($follow($none, $fortifyResponse($contract, $none))).')');
        httpCheck($follow($many, $fortifyResponse($contract, $many)) === $chooser, 'two workspaces: '.$flow.' ends on /me/workspaces');
        httpCheck($follow($solo, $fortifyResponse($contract, $solo))[1] === '/@northwind', 'one workspace: '.$flow.' ends in /@northwind');
    }
    // An app's own resolver, kit.landing: a class the container builds, or a callable; "/", sign-in and a passkey all follow it, an intended URL still wins.
    try {
        $config->set('kit.landing', HomeLandingResolver::class);
        httpCheck($home($none) === [302, 'https://kit.test/me/profile?for=none%40example.test', null], 'a kit.landing class decides "/" for the signed-in user ('.json_encode($home($none)).')');
        httpCheck($home($solo)[1] === 'https://kit.test/me/profile?for=solo%40example.test', 'and for a person with one workspace too');
        httpCheck($signIn('many@example.test', ['kit' => ['workspace' => $acme->id]]) === [302, 'https://kit.test/me/profile?for=many%40example.test'], 'sign-in follows kit.landing, over the last-used workspace');
        httpCheck($signIn('many@example.test', ['url' => ['intended' => 'https://kit.test/me/password']]) === [302, 'https://kit.test/me/password'], 'an intended URL still wins over kit.landing');
        httpCheck($passkey([]) === [302, 'https://kit.test/me/profile?for=many%40example.test'], 'passkey sign-in follows kit.landing');
        Auth::guard('web')->logout();
        httpCheck($follow($none, '/') === [200, '/me/profile?for=none%40example.test', 'Workspace/Account/Profile/Page'], 'and the person ends on that page ('.json_encode($follow($none, '/')).')');
        $config->set('kit.landing', fn (object $user, Request $request): string => '/me/password?id='.$user->getKey());
        httpCheck($home($many)[1] === 'https://kit.test/me/password?id='.$many->id, 'a kit.landing closure decides "/" too');
        // Fail closed: a resolver that names no URL, or a kit.landing that is not one, is an error, never a guess.
        $config->set('kit.landing', fn (): ?string => null);
        httpCheck($home($many)[0] === 500, 'a kit.landing that returns no URL is an error, not a redirect ('.json_encode($home($many)).')');
        $config->set('kit.landing', 'not a resolver');
        httpCheck($home($many)[0] === 500, 'a kit.landing that is neither a class nor a callable is an error');
    } finally {
        $config->set('kit.landing', null);
    }
    httpCheck($home($none) === $list, 'kit.landing back to null: the default landing again');
    // The logo (shell.product.url) and links.home: kit.home for a signed-in person, whose resolver picks the workspace; a guest's shell is as before.
    $shellFor = function (?object $user) use ($app): array {
        Auth::guard('web')->logout();
        if ($user !== null) {
            Auth::guard('web')->setUser($user);
        }
        $request = Request::create('https://kit.test/me', 'GET');
        $request->setUserResolver(fn () => $user);
        $app->instance('request', $request);
        RequestMemo::instance()->flush();

        return json_decode(json_encode(app(PageShell::class)->forRequest($request)), true);
    };
    $shell = $shellFor($many);
    httpCheck($shell['product']['url'] === '/' && $shell['links']['home'] === '/' && $shell['links']['switcher'] === '/me/workspaces', 'several workspaces: the logo and links.home are kit.home ("/"); the switcher stays /me/workspaces ('.json_encode([$shell['product']['url'], $shell['links']['home']]).')');
    // The lockup's scope: with kit.brand.lockup on, guest pages always show it; the signed-in bar only with lockup_scope `everywhere`.
    try {
        $config->set('kit.brand.lockup', true);
        httpCheck($shellFor(null)['product']['lockup'] === true && $shellFor($many)['product']['lockup'] === false, 'lockup on with the default scope (guest): the guest shell has the lockup, the signed-in bar keeps the mark');
        $config->set('kit.brand.lockup_scope', 'everywhere');
        httpCheck($shellFor($many)['product']['lockup'] === true, 'lockup_scope everywhere puts the lockup in the signed-in bar too');
        $config->set('kit.brand.lockup', false);
        httpCheck($shellFor(null)['product']['lockup'] === false && $shellFor($many)['product']['lockup'] === false, 'lockup off shows it nowhere, whatever the scope');
    } finally {
        $config->set('kit.brand.lockup', false);
        $config->set('kit.brand.lockup_scope', 'guest');
    }
    // The bar's own mark: kit.brand.logomark_bar reaches the shell payload when set, and is null (the bar keeps its filtered logomark) when unset.
    try {
        httpCheck($shellFor($many)['product']['logomark_bar'] === null && $shellFor(null)['product']['logomark_bar'] === null, 'without kit.brand.logomark_bar the payload carries null, so the bar keeps its filtered logomark');
        $config->set('kit.brand.logomark_bar', '/logomark-bar.svg');
        httpCheck($shellFor($many)['product']['logomark_bar'] === '/logomark-bar.svg' && $shellFor(null)['product']['logomark_bar'] === '/logomark-bar.svg', 'kit.brand.logomark_bar reaches the shell payload, signed in and as a guest');
    } finally {
        $config->set('kit.brand.logomark_bar', null);
    }
    // The kit's placeholder logomark (/logomark.svg) is a file the kit doesn't ship: while the app has no such file the shell sends no logomark (the Wordmark
    // names the product instead of drawing a broken image), once it has one the mark is sent, and an app's own path is always sent as it is.
    $placeholder = $config->get('kit.brand.logomark');
    try {
        $config->set('kit.brand.logomark', '/logomark.svg');
        httpCheck($shellFor($many)['product']['logomark'] === null && $shellFor(null)['product']['logomark'] === null, 'the placeholder /logomark.svg with no such file sends no logomark, signed in and as a guest');
        @mkdir(public_path(), 0777, true);
        file_put_contents(public_path('logomark.svg'), '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 1 1"/>');
        httpCheck($shellFor(null)['product']['logomark'] === '/logomark.svg', 'once the app has public/logomark.svg it is sent');
        unlink(public_path('logomark.svg'));
        $config->set('kit.brand.logomark', '/brand/mark.svg');
        httpCheck($shellFor(null)['product']['logomark'] === '/brand/mark.svg', 'an app\'s own logomark path is sent as it is');
    } finally {
        $config->set('kit.brand.logomark', $placeholder);
    }
    $config->set('kit.home', '/app');
    $shell = $shellFor($many);
    httpCheck($shell['product']['url'] === '/app' && $shell['links']['home'] === '/app', 'with kit.home at /app, the logo and links.home follow it');
    $config->set('kit.home', '/');
    $guest = $shellFor(null);
    httpCheck(($guest['kind'] ?? null) === 'guest' && $guest['product']['url'] === '/', 'a guest\'s shell links the product to kit.home ("/"), not /me/workspaces, which sends a guest to sign in ('.($guest['product']['url'] ?? 'none').')');
    echo "Home checks on SQLite memory with real Concierge, Fortify and Inertia. No browser.\n";
} catch (Throwable $error) {
    fwrite(STDERR, 'FAIL '.$error->getMessage()."\n".$error->getTraceAsString()."\n");
    exit(1);
}

/** A synthetic app's own landing, for kit.landing: its profile page, naming who it was for. */
final class HomeLandingResolver
{
    public function __invoke(object $user): string
    {
        return '/me/profile?for='.rawurlencode((string) $user->email);
    }
}

/** A synthetic app's marketing page, for kit.home_guest. */
final class HomeMarketingPage
{
    public function __invoke(\Illuminate\Http\Request $request): \Illuminate\Http\Response
    {
        return new \Illuminate\Http\Response('marketing');
    }
}
