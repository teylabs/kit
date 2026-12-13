<?php

// The shell's notification centre (kit.notification_centre.enabled, docs/notification-centre.md) over real requests. Off (the default): no route, no
// `kitNotificationCentre` prop, the package's `inertiauiInbox` stays null and no context resolver is set. On: the package's endpoints are registered behind the
// kit's signed-in middleware, a guest is refused, and a person sees only their own notifications, those of the workspace they are in and those for no
// workspace: never another person's, never another workspace's while they are in one, and they can't read or mark another person's. Mark all as read
// marks only what the current workspace shows. Notifications are sent through the `inbox` channel from a Laravel Notification, as an app would.
// SQLite memory, real Concierge, Inertia and inertiaui/notifications, synthetic users and workspaces (Northwind Farms, Acme Travel, Globex Labs); no network.
// Each case boots its own app in its own process: `php tests/NotificationCentreCheck.php vendor/autoload.php` runs both.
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
use Illuminate\Notifications\Notifiable;
use Illuminate\Notifications\Notification;
use Illuminate\Notifications\NotificationServiceProvider;
use Illuminate\Pipeline\PipelineServiceProvider;
use Illuminate\Queue\QueueServiceProvider;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Routing\RoutingServiceProvider;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Session\SessionServiceProvider;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Facade;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Translation\TranslationServiceProvider;
use Illuminate\Validation\ValidationServiceProvider;
use Illuminate\View\ViewServiceProvider;
use Inertia\ServiceProvider;
use InertiaUI\Notifications\Concerns\HasInbox;
use InertiaUI\Notifications\Inbox;
use InertiaUI\Notifications\InboxMessage;
use InertiaUI\Notifications\Models\InboxNotification;
use InertiaUI\Notifications\NotificationsServiceProvider;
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
use Tey\Kit\Features\Core\RequestMemo;
use Tey\Kit\Features\FeaturesServiceProvider;
use Tey\Kit\Features\SessionUi\Http\Middleware\HandleInertiaRequests;
use Tey\Kit\Features\Workspaces\Concerns\HasWorkspaces;
use Tey\Kit\Features\Workspaces\Models\Workspace;
use Tey\Mod\ModServiceProvider;

$case = $argv[2] ?? null;
if ($case === null) {
    // Both cases, each in a fresh process: the package's and the kit's boot-time state (the route macro, the context resolver) is per process.
    $failed = false;
    foreach (['off', 'on'] as $run) {
        passthru(escapeshellarg(PHP_BINARY).' '.escapeshellarg(__FILE__).' '.escapeshellarg($argv[1]).' '.$run, $code);
        $failed = $failed || $code !== 0;
    }
    exit($failed ? 1 : 0);
}

$loader = require $argv[1];
$loader->addPsr4('Tey\\Kit\\', dirname(__DIR__).'/src', true);

function centreCheck(bool $ok, string $message): void
{
    if (! $ok) {
        throw new RuntimeException($message);
    }
    echo 'PASS '.$message."\n";
}

class CentreUser extends Authenticatable implements Member
{
    use HasInbox, HasWorkspaces, Notifiable;

    protected $table = 'users';

    protected $guarded = [];
}

class_alias(CentreUser::class, 'App\Models\User');

/** An operator alert as an app sends it: through the `inbox` channel, for a workspace or for none. */
class OperatorAlert extends Notification
{
    public function __construct(public string $title, public ?Workspace $workspace = null, public string $url = '/') {}

    public function via(object $notifiable): array
    {
        return ['inbox'];
    }

    public function toInbox(object $notifiable): InboxMessage
    {
        $message = InboxMessage::make($this->title)->body('Synthetic alert.')->url($this->url);

        return $this->workspace === null ? $message : $message->for($this->workspace);
    }
}

