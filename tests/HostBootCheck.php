<?php

// What the composition root boots for a host that adopted only some features, from kit.features alone (an unset list fails closed, logged once), and
// that kit:cache and kit:clear are no-ops; synthetic SQLite memory, no network.
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\Events\MigrationsEnded;
use Illuminate\Database\Events\NoPendingMigrations;
use Illuminate\Database\Migrations\Migrator;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Auth\User;
use Illuminate\Foundation\Events\DiagnosingHealth;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Facade;
use Illuminate\Support\ServiceProvider;
use Laravel\Fortify\Contracts\LoginResponse;
use Laravel\Fortify\Fortify;
use Laravel\Fortify\FortifyServiceProvider;
use Laravel\Mcp\Facades\Mcp;
use Laravel\Mcp\Server\McpServiceProvider;
use Tey\Kit\Blueprint;
use Tey\Kit\Brand;
use Tey\Kit\Features\Access\AccessProvider;
use Tey\Kit\Features\CacheCommand;
use Tey\Kit\Features\Core\CoreProvider;
use Tey\Kit\Features\Core\Deploy\CatalogSync;
use Tey\Kit\Features\Core\Data\NavigationHeader;
use Tey\Kit\Features\Core\Data\PageLayout;
use Tey\Kit\Features\Core\Registry;
use Tey\Kit\Features\Core\ViewModels\PageLayouts;
use Tey\Kit\Features\Core\ViewModels\PlainPageLayouts;
use Tey\Kit\Features\FeaturesServiceProvider;
use Tey\Kit\Features\Mcp\McpProvider;
use Tey\Kit\Features\PackageMigrator;
use Tey\Kit\Features\SessionUi\SessionUiPageLayouts;
use Tey\Kit\Features\SessionUi\SessionUiProvider;
use Tey\Kit\Features\Settings\Mail\PlatformMail;
use Tey\Kit\Features\Shell\ShellProvider;
use Tey\Kit\Features\Workspaces\WorkspacesProvider;
use Tey\Kit\Features\WorkspaceUi\WorkspaceUiProvider;
use Tey\Kit\KitServiceProvider;

$loader = require $argv[1];
$loader->addPsr4('Tey\\Kit\\', dirname(__DIR__).'/src', true);

function check(bool $ok, string $message): void
{
    if (! $ok) {
        throw new RuntimeException($message);
    }
    echo 'PASS '.$message."\n";
}
/** A booted synthetic host that adopted the named features (an explicit `kit.features`). */
function host(?array $features, array $config = [], array $providers = [], ?string $appName = null, array $files = [], ?Closure $exceptions = null): Application
{
    $root = sys_get_temp_dir().'/kit-boot-'.bin2hex(random_bytes(8));
    foreach (['bootstrap/cache', 'storage/framework/views', 'storage/logs', 'config'] as $dir) {
        mkdir($root.'/'.$dir, 0700, true);
    }
    // The brand goes in the app's own config/brand.php, its only source since 0.17.
    if (isset($config['brand'])) {
        file_put_contents($root.'/config/brand.php', '<?php return '.var_export($config['brand'], true).';');
        unset($config['brand']);
    }
    foreach ($files as $path => $bytes) {
        @mkdir(dirname($root.'/'.$path), 0700, true);
        file_put_contents($root.'/'.$path, $bytes);
    }
    file_put_contents($root.'/config/kit.php', '<?php return '.var_export(['features' => $features, 'models' => ['user' => User::class]] + $config, true).';');
    file_put_contents($root.'/config/database.php', "<?php return ['default' => 'sqlite', 'connections' => ['sqlite' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']]];");
    file_put_contents($root.'/config/cache.php', "<?php return ['default' => 'array', 'stores' => ['array' => ['driver' => 'array']]];");
    file_put_contents($root.'/config/app.php', '<?php return '.var_export(['key' => 'base64:'.base64_encode(random_bytes(32)), 'cipher' => 'AES-256-CBC'] + ($appName === null ? [] : ['name' => $appName]), true).';');
    file_put_contents($root.'/config/session.php', "<?php return ['driver' => 'array'];");
    file_put_contents($root.'/config/mail.php', "<?php return ['from' => ['address' => 'host@example.test', 'name' => 'Host Own Name']];");
    $app = Application::configure($root)->withMiddleware(fn ($m) => null)->withExceptions($exceptions ?? fn ($e) => null)->withProviders([...$providers, FeaturesServiceProvider::class])->create();
    $app->make(Kernel::class)->bootstrap();

    return $app;
}
/** A host's own page layouts (its own trails), bound in its provider's register(). */
class HostPageLayouts implements PageLayouts
{
    public function layout(string $title, ?string $section, ?NavigationHeader $navigationHeader = null): PageLayout
    {
        return (new PlainPageLayouts)->layout($title, $section, $navigationHeader);
    }
}
/** A host's own MCP server, served at a path of its choosing. */
class HostMcpServer extends Laravel\Mcp\Server
{
    protected array $tools = [HostLedgerTool::class];
}
/** A tool whose ledger is down, with a secret in its message. */
class HostLedgerTool extends Laravel\Mcp\Server\Tool
{
    protected string $name = 'ledger';

    public function handle(Laravel\Mcp\Request $request): Laravel\Mcp\Response
    {
        throw new RuntimeException('ledger dsn secret-hunter2');
    }
}
/** The host's own middleware on an MCP route: a dependency that fails, and a workspace that is not found. */
class HostLedgerOffline
{
    public function handle(Illuminate\Http\Request $request, Closure $next): mixed
    {
        throw new RuntimeException('ledger dsn secret-hunter2');
    }
}
class HostLedgerClosed
{
    public function handle(Illuminate\Http\Request $request, Closure $next): mixed
    {
        throw new RuntimeException('ledger_closed');
    }
}
class HostMissingWorkspace
{
    public function handle(Illuminate\Http\Request $request, Closure $next): mixed
    {
        throw new Illuminate\Database\Eloquent\ModelNotFoundException;
    }
}
class HostPageLayoutsProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(PageLayouts::class, HostPageLayouts::class);
    }
}
/** An account mail through the kit's mail views (FluentMailMessage), for the operator checks at send time. */
class HostOperatorNote extends Illuminate\Notifications\Notification
{
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): Tey\Kit\Mail\FluentMailMessage
    {
        return (new Tey\Kit\Mail\FluentMailMessage)->subject('Your statement')->paragraph('Your statement is ready.');
    }
}
/** A guest's mail (an on-demand recipient), with an optional Bcc copy. */
class HostGuestNote extends Illuminate\Notifications\Notification
{
    public function __construct(private readonly ?string $bcc = null) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): Tey\Kit\Mail\FluentMailMessage
    {
        $mail = (new Tey\Kit\Mail\FluentMailMessage)->external()->subject('Your report')->paragraph('Your report is ready.');

        return $this->bcc === null ? $mail : $mail->bcc($this->bcc);
    }
}
/** A host with brand_mail off that loads the kit's mail views itself, in its provider's boot(), to send per message with as(). */
class HostAppendsMailViews extends ServiceProvider
{
    public function boot(): void
    {
        Tey\Kit\Mail\FluentMailMessage::appendMailPath(dirname(__DIR__).'/src/Features/../../resources/views/mail');
    }
}
/** The same, appended only once every provider has booted (after the kit's own boot()). */
class HostAppendsMailViewsLate extends ServiceProvider
{
    public function register(): void
    {
        $this->app->booted(fn () => Tey\Kit\Mail\FluentMailMessage::appendMailPath(dirname(__DIR__).'/resources/views/mail'));
    }
}
function health(Application $app): ?string
{
    try {
        $app['events']->dispatch(new DiagnosingHealth);
    } catch (RuntimeException $error) {
        return $error->getMessage();
    }

    return null;
}
function listening(Application $app, string $event, string $listener): bool
{
    foreach ($app['events']->getListeners($event) as $closure) {
        $reflection = new ReflectionFunction($closure);
        if (str_contains(serialize(array_keys($reflection->getStaticVariables())), 'listener') && in_array($listener, array_map(fn ($v) => is_string($v) ? $v : '', $reflection->getStaticVariables()), true)) {
            return true;
        }
    }

    return false;
}

