<?php

// Module tabs: a module's sibling pages (Registry::modulePage()) reach the page as its typed `layout.navigation` (PageLayout), filled and ability-filtered on the
// server, so <Page> draws them as PageTabs and no component reads the Registry or the shell. SQLite memory, real Concierge, spatie teams and Pennant, synthetic users.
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
use Illuminate\Hashing\HashServiceProvider;
use Illuminate\Http\Request;
use Illuminate\Pipeline\PipelineServiceProvider;
use Illuminate\Queue\QueueServiceProvider;
use Illuminate\Routing\RoutingServiceProvider;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Session\SessionServiceProvider;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Facade;
use Illuminate\Support\Facades\Schema;
use Illuminate\Translation\TranslationServiceProvider;
use Illuminate\Validation\ValidationServiceProvider;
use Illuminate\View\ViewServiceProvider;
use Inertia\ServiceProvider;
use Laravel\Fortify\FortifyServiceProvider;
use Laravel\Passport\HasApiTokens;
use Laravel\Passport\PassportServiceProvider;
use Laravel\Pennant\Feature;
use Laravel\Pennant\PennantServiceProvider;
use Monolog\Handler\TestHandler;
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
use Tey\Kit\Features\FeaturesServiceProvider;
use Tey\Kit\Features\SessionUi\Http\Middleware\HandleInertiaRequests;
use Tey\Kit\Features\Workspaces\Concerns\HasWorkspaces;
use Tey\Kit\Features\Workspaces\Models\Workspace;
use Tey\Mod\ModServiceProvider;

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

