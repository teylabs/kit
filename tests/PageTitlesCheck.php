<?php

// Every kit settings and account page names itself in the document title (WCAG 2.4.2): each GET route the kit declares as a page under a workspace's
// settings or under /me, in its full (`/@acme/…`) and short form, plus a settings section an app registers (a planned one, which the kit renders, and the
// app's own page), answers 200 with a `layout.documentTitle` of `{heading} · … · {Product}`, never the product alone. The shell's Layout hands that title to
// <Head> when an app turns the shell's own title off (`:document-title="false"`), so a kit page, which has no <Head>, still shows it; the browser job checks
// that half. SQLite memory, real Concierge, spatie teams and Pennant, the kit's router, synthetic users; no network, no browser.
use Illuminate\Auth\AuthServiceProvider;
use Illuminate\Auth\Middleware\Authenticate;
use Illuminate\Bus\BusServiceProvider;
use Illuminate\Cache\CacheServiceProvider;
use Illuminate\Config\Repository;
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
use Illuminate\Pipeline\PipelineServiceProvider;
use Illuminate\Queue\QueueServiceProvider;
use Illuminate\Routing\RoutingServiceProvider;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Session\SessionServiceProvider;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Facade;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Translation\TranslationServiceProvider;
use Illuminate\Validation\ValidationServiceProvider;
use Illuminate\View\ViewServiceProvider;
use Inertia\Inertia;
use Inertia\ServiceProvider;
use InertiaUI\Modal\ModalServiceProvider;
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
use Tey\Kit\Features\Access\Console\SyncPermissionsCommand;
use Tey\Kit\Features\Core\Registry;
use Tey\Kit\Features\Core\ViewModels\AdHocViewModel;
use Tey\Kit\Features\Core\ViewModels\PageLayouts;
use Tey\Kit\Features\FeaturesServiceProvider;
use Tey\Kit\Features\SessionUi\Http\Middleware\HandleInertiaRequests;
use Tey\Kit\Features\Settings\Mail\PlatformMail;
use Tey\Kit\Mail\MailSuppressions;
use Tey\Kit\Features\Settings\Http\PlatformMailStopController;
use Illuminate\Support\Facades\DB;
use Tey\Kit\Features\Workspaces\Concerns\HasWorkspaces;
use Tey\Kit\Features\Workspaces\Models\Workspace;
use Tey\Kit\Features\Workspaces\WorkspaceRoutes;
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

class HttpUser extends Authenticatable implements Member
{
    use HasApiTokens, HasWorkspaces;

    protected $table = 'users';

    protected $guarded = [];
}

// The kit's concierge defaults name the host's App\Models\User.
class_alias(HttpUser::class, 'App\Models\User');