try {
    // A host that adopted only core, with its own tenancy and its own migrations.
    $core = host(['core']);
    check(health($core) === null, 'core-only: /up reads no table by default (kit.health.deep off), so a missing app_meta leaves it up');
    $core['config']->set('kit.health.deep', true);
    check(health($core) !== null && str_contains(health($core), 'app_meta') && ! str_contains(health($core), 'workspaces'), 'core-only with kit.health.deep: /up asks for core\'s app_meta and for no workspace table');
    $core['db']->connection()->getSchemaBuilder()->create('users', fn ($t) => $t->id());
    $core['db']->connection()->getSchemaBuilder()->create('app_meta', fn ($t) => $t->string('key'));
    check(health($core) === null, 'core-only: /up is healthy without workspaces, memberships or roles');
    check($core['config']->get('mail.from') === ['address' => 'host@example.test', 'name' => 'Host Own Name'] && $core['config']->get('mail.reply_to') === null, 'core-only: mail.from and mail.reply_to are the host\'s');
    check(! listening($core, NoPendingMigrations::class, CatalogSync::class), 'core-only: CatalogSync is not registered');

    // A registered refusal below 500 is expected and never reported; an unregistered code, or one registered as 5xx, still is.
    $core->make(Registry::class)->errors(['bench_unavailable' => 404, 'ledger_offline' => 503]);
    Facade::setFacadeApplication($core);
    $exceptions = Exceptions::fake();
    report(new RuntimeException('bench_unavailable'));
    report(new RuntimeException('not_a_registered_code'));
    report(new RuntimeException('ledger_offline'));
    $reported = array_map(fn (Throwable $e): string => $e->getMessage(), $exceptions->reported());
    check($reported === ['not_a_registered_code', 'ledger_offline'], 'core-only: a registered 4xx refusal is not reported; an unregistered code and a registered 5xx code are');

    // A host with its own tenancy that adopted core and shell: the shell's generated layout, with no session, workspace or access provider.
    $shell = host(['core', 'shell']);
    check($shell->getProvider(ShellProvider::class) !== null && $shell->getProvider(SessionUiProvider::class) === null && $shell->getProvider(WorkspacesProvider::class) === null && $shell->getProvider(AccessProvider::class) === null, 'core+shell: only the core and shell providers register');
    check(! str_contains((string) health($shell), 'workspaces') && array_map(fn ($route) => $route->uri(), $shell['router']->getRoutes()->getRoutes()) === array_map(fn ($route) => $route->uri(), $core['router']->getRoutes()->getRoutes()) && ! $shell->bound(LoginResponse::class), 'core+shell: no workspace table, no kit routes beyond core-only\'s, no Fortify');

    // kit.features is the only source. Unset, nothing registers, even beside install history and an app id (what 0.17 read), and the error is logged once per process.
    $log = fn (Application $app): string => (string) @file_get_contents($app->storagePath('logs/laravel.log'));
    $history = ['.mod-maintenance/installed/'.hash('sha256', 'tey/kit:core').'.json' => '{"name":"tey/kit:core"}', 'config/kit-lifecycle.php' => "<?php return ['app_id' => 'host'];"];
    $unset = host(null, ['app_id' => 'host'], [], null, $history);
    check($unset->getProvider(CoreProvider::class) === null && ! $unset->bound(Registry::class), 'kit.features unset: no feature registers, beside install history and an app id');
    check(substr_count($log($unset), FeaturesServiceProvider::UNSET) === 1 && str_contains($log($unset), '.ERROR: '), 'kit.features unset: the error is logged');
    check($log(host(null)) === '', 'it is logged once per process: a second unset app logs nothing');
    (new ReflectionProperty(FeaturesServiceProvider::class, 'unsetLogged'))->setValue(null, false);
    // Nothing adopted: no health listener at all.
    $none = host([]);
    check($none->getProvider(CoreProvider::class) === null && substr_count($log($none), FeaturesServiceProvider::UNSET) === 1, 'an empty kit.features is unset too: nothing registers, and the error is logged');
    check(health($none) === null && $none['config']->get('mail.reply_to') === null, 'no features: /up is healthy and mail is untouched');
    check(get_class($unset->make('migrator')) === Migrator::class && get_class($none->make('migrator')) === Migrator::class, 'no features: the app keeps its own migrator, never the kit\'s');
    check(host(['core'])->make('migrator') instanceof PackageMigrator, 'a listed feature: the migrator is the kit\'s');

    $config = host(['core', 'workspaces'], [], [], null, ['.mod-maintenance/installed/'.hash('sha256', 'tey/kit:access').'.json' => '{"name":"tey/kit:access"}']);
    check($config->getProvider(WorkspacesProvider::class) !== null && $config->getProvider(AccessProvider::class) === null && $config->make(Registry::class)->adopts('workspaces') && ! $config->make(Registry::class)->adopts('access'), 'kit.features alone decides: the listed features register and nothing else');
    check($config['config']->get('kit.workspaces.adopt') === null && $config['config']->get('kit.access.adopt') === null && host(['core'], ['workspaces' => ['adopt' => true], 'access' => ['adopt' => true]])['config']->get('kit.workspaces.adopt') === true, 'the adopt flags are kit.workspaces.adopt and kit.access.adopt as configured, never read from a record');

    // kit:cache and kit:clear stay registered, still run by optimize and optimize:clear, and do nothing.
    $before = scandir($config->bootstrapPath('cache'));
    $kernel = $config->make(Kernel::class);
    check($kernel->call('kit:cache') === 0 && str_contains($kernel->output(), CacheCommand::NOTHING) && $kernel->call('kit:clear') === 0 && str_contains($kernel->output(), CacheCommand::NOTHING), 'kit:cache and kit:clear succeed and say there is nothing to cache since 0.18');
    check(scandir($config->bootstrapPath('cache')) === $before, 'kit:cache writes nothing');
    check((ServiceProvider::$optimizeCommands['kit'] ?? null) === 'kit:cache' && (ServiceProvider::$optimizeClearCommands['kit'] ?? null) === 'kit:clear', 'optimize runs kit:cache and optimize:clear runs kit:clear');

    // The explicit opt-in applies the brand without session-ui.
    $opt = host(['core'], ['brand_mail' => true]);
    check($opt['config']->get('mail.from.name') !== 'Host Own Name', 'brand_mail => true applies the brand to mail on a core-only host');

    // Full adoption keeps today's behaviour.
    $full = host(['core', 'workspaces', 'access', 'settings', 'session-ui', 'workspace-ui']);
    check(health($full) === null, 'full adoption: /up is up with no table at all while kit.health.deep is off');
    check(($full->make('kit.database-problems'))() === ['the table users is missing', 'the table workspaces is missing', 'the table workspace_memberships is missing', 'the table roles is missing', 'the table app_meta is missing', 'the table signed_in_devices is missing'], 'full adoption: kit:preflight is given every missing table to fail on, with kit.health.deep off');
    $full['config']->set('kit.health.deep', true);
    $message = health($full);
    $full['config']->set('kit.health.deep', false);
    check($message !== null && str_contains($message, 'the table workspaces is missing') && str_contains($message, 'workspace_memberships') && str_contains($message, 'roles') && str_contains($message, 'app_meta'), 'full adoption with kit.health.deep: the health checks name every table');
    // Unset brand_mail with the brand still at its placeholders: mail stays the host's, and /up never fails on placeholders (a default never takes /up red).
    check($full['config']->get('mail.from.name') === 'Host Own Name', 'full adoption with an unfilled brand: mail stays the host\'s');
    check($message === null || ! str_contains($message, 'brand'), 'full adoption with an unfilled brand: /up does not fail on brand placeholders');
    // With the brand filled in, session-ui applies it to mail.
    $filled = host(['core', 'workspaces', 'access', 'settings', 'session-ui', 'workspace-ui'], ['brand' => ['logomark' => '/mark.svg', 'accent' => '#0f766e', 'hello_email' => 'hi@acme.test', 'support_email' => 'help@acme.test', 'privacy_email' => 'privacy@acme.test', 'mail_from_address' => 'mail@acme.test', 'legal_name' => 'Acme Ltd', 'postal_address' => '2 Real Road', 'terms_url' => '/legal/terms', 'privacy_url' => '/legal/privacy']], [], 'Acme');
    check($filled['config']->get('mail.from.name') !== 'Host Own Name' && $filled['config']->get('mail.reply_to') !== null, 'full adoption with a filled brand: the brand is applied to mail');
    // Terms and Privacy set to null on purpose (an app with no such pages) are a choice, not placeholders: mail is branded, its footer carries the postal
    // address, and an opted-in /up stays green. Left out of config/brand.php, the kit's '/terms' and '/privacy' still are placeholders.
    $real = ['logomark' => '/mark.svg', 'accent' => '#0f766e', 'hello_email' => 'hi@acme.test', 'support_email' => 'help@acme.test', 'privacy_email' => 'privacy@acme.test', 'mail_from_address' => 'mail@acme.test', 'legal_name' => 'Acme Ltd', 'postal_address' => '2 Real Road'];
    $hidden = host(['core', 'workspaces', 'access', 'settings', 'session-ui', 'workspace-ui'], ['brand' => [...$real, 'terms_url' => null, 'privacy_url' => null]], [], 'Acme');
    check(Brand::placeholders() === [] && $hidden['config']->get('mail.from.name') === 'Acme' && $hidden['config']->get('mail.brand.address') === '2 Real Road' && $hidden['config']->get('mail.brand.mail_credit') === 'Acme, by Acme Ltd', 'terms_url and privacy_url set to null: no placeholders, mail is branded and its footer carries the postal address and the credit');
    check(array_column(Brand::webFooter()['links'], 'label') === ['Privacy requests'], 'terms_url and privacy_url set to null: the web footer leaves both links out');
    $optIn = host(['core', 'workspaces', 'access', 'settings', 'session-ui', 'workspace-ui'], ['brand_mail' => true, 'brand' => [...$real, 'terms_url' => null, 'privacy_url' => null, 'privacy_email' => null]], [], 'Acme');
    $message = health($optIn);
    check($message === null || ! str_contains($message, 'brand'), 'brand_mail => true with the legal links and privacy address set to null: /up does not fail on brand placeholders');
    $unset = host(['core', 'workspaces', 'access', 'settings', 'session-ui', 'workspace-ui'], ['brand' => $real], [], 'Acme');
    check(Brand::placeholders() === ['brand.terms_url', 'brand.privacy_url'] && $unset['config']->get('mail.from.name') === 'Host Own Name', 'terms_url and privacy_url left out of config/brand.php stay placeholders, and mail stays the host\'s');
    $nulls = host(['core'], ['brand' => ['logomark' => null, 'accent' => null, 'mail_from_address' => null] + $real], [], 'Acme');
    check(Brand::placeholders() === ['brand.logomark', 'brand.accent', 'brand.mail_from_address', 'brand.terms_url', 'brand.privacy_url'], 'a null logomark, accent or sender address is still a placeholder: only the parts the footers and mail leave out may be null on purpose');
    // /up through the HTTP kernel, as Laravel's health route serves it, runs no query by default: on a full adoption with the database session driver
    // and cache store, and none of their tables. With kit.health.deep on, the same request reads the tables and reports down.
    $quiet = host(['core', 'workspaces', 'access', 'settings', 'session-ui', 'workspace-ui', 'shell']);
    $quiet['config']->set(['session.driver' => 'database', 'cache.default' => 'database', 'cache.stores.database' => ['driver' => 'database', 'table' => 'cache', 'connection' => null, 'lock_connection' => null]]);
    $quiet['router']->get('/up', Illuminate\Foundation\Http\HealthCheck::class);
    $quiet['router']->getRoutes()->refreshNameLookups();
    $queries = [];
    $quiet['db']->listen(function ($query) use (&$queries): void {
        $queries[] = $query->sql;
    });
    $up = fn (): int => $quiet->make(Illuminate\Contracts\Http\Kernel::class)->handle(Illuminate\Http\Request::create('https://host.test/up'))->getStatusCode();
    $status = $up();
    check($status === 200 && $queries === [], '/up answers 200 and runs no query by default ('.$status.', '.count($queries).' queries: '.implode('; ', $queries).')');
    $quiet['config']->set('kit.health.deep', true);
    $status = $up();
    check($status === 500 && array_filter($queries, fn (string $sql): bool => str_contains($sql, "'users'")) !== [], 'with kit.health.deep, /up queries the tables and answers 500 while they are missing ('.$status.', '.count($queries).' queries)');
    // In production, /up never judges the operator (legal name, postal address, support contact): the address may be saved in Settings › Platform mail, which only
    // the database knows. kit:preflight and send time judge it, with the saved row. A migrated app: the settings table exists, and PlatformMail hasn't yet cached
    // whether it does, so a check that read the saved row would query.
    $operatorApp = function (array $config, ?string $saved = null): array {
        $app = host(['core', 'workspaces', 'access', 'settings', 'session-ui', 'workspace-ui', 'shell'], $config, [], 'Acme');
        $app['env'] = 'production';
        $app['config']->set(['mail.default' => 'array', 'mail.mailers.array' => ['transport' => 'array']]);
        // Blade's component tags in the mail views ask the app for its namespace, which it reads from composer.json.
        file_put_contents($app->basePath('composer.json'), json_encode(['autoload' => ['psr-4' => ['App\\' => 'app/']]]));
        $app['db']->connection()->getSchemaBuilder()->create('settings', function (Illuminate\Database\Schema\Blueprint $table): void {
            $table->string('group');
            $table->string('name');
            $table->boolean('locked')->default(false);
            $table->json('payload');
            $table->timestamps();
        });
        if ($saved !== null) {
            $app['db']->table('settings')->insert(['group' => 'kit', 'name' => 'mail.platform', 'locked' => false, 'payload' => json_encode(['mailing_address' => $saved, 'credit_text' => null])]);
        }
        (new ReflectionProperty(PlatformMail::class, 'migrated'))->setValue(null, null);
        $app['router']->get('/up', Illuminate\Foundation\Http\HealthCheck::class);
        $app['router']->getRoutes()->refreshNameLookups();
        $queries = [];
        $app['db']->listen(function ($query) use (&$queries): void {
            $queries[] = $query->sql;
        });
        $status = $app->make(Illuminate\Contracts\Http\Kernel::class)->handle(Illuminate\Http\Request::create('https://host.test/up'))->getStatusCode();
        $upQueries = $queries;
        $send = function () use ($app): string {
            try {
                (new Illuminate\Notifications\AnonymousNotifiable)->route('mail', 'client@example.test')->notifyNow(new HostOperatorNote);
            } catch (Throwable $error) {
                return $error->getMessage();
            }
            $messages = iterator_to_array($app['mailer']->getSymfonyTransport()->messages());

            return $messages === [] ? '' : (string) end($messages)->getOriginalMessage()->getHtmlBody();
        };

        return [$app, $status, $upQueries, $send];
    };
    $operator = [...$real, 'terms_url' => null, 'privacy_url' => null, 'postal_address' => null];
    [$app, $status, $queries, $send] = $operatorApp(['brand_mail' => true, 'brand' => $operator], '9 Saved Lane, Springfield');
    $html = $send();
    check($status === 200 && $queries === [], 'production, brand_mail true, postal_address null and the address saved in Settings: /up answers 200 with no query ('.$status.', '.count($queries).' queries: '.implode('; ', $queries).')');
    check(str_contains($html, '9 Saved Lane, Springfield') && ! str_contains($html, 'Mail refused') && ($app->make('kit.mail-problems'))() === [], 'the same app sends account mail with the saved address in its footer, and kit:preflight names no mail problem');
    [$app, $status, $queries, $send] = $operatorApp(['brand' => $operator], '9 Saved Lane, Springfield');
    $html = $send();
    check($status === 200 && $queries === [] && $app['config']->get('mail.from.name') === 'Acme' && str_contains($html, '9 Saved Lane, Springfield'), 'brand_mail unset, postal_address null and the address saved in Settings: branded mail is on (the operator\'s keys never switch it off), /up 200 with no query, the saved address in the footer');
    $preflight = function (Application $app): string {
        $app->make(Kernel::class)->call('kit:preflight', ['--ci' => true, '--skip' => ['database']]);

        return $app->make(Kernel::class)->output();
    };
    [$app, $status, $queries, $send] = $operatorApp(['brand_mail' => true, 'brand' => [...$operator, 'postal_address' => '2 Real Road', 'legal_name' => null]]);
    $refused = $send();
    check($status === 200 && $queries === [] && ($app->make('kit.mail-problems'))() === ['no legal name (kit.brand.legal_name)'] && str_contains($refused, 'Mail refused') && str_contains($refused, 'no legal name'), 'a truly missing legal name: /up answers 200 with no query, kit:preflight\'s probe names it, and account mail is refused at send time');
    check(str_contains($preflight($app), 'Mail footer: no legal name (kit.brand.legal_name). Set it in config/brand.php.'), 'with branded mail on, kit:preflight fails on it and says to set it in config/brand.php');
    [$app, $status, $queries, $send] = $operatorApp(['brand' => [...$operator, 'postal_address' => '2 Real Road', 'legal_name' => null]]);
    check($app['config']->get('mail.from.name') === 'Acme' && str_contains($send(), 'Mail refused'), 'brand_mail unset with a missing legal name: branded mail stays on and refuses, never falling back to the host\'s unbranded mail');
    // brand_mail off, but the host puts the kit's mail views on mail.markdown.paths itself (to send per message with as()): the kit's own platform mail then
    // renders the kit's footer, from a mail.brand that only brand_mail fills, and production refuses it, so kit:preflight fails on it. Without the append,
    // the host's own mail is untouched and preflight names nothing.
    $empty = ['no legal name (kit.brand.legal_name)', 'no postal address (kit.brand.postal_address)', 'no support contact (kit.brand.support_email or kit.brand.support_url)'];
    [$app] = $operatorApp(['brand_mail' => false, 'brand' => [...$operator, 'postal_address' => '2 Real Road']]);
    check(($app->make('kit.mail-problems'))() === [] && ! str_contains($preflight($app), 'Mail footer:'), 'production, brand_mail false and the kit\'s mail views not loaded: kit:preflight names no mail footer problem');
    Tey\Kit\Mail\FluentMailMessage::appendMailPath(dirname(__DIR__).'/src/Features/../../resources/views/mail');
    $output = $preflight($app);
    $fix = 'The kit\'s mail views are loaded with kit.brand_mail off, so the footer reads an empty mail.brand: fill config/brand.php and set config([\'mail.brand\' => Brand::mail()]) in a provider\'s boot(), or turn kit.brand_mail on.';
    check(($app->make('kit.mail-problems'))() === $empty && str_contains($output, 'Mail footer: no legal name (kit.brand.legal_name). '.$fix) && ! str_contains($output, 'Set it in config/brand.php.'), 'production, brand_mail false with the kit\'s mail views appended by the host (FluentMailMessage::appendMailPath) and an empty footer: kit:preflight fails on it, saying to set mail.brand or turn brand_mail on');
    $app['env'] = 'local';
    $output = $preflight($app);
    $app['env'] = 'production';
    check(str_contains($output, 'its footer has no legal name (kit.brand.legal_name). '.$fix), 'outside production, the same host gets the warning with the same fix');
    $app['config']->set('mail.brand', Brand::mail());
    check(($app->make('kit.mail-problems'))() === [], 'the same host with mail.brand set from its complete config/brand.php (Brand::mail()): kit:preflight names no mail footer problem');

    // "Stop these emails" wherever the kit's mail views are loaded: a host with brand_mail off that appends them gets the stop link, the skip and List-Unsubscribe
    // (the listener, the kit.mail.stop route, the kit:: page and kit:mail:suppress), each registered once; a host that doesn't load them gets none of the four.
    $stopHost = function (array $config, array $providers): Application {
        // Artisan keeps its commands' registrations across apps in one process: forgotten, each host lists only what it registered itself.
        Illuminate\Console\Application::forgetBootstrappers();
        // A core-only host registers no workspace mail identity or saved footer; an earlier host's (settings) are static, so they go too.
        Tey\Kit\Mail\FluentMailMessage::resolveIdentityUsing(null);
        Tey\Kit\Mail\FluentMailMessage::platformFooterUsing(null);
        $app = host(['core'], $config, $providers, 'Acme');
        $app['env'] = 'local';
        $app['config']->set(['app.url' => 'https://host.test', 'mail.default' => 'array', 'mail.mailers.array' => ['transport' => 'array']]);
        file_put_contents($app->basePath('composer.json'), json_encode(['autoload' => ['psr-4' => ['App\\' => 'app/']]]));
        (require dirname(__DIR__).'/database/migrations/core/2026_12_25_000103_create_mail_suppressions_table.php')->up();
        Tey\Kit\Mail\MailSuppressions::forget();
        $app['router']->getRoutes()->refreshNameLookups();

        return $app;
    };
    $wiring = fn (Application $app): array => [
        count(array_filter($app['router']->getRoutes()->getRoutes(), fn ($route): bool => $route->getName() === Tey\Kit\Mail\MailSuppressions::ROUTE)),
        count(array_filter($app['events']->getRawListeners()[Illuminate\Mail\Events\MessageSending::class] ?? [], fn (mixed $listener): bool => $listener === [Tey\Kit\Mail\MailSuppressions::class, 'handle'])),
        array_key_exists('kit:mail:suppress', $app->make(Kernel::class)->all()),
        $app['view']->exists('kit::mail-stop'),
    ];
    $guestSend = function (Application $app, string $to, ?string $bcc = null): ?Symfony\Component\Mime\Email {
        $before = count($app['mailer']->getSymfonyTransport()->messages());
        (new Illuminate\Notifications\AnonymousNotifiable)->route('mail', $to)->notifyNow(new HostGuestNote($bcc));
        $messages = iterator_to_array($app['mailer']->getSymfonyTransport()->messages());

        return count($messages) > $before ? end($messages)->getOriginalMessage() : null;
    };
    $plainHost = $stopHost(['brand_mail' => false], []);
    check($wiring($plainHost) === [0, 0, false, false], 'brand_mail false and the kit\'s mail views not loaded: no stop listener, route, page or kit:mail:suppress (got '.json_encode($wiring($plainHost)).')');
    foreach (['in its provider\'s boot()' => HostAppendsMailViews::class, 'once every provider has booted' => HostAppendsMailViewsLate::class] as $when => $provider) {
        $stopApp = $stopHost(['brand_mail' => false], [$provider]);
        check($wiring($stopApp) === [1, 1, true, true], "brand_mail false, the kit's mail views appended {$when}: the stop listener, route, page and kit:mail:suppress are each registered once (got ".json_encode($wiring($stopApp)).')');
        $mail = $guestSend($stopApp, 'client@example.test');
        preg_match('~href="(https://host\.test/mail/stop\?[^"]+)"~', html_entity_decode((string) $mail?->getHtmlBody()), $link);
        check(($link[1] ?? '') !== '' && $mail->getHeaders()->getHeaderBody('List-Unsubscribe') === '<'.$link[1].'>' && $mail->getHeaders()->getHeaderBody('List-Unsubscribe-Post') === 'List-Unsubscribe=One-Click', "{$when}: a guest mail carries the signed stop link and List-Unsubscribe with one-click POST");
        $stopped = [];
        $stopApp['events']->listen(Tey\Kit\Mail\MailStopped::class, function (Tey\Kit\Mail\MailStopped $event) use (&$stopped): void {
            $stopped[] = [$event->addresses, $event->cancelled];
        });
        Tey\Kit\Mail\MailSuppressions::suppress('host@example.test', 'client@example.test');
        check($guestSend($stopApp, 'client@example.test') === null && $stopped === [[['client@example.test'], true]], "{$when}: once that address stopped the sender, its guest mail is skipped and MailStopped says nothing was sent");
        // A stopped To with a Bcc copy still present: the message goes to the Bcc alone, and MailStopped says so (cancelled false), so an app that records the
        // send must count the To as not delivered.
        $mail = $guestSend($stopApp, 'client@example.test', 'records@host.test');
        check($mail !== null && $mail->getTo() === [] && array_map(fn ($a) => $a->getAddress(), $mail->getBcc()) === ['records@host.test'] && end($stopped) === [['client@example.test'], false], "{$when}: a stopped To with a Bcc still goes, to the Bcc only, and MailStopped reports the To skipped with cancelled false");
        check($stopApp->make(Kernel::class)->call('kit:mail:suppress', ['address' => 'other@example.test', '--sender' => 'host@example.test']) === 0 && Tey\Kit\Mail\MailSuppressions::suppressed('host@example.test', 'other@example.test'), "{$when}: kit:mail:suppress runs");
    }
    $brandedStop = $stopHost(['brand_mail' => true], [HostAppendsMailViews::class]);
    check($wiring($brandedStop) === [1, 1, true, true], 'brand_mail true with the views also appended by the host: each of the four still registered once (got '.json_encode($wiring($brandedStop)).')');

    // Nothing the kit schedules runs by default, and each runs on the pace its config names (schedule:list, as an app's scheduler reads it).
    $listed = function (Application $app): array {
        $output = new Symfony\Component\Console\Output\BufferedOutput;
        $app->make(Kernel::class)->call('schedule:list', [], $output);
        $lines = array_filter(explode("\n", $output->fetch()), fn (string $line): bool => str_contains($line, 'kit:mail-domains:recheck') || str_contains($line, 'inertia-notifications:send-digests'));

        return array_values(array_map(fn (string $line): string => trim(preg_replace('/\s+/', ' ', preg_replace('/[\s.]+Next Due:.*$/', '', $line))), $lines));
    };
    $centre = ['enabled' => true, 'preferences' => true];
    $package = [InertiaUI\Notifications\NotificationsServiceProvider::class];
    $scheduling = ['core', 'workspaces', 'access', 'settings', 'session-ui', 'workspace-ui', 'shell'];
    check($listed(host($scheduling, ['notification_centre' => $centre], $package)) === [], 'by default schedule:list shows neither the mail-domain re-check nor the digests, with the notification centre\'s preferences on');
    check($listed(host($scheduling, ['notification_centre' => $centre + ['digests' => 'daily'], 'mail_identity' => ['recheck' => 'hourly']], $package)) === ['0 * * * * php artisan kit:mail-domains:recheck', '0 0 * * * php artisan inertia-notifications:send-digests'], 'kit.mail_identity.recheck hourly and kit.notification_centre.digests daily: schedule:list shows each at its pace');
    check($listed(host($scheduling, ['notification_centre' => $centre + ['digests' => 'hourly'], 'mail_identity' => ['recheck' => 'daily']], $package)) === ['0 0 * * * php artisan kit:mail-domains:recheck', '0 * * * * php artisan inertia-notifications:send-digests'], 'kit.mail_identity.recheck daily and kit.notification_centre.digests hourly: schedule:list shows each at its pace');
    check($listed(host($scheduling, ['notification_centre' => ['enabled' => true, 'digests' => 'hourly']], $package)) === [], 'kit.notification_centre.digests without preferences schedules nothing');
    $refusal = function (array $config) use ($scheduling, $package): string {
        try {
            host($scheduling, $config, $package);
        } catch (InvalidArgumentException $error) {
            return $error->getMessage();
        }

        return 'booted';
    };
    foreach (['everyTenMinutes', 'everyMinute', '*/10 * * * *', 'weekly', true] as $pace) {
        check(str_starts_with($refusal(['mail_identity' => ['recheck' => $pace]]), 'kit.mail_identity.recheck is '.json_encode($pace).': set it to null (off), \'hourly\' or \'daily\'.'), 'kit.mail_identity.recheck '.json_encode($pace).' refuses to boot');
        check(str_starts_with($refusal(['notification_centre' => $centre + ['digests' => $pace]]), 'kit.notification_centre.digests is '.json_encode($pace).': set it to null (off), \'hourly\' or \'daily\'.'), 'kit.notification_centre.digests '.json_encode($pace).' refuses to boot');
    }

    check(str_starts_with((string) (function (): string {
        try {
            host(['core'], ['media' => ['prune_schedule' => 'nightly']], [KitServiceProvider::class]);
        } catch (InvalidArgumentException $error) {
            return $error->getMessage();
        }

        return 'booted';
    })(), 'kit.media.prune_schedule is "nightly":'), 'a malformed kit.media.prune_schedule refuses to boot');
    check(host(['core'], ['media' => ['prune_schedule' => '*/5 * * * *']], [KitServiceProvider::class]) instanceof Application, 'a valid kit.media.prune_schedule boots, whatever its pace');

    // The mcp feature gives kit:preflight its advisory: the default instructions while the app words none, nothing once it does.
    $mcp = host(['core', 'workspaces', 'access', 'settings', 'mcp'], [], [Laravel\Passport\PassportServiceProvider::class, McpServiceProvider::class], 'Acme');
    $advice = fn (Application $app): ?string => ($app->make('kit.mcp-default-instructions'))();
    check(str_starts_with((string) $advice($mcp), 'Tools for Acme, covering its settings.') && ! $full->bound('kit.mcp-default-instructions'), 'with mcp adopted, kit:preflight is given the default instructions to advise on ('.$advice($mcp).'); without mcp, nothing');
    $mcp['config']->set('kit.mcp.server.instructions', 'Acme decks and slides.');
    check($advice($mcp) === null, 'with the app\'s own MCP instructions, kit:preflight has nothing to advise');
    check(listening($full, NoPendingMigrations::class, CatalogSync::class), 'full adoption: CatalogSync is registered');
    // A migrate on a cold cache (the workspace columns not cached, so Cache::forget answers false): the cache listener must not stop the event,
    // or CatalogSync never runs and a deploy silently skips new roles and permissions.
    $sync = new class
    {
        public int $runs = 0;

        public function handle(object $event): void
        {
            $this->runs++;
        }
    };
    $full->instance(CatalogSync::class, $sync);
    $full['cache']->forget('kit-workspace-columns');
    $full['events']->dispatch(new MigrationsEnded('up'));
    check($sync->runs === 1, 'full adoption: CatalogSync runs after a migrate even with the workspace columns uncached');
    // The kit's home is "/" by default; a host with its own landing page moves it (kit.home) and keeps "/".
    $home = fn (Application $app): array => [tap($app['router']->getRoutes())->refreshNameLookups()->getByName('home')?->uri(), array_values(array_filter(array_map(fn ($route): string => $route->uri(), $app['router']->getRoutes()->getRoutes()), fn (string $uri): bool => $uri === '/'))];
    check($home($full) === ['/', ['/']], 'by default the kit\'s home is "/"');
    $landing = host(['core', 'workspaces', 'access', 'settings', 'session-ui', 'workspace-ui'], ['home' => '/app']);
    check($home($landing) === ['app', []], 'kit.home moves the kit\'s home to /app and leaves "/" to the host\'s own landing page');
    $owns = Blueprint::lineage('session-ui')['feature']['owns'];
    $owned = fn (string $path): bool => array_filter($owns, fn (string $prefix): bool => $path === $prefix || str_starts_with($path, rtrim($prefix, '/').'/')) !== [];
    check(! $owned('resources/js/pages/Welcome/Page.vue') && ! $owned('resources/js/pages/Welcome/Partials/Showcase.vue') && ! $owned('resources/js/pages/Welcome.vue'), 'session-ui does not own a host\'s landing page under pages/Welcome');
    $workspaceOwns = Blueprint::lineage('workspace-ui')['feature']['owns'];
    check($owned('resources/js/pages/Welcome/Timezone/Page.vue') && $owned('resources/js/pages/Welcome/Photo/Page.vue') && ! $owned('resources/js/pages/Welcome/WorkspaceTimezone/Page.vue') && in_array('resources/js/pages/Welcome/WorkspaceTimezone', $workspaceOwns, true), 'it owns only its two workspace-free welcome steps there; workspace-ui owns the workspace-timezone step');
    check($full->getProvider(ShellProvider::class) !== null, 'a kit.features list from before the split (session-ui, no shell) boots with shell');

    // Auth-only: session-ui without workspace-ui. The sign-in pages and the flows around them, and none of the workspace or account pages.
    $auth = host(['core', 'workspaces', 'access', 'session-ui'], [], [FortifyServiceProvider::class]);
    $names = fn (Application $app): array => array_values(array_filter(array_map(fn ($route): ?string => $route->getName(), tap($app['router']->getRoutes())->refreshNameLookups()->getRoutes())));
    check($auth->getProvider(SessionUiProvider::class) !== null && $auth->getProvider(WorkspaceUiProvider::class) === null, 'auth-only: session-ui registers and workspace-ui does not');
    $present = ['login', 'password.request', 'password.reset', 'password.email', 'password.update', 'two-factor.login', 'verification.notice', 'verification.verify', 'focus.welcome', 'focus.welcome.show', 'account.switch', 'avatars.show', 'me.avatar.store'];
    check(array_diff($present, $names($auth)) === [], 'auth-only: the sign-in, password reset, two-factor, verify-email and welcome routes exist ('.implode(', ', array_diff($present, $names($auth))).')');
    $absent = ['home', 'workspaces.dashboard.index', 'short.workspaces.search.index', 'workspaces.search.index', 'workspaces.settings.index', 'workspaces.people.index', 'me.index', 'me.profile', 'me.password', 'focus.no-workspace', 'invitations.show', 'demo.login'];
    check(array_intersect($absent, $names($auth)) === [] && array_diff($absent, $names($full)) === [], 'auth-only: no home, dashboard, search, settings landing, People, account, no-workspace, invitation or demo sign-in route; full adoption has each (workspace-ui\'s since 0.6.0 for the invitation and the demo sign-in)');
    // Security (/me/security) is the one account page an auth-only host has, from session-ui (SecurityRoutes); with workspace-ui it stays where it was, under
    // Account, behind Concierge's active check. Each host has it once: the same methods, paths, controllers and middleware, the crumb under Account or its own root.
    $security = fn (Application $app): array => array_values(array_map(fn ($route): string => implode('|', $route->methods()).' '.$route->uri().' '.$route->getActionName().' '.implode(',', $route->gatherMiddleware()), array_filter($app['router']->getRoutes()->getRoutes(), fn ($route): bool => str_starts_with($route->uri(), 'me/security'))));
    $expected = fn (string $middleware): array => array_map(fn (string $route): string => str_replace('{mw}', $middleware, $route), [
        'GET|HEAD me/security Tey\\Kit\\Features\\SessionUi\\Http\\SecurityController@show web,{mw}',
        'POST me/security/two-factor Tey\\Kit\\Features\\SessionUi\\Http\\TwoFactorController@store web,{mw},throttle:10,1',
        'PUT me/security/two-factor Tey\\Kit\\Features\\SessionUi\\Http\\TwoFactorController@update web,{mw},throttle:10,1',
        'DELETE me/security/two-factor Tey\\Kit\\Features\\SessionUi\\Http\\TwoFactorController@destroy web,{mw},throttle:10,1',
        'POST me/security/recovery-codes Tey\\Kit\\Features\\SessionUi\\Http\\RecoveryCodesController@store web,{mw},throttle:10,1',
        'DELETE me/security/sessions Tey\\Kit\\Features\\SessionUi\\Http\\SessionsController@destroy web,{mw},throttle:10,1',
        'DELETE me/security/devices/{device} Tey\\Kit\\Features\\SessionUi\\Http\\DevicesController@destroy web,{mw},throttle:10,1',
        'PATCH me/security/passkeys/{key} Tey\\Kit\\Features\\SessionUi\\Http\\PasskeysController@update web,{mw},throttle:10,1',
        'DELETE me/security/passkeys/{key} Tey\\Kit\\Features\\SessionUi\\Http\\PasskeysController@destroy web,{mw},throttle:10,1',
    ]);
    check($security($full) === $expected('auth:web,concierge.active'), 'with workspace-ui, Security\'s routes are as in 0.136.0, each once'.($security($full) === $expected('auth:web,concierge.active') ? '' : ': '.json_encode($security($full))));
    check($security($auth) === $expected('auth:web,concierge.active'), 'auth-only (with workspaces): session-ui serves Security\'s routes, each once, behind Concierge\'s active check'.($security($auth) === $expected('auth:web,concierge.active') ? '' : ': '.json_encode($security($auth))));
    $crumb = fn (Application $app): ?string => $app->make(Glhd\Gretel\Registry::class)->get(tap($app['router']->getRoutes())->refreshNameLookups()->getByName('me.security'))?->parent?->resolve([], $app->make(Glhd\Gretel\Registry::class))?->name;
    check($crumb($full) === 'me.index' && $crumb($auth) === null, 'Security\'s crumb sits under Account with workspace-ui, and is its own root auth-only');
    // The account home (/me, Profile and its clock, Password): workspace-ui's as before, and on an auth-only host only with `kit.routes.session-ui.account` on,
    // the same routes (AccountRoutes) with Security under Account. With workspace-ui the switch would switch nothing, so it stops the boot.
    $account = fn (Application $app): array => array_values(array_map(fn ($route): string => implode('|', $route->methods()).' '.$route->uri().' '.$route->getName().' '.$route->getActionName().' '.implode(',', $route->gatherMiddleware()), array_filter($app['router']->getRoutes()->getRoutes(), fn ($route): bool => preg_match('#^me(/profile(/clock)?|/password)?$#', $route->uri()) === 1)));
    $accountExpected = fn (string $middleware): array => array_map(fn (string $route): string => str_replace('{mw}', $middleware, $route), [
        'GET|HEAD me me.index Tey\\Kit\\Features\\SessionUi\\Http\\PersonalSectionsController@index web,{mw}',
        'GET|HEAD me/profile me.profile Tey\\Kit\\Features\\SessionUi\\Http\\ProfileController@show web,{mw}',
        'PUT me/profile/clock  Tey\\Kit\\Features\\SessionUi\\Http\\ClockController@update web,{mw},throttle:30,1',
        'GET|HEAD me/password me.password Tey\\Kit\\Features\\SessionUi\\Http\\PasswordController@show web,{mw}',
    ]);
    check($account($full) === $accountExpected('auth:web,concierge.active') && $account($auth) === [], 'with workspace-ui the account home\'s routes are as before; auth-only they are absent by default'.($account($full) === $accountExpected('auth:web,concierge.active') ? '' : ': '.json_encode($account($full))));
    $coreAccount = host(['core', 'shell', 'session-ui'], ['routes' => ['session-ui' => ['account' => true]]], [FortifyServiceProvider::class]);
    $authAccount = host(['core', 'workspaces', 'access', 'session-ui'], ['routes' => ['session-ui' => ['account' => true]]], [FortifyServiceProvider::class]);
    check($account($coreAccount) === $accountExpected('auth:web') && $account($authAccount) === $accountExpected('auth:web,concierge.active'), 'kit.routes.session-ui.account on: session-ui serves the same account routes, behind Concierge\'s active check only with workspaces'.($account($coreAccount) === $accountExpected('auth:web') ? '' : ': '.json_encode($account($coreAccount))));
    check($security($coreAccount) === $expected('auth:web') && $crumb($coreAccount) === 'me.index' && $crumb($authAccount) === 'me.index', 'and Security\'s routes are unchanged, its crumb now under Account');
    $root = fn (Application $app): ?string => $app->make(Glhd\Gretel\Registry::class)->get(tap($app['router']->getRoutes())->refreshNameLookups()->getByName('me.index'))?->parent?->resolve([], $app->make(Glhd\Gretel\Registry::class))?->name;
    check($root($coreAccount) === null && $root($full) === 'home', 'Account is its own root there (no kit home), and under the kit\'s home with workspace-ui');
    foreach (['full adoption' => $full, 'auth-only' => $auth, 'auth-only with the account home' => $coreAccount] as $label => $app) {
        $keys = array_map(fn ($route): string => implode('|', $route->methods()).' '.$route->uri(), $app['router']->getRoutes()->getRoutes());
        check(count($keys) === count(array_unique($keys)), $label.': no method and path is routed twice');
    }
    check(! in_array('me.welcome.dismiss', $names($auth), true) && ! in_array('me.welcome.dismiss', $names($full), true) && in_array('focus.welcome', $names($full), true), 'the welcome card\'s dismiss route is gone since 0.17 (auth-only and full adoption); /welcome stays');
    check($home($auth) === [null, []], 'auth-only: the kit serves nothing at "/", which stays the host\'s');
    check($auth['config']->get('fortify.home') === '/' && Fortify::redirects('login') === '/' && $full['config']->get('fortify.home') === '/', 'after sign-in Fortify sends the person to kit.home: auth-only the app\'s own home, with workspace-ui the last workspace (else the list)');
    check($full['config']->get('concierge.workspaces.no_workspace_url') === '/no-workspace' && str_contains((string) tap($full['router']->getRoutes())->refreshNameLookups()->getByName('workspaces.index')?->getActionName(), 'WorkspaceController'), 'with workspace-ui: Concierge\'s no-workspace page and the /me/workspaces chooser are as before');
    check($auth['config']->get('concierge.workspaces.no_workspace_url') === '/' && ! str_contains((string) tap($auth['router']->getRoutes())->refreshNameLookups()->getByName('workspaces.index')?->getActionName(), 'WorkspaceController'), 'auth-only: Concierge\'s no-workspace address is kit.home, and /me/workspaces is no chooser');
    $appHome = host(['core', 'workspaces', 'access', 'session-ui'], ['home' => '/app']);
    check($appHome['config']->get('fortify.home') === '/app', 'auth-only: with kit.home set, sign-in lands there');
    try {
        host(['core', 'workspaces', 'access', 'settings', 'session-ui', 'workspace-ui'], ['routes' => ['session-ui' => ['account' => false]]]);
        $refused = null;
    } catch (InvalidArgumentException $e) {
        $refused = $e->getMessage();
        $eager = str_contains($e->getTraceAsString(), 'SessionUiProvider->boot()') && ! str_contains($e->getTraceAsString(), 'FeaturesServiceProvider::registry(');
    }
    check(str_contains((string) $refused, 'kit.routes.session-ui.account is for a host without workspace-ui') && ($eager ?? false), 'with workspace-ui, kit.routes.session-ui.account stops the boot, in session-ui\'s boot() before any Registry is built, so a cached boot stops too ('.($refused ?? 'it booted').')');
    try {
        host(['core', 'shell', 'session-ui'], ['routes' => ['session-ui' => ['account' => true, 'prefix' => 'portal']]], [FortifyServiceProvider::class]);
        $prefixed = null;
    } catch (InvalidArgumentException $e) {
        $prefixed = $e->getMessage();
    }
    check(str_contains((string) $prefixed, 'kit.routes.session-ui.account needs session-ui\'s routes at the root'), 'the account home under a session-ui route prefix stops the boot, since its pages link to /me ('.($prefixed ?? 'it booted').')');
    $registry = $auth->make(Registry::class);
    check($registry->errorPage() !== null && $registry->widgets() === [] && $registry->capabilityFor('dashboard.read') === null && array_intersect(['profile', 'password', 'security'], array_column($registry->settingsSections('personal'), 'key')) === [], 'auth-only: session-ui\'s error page, and no widget, dashboard ability or account section, is contributed');
    // The kit's error page is a default: a host's own renderer, registered after boot, replaces it rather than refusing.
    $ownPage = fn () => 'own';
    $registry->errorPages($ownPage);
    check($registry->errorPage() === $ownPage, 'auth-only: a host\'s own errorPages() renderer wins over session-ui\'s');
    check((function (): string {
        try {
            host(['core', 'shell', 'session-ui'], ['errors' => ['home_url' => '']]);
        } catch (InvalidArgumentException $error) {
            return $error->getMessage();
        }

        return 'booted';
    })() === 'kit.errors.home_url must be a URL or path, or null for the default; string given.', 'an empty kit.errors.home_url stops the boot');
    check((function (): string {
        try {
            host(['core', 'shell', 'session-ui'], ['errors' => ['guest_home_url' => ' ']]);
        } catch (InvalidArgumentException $error) {
            return $error->getMessage();
        }

        return 'booted';
    })() === 'kit.errors.guest_home_url must be a URL or path, or null for "/"; string given.', 'an empty kit.errors.guest_home_url stops the boot');
    // The pages themselves over HTTP (sign-in, its redirect, an invitation, the missing account pages): composer test:auth-only.
    $branded = host(['core', 'workspaces', 'access', 'settings', 'session-ui'], ['brand_mail' => false]);
    check($branded['config']->get('mail.from.name') === 'Host Own Name', 'brand_mail => false keeps mail the host\'s even with session-ui');
    // A host that binds its own PageLayouts in its provider's register() (its own trails) keeps it: session-ui binds its own only where none is bound.
    check($full->make(PageLayouts::class) instanceof SessionUiPageLayouts, 'session-ui\'s PageLayouts is the default with the shell');
    $trails = host(['core', 'workspaces', 'access', 'session-ui'], [], [HostPageLayoutsProvider::class]);
    check($trails->make(PageLayouts::class) instanceof HostPageLayouts, 'a host\'s own PageLayouts, bound in its register(), wins over session-ui\'s ('.get_class($trails->make(PageLayouts::class)).')');

    // A host without the kit's mcp feature that serves its own MCP server (Mcp::web) behind auth: a guest MCP client that accepts anything (Slack sends `*/*`)
    // gets laravel/mcp's 401 challenge, not the login redirect, at whatever path the host picked. A guest on its other pages still goes to the login page.
    // The host has its own JSON rule for its API (bootstrap/app.php), which the kit's MCP rule must keep.
    $own = host(['core'], [], [KitServiceProvider::class, McpServiceProvider::class], null, [], fn ($exceptions) => $exceptions->shouldRenderJsonWhen(fn ($request) => $request->is('api/*')));
    check($own->getProvider(McpProvider::class) === null, 'own MCP server: the kit\'s mcp feature is not adopted');
    $own['router']->get('/login', fn () => 'sign in')->name('login');
    $own['router']->group(['prefix' => 'ai'], function (): void {
        Mcp::web('/assistant', HostMcpServer::class)->middleware('auth');
        Mcp::web('/ledger', HostMcpServer::class)->middleware(HostLedgerOffline::class);
        Mcp::web('/workspaces/{workspace}/assistant', HostMcpServer::class)->middleware(HostMissingWorkspace::class);
        Mcp::web('/open', HostMcpServer::class);
    });
    $own['router']->get('/reports', fn () => 'reports')->middleware('auth');
    // An adopted error page (as workspace-ui gives one) and a registered error code: the kit's own renderables run before the JSON rule, so they must honour it too.
    $own->make(Registry::class)->errorPages(fn (string $code, int $status) => response('<html>branded '.$code.'</html>', $status, ['Content-Type' => 'text/html']));
    $own->make(Registry::class)->errors(['ledger_closed' => 503]);
    $own['router']->post('/ai/closed', fn () => throw new RuntimeException('ledger_closed'));
    Mcp::web('/ai/shut', HostMcpServer::class)->middleware(HostLedgerClosed::class);
    $own['router']->get('/ledger', fn () => throw new RuntimeException('ledger dsn secret-hunter2'));
    $own['router']->get('/api/ledger', fn () => throw new RuntimeException('ledger dsn secret-hunter2'));
    $own['router']->getRoutes()->refreshNameLookups();
    $handle = function (string $method, string $uri, array $headers, string $body = '') use ($own): Symfony\Component\HttpFoundation\Response {
        $request = Illuminate\Http\Request::create('https://host.test'.$uri, $method, [], [], [], [], $body);
        $request->headers->add($headers);
        $own->instance('request', $request);

        // Through the HTTP kernel, as a real request: global middleware, the router, the route's middleware and the exception handler.
        return $own->make(Illuminate\Contracts\Http\Kernel::class)->handle($request);
    };
    $mcp = $handle('POST', '/ai/assistant', ['Accept' => '*/*', 'Content-Type' => 'application/json'], '{"jsonrpc":"2.0","id":1,"method":"tools/list"}');
    check($mcp->getStatusCode() === 401 && str_starts_with((string) $mcp->headers->get('WWW-Authenticate'), 'Bearer realm="mcp"'), 'own MCP server: a guest POST /ai/assistant with Accept: */* gets 401 with laravel/mcp\'s challenge, not the login redirect ('.$mcp->getStatusCode().' '.$mcp->headers->get('Location').')');
    $page = $handle('GET', '/reports', ['Accept' => '*/*']);
    check($page->isRedirect() && str_ends_with((string) $page->headers->get('Location'), '/login') && $page->headers->get('WWW-Authenticate') === null, 'own MCP server: a guest on another page behind auth still gets the login redirect ('.$page->getStatusCode().')');
    $browser = $handle('GET', '/reports', ['Accept' => 'text/html']);
    check($browser->isRedirect() && str_ends_with((string) $browser->headers->get('Location'), '/login'), 'own MCP server: a browser on another page behind auth still gets the login redirect ('.$browser->getStatusCode().')');

    // Every other exception on the host's own MCP route is JSON under `*/*` too (an HTML error page before v0.145.3), with no detail while app.debug is off.
    $json = fn (Symfony\Component\HttpFoundation\Response $response): ?array => str_starts_with((string) $response->headers->get('Content-Type'), 'application/json') ? json_decode((string) $response->getContent(), true) : null;
    $rpc = ['Accept' => '*/*', 'Content-Type' => 'application/json'];
    $call = '{"jsonrpc":"2.0","id":2,"method":"tools/call","params":{"name":"ledger","arguments":{}}}';
    $failed = $handle('POST', '/ai/ledger', $rpc, $call);
    check($failed->getStatusCode() === 500 && $json($failed) === ['message' => 'Server Error'], 'own MCP server: the host\'s middleware failing on POST /ai/ledger with Accept: */* gets a JSON 500 that says only "Server Error" ('.$failed->getStatusCode().' '.$failed->headers->get('Content-Type').' '.substr((string) $failed->getContent(), 0, 80).')');
    $missing = $handle('POST', '/ai/workspaces/7/assistant', $rpc, $call);
    check($missing->getStatusCode() === 404 && is_string($json($missing)['message'] ?? null), 'own MCP server: a workspace not found on its MCP route gets a JSON 404 ('.$missing->getStatusCode().' '.$missing->headers->get('Content-Type').')');
    $method = $handle('PUT', '/ai/assistant', $rpc, $call);
    check($method->getStatusCode() === 405 && is_string($json($method)['message'] ?? null) && str_contains((string) $method->headers->get('Allow'), 'POST'), 'own MCP server: PUT /ai/assistant, which no route answers, gets a JSON 405 with Allow ('.$method->getStatusCode().' '.$method->headers->get('Content-Type').')');
    // A tool that throws never reaches the handler: laravel/mcp answers with its own tool result (isError, a generic message while app.debug is off), untouched.
    $tool = $handle('POST', '/ai/open', $rpc, $call);
    $result = $json($tool);
    check($tool->getStatusCode() === 200 && ($result['id'] ?? null) === 2 && ($result['result']['isError'] ?? null) === true && ! str_contains((string) $tool->getContent(), 'hunter2'), 'own MCP server: a tool that throws gets laravel/mcp\'s own isError tool result, with no detail ('.$tool->getStatusCode().' '.substr((string) $tool->getContent(), 0, 120).')');
    $html = $handle('GET', '/ledger', ['Accept' => '*/*']);
    check($html->getStatusCode() === 500 && $json($html) === null && str_contains((string) $html->headers->get('Content-Type'), 'text/html') && ! str_contains((string) $html->getContent(), 'hunter2'), 'own MCP server: the same failure on a page with Accept: */* still renders the app\'s HTML error page ('.$html->headers->get('Content-Type').')');
    $shut = $handle('POST', '/ai/shut', $rpc, $call);
    check($shut->getStatusCode() === 503 && $json($shut) === ['error' => 'ledger_closed'], 'own MCP server: a registered error code on its MCP route is JSON, not the adopted error page ('.$shut->getStatusCode().' '.$shut->headers->get('Content-Type').')');
    $closed = $handle('POST', '/ai/closed', $rpc, $call);
    check($closed->getStatusCode() === 503 && str_contains((string) $closed->getContent(), 'branded ledger_closed'), 'own MCP server: the same code on a plain POST route still renders the adopted error page');
    $nowhere = $handle('GET', '/nowhere', ['Accept' => '*/*']);
    check($nowhere->getStatusCode() === 404 && str_contains((string) $nowhere->getContent(), 'branded http_404'), 'own MCP server: a 404 on a page still renders the adopted error page');
    $api = $handle('GET', '/api/ledger', ['Accept' => '*/*']);
    check($api->getStatusCode() === 500 && $json($api) === ['message' => 'Server Error'], 'own MCP server: the host\'s own JSON rule still decides its other routes (/api/* is JSON under */*)');
    $own['config']->set('app.debug', true);
    $debug = $handle('POST', '/ai/ledger', $rpc, $call);
    check($debug->getStatusCode() === 500 && ($json($debug)['exception'] ?? null) === RuntimeException::class, 'own MCP server: with app.debug on, the failure renders as JSON with its detail, not the HTML debug page ('.$debug->headers->get('Content-Type').')');
    $own['config']->set('app.debug', false);
} catch (Throwable $error) {
    fwrite(STDERR, 'FAIL '.$error->getMessage()."\n".$error->getTraceAsString()."\n");
    exit(1);
}