try {
    $base = sys_get_temp_dir().'/kit-notification-centre-'.bin2hex(random_bytes(4));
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
        'auth' => ['defaults' => ['guard' => 'web', 'passwords' => 'users'], 'guards' => ['web' => ['driver' => 'session', 'provider' => 'users']], 'providers' => ['users' => ['driver' => 'eloquent', 'model' => CentreUser::class]]],
        'cache' => ['default' => 'array', 'stores' => ['array' => ['driver' => 'array']], 'prefix' => ''],
        'session' => ['driver' => 'array', 'lifetime' => 120, 'cookie' => 's', 'path' => '/', 'domain' => null, 'secure' => false, 'http_only' => true, 'same_site' => 'lax', 'partitioned' => false, 'lottery' => [0, 100], 'expire_on_close' => false, 'encrypt' => false, 'files' => $base.'/storage'],
        'view' => ['paths' => [], 'compiled' => $base.'/storage/framework/views'],
        'database' => ['default' => 'testing', 'connections' => ['testing' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '', 'foreign_key_constraints' => false]]],
        'kit' => ['app_id' => null, 'features' => ['core', 'workspaces', 'access', 'settings', 'session-ui', 'workspace-ui'], 'models' => ['user' => CentreUser::class], 'capabilities' => ['workspace.dashboard' => true], 'notification_centre' => ['enabled' => $case === 'on']],
        'queue' => ['default' => 'sync', 'connections' => ['sync' => ['driver' => 'sync']]],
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
        PennantServiceProvider::class, FeaturesServiceProvider::class, ConciergeServiceProvider::class, ServiceProvider::class, NotificationServiceProvider::class, NotificationsServiceProvider::class,
    ] as $provider) {
        $app->register($provider);
    }
    $app->make(Registry::class);
    // The host's `web` group; the package appends its ShareInbox to it as it boots.
    $app->make(Kernel::class)->setMiddlewareGroups(['web' => [StartSession::class, HandleInertiaRequests::class]]);
    $app->boot();
    $app['router']->aliasMiddleware('auth', Authenticate::class);
    $app['router']->aliasMiddleware('throttle', ThrottleRequests::class);
    $app['translator']->addNamespace('kit', dirname(__DIR__).'/lang');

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
    (require dirname(__DIR__).'/vendor/spatie/laravel-medialibrary/database/migrations/create_media_table.php.stub')->up();
    foreach ($stubs as $file) {
        (require $file)->up();
    }
    // The migration the app publishes and runs (vendor:publish --tag=inertia-notifications-migrations): the package's own files.
    foreach (glob(dirname(__DIR__).'/vendor/inertiaui/notifications/database/migrations/*.php') as $file) {
        (require $file)->up();
    }
    $app['router']->getRoutes()->refreshNameLookups();

    $config->set('concierge.roles', ['owner' => ['label' => 'Owner', 'grantable_by' => []], 'member' => ['label' => 'Member', 'grantable_by' => ['owner']]]);
    SyncRoleDefinitions::run();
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
    $join = function (CentreUser $user, Workspace $workspace, string $role) use ($sync): void {
        $membership = ConciergeModels::membership()::query()->create(['workspace_id' => $workspace->id, 'user_id' => $user->id, 'status' => MembershipStatus::Active, 'joined_at' => now()]);
        app(Concierge::class)->context()->run($workspace, fn () => $user->assignRole($role), [$user]);
        if ($role === 'owner') {
            ConciergeModels::ownership()::query()->create(['workspace_id' => $workspace->id, 'membership_id' => $membership->id]);
        }
        $sync->run(new ArrayInput([]), new NullOutput);
    };
    $northwind = $provision('Northwind Farms', 'northwind');
    $acme = $provision('Acme Travel', 'acme');
    $globex = $provision('Globex Labs', 'globex');
    $ada = CentreUser::create(['name' => 'Ada Example', 'email' => 'ada@example.test', 'email_verified_at' => now()]);
    $ben = CentreUser::create(['name' => 'Ben Sample', 'email' => 'ben@example.test', 'email_verified_at' => now()]);
    // Ada is in Northwind and Acme; Ben is in Northwind. Globex is neither's.
    $join($ada, $northwind, 'owner');
    $join($ada, $acme, 'member');
    $join($ben, $northwind, 'member');

    // One request through the router with a session the array handler keeps: [status, the decoded Inertia page or JSON body].
    $handler = $app['session']->driver()->getHandler();
    $send = function (?CentreUser $user, string $method, string $path, array $session = [], bool $json = false) use ($app, $handler): array {
        Auth::guard('web')->logout();
        if ($user !== null) {
            Auth::guard('web')->setUser($user);
        }
        $app['session']->driver()->flush();
        $id = bin2hex(random_bytes(20));
        $handler->write($id, serialize(['_token' => 'token', ...$session]));
        $request = Request::create('https://kit.test'.$path, $method, [], ['s' => $id], server: $json ? ['HTTP_ACCEPT' => 'application/json', 'HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest'] : ['HTTP_X_INERTIA' => 'true', 'HTTP_ACCEPT' => 'text/html, application/xhtml+xml', 'HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest']);
        $request->setUserResolver(fn () => Auth::guard('web')->user());
        $app->instance('request', $request);
        RequestMemo::instance()->flush();
        try {
            $response = $app['router']->dispatch($request);
        } catch (Throwable $error) {
            $response = $app->make(ExceptionHandler::class)->render($request, $error);
        }
        Feature::flushCache();

        return [$response->getStatusCode(), json_decode((string) $response->getContent(), true) ?? []];
    };

    // Each person's alerts, as an app sends them (Notifiable::notify through the `inbox` channel).
    $ada->notify(new OperatorAlert('Password changed'));
    $ada->notify(new OperatorAlert('Client accepted the quote', $northwind, '/@northwind/quotes/7'));
    $ada->notify(new OperatorAlert('Reminder failed to send', $acme, '/@acme/reminders'));
    $ada->notify(new OperatorAlert('Stray alert', $globex));
    $ben->notify(new OperatorAlert('Ben declined the booking', $northwind));
    $ben->notify(new OperatorAlert('Ben personal alert'));
    centreCheck(InboxNotification::query()->count() === 6, 'the inbox channel stores each alert sent from a Laravel Notification (6 rows)');

    [$status, $dashboard] = $send($ada, 'GET', '/@northwind');
    centreCheck($status === 200 && ($dashboard['component'] ?? null) !== null, "Ada opens Northwind's dashboard ({$status})");
    $props = $dashboard['props'];

    if ($case === 'off') {
        centreCheck(! Route::has('inertia-notifications.index') && ! Route::has('inertia-notifications.open'), 'off (the default): the package\'s endpoints are not registered');
        centreCheck($send($ada, 'GET', '/_inertia-notifications', ['kit' => ['workspace' => $northwind->id]], true)[0] === 404, 'off: GET /_inertia-notifications is a 404 for a signed-in person');
        centreCheck(! array_key_exists('kitNotificationCentre', $props), 'off: no page shares kitNotificationCentre ('.json_encode(array_keys($props)).')');
        centreCheck(($props['inertiauiInbox'] ?? null) === null, 'off: the package\'s inertiauiInbox prop is null, so no bell can render');
        centreCheck(Inbox::context() === null, 'off: the kit sets no inbox context resolver');

        exit(0);
    }

    $route = $app['router']->getRoutes()->getByName('inertia-notifications.index');
    centreCheck($route !== null && $route->uri() === '_inertia-notifications', 'on: the package\'s endpoints are registered at its own /_inertia-notifications');
    centreCheck(array_values(array_intersect(['web', 'auth:web', 'concierge.active'], $route->gatherMiddleware())) === ['web', 'auth:web', 'concierge.active'], 'on: behind web, auth:web and concierge.active, as the kit\'s own /me pages ('.json_encode($route->gatherMiddleware()).')');
    centreCheck($send(null, 'GET', '/_inertia-notifications', [], true)[0] === 401, 'on: a guest is refused the list (401)');
    centreCheck(($props['kitNotificationCentre'] ?? null) === true, 'on: every page shares kitNotificationCentre true, which the Layout\'s bell reads');
    $inbox = $props['inertiauiInbox'] ?? null;
    centreCheck(is_array($inbox) && $inbox['url'] === '/_inertia-notifications' && $inbox['unread'] === 2, 'on, in Northwind: the shared inbox counts 2 unread, hers for Northwind and her personal one ('.json_encode([$inbox['url'] ?? null, $inbox['unread'] ?? null]).')');
    centreCheck(($send(null, 'GET', '/login')[1]['props']['inertiauiInbox'] ?? null) === null, 'on: a guest\'s page shares a null inbox, so no bell');

    $titles = function (array $session) use ($send, $ada): array {
        [$status, $body] = $send($ada, 'GET', '/_inertia-notifications', $session, true);
        centreCheck($status === 200, "the list answers ({$status})");

        return collect($body['items'] ?? [])->pluck('title')->sort()->values()->all();
    };
    centreCheck($titles(['kit' => ['workspace' => $northwind->id]]) === ['Client accepted the quote', 'Password changed'], 'in Northwind, Ada lists only her Northwind alert and her personal one: never Acme\'s, Globex\'s or Ben\'s');
    centreCheck($titles(['kit' => ['workspace' => $acme->id]]) === ['Password changed', 'Reminder failed to send'], 'in Acme, Ada lists only her Acme alert and her personal one');
    $outside = $titles(['kit' => ['workspace' => $globex->id]]);
    centreCheck(collect($outside)->every(fn (string $title): bool => ! str_starts_with($title, 'Ben')), 'outside a workspace of hers, Ada lists only her own notifications, never Ben\'s ('.json_encode($outside).')');
    [, $bens] = $send($ben, 'GET', '/_inertia-notifications', ['kit' => ['workspace' => $northwind->id]], true);
    centreCheck(collect($bens['items'] ?? [])->pluck('title')->sort()->values()->all() === ['Ben declined the booking', 'Ben personal alert'], 'Ben, in the same workspace, lists only his own two: never Ada\'s Northwind alert');

    // Opening another person's notification, or marking it read, finds nothing.
    $bensAlert = InboxNotification::query()->where('notifiable_id', $ben->id)->firstOrFail();
    centreCheck($send($ada, 'POST', "/_inertia-notifications/{$bensAlert->id}/read", ['kit' => ['workspace' => $northwind->id]], true)[0] === 404 && $bensAlert->fresh()->read_at === null, 'Ada cannot mark Ben\'s notification read (404, still unread)');
    centreCheck($send($ada, 'GET', "/_inertia-notifications/{$bensAlert->id}", ['kit' => ['workspace' => $northwind->id]], true)[0] === 404, 'Ada cannot open Ben\'s notification (404)');
    // Opening her own marks it read.
    $accepted = InboxNotification::query()->where('notifiable_id', $ada->id)->where('data->title', 'Client accepted the quote')->firstOrFail();
    centreCheck($send($ada, 'POST', "/_inertia-notifications/{$accepted->id}/read", ['kit' => ['workspace' => $northwind->id]], true)[0] < 300 && $accepted->fresh()->read_at !== null, 'Ada marks her own notification read');
    centreCheck(($accepted->data['url'] ?? null) === '/@northwind/quotes/7', 'the notification carries the url the panel visits when it is opened');

    // Mark all as read in Acme marks what Acme shows (her Acme alert and her personal one), not her Globex alert, and nothing of Ben's.
    centreCheck($send($ada, 'POST', '/_inertia-notifications/read', ['kit' => ['workspace' => $acme->id]], true)[0] < 300, 'Ada marks all as read in Acme');
    $unread = InboxNotification::query()->whereNull('read_at')->get()->map(fn (InboxNotification $row): string => $row->data['title'])->sort()->values()->all();
    centreCheck($unread === ['Ben declined the booking', 'Ben personal alert', 'Stray alert'], 'mark all as read in Acme left her Globex alert and both of Ben\'s unread ('.json_encode($unread).')');
    [, $dashboard] = $send($ada, 'GET', '/@northwind');
    centreCheck(($dashboard['props']['inertiauiInbox']['unread'] ?? null) === 0, 'back in Northwind, the bell counts 0 unread');
} catch (Throwable $error) {
    fwrite(STDERR, 'FAIL '.$error->getMessage()."\n".$error->getTraceAsString()."\n");
    exit(1);
}
