<?php

// Dashboard widgets: registration, ordering, per-widget gating, error isolation, the kit's generic widgets as rendered props, the people list's deferred
// rows and the MCP read tool's operation. SQLite memory, real Concierge, spatie teams and Pennant, synthetic users.
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Laravel\Passport\HasApiTokens;
use Laravel\Pennant\Feature;
use Tey\Concierge\Actions\SyncRoleDefinitions;
use Tey\Concierge\Contracts\Member;
use Tey\Concierge\Enums\MembershipStatus;
use Tey\Concierge\Support\ConciergeModels;
use Tey\Kit\Features\Core\Principal;
use Tey\Kit\Features\Core\Registry;
use Tey\Kit\Dashboard\ReadDashboard;
use Tey\Kit\Features\SessionUi\Dashboard\Widget;
use Tey\Kit\Features\SessionUi\Dashboard\WidgetSpanData;
use Tey\Kit\Features\SessionUi\Welcome\Onboarding;
use Tey\Kit\Features\Workspaces\Concerns\HasWorkspaces;
use Tey\Kit\Features\Workspaces\Models\Workspace;

$loader = require $argv[1];
$loader->addPsr4('Tey\\Kit\\', dirname(__DIR__).'/src', true);


final class HttpUser extends Authenticatable implements Member
{
    use HasApiTokens, HasWorkspaces;

    protected $table = 'users';

    protected $guarded = [];
}

class_alias(HttpUser::class, 'App\Models\User');

function check(bool $ok, string $message): void
{
    if (! $ok) {
        throw new RuntimeException($message);
    }
    echo 'PASS '.$message."\n";
}

final class QueueWidget extends Widget
{
    public function title(): string
    {
        return 'Queue';
    }

    public function component(): string
    {
        return 'queue';
    }

    public function span(): WidgetSpanData
    {
        return new WidgetSpanData(md: 6, lg: 12);
    }

    /** The current workspace's id each time the widget was built. */
    public static array $builtIn = [];

    /** @return list<string> */
    public function rows(): array
    {
        self::$builtIn[] = Tey\Kit\Features\Workspaces\Workspaces::current()?->getKey();

        return ['one', 'two'];
    }
}

/** A host's shell source in front of the kit's: records the current workspace each time the lazy `shell` prop is built. */
final class RecordingShell implements Tey\Kit\Features\Shell\ShellSource
{
    public static array $builtIn = [];

    public function __construct(private Tey\Kit\Features\Shell\ShellSource $inner) {}

    public function forRequest(Request $request): Spatie\LaravelData\Data
    {
        self::$builtIn[] = Tey\Kit\Features\Workspaces\Workspaces::current()?->getKey();

        return $this->inner->forRequest($request);
    }
}

final class BrokenWidget extends Widget
{
    public function title(): string
    {
        return 'Broken';
    }

    public function component(): string
    {
        return 'broken';
    }

    public function rows(): array
    {
        throw new RuntimeException('secret detail SELECT * FROM users');
    }
}

/** Names a column the dashboard does not have. */
final class SidewaysWidget extends Widget
{
    public function title(): string
    {
        return 'Sideways';
    }

    public function component(): string
    {
        return 'sideways';
    }

    public function region(): string
    {
        return 'side';
    }
}

/** A kind the dashboard does not know. */
final class OddKindWidget extends Widget
{
    public function title(): string
    {
        return 'Odd';
    }

    public function component(): string
    {
        return 'odd';
    }

    public function kind(): string
    {
        return 'chart';
    }
}

/** A state the dashboard does not know. */
final class LimboWidget extends Widget
{
    public static bool $gone = false;

    public function visible(): bool
    {
        return ! self::$gone;
    }

    public function title(): string
    {
        return 'Limbo';
    }

    public function component(): string
    {
        return 'limbo';
    }

    public function state(): string
    {
        return 'loading';
    }
}

/** Holds its body's place while its list loads: a declared loading height. */
final class TallWidget extends Widget implements Tey\Kit\Features\SessionUi\Dashboard\DeclaresLoadingHeight
{
    public function title(): string
    {
        return 'Tall';
    }

    public function component(): string
    {
        return 'tall';
    }

    public function loadingHeight(): ?string
    {
        return '.5rem';
    }
}

/** A loading height that is not a plain length. */
final class StretchyWidget extends Widget implements Tey\Kit\Features\SessionUi\Dashboard\DeclaresLoadingHeight
{
    public function title(): string
    {
        return 'Stretchy';
    }

    public function component(): string
    {
        return 'stretchy';
    }

    public function loadingHeight(): ?string
    {
        return 'calc(100vh - 1px)';
    }
}

/** A host widget with a loadingHeight() of its own that does not opt in: never asked, sends null. */
final class OwnHeightWidget extends Widget
{
    public static int $asked = 0;

    public function title(): string
    {
        return 'Own height';
    }

    public function component(): string
    {
        return 'own-height';
    }

    public function headless(): bool
    {
        return true;
    }

    public function lead(): bool
    {
        return true;
    }

    public function loadingHeight(): string
    {
        self::$asked++;

        return 'calc(100vh)';
    }
}

/** A list widget with its see-all link: in the footer by default. */
final class CasesWidget extends Widget
{
    public function title(): string
    {
        return 'Open cases';
    }

    public function component(): string
    {
        return 'cases';
    }

    public function seeAll(): ?Tey\Kit\Features\Core\Data\SeeAll
    {
        return Tey\Kit\Features\Core\Data\SeeAll::to('All cases', '/@acme/cases');
    }
}

/** A stat card: its see-all in the header, with a count, beside an action of its own. */
final class CaseStatsWidget extends Widget
{
    public function title(): string
    {
        return 'Cases this week';
    }

    public function component(): string
    {
        return 'stat';
    }

    public function actions(): array
    {
        return [new Tey\Kit\Features\Core\Data\Action('Export', '/@acme/cases/export', 'get', key: 'export')];
    }

    public function seeAll(): ?Tey\Kit\Features\Core\Data\SeeAll
    {
        return Tey\Kit\Features\Core\Data\SeeAll::to('All cases', '/@acme/cases')->withCount(42)->inHeader();
    }
}

/** A widget written before the descriptor: its see-all is a "View all" header action (the deprecated alias). */
final class LegacyCasesWidget extends Widget
{
    public function title(): string
    {
        return 'Recent cases';
    }

    public function component(): string
    {
        return 'cases';
    }

    public function actions(): array
    {
        return [new Tey\Kit\Features\Core\Data\Action('New case', '/@acme/cases/new', 'get', key: 'new'), new Tey\Kit\Features\Core\Data\Action('View all cases', '/@acme/cases', 'get', key: 'cases')];
    }
}

final class NotAWidget {}

/** An "Ongoing"-style list that offers three orders, "Last touched" by default; its rows name the order its query was given. */
final class SortedWidget extends Widget
{
    public static ?string $default = 'touched';

    public static bool $gone = false;

    public function visible(): bool
    {
        return ! self::$gone;
    }

    public function title(): string
    {
        return 'Ongoing items';
    }

    public function component(): string
    {
        return 'sorted';
    }

    protected function sortOptions(): array
    {
        return ['opened' => 'Newest', 'touched' => 'Last touched', 'due' => 'Due soonest', '30' => 'Thirty days', 'Bad Key' => 'Dropped', 'empty' => ''];
    }

    protected function defaultSort(): ?string
    {
        return self::$default;
    }

    /** @return list<string> */
    public function rows(): array
    {
        return ['sorted by '.$this->chosenSort()];
    }
}

/** A list-backed widget: the workspace's active members, by name A to Z or Z to A, in its own ScrollList. */
final class SortedListWidget extends Widget
{
    public function title(): string
    {
        return 'Members by name';
    }

    public function component(): string
    {
        return 'members';
    }

    protected function sortOptions(): array
    {
        return ['az' => 'A to Z', 'za' => 'Z to A'];
    }

    public function lists(): array
    {
        return [new SortedMembersList($this->context->request, $this->context->workspace, (string) $this->chosenSort())];
    }
}

final class SortedMembersList extends Tey\Kit\Features\Core\Lists\ScrollListViewModel
{
    public function __construct(Request $request, int|string $workspace, private string $order)
    {
        parent::__construct($request, $workspace);
    }

    public function key(): string
    {
        return 'dashboard_sorted_members';
    }

    public function title(): string
    {
        return 'Members';
    }

    protected function activeWorkspace(): int|string|null
    {
        return Tey\Kit\Features\Workspaces\Workspaces::current()?->getKey();
    }

    protected function query(): Illuminate\Database\Eloquent\Builder
    {
        $members = ConciergeModels::membership()::query()->where('workspace_id', $this->workspace)->where('status', MembershipStatus::Active)->select('user_id');

        return HttpUser::query()->whereIn('id', $members)->orderBy('name', $this->order === 'za' ? 'desc' : 'asc')->orderBy('id');
    }

    protected function row(Illuminate\Database\Eloquent\Model $model): Tey\Kit\Features\Core\Lists\ListItemData
    {
        return new Tey\Kit\Features\Core\Lists\ListItemData((string) $model->getKey(), (string) $model->name);
    }

    protected function empty(): Tey\Kit\Features\Core\Lists\ListEmptyData
    {
        return new Tey\Kit\Features\Core\Lists\ListEmptyData('first-use', 'No one', 'Nobody yet.');
    }
}

/** Whether the synthetic onboarding steps are done: one about the person, one about the workspace. */
final class SetupFlags
{
    public static bool $person = false;

    public static bool $workspace = false;
}