try {
    $base = sys_get_temp_dir().'/kit-people-forms-'.bin2hex(random_bytes(4));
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
        'kit' => ['app_id' => null, 'features' => ['core', 'workspaces', 'access', 'settings', 'session-ui', 'workspace-ui', 'mcp'], 'models' => ['user' => HttpUser::class], 'capabilities' => ['workspace.settings' => true, 'workspace.dashboard' => true, 'workspace.search' => true], 'search' => ['per_minute' => 1000], 'people' => ['hide_grants' => []], 'mcp' => ['ui' => true], 'lifecycle' => ['workspace_delete' => true, 'account_delete' => true]],
        'logging' => ['default' => 'null', 'channels' => ['null' => ['driver' => 'monolog', 'handler' => NullHandler::class]]],
    ]));
    $app->instance('request', Request::create('https://kit.test'));
    Facade::clearResolvedInstances();
    Facade::setFacadeApplication($app);
    foreach ([
        FoundationServiceProvider::class, EventServiceProvider::class, FilesystemServiceProvider::class, CacheServiceProvider::class,
        DatabaseServiceProvider::class, RoutingServiceProvider::class, AuthServiceProvider::class,
        SessionServiceProvider::class, ViewServiceProvider::class, TranslationServiceProvider::class,
        ValidationServiceProvider::class, EncryptionServiceProvider::class, CookieServiceProvider::class,
        BusServiceProvider::class, HashServiceProvider::class, PipelineServiceProvider::class, QueueServiceProvider::class,
        ModServiceProvider::class, PermissionServiceProvider::class, MultitenancyServiceProvider::class, LaravelSettingsServiceProvider::class, LaravelDataServiceProvider::class,
        PennantServiceProvider::class, FeaturesServiceProvider::class, ConciergeServiceProvider::class, PassportServiceProvider::class, FortifyServiceProvider::class, ServiceProvider::class, ModalServiceProvider::class,
    ] as $provider) {
        $app->register($provider);
    }
    // An app's own settings sections: a planned one (a placeholder page the kit renders) and one whose page the app renders itself, below.
    $app->make(Registry::class)
        ->settingsSection('workspace', 'billing', 'Billing', 'Plans and invoices.', placeholder: true)
        ->settingsSection('workspace', 'invoicing', 'Invoicing', 'How invoices are numbered.');
    // The host's `web` group, with an Inertia middleware (the kit's plain one): session-ui's props are shared by its provider, not by a middleware.
    $app->make(Kernel::class)->setMiddlewareGroups(['web' => [StartSession::class, HandleInertiaRequests::class]]);
    $app->boot();
    $app['router']->aliasMiddleware('auth', Authenticate::class);

    // Real tables: the host's users, Concierge's, spatie's, and the kit's own migration stubs.
    Schema::create('users', function (Blueprint $table) {
        $table->id();
        $table->string('name');
        $table->string('email')->unique();
        $table->timestamp('email_verified_at')->nullable();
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

    $config->set('concierge.roles', ['owner' => ['label' => 'Owner', 'grantable_by' => []], 'admin' => ['label' => 'Admin', 'grantable_by' => ['owner']], 'member' => ['label' => 'Member', 'grantable_by' => ['owner', 'admin']], 'support' => ['label' => 'Support', 'grantable_by' => ['owner']], 'guest' => ['label' => 'Guest', 'grantable_by' => ['owner', 'admin'], 'scoped' => true]]);
    SyncRoleDefinitions::run();
    // The console kernel would bootstrap the app again and reload its config, so the command runs on its own.
    $sync = new SyncPermissionsCommand;
    $sync->setLaravel($app);
    $registry = $app->make(Registry::class);

    $workspace = Workspace::create(['name' => 'Acme', 'slug' => 'acme']);
    $workspace->execute(function () use ($registry, $workspace): void {
        foreach ($registry->provisioners() as $provision) {
            $provision($workspace);
        }
    });
    // The owner's second workspace, so the workspace list (/me/workspaces) is a page rather than a redirect to the one workspace.
    $second = Workspace::create(['name' => 'Globex', 'slug' => 'globex']);
    $people = [];
    foreach (['owner', 'admin', 'member', 'support', 'outsider'] as $name) {
        $people[$name] = HttpUser::create(['name' => ucfirst($name), 'email' => $name.'@example.test', 'email_verified_at' => now()]);
        if ($name === 'outsider') {
            continue;
        }
        ConciergeModels::membership()::query()->create(['workspace_id' => $workspace->id, 'user_id' => $people[$name]->id, 'status' => MembershipStatus::Active, 'joined_at' => now()]);
        app(Concierge::class)->context()->run($workspace, fn () => $people[$name]->assignRole($name), [$people[$name]]);
    }

    $sync->run(new ArrayInput([]), new NullOutput);
    ConciergeModels::membership()::query()->create(['workspace_id' => $second->id, 'user_id' => $people['owner']->id, 'status' => MembershipStatus::Active, 'joined_at' => now()]);
    // A real Concierge owner, so Delete workspace and the owner's controls render for them.
    ConciergeModels::ownership()::query()->create(['workspace_id' => $workspace->id, 'membership_id' => ConciergeModels::membership()::query()->where('user_id', $people['owner']->id)->value('id')]);
    // Provisioning admitted the workspace on its own copy.
    $workspace->refresh();
    $request = function (string $who, string $path, array $server = [], string $method = 'GET', array $params = []) use ($app, $people): array {
        Auth::guard('web')->setUser($people[$who]);
        $request = Request::create('https://kit.test'.$path, $method, $params, server: $server + ['HTTP_X_INERTIA' => 'true', 'HTTP_ACCEPT' => 'text/html, application/xhtml+xml', 'HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest']);
        $request->setUserResolver(fn () => $people[$who]);
        $app->instance('request', $request);
        try {
            $response = $app['router']->dispatch($request);
        } catch (Throwable $error) {
            $response = $app->make(ExceptionHandler::class)->render($request, $error);
        }
        Feature::flushCache();

        return [$response->getStatusCode(), json_decode((string) $response->getContent(), true)];
    };
    // The platform's mail footer is for its operators: the owner is one here, so its page renders.
    Gate::define(PlatformMail::ABILITY, fn (): bool => true);
    // The app's own settings page, under the settings landing in the settings layout, as an app declares one.
    $app['router']->middleware('web')->group(fn () => WorkspaceRoutes::define(function (bool $full): void {
        WorkspaceRoutes::page(Route::get('settings/invoicing', fn () => Inertia::render('App/Invoicing/Page', AdHocViewModel::make()->layout(fn () => app(PageLayouts::class)->layout('Invoicing', 'workspace')))), $full, 'session-ui', 'workspaces.settings.invoicing', 'Invoicing', ['session-ui', 'workspaces.settings.index']);
    }));
    $app['router']->getRoutes()->refreshNameLookups();

    // Every page the kit (or the app) declares under settings or /me, and each one's short form: walked in route order.
    $routes = $app['router']->getRoutes()->getRoutes();
    $pages = array_values(array_filter($routes, fn ($route): bool => isset($route->action['kit_page']) && (str_starts_with($route->uri(), '@{workspace}/settings') || preg_match('#^me(/|$)#', $route->uri()) === 1)));
    $declared = array_map(fn ($route): string => (string) $route->getName(), $pages);
    $short = array_values(array_filter($routes, fn ($route): bool => in_array(substr((string) $route->getName(), strlen('short.')), $declared, true) && str_starts_with((string) $route->getName(), 'short.')));
    $walked = [];
    foreach ([...$pages, ...$short] as $route) {
        $path = '/'.str_replace('@{workspace}', '@acme', $route->uri());
        httpCheck(! str_contains($path, '{'), $route->getName().' needs no record to render ('.$path.')');
        [$code, $body] = $request('owner', $path);
        $layout = $body['props']['layout'] ?? [];
        $title = (string) ($layout['documentTitle'] ?? '');
        $heading = (string) ($layout['title'] ?? '');
        httpCheck($code === 200 && $heading !== '' && str_starts_with($title, $heading.' · ') && str_ends_with($title, ' · Kit') && $title !== 'Kit', 'GET '.$path.' ('.$route->getName().') is titled "{heading} · … · Kit": '.json_encode([$code, $title, $heading]));
        $walked[$path] = $title;
    }
    // The owner is in two workspaces, so a page in one names it (PageTitle); the workspace list belongs to none.
    $expected = [
        '/@acme/settings' => 'Settings · Acme · Kit',
        '/settings' => 'Settings · Acme · Kit',
        '/@acme/settings/general' => 'General · Settings · Acme · Kit',
        '/settings/general' => 'General · Settings · Acme · Kit',
        '/@acme/settings/email' => 'Email sending · Settings · Acme · Kit',
        '/@acme/settings/platform-mail' => 'Platform mail · Settings · Acme · Kit',
        '/@acme/settings/setup' => 'Setup · Settings · Acme · Kit',
        '/@acme/settings/people' => 'People · Settings · Acme · Kit',
        '/@acme/settings/delete' => 'Delete workspace · Settings · Acme · Kit',
        '/@acme/settings/connections' => 'Agent Integration · Settings · Acme · Kit',
        '/@acme/settings/billing' => 'Billing · Settings · Acme · Kit',
        '/@acme/settings/invoicing' => 'Invoicing · Settings · Acme · Kit',
        '/me/workspaces' => 'Workspaces · Account · Kit',
        '/me' => 'Account · Acme · Kit',
        '/me/profile' => 'Profile · Account · Acme · Kit',
        '/me/password' => 'Password · Account · Acme · Kit',
        '/me/security' => 'Security · Account · Acme · Kit',
        '/me/delete' => 'Delete account · Account · Acme · Kit',
    ];
    httpCheck(array_intersect_key($walked, $expected) == $expected, 'the walk reaches the settings landing, every kit section (General, Email sending, Platform mail, Setup, People, Delete workspace, Agent Integration), an app\'s planned and own section, and Account, Workspaces, Profile, Password, Security and Delete account, each with its title: '.json_encode(array_diff_assoc($expected, $walked)));
    // Platform mail's "Send them again", as the page offers it: a lookup lists each stop the address holds with its confirmed action, and that action removes
    // only its own stop and comes back to the same lookup.
    MailSuppressions::forget();
    MailSuppressions::suppress('updates@kit.test', 'asked@example.test', 7, MailSuppressions::SOURCE_LINK);
    MailSuppressions::suppress('updates@kit.test', 'asked@example.test', null, MailSuppressions::SOURCE_LINK);
    [$code, $body] = $request('owner', '/@acme/settings/platform-mail?address=asked%40example.test');
    $action = $body['props']['stops'][0]['send_again'] ?? [];
    httpCheck($code === 200 && ($body['props']['lookup'] ?? null) === 'asked@example.test' && ($body['props']['lookupUrl'] ?? null) === '/@acme/settings/platform-mail' && array_column($body['props']['stops'] ?? [], 'workspace') === [null, '7'] && ($action['label'] ?? null) === 'Send them again' && ($action['method'] ?? null) === 'delete' && str_contains((string) ($action['confirm']['description'] ?? ''), 'asked@example.test') && ($action['url'] ?? null) === '/@acme/settings/platform-mail/stops' && ! str_contains((string) ($action['url'] ?? ''), 'asked'), 'Platform mail lists the stops a looked-up address holds, each with a confirmed "Send them again" whose URL holds no address or query (got '.$code.' '.json_encode($action).')');
    $stop = $body['props']['stops'][0];
    $response = (function () use ($app, $people, $action, $stop) {
        Auth::guard('web')->setUser($people['owner']);
        // The page's hidden inputs, in the body: the looked-up address, the sender and the workspace ('' for the platform's own mail).
        $visit = Request::create('https://kit.test'.($action['url'] ?? ''), 'DELETE', ['address' => 'asked@example.test', 'sender' => $stop['sender'], 'workspace' => $stop['workspace'] ?? ''], server: ['HTTP_X_INERTIA' => 'true', 'HTTP_ACCEPT' => 'text/html, application/xhtml+xml', 'HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest']);
        $visit->setUserResolver(fn () => $people['owner']);
        $visit->setLaravelSession($app['session.store']);
        $app->instance('request', $visit);

        return $app['router']->dispatch($visit);
    })();
    httpCheck(in_array($response->getStatusCode(), [302, 303], true) && str_ends_with((string) $response->headers->get('Location'), '/@acme/settings/platform-mail') && $app['session.store']->get(PlatformMailStopController::LOOKUP) === 'asked@example.test' && array_column(MailSuppressions::stops('asked@example.test'), 'workspace') === ['7'], 'its action removes only that stop (the platform\'s own mail; workspace 7\'s stays) and returns to the page with no query, the address flashed for the lookup (got '.$response->getStatusCode().' '.$response->headers->get('Location').')');
    [$code, $body] = $request('owner', '/@acme/settings/platform-mail');
    httpCheck($code === 200 && ($body['props']['lookup'] ?? null) === 'asked@example.test' && array_column($body['props']['stops'] ?? [], 'workspace') === ['7'], 'the page it returns to reads the flashed address and lists what is left (got '.$code.' '.json_encode($body['props']['lookup'] ?? null).')');
    [$code, $body] = $request('owner', '/@acme/settings/platform-mail');
    httpCheck($code === 200 && ($body['props']['lookup'] ?? null) === '' && ($body['props']['stops'] ?? null) === [], 'the flash lasts one visit: the next shows no lookup');
    [$code, $body] = $request('owner', '/@acme/settings/platform-mail?address=nobody%40example.test');
    httpCheck($code === 200 && ($body['props']['stops'] ?? null) === [] && ($body['props']['lookup'] ?? null) === 'nobody@example.test', 'an address that stopped nothing lists nothing');
    DB::table('mail_suppressions')->delete();
    echo 'Walked '.count($walked).' pages: '.implode(', ', array_keys($walked))."\n";
    echo "Kit settings and account page titles on a synthetic workspace host: HTTP on SQLite memory, the layout's documentTitle. The rendered <title> under a shell with its own title off is the browser job's.\n";
} catch (Throwable $error) {
    fwrite(STDERR, 'FAIL '.$error->getMessage()."\n".$error->getTraceAsString()."\n");
    exit(1);
}