try {
    $base = sys_get_temp_dir().'/kit-module-tabs-'.bin2hex(random_bytes(4));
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
        'kit' => ['app_id' => null, 'features' => ['core', 'workspaces', 'access', 'settings', 'session-ui', 'workspace-ui', 'mcp'], 'models' => ['user' => HttpUser::class], 'capabilities' => ['workspace.settings' => true, 'workspace.dashboard' => true], 'mcp' => ['ui' => true]],
        'logging' => ['default' => 'test', 'channels' => ['test' => ['driver' => 'monolog', 'handler' => TestHandler::class]]],
    ]));
    $app->instance('request', Request::create('https://kit.test'));
    Facade::clearResolvedInstances();
    Facade::setFacadeApplication($app);
    foreach ([
        EventServiceProvider::class, FilesystemServiceProvider::class, CacheServiceProvider::class,
        DatabaseServiceProvider::class, RoutingServiceProvider::class, AuthServiceProvider::class,
        SessionServiceProvider::class, ViewServiceProvider::class, TranslationServiceProvider::class,
        ValidationServiceProvider::class, EncryptionServiceProvider::class, CookieServiceProvider::class,
        BusServiceProvider::class, HashServiceProvider::class, PipelineServiceProvider::class, QueueServiceProvider::class,
        ModServiceProvider::class, PermissionServiceProvider::class, MultitenancyServiceProvider::class, LaravelSettingsServiceProvider::class, LaravelDataServiceProvider::class,
        PennantServiceProvider::class, FeaturesServiceProvider::class, ConciergeServiceProvider::class, PassportServiceProvider::class, FortifyServiceProvider::class, ServiceProvider::class,
    ] as $provider) {
        $app->register($provider);
    }
    // The module is the dashboard's primary link (suffix ''): its pages as Registry::modulePage() registers them, one behind an ability a member lacks.
    $app->make(Registry::class)->modulePage('', 'dashboard.read', 'Overview', '', active: '')->modulePage('', 'members.manage', 'Staff rota', 'staff-rota');
    // Billing: a module with no primary link of its own (reached from a landing), one page behind an ability a member lacks, and a breakout record page.
    file_put_contents($base.'/billing-routes.php', <<<'PHP'
        <?php
        use Illuminate\Support\Facades\Route;
        use Inertia\Inertia;
        use Tey\Kit\Features\Core\ViewModels\PageViewModel;
        use Tey\Kit\Features\Workspaces\WorkspaceRoutes;
        WorkspaceRoutes::define(function (bool $full): void {
            $render = fn (bool $breaks) => fn () => Inertia::render('Billing', ['layout' => (new class extends PageViewModel {
                public function title(): string { return 'Billing'; }
            })->layout()]);
            WorkspaceRoutes::page(Route::middleware('web')->get('billing', $render(false)), $full, 'billing', 'billing.index', 'Billing', ['session-ui', 'workspaces.dashboard.index']);
            WorkspaceRoutes::page(Route::middleware('web')->get('billing/invoices', $render(false)), $full, 'billing', 'billing.invoices', 'Invoices', ['billing', 'billing.index']);
            WorkspaceRoutes::page(Route::middleware('web')->get('billing/run', $render(true)), $full, 'billing', 'billing.run', 'Run', ['billing', 'billing.index'])->defaults('kit.breakout', true);
            WorkspaceRoutes::page(Route::middleware('web')->get('accounts', $render(false)), $full, 'billing', 'accounts.index', 'Accounts', ['session-ui', 'workspaces.dashboard.index']);
            WorkspaceRoutes::page(Route::middleware('web')->get('accounts/plans', $render(false)), $full, 'billing', 'accounts.plans', 'Plans', ['billing', 'accounts.index']);
            WorkspaceRoutes::page(Route::middleware('web')->get('accounts/tax', $render(false)), $full, 'billing', 'accounts.tax', 'Tax', ['billing', 'accounts.index']);
            WorkspaceRoutes::page(Route::middleware('web')->get('desk', $render(false)), $full, 'billing', 'desk.index', 'Front desk', ['session-ui', 'workspaces.dashboard.index']);
            WorkspaceRoutes::page(Route::middleware('web')->get('desk/sales', $render(false)), $full, 'billing', 'desk.sales', 'Sales', ['desk', 'desk.index']);
            WorkspaceRoutes::page(Route::middleware('web')->get('guests', $render(false)), $full, 'billing', 'guests.index', 'Guests', ['session-ui', 'workspaces.dashboard.index']);
        });
        PHP);
    $app->make(Registry::class)->routes($base.'/billing-routes.php')->modulePage('billing', 'dashboard.read', 'Summary', 'billing')->modulePage('billing', 'members.manage', 'Invoices', 'billing/invoices', icon: 'receipt')->modulePage('billing', 'dashboard.read', 'Run', 'billing/run')
        // Accounts: a sidebar module (its pages carry a `group`), one ungrouped page, one page behind an ability a member lacks, and a declared width.
        ->modulePage('accounts', 'dashboard.read', 'Overview', 'accounts')->modulePage('accounts', 'dashboard.read', 'Plans', 'accounts/plans', group: 'Catalogue', icon: 'receipt')->modulePage('accounts', 'members.manage', 'Tax', 'accounts/tax', group: 'Setup')
        ->moduleWidth('accounts', 'lg');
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

    $config->set('concierge.roles', ['owner' => ['label' => 'Owner', 'grantable_by' => []], 'admin' => ['label' => 'Admin', 'grantable_by' => ['owner']], 'member' => ['label' => 'Member', 'grantable_by' => ['owner', 'admin']]]);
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
    $people = [];
    foreach (['owner', 'admin', 'member', 'outsider'] as $name) {
        $people[$name] = HttpUser::create(['name' => ucfirst($name), 'email' => $name.'@example.test', 'email_verified_at' => now()]);
        if ($name === 'outsider') {
            continue;
        }
        ConciergeModels::membership()::query()->create(['workspace_id' => $workspace->id, 'user_id' => $people[$name]->id, 'status' => MembershipStatus::Active, 'joined_at' => now()]);
        app(Concierge::class)->context()->run($workspace, fn () => $people[$name]->assignRole($name), [$people[$name]]);
    }

    $sync->run(new ArrayInput([]), new NullOutput);
    // Provisioning admitted the workspace on its own copy.
    $workspace->refresh();

    $page = function (string $who, string $path = '') use ($app, $people): array {
        Auth::guard('web')->setUser($people[$who]);
        $request = Request::create('https://kit.test/@acme'.($path === '' ? '' : '/'.$path), 'GET', server: ['HTTP_X_INERTIA' => 'true', 'HTTP_ACCEPT' => 'text/html, application/xhtml+xml', 'HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest']);
        $request->setUserResolver(fn () => $people[$who]);
        $app->instance('request', $request);
        try {
            $response = $app['router']->dispatch($request);
        } catch (Throwable $error) {
            $response = $app->make(ExceptionHandler::class)->render($request, $error);
        }
        Feature::flushCache();

        return [$response->getStatusCode(), (string) $response->getContent()];
    };

    [$status, $body] = $page('owner');
    $owner = json_decode($body, true);
    $tabs = $owner['props']['layout']['navigation'] ?? null;
    check($status === 200 && is_array($tabs) && count($tabs) === 1 && $tabs[0]['label'] === 'Dashboard', 'the module\'s pages are the page\'s layout.navigation, one group named for the module');
    check(array_map(fn (array $item): array => [$item['label'], $item['current']], $tabs[0]['items']) === [['Overview', true], ['Staff rota', false]], 'the owner gets every page, in order, the one being viewed current');
    check(str_ends_with($tabs[0]['items'][1]['url'], '/staff-rota'), 'each tab carries its URL from the server');

    [$status, $body] = $page('member');
    $member = json_decode($body, true);
    check($status === 200 && ($member['props']['layout']['navigation'] ?? null) === [], 'a member without members.manage gets no tab for that page, and the one page left draws no row: a lone tab repeats the heading');
    check(! str_contains($body, 'Staff rota') && ! str_contains($body, 'staff-rota'), 'and the forbidden page\'s descriptor is nowhere in the props (layout or shell)');

    [$status, $body] = $page('outsider');
    check(! str_contains($body, 'Staff rota'), 'a non-member gets no module tabs');

    // Module URL nesting: checked at boot (Registry::checkModulePages(), hooked in local and testing only): a page outside its module's prefix warns, and registering never logs or throws.
    $warnings = fn (): array => array_values(array_filter(array_map(fn ($record) => (string) $record['message'], $app['log']->driver()->getLogger()->getHandlers()[0]->getRecords()), fn (string $message): bool => str_contains($message, 'Registry::modulePage()')));
    $before = count($warnings());
    $bookings = (new Registry)->modulePage('bookings', 'bookings.read', 'Calendar', 'calendar')->modulePage('bookings', 'bookings.read', 'Rooms', 'bookings/rooms')->modulePage('bookings', 'bookings.read', 'All', 'bookings');
    check(count($warnings()) === $before, 'registering a page outside the prefix logs nothing by itself');
    $bookings->checkModulePages(fn (string $message) => $app['log']->warning($message));
    $logged = array_slice($warnings(), $before);
    check(count($logged) === 1 && str_contains($logged[0], "'bookings/calendar'"), 'the boot check warns once about the page outside its module\'s prefix, suggesting the nested suffix; nested pages do not');

    // A module with no primary link: reached from a landing or a breakout page, its own row is drawn, ability-filtered, with exactly one page current.
    $billing = fn (string $who, string $path): array => json_decode($page($who, $path)[1], true)['props'] ?? [];
    $row = fn (array $props): array => array_map(fn (array $item): array => [$item['label'], $item['current']], $props['layout']['navigation'][0]['items'] ?? []);
    $props = $billing('owner', 'billing/invoices');
    check($row($props) === [['Summary', false], ['Invoices', true], ['Run', false]] && ($props['layout']['navigation'][0]['label'] ?? null) === 'Summary', 'a module with no primary link draws its own row on its pages, exactly one current (got '.json_encode($row($props)).')');
    check(array_column($props['shell']['navigation'], 'current') === [false, false], 'no primary link is made current for it');
    $tabIcons = array_column($props['layout']['navigation'][0]['items'], 'icon');
    check($tabIcons === [null, 'receipt', null], 'a tab carries its modulePage `icon` too, and null without one (got '.json_encode($tabIcons).')');
    check($row($billing('member', 'billing')) === [['Summary', true], ['Run', false]], 'abilities still filter its row: a member without members.manage gets no Invoices tab');
    $run = $billing('owner', 'billing/run');
    check(($run['layout']['navigationHeader']['label'] ?? null) !== null && $row($run) === [['Summary', false], ['Invoices', false], ['Run', true]], 'a breakout page keeps its Back strip and draws the row too');
    check($row($billing('owner', '')) === [['Overview', true], ['Staff rota', false]], 'a page under a primary link keeps that link\'s row, as before');

    // A sidebar module: a `group` on its pages turns its row into labelled sidebar groups (ungrouped pages first), still ability-filtered, one page current.
    $groups = fn (array $props): array => array_map(fn (array $group): array => [$group['label'], $group['sidebar'], array_map(fn (array $item): array => [$item['label'], $item['current']], $group['items'])], $props['layout']['navigation'] ?? []);
    $accounts = $billing('owner', 'accounts/plans');
    check($groups($accounts) === [[null, true, [['Overview', false]]], ['Catalogue', true, [['Plans', true]]], ['Setup', true, [['Tax', false]]]], 'a module whose pages carry a `group` reaches the page as labelled sidebar groups, ungrouped first, exactly one current (got '.json_encode($groups($accounts)).')');
    $icons = array_map(fn (array $group): array => array_column($group['items'], 'icon'), $accounts['layout']['navigation']);
    check($icons === [[null], ['receipt'], [null]], 'a sidebar item carries its modulePage `icon`, and null without one (got '.json_encode($icons).')');
    check($groups($billing('member', 'accounts')) === [[null, true, [['Overview', true]]], ['Catalogue', true, [['Plans', false]]]], 'abilities still filter it: a group the viewer may open no page of is gone');
    check(array_column($props['layout']['navigation'], 'sidebar') === [false], 'a module with no `group` is a row of tabs, as before');
    // A module's width: declared once, every tab page of it gets it; a module without one leaves the width to the page.
    check(($accounts['layout']['width'] ?? null) === 'lg' && ($billing('owner', 'accounts')['layout']['width'] ?? null) === 'lg', 'Registry::moduleWidth() reaches each of the module\'s tab pages as layout.width');
    check(array_key_exists('width', $props['layout']) && $props['layout']['width'] === null && ! array_key_exists('width', $props['shell']['subNavigation'] ?? []), 'a module without a declared width leaves layout.width null');
    // A nested module stays pills: its groups are ignored, and the boot check says so.
    $before = count($warnings());
    $sectioned = (new Registry)->modulePage('admin', 'admin.read', 'Overview', 'admin')->modulePage('admin', 'admin.read', 'Billing', 'billing')->modulePage('billing', 'billing.read', 'Invoices', 'billing', group: 'Invoicing');
    $sectioned->checkModulePages(fn (string $message) => $app['log']->warning($message));
    $logged = array_slice($warnings(), $before);
    check(count(array_filter($logged, fn (string $line): bool => str_contains($line, "module 'billing' is nested in 'admin', so its pages stay a row of pills"))) === 1, 'groups on a nested module warn at boot, naming both modules');

    // Icons: a module page's or section's icon is one SectionIcon draws, or the boot check (Registry::checkIcons(), local and testing) throws.
    $vue = file_get_contents(dirname(__DIR__).'/resources/js/components/Kit/Layout/SectionIcon.vue');
    preg_match('/const icons = \{(.*?)\} as const;/s', $vue, $map);
    preg_match_all("/^\s+'?([a-z0-9-]+)'?: [A-Z]\w+,$/m", $map[1] ?? '', $vueNames);
    check($vueNames[1] === Registry::ICONS && count(Registry::ICONS) === count(array_unique(Registry::ICONS)), 'SectionIcon.vue draws exactly Registry::ICONS, in the same order, each once');
    (new Registry)->modulePage('art', 'art.read', 'Pieces', 'art/pieces', icon: 'frame')->settingsSection('workspace', 'billing', 'Billing', 'Plans.', icon: 'receipt')->checkIcons();
    check(true, 'icons from the list, and pages and sections without one, pass the boot check');
    $threw = function (Registry $registry): ?string {
        try {
            $registry->checkIcons();
        } catch (RuntimeException $exception) {
            return $exception->getMessage();
        }

        return null;
    };
    $message = $threw((new Registry)->modulePage('art', 'art.read', 'Pieces', 'art/pieces', icon: 'picture-frame'));
    check($message !== null && str_contains($message, "'art/pieces'") && str_contains($message, "'picture-frame'"), 'a module page icon SectionIcon does not draw fails the boot check, naming the page and the icon');
    $warned = [];
    $legacy = (new Registry)->settingsSection('workspace', 'site', 'Public site', 'Site.', icon: 'not-an-icon')->settingsSection('workspace', 'square', 'Square', 'Square.', icon: 'store')->settingsSection('workspace', 'web', 'Web', 'Web.', icon: 'globe');
    $message = $threw($legacy);
    $legacy->checkIcons(function (string $line) use (&$warned): void {
        $warned[] = $line;
    });
    check($message === null && count($warned) === 1 && str_contains($warned[0], "'workspace/site'"), 'a settings section icon outside the list still boots, as before v0.46.1: one warning naming it, the gear drawn; globe and store are listed');
    $booted = $app->make(Registry::class)->settingsSection('workspace', 'legacy-icon', 'Legacy', 'Legacy.', icon: 'not-an-icon');
    check($threw($booted) === null, 'the booted app registry with such a section passes the boot check');
    $warned = [];
    (new Registry)->placeSettingsSection('workspace', 'gone', 'Gone')->settingsSection('workspace', 'kept', 'Kept', 'Kept.', icon: 'globe')->placeSettingsSection('workspace', 'kept', icon: 'not-an-icon')->checkIcons(function (string $line) use (&$warned): void {
        $warned[] = $line;
    });
    check(count($warned) === 2 && str_contains($warned[0], "'workspace/gone'") && str_contains($warned[1], "'workspace/kept'"), 'a placement of a section nothing registers warns, and a placed icon outside the list warns as a registered one does');

    // kit.shell.settings_link: where the bar shows Settings. Only the link moves; the settings pages stay reachable.
    $shell = fn (string $path = ''): array => json_decode($page('owner', $path)[1], true)['props']['shell'];
    $settingsLinks = fn (array $shell): array => array_values(array_filter([...$shell['navigation'], ...($shell['subNavigation']['items'] ?? []), ...$shell['user']['items']], fn (array $link): bool => $link['label'] === 'Settings'));
    check(array_column($shell()['navigation'], 'label') === ['Dashboard', 'Settings'] && $shell()['user']['items'][0]['label'] === 'Account settings', 'by default (primary) the workspace\'s Settings is a primary link, as before');
    $app['config']->set('kit.shell.settings_link', 'menu');
    check(array_column($shell()['navigation'], 'label') === ['Dashboard'] && array_column($shell()['user']['items'], 'label') === ['Settings', 'Account settings'], "'menu' moves the Settings link into the account menu");
    $app['config']->set('kit.shell.settings_link', false);
    check(array_column($shell()['navigation'], 'label') === ['Dashboard'] && $settingsLinks($shell()) === [] && $shell()['workspace']['settings'] !== null, 'false removes the Settings link, and the switcher keeps its Workspace settings');
    check($page('owner', 'settings')[0] === 200, 'with the link hidden, the settings landing still opens');
    $app->make(Registry::class)->modulePage('', 'dashboard.read', 'Settings', 'settings', active: ['settings', 'settings/*']);
    $placed = $settingsLinks($shell('settings'));
    check(count($placed) === 1 && $placed[0]['current'] === true, 'with false and an app\'s own Settings tab (Admin › Settings), exactly one Settings link renders, current on settings/*');
    $sectionNav = $shell('settings/general')['navigation'];
    check(array_map(fn (array $link): array => [$link['label'], $link['current']], $sectionNav) === [['Dashboard', true]], 'the section\'s primary link is current on settings/* through its Settings page\'s own `active`, with no `active` on the primary link');
    check(array_column($shell('settings')['navigation'], 'current') === [true] && array_column($shell()['navigation'], 'current') === [true], 'and on the section\'s own pages, as before');
    $app['config']->set('kit.shell.settings_link', 'primary');

    // An app places the kit's own sections (HC's Hub group): the sidebar, the page's title and its crumb all read the placed label.
    $app->make(Registry::class)->placeSettingsSection('workspace', 'people', 'Staff and roles', group: 'Hub', order: -20, icon: 'user-check');
    $peoplePage = json_decode($page('owner', 'settings/people')[1], true)['props'];
    $sidebar = $peoplePage['layout']['navigation'] ?? [];
    check(($sidebar[0]['label'] ?? null) === 'Hub' && ($sidebar[0]['items'][0]['label'] ?? null) === 'Staff and roles' && ($sidebar[0]['items'][0]['current'] ?? null) === true, 'a placed kit section leads the sidebar in its new group, under its new label, current on its page');
    check(($peoplePage['title'] ?? null) === 'Staff and roles' && end($peoplePage['breadcrumbs'])['title'] === 'Staff and roles', 'and its page is titled and crumbed with the placed label');
    // A working page takes its menu label as its heading: General is headed "General", the sidebar's label for it, not "Workspace settings", and a placed label moves both.
    $generalHead = function () use ($page): array {
        $props = json_decode($page('owner', 'settings/general')[1], true)['props'];
        $current = array_values(array_filter(array_merge(...array_column($props['layout']['navigation'] ?? [], 'items')), fn (array $item): bool => $item['current'] ?? false));

        return [$props['title'] ?? null, $props['layout']['title'] ?? null, array_column($current, 'label'), end($props['breadcrumbs'])['title'] ?? null];
    };
    check($generalHead() === ['General', 'General', ['General'], 'General'], 'General settings is headed "General", its settings menu label, as its crumb is (got '.json_encode($generalHead()).')');
    $app->make(Registry::class)->placeSettingsSection('workspace', 'general', 'Workspace details');
    check($generalHead() === ['Workspace details', 'Workspace details', ['Workspace details'], 'Workspace details'], 'and an app\'s placed label heads it, the menu and the crumb alike (got '.json_encode($generalHead()).')');

    // The settings home (kit.settings.home): the landing draws the sidebar led by itself, a link section opens its own page, and the palette's settings
    // source finds sections by the home's own rule, only those the viewer may open.
    $app->make(Registry::class)->settingsSection('workspace', 'billing-link', 'Billing', 'Invoices and plans.', 'dashboard.read', 'Admin', -100, 'receipt', link: 'billing');
    check((json_decode($page('owner', 'settings')[1], true)['props']['home'] ?? null) === false, 'with the home off the landing is the card grid, as before');
    $app['config']->set('kit.settings', ['home' => true, 'title' => 'Admin', 'shortcuts' => ['people', 'nowhere']]);
    $home = json_decode($page('owner', 'settings')[1], true)['props'];
    $nav = $home['layout']['navigation'] ?? [];
    check(($home['home'] ?? null) === true && $home['shortcuts'] === ['people'] && ($home['title'] ?? null) === 'Admin', 'the home renders with the shortcuts the viewer may open, titled by kit.settings.title');
    check(isset($nav[0]) && $nav[0]['label'] === null && ($nav[0]['items'][0]['label'] ?? null) === 'Admin' && $nav[0]['items'][0]['current'] === true && $nav[0]['items'][0]['icon'] === 'house', 'its sidebar is led by the home, current on the landing (got '.json_encode($nav[0] ?? null).')');
    $billingLink = collect(array_merge(...array_column($nav, 'items')))->firstWhere('label', 'Billing');
    check($billingLink !== null && str_ends_with($billingLink['url'], '/billing') && ! str_contains($billingLink['url'], 'settings/'), 'a link section opens its own page, not a settings route');
    $onPeople = json_decode($page('owner', 'settings/people')[1], true)['props']['layout']['navigation'];
    check($onPeople[0]['items'][0]['current'] === false && collect(array_merge(...array_column($onPeople, 'items')))->firstWhere('current', true)['label'] === 'Staff and roles', 'on a section page the home is not current; the section is');
    $search = fn (string $who, string $term): array => Tey\Kit\Features\Workspaces\Workspaces::run($workspace, function () use ($who, $term, $people, $app, $workspace): array {
        Auth::guard('web')->setUser($people[$who]);
        $request = Request::create('https://kit.test/@acme/search', 'GET');
        $request->setUserResolver(fn () => $people[$who]);
        $app->instance('request', $request);

        return array_map(fn ($result): string => $result->label, (new Tey\Kit\Features\SessionUi\Search\SettingsSearch)->search(new Tey\Kit\Features\SessionUi\Search\SearchQuery($term, new Tey\Kit\Features\Core\Principal((int) $people[$who]->getKey()), (int) $workspace->getKey(), 5, $request)));
    });
    $got = [$search('owner', 'ROLES invited'), $search('owner', 'invoices'), $search('owner', 'hub'), $search('owner', 'zzz')];
    check($search('owner', 'ROLES invited') === ['Staff and roles'] && $search('owner', 'invoices') === ['Billing'] && $search('owner', 'hub') === ['Staff and roles'] && $search('owner', 'zzz') === [], 'the settings source finds every word in a label, description or group, ignoring case (got '.json_encode($got).')');
    check(! in_array('Staff and roles', $search('member', 'roles'), true), 'and never a section the viewer may not open');
    check($search('owner', 'mcp') === ['Agent Integration'] && $search('owner', 'mcp billing') === [] && collect(array_merge(...array_column($home['groups'], 'sections')))->firstWhere('key', 'connections')['keywords'][0] === 'mcp', 'the settings source finds Agent Integration by its search word "mcp", which the home also receives, and still needs every word');
    $app['config']->set('kit.settings', ['home' => false, 'title' => 'Settings', 'shortcuts' => []]);

    // A current primary link with no module pages of its own whose `active` covers another module's pages (HC's Admin over billing/*): that module still
    // draws its own row (#1491), rather than none.
    $app->make(Registry::class)->navigation('dashboard.read', 'Admin', 'admin', active: ['admin', 'billing', 'billing/*', 'accounts', 'accounts/*']);
    $covered = $billing('owner', 'billing/invoices');
    check($row($covered) === [['Summary', false], ['Invoices', true], ['Run', false]], 'a module under a current primary link that has no pages of its own still draws its row, one page current (got '.json_encode($row($covered)).')');
    check(in_array(['Admin', true], array_map(fn (array $link): array => [$link['label'], $link['current']], $covered['shell']['navigation']), true), 'and the covering primary link stays current');
    check($groups($billing('owner', 'accounts/plans')) === [[null, true, [['Overview', false]]], ['Catalogue', true, [['Plans', true]]], ['Setup', true, [['Tax', false]]]], 'the same for a sidebar module: its groups, one page current');

    // The dashboard as a pill of its own sibling module (HC's Home pills, #1878: Home, Front desk, Guests, Sales): with any of its pills open, the
    // dashboard's primary link is current, the same rule as #1215 for a module that has no primary link of its own.
    $app->make(Registry::class)->modulePage('desk', 'dashboard.read', 'Home', '', active: '')->modulePage('desk', 'dashboard.read', 'Front desk', 'desk')->modulePage('desk', 'dashboard.read', 'Sales', 'desk/sales')->modulePage('desk', 'dashboard.read', 'Guests', 'guests');
    $topBar = fn (array $props): array => array_map(fn (array $link): array => [$link['label'], $link['current']], $props['shell']['navigation'] ?? []);
    foreach (['desk', 'desk/sales', 'guests'] as $pill) {
        $nested = $billing('owner', $pill);
        check(in_array(['Dashboard', true], $topBar($nested), true) && in_array([match ($pill) { 'desk' => 'Front desk', 'desk/sales' => 'Sales', 'guests' => 'Guests' }, true], $row($nested), true), 'with the sibling pill '.$pill.' open, its pill is current and so is the dashboard\'s primary link (got '.json_encode([$topBar($nested), $row($nested)]).')');
    }

    // The kit's own dashboard draws the sibling module's row when the dashboard has no module of its own (HC drops its dashboardComponent override).
    $pages = new ReflectionProperty(Registry::class, 'modulePages');
    $registry = $app->make(Registry::class);
    $pages->setValue($registry, array_filter($pages->getValue($registry), fn (array $entry): bool => $entry['module'] !== ''));
    $home = $billing('owner', '');
    check($row($home) === [['Home', true], ['Front desk', false], ['Sales', false], ['Guests', false]] && in_array(['Dashboard', true], $topBar($home), true), 'the kit\'s dashboard, with no module of its own, draws its sibling module\'s row with Home current (got '.json_encode([$row($home), $topBar($home)]).')');

    // A top-level module that opts into pills (Registry::moduleVariant(), Jasper's option B on Hubcommons #1942): its own row carries `variant: secondary`
    // on the dashboard and on a sibling page alike; a module without one carries none (underline tabs).
    $variantOf = fn (array $props): array => array_map(fn (array $group): array => [$group['label'] ?? null, $group['nested'] ?? false, $group['variant'] ?? null], $props['layout']['navigation'] ?? []);
    check(array_column($variantOf($billing('owner', 'desk')), 2) === [null], 'without moduleVariant() the module\'s row carries no variant (got '.json_encode($variantOf($billing('owner', 'desk'))).')');
    check(array_column($variantOf($billing('owner', 'billing')), 2) === [null], 'and an unrelated module is unchanged');
    $app->make(Registry::class)->moduleVariant('desk', 'secondary');
    foreach (['' => 'the dashboard', 'desk' => 'Front desk', 'desk/sales' => 'Sales'] as $path => $where) {
        check(array_column($variantOf($billing('owner', $path)), 2) === ['secondary'], 'with moduleVariant(\'desk\', \'secondary\') the row on '.$where.' is pills (got '.json_encode($variantOf($billing('owner', $path))).')');
    }
    check(array_column($variantOf($billing('owner', 'billing')), 2) === [null], 'another module keeps underline tabs');
    $threw = null;
    try {
        $app->make(Registry::class)->moduleVariant('desk', 'primary');
    } catch (InvalidArgumentException $error) {
        $threw = $error->getMessage();
    }
    check($threw !== null && str_contains($threw, "'secondary'"), 'moduleVariant() refuses anything but secondary, naming it');

    // The root shows once: the home icon already opens the dashboard, so the dashboard has no trail of its own (it is top level) and a page under it is the
    // icon › the page, with no "Dashboard" crumb between. The document titles still name the dashboard as before.
    $trail = fn (string $path): array => array_map(fn (array $crumb): array => [$crumb['label'], $crumb['home'], $crumb['current']], $billing('owner', $path)['layout']['breadcrumbs'] ?? [['missing', false, false]]);
    check($trail('') === [], 'the dashboard has no trail (got '.json_encode($trail('')).')');
    check($trail('billing') === [['Kit', true, false], ['Billing', false, true]], 'a page under the dashboard is the home icon › the page, no Dashboard crumb (got '.json_encode($trail('billing')).')');
    check($trail('billing/invoices') === [['Kit', true, false], ['Billing', false, false], ['Invoices', false, true]], 'a deeper page keeps its own ancestors, still no Dashboard crumb (got '.json_encode($trail('billing/invoices')).')');
    check($trail('settings') === [['Kit', true, false], ['Settings', false, true]], 'a page whose parent is the home is unchanged (got '.json_encode($trail('settings')).')');
    // A root that is its trail's only crumb: the kit's own "/" always redirects, so this is a host's landing at "/" that roots its own trail (kit.home moved).
    // It is the current page at the root, so it shows no trail either.
    $app['router']->middleware('web')->get('/', fn () => Inertia\Inertia::render('Landing', ['layout' => (new class extends Tey\Kit\Features\Core\ViewModels\PageViewModel {
        public function title(): string { return 'Welcome'; }
    })->layout()]))->name('app.landing')->breadcrumb('Welcome');
    $app['router']->getRoutes()->refreshNameLookups();
    Auth::guard('web')->setUser($people['owner']);
    $landing = Request::create('https://kit.test/', 'GET', server: ['HTTP_X_INERTIA' => 'true', 'HTTP_ACCEPT' => 'text/html, application/xhtml+xml', 'HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest']);
    $landing->setUserResolver(fn () => $people['owner']);
    $app->instance('request', $landing);
    $landed = json_decode((string) $app['router']->dispatch($landing)->getContent(), true)['props']['layout'] ?? null;
    check(($landed['breadcrumbs'] ?? null) === [], 'a page at "/" that is its own trail\'s only crumb, the current root, has no trail (got '.json_encode($landed['breadcrumbs'] ?? null).')');
    $titles = [$billing('owner', '')['layout']['documentTitle'] ?? null, $billing('owner', 'billing')['layout']['documentTitle'] ?? null];
    check($titles === ['Dashboard · Kit', 'Billing · Dashboard · Kit'], 'the document titles are unchanged (got '.json_encode($titles).')');

    // A navigation link's `visible` callback: asked per request, inside the workspace, with the viewer and that workspace, so an app can hide a link from
    // owners that crew keep, though both hold its ability. Anything but true hides it; the page itself still opens.
    $asked = [];
    $app->make(Registry::class)->navigation('dashboard.read', 'Rota', 'billing', order: 5, visible: function (object $user, Tey\Concierge\Contracts\Workspace $in) use (&$asked): bool {
        $asked[] = [$user->email, (int) $in->id];

        return ! $user->hasRole('owner');
    })->navigation('dashboard.read', 'Truthy', 'accounts', order: 6, visible: fn (): string => 'yes');
    $labels = fn (string $who): array => array_column(json_decode($page($who, 'billing')[1], true)['props']['shell']['navigation'] ?? [], 'label');
    check(! in_array('Rota', $labels('owner'), true) && in_array('Rota', $labels('admin'), true) && in_array('Rota', $labels('member'), true), 'a link whose callback says no is gone from the owner\'s menu; the admin and member, holding the same ability, keep it (owner '.json_encode($labels('owner')).')');
    check($asked !== [] && array_unique(array_column($asked, 1)) === [(int) $workspace->id], 'the callback is given the viewer and the workspace the link is drawn in (got '.json_encode($asked).')');
    check(! in_array('Truthy', $labels('member'), true), 'a callback that returns anything but true hides the link');
    check($page('owner', 'billing')[0] === 200, 'hiding a link hides only the link: the owner still opens the page');
    // The ability comes first: a link behind members.manage never asks its callback for a member, who lacks it.
    $managers = [];
    $app->make(Registry::class)->navigation('members.manage', 'Roster', 'accounts', order: 7, visible: function (object $user) use (&$managers): bool {
        $managers[] = $user->email;

        return true;
    });
    $memberLabels = $labels('member');
    check(! in_array('Roster', $memberLabels, true) && ! in_array('member@example.test', $managers, true), 'a member without members.manage gets no Roster link, and its callback is never asked for them (asked for '.json_encode($managers).')');
    check(in_array('Roster', $labels('admin'), true) && in_array('admin@example.test', $managers, true), 'an admin, who holds members.manage, is asked and keeps it');

    echo "Module tab checks on SQLite memory with real Concierge, spatie teams and Pennant; Inertia JSON through router dispatch without the global middleware stack. No browser here: <Page> drawing the tabs is browser/run.mjs's.\n";
} catch (Throwable $error) {
    fwrite(STDERR, 'FAIL '.$error->getMessage()."\n".$error->getTraceAsString()."\n");
    exit(1);
}