try {
    $base = sys_get_temp_dir().'/kit-widgets-'.bin2hex(random_bytes(4));
    register_shutdown_function(fn () => exec('rm -rf '.escapeshellarg($base)));
    mkdir($base.'/bootstrap/cache', 0777, true);
    mkdir($base.'/storage/framework/views', 0777, true);
    $app = new Application($base);
    $app->useStoragePath($base.'/storage');
    $app->singleton(Illuminate\Contracts\Http\Kernel::class, Illuminate\Foundation\Http\Kernel::class);
    $app->singleton(Illuminate\Contracts\Console\Kernel::class, Illuminate\Foundation\Console\Kernel::class);
    $app->singleton(Illuminate\Contracts\Debug\ExceptionHandler::class, Illuminate\Foundation\Exceptions\Handler::class);
    $app->instance('env', 'testing');
    $app->instance('config', $config = new Illuminate\Config\Repository([
        'app' => ['name' => 'Kit', 'url' => 'https://kit.test', 'locale' => 'en', 'key' => 'base64:'.base64_encode(random_bytes(32)), 'cipher' => 'AES-256-CBC', 'debug' => false, 'env' => 'testing'],
        'auth' => ['defaults' => ['guard' => 'web', 'passwords' => 'users'], 'guards' => ['web' => ['driver' => 'session', 'provider' => 'users']], 'providers' => ['users' => ['driver' => 'eloquent', 'model' => HttpUser::class]]],
        'cache' => ['default' => 'array', 'stores' => ['array' => ['driver' => 'array']], 'prefix' => ''],
        'session' => ['driver' => 'array', 'lifetime' => 120, 'cookie' => 's', 'path' => '/', 'domain' => null, 'secure' => false, 'http_only' => true, 'same_site' => 'lax', 'partitioned' => false, 'lottery' => [0, 100], 'expire_on_close' => false, 'encrypt' => false, 'files' => $base.'/storage'],
        'view' => ['paths' => [], 'compiled' => $base.'/storage/framework/views'],
        'database' => ['default' => 'testing', 'connections' => ['testing' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '', 'foreign_key_constraints' => false]]],
        'kit' => ['app_id' => null, 'features' => ['core', 'workspaces', 'access', 'settings', 'session-ui', 'workspace-ui', 'mcp'], 'models' => ['user' => HttpUser::class], 'capabilities' => ['workspace.settings' => true, 'workspace.dashboard' => true], 'mcp' => ['ui' => true]],
        'logging' => ['default' => 'test', 'channels' => ['test' => ['driver' => 'monolog', 'handler' => Monolog\Handler\TestHandler::class]]],
    ]));
    $app->instance('request', Request::create('https://kit.test'));
    Illuminate\Support\Facades\Facade::clearResolvedInstances();
    Illuminate\Support\Facades\Facade::setFacadeApplication($app);
    foreach ([
        Illuminate\Events\EventServiceProvider::class, Illuminate\Filesystem\FilesystemServiceProvider::class, Illuminate\Cache\CacheServiceProvider::class,
        Illuminate\Database\DatabaseServiceProvider::class, Illuminate\Routing\RoutingServiceProvider::class, Illuminate\Auth\AuthServiceProvider::class,
        Illuminate\Session\SessionServiceProvider::class, Illuminate\View\ViewServiceProvider::class, Illuminate\Translation\TranslationServiceProvider::class,
        Illuminate\Validation\ValidationServiceProvider::class, Illuminate\Encryption\EncryptionServiceProvider::class, Illuminate\Cookie\CookieServiceProvider::class,
        Illuminate\Bus\BusServiceProvider::class, Illuminate\Hashing\HashServiceProvider::class, Illuminate\Pipeline\PipelineServiceProvider::class, Illuminate\Queue\QueueServiceProvider::class,
        Tey\Mod\ModServiceProvider::class, Spatie\Permission\PermissionServiceProvider::class, Spatie\Multitenancy\MultitenancyServiceProvider::class, Spatie\LaravelSettings\LaravelSettingsServiceProvider::class, Spatie\LaravelData\LaravelDataServiceProvider::class,
        Laravel\Pennant\PennantServiceProvider::class, Tey\Kit\Features\FeaturesServiceProvider::class, Tey\Concierge\ConciergeServiceProvider::class, Laravel\Passport\PassportServiceProvider::class, Laravel\Fortify\FortifyServiceProvider::class, Inertia\ServiceProvider::class, InertiaUI\Modal\ModalServiceProvider::class,
    ] as $provider) {
        $app->register($provider);
    }
    $app->make(Registry::class)->widget('app.queue', QueueWidget::class, -40)->widget('app.broken', BrokenWidget::class, 5)->widget('app.admin', QueueWidget::class, 6, 'members.manage')->widget('app.sideways', SidewaysWidget::class, 7)->widget('app.oddkind', OddKindWidget::class, 8)->widget('app.tall', TallWidget::class, 9)->widget('app.stretchy', StretchyWidget::class, 10)->widget('app.ownheight', OwnHeightWidget::class, 11)->widget('app.cases', CasesWidget::class, 12)->widget('app.case-stats', CaseStatsWidget::class, 13)->widget('app.legacy-cases', LegacyCasesWidget::class, 14)->widget('app.limbo', LimboWidget::class, 15)
        // The dashboard's header actions (HC #2100), built per request inside the workspace: New booking primary, then the rest in order.
        ->dashboardActions(fn (Request $request): array => [new Tey\Kit\Features\Core\Data\Action('New booking', '/bookings/new', 'get', key: 'booking', priority: 'primary'), new Tey\Kit\Features\Core\Data\Action('Log mail', '/mail/new', 'get', key: 'mail'), new Tey\Kit\Features\Core\Data\Action('In '.(string) Tey\Kit\Features\Workspaces\Workspaces::required()->name, '/x', 'get', key: 'where')]);
    // The host's `web` group, with an Inertia middleware (the kit's plain one): session-ui's props are shared by its provider, not by a middleware.
    $app->make(Illuminate\Contracts\Http\Kernel::class)->setMiddlewareGroups(['web' => [Illuminate\Session\Middleware\StartSession::class, Tey\Kit\Features\SessionUi\Http\Middleware\HandleInertiaRequests::class]]);
    $app->boot();
    $app['router']->aliasMiddleware('auth', Illuminate\Auth\Middleware\Authenticate::class);

    // Real tables: the host's users, Concierge's, spatie's, and the kit's own migration stubs.
    Schema::create('users', function (Illuminate\Database\Schema\Blueprint $table) {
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

    $config->set('concierge.roles', ['owner' => ['label' => 'Owner', 'grantable_by' => []], 'admin' => ['label' => 'Admin', 'grantable_by' => ['owner']], 'member' => ['label' => 'Member', 'grantable_by' => ['owner', 'admin']]]);
    SyncRoleDefinitions::run();
    // The console kernel would bootstrap the app again and reload its config, so the command runs on its own.
    $sync = new Tey\Kit\Features\Access\Console\SyncPermissionsCommand;
    $sync->setLaravel($app);
    $registry = $app->make(Registry::class);

    $workspace = Workspace::create(['name' => 'Acme', 'slug' => 'acme']);
    $workspace->execute(function () use ($registry, $workspace): void {
        foreach ($registry->provisioners() as $provision) {
            $provision($workspace);
        }
    });
    $people = [];
    foreach (['owner', 'admin', 'member', 'outsider'] as $name) {
        $people[$name] = HttpUser::create(['name' => ucfirst($name), 'email' => $name.'@example.test', 'email_verified_at' => now()]);
        if ($name === 'outsider') {
            continue;
        }
        ConciergeModels::membership()::query()->create(['workspace_id' => $workspace->id, 'user_id' => $people[$name]->id, 'status' => MembershipStatus::Active, 'joined_at' => now()]);
        app(Tey\Concierge\Concierge::class)->context()->run($workspace, fn () => $people[$name]->assignRole($name), [$people[$name]]);
    }

    $sync->run(new Symfony\Component\Console\Input\ArrayInput([]), new Symfony\Component\Console\Output\NullOutput);
    // Provisioning admitted the workspace on its own copy.
    $workspace->refresh();
    $request = function (string $who, string $method, string $path, array $cookies = [], array $headers = []) use ($app, $people): array {
        Auth::guard('web')->setUser($people[$who]);
        $request = Request::create('https://kit.test'.$path, $method, cookies: $cookies, server: ['HTTP_X_INERTIA' => 'true', 'HTTP_ACCEPT' => 'text/html, application/xhtml+xml', 'HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest', ...$headers]);
        $request->setUserResolver(fn () => $people[$who]);
        $app->instance('request', $request);
        try {
            $response = $app['router']->dispatch($request);
        } catch (Throwable $error) {
            $response = $app->make(Illuminate\Contracts\Debug\ExceptionHandler::class)->render($request, $error);
        }
        Feature::flushCache();

        return [$response->getStatusCode(), (string) $response->getContent()];
    };


    // Registration refuses what it cannot render, and orders by `order` then registration.
    $refused = function (callable $register): bool {
        try {
            $register(new Registry);
        } catch (RuntimeException) {
            return true;
        }

        return false;
    };
    check($refused(fn (Registry $r) => $r->widget('Bad Key', QueueWidget::class)), 'a widget key that is not dotted lower case is refused');
    check($refused(fn (Registry $r) => $r->widget('a', QueueWidget::class)->widget('a', QueueWidget::class)), 'a widget key registered twice is refused');
    check($refused(fn (Registry $r) => $r->widget('a', NotAWidget::class)), 'a class that is not a Widget is refused');
    check(array_column((new Registry)->widget('c', QueueWidget::class, 1)->widget('a', QueueWidget::class, 0)->widget('b', QueueWidget::class, 1)->widgets(), 'key') === ['a', 'c', 'b'], 'widgets sort by order, then registration');
    check(array_column($registry->widgets(), 'key') === ['app.queue', 'kit.you', 'kit.activity', 'kit.people', 'app.broken', 'app.admin', 'app.sideways', 'app.oddkind', 'app.tall', 'app.stretchy', 'app.ownheight', 'app.cases', 'app.case-stats', 'app.legacy-cases', 'app.limbo', 'kit.setup'], 'the kit registers you, activity, people and setup around the app\'s own');
    check(array_column($registry->widgets(), 'ability', 'key')['kit.setup'] === 'dashboard.read', 'the setup banner is for everyone who reads the dashboard (dashboard.read), since it counts their own steps');
    // An app replaces or suppresses a widget by key, whichever registers first.
    $replaced = (new Registry)->replaceWidget('kit.activity', QueueWidget::class)->widget('kit.you', BrokenWidget::class, -30)->widget('kit.activity', BrokenWidget::class, -20, 'members.manage')->widgets();
    check(array_map(fn (array $entry) => [$entry['key'], $entry['widget'], $entry['order'], $entry['ability']], $replaced) === [['kit.you', BrokenWidget::class, -30, 'dashboard.read'], ['kit.activity', QueueWidget::class, -20, 'members.manage']], 'a replacement registered before the kit takes the slot, keeping its key, order and ability');
    $moved = (new Registry)->widget('kit.activity', BrokenWidget::class, -20, 'members.manage')->replaceWidget('kit.activity', QueueWidget::class, 50, 'dashboard.read')->widget('a', BrokenWidget::class)->widgets();
    check(array_map(fn (array $entry) => [$entry['key'], $entry['widget'], $entry['order'], $entry['ability']], $moved) === [['a', BrokenWidget::class, 0, 'dashboard.read'], ['kit.activity', QueueWidget::class, 50, 'dashboard.read']], 'a replacement may set its own order and ability');
    check(array_column((new Registry)->withoutWidget('kit.activity')->widget('kit.activity', BrokenWidget::class)->widget('b', BrokenWidget::class)->widgets(), 'key') === ['b'], 'a suppressed widget is left out');
    check(array_column((new Registry)->withoutWidget('never.registered')->widget('b', BrokenWidget::class)->widgets(), 'key') === ['b'], 'suppressing a key no one registers changes nothing');
    check($refused(fn (Registry $r) => $r->replaceWidget('kit.activity', QueueWidget::class)->widgets()), 'replacing a key no one registers is refused when the widgets are read');
    check($refused(fn (Registry $r) => $r->replaceWidget('a', QueueWidget::class)->replaceWidget('a', QueueWidget::class)), 'a key replaced twice is refused');
    check($refused(fn (Registry $r) => $r->withoutWidget('a')->replaceWidget('a', QueueWidget::class)), 'a key both suppressed and replaced is refused');
    check($refused(fn (Registry $r) => $r->replaceWidget('a', NotAWidget::class)), 'a replacement that is not a Widget is refused');

    $page = function (string $who, array $headers = [], array $cookies = []) use ($app, $people): array {
        Auth::guard('web')->setUser($people[$who]);
        $request = Request::create('https://kit.test/@acme', 'GET', cookies: $cookies, server: ['HTTP_X_INERTIA' => 'true', 'HTTP_ACCEPT' => 'text/html, application/xhtml+xml', 'HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest', ...$headers]);
        $request->setUserResolver(fn () => $people[$who]);
        $app->instance('request', $request);
        try {
            $response = $app['router']->dispatch($request);
        } catch (Throwable $error) {
            $response = $app->make(Illuminate\Contracts\Debug\ExceptionHandler::class)->render($request, $error);
        }
        Feature::flushCache();

        return [$response->getStatusCode(), json_decode((string) $response->getContent(), true)];
    };
    $workspace->execute(fn () => DB::table('audit_events')->insert([
        ['actor_id' => $people['owner']->id, 'workspace_id' => $workspace->id, 'event' => 'membership.invited', 'details' => json_encode(['email' => 'secret@example.test']), 'created_at' => now()->subMinute()],
        ['actor_id' => $people['admin']->id, 'workspace_id' => $workspace->id, 'event' => 'settings.updated', 'details' => '{}', 'created_at' => now()],
        ['actor_id' => $people['admin']->id, 'workspace_id' => $workspace->id + 99, 'event' => 'elsewhere.happened', 'details' => '{}', 'created_at' => now()],
    ]));

    // The kit's own steps are classified: the person's timezone and photo are personal, the workspace's timezone is the workspace's.
    $steps = new ReflectionProperty(Onboarding::class, 'steps');
    Onboarding::defaults();
    check(array_map(fn (array $step) => $step['scope'], $steps->getValue()) === ['timezone' => 'person', 'workspace-timezone' => 'workspace', 'photo' => 'person'], 'the kit\'s timezone and photo steps are personal and the workspace timezone is the workspace\'s');
    try {
        Onboarding::step('odd', 'Odd', 1, fn () => true, scope: 'team');
        check(false, 'a step of no known scope is refused');
    } catch (InvalidArgumentException) {
        check(true, 'a step of no known scope is refused');
    }
    // From here the steps are synthetic, so their done state is the check's to set (the kit's photo step needs real media).
    $steps->setValue(null, []);
    Onboarding::step('profile', 'Your profile', 10, fn (): bool => SetupFlags::$person, 'Add a photo');
    Onboarding::step('branding', 'Workspace branding', 20, fn (): bool => SetupFlags::$workspace, 'Add the logo', scope: 'workspace');

    [$status, $owner] = $page('owner');
    check($status === 200, 'the dashboard answers 200 with a widget that throws');
    // "/" for a member of one workspace redirects to that workspace's dashboard, /@acme, which builds it inside the workspace (ResolveWorkspace).
    check($request('member', 'GET', '/')[0] === 302, 'GET / for a member of one workspace redirects to its dashboard');
    // The shared `shell` prop is a closure the response resolves lazily (a host's ShellSource builds it): record the workspace it is built in.
    $app->extend(Tey\Kit\Features\Shell\ShellSource::class, fn (Tey\Kit\Features\Shell\ShellSource $inner) => new RecordingShell($inner));
    QueueWidget::$builtIn = [];
    Tey\Kit\Features\Workspaces\Workspaces::model()::forgetCurrent();
    [$status, $body] = $request('member', 'GET', '/@acme');
    $home = json_decode($body, true);
    check($status === 200 && ($home['component'] ?? null) === $owner['component'] && QueueWidget::$builtIn === [$workspace->id] && Tey\Kit\Features\Workspaces\Workspaces::current() === null, 'GET /@acme for a member of one workspace builds its dashboard with that workspace current, and none is current after');
    check(RecordingShell::$builtIn === [$workspace->id], 'the lazily shared shell prop on /@acme is built inside the workspace');
    RecordingShell::$builtIn = [];
    [$status, $body] = $request('member', 'GET', '/@acme', headers: ['HTTP_X_INERTIA_PARTIAL_COMPONENT' => $home['component'], 'HTTP_X_INERTIA_PARTIAL_DATA' => 'shell']);
    $partial = json_decode($body, true);
    check($status === 200 && array_key_exists('shell', $partial['props'] ?? []), 'a partial reload of /@acme for the shell answers it');
    check(RecordingShell::$builtIn === [$workspace->id] && Tey\Kit\Features\Workspaces\Workspaces::current() === null, 'and builds it inside the workspace too, with none current after');
    check(array_column($owner['props']['actions'], 'key') === ['booking', 'mail', 'where'] && $owner['props']['actions'][0]['priority'] === 'primary' && $owner['props']['actions'][2]['label'] === 'In '.$workspace->name, 'Registry::dashboardActions() reaches the page as its header actions, in order, built inside the workspace');
    check((function (): bool {
        try {
            (new Registry)->dashboardActions(fn () => [])->dashboardActions(fn () => []);
        } catch (RuntimeException) {
            return true;
        }

        return false;
    })(), 'dashboard actions register once: a second registration is refused');
    check(! array_key_exists('welcome', $owner['props']) && $owner['props']['aside'] === 'narrow', 'the dashboard has no welcome prop (removed in 0.17), and the aside is narrow by default');
    $widgets = array_column($owner['props']['widgets'], null, 'key');
    check(array_keys($widgets) === ['app.queue', 'kit.you', 'kit.activity', 'kit.people', 'app.broken', 'app.admin', 'app.sideways', 'app.oddkind', 'app.tall', 'app.stretchy', 'app.ownheight', 'app.cases', 'app.case-stats', 'app.legacy-cases', 'app.limbo', 'kit.setup'], 'the owner sees every widget, in order, the setup card last');
    check($widgets['app.queue']['rows'] === ['one', 'two'] && $widgets['app.queue']['region'] === 'main' && $widgets['app.queue']['state'] === 'ready', 'an app widget carries its frame and its own typed props, in main by default');
    check($widgets['app.queue']['span'] === ['md' => 6, 'lg' => 12], 'a widget that still overrides the deprecated span() keeps compiling and sends it');
    check(array_map(fn (string $key) => $widgets[$key]['region'], ['kit.activity', 'kit.you', 'kit.people']) === ['main', 'aside', 'aside'], 'Recent activity is in main; You and People are in aside');
    check($widgets['app.queue']['kind'] === 'status' && array_map(fn (string $key) => $widgets[$key]['kind'], ['kit.activity', 'kit.you', 'kit.people']) === ['feed', 'status', 'status'], 'kind defaults to status; Recent activity is the feed, You and People are status');
    check($widgets['app.oddkind']['state'] === 'error' && $widgets['app.oddkind']['component'] === 'error', 'a widget of no known kind becomes an error card (fail closed)');
    check($widgets['app.tall']['loadingHeight'] === '.5rem' && $widgets['app.tall']['state'] === 'ready', 'a widget\'s declared loading height is sent in its frame');
    check($widgets['app.queue']['headless'] === false && $widgets['kit.you']['headless'] === true && $widgets['app.ownheight']['headless'] === true, 'a card has its title bar unless it declares headless(): You does, and so can an app widget that opens with a Composer');
    check($widgets['app.queue']['lead'] === false && $widgets['kit.activity']['lead'] === false && $widgets['kit.you']['lead'] === false && $widgets['app.ownheight']['lead'] === true, 'lead() is false by default and reaches the frame as `lead`, true where a widget leads on a phone');
    check(array_key_exists('loadingHeight', $widgets['app.queue']) && $widgets['app.queue']['loadingHeight'] === null, 'a widget that does not opt in sends a null loading height');
    check($widgets['app.ownheight']['state'] === 'ready' && $widgets['app.ownheight']['loadingHeight'] === null && OwnHeightWidget::$asked === 0, 'a host widget with its own loadingHeight() that does not implement DeclaresLoadingHeight is never asked for it and sends null, not its unvalidated value');
    check(! (new ReflectionClass(Widget::class))->hasMethod('loadingHeight'), 'the Widget base class declares no loadingHeight(), so a host widget\'s own method of that name still loads');

    // The see-all descriptor (docs/see-all.md): what it serializes to, and how a widget's frame carries it.
    $seeAll = Tey\Kit\Features\Core\Data\SeeAll::to('All cases', '/@acme/cases');
    check($seeAll->toArray() === ['label' => 'All cases', 'url' => '/@acme/cases', 'count' => null, 'placement' => 'footer', 'linkTitle' => true] && json_encode($seeAll) === '{"label":"All cases","url":"\\/@acme\\/cases","count":null,"placement":"footer","linkTitle":true}', 'SeeAll::to() serializes to label, url, a null count and the footer placement');
    check($seeAll->withCount(42)->inHeader()->toArray() === ['label' => 'All cases', 'url' => '/@acme/cases', 'count' => 42, 'placement' => 'header', 'linkTitle' => true] && $seeAll->placement === 'footer' && $seeAll->count === null && $seeAll->withCount(0)->count === 0, 'withCount() and inHeader() return a new descriptor (a count of zero is kept) and leave the original as it was');
    check($seeAll->withoutTitleLink()->withCount(3)->inHeader()->toArray() === ['label' => 'All cases', 'url' => '/@acme/cases', 'count' => 3, 'placement' => 'header', 'linkTitle' => false] && $seeAll->linkTitle, 'withoutTitleLink() opts the card\'s title out of linking (sent as linkTitle false, kept through withCount() and inHeader()); the title links by default');
    $refused = [];
    foreach ([fn () => Tey\Kit\Features\Core\Data\SeeAll::to(' ', '/@acme/cases'), fn () => Tey\Kit\Features\Core\Data\SeeAll::to('All cases', ''), fn () => Tey\Kit\Features\Core\Data\SeeAll::to('All cases', '/@acme/cases', -1), fn () => new Tey\Kit\Features\Core\Data\SeeAll('All cases', '/@acme/cases', null, 'aside')] as $make) {
        try {
            $make();
        } catch (InvalidArgumentException $exception) {
            $refused[] = $exception->getMessage();
        }
    }
    check($refused === array_fill(0, 4, 'see_all_invalid'), 'a blank label, a blank url, a negative count and an unknown placement are refused (fail closed)');
    $legacy = fn (string $label, string $method = 'get', array $more = []) => Tey\Kit\Features\Core\Data\SeeAll::fromAction(new Tey\Kit\Features\Core\Data\Action($label, '/@acme/cases', $method, ...$more))?->toArray();
    check(array_map($legacy, ['View all cases', 'See all results', 'show all  open cases', 'All notes']) === [['label' => 'All cases', 'url' => '/@acme/cases', 'count' => null, 'placement' => 'footer', 'linkTitle' => true], ['label' => 'All results', 'url' => '/@acme/cases', 'count' => null, 'placement' => 'footer', 'linkTitle' => true], ['label' => 'All open cases', 'url' => '/@acme/cases', 'count' => null, 'placement' => 'footer', 'linkTitle' => true], ['label' => 'All notes', 'url' => '/@acme/cases', 'count' => null, 'placement' => 'footer', 'linkTitle' => true]], 'the deprecated alias: a "View all", "See all", "Show all" or "All" header link maps onto the descriptor as "All <noun>" in the footer');
    check([$legacy('Manage people'), $legacy('Allocate cases'), $legacy('View all'), $legacy('All cases', 'post'), $legacy('All cases', 'get', ['disabled' => true]), $legacy('All cases', 'get', ['confirm' => ['description' => 'Sure?', 'label' => 'Go']]), $legacy('All cases', 'get', ['menu' => true]), $legacy('View all cases', 'get', ['intent' => 'dialog']), $legacy('All cases', 'get', ['intent' => 'document']), $legacy('All cases', 'get', ['newTab' => true])] === array_fill(0, 10, null), 'anything else stays an action: another label, a bare "View all", a POST, a disabled, confirmed or menu action, a dialog or document intent, a new tab');
    // The CollectionSection descriptor (docs/collection-section.md).
    $collection = new Tey\Kit\Features\Core\Data\CollectionSectionData('Open cases', segments: [new Tey\Kit\Features\Core\Data\CollectionSegment('all', 'All', '/@acme/cases', true, 12), new Tey\Kit\Features\Core\Data\CollectionSegment('new', 'New', '/@acme/cases?segment=new')], sortBy: new Tey\Kit\Features\Core\Data\CollectionSortData([['key' => 'due', 'label' => 'Due soonest']], 'due', '/@acme'), seeAll: Tey\Kit\Features\Core\Data\SeeAll::to('All open cases', '/@acme/cases?status=open'), maxHeight: '18rem');
    check($collection->toArray() === ['title' => 'Open cases', 'description' => null, 'state' => 'ready', 'empty' => null, 'error' => null, 'actions' => [], 'segments' => [['key' => 'all', 'label' => 'All', 'url' => '/@acme/cases', 'current' => true, 'count' => 12], ['key' => 'new', 'label' => 'New', 'url' => '/@acme/cases?segment=new', 'current' => false, 'count' => null]], 'sortBy' => ['options' => [['key' => 'due', 'label' => 'Due soonest']], 'current' => 'due', 'url' => '/@acme', 'method' => 'get', 'reload' => [], 'label' => 'Sort by', 'token' => null], 'seeAll' => ['label' => 'All open cases', 'url' => '/@acme/cases?status=open', 'count' => null, 'placement' => 'footer', 'linkTitle' => true], 'maxHeight' => '18rem'], 'CollectionSectionData serializes its title, state, segments (one current, counts kept or null), sort menu (a GET by default), see-all and max height');
    $refused = [];
    foreach ([fn () => new Tey\Kit\Features\Core\Data\CollectionSectionData(' '), fn () => new Tey\Kit\Features\Core\Data\CollectionSectionData('Cases', state: 'loading'), fn () => new Tey\Kit\Features\Core\Data\CollectionSectionData('Cases', segments: [new Tey\Kit\Features\Core\Data\CollectionSegment('a', 'A', '/a', true), new Tey\Kit\Features\Core\Data\CollectionSegment('b', 'B', '/b', true)]), fn () => new Tey\Kit\Features\Core\Data\CollectionSectionData('Cases', maxHeight: 'calc(100vh)'), fn () => new Tey\Kit\Features\Core\Data\CollectionSectionData('Cases', maxHeight: '50%')] as $make) {
        try {
            $make();
        } catch (InvalidArgumentException $exception) {
            $refused[] = $exception->getMessage();
        }
    }
    check($refused === array_fill(0, 5, 'collection_section_invalid'), 'a blank title, an unknown state, two current segments and a max height that is not a px, rem or em length are refused (fail closed)');
    check(array_key_exists('seeAll', $widgets['app.queue']) && $widgets['app.queue']['seeAll'] === null && $widgets['app.queue']['actions'] === [], 'a widget with no see-all sends a null seeAll and no extra action');
    check($widgets['app.cases']['seeAll'] === ['label' => 'All cases', 'url' => '/@acme/cases', 'count' => null, 'placement' => 'footer', 'linkTitle' => true], 'a list widget\'s seeAll() is in its frame, in the footer');
    check(array_map(fn (array $action) => [$action['label'], $action['url'], $action['method'], $action['key']], $widgets['app.cases']['actions']) === [['All cases', '/@acme/cases', 'get', 'see-all']], 'and is also sent as a GET header action (key see-all), so a WidgetCard copied before the descriptor still draws it');
    check($widgets['app.case-stats']['seeAll'] === ['label' => 'All cases', 'url' => '/@acme/cases', 'count' => 42, 'placement' => 'header', 'linkTitle' => true] && array_column($widgets['app.case-stats']['actions'], 'key') === ['export', 'see-all'], 'a stat card\'s see-all is in the header with its count, after its own actions');
    check($widgets['app.legacy-cases']['seeAll'] === ['label' => 'All cases', 'url' => '/@acme/cases', 'count' => null, 'placement' => 'footer', 'linkTitle' => true] && array_column($widgets['app.legacy-cases']['actions'], 'key') === ['new', 'cases'], 'a widget\'s "View all cases" header action maps onto its see-all as "All cases", and stays an action (no second one is added) for an older WidgetCard');
    check($widgets['app.stretchy']['state'] === 'error' && $widgets['app.stretchy']['component'] === 'error', 'a loading height that is not a px, rem or em length becomes an error card (fail closed)');
    check($widgets['app.limbo']['state'] === 'error' && $widgets['app.limbo']['component'] === 'error' && $widgets['app.limbo']['title'] === 'Limbo', 'a widget whose state is not ready, empty or error becomes an error card (fail closed): the frame\'s state is always one CollectionSectionData takes');
    check($widgets['app.sideways']['state'] === 'error' && $widgets['app.sideways']['component'] === 'error' && $widgets['app.sideways']['region'] === 'main', 'a widget naming neither main nor aside becomes an error card (fail closed)');
    check($widgets['app.broken']['state'] === 'error' && $widgets['app.broken']['component'] === 'error' && $widgets['app.broken']['error']['message'] === "This couldn't load." && ! array_key_exists('rows', $widgets['app.broken']), 'a widget that throws becomes an error card with none of its props');
    check(! str_contains(json_encode($owner), 'secret detail'), 'the failure\'s message never reaches the page');
    $logged = $app['log']->driver()->getLogger()->getHandlers()[0]->getRecords();
    $failure = array_values(array_filter($logged, fn ($record) => $record->message === 'Dashboard widget failed'))[0] ?? null;
    check($failure !== null && $failure->context['widget'] === 'app.broken' && $failure->context['exception_class'] === RuntimeException::class && ! str_contains(json_encode($failure->context), 'secret detail'), 'the failure is logged by class and trace frames, without its message');
    check($widgets['kit.you']['person']['name'] === 'Owner' && $widgets['kit.you']['person']['role'] === 'Owner' && $widgets['kit.you']['person']['workspace'] === 'Acme', 'the You card names the viewer, their role and the workspace');
    check($widgets['kit.you']['title'] === 'You' && $widgets['kit.you']['person']['timezone'] === 'UTC', 'the You card keeps "You" as its name and sends the viewer\'s timezone (UTC with none saved)');
    check(array_map(fn (array $action) => [$action['label'], $action['url'], $action['key']], $widgets['kit.you']['actions']) === [['Edit', '/me/profile', 'profile']], 'the You card\'s one action is Edit, to the viewer\'s profile');
    [, $zoned] = $page('owner', cookies: ['tz' => 'Europe/Amsterdam']);
    check(array_column($zoned['props']['widgets'], null, 'key')['kit.you']['person']['timezone'] === 'Europe/Amsterdam', 'the You card shows the zone the browser reports');
    [, $forged] = $page('owner', cookies: ['tz' => '<script>']);
    check(array_column($forged['props']['widgets'], null, 'key')['kit.you']['person']['timezone'] === 'Europe/Amsterdam', 'a zone that is not a real one never reaches the You card: the saved zone shows');
    $activity = $widgets['kit.activity']['items'];
    check(array_map(fn (array $entry) => $entry['headline'], $activity) === [['html' => '<strong>Admin</strong> · Settings updated'], ['html' => '<strong>Owner</strong> · Membership invited']], 'activity lists this workspace\'s events, newest first, with who did them, as ActivityStream entries');
    check($activity[0]['kind'] === 'activity' && is_string($activity[0]['occurredAt']) && $activity[0]['timestamp'] === null && $activity[0]['meta'] === [] && $activity[0]['children'] === [], 'each is a plain activity entry the stream formats in the viewer\'s zone');
    check(! str_contains(json_encode($widgets['kit.activity']), 'secret@example.test'), 'activity never shows an event\'s details');

    // ActivityEntryData, the shape hosts map into: one headline kind, kit tones, {label, value} meta, and groups that say when they were cut short.
    $group = Tey\Kit\Features\Core\Data\ActivityEntryData::group('g1', ['text' => '3 invoices sent'], [Tey\Kit\Features\Core\Data\ActivityEntryData::text('i1', 'Invoice 1 sent', meta: [['label' => 'Amount', 'value' => '£10']])], count: 3, day: ['date' => '2026-10-29', 'label' => 'Today'])->toArray();
    check($group['kind'] === 'group' && $group['count'] === 3 && $group['truncated'] === true && $group['children'][0]['headline'] === ['text' => 'Invoice 1 sent'] && $group['children'][0]['meta'] === [['label' => 'Amount', 'value' => '£10']] && $group['day'] === ['date' => '2026-10-29', 'label' => 'Today'], 'a group serializes its children, its full count and that it was truncated');
    check(Tey\Kit\Features\Core\Data\ActivityEntryData::group('g2', ['text' => 'two'], [Tey\Kit\Features\Core\Data\ActivityEntryData::text('a', 'a'), Tey\Kit\Features\Core\Data\ActivityEntryData::text('b', 'b')])->truncated === false, 'a group holding every child is not truncated');
    foreach ([
        'both headline kinds' => fn () => new Tey\Kit\Features\Core\Data\ActivityEntryData('x', 'activity', ['text' => 'a', 'html' => 'b']),
        'no headline' => fn () => new Tey\Kit\Features\Core\Data\ActivityEntryData('x', 'activity', []),
        'meta as bare strings' => fn () => Tey\Kit\Features\Core\Data\ActivityEntryData::text('x', 'a', meta: ['£10']),
        'an unknown kind' => fn () => new Tey\Kit\Features\Core\Data\ActivityEntryData('x', 'story', ['text' => 'a']),
    ] as $case => $make) {
        try {
            $make();
            check(false, 'an activity entry with '.$case.' is refused');
        } catch (InvalidArgumentException) {
            check(true, 'an activity entry with '.$case.' is refused');
        }
    }
    $open = Tey\Kit\Features\Core\Data\ActivityEntryData::text('x', 'Invoice paid', intent: 'paid')->toArray();
    check($open['intent'] === 'paid', 'a host\'s own intent is accepted as sent (the stream shows it as neutral), not refused');
    $bare = (new Tey\Kit\Features\Core\Data\ActivityEntryData('x', 'activity', null, '2026-10-29T09:00:00Z', meta: [['label' => 'By', 'value' => 'Ada']]))->toArray();
    check($bare['headline'] === null && $bare['meta'] === [['label' => 'By', 'value' => 'Ada']], 'a null headline is accepted: a row of its time and meta');
    $effective = Tey\Kit\Features\Core\Data\ActivityEntryData::text('x', 'Rate changed', occurredAt: '2026-10-29T09:00:00Z', timestamp: '29 Oct, 9:00', effectiveOn: '2026-11-01', effectiveOnLabel: '1 Nov')->toArray();
    check($effective['effectiveOn'] === '2026-11-01' && $effective['effectiveOnLabel'] === '1 Nov', 'effectiveOn and its label serialize');
    $actor = DB::table('users')->where('name', 'Admin')->value('id');
    DB::table('users')->where('id', $actor)->update(['name' => '<img src=x onerror=alert(1)>']);
    [, $renamed] = $page('owner');
    $escaped = json_encode(array_column($renamed['props']['widgets'], null, 'key')['kit.activity']['items'][0]['headline']);
    DB::table('users')->where('id', $actor)->update(['name' => 'Admin']);
    check(str_contains($escaped, '&lt;img src=x onerror=alert(1)&gt;') && ! str_contains($escaped, '<img'), 'the activity widget escapes the actor\'s name in its trusted html');
    check($widgets['kit.people']['list'] === 'dashboard_people' && array_key_exists('dashboard_people', $owner['props']) === false && in_array('dashboard_people', $owner['deferredProps']['lists'] ?? [], true), 'the people list is a deferred prop, not loaded with the page');
    check(array_column($widgets['kit.people']['actions'], 'key') === ['people'], 'someone who manages people gets the card\'s Manage people action');

    // One setup banner: the workspace's steps (for managers) and the viewer's own, counted together; You draws no checklist of its own any more.
    $banner = $widgets['kit.setup']['banner'];
    check($widgets['kit.setup']['kind'] === 'setup' && $widgets['kit.setup']['headless'] === true && ! array_key_exists('checklist', $widgets['kit.setup']), 'the setup widget is a headless setup kind carrying a banner, not a checklist card');
    check($banner['mode'] === 'progress' && $banner['done'] === 0 && $banner['total'] === 2 && $banner['next'] === 'Workspace branding' && $banner['continue_url'] === '/welcome' && $banner['alert'] === null && $banner['dismiss_url'] === '/setup/banner', 'a manager\'s banner counts the workspace step and their own, the open workspace step next, and continues in the welcome flow');
    $owner_id = (int) $people['owner']->id;
    Onboarding::context($owner_id, $workspace->id);
    Onboarding::skip($owner_id, 'branding');
    [, $skipped] = $page('owner');
    $skippedBanner = array_column($skipped['props']['widgets'], null, 'key')['kit.setup']['banner'];
    check($skippedBanner['next'] === 'Your profile' && $skippedBanner['done'] === 0, 'open workspace steps come first, then the person\'s own, then the skipped workspace steps');
    DB::table('user_state')->where('user_id', $owner_id)->where('key', 'like', 'onboarding.skipped.%')->delete();
    $aside = array_values(array_filter($owner['props']['widgets'], fn (array $widget) => $widget['region'] === 'aside'));
    check(end($aside)['key'] === 'kit.setup', 'the setup frame is still last among the frames');
    [, $admin] = $page('admin');
    check(array_column($admin['props']['widgets'], null, 'key')['kit.setup']['banner']['total'] === 2, 'an admin, who manages the workspace settings, counts the workspace step too');
    // The app's own workspace setup (Registry::workspaceSetupUsing): its steps replace the welcome flow's workspace ones, and a manager continues in its flow.
    $registry = app(Tey\Kit\Features\Core\Registry::class);
    $registry->workspaceSetupUsing(fn (Tey\Kit\Features\Core\Principal $principal, int $id): array => [
        new Tey\Kit\Features\Core\Data\ChecklistItem('company', 'Company details', 'done'),
        new Tey\Kit\Features\Core\Data\ChecklistItem('prices', 'Price list', 'pending', action: new Tey\Kit\Features\Core\Data\ChecklistAction('Set up', '/setup/prices', 'prices')),
    ], fn (int $id): string => '/setup/start?w='.$id);
    [, $appSetup] = $page('owner');
    $appBanner = array_column($appSetup['props']['widgets'], null, 'key')['kit.setup']['banner'];
    check($appBanner['total'] === 3 && $appBanner['done'] === 1 && $appBanner['next'] === 'Price list' && $appBanner['continue_url'] === '/setup/start?w='.$workspace->id, 'an app\'s own workspace steps replace the welcome flow\'s: counted with the person\'s, its open step next, Continue setup in its own flow');
    [, $memberApp] = $page('member');
    $memberAppBanner = array_column($memberApp['props']['widgets'], null, 'key')['kit.setup']['banner'] ?? null;
    check(($memberAppBanner['total'] ?? null) === 1 && $memberAppBanner['continue_url'] === '/welcome/profile', 'a member still sees only their own steps, continuing at their first one');
    (fn () => $this->workspaceSetup = null)->call($registry);
    SetupFlags::$workspace = true;
    [, $done] = $page('owner');
    $doneBanner = array_column($done['props']['widgets'], null, 'key')['kit.setup']['banner'];
    check($doneBanner['total'] === 1 && $doneBanner['next'] === 'Your profile', 'once every workspace step is done that scope drops out (Onboarding::checklist), and the person\'s own is next');
    SetupFlags::$person = true;
    [, $done] = $page('owner');
    check(! isset(array_column($done['props']['widgets'], null, 'key')['kit.setup']), 'the banner disappears once every step is done');
    SetupFlags::$person = SetupFlags::$workspace = false;
    // Dismiss: stored per person and workspace with the rows failing then, and the banner is gone for that person only.
    $app['router']->aliasMiddleware('throttle', Illuminate\Routing\Middleware\ThrottleRequests::class);
    $failingRow = false;
    $registry->setupRow('Banner', 'banner.probe', function () use (&$failingRow) { return Tey\Kit\Features\Settings\Setup\SetupRow::of('Probe', $failingRow ? 'failing' : 'ok', 'Synthetic row.', 'Fix the probe.', Tey\Kit\Features\Settings\Setup\SetupRow::link('Fix', 'settings/probe')); }, 'workspace');
    $registry->setupRow('Banner', 'banner.old', fn () => Tey\Kit\Features\Settings\Setup\SetupRow::of('Old', 'failing', 'Already failing.'), 'workspace');
    // A manager who never dismissed sees progress, even with a row failing: only a dismiss makes failing rows matter.
    [, $neverDismissed] = $page('owner');
    check((array_column($neverDismissed['props']['widgets'], null, 'key')['kit.setup']['banner']['mode'] ?? null) === 'progress', 'a never-dismissed manager with a failing row sees progress, not an alert');
    [$status] = $request('owner', 'DELETE', '/setup/banner');
    $dismissed = DB::table('user_state')->where(['user_id' => $owner_id, 'workspace_id' => $workspace->id, 'key' => 'setup.banner.dismissed'])->value('value');
    check($status === 303 && json_decode((string) $dismissed, true) === ['banner.old'], 'Dismiss stores the keys of the workspace rows failing at that moment, for this person in this workspace');
    [, $after] = $page('owner');
    [, $adminAfter] = $page('admin');
    check(! isset(array_column($after['props']['widgets'], null, 'key')['kit.setup']) && isset(array_column($adminAfter['props']['widgets'], null, 'key')['kit.setup']), 'a dismissed banner is hidden for that person, and still shown to another');
    // A row that starts failing after the dismiss brings it back as an alert, to managers only, with its own Dismiss.
    $failingRow = true;
    [, $alerted] = $page('owner');
    $alert = array_column($alerted['props']['widgets'], null, 'key')['kit.setup']['banner'] ?? null;
    check(($alert['mode'] ?? null) === 'alert' && $alert['alert']['label'] === 'Probe' && $alert['alert']['detail'] === 'Fix the probe.' && $alert['alert']['url'] === '/settings/probe', 'a newly failing row brings the banner back as an alert naming it, with its fix and link');
    // With the welcome route group off there is no banner at all, not even that alert.
    $config->set('kit.routes.session-ui.welcome', false);
    [, $welcomeOff] = $page('owner');
    $config->set('kit.routes.session-ui.welcome', true);
    check(! isset(array_column($welcomeOff['props']['widgets'], null, 'key')['kit.setup']), 'with the welcome route group off a pending alert does not show either');
    $request('member', 'DELETE', '/setup/banner');
    [, $memberAlert] = $page('member');
    check(! isset(array_column($memberAlert['props']['widgets'], null, 'key')['kit.setup']), 'a member who dismissed it never gets the alert: failing rows are for managers');
    $request('owner', 'DELETE', '/setup/banner');
    [, $again] = $page('owner');
    check(! isset(array_column($again['props']['widgets'], null, 'key')['kit.setup']), 'Dismiss on the alert sets that row aside too');
    $failingRow = false;
    DB::table('user_state')->where('key', 'setup.banner.dismissed')->delete();
    // Settings blockers (Registry::fix, docs/settings-blockers.md): one definition on the setup rows, shown where work needs it, with an inline fix.
    $refusedFix = function (callable $register): bool {
        try {
            $register();
        } catch (RuntimeException) {
            return true;
        }

        return false;
    };
    check($refusedFix(fn () => (new Registry)->fix('nope', 'Add', null, null, 'settings.write')), 'a fix needs a registered setup row');
    check($refusedFix(fn () => (new Registry)->setupRow('G', 'a', fn () => null)->fix('a', 'Add', null, null, 'settings.write', 'nag')), 'an unknown fix level is refused');
    check($refusedFix(fn () => (new Registry)->setupRow('G', 'a', fn () => null)->fix('a', 'Add', null, null, 'settings.write')->fix('a', 'Add', null, null, 'settings.write')), 'a fix registered twice is refused');
    $blockState = 'failing';
    $propsBuilt = 0;
    $registry->setupRow('Mail', 'blocker.key', function () use (&$blockState) { return Tey\Kit\Features\Settings\Setup\SetupRow::of('Sending key', $blockState, 'No sending key.', 'Mail stops until a key is added.', Tey\Kit\Features\Settings\Setup\SetupRow::link('Open settings', 'settings/email')); }, 'workspace')
        ->fix('blocker.key', 'Add a key', 'Settings/Email/Key/Page', function ($w) use (&$propsBuilt): array { $propsBuilt++; return ['action' => '/settings/email', 'workspace' => (string) $w->name]; }, 'settings.write');
    $registry->setupRow('Branding', 'suggest.logo', fn () => Tey\Kit\Features\Settings\Setup\SetupRow::of('Logo', 'failing', 'No logo.', 'Add a logo so invoices carry your brand.'), 'workspace')
        ->fix('suggest.logo', 'Add a logo', null, null, 'settings.write', 'suggestion');
    $registry->setupRow('Mail', 'blocker.linkonly', fn () => Tey\Kit\Features\Settings\Setup\SetupRow::of('Domain', 'failing', 'Unverified.'), 'workspace')->fix('blocker.linkonly', 'Verify', null, null, 'settings.write');
    check($propsBuilt === 0, 'a fix\'s props are never built at registration');
    $in = fn (callable $call) => $workspace->execute($call);
    $ownerP = new Principal($owner_id);
    $memberP = new Principal((int) $people['member']->id);
    $blocks = $in(fn () => Tey\Kit\Features\Settings\Integrations\SessionUi\Blockers::for(['blocker.key', 'suggest.logo', 'banner.probe'], $ownerP));
    check(array_keys($blocks) === ['blocker.key'] && $blocks['blocker.key']->level === 'blocker' && $blocks['blocker.key']->state === 'failing' && $blocks['blocker.key']->detail === 'Mail stops until a key is added.' && $blocks['blocker.key']->dismissible === false, 'Blockers::for returns only blocker-level rows not ok, keyed by key');
    check($blocks['blocker.key']->fix?->label === 'Add a key' && $blocks['blocker.key']->fix->url === '/settings/fix/blocker.key' && $blocks['blocker.key']->link?->url === '/settings/email' && $blocks['blocker.key']->who === null, 'an owner gets the verb opening the fix modal and the settings link, no who line');
    $memberBlocks = $in(fn () => Tey\Kit\Features\Settings\Integrations\SessionUi\Blockers::for(['blocker.key'], $memberP));
    check($memberBlocks['blocker.key']->fix === null && $memberBlocks['blocker.key']->link === null && $memberBlocks['blocker.key']->who === 'An owner or admin can set this up in Settings → Mail.', 'without the ability there is no fix, only the who line');
    $registry->setupRow('Mail', 'blocker.linked', fn () => Tey\Kit\Features\Settings\Setup\SetupRow::of('Reply-to', 'missing', 'No reply-to.', 'Replies go nowhere.', Tey\Kit\Features\Settings\Setup\SetupRow::link('Open settings', 'settings/email')), 'workspace')->fix('blocker.linked', 'Set a reply-to address', null, null, 'settings.write');
    $linked = $in(fn () => Tey\Kit\Features\Settings\Integrations\SessionUi\Blockers::for(['blocker.linked'], $ownerP))['blocker.linked'] ?? null;
    check($linked?->fix?->label === 'Set a reply-to address' && $linked->fix->url === '/settings/email' && $linked->link === null, 'a link-only fix is the link, with no second Open settings to the same page');
    foreach (['info', 'na'] as $quiet) {
        $blockState = $quiet;
        check($in(fn () => Tey\Kit\Features\Settings\Integrations\SessionUi\Blockers::for(['blocker.key'], $ownerP)) === [], "a row in state {$quiet} is never a blocker");
    }
    $registry->setupRow('Schedule', 'suggest.info', function () use (&$infoState) { return Tey\Kit\Features\Settings\Setup\SetupRow::of('Work days', $infoState, 'Assumed Mon–Fri until you confirm.'); }, 'workspace')->fix('suggest.info', 'Confirm', null, null, 'settings.write', 'suggestion');
    $infoState = 'info';
    check(array_keys($in(fn () => Tey\Kit\Features\Settings\Integrations\SessionUi\Suggestions::for(['suggest.info'], $ownerP))) === ['suggest.info'], 'an info row is still a suggestion');
    $infoState = 'na';
    check($in(fn () => Tey\Kit\Features\Settings\Integrations\SessionUi\Suggestions::for(['suggest.info'], $ownerP)) === [], 'an na row is never a suggestion');
    $blockState = 'ok';
    check($in(fn () => Tey\Kit\Features\Settings\Integrations\SessionUi\Blockers::for(['blocker.key'], $ownerP)) === [], 'a blocker whose row is ok is gone');
    $blockState = 'failing';
    $sugg = $in(fn () => Tey\Kit\Features\Settings\Integrations\SessionUi\Suggestions::for(['blocker.key', 'suggest.logo'], $ownerP));
    check(array_keys($sugg) === ['suggest.logo'] && $sugg['suggest.logo']->level === 'suggestion' && $sugg['suggest.logo']->dismissible === true && $sugg['suggest.logo']->fix === null, 'Suggestions::for returns only suggestion-level rows not ok, dismissible; a link-only fix with no link has no verb');
    // The fix route: 404 unknown or fixless, 403 refused, else the form in a modal with its props and where to return.
    [$unknown] = $request('owner', 'GET', '/settings/fix/no.such');
    [$fixless] = $request('owner', 'GET', '/settings/fix/blocker.linkonly');
    [$refusedStatus] = $request('member', 'GET', '/settings/fix/blocker.key');
    check($unknown === 404 && $fixless === 404 && $refusedStatus === 403 && $propsBuilt === 0, 'the fix route is 404 for an unknown key or a row without a form fix, 403 when the ability is refused, and builds no props then');
    [$okStatus, $body] = $request('owner', 'GET', '/settings/fix/blocker.key?return=/notes', headers: ['HTTP_X_INERTIAUI_MODAL' => 'm1']);
    $modal = json_decode($body, true);
    check($okStatus === 200 && ($modal['component'] ?? null) === 'Settings/Email/Key/Page' && $modal['props']['action'] === '/settings/email' && $modal['props']['workspace'] === 'Acme' && $modal['props']['return'] === '/notes' && $propsBuilt === 1, 'the fix route renders the partial in a modal with its props (built in the workspace), action and the return page');
    [, $foreignBody] = $request('owner', 'GET', '/settings/fix/blocker.key?return=https://evil.test/x', headers: ['HTTP_X_INERTIAUI_MODAL' => 'm2']);
    check((json_decode($foreignBody, true)['props']['return'] ?? null) === '/settings/setup', 'a foreign return falls back to Settings → Setup');
    $registry->setupRow('Mail', 'blocker.bare', fn () => Tey\Kit\Features\Settings\Setup\SetupRow::of('Bare', 'failing', 'Bare.'), 'workspace')->fix('blocker.bare', 'Set it', 'Workspace/Bare', null, 'settings.write');
    [$bareStatus, $bareBody] = $request('owner', 'GET', '/settings/fix/blocker.bare?return=/notes', headers: ['HTTP_X_INERTIAUI_MODAL' => 'm3']);
    $bare = json_decode($bareBody, true)['props'] ?? [];
    check($bareStatus === 200 && $bare['action'] === null && $bare['return'] === '/notes' && $bare['title'] === 'Set it', 'a form fix with no props renders with only its title, action and return');
    $registry->setupRow('Mail', 'blocker.vm', fn () => Tey\Kit\Features\Settings\Setup\SetupRow::of('Days', 'failing', 'Days.'), 'workspace')->fix('blocker.vm', 'Confirm your days', 'Workspace/Days/Fix', fn ($w) => new class((string) $w->name) extends Tey\Kit\Features\Settings\ViewModels\SettingFixViewModel {
        public function __construct(private string $workspace) {}

        public function action(): ?string
        {
            return '/settings/days';
        }

        /** @return list<string> */
        public function days(): array
        {
            return [$this->workspace.' Mon'];
        }
    }, 'settings.write');
    [$vmStatus, $vmBody] = $request('owner', 'GET', '/settings/fix/blocker.vm?return=/notes', headers: ['HTTP_X_INERTIAUI_MODAL' => 'm4']);
    $vm = json_decode($vmBody, true)['props'] ?? [];
    check($vmStatus === 200 && array_keys(array_diff_key($vm, $bare)) === ['days'] && array_intersect_key($vm, array_flip(['title', 'action', 'return', 'days'])) === ['title' => 'Confirm your days', 'action' => '/settings/days', 'return' => '/notes', 'days' => ['Acme Mon']], 'a fix whose props are a SettingFixViewModel renders exactly its props, with the kit\'s title and return, and nothing the bare fix lacks but days ('.json_encode($vm).')');
    $ret = fn (array $input) => Tey\Kit\Features\Settings\Integrations\SessionUi\FixReturn::to(Request::create('https://kit.test/settings/email', 'PUT', $input), '/settings/email');
    check($ret(['return' => '/notes?x=1']) === '/notes?x=1' && $ret(['return' => 'https://kit.test/a']) === 'https://kit.test/a' && $ret(['return' => 'https://evil.test/a']) === '/settings/email' && $ret(['return' => '//evil.test']) === '/settings/email' && $ret([]) === '/settings/email', 'FixReturn::to accepts a same-origin return and falls back to the section\'s own redirect otherwise');
    // Dismiss a suggestion: per person, per workspace, per key; a blocker is never dismissed.
    [$dismissStatus] = $request('member', 'DELETE', '/settings/suggestions/suggest.logo');
    $dismissToast = json_encode(Inertia\Inertia::getFlashed($app['request']), JSON_UNESCAPED_UNICODE);
    check(str_contains($dismissToast, 'It stays in Settings → Setup'), 'a dismissed suggestion is confirmed by a toast that says where it still lives ('.$dismissToast.')');
    [$blockerDismiss] = $request('owner', 'DELETE', '/settings/suggestions/blocker.key');
    check($dismissStatus === 303 && $blockerDismiss === 404 && DB::table('user_state')->where(['user_id' => $people['member']->id, 'workspace_id' => $workspace->id, 'key' => 'settings.suggestion.dismissed.suggest.logo'])->exists(), 'Dismiss stores the suggestion per person per workspace per key; a blocker cannot be dismissed');
    check($in(fn () => Tey\Kit\Features\Settings\Integrations\SessionUi\Suggestions::for(['suggest.logo'], $memberP)) === [] && count($in(fn () => Tey\Kit\Features\Settings\Integrations\SessionUi\Suggestions::for(['suggest.logo'], $ownerP))) === 1, 'a dismissed suggestion is gone for that person only');
    // The banner: a blocker row brings the alert with its Fix; a suggestion row never raises it.
    $registry->setupRow('Mail', 'blocker.later', function () use (&$laterState) { return Tey\Kit\Features\Settings\Setup\SetupRow::of('Later', $laterState, 'Later.'); }, 'workspace')->fix('blocker.later', 'Fix later', 'Workspace/Later', fn () => ['action' => '/x'], 'settings.write');
    $registry->setupRow('Branding', 'suggest.later', function () use (&$laterState) { return Tey\Kit\Features\Settings\Setup\SetupRow::of('Suggest later', $laterState, 'Later.'); }, 'workspace')->fix('suggest.later', 'Tweak', null, null, 'settings.write', 'suggestion');
    $laterState = 'ok';
    $request('owner', 'DELETE', '/setup/banner');
    $laterState = 'failing';
    [, $fixAlert] = $page('owner');
    $fixBanner = array_column($fixAlert['props']['widgets'], null, 'key')['kit.setup']['banner'] ?? null;
    check(($fixBanner['alert']['label'] ?? null) === 'Later' && ($fixBanner['alert']['fix']['label'] ?? null) === 'Fix later' && $fixBanner['alert']['fix']['url'] === '/settings/fix/blocker.later', 'a newly failing blocker row\'s alert carries its Fix');
    $request('owner', 'DELETE', '/setup/banner');
    $stored = json_decode((string) DB::table('user_state')->where(['user_id' => $owner_id, 'workspace_id' => $workspace->id, 'key' => 'setup.banner.dismissed'])->value('value'), true);
    check(! in_array('suggest.later', $stored, true) && ! in_array('suggest.logo', $stored, true), 'suggestion rows never count as failing for the banner, so they never raise its alert');
    $laterState = 'ok';
    DB::table('user_state')->where('key', 'like', 'settings.suggestion.%')->orWhere('key', 'setup.banner.dismissed')->delete();
    $blockState = 'ok';
    // The dashboard carries its workspace into the welcome flow its rows open, and a workspace step's skip holds for that workspace alone.
    check($app['session.store']->get(Tey\Kit\Features\SessionUi\Http\WelcomeController::SESSION_WORKSPACE) === $workspace->id, 'the dashboard hands its workspace to the welcome flow its checklist links open');
    Onboarding::context($owner_id, $workspace->id);
    Onboarding::skip($owner_id, 'branding');
    Onboarding::skip($owner_id, 'profile');
    $here = [Onboarding::state($owner_id, 'branding'), Onboarding::state($owner_id, 'profile')];
    Onboarding::context($owner_id, $workspace->id + 1000);
    check($here === ['skipped', 'skipped'] && Onboarding::state($owner_id, 'branding') === 'pending' && Onboarding::state($owner_id, 'profile') === 'skipped', 'a skipped workspace step stays pending in another workspace; a skipped personal step is skipped everywhere');
    DB::table('user_state')->where('user_id', $owner_id)->where('key', 'like', 'onboarding.skipped.%')->delete();
    // Two requests in one process, as a long-lived worker (Octane) runs them, forgetting scoped instances between them. The dashboard sets the welcome steps'
    // person and workspace; the next request reads the workspace without setting its own, and gets none rather than the dashboard's.
    $app['router']->get('/onboarding-probe', fn () => response()->json(['workspace' => Onboarding::workspaceId()]));
    [$status] = $page('owner');
    $dashboardWorkspace = Onboarding::workspaceId();
    $app->forgetScopedInstances();
    $app->instance('request', $probe = Request::create('https://kit.test/onboarding-probe'));
    $probed = json_decode((string) $app['router']->dispatch($probe)->getContent(), true);
    check($status === 200 && $dashboardWorkspace === $workspace->id && $probed === ['workspace' => null], 'the next request in the same worker does not inherit the dashboard\'s onboarding workspace');
    // Fail closed: without session-ui's scoped binding, Onboarding refuses rather than answering about nobody. The binding is restored after.
    $bindings = (new ReflectionProperty($app, 'bindings'))->getValue($app);
    $binding = $bindings[Onboarding::class];
    $app->offsetUnset(Onboarding::class);
    $refused = null;
    try {
        Onboarding::workspaceId();
    } catch (LogicException $e) {
        $refused = $e->getMessage();
    } finally {
        $app->scoped(Onboarding::class, $binding['concrete']);
    }
    check($refused !== null && str_contains($refused, 'scoped binding') && $app->bound(Onboarding::class) && Onboarding::workspaceId() === null, 'without its scoped binding Onboarding refuses (LogicException), and the binding is restored after');
    $config->set('kit.dashboard.aside', 'wide');
    [, $wide] = $page('owner');
    check($wide['props']['aside'] === 'wide', 'kit.dashboard.aside wide reaches the page');
    $config->set('kit.dashboard.aside', 'sideways');
    [, $odd] = $page('owner');
    check($odd['props']['aside'] === 'narrow', 'an unknown kit.dashboard.aside falls back to narrow');
    $config->set('kit.dashboard.aside', 'narrow');

    [, $member] = $page('member');
    $memberBanner = array_column($member['props']['widgets'], null, 'key')['kit.setup']['banner'] ?? null;
    check(($memberBanner['total'] ?? null) === 1 && $memberBanner['next'] === 'Your profile' && $memberBanner['continue_url'] === '/welcome/profile', 'a member\'s banner counts only their own steps and continues at their first open one');
    $memberKeys = array_column($member['props']['widgets'], 'key');
    check(! in_array('kit.activity', $memberKeys, true) && ! in_array('app.admin', $memberKeys, true) && in_array('kit.you', $memberKeys, true), 'a member does not see widgets gated by an ability they lack');
    check(array_column($member['props']['widgets'], null, 'key')['kit.people']['actions'] === [], 'a member gets no Manage people action');
    check($member['props']['widgets'][array_search('kit.you', $memberKeys, true)]['person']['role'] === 'Member', 'the You card shows the member\'s own role');

    [$status] = $page('outsider');
    check($status !== 200, 'someone outside the workspace gets no dashboard');

    [$status, $rows] = $page('owner', ['HTTP_X_INERTIA_PARTIAL_COMPONENT' => 'Workspace/Dashboard/Page', 'HTTP_X_INERTIA_PARTIAL_DATA' => 'dashboard_people']);
    check($status === 200 && array_column($rows['props']['dashboard_people']['data'], 'title') === ['Admin', 'Member', 'Owner'], 'the people list loads the workspace\'s active members by name, and no outsider');

    // Capability gating per widget: with workspace.settings off (the capability behind members.manage), the owner loses the widgets that ability gates, and keeps the rest.
    $config->set('kit.capabilities', ['workspace.settings' => false, 'workspace.dashboard' => true]);
    Feature::flushCache();
    [$status, $gated] = $page('owner');
    $gatedKeys = array_column($gated['props']['widgets'], 'key');
    check($status === 200 && ! in_array('kit.activity', $gatedKeys, true) && ! in_array('app.admin', $gatedKeys, true) && in_array('app.queue', $gatedKeys, true), 'a widget whose capability is off is hidden, even from the owner');
    $config->set('kit.capabilities', ['workspace.settings' => true, 'workspace.dashboard' => true]);
    Feature::flushCache();

    // The MCP read tool is registered as a capability tool, and its operation returns what the viewer may see.
    check(in_array(ReadDashboard::class, $registry->mcpTools(), true), 'the dashboard read tool is registered with the mcp feature');
    $request = Request::create('https://kit.test/mcp');
    $request->setUserResolver(fn () => $people['member']);
    $app->instance('request', $request);
    $call = new ReflectionMethod(ReadDashboard::class, 'call');
    $result = Tey\Kit\Features\Workspaces\Workspaces::run($workspace->id, function () use ($call, $people, $workspace) { return $call->invoke(new ReadDashboard, new Principal((int) $people['member']->id), $workspace->id, []); });
    check($result['workspace']['name'] === 'Acme' && ! in_array('kit.activity', array_column($result['widgets'], 'key'), true) && in_array('kit.people', array_column($result['widgets'], 'key'), true), 'the read tool returns the member\'s own widgets, gated the same way');

    // Over MCP the owner's connection granted dashboard.read alone carries the banner, counting only the person's own steps: no workspace step, no failing row.
    $guard = new ReflectionProperty(Registry::class, 'connectionGuard');
    $kept = $guard->getValue($registry);
    $guard->setValue($registry, function (Principal $principal, object $space, string $ability): void {
        if ($ability !== 'dashboard.read') {
            throw new RuntimeException('connection_denied');
        }
    });
    $request->setUserResolver(fn () => $people['owner']);
    $viaMcp = Tey\Kit\Features\Workspaces\Workspaces::run($workspace->id, function () use ($call, $people, $workspace) { return $call->invoke(new ReadDashboard, new Principal((int) $people['owner']->id, 77), $workspace->id, []); });
    $guard->setValue($registry, $kept);
    $mcpBanner = array_column($viaMcp['widgets'], null, 'key')['kit.setup']['banner'] ?? null;
    check(($mcpBanner['mode'] ?? null) === 'progress' && $mcpBanner['total'] === 1 && $mcpBanner['next'] === 'Your profile' && $mcpBanner['continue_url'] === '/welcome/profile', 'the dashboard read over a connection granted dashboard.read alone carries the banner with only the person\'s own steps');
    // An app with its own dashboard or search turns the kit's tool off by name: it is no longer listed or callable (the server, tools/call and the consent gate all read mcpTools()), and the other stays.
    config(['kit.mcp.tools' => ['workspace_dashboard' => false]]);
    $tools = $registry->mcpTools();
    check(! in_array(ReadDashboard::class, $tools, true) && in_array(Tey\Kit\Search\SearchWorkspace::class, $tools, true), 'kit.mcp.tools turns workspace_dashboard off and leaves workspace_search');
    config(['kit.mcp.tools' => ['workspace_dashboard' => false, 'workspace_search' => false]]);
    check(array_intersect([ReadDashboard::class, Tey\Kit\Search\SearchWorkspace::class], $registry->mcpTools()) === [], 'both can be turned off');
    config(['kit.mcp.tools' => ['workspace_dashboard' => true]]);
    check(in_array(ReadDashboard::class, $registry->mcpTools(), true), 'a tool set to true, or not named, stays on (the default is unchanged)');
    config(['kit.mcp.tools' => []]);

    // Sort by: a widget declares its orders and a default; the viewer's choice is kept per person, workspace and widget, and checked against the declared keys.
    // The host's throttle alias, which the sort endpoint's route names.
    $app['router']->aliasMiddleware('throttle', Illuminate\Routing\Middleware\ThrottleRequests::class);
    $registry->widget('app.sorted', SortedWidget::class, 8)->widget('app.sorted-admin', SortedWidget::class, 9, 'members.manage');
    $put = function (string $who, string $path, array $body) use ($app, $people): array {
        Auth::guard('web')->setUser($people[$who]);
        $app['session.store']->forget('errors');
        $request = Request::create('https://kit.test'.$path, 'PUT', $body, server: ['HTTP_X_INERTIA' => 'true', 'HTTP_ACCEPT' => 'text/html, application/xhtml+xml', 'HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest']);
        $request->setUserResolver(fn () => $people[$who]);
        $app->instance('request', $request);
        try {
            $response = $app['router']->dispatch($request);
        } catch (Throwable $error) {
            $response = $app->make(Illuminate\Contracts\Debug\ExceptionHandler::class)->render($request, $error);
        }
        Feature::flushCache();

        return [$response->getStatusCode(), $response->headers->get('Location'), array_keys($app['session.store']->get('errors')?->getBag('default')->toArray() ?? [])];
    };
    $sorted = fn (array $page, string $key = 'app.sorted') => array_column($page['props']['widgets'], null, 'key')[$key] ?? null;
    $stored = fn (string $who, int $in, string $key = 'app.sorted') => DB::table('user_state')->where(['user_id' => $people[$who]->id, 'workspace_id' => $in, 'key' => Widget::sortStateKey($key)])->value('value');
    [, $fresh] = $page('owner');
    $control = $sorted($fresh)['sortBy'];
    check(array_map(fn (array $o) => [$o['key'], $o['label']], $control['options']) === [['opened', 'Newest'], ['touched', 'Last touched'], ['due', 'Due soonest'], ['30', 'Thirty days']], 'a widget\'s Sort by offers its declared orders in order, and drops a malformed key or an empty label');
    check($control['label'] === 'Sort by' && $control['current'] === 'touched' && $sorted($fresh)['rows'] === ['sorted by touched'], 'before any choice the default order is current, and the query is given it');
    // The owner belongs to one workspace, so its URLs are the short form here.
    check($control['url'] === '/widgets/app.sorted/sort' && $control['method'] === 'put' && $control['reload'] === ['widgets'], 'the control saves to the widget\'s own sort endpoint and reloads the widgets prop (it has no list)');
    check($widgets['app.queue']['sortBy'] === null, 'a widget that declares no orders has no Sort by control');
    SortedWidget::$default = 'archived';
    [, $undeclared] = $page('owner');
    check($sorted($undeclared)['sortBy']['current'] === 'opened' && $sorted($undeclared)['rows'] === ['sorted by opened'], 'a default the widget does not declare falls back to its first order');
    SortedWidget::$default = 'touched';

    [$status, $location] = $put('owner', $control['url'], ['sort' => 'due']);
    check($status === 303 && $location === 'https://kit.test/@acme' && $stored('owner', $workspace->id) === 'due', 'choosing an order saves it for the viewer in this workspace and returns to the dashboard (303)');
    // The reload after a choice names it in the request itself (X-Kit-Sort: the frame's token and the order, as CollectionSection sends it and the PUT's
    // redirect carries it). It builds only that widget, merged into the page's widgets by key, while the viewer still sees the widgets the page was drawn
    // with and the widget shows that order; otherwise every widget is sent. Nothing is kept between requests.
    $token = fn (array $page, string $key = 'app.sorted') => $sorted($page, $key)['sortBy']['token'];
    parse_str($token($fresh), $parts);
    check(array_keys($parts) === ['widget', 'set'] && $parts['widget'] === 'app.sorted' && preg_match('/\A[0-9a-f]{16}\z/', $parts['set']) === 1
        && $token($fresh, 'app.sorted-admin') === http_build_query(['widget' => 'app.sorted-admin', 'set' => $parts['set']]), 'each sortable widget\'s frame carries a token: its key and a digest of the widgets the page was drawn with');
    $reload = fn (?string $tokenOf = null, ?string $sort = null, array $more = []) => ['HTTP_X_INERTIA_PARTIAL_COMPONENT' => 'Workspace/Dashboard/Page', 'HTTP_X_INERTIA_PARTIAL_DATA' => 'widgets', ...($tokenOf === null ? [] : ['HTTP_X_KIT_SORT' => $tokenOf.'&sort='.$sort]), ...$more];
    $all = fn (array $page, int $more = 2) => count($page['props']['widgets']) === count($widgets) + $more && ! in_array('widgets', $page['mergeProps'] ?? [], true);
    $one = fn (array $page, string $key, string $order) => array_column($page['props']['widgets'], 'key') === [$key] && $sorted($page, $key)['sortBy']['current'] === $order
        && ($page['mergeProps'] ?? []) === ['widgets'] && ($page['matchPropsOn'] ?? []) === ['widgets.key'];
    $put('owner', $control['url'], ['sort' => 'opened']);
    [, $merged] = $page('owner', $reload($token($fresh), 'opened'));
    check($one($merged, 'app.sorted', 'opened') && $sorted($merged)['rows'] === ['sorted by opened'], 'the reload after a choice sends only that widget, in its new order, merged into the page\'s widgets by key');
    [, $again] = $page('owner', $reload());
    check($all($again), 'a partial reload of widgets that names no choice (an app\'s older WidgetCard) sends every widget, replacing them');
    // Two tabs, each choosing on a different widget before either reload arrives: each reload carries its own choice, so each gets its own widget.
    $put('owner', $control['url'], ['sort' => 'due']);
    $put('owner', $sorted($fresh, 'app.sorted-admin')['sortBy']['url'], ['sort' => 'opened']);
    [, $tabB] = $page('owner', $reload($token($fresh, 'app.sorted-admin'), 'opened'));
    [, $tabA] = $page('owner', $reload($token($fresh), 'due'));
    check($one($tabB, 'app.sorted-admin', 'opened') && $one($tabA, 'app.sorted', 'due'), 'two tabs\' choices on different widgets each reach their own reload, in either order');
    $put('owner', $sorted($fresh, 'app.sorted-admin')['sortBy']['url'], ['sort' => 'touched']);
    // Another tab's later choice on the same widget: this tab's reload no longer matches what the widget shows, so every widget is sent.
    $put('owner', $control['url'], ['sort' => 'opened']);
    [, $overtaken] = $page('owner', $reload($token($fresh), 'due'));
    check($all($overtaken) && $sorted($overtaken)['sortBy']['current'] === 'opened', 'a reload whose order the widget no longer shows (another tab chose since) sends every widget, with the order saved last');
    $put('owner', $control['url'], ['sort' => 'opened']);
    [, $full] = $page('owner', ['HTTP_X_KIT_SORT' => $token($fresh).'&sort=opened']);
    [, $otherComponent] = $page('owner', $reload($token($fresh), 'opened', ['HTTP_X_INERTIA_PARTIAL_COMPONENT' => 'Workspace/Settings/Page']));
    [, $reset] = $page('owner', $reload($token($fresh), 'opened', ['HTTP_X_INERTIA_RESET' => 'widgets']));
    [, $malformed] = $page('owner', $reload('widget[]=app.sorted&set=x', 'opened'));
    [, $forged] = $page('owner', $reload(http_build_query(['widget' => 'app.sorted', 'set' => '0000000000000000']), 'opened'));
    check($all($full) && $all($otherComponent) && $all($reset) && $all($malformed) && $all($forged), 'a full load, a reload for another component, one that resets widgets, a malformed choice and one drawn with other widgets each send every widget');
    // A widget hidden since the page was drawn: a merge by key could not take its card away, so every widget the viewer still sees is sent, whichever
    // widget the choice was on. The fresh frames carry a new token, and the next choice merges again.
    LimboWidget::$gone = true;
    $put('owner', $control['url'], ['sort' => 'opened']);
    [, $other] = $page('owner', $reload($token($fresh), 'opened'));
    check($all($other, 1) && ! in_array('app.limbo', array_column($other['props']['widgets'], 'key'), true) && $token($other) !== $token($fresh), 'after another widget is hidden, the reload of a choice sends every widget without it, with a new token');
    [, $next] = $page('owner', $reload($token($other), 'opened'));
    check($one($next, 'app.sorted', 'opened'), 'and a choice with the new token merges only its widget again');
    LimboWidget::$gone = false;
    SortedWidget::$gone = true;
    [, $gone] = $page('owner', $reload($token($fresh), 'opened'));
    SortedWidget::$gone = false;
    check($all($gone, 0) && array_intersect(['app.sorted', 'app.sorted-admin'], array_column($gone['props']['widgets'], 'key')) === [], 'a sorted widget hidden before its reload is left out of every widget sent, so its card goes');
    $put('owner', $control['url'], ['sort' => 'due']);
    [, $chosen] = $page('owner');
    check($sorted($chosen)['sortBy']['current'] === 'due' && $sorted($chosen)['rows'] === ['sorted by due'], 'the saved order is current next time, and the query is given it');
    $refusals = [$put('owner', $control['url'], ['sort' => 'Bad Key']), $put('owner', $control['url'], ['sort' => 'priority']), $put('owner', $control['url'], ['sort' => ['due']]), $put('owner', $control['url'], [])];
    check(array_map(fn (array $r) => $r[2], $refusals) === [['sort'], ['sort'], ['sort'], ['sort']] && $stored('owner', $workspace->id) === 'due', 'an order the widget does not declare (malformed, unknown, not a string or missing) is refused as a validation error on `sort`, and the saved choice stands');
    DB::table('user_state')->where(['user_id' => $people['owner']->id, 'workspace_id' => $workspace->id, 'key' => Widget::sortStateKey('app.sorted')])->update(['value' => "priority'; drop table users;--"]);
    [, $forged] = $page('owner');
    check($sorted($forged)['sortBy']['current'] === 'touched' && $sorted($forged)['rows'] === ['sorted by touched'], 'a stored order the widget no longer declares falls back to the default (fail closed): it never reaches the query');
    $put('owner', '/@acme/widgets/app.sorted/sort', ['sort' => 'due']);

    // A numeric-only key is still a declared key, though PHP stores it as an int.
    [$status] = $put('owner', $control['url'], ['sort' => '30']);
    [, $numeric] = $page('owner');
    check($sorted($numeric)['sortBy']['current'] === '30' && $sorted($numeric)['rows'] === ['sorted by 30'], 'a numeric-only order key is offered, saved and given to the query as a string');
    $put('owner', $control['url'], ['sort' => 'due']);
    // A widget with its own list: the control reloads (and resets) that list's prop, and the partial reload returns its first page in the new order.
    $registry->widget('app.members', SortedListWidget::class, 10);
    [, $listed] = $page('owner');
    $members = $sorted($listed, 'app.members')['sortBy'];
    check($members['reload'] === ['dashboard_sorted_members'] && in_array('dashboard_sorted_members', $listed['deferredProps']['lists'] ?? [], true), 'a widget with a list reloads only that list\'s prop, not widgets');
    $partial = fn () => $page('owner', ['HTTP_X_INERTIA_PARTIAL_COMPONENT' => 'Workspace/Dashboard/Page', 'HTTP_X_INERTIA_PARTIAL_DATA' => 'dashboard_sorted_members', 'HTTP_X_INERTIA_RESET' => 'dashboard_sorted_members'])[1]['props']['dashboard_sorted_members']['data'] ?? null;
    $before = $partial();
    $put('owner', $members['url'], ['sort' => 'za']);
    $after = $partial();
    check(array_column($before ?? [], 'title') === ['Admin', 'Member', 'Owner'] && array_column($after ?? [], 'title') === ['Owner', 'Member', 'Admin'], 'after a change the list\'s partial reload returns its first page in the new order, no stale rows');

    // Per person: the member's choice is their own, and neither sees the other's.
    [, $memberFresh] = $page('member');
    check($sorted($memberFresh)['sortBy']['current'] === 'touched', 'another member of the workspace still has the default: a choice is never shared across people');
    [$status] = $put('member', '/@acme/widgets/app.sorted/sort', ['sort' => 'opened']);
    [, $memberChosen] = $page('member');
    [, $ownerAgain] = $page('owner');
    check($status === 303 && $sorted($memberChosen)['sortBy']['current'] === 'opened' && $sorted($ownerAgain)['sortBy']['current'] === 'due', 'each person keeps their own order for the same widget');
    // Per widget: the same class under another key has its own choice.
    [, $admin] = $page('owner');
    check($sorted($admin, 'app.sorted-admin')['sortBy']['current'] === 'touched', 'a choice belongs to one widget key, not to every widget of that class');
    // Gated as the card is, and only for a registered, visible widget.
    [$status] = $put('member', '/@acme/widgets/app.sorted-admin/sort', ['sort' => 'due']);
    check($status === 403 && $stored('member', $workspace->id, 'app.sorted-admin') === null, 'someone the widget\'s ability refuses cannot save an order for it (403), and nothing is stored');
    [$status] = $put('owner', '/@acme/widgets/app.nowhere/sort', ['sort' => 'due']);
    check($status === 404, 'an order for a widget no one registered is a 404');
    [$status] = $put('outsider', '/@acme/widgets/app.sorted/sort', ['sort' => 'opened']);
    check($status !== 303 && $status < 500 && DB::table('user_state')->where('user_id', $people['outsider']->id)->doesntExist(), 'someone outside the workspace cannot save an order there, and nothing is stored');

    // Per workspace: the owner of two workspaces keeps a separate order in each; a choice in one never leaks into the other.
    $other = Workspace::create(['name' => 'Northwind', 'slug' => 'northwind']);
    $other->execute(function () use ($registry, $other): void {
        foreach ($registry->provisioners() as $provision) {
            $provision($other);
        }
    });
    ConciergeModels::membership()::query()->create(['workspace_id' => $other->id, 'user_id' => $people['owner']->id, 'status' => MembershipStatus::Active, 'joined_at' => now()]);
    app(Tey\Concierge\Concierge::class)->context()->run($other, fn () => $people['owner']->assignRole('owner'), [$people['owner']]);
    $sync->run(new Symfony\Component\Console\Input\ArrayInput([]), new Symfony\Component\Console\Output\NullOutput);
    $other->refresh();
    $pageIn = function (string $who, string $slug) use ($app, $people): array {
        Auth::guard('web')->setUser($people[$who]);
        $request = Request::create('https://kit.test/@'.$slug, 'GET', server: ['HTTP_X_INERTIA' => 'true', 'HTTP_ACCEPT' => 'text/html, application/xhtml+xml', 'HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest']);
        $request->setUserResolver(fn () => $people[$who]);
        $app->instance('request', $request);
        $response = $app['router']->dispatch($request);
        Feature::flushCache();

        return [$response->getStatusCode(), json_decode((string) $response->getContent(), true)];
    };
    [$status, $northwind] = $pageIn('owner', 'northwind');
    check($status === 200 && $sorted($northwind)['sortBy']['current'] === 'touched' && $sorted($northwind)['sortBy']['url'] === '/@northwind/widgets/app.sorted/sort', 'in another workspace the same person starts from the default: a choice is kept per workspace');
    [$status] = $put('owner', '/@northwind/widgets/app.sorted/sort', ['sort' => 'opened']);
    [, $northwind] = $pageIn('owner', 'northwind');
    [, $acme] = $pageIn('owner', 'acme');
    check($status === 303 && $sorted($northwind)['sortBy']['current'] === 'opened' && $sorted($acme)['sortBy']['current'] === 'due' && $stored('owner', $other->id) === 'opened' && $stored('owner', $workspace->id) === 'due', 'a choice in one workspace never changes the other\'s');
    [$status] = $put('member', '/@northwind/widgets/app.sorted/sort', ['sort' => 'due']);
    check($status !== 303 && $stored('member', $other->id) === null, 'a member of one workspace cannot save an order in a workspace they do not belong to');
    check(Widget::sortStateKey(str_repeat('a', 80)) !== Widget::sortStateKey(str_repeat('a', 81)) && strlen(Widget::sortStateKey(str_repeat('a.b', 40))) <= 60, 'a long widget key still fits the state column, and stays distinct');
    // Several keys in one query: each one the person set in that workspace (a null value kept), in the order asked; one they did not set is left out.
    $state = Tey\Kit\Features\SessionUi\UserState::class;
    $state::set((int) $people['owner']->id, 'many.a', 'one');
    $state::set((int) $people['owner']->id, 'many.b', null);
    $state::set((int) $people['owner']->id, 'many.a', 'elsewhere', (int) $other->id);
    $state::set((int) $people['member']->id, 'many.c', 'theirs');
    $reads = 0;
    DB::listen(function () use (&$reads): void {
        $reads++;
    });
    $many = $state::many((int) $people['owner']->id, ['many.c', 'many.b', 'many.a']);
    check($many === ['many.b' => null, 'many.a' => 'one'] && $reads === 1, 'UserState::many() reads several keys in one query: the ones set, in the order asked, a null value kept, another person\'s left out ('.json_encode($many).', '.$reads.' queries)');
    check($state::many((int) $people['owner']->id, ['many.a', 'many.b'], (int) $other->id) === ['many.a' => 'elsewhere'] && $state::many((int) $people['owner']->id, []) === [], 'only the workspace asked (the person\'s own by default), and no keys reads nothing');
    Tey\Kit\Features\SessionUi\UserState::forgetAll((int) $people['owner']->id);
    check(DB::table('user_state')->where('user_id', $people['owner']->id)->doesntExist(), 'a person\'s saved orders go with their account');

    // Removed in 0.17: WelcomeCardData, the `welcome` argument and the welcome() prop. The 0.15.41 order is the only one; a card in the sixth place is a TypeError.
    check(! class_exists('Tey\\Kit\\Features\\SessionUi\\Data\\WelcomeCardData') && ! method_exists(Tey\Kit\Features\SessionUi\ViewModels\DashboardViewModel::class, 'welcome'), 'WelcomeCardData and the welcome prop are gone');
    $new = new Tey\Kit\Features\SessionUi\ViewModels\DashboardViewModel('Dashboard', 'Acme', 'Open settings', '/settings', 'Hi', [['key' => 'w']], ['rows' => [1]], 'wide');
    check($new->widgets() === [['key' => 'w']] && $new->toArray()['rows'] === [1] && $new->aside() === 'wide' && ! array_key_exists('welcome', $new->toArray()), '0.15.41\'s argument order (widgets, lists, aside) works, and the props carry no welcome');
    $named = new Tey\Kit\Features\SessionUi\ViewModels\DashboardViewModel('Dashboard', 'Acme', 'Open settings', '/settings', widgets: [['key' => 'w']], aside: 'wide');
    check($named->widgets() === [['key' => 'w']] && $named->aside() === 'wide', 'named arguments work');
    $refused = static function (Closure $build): bool {
        try {
            $build();
        } catch (Error) {
            return true;
        }

        return false;
    };
    check($refused(fn () => new Tey\Kit\Features\SessionUi\ViewModels\DashboardViewModel('Dashboard', 'Acme', 'Open settings', '/settings', welcome: null)), 'a `welcome:` argument is an error, as the deprecation said');
    check($refused(fn () => new Tey\Kit\Features\SessionUi\ViewModels\DashboardViewModel('Dashboard', 'Acme', 'Open settings', '/settings', 'Hi', new stdClass, [])), 'an object in the old welcome place is an error, not a silent drop');

    echo "Dashboard widget checks on SQLite memory with real Concierge, spatie teams and Pennant; Inertia JSON through router dispatch without the global middleware stack. No browser: the Vue grid and cards are not rendered here, and the MCP tool's operation is called directly, not over the MCP transport.\n";
} catch (Throwable $error) {
    fwrite(STDERR, (string) $error."\n");
    exit(1);
}
