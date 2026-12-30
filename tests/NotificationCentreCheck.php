<?php

// The shell's notification centre (kit.notification_centre.enabled, docs/notification-centre.md) over real requests. Off (the default): no route, no
// `kitNotificationCentre` prop, the package's `inertiauiInbox` stays null and no context resolver is set. On: the package's endpoints are registered behind the
// kit's signed-in middleware, a guest is refused, and a person sees only their own notifications, those of the workspace they are in and those for no
// workspace: never another person's, never another workspace's while they are in one, and they can't read or mark another person's. Mark all as read
// marks only what the current workspace shows. Notifications are sent through the `inbox` channel from a Laravel Notification, as an app would.
// SQLite memory, real Concierge, Inertia and inertiaui/notifications, synthetic users and workspaces (Northwind Farms, Acme Travel, Globex Labs); no network.
// Live (broadcast, poll, the page and preferences on), with a fake broadcaster in place of Reverb: each alert goes out on its own person's private channel with its workspace's
// key, the real /broadcasting/auth admits only that person (not a colleague, a guest or a deactivated account, past the app's own lax channel line), and
// /me/notifications lists their own in the current workspace, by filter and 20 a page.
// Preferences (kit.notification_centre.preferences): off with the centre alone; on, each person's /me/notifications page and Account section, preferences
// per category and channel and a digest frequency saved through the package's endpoints for that person only, a category turned off kept out of their inbox,
// and the package's digest command scheduled on kit.notification_centre.digests (none by default). Push (kit.notification_centre.push): with no VAPID keys it fails closed (no endpoints, a null `push` in the
// shared inbox, pages still render); with synthetic keys, a browser's synthetic subscription is stored for its owner only, listed as their device, removable
// only by them, and a notification asking for push reaches the package's fake sender, never a push service.
// Each case boots its own app in its own process: `php tests/NotificationCentreCheck.php vendor/autoload.php` runs all six.
use Glhd\Gretel\Registry as Breadcrumbs;
use Illuminate\Auth\AuthServiceProvider;
use Illuminate\Auth\Middleware\Authenticate;
use Illuminate\Broadcasting\Broadcasters\Broadcaster;
use Illuminate\Broadcasting\Broadcasters\UsePusherChannelConventions;
use Illuminate\Broadcasting\BroadcastManager;
use Illuminate\Broadcasting\BroadcastServiceProvider;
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
use Illuminate\Pagination\PaginationServiceProvider;
use Illuminate\Pipeline\PipelineServiceProvider;
use Illuminate\Queue\QueueServiceProvider;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Routing\RoutingServiceProvider;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Session\SessionServiceProvider;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Broadcast;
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
use InertiaUI\Notifications\Models\NotificationPreference;
use InertiaUI\Notifications\Models\PushSubscription;
use InertiaUI\Notifications\NotificationsServiceProvider;
use InertiaUI\Notifications\Push;
use InertiaUI\Notifications\WebPush\Base64Url;
use InertiaUI\Notifications\WebPush\KeyPair;
use Illuminate\Console\Scheduling\Schedule;
use Laravel\Pennant\Feature;
use Laravel\Pennant\PennantServiceProvider;
use Monolog\Handler\NullHandler;
use Spatie\LaravelData\LaravelDataServiceProvider;
use Spatie\LaravelSettings\LaravelSettingsServiceProvider;
use Spatie\Multitenancy\MultitenancyServiceProvider;
use Spatie\Permission\PermissionServiceProvider;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\NullOutput;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Tey\Concierge\Actions\SyncRoleDefinitions;
use Tey\Concierge\Concierge;
use Tey\Concierge\ConciergeServiceProvider;
use Tey\Concierge\Contracts\Member;
use Tey\Concierge\Enums\MembershipStatus;
use Tey\Concierge\Support\ConciergeModels;
use Tey\Kit\Features\Access\Console\SyncPermissionsCommand;
use Tey\Kit\Features\Core\HomeRoute;
use Tey\Kit\Features\Core\Registry;
use Tey\Kit\Features\Core\RequestMemo;
use Tey\Kit\Features\FeaturesServiceProvider;
use Tey\Kit\Features\SessionUi\Http\Middleware\HandleInertiaRequests;
use Tey\Kit\Features\Settings\Setup\SetupChecks;
use Tey\Kit\Features\Shell\NotificationCentre;
use Tey\Kit\Features\Workspaces\Concerns\HasWorkspaces;
use Tey\Kit\Features\Workspaces\Models\Workspace;
use Tey\Mod\ModServiceProvider;


$case = $argv[2] ?? null;
if ($case === null) {
    // Every case, each in a fresh process: the package's and the kit's boot-time state (the route macro, the context resolver) is per process.
    $failed = false;
    foreach (['off', 'on', 'live', 'preferences', 'push-no-keys', 'push'] as $run) {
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

/**
 * The fake broadcaster (`broadcasting.default` `fake`): no Reverb, no network. It records every event the app broadcasts, and answers /broadcasting/auth
 * through the channel callbacks the app registered, as Reverb's Pusher protocol does: `private-` stripped, 403 when the callback refuses.
 */
class FakeBroadcaster extends Broadcaster
{
    use UsePusherChannelConventions;

    /** @var list<array{channels: list<string>, event: string, payload: array<string, mixed>}> */
    public array $sent = [];

    public function auth($request)
    {
        $channel = $this->normalizeChannelName((string) $request->channel_name);
        if ($request->channel_name === null || ($this->isGuardedChannel($request->channel_name) && ! $this->retrieveUser($request, $channel))) {
            throw new AccessDeniedHttpException;
        }

        return parent::verifyUserCanAccessChannel($request, $channel);
    }

    public function validAuthenticationResponse($request, $result)
    {
        return ['auth' => 'fake:'.$request->channel_name];
    }

    public function broadcast(array $channels, $event, array $payload = [])
    {
        $this->sent[] = ['channels' => array_map('strval', $channels), 'event' => $event, 'payload' => $payload];
    }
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
    public function __construct(public string $title, public ?Workspace $workspace = null, public string $url = '/', public ?string $category = null, public bool $push = false) {}

    public function via(object $notifiable): array
    {
        return ['inbox'];
    }

    public function toInbox(object $notifiable): InboxMessage
    {
        $message = InboxMessage::make($this->title)->body('Synthetic alert.')->url($this->url)->category($this->category)->push($this->push);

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
        'kit' => ['app_id' => null, 'features' => ['core', 'workspaces', 'access', 'settings', 'session-ui', 'workspace-ui'], 'models' => ['user' => CentreUser::class], 'capabilities' => ['workspace.dashboard' => true], 'notification_centre' => ['enabled' => $case !== 'off', ...($case === 'live' ? ['broadcast' => true, 'poll' => 30, 'page' => true] : []), ...($case === 'preferences' ? ['page' => true] : []), 'preferences' => in_array($case, ['live', 'preferences', 'push-no-keys', 'push'], true), 'push' => in_array($case, ['push-no-keys', 'push'], true), ...($case === 'push' ? ['digests' => 'hourly'] : [])]],
        'broadcasting' => ['default' => 'fake', 'connections' => ['fake' => ['driver' => 'fake']]],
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
        PennantServiceProvider::class, FeaturesServiceProvider::class, ConciergeServiceProvider::class, ServiceProvider::class, NotificationServiceProvider::class, NotificationsServiceProvider::class, BroadcastServiceProvider::class, PaginationServiceProvider::class,
    ] as $provider) {
        $app->register($provider);
    }
    $broadcaster = new FakeBroadcaster;
    $app->make(BroadcastManager::class)->extend('fake', fn (): FakeBroadcaster => $broadcaster);
    // The app's own broadcasting routes and channels file (bootstrap/app.php's withBroadcasting, after `install:broadcasting`): a lax line for the user
    // channel (the package names it after the notifiable's class: CentreUser.{id} here, App.Models.User.{id} in an app) that lets anyone signed in listen. The kit's check, registered later, must replace it.
    $app->booted(function (): void {
        Broadcast::routes();
        Broadcast::channel('CentreUser.{id}', fn ($user, $id): bool => true);
    });
    // The app's own declarations in the package's config (config/inertia-notifications.php), after the package merged its defaults: two categories, one with a
    // digest and one locked; and, for `push`, a synthetic VAPID pair generated here (no push service is ever called). `push-no-keys` sets none.
    $config->set('inertia-notifications.preferences.categories', [
        'clients' => ['label' => 'Clients', 'description' => 'Quotes accepted and bookings changed.', 'digest' => true],
        'security' => ['label' => 'Security', 'locked' => true],
    ]);
    $vapid = $case === 'push' ? KeyPair::generate() : null;
    if ($vapid !== null) {
        $config->set('inertia-notifications.push.public_key', $vapid->publicKeyAsBase64Url());
        $config->set('inertia-notifications.push.private_key', $vapid->privateKeyAsBase64Url());
        $config->set('inertia-notifications.push.subject', 'mailto:ops@example.test');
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
    $send = function (?CentreUser $user, string $method, string $path, array $session = [], bool $json = false, array $params = []) use ($app, $handler): array {
        Auth::guard('web')->logout();
        if ($user !== null) {
            Auth::guard('web')->setUser($user);
        }
        $app['session']->driver()->flush();
        $id = bin2hex(random_bytes(20));
        $handler->write($id, serialize(['_token' => 'token', ...$session]));
        $request = Request::create('https://kit.test'.$path, $method, $params, ['s' => $id], server: $json ? ['HTTP_ACCEPT' => 'application/json', 'HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest'] : ['HTTP_X_INERTIA' => 'true', 'HTTP_ACCEPT' => 'text/html, application/xhtml+xml', 'HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest']);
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

    $northwindSession = ['kit' => ['workspace' => $northwind->id]];
    $scheduled = fn (): array => collect($app->make(Schedule::class)->events())->filter(fn ($event): bool => str_contains((string) $event->command, NotificationCentre::DIGESTS_COMMAND))->map(fn ($event): string => $event->expression)->values()->all();
    // The shared inbox carries `push` as null while push is off: present, not left out.
    $nullPush = fn (array $props): bool => is_array($props['inertiauiInbox'] ?? null) && array_key_exists('push', $props['inertiauiInbox']) && $props['inertiauiInbox']['push'] === null;
    // A page's trail, each crumb as its label and address.
    $trailOf = fn (array $body): array => array_map(fn (array $crumb): string => $crumb['label'].' '.$crumb['url'], $body['props']['layout']['breadcrumbs'] ?? []);
    $sections = fn (): string => json_encode($send($ada, 'GET', '/me')[1]['props'] ?? []);
    if ($case === 'on') {
        centreCheck(! Route::has('me.notifications.preferences') && $send($ada, 'GET', '/me/notifications/preferences')[0] === 404, 'on, preferences off (the default): no /me/notifications/preferences page');
        centreCheck(! str_contains($sections(), '/me/notifications'), 'on, preferences off: the Account sections list no notification preferences');
        centreCheck(! array_key_exists('kitNotificationPreferences', $props), 'on, preferences off: no page shares kitNotificationPreferences');
        centreCheck($scheduled() === [], 'on, preferences off: the kit schedules no digest command');
        centreCheck(SetupChecks::notificationDigests() === null, 'on, preferences off: Setup has no Digests row');
        centreCheck($nullPush($props) && config('inertia-notifications.push.enabled') === false, 'on, push off (the default): the shared inbox has a null push and the package\'s push is off');
        centreCheck($send($ada, 'GET', '/_inertia-notifications/push/devices', $northwindSession, true)[0] === 404, 'on, push off: the push endpoints are 404');
    }

    if ($case === 'preferences') {
        // The page, its place among the Account sections, and the package's own endpoints behind it.
        centreCheck(Route::has('me.notifications.preferences') && $app['router']->getRoutes()->getByName('me.notifications.preferences')->uri() === 'me/notifications/preferences', 'preferences: /me/notifications/preferences is registered');
        centreCheck(in_array('concierge.active', $app['router']->getRoutes()->getByName('me.notifications.preferences')->gatherMiddleware(), true), 'preferences: the page sits behind auth:web and concierge.active, as the other /me pages');
        // The notifications page (`page`) keeps /me/notifications, and shares the link to the preferences.
        [$status, $list] = $send($ada, 'GET', '/me/notifications', $northwindSession);
        centreCheck($status === 200 && ($list['component'] ?? null) === 'Workspace/Notifications/Page' && ($list['props']['kitNotificationPreferences'] ?? null) === '/me/notifications/preferences', "preferences with the page on: /me/notifications is still the notifications page ({$status}), sharing the link to /me/notifications/preferences");
        [$status, $page] = $send($ada, 'GET', '/me/notifications/preferences');
        centreCheck($status === 200 && ($page['component'] ?? null) === 'Workspace/Account/Notifications/Page', "preferences: Ada opens Workspace/Account/Notifications/Page ({$status})");
        // An account page's trail is the product root and Account, as Security's, then the page's own crumbs.
        $account = array_slice($trailOf($send($ada, 'GET', '/me/security')[1]), 0, 2);
        centreCheck(count($account) === 2 && $trailOf($page) === [...$account, 'Notifications /me/notifications', 'Preferences /me/notifications/preferences'], 'preferences with the page on: the trail is Security\'s root and Account, then Notifications, Preferences ('.json_encode($trailOf($page)).')');
        centreCheck(($page['props']['layout']['title'] ?? null) === 'Notification preferences' && str_starts_with($page['props']['layout']['documentTitle'] ?? '', 'Preferences · Notifications · '), 'preferences with the page on: the heading stays Notification preferences, the tab names the nearest two crumbs ('.($page['props']['layout']['documentTitle'] ?? '').')');
        centreCheck(($page['props']['digests'] ?? null) === 'hourly at the start of each hour, daily at 08:00 or weekly on Mondays at 08:00', 'preferences: the page says when digests go out, from the package\'s digests config ('.json_encode($page['props']['digests'] ?? null).')');
        centreCheck($nullPush($page['props']), 'preferences, push off: the shared inbox has a null push, so no device control');
        centreCheck(str_contains($sections(), '"label":"Notification preferences"') && str_contains($sections(), '"url":"\/me\/notifications\/preferences"'), 'preferences: the Account sections list Notification preferences at /me/notifications/preferences');
        centreCheck(in_array($send(null, 'GET', '/me/notifications/preferences')[0], [302, 401], true), 'preferences: a guest is refused the page');
        centreCheck($scheduled() === [], 'preferences with kit.notification_centre.digests unset (the default): the kit schedules no digest command');
        $digests = SetupChecks::notificationDigests();
        centreCheck($digests?->state === 'warning' && str_contains((string) $digests->fix, 'kit.notification_centre.digests'), 'preferences with digests unset: Setup\'s Digests row warns, with how to set it');
        centreCheck(config('inertia-notifications.digests.preferences_url') === '/me/notifications/preferences', 'preferences: the digest mail links to /me/notifications/preferences');

        $prefs = function (CentreUser $user) use ($send, $northwindSession): array {
            [$status, $body] = $send($user, 'GET', '/_inertia-notifications/preferences', $northwindSession, true);
            centreCheck($status === 200, "the preferences endpoint answers ({$status})");

            return $body;
        };
        $before = $prefs($ada);
        centreCheck(collect($before['categories'] ?? [])->pluck('key')->all() === ['clients', 'security'] && collect($before['channels'] ?? [])->pluck('key')->all() === ['inbox', 'mail'], 'preferences: the endpoint lists the app\'s declared categories and the inbox and mail channels, no push ('.json_encode([collect($before['categories'] ?? [])->pluck('key'), collect($before['channels'] ?? [])->pluck('key')]).')');
        // Ada keeps Clients out of her inbox and takes their mail as a daily digest; Ben changes nothing.
        [$status] = $send($ada, 'POST', '/_inertia-notifications/preferences', $northwindSession, true, ['preferences' => ['clients' => ['inbox' => false]], 'frequencies' => ['clients' => 'daily'], 'timezone' => 'America/Toronto']);
        centreCheck($status === 200, "preferences: Ada saves Clients off in the inbox and daily by mail ({$status})");
        $clients = fn (array $body): array => collect($body['categories'] ?? [])->firstWhere('key', 'clients') ?? [];
        $adas = $clients($prefs($ada));
        centreCheck(($adas['channels']['inbox'] ?? null) === false && ($adas['channels']['mail'] ?? null) === true && ($adas['frequency'] ?? null) === 'daily', 'preferences: Ada\'s answer keeps Clients off in the inbox, on by mail, daily ('.json_encode($adas).')');
        $bens = $clients($prefs($ben));
        centreCheck(($bens['channels']['inbox'] ?? null) === true && ($bens['frequency'] ?? null) === 'instant', 'preferences: Ben\'s own preferences are untouched ('.json_encode($bens).')');
        centreCheck(NotificationPreference::query()->where('notifiable_id', $ben->id)->doesntExist(), 'preferences: nothing is stored for Ben');
        $count = fn (CentreUser $user): int => InboxNotification::query()->where('notifiable_id', $user->id)->count();
        [$adaBefore, $benBefore] = [$count($ada), $count($ben)];
        $ada->notify(new OperatorAlert('Quote 9 accepted', $northwind, '/', 'clients'));
        $ben->notify(new OperatorAlert('Quote 9 accepted', $northwind, '/', 'clients'));
        centreCheck($count($ada) === $adaBefore && $count($ben) === $benBefore + 1, 'preferences: a Clients alert stays out of Ada\'s inbox and reaches Ben\'s');
        $ada->notify(new OperatorAlert('New sign-in', null, '/', 'security'));
        centreCheck($count($ada) === $adaBefore + 1, 'preferences: a locked category (Security) still reaches Ada');
        centreCheck($send($ada, 'POST', '/_inertia-notifications/preferences', $northwindSession, true, ['frequencies' => ['clients' => 'monthly']])[0] === 422, 'preferences: a frequency the package does not offer is refused (422)');

        exit(0);
    }

    if ($case === 'push-no-keys') {
        centreCheck(str_contains((string) NotificationCentre::pushProblem(), 'VAPID'), 'push with no VAPID keys: the kit names the problem ('.NotificationCentre::pushProblem().')');
        centreCheck(config('inertia-notifications.push.enabled') === false, 'push with no VAPID keys: the package\'s push stays off (fails closed)');
        [$status, $page] = $send($ada, 'GET', '/me/notifications/preferences');
        centreCheck($status === 200 && $nullPush($page['props']), "push with no VAPID keys: the Notifications page still renders ({$status}), with a null push, so no device control");
        $account = array_slice($trailOf($send($ada, 'GET', '/me/security')[1]), 0, 2);
        centreCheck(count($account) === 2 && $trailOf($page) === [...$account, 'Notification preferences /me/notifications/preferences'], 'preferences with the page off: the trail is Security\'s root and Account, then Notification preferences ('.json_encode($trailOf($page)).')');
        centreCheck($status === 200 && $nullPush($dashboard['props']), 'push with no VAPID keys: every other page renders too, with a null push');
        foreach ([['POST', '/_inertia-notifications/push/subscribe'], ['GET', '/_inertia-notifications/push/devices'], ['GET', '/_inertia-notifications/push/worker.js']] as [$method, $path]) {
            centreCheck($send($ada, $method, $path, $northwindSession, true)[0] === 404, "push with no VAPID keys: {$method} {$path} is a 404");
        }
        centreCheck(! collect($send($ada, 'GET', '/_inertia-notifications/preferences', $northwindSession, true)[1]['channels'] ?? [])->contains('key', 'push'), 'push with no VAPID keys: the preferences offer no Push channel');
        // A key pair that does not belong together, or a subject that is not mailto:/https://, fails closed the same way.
        $one = KeyPair::generate();
        $other = KeyPair::generate();
        config(['inertia-notifications.push.public_key' => $one->publicKeyAsBase64Url(), 'inertia-notifications.push.private_key' => $other->privateKeyAsBase64Url(), 'inertia-notifications.push.subject' => 'mailto:ops@example.test']);
        NotificationCentre::configurePackage();
        centreCheck(NotificationCentre::pushProblem() !== null && config('inertia-notifications.push.enabled') === false, 'push with mismatched VAPID keys: off ('.NotificationCentre::pushProblem().')');
        config(['inertia-notifications.push.private_key' => $one->privateKeyAsBase64Url(), 'inertia-notifications.push.subject' => 'ops@example.test']);
        NotificationCentre::configurePackage();
        centreCheck(NotificationCentre::pushProblem() !== null && config('inertia-notifications.push.enabled') === false, 'push with a subject that is not mailto: or https://: off');
        config(['inertia-notifications.push.subject' => 'mailto:ops@example.test']);
        NotificationCentre::configurePackage();
        centreCheck(NotificationCentre::pushProblem() === null && config('inertia-notifications.push.enabled') === true, 'the same pair with a mailto: subject: on');

        exit(0);
    }

    if ($case === 'push') {
        centreCheck(SetupChecks::notificationDigests()?->state === 'ok' && SetupChecks::notificationDigests()->detail === 'inertia-notifications:send-digests runs hourly.', 'preferences with digests hourly: Setup\'s Digests row is ok, naming its pace');
        centreCheck($scheduled() === ['0 * * * *'], 'preferences with kit.notification_centre.digests hourly: the kit schedules the package\'s inertia-notifications:send-digests hourly ('.json_encode($scheduled()).')');
        $fake = Push::fake();
        centreCheck(config('inertia-notifications.push.enabled') === true && NotificationCentre::pushProblem() === null, 'push with synthetic VAPID keys: the package\'s push is on');
        [, $page] = $send($ada, 'GET', '/me/notifications/preferences');
        $push = $page['props']['inertiauiInbox']['push'] ?? null;
        centreCheck(($push['publicKey'] ?? null) === $vapid->publicKeyAsBase64Url() && str_starts_with($push['worker'] ?? '', '/_inertia-notifications/push/worker.js?v=') && ($push['subscribed'] ?? null) === false, 'push: the page shares the public key and the package\'s service worker, not yet subscribed ('.json_encode($push).')');
        centreCheck($send($ada, 'GET', '/_inertia-notifications/push/worker.js')[0] === 200, 'push: the service worker is served');
        centreCheck(collect($send($ada, 'GET', '/_inertia-notifications/preferences', $northwindSession, true)[1]['channels'] ?? [])->contains('key', 'push'), 'push: the preferences offer a Push channel');
        // A browser's subscription, as PushSubscription.toJSON() sends it: a synthetic endpoint on an allowed host and a real P-256 key, never contacted.
        $subscription = ['endpoint' => 'https://fcm.googleapis.com/fcm/send/synthetic-ada', 'expirationTime' => null, 'keys' => ['p256dh' => KeyPair::generate()->publicKeyAsBase64Url(), 'auth' => Base64Url::encode(random_bytes(16))]];
        centreCheck($send(null, 'POST', '/_inertia-notifications/push/subscribe', [], true, $subscription)[0] === 401, 'push: a guest cannot subscribe (401)');
        centreCheck($send($ada, 'POST', '/_inertia-notifications/push/subscribe', $northwindSession, true, ['endpoint' => 'https://push.example.test/x'] + $subscription)[0] === 422, 'push: an endpoint on a host outside the package\'s push.hosts is refused (422)');
        [$status, $body] = $send($ada, 'POST', '/_inertia-notifications/push/subscribe', $northwindSession, true, $subscription);
        centreCheck($status === 200 && ($body['subscribed'] ?? null) === true, "push: Ada's browser subscribes ({$status})");
        [, $devices] = $send($ada, 'GET', '/_inertia-notifications/push/devices', $northwindSession, true);
        centreCheck(count($devices['devices'] ?? []) === 1, 'push: Ada lists her one device');
        $device = $devices['devices'][0]['id'];
        centreCheck(($send($ben, 'GET', '/_inertia-notifications/push/devices', $northwindSession, true)[1]['devices'] ?? null) === [], 'push: Ben lists none of Ada\'s devices');
        $send($ben, 'POST', "/_inertia-notifications/push/devices/{$device}/delete", $northwindSession, true);
        centreCheck(PushSubscription::query()->whereKey($device)->exists(), 'push: Ben removing Ada\'s device changes nothing');
        $ada->notify(new OperatorAlert('Booking moved', $northwind, '/@northwind/bookings/3', 'clients', push: true));
        $ben->notify(new OperatorAlert('Booking moved', $northwind, '/@northwind/bookings/3', 'clients', push: true));
        centreCheck(count($fake->pushed($ada)) === 1 && ($fake->pushed($ada)[0]['title'] ?? null) === 'Booking moved' && $fake->pushed($ben) === [], 'push: an alert asking for push reaches Ada\'s device through the package\'s fake sender, and nothing for Ben, who has none');
        $send($ada, 'POST', '/_inertia-notifications/preferences', $northwindSession, true, ['preferences' => ['clients' => ['push' => false]]]);
        $ada->notify(new OperatorAlert('Booking moved again', $northwind, '/', 'clients', push: true));
        centreCheck(count($fake->pushed($ada)) === 1, 'push: with Clients off for Push, the next Clients alert is not pushed');
        $send($ada, 'POST', "/_inertia-notifications/push/devices/{$device}/delete", $northwindSession, true);
        centreCheck(PushSubscription::query()->whereKey($device)->doesntExist(), 'push: Ada removes her own device');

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

    if ($case === 'on') {
        // Real-time updates and the page are their own switches: the centre alone adds neither.
        centreCheck(! array_key_exists('kitNotificationCentreLive', $props) && ! array_key_exists('kitNotificationCentrePage', $props), 'on, broadcast, poll and page off (the default): no kitNotificationCentreLive and no kitNotificationCentrePage');
        centreCheck(! Route::has('me.notifications') && $send($ada, 'GET', '/me/notifications', ['kit' => ['workspace' => $northwind->id]])[0] === 404, 'on, page off: no /me/notifications (404)');
        centreCheck($broadcaster->sent === [] && config('inertia-notifications.inbox.broadcast_notifications') === false, 'on, broadcast off: nothing is broadcast');

        exit(0);
    }

    // ── live: broadcast, poll and the page on. ──
    centreCheck(($props['kitNotificationCentreLive'] ?? null) === ['broadcast' => true, 'poll' => 30000], 'live: every page shares kitNotificationCentreLive, Echo on and a 30s poll in milliseconds ('.json_encode($props['kitNotificationCentreLive'] ?? null).')');
    centreCheck(($props['kitNotificationCentrePage'] ?? null) === '/me/notifications', 'live: every page shares kitNotificationCentrePage, the panel\'s View all link');
    $adaChannel = 'private-CentreUser.'.$ada->id;
    $benChannel = 'private-CentreUser.'.$ben->id;
    centreCheck(($inbox['channel'] ?? null) === 'CentreUser.'.$ada->id, 'live: the shared inbox names Ada\'s own private channel, which the bell listens on ('.json_encode($inbox['channel'] ?? null).')');
    $northwindKey = Inbox::contextKey($northwind->getMorphClass(), $northwind->getKey());
    centreCheck(($inbox['context'] ?? null) === $northwindKey, 'live: in Northwind, the shared inbox carries Northwind\'s context key, so the bell keeps only Northwind\'s arrivals');

    // Each notification sent through `inbox` (as a queued job's failure alert would be) went out at once, to its person's channel only.
    $arrivals = fn (string $channel): array => collect($broadcaster->sent)->filter(fn (array $sent): bool => $sent['event'] === 'inertiaui.inbox.arrived' && in_array($channel, $sent['channels'], true))->map(fn (array $sent): array => ['title' => $sent['payload']['item']['title'], 'context' => $sent['payload']['item']['context'] ?? null])->values()->all();
    $adas = $arrivals($adaChannel);
    centreCheck(collect($adas)->pluck('title')->sort()->values()->all() === ['Client accepted the quote', 'Password changed', 'Reminder failed to send', 'Stray alert'], 'live: each of Ada\'s four alerts is broadcast as it is sent, on her channel ('.json_encode($adas).')');
    centreCheck(collect($arrivals($benChannel))->pluck('title')->sort()->values()->all() === ['Ben declined the booking', 'Ben personal alert'], 'live: Ben\'s two go to his channel, never hers');
    $byTitle = collect($adas)->keyBy('title');
    centreCheck($byTitle['Client accepted the quote']['context'] === $northwindKey && $byTitle['Reminder failed to send']['context'] === Inbox::contextKey($acme->getMorphClass(), $acme->getKey()) && $byTitle['Password changed']['context'] === null, 'live: an arrival carries its workspace\'s key (Acme\'s alert is not Northwind\'s) and a personal one none, so it shows in every workspace');
    $changes = collect($broadcaster->sent)->filter(fn (array $sent): bool => $sent['event'] === 'inertiaui.inbox.changed' && in_array($adaChannel, $sent['channels'], true))->pluck('payload.change.kind')->all();
    centreCheck(in_array('read', $changes, true), 'live: Mark all as read in one session is broadcast to her other sessions ('.json_encode($changes).')');

    // Who may listen: the channel's own person, through the app's real /broadcasting/auth, and the kit's check replaces the app's lax line.
    $listen = fn (?CentreUser $user, string $channel): int => $send($user, 'POST', '/broadcasting/auth', ['kit' => ['workspace' => $northwind->id]], true, ['socket_id' => '1.1', 'channel_name' => $channel])[0];
    centreCheck($listen($ada, $adaChannel) === 200, 'live: Ada may listen on her own channel (200)');
    centreCheck($listen($ben, $adaChannel) === 403, 'live: Ben, in the same workspace, may not listen on Ada\'s channel (403)');
    centreCheck($listen(null, $adaChannel) === 403, 'live: a guest may not listen (403)');
    ConciergeModels::account()::query()->updateOrCreate(['user_id' => $ada->id], ['status' => 'deactivated']);
    centreCheck($listen($ada, $adaChannel) === 403, 'live: once her account is deactivated, Ada may not listen either (403)');
    ConciergeModels::account()::query()->where('user_id', $ada->id)->update(['status' => 'active']);

    // The page: her own notifications in the workspace she is in, with the panel's filters, and paging beyond the panel.
    [$status, $page] = $send($ada, 'GET', '/me/notifications', ['kit' => ['workspace' => $northwind->id]]);
    centreCheck($status === 200 && ($page['component'] ?? null) === 'Workspace/Notifications/Page', "live: /me/notifications renders Workspace/Notifications/Page ({$status})");
    $listed = fn (array $page): array => collect($page['props']['notifications']['data'] ?? [])->pluck('title')->sort()->values()->all();
    centreCheck($listed($page) === ['Client accepted the quote', 'Password changed'] && $page['props']['filter'] === 'all', 'live: in Northwind the page lists only her Northwind alert and her personal one ('.json_encode($listed($page)).')');
    centreCheck(($page['props']['layout']['title'] ?? null) === 'Notifications' && ($page['props']['inertiauiInbox']['url'] ?? null) === '/_inertia-notifications', 'live: the page is titled Notifications in the shell, with the bell\'s inbox');
    $back = $page['props']['layout']['navigationHeader'] ?? null;
    centreCheck(is_array($back) && str_contains((string) ($back['label'] ?? ''), 'Northwind Farms'), 'live: the page is an account page, with the way back to the workspace she was in ('.json_encode($back).')');
    centreCheck($send(null, 'GET', '/me/notifications')[0] !== 200, 'live: a guest never gets the page');
    $ada->notify(new OperatorAlert('Backup failed', $northwind));
    [, $unread] = $send($ada, 'GET', '/me/notifications?filter=unread', ['kit' => ['workspace' => $northwind->id]]);
    centreCheck($listed($unread) === ['Backup failed'] && $unread['props']['filter'] === 'unread', 'live: the Unread tab (?filter=unread) lists only what is unread ('.json_encode($listed($unread)).')');
    foreach (range(1, 23) as $n) {
        $ben->notify(new OperatorAlert("Ben job {$n} failed", $northwind));
    }
    [, $first] = $send($ben, 'GET', '/me/notifications', ['kit' => ['workspace' => $northwind->id]]);
    $next = $first['scrollProps']['notifications']['nextPage'] ?? null;
    centreCheck(count($first['props']['notifications']['data']) === 20 && is_string($next), 'live: the page shows 20 at a time and offers the next ('.json_encode($first['scrollProps'] ?? null).')');
    [, $second] = $send($ben, 'GET', '/me/notifications?cursor='.urlencode($next), ['kit' => ['workspace' => $northwind->id]]);
    $seen = [...$listed($first), ...$listed($second)];
    centreCheck(count($second['props']['notifications']['data']) === 5 && count(array_unique($seen)) === 25 && ! in_array('Backup failed', $seen, true), 'live: the next page holds the other 5 of Ben\'s 25, none repeated and none of Ada\'s');

    // Every page the kit registers, with the centre, its page and preferences on, has a trail that starts at home. Each GET route with no parameter but the workspace is
    // opened as Ada in Northwind, and whatever renders a page (200, not an error page) must lead with the home crumb. A declared page that takes other
    // parameters, or that this fixture does not render (a capability it does not grant, a redirect), has its declared trail walked to home instead.
    $crumbs = fn (array $page): array => array_map(fn (array $crumb): string => $crumb['label'], $page['props']['layout']['breadcrumbs'] ?? []);
    centreCheck(array_slice($crumbs($page), 1) === ['Account', 'Notifications'] && ($page['props']['layout']['breadcrumbs'][0]['home'] ?? false) === true, 'live: the notifications page\'s trail is home, Account, Notifications ('.json_encode($crumbs($page)).')');
    $rendered = $declared = [];
    foreach ($app['router']->getRoutes()->getRoutes() as $route) {
        if (! in_array('GET', $route->methods(), true)) {
            continue;
        }
        $path = '/'.ltrim($route->uri(), '/');
        if (array_diff($route->parameterNames(), ['workspace']) === []) {
            [$status, $body] = $send($ada, 'GET', str_replace('{workspace}', 'northwind', $path), ['kit' => ['workspace' => $northwind->id]]);
            if ($status === 200 && isset($body['component'])) {
                $rendered[] = $route->uri();
                // The workspace's root (the dashboard) is top level: no trail. Every other page's starts at home.
                $root = Tey\Kit\Features\SessionUi\SessionUiPageLayouts::isHome($path);
                centreCheck($root ? ($body['props']['layout']['breadcrumbs'] ?? null) === [] : ($body['props']['layout']['breadcrumbs'][0]['home'] ?? false) === true, 'live: '.$path.' ('.$body['component'].') has '.($root ? 'no trail, as the root' : 'a trail that starts at home').' ('.json_encode($crumbs($body)).')');

                continue;
            }
        }
        if (isset($route->action['kit_page'])) {
            $declared[] = $route->uri();
            $trail = [];
            for ($crumb = app(Breadcrumbs::class)->get($route); $crumb !== null; $crumb = $crumb->parent->resolve([], app(Breadcrumbs::class))) {
                $trail[] = $crumb->name;
            }
            centreCheck(end($trail) === HomeRoute::name(), 'live: '.$path.' declares a trail that runs to home ('.implode(' > ', $trail).')');
        }
    }
    $pages = [...$rendered, ...$declared];
    centreCheck(in_array('me/notifications', $pages, true) && in_array('me/notifications/preferences', $pages, true) && in_array('me/security', $pages, true) && count($pages) >= 10, 'live: the pages checked include /me/notifications, /me/notifications/preferences and /me/security ('.count($rendered).' rendered, '.count($declared).' by their declared trail)');
} catch (Throwable $error) {
    fwrite(STDERR, 'FAIL '.$error->getMessage()."\n".$error->getTraceAsString()."\n");
    exit(1);
}
