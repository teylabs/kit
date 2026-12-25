<?php

// PostgreSQL row-level security (kit.tenancy.rls): the second tenant lock under app scoping. PostgreSQL only: it exits 1 on any other DB_CONNECTION, as
// SQLite has no RLS. It creates its own schema (kit_rls) and two roles (kit_rls_check_runtime, kit_rls_check_bypass) in the database the DB_* variables
// name, as their superuser (the admin/migrator connection), and drops them at the end; point it only at a throwaway database.
// Covered: the runtime role command, the policy helper and guard, refusals with app scoping removed (select, update, delete, insert, move across workspaces),
// a missing setting, SET LOCAL leaving nothing behind, a workspace request through ResolveWorkspace, queued jobs (in their workspace, without one, not
// tenant-aware), the preflight problems (superuser, BYPASSRLS, owner, unprotected table, admin as runtime, ungranted table and sequence), the grants
// after every migrate (a second owner login, skipped for the migrating login or a missing role), /up with the runtime role's grants revoked, a kept shared
// mail address reserved with workspace_mail_identities protected, a sole owner's account deletion taking their workspace's protected rows with it and leaving
// another person's, and the no-op on another driver.
// With KIT_RLS_POOLER=pgbouncer and DB_PORT at PgBouncer in transaction mode with default_pool_size = 1 (CI's pooler job), it also checks that two runtime
// clients taking turns really shared one server connection while neither saw the other's workspace.
// Not covered: Octane, Horizon or a long-lived worker process, Laravel Cloud, Inertia pages.
use Illuminate\Auth\AuthServiceProvider;
use Illuminate\Auth\Middleware\Authenticate;
use Illuminate\Bus\BusServiceProvider;
use Illuminate\Bus\Queueable;
use Illuminate\Cache\CacheServiceProvider;
use Illuminate\Config\Repository;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Cookie\CookieServiceProvider;
use Illuminate\Database\DatabaseServiceProvider;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Events\MigrationsEnded;
use Illuminate\Database\Events\NoPendingMigrations;
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Encryption\EncryptionServiceProvider;
use Illuminate\Events\EventServiceProvider;
use Illuminate\Filesystem\FilesystemServiceProvider;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Foundation\Events\DiagnosingHealth;
use Illuminate\Foundation\Exceptions\Handler;
use Illuminate\Hashing\HashServiceProvider;
use Illuminate\Http\Request;
use Illuminate\Log\Context\ContextServiceProvider;
use Illuminate\Mail\Events\MessageSent;
use Illuminate\Mail\SentMessage;
use Illuminate\Pipeline\PipelineServiceProvider;
use Illuminate\Queue\CallQueuedHandler;
use Illuminate\Queue\Events\JobExceptionOccurred;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\QueueServiceProvider;
use Illuminate\Queue\WorkerOptions;
use Illuminate\Routing\RoutingServiceProvider;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Session\SessionServiceProvider;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Facade;
use Illuminate\Support\Facades\Schema;
use Illuminate\Translation\TranslationServiceProvider;
use Illuminate\Validation\ValidationServiceProvider;
use Illuminate\View\ViewServiceProvider;
use Laravel\Pennant\PennantServiceProvider;
use Monolog\Handler\NullHandler;
use Spatie\LaravelData\LaravelDataServiceProvider;
use Spatie\LaravelSettings\LaravelSettingsServiceProvider;
use Spatie\Multitenancy\Exceptions\CurrentTenantCouldNotBeDeterminedInTenantAwareJob;
use Spatie\Multitenancy\Jobs\NotTenantAware;
use Spatie\Multitenancy\Jobs\TenantAware;
use Spatie\Multitenancy\MultitenancyServiceProvider;
use Spatie\Permission\PermissionServiceProvider;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Tey\Concierge\Concierge;
use Tey\Concierge\ConciergeServiceProvider;
use Tey\Concierge\Contracts\Member;
use Tey\Concierge\Enums\MembershipStatus;
use Tey\Concierge\Jobs\DeliverInvitation;
use Tey\Concierge\Jobs\DeliverTenantInvitation;
use Tey\Kit\Features\Core\Deploy\PreflightCommand;
use Tey\Kit\Features\Core\Registry;
use Tey\Kit\Features\Core\Savepoint;
use Tey\Kit\Features\FeaturesServiceProvider;
use Tey\Kit\Features\SessionUi\Contracts\PurgesAccountData;
use Tey\Kit\Features\SessionUi\Operations\DeleteAccount;
use Tey\Kit\Features\Settings\Mail\WorkspaceMailIdentity;
use Tey\Kit\Features\Workspaces\Concerns\HasWorkspaces;
use Tey\Kit\Features\Workspaces\Console\RlsRoleCommand;
use Tey\Kit\Features\Workspaces\Contracts\PurgesWorkspaceData;
use Tey\Kit\Features\Workspaces\Models\Workspace;
use Tey\Kit\Features\Workspaces\Operations\DeleteWorkspace;
use Tey\Kit\Features\Workspaces\Flags\Tag;
use Tey\Kit\Features\Workspaces\Rls;
use Tey\Kit\Features\Workspaces\RlsQueuedHandler;
use Tey\Kit\Features\Workspaces\RuntimeGrants;
use Tey\Kit\Features\Workspaces\Workspaces;
use Tey\Mod\ModServiceProvider;

$loader = require $argv[1];
$loader->addPsr4('Tey\\Kit\\', dirname(__DIR__).'/src', true);

function rlsCheck(bool $ok, string $message): void
{
    if (! $ok) {
        throw new RuntimeException($message);
    }
    echo 'PASS '.$message."\n";
}

/** Sets kit.tenancy.rls.$key at run time, and Concierge's copy of it that WorkspacesProvider made at boot (the runtime reads that one). */
function rlsConfig(string $key, mixed $value): void
{
    config(['kit.tenancy.rls.'.$key => $value, 'concierge.tenancy.rls.'.$key => $value]);
}

/** The exception message $fn throws, or null. */
function rlsRefusal(Closure $fn): ?string
{
    try {
        $fn();
    } catch (Throwable $error) {
        return $error->getMessage();
    }

    return null;
}

class RlsUser extends Authenticatable implements Member
{
    use HasWorkspaces;

    protected $table = 'users';

    protected $guarded = [];
}

class_alias(RlsUser::class, 'App\Models\User');

/** The host's workspace purge: its own protected rows, by workspace, as an app's handler would delete them. It sees them only inside the workspace. */
final class RlsWorkspacePurge implements PurgesWorkspaceData
{
    public static array $purged = [];

    public function purge(Tey\Concierge\Contracts\Workspace $workspace): void
    {
        self::$purged[] = [(int) $workspace->getKey(), Rls::current(), DB::table('rls_notes')->where('workspace_id', $workspace->getKey())->delete()];
    }
}

final class RlsAccountPurge implements PurgesAccountData
{
    public function purge(Model $user): void {}
}

/** Counts the protected rows a job can see. */
abstract class RlsProbeJob implements ShouldQueue
{
    use InteractsWithQueue, Queueable;

    public static array $seen = [];

    public function __construct(public string $label) {}

    public function handle(): void
    {
        self::$seen[$this->label] = [DB::table('rls_notes')->count(), Rls::current()];
    }
}

final class RlsAwareJob extends RlsProbeJob implements TenantAware {}

final class RlsPlainJob extends RlsProbeJob {}

final class RlsCentralJob extends RlsProbeJob implements NotTenantAware {}

/** A tenant-aware job that reads tags the way a flagging job would: through the model's global scope, and raw (RLS alone). */
final class RlsFlagJob implements ShouldQueue, TenantAware
{
    use InteractsWithQueue, Queueable;

    public static array $seen = [];

    public function handle(): void
    {
        self::$seen = [
            'scope' => Tag::query()->pluck('workspace_id')->map(fn ($id) => $id === null ? null : (int) $id)->unique()->sort()->values()->all(),
            'tags' => DB::table('tags')->pluck('workspace_id')->map(fn ($id) => $id === null ? null : (int) $id)->unique()->sort()->values()->all(),
            'taggables' => DB::table('taggables')->distinct()->pluck('workspace_id')->map(fn ($id) => (int) $id)->all(),
            'dismissals' => DB::table('flag_dismissals')->distinct()->pluck('workspace_id')->map(fn ($id) => (int) $id)->all(),
        ];
    }
}

/** A workspace page with its app scoping removed on purpose: only RLS stands between it and another workspace's rows. */
final class RlsProbeController
{
    public function index(Request $request, int $workspace): mixed
    {
        return response()->json(['setting' => Rls::current(), 'titles' => DB::table('rls_notes')->orderBy('id')->pluck('title')->all()]);
    }

    public function rename(Request $request, int $workspace, int $note): mixed
    {
        return response()->json(['updated' => DB::table('rls_notes')->where('id', $note)->update(['title' => 'renamed'])]);
    }

    /** A page step that fails and is caught (a dashboard widget's error card), then the rest of the page reads on: `guarded` runs the step as the kit does. */
    public function recover(Request $request, int $workspace): mixed
    {
        $step = fn () => DB::table('rls_missing_table')->count();
        try {
            $request->query('guarded') ? Savepoint::run($step) : $step();
        } catch (Throwable) {
            // The step's own error card.
        }
        try {
            return response()->json(['after' => DB::table('rls_notes')->count(), 'setting' => Rls::current()]);
        } catch (Throwable $error) {
            return response()->json(['error' => $error instanceof QueryException ? $error->errorInfo[0] : $error::class]);
        }
    }

    public function queue(Request $request, int $workspace): mixed
    {
        dispatch(new RlsAwareJob('from-request'));

        return response()->json(['queued' => true]);
    }
}

if (getenv('DB_CONNECTION') !== 'pgsql') {
    fwrite(STDERR, "FAIL RlsCheck is PostgreSQL only (row-level security does not exist on SQLite): set DB_CONNECTION=pgsql and the DB_* variables.\n");
    exit(1);
}

$runtimeRole = 'kit_rls_check_runtime';
$bypassRole = 'kit_rls_check_bypass';
$ownerRole = 'kit_rls_check_owner';
$admin = null;
try {
    $server = ['driver' => 'pgsql', 'host' => getenv('DB_HOST') ?: '127.0.0.1', 'port' => getenv('DB_PORT') ?: '5432', 'database' => getenv('DB_DATABASE') ?: 'kit_rls_check', 'charset' => 'utf8', 'prefix' => '', 'search_path' => 'kit_rls', 'sslmode' => 'prefer'];
    $password = bin2hex(random_bytes(16));
    $base = sys_get_temp_dir().'/kit-rls-'.bin2hex(random_bytes(4));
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
        'auth' => ['defaults' => ['guard' => 'web', 'passwords' => 'users'], 'guards' => ['web' => ['driver' => 'session', 'provider' => 'users']], 'providers' => ['users' => ['driver' => 'eloquent', 'model' => RlsUser::class]]],
        'cache' => ['default' => 'array', 'stores' => ['array' => ['driver' => 'array']], 'prefix' => ''],
        'session' => ['driver' => 'array', 'lifetime' => 120, 'cookie' => 's', 'path' => '/', 'domain' => null, 'secure' => false, 'http_only' => true, 'same_site' => 'lax', 'partitioned' => false, 'lottery' => [0, 100], 'expire_on_close' => false, 'encrypt' => false, 'files' => $base.'/storage'],
        'view' => ['paths' => [], 'compiled' => $base.'/storage/framework/views'],
        // The admin (migrator, owner, superuser here) runs the migrations; the app runs as the runtime role, created below by kit:rls:role.
        'database' => ['default' => 'pgsql_admin', 'connections' => [
            'pgsql_admin' => $server + ['username' => getenv('DB_USERNAME') ?: 'postgres', 'password' => getenv('DB_PASSWORD') ?: ''],
            'pgsql' => $server + ['username' => $runtimeRole, 'password' => $password],
            // A second client of the runtime role (another request or worker): behind a transaction pooler with one server connection it shares the first's.
            'pgsql_second' => $server + ['username' => $runtimeRole, 'password' => $password],
            'bypass' => $server + ['username' => $bypassRole, 'password' => $password],
            // A second login that owns tables: a migrator other than the one kit:rls:role ran as (an injected owner that changed, say).
            'owner' => $server + ['username' => $ownerRole, 'password' => $password],
            'lite' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => ''],
        ]],
        'kit' => ['app_id' => null, 'features' => ['core', 'workspaces', 'access', 'settings'], 'models' => ['user' => RlsUser::class],
            'tenancy' => ['rls' => ['enabled' => true, 'connection' => null, 'admin_connection' => 'pgsql_admin', 'except' => (require dirname(__DIR__).'/config/kit.php')['tenancy']['rls']['except']]]],
        'queue' => ['default' => 'database', 'connections' => ['database' => ['driver' => 'database', 'connection' => 'pgsql', 'table' => 'jobs', 'queue' => 'default', 'retry_after' => 90], 'sync' => ['driver' => 'sync']], 'failed' => ['driver' => 'null']],
        'logging' => ['default' => 'null', 'channels' => ['null' => ['driver' => 'monolog', 'handler' => NullHandler::class]]],
    ]));
    $app->instance('request', Request::create('https://kit.test'));
    Facade::clearResolvedInstances();
    Facade::setFacadeApplication($app);
    foreach ([
        EventServiceProvider::class, FilesystemServiceProvider::class, CacheServiceProvider::class,
        DatabaseServiceProvider::class, RoutingServiceProvider::class, AuthServiceProvider::class,
        SessionServiceProvider::class, ViewServiceProvider::class, TranslationServiceProvider::class,
        ValidationServiceProvider::class, EncryptionServiceProvider::class, CookieServiceProvider::class,
        BusServiceProvider::class, HashServiceProvider::class, PipelineServiceProvider::class, QueueServiceProvider::class, ContextServiceProvider::class,
        ModServiceProvider::class, PermissionServiceProvider::class, MultitenancyServiceProvider::class, LaravelSettingsServiceProvider::class, LaravelDataServiceProvider::class,
        PennantServiceProvider::class, FeaturesServiceProvider::class, ConciergeServiceProvider::class,
    ] as $provider) {
        $app->register($provider);
    }
    $routes = $base.'/probe-routes.php';
    file_put_contents($routes, <<<'PHP'
        <?php
        use Illuminate\Support\Facades\Route;
        use Tey\Kit\Features\Workspaces\WorkspaceRoutes;
        WorkspaceRoutes::define(function (bool $full): void {
            Route::get('rls-notes', [RlsProbeController::class, 'index']);
            Route::get('rls-notes/{note}/rename', [RlsProbeController::class, 'rename']);
            Route::get('rls-queue', [RlsProbeController::class, 'queue']);
            Route::get('rls-recover', [RlsProbeController::class, 'recover']);
        });
        PHP);
    $app->make(Registry::class)->routes($routes);
    $app->make(Kernel::class)->setMiddlewareGroups(['web' => [StartSession::class]]);
    $app->boot();
    $app['router']->aliasMiddleware('auth', Authenticate::class);
    $admin = DB::connection('pgsql_admin');
    echo 'Database: '.$admin->getDriverName().' '.$admin->selectOne('show server_version')->server_version."\n";
    // One runtime path: kit.tenancy.rls turns on Concierge's RLS, which reads the kit's setting and policy, stamps no tenant tables, and is the only
    // listener keeping the setting's cache honest (the kit's own were dropped in v0.170.0).
    $mapped = config('concierge.tenancy.rls');
    rlsCheck($mapped['enabled'] === true && $mapped['connection'] === null && $mapped['admin_connection'] === 'pgsql_admin' && $mapped['setting'] === 'kit.workspace_id' && $mapped['policy'] === 'kit_workspace' && $mapped['except'] === config('kit.tenancy.rls.except') && $mapped['tenant_tables'] === [] && $mapped['grant_in_tests'] === false, 'kit.tenancy.rls becomes Concierge\'s RLS config, with the kit\'s setting and policy and no tenant tables');
    $raw = $app['events']->getRawListeners();
    rlsCheck(count($raw[Illuminate\Database\Events\TransactionCommitted::class] ?? []) === 1, 'one listener drops the remembered setting on commit, not two');

    // A clean slate: our schema and our two roles, from any earlier run.
    $drop = function () use ($runtimeRole, $bypassRole, $ownerRole): void {
        $db = DB::connection('pgsql_admin');
        $db->statement('drop schema if exists kit_rls cascade');
        foreach ([$runtimeRole, $bypassRole, $ownerRole] as $role) {
            if ($db->selectOne('select 1 as found from pg_roles where rolname = ?', [$role]) !== null) {
                $db->statement('drop owned by "'.$role.'"');
                $db->statement('drop role "'.$role.'"');
            }
        }
    };
    $drop();
    $admin->statement('create schema kit_rls');
    DB::purge('pgsql_admin');
    $admin = DB::connection('pgsql_admin');

    // The kit's and Concierge's tables, as the migrator.
    Schema::create('users', function (Blueprint $table) {
        $table->id();
        $table->string('name');
        $table->string('email')->unique();
        $table->timestamp('email_verified_at')->nullable();
        $table->timestamps();
    });
    Schema::create('jobs', function (Blueprint $table) {
        $table->id();
        $table->string('queue')->index();
        $table->longText('payload');
        $table->unsignedSmallInteger('attempts');
        $table->unsignedInteger('reserved_at')->nullable();
        $table->unsignedInteger('available_at');
        $table->unsignedInteger('created_at');
    });
    // Foreign keys are enforced here, so the workspaces table comes before Concierge's tables that reference it.
    $stubs = [];
    foreach (glob(dirname(__DIR__).'/database/migrations/{core,workspaces}/*.php', GLOB_BRACE) as $file) {
        $stubs[basename($file)] = $file;
    }
    ksort($stubs);
    $concierge = glob(dirname(__DIR__).'/vendor/tey/concierge/database/migrations/*.php');
    foreach ($stubs as $name => $file) {
        (require $file)->up();
        if (str_contains($name, '000200_create_kit_workspaces_table')) {
            foreach ($concierge as $migration) {
                (require $migration)->up();
            }
        }
    }
    // The guard over the kit itself, live: after the core and workspaces migrations only audit_events (unverified, docs/rls.md) lacks the policy.
    rlsCheck(Rls::unprotected() === ['audit_events'], 'the core and workspaces migrations protect every workspace_id table but the unverified audit_events (unprotected: '.implode(', ', Rls::unprotected()).')');

    // An app's workspace table, protected by the helper (twice: it is idempotent), and one left unprotected for the guard.
    Schema::create('rls_notes', function (Blueprint $table) {
        $table->id();
        $table->foreignId('workspace_id')->index();
        $table->string('title');
    });
    Rls::protect('rls_notes');
    Rls::protect('rls_notes');
    Schema::create('rls_orphans', function (Blueprint $table) {
        $table->id();
        $table->foreignId('workspace_id');
    });
    $flags = $admin->selectOne("select relrowsecurity as r, relforcerowsecurity as f, (select count(*) from pg_policy where polrelid = 'rls_notes'::regclass) as policies from pg_class where oid = 'rls_notes'::regclass");
    rlsCheck($flags->r && $flags->f && (int) $flags->policies === 1, 'Rls::protect() enables and forces RLS with one workspace policy, and running it again changes nothing');

    // The runtime role, through the command; the password comes from the environment, never an argument.
    putenv('KIT_RLS_CHECK_PASSWORD='.$password);
    // Commands run directly, as the console kernel's bootstrap would reload configuration from the environment.
    $artisan = function (string $command, array $parameters = []) use ($app): array {
        $instance = $app->make(['kit:rls:role' => RlsRoleCommand::class, 'kit:preflight' => PreflightCommand::class][$command]);
        $instance->setLaravel($app);
        $input = new ArrayInput($parameters);
        $input->setInteractive(false);
        $output = new BufferedOutput;
        $code = $instance->run($input, $output);

        return [$code, $output->fetch()];
    };
    [$code, $out] = $artisan('kit:rls:role', ['role' => $runtimeRole, '--password-env' => 'KIT_RLS_CHECK_PASSWORD']);
    rlsCheck($code === 0 && ! str_contains($out, $password), 'kit:rls:role creates the runtime role on the admin connection and prints no password');
    [$code] = $artisan('kit:rls:role', ['role' => $runtimeRole, '--password-env' => 'KIT_RLS_CHECK_PASSWORD']);
    rlsCheck($code === 0, 'running it again reshapes the existing role');
    [$code, $out] = $artisan('kit:rls:role', ['role' => 'bad"name', '--password-env' => 'KIT_RLS_CHECK_PASSWORD']);
    rlsCheck($code === 1 && str_contains($out, 'Not a plain identifier'), 'a role name that is not a plain identifier is refused');
    $role = $admin->selectOne('select rolsuper, rolbypassrls, rolinherit, rolcreaterole, rolcreatedb, rolcanlogin from pg_roles where rolname = ?', [$runtimeRole]);
    rlsCheck(! $role->rolsuper && ! $role->rolbypassrls && ! $role->rolinherit && ! $role->rolcreaterole && ! $role->rolcreatedb && $role->rolcanlogin, 'the runtime role logs in with NOSUPERUSER, NOBYPASSRLS, NOINHERIT, no CREATEROLE or CREATEDB');
    // A table the migrator creates after the role exists: default privileges grant it.
    Schema::create('rls_later', function (Blueprint $table) {
        $table->id();
        $table->foreignId('workspace_id');
    });
    Rls::protect('rls_later');

    // The app now runs as the runtime role.
    $config->set('database.default', 'pgsql');
    DB::purge('pgsql');
    $config->set('concierge.roles', ['owner' => ['label' => 'Owner', 'grantable_by' => []], 'member' => ['label' => 'Member', 'grantable_by' => ['owner']]]);
    $who = DB::selectOne('select current_user as name')->name;
    rlsCheck($who === $runtimeRole && Rls::enabled(), 'the default connection logs in as the runtime role, and RLS is enabled');

    // Fixtures, as the migrator (the way seeders and operators would).
    $fixtures = function () use ($admin): array {
        $admin->table('rls_notes')->delete();
        $ids = [];
        foreach (['Northwind Farms' => 'northwind', 'Acme Travel' => 'acme'] as $name => $slug) {
            $id = $admin->table('workspaces')->where('slug', $slug)->value('id') ?? $admin->table('workspaces')->insertGetId(['name' => $name, 'slug' => $slug]);
            $admin->table('rls_notes')->insert([['workspace_id' => $id, 'title' => $slug.'-1'], ['workspace_id' => $id, 'title' => $slug.'-2']]);
            $ids[$slug] = (int) $id;
        }

        return $ids;
    };
    ['northwind' => $a, 'acme' => $b] = $fixtures();
    $bNote = (int) $admin->table('rls_notes')->where('workspace_id', $b)->orderBy('id')->value('id');

    // Missing setting: nothing visible, nothing insertable.
    rlsCheck(DB::table('rls_notes')->count() === 0 && Rls::current() === null, 'with no workspace set, a protected table shows no rows');
    $refused = rlsRefusal(fn () => DB::table('rls_notes')->insert(['workspace_id' => $a, 'title' => 'x']));
    rlsCheck($refused !== null && str_contains($refused, 'row-level security'), 'and refuses an insert');
    rlsCheck($admin->table('rls_notes')->count() === 4, 'the admin connection sees every workspace');

    // Within a workspace: its rows only; another's are refused with app scoping removed.
    $titles = Rls::within($a, fn () => DB::table('rls_notes')->orderBy('id')->pluck('title')->all());
    rlsCheck($titles === ['northwind-1', 'northwind-2'], 'Rls::within() shows only the workspace\'s rows');
    Rls::within($a, function () use ($bNote, $b): void {
        rlsCheck(DB::table('rls_notes')->where('id', $bNote)->first() === null, 'another workspace\'s row cannot be read by id');
        rlsCheck(DB::table('rls_notes')->where('id', $bNote)->update(['title' => 'x']) === 0, 'updating it affects 0 rows (silently, not an error)');
        rlsCheck(DB::table('rls_notes')->where('id', $bNote)->delete() === 0 && DB::table('rls_notes')->where('workspace_id', $b)->delete() === 0, 'deleting it, or all of that workspace\'s rows, affects 0 rows');
    });
    rlsCheck($admin->table('rls_notes')->where('id', $bNote)->value('title') === 'acme-1', 'and the row is untouched');
    $refused = rlsRefusal(fn () => Rls::within($a, fn () => DB::table('rls_notes')->insert(['workspace_id' => $b, 'title' => 'x'])));
    rlsCheck($refused !== null && str_contains($refused, 'row-level security'), 'inserting into another workspace is refused');
    $refused = rlsRefusal(fn () => Rls::within($a, fn () => DB::table('rls_notes')->update(['workspace_id' => $b])));
    rlsCheck($refused !== null && str_contains($refused, 'row-level security') && $admin->table('rls_notes')->where('workspace_id', $a)->count() === 2, 'moving a row to another workspace is refused (WITH CHECK) and nothing moves');
    rlsCheck(DB::transactionLevel() === 0 && Rls::current() === null && DB::table('rls_notes')->count() === 0, 'after within(), the transaction is closed and nothing is set on the connection (SET LOCAL only)');
    rlsCheck(DB::selectOne("select setting from pg_settings where name = 'kit.workspace_id'") === null || DB::selectOne("select current_setting('kit.workspace_id', true) as v")->v === '', 'no session-level value of kit.workspace_id is left behind');

    // Two clients of the runtime role taking turns, 50 rounds, each through Rls::within() on its own connection: inside its transaction each sees only its own
    // workspace, and outside one neither sees any. Behind PgBouncer in transaction mode with one server connection (KIT_RLS_POOLER=pgbouncer, as CI's pooler
    // job runs it) both clients get the same backend, so this is the proof that SET LOCAL never carries a workspace from one client to the next.
    $pooled = getenv('KIT_RLS_POOLER') === 'pgbouncer';
    $turn = function (string $connection, int $workspace) use ($config): array {
        rlsConfig('connection', $connection);
        try {
            return Rls::within($workspace, fn () => [
                (int) DB::connection($connection)->selectOne("select current_setting('kit.workspace_id', true) as v")->v,
                DB::connection($connection)->table('rls_notes')->distinct()->orderBy('workspace_id')->pluck('workspace_id')->map(fn ($id) => (int) $id)->all(),
                (int) DB::connection($connection)->selectOne('select pg_backend_pid() as pid')->pid,
            ]);
        } finally {
            rlsConfig('connection', null);
        }
    };
    $outside = fn (string $connection): array => [DB::connection($connection)->selectOne("select coalesce(current_setting('kit.workspace_id', true), '') as v")->v, DB::connection($connection)->table('rls_notes')->count()];
    $backends = [];
    $wrong = [];
    for ($round = 0; $round < 50; $round++) {
        [$first, $second] = $round % 2 === 0 ? [$a, $b] : [$b, $a];
        foreach ([['pgsql', $first], ['pgsql_second', $second]] as [$connection, $workspace]) {
            [$set, $visible, $pid] = $turn($connection, $workspace);
            $backends[$connection][$pid] = true;
            if ($set !== $workspace || $visible !== [$workspace]) {
                $wrong[] = "round {$round} {$connection}: set {$set}, saw ".implode(',', $visible);
            }
            foreach (['pgsql', 'pgsql_second'] as $client) {
                if ($outside($client) !== ['', 0]) {
                    $wrong[] = "round {$round}, after {$connection}: {$client} outside a transaction sees ".json_encode($outside($client));
                }
            }
        }
    }
    rlsCheck($wrong === [], 'two clients taking turns for 50 rounds: each transaction sees only its own workspace, and outside one neither sees any'.($wrong === [] ? '' : ': '.implode('; ', array_slice($wrong, 0, 3))));
    if ($pooled) {
        $shared = array_keys($backends['pgsql'] ?? []) === array_keys($backends['pgsql_second'] ?? []) && count($backends['pgsql']) === 1;
        rlsCheck($shared, 'through PgBouncer in transaction mode the two clients shared one server connection (backend '.implode(', ', array_keys($backends['pgsql'] ?? [])).' and '.implode(', ', array_keys($backends['pgsql_second'] ?? [])).')');
    }
    DB::disconnect('pgsql_second');

    // The flag and tag tables lose the kit prefix and carry workspace_isolation alone; run again over an app's own kit_workspace policy (as Hubcommons
    // added), the migration leaves one policy per table.
    $policies = fn (): array => collect(array_map(fn (object $row): string => $row->t.':'.$row->p, $admin->select("select c.relname as t, p.polname as p from pg_policy p join pg_class c on c.oid = p.polrelid where c.relname in ('tags', 'taggables', 'flag_dismissals')")))->sort()->values()->all();
    $isolated = ['flag_dismissals:workspace_isolation', 'taggables:workspace_isolation', 'tags:workspace_isolation'];
    rlsCheck($policies() === $isolated && ! $admin->getSchemaBuilder()->hasTable('kit_tags'), 'tags, taggables and flag_dismissals are renamed and carry the workspace_isolation policy');
    $unprefix = require dirname(__DIR__).'/database/migrations/workspaces/0001_01_02_000212_unprefix_and_protect_tags_tables.php';
    $runtime = DB::getDefaultConnection();
    DB::setDefaultConnection('pgsql_admin');
    $unprefix->down();
    foreach (['kit_tags', 'kit_taggables', 'kit_flag_dismissals'] as $table) {
        // HC's state (#1204): RLS forced and a kit_workspace policy on workspace_id, which PostgreSQL won't let a column change step over.
        $admin->statement('alter table '.$table.' enable row level security');
        $admin->statement('alter table '.$table.' force row level security');
        $admin->statement('create policy kit_workspace on '.$table." using (workspace_id = nullif(current_setting('kit.workspace_id', true), '')::bigint)");
    }
    $unprefix->up();
    DB::setDefaultConnection($runtime);
    rlsCheck($policies() === $isolated, 'over an app\'s own kit_workspace policies, the migration ends with workspace_isolation alone');
    // AB's and Fleetbox's state: the tables with no policy at all.
    DB::setDefaultConnection('pgsql_admin');
    $unprefix->down();
    $unprefix->up();
    DB::setDefaultConnection($runtime);
    rlsCheck($policies() === $isolated, 'from tables with no prior policy, the migration ends with workspace_isolation alone');

    // The flag and tag tables: a workspace sees its own rows and the shared flags (workspace_id null), never another's.
    $tagRow = fn (?int $ws, ?string $type, string $name): int => (int) $admin->table('tags')->insertGetId(['workspace_id' => $ws, 'type' => $type, 'name' => json_encode(['en' => $name]), 'slug' => json_encode(['en' => $name])]);
    $shared = $tagRow(null, 'flag', 'duplicate');
    $tagRow($a, null, 'a-label');
    $tagRow($b, null, 'b-label');
    foreach ([$a, $b] as $ws) {
        $admin->table('taggables')->insert(['tag_id' => $shared, 'taggable_type' => 'note', 'taggable_id' => $ws, 'workspace_id' => $ws]);
        $admin->table('flag_dismissals')->insert(['workspace_id' => $ws, 'flaggable_type' => 'note', 'flaggable_id' => $ws, 'flag' => 'duplicate', 'dismissed_at' => now()]);
    }
    $seenIn = fn (int $ws): array => Rls::within($ws, fn () => [
        'tags' => DB::table('tags')->orderBy('id')->pluck('workspace_id')->map(fn ($id) => $id === null ? null : (int) $id)->all(),
        'taggables' => DB::table('taggables')->pluck('workspace_id')->map(fn ($id) => (int) $id)->all(),
        'dismissals' => DB::table('flag_dismissals')->pluck('workspace_id')->map(fn ($id) => (int) $id)->all(),
    ]);
    rlsCheck($seenIn($a) === ['tags' => [null, $a], 'taggables' => [$a], 'dismissals' => [$a]], 'tags, taggables and flag_dismissals show a workspace only its own rows and the shared flags');
    rlsCheck(DB::table('tags')->count() === 1 && DB::table('taggables')->count() === 0 && DB::table('flag_dismissals')->count() === 0, 'with no workspace set, only the shared flags are visible');
    $refused = Rls::within($a, fn () => rlsRefusal(fn () => DB::table('tags')->insert(['workspace_id' => null, 'type' => 'label', 'name' => '{}', 'slug' => '{}'])));
    rlsCheck($refused !== null && str_contains($refused, 'row-level security'), 'a null-workspace tag that is not a flag is refused');
    $refused = Rls::within($a, fn () => rlsRefusal(fn () => DB::table('tags')->insert(['workspace_id' => $b, 'type' => 'label', 'name' => '{}', 'slug' => '{}'])));
    rlsCheck($refused !== null && str_contains($refused, 'row-level security'), 'a tag for another workspace is refused');
    $refused = Rls::within($a, fn () => rlsRefusal(fn () => DB::table('taggables')->insert(['tag_id' => $shared, 'taggable_type' => 'note', 'taggable_id' => 9, 'workspace_id' => $b])));
    $refusedToo = Rls::within($a, fn () => rlsRefusal(fn () => DB::table('flag_dismissals')->insert(['workspace_id' => $b, 'flaggable_type' => 'note', 'flaggable_id' => 9, 'flag' => 'duplicate', 'dismissed_at' => now()])));
    rlsCheck($refused !== null && $refusedToo !== null, 'a tagging or dismissal for another workspace is refused');
    Rls::within($a, fn () => DB::table('tags')->insert(['workspace_id' => null, 'type' => 'flag', 'name' => json_encode(['en' => 'stale']), 'slug' => json_encode(['en' => 'stale'])]));
    rlsCheck($admin->table('tags')->whereNull('workspace_id')->count() === 2, 'a workspace may add a shared flag');

    // workspace_secrets (settings' 000404) is created and protected as the migrator; through the runtime role a workspace reads and writes only its own.
    $secrets = require dirname(__DIR__).'/database/migrations/settings/0001_01_02_000404_create_workspace_secrets_table.php';
    $config->set('database.default', 'pgsql_admin');
    $secrets->up();
    $config->set('database.default', 'pgsql');
    $policy = $admin->selectOne("select c.relrowsecurity as r, c.relforcerowsecurity as f, (select count(*) from pg_policy p where p.polrelid = c.oid and p.polname = 'workspace_isolation') as p from pg_class c where c.oid = to_regclass('workspace_secrets')");
    $unprotected = Rls::unprotected();
    rlsCheck($policy->r && $policy->f && (int) $policy->p === 1 && ! in_array('workspace_secrets', $unprotected, true), 'workspace_secrets has RLS forced with the workspace_isolation policy, and is not unprotected ('.json_encode([$policy, $unprotected]).')');
    $admin->table('workspace_secrets')->insert([['workspace_id' => $a, 'key' => 'crm.api_key', 'value' => 'enc-a'], ['workspace_id' => $b, 'key' => 'crm.api_key', 'value' => 'enc-b']]);
    rlsCheck(DB::table('workspace_secrets')->count() === 0, 'with no workspace set, workspace_secrets shows no rows');
    rlsCheck(Rls::within($a, fn () => DB::table('workspace_secrets')->pluck('value')->all()) === ['enc-a'], 'a workspace reads only its own secrets, with app scoping removed');
    rlsCheck(Rls::within($a, fn () => DB::table('workspace_secrets')->where('workspace_id', $b)->update(['value' => 'x'])) === 0 && $admin->table('workspace_secrets')->where('workspace_id', $b)->value('value') === 'enc-b', 'another workspace\'s secret cannot be changed');
    $refused = Rls::within($a, fn () => rlsRefusal(fn () => DB::table('workspace_secrets')->insert(['workspace_id' => $b, 'key' => 'x', 'value' => 'x'])));
    rlsCheck($refused !== null && str_contains($refused, 'row-level security'), 'a secret for another workspace is refused');
    $admin->table('workspace_secrets')->delete();

    // A local part kept on the shared mail domain, with workspace_mail_identities protected as an app would: Acme Travel keeps acme through a real
    // remember() and renames; Northwind takes the slug acme. It cannot see Acme's row, yet resolves to the platform address (shared_mail_locals holds
    // the kept local parts and no workspace), keeps nothing on a send, and the unique index refuses its keeping acme.
    $config->set('database.default', 'pgsql_admin');
    foreach (['000400_create_settings_table', '000403_create_workspace_mail_identities_table', '000405_add_domain_added_at_to_workspace_mail_identities', '000406_add_shared_local_to_workspace_mail_identities', '000407_reserve_shared_mail_locals', '000408_add_sign_off_to_workspace_mail_identities'] as $name) {
        (require dirname(__DIR__).'/database/migrations/settings/0001_01_02_'.$name.'.php')->up();
    }
    Rls::protect('workspace_mail_identities');
    $config->set('database.default', 'pgsql');
    $config->set('mail.from.address', 'platform@kit.test');
    $config->set('kit.mail_identity.shared_domain', 'mail.kit.test');
    $sentFrom = fn (int $workspace, string $from) => Workspaces::run($workspace, function () use ($from): void {
        $email = (new Symfony\Component\Mime\Email)->from($from)->to('client@example.test')->subject('Your visit')->text('See you Tuesday.');
        WorkspaceMailIdentity::remember(new MessageSent(new SentMessage(new Symfony\Component\Mailer\SentMessage($email, Symfony\Component\Mailer\Envelope::create($email)))));
    });
    $from = fn (int $workspace): string => Workspaces::run($workspace, fn (): string => WorkspaceMailIdentity::resolve()['from']['address']);
    rlsCheck($from($b) === 'acme@mail.kit.test', 'with a shared domain Acme sends from acme@<shared domain>');
    $sentFrom($b, 'acme@mail.kit.test');
    rlsCheck($admin->table('workspace_mail_identities')->where('workspace_id', $b)->value('shared_local') === 'acme' && DB::table('shared_mail_locals')->pluck('local')->all() === ['acme'], 'a send through the runtime role keeps acme and reserves it');
    $admin->table('workspaces')->where('id', $b)->update(['slug' => 'acme-travel']);
    $admin->table('workspaces')->where('id', $a)->update(['slug' => 'acme']);
    rlsCheck(Workspaces::run($a, fn (): int => DB::table('workspace_mail_identities')->count()) === 0 && $admin->table('workspace_mail_identities')->count() === 1 && $from($a) === 'platform@kit.test' && $from($b) === 'acme@mail.kit.test', 'Northwind, now slug acme, sees no other workspace\'s mail identity and sends from the platform address; Acme keeps acme');
    $sentFrom($a, 'acme@mail.kit.test');
    $refused = Workspaces::run($a, fn () => rlsRefusal(fn () => DB::transaction(fn () => DB::table('workspace_mail_identities')->insert(['workspace_id' => $a, 'shared_local' => 'acme']))));
    rlsCheck($admin->table('workspace_mail_identities')->where('shared_local', 'acme')->pluck('workspace_id')->map(fn ($id) => (int) $id)->all() === [$b] && $refused !== null && str_contains($refused, 'unique'), 'a send from acme keeps nothing for Northwind, and the unique index refuses it keeping acme through RLS');
    $admin->table('workspaces')->where('id', $a)->update(['slug' => 'northwind']);
    $admin->table('workspaces')->where('id', $b)->update(['slug' => 'acme']);
    $config->set('kit.mail_identity.shared_domain', null);

    // Nested: an inner workspace inside an open transaction, then the outer one back, also after a throw.
    $nested = Rls::within($a, function () use ($b): array {
        $inner = Rls::within($b, fn () => [Rls::current(), DB::table('rls_notes')->count()]);
        rlsRefusal(fn () => Rls::within($b, fn () => throw new RuntimeException('inner')));

        return [$inner, Rls::current()];
    });
    rlsCheck($nested === [[$b, 2], $a], 'a nested within() switches the id for its closure and restores the outer one, also when it throws');
    // A nested within() for the workspace the transaction already carries (a page's runs inside its own workspace) sets nothing and puts nothing back:
    // one read of the setting, no set_config. One for another workspace inside it still switches and restores, also when it throws.
    $sets = [];
    DB::listen(function ($query) use (&$sets): void {
        if (str_contains($query->sql, 'set_config')) {
            $sets[] = $query->bindings[1];
        }
    });
    $same = Rls::within($a, function () use ($a, $b, &$sets): array {
        $sets = [];
        $inner = Rls::within($a, fn () => Rls::within($a, fn () => [Rls::current(), DB::table('rls_notes')->count()]));
        $skipped = $sets;
        $other = Rls::within($a, fn () => Rls::within($b, fn () => Rls::current()));
        rlsRefusal(fn () => Rls::within($a, fn () => Rls::within($b, fn () => throw new RuntimeException('inner'))));

        return [$inner, $skipped, $other, Rls::current(), $sets];
    });
    rlsCheck($same === [[$a, 2], [], $b, $a, [(string) $b, (string) $a, (string) $b, (string) $a]], 'a nested within() for the workspace already set issues no set_config and leaves it set; one for another workspace inside it switches and restores, also when it throws ('.json_encode($same).')');

    // Workspaces::run, which ResolveWorkspace uses for the whole request, carries the id.
    rlsCheck(Workspaces::run($b, fn () => [Rls::current(), DB::table('rls_notes')->count()]) === [$b, 2] && Rls::current() === null, 'Workspaces::run() runs its closure in the workspace\'s RLS transaction');

    // The runtime role cannot turn RLS off or step around it.
    $refused = rlsRefusal(fn () => DB::statement('alter table rls_notes disable row level security'));
    rlsCheck($refused !== null && str_contains($refused, 'must be owner'), 'the runtime role cannot disable RLS (not the owner)');
    $refused = rlsRefusal(fn () => DB::statement('truncate rls_notes'));
    rlsCheck($refused !== null && str_contains($refused, 'permission denied') && $admin->table('rls_notes')->count() === 4, 'nor TRUNCATE (which skips RLS): it has no TRUNCATE grant');
    rlsCheck(Rls::within($a, fn () => DB::table('rls_later')->insert(['workspace_id' => $a])) === true && $admin->table('rls_later')->count() === 1, 'a table created after kit:rls:role is granted to it by default privileges');

    // /up with kit.health.deep, and kit:preflight, read as the runtime role. A restore that leaves out its grants (Fleet #8913) makes every page a 500, so they must report it too, also when the
    // default connection is the owner and the runtime one is named in kit.tenancy.rls.connection. Without kit.health.deep /up reads nothing, and only the preflight does. The schema's USAGE stays (as `public`'s does for PUBLIC):
    // without it the tables already read as missing. The migrate after the restore grants them again. Checked through the provider's own /up listener, with
    // the remembered pass flushed each time.
    $health = function () use ($app): string {
        $app['cache']->store()->flush();
        try {
            $app['events']->dispatch(new DiagnosingHealth);
        } catch (RuntimeException $error) {
            return $error->getMessage();
        }

        return 'healthy';
    };
    $config->set('kit.health.deep', true);
    rlsCheck($health() === 'healthy', '/up is healthy while the runtime role holds its grants ('.$health().')');
    $admin->statement('revoke all on all tables in schema kit_rls from "'.$runtimeRole.'"');
    $admin->statement('revoke all on all sequences in schema kit_rls from "'.$runtimeRole.'"');
    $config->set('kit.health.deep', false);
    $preflight = implode('; ', ($app->make('kit.database-problems'))());
    rlsCheck($health() === 'healthy' && str_contains($preflight, 'the table users cannot be read on the connection pgsql (SQLSTATE 42501)') && str_contains($preflight, 'the runtime role lacks grants on'), 'with kit.health.deep off, /up stays up on revoked grants, and kit:preflight is given them to fail on: '.$preflight);
    $config->set('kit.health.deep', true);
    $down = $health();
    rlsCheck(str_contains($down, 'the table users cannot be read on the connection pgsql (SQLSTATE 42501)') && str_contains($down, 'the runtime role lacks grants on') && ! str_contains($down, 'is missing'), '/up reports down when the runtime role lacks its grants: '.$down);
    $config->set('database.default', 'pgsql_admin');
    rlsConfig('connection', 'pgsql');
    $down = $health();
    $config->set('database.default', 'pgsql');
    rlsConfig('connection', null);
    rlsCheck(str_contains($down, 'the table users cannot be read on the connection pgsql') && str_contains($down, 'the runtime role lacks grants on'), '/up reads as the runtime connection also when the default connection is the owner: '.$down);
    rlsCheck(Rls::grantExisting($runtimeRole, $admin) && $health() === 'healthy', 'the grants back (as the next migrate gives them), /up is healthy again');

    // A second owner login migrates a table: kit:rls:role's default privileges were set for the admin, not for it, so nothing grants it yet.
    $admin->statement('create role "'.$ownerRole.'" login nosuperuser nobypassrls password '.$admin->getPdo()->quote($password));
    $admin->statement('grant usage, create on schema kit_rls to "'.$ownerRole.'"');
    // As a migrator it reads and writes the tables already there (the deploy's catalog sync runs after its migrate too).
    $admin->statement('grant select, insert, update, delete on all tables in schema kit_rls to "'.$ownerRole.'"');
    $admin->statement('grant usage, select, update on all sequences in schema kit_rls to "'.$ownerRole.'"');
    $owner = DB::connection('owner');
    $owner->getSchemaBuilder()->create('rls_owned', function (Blueprint $table) {
        $table->id();
        $table->foreignId('workspace_id');
    });
    $config->set('database.default', 'pgsql_admin');
    Rls::protect('rls_owned');
    $config->set('database.default', 'pgsql');
    $refused = rlsRefusal(fn () => Rls::within($a, fn () => DB::table('rls_owned')->count()));
    rlsCheck($refused !== null && str_contains($refused, 'permission denied'), 'a table another owner login creates is not granted to the runtime role by the admin\'s default privileges');
    $except = $config->get('kit.tenancy.rls.except');
    rlsConfig('except', array_merge($except, ['rls_orphans']));
    $problems = implode("\n", Rls::problems());
    rlsCheck(str_contains($problems, 'lacks SELECT, INSERT, UPDATE and DELETE on 1 tables: rls_owned') && str_contains($problems, 'lacks USAGE on 1 sequences: rls_owned_id_seq'), 'the preflight names the table and the sequence the runtime role lacks: '.str_replace("\n", '; ', $problems));

    // Its next migrate (with nothing to run, then with a new table) grants them again and sets its own default privileges, as the deploy hook.
    // The provider listens for both events (with the runtime connection it read at boot, the admin one in this harness); here the listener is
    // registered for the runtime connection on its own, without the catalog sync (test:host-boot), as this harness configures no spatie tables.
    $listeners = $app['events']->getRawListeners();
    rlsCheck(count($listeners[MigrationsEnded::class] ?? []) === 3 && count($listeners[NoPendingMigrations::class] ?? []) === 2, 'the provider listens after every migrate, with or without migrations to run');
    $app['events']->forget(MigrationsEnded::class);
    $app['events']->forget(NoPendingMigrations::class);
    $grants = new RuntimeGrants('pgsql');
    $app['events']->listen([MigrationsEnded::class, NoPendingMigrations::class], function (object $event) use ($grants): void {
        $grants->handle($event);
    });
    $config->set('concierge.tenancy.rls.grant_in_tests', true);
    $migrations = $base.'/owner-migrations';
    mkdir($migrations);
    $migrator = new Illuminate\Database\Migrations\Migrator(new Illuminate\Database\Migrations\DatabaseMigrationRepository($app['db'], 'rls_migrations'), $app['db'], new Illuminate\Filesystem\Filesystem, $app['events']);
    $app->instance('migrator', $migrator);
    $migrator->usingConnection('owner', function () use ($migrator, $migrations): void {
        $migrator->getRepository()->createRepository();
        $migrator->run([$migrations]);
    });
    rlsCheck(Rls::within($a, fn () => DB::table('rls_owned')->insert(['workspace_id' => $a])) === true && ! str_contains(implode("\n", Rls::problems()), ' lacks '), 'a migrate with nothing to run, as the other owner, grants the runtime role its table and sequence, and the preflight names nothing it lacks');
    file_put_contents($migrations.'/2026_12_02_000000_create_rls_owned_later.php', <<<'PHP'
        <?php
        use Illuminate\Database\Migrations\Migration;
        use Illuminate\Database\Schema\Blueprint;
        use Illuminate\Support\Facades\Schema;
        use Tey\Kit\Features\Workspaces\Rls;
        return new class extends Migration {
            public function up(): void { Schema::create('rls_owned_later', function (Blueprint $table) { $table->id(); $table->foreignId('workspace_id'); }); Rls::protect('rls_owned_later'); }
        };
        PHP);
    $migrator->usingConnection('owner', fn () => $migrator->run([$migrations]));
    $owner->getSchemaBuilder()->create('rls_owned_after', function (Blueprint $table) {
        $table->id();
    });
    rlsCheck(Rls::within($a, fn () => DB::table('rls_owned_later')->insert(['workspace_id' => $a])) === true && DB::table('rls_owned_after')->insertGetId([]) > 0, 'the table its migration creates is granted, and so is one it creates after, through its own default privileges');
    $config->set('concierge.tenancy.rls.grant_in_tests', false);
    rlsConfig('except', $except);

    // Skipped: the runtime role is the migrating login, or does not exist. And kit:rls:role sets the other owner's default privileges where it may.
    rlsCheck(Rls::grantExisting($ownerRole, $owner) === false && Rls::grantExisting('kit_rls_check_missing', $admin) === false && Rls::grantExisting($runtimeRole, $admin) === true, 'grantExisting() skips a role that is the login running it or that does not exist, and grants an existing runtime role');
    [$code, $out] = $artisan('kit:rls:role', ['role' => $runtimeRole, '--password-env' => 'KIT_RLS_CHECK_PASSWORD']);
    $acl = $admin->selectOne("select count(*) as n from pg_default_acl d join pg_namespace n on n.oid = d.defaclnamespace where n.nspname = 'kit_rls' and d.defaclrole = (select oid from pg_roles where rolname = ?) and array_to_string(d.defaclacl, ',') like ?", [$ownerRole, '%'.$runtimeRole.'=%']);
    rlsCheck($code === 0 && (int) $acl->n === 2 && ! str_contains($out, 'Warning'), 'kit:rls:role run as the admin also sets the default privileges, tables and sequences, of the other login that owns tables');
    $admin->statement('grant usage on schema kit_rls to "'.$ownerRole.'" with grant option');
    $admin->statement('grant select, insert, update, delete on all tables in schema kit_rls to "'.$ownerRole.'" with grant option');
    $admin->statement('grant usage, select, update on all sequences in schema kit_rls to "'.$ownerRole.'" with grant option');
    $warnings = $owner->transaction(fn () => Rls::grantRuntimeRole($runtimeRole, null, $owner));
    rlsCheck(count($warnings) === 1 && str_contains($warnings[0], 'belong to '.$admin->selectOne('select current_user as name')->name) && str_contains($warnings[0], 'may not set'), 'run as a login that may not set another owner\'s default privileges, it warns and still finishes, inside a migration\'s transaction too: '.implode('; ', $warnings));

    // A workspace request, through ResolveWorkspace, with the controller's scoping removed.
    $admin->table('users')->insert(['name' => 'Member', 'email' => 'member@example.test', 'email_verified_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
    $user = RlsUser::query()->where('email', 'member@example.test')->firstOrFail();
    $admin->table('workspace_memberships')->insert(['workspace_id' => $a, 'user_id' => $user->id, 'status' => MembershipStatus::Active->value, 'joined_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
    $request = function (string $path) use ($app, $user): array {
        Auth::guard('web')->setUser($user);
        $request = Request::create('https://kit.test'.$path, 'GET', server: ['HTTP_ACCEPT' => 'application/json']);
        $request->setUserResolver(fn () => $user);
        $app->instance('request', $request);
        try {
            $response = $app['router']->dispatch($request);
        } catch (Throwable $error) {
            $response = $app->make(ExceptionHandler::class)->render($request, $error);
        }

        return [$response->getStatusCode(), json_decode((string) $response->getContent(), true)];
    };
    [$status, $body] = $request('/@northwind/rls-notes');
    rlsCheck($status === 200 && $body === ['setting' => $a, 'titles' => ['northwind-1', 'northwind-2']], 'a workspace request runs in one transaction carrying its workspace id and sees only its rows');
    rlsCheck(DB::transactionLevel() === 0 && Rls::current() === null && DB::table('rls_notes')->count() === 0, 'after the request nothing is left on the connection');
    [$status, $body] = $request('/@northwind/rls-notes/'.$bNote.'/rename');
    rlsCheck($status === 200 && $body === ['updated' => 0] && $admin->table('rls_notes')->where('id', $bNote)->value('title') === 'acme-1', 'renaming another workspace\'s note over HTTP with app scoping removed updates 0 rows');

    // A failed statement aborts a PostgreSQL transaction, and with RLS the request is one: a step the page catches and carries on from must run in a
    // savepoint (Savepoint::run, as each dashboard widget does), or every later query in the request fails with 25P02.
    [$status, $body] = $request('/@northwind/rls-recover');
    rlsCheck($status === 200 && $body === ['error' => '25P02'], 'without a savepoint, a caught failure mid-request aborts every later query (25P02)');
    [$status, $body] = $request('/@northwind/rls-recover?guarded=1');
    rlsCheck($status === 200 && $body === ['after' => 2, 'setting' => $a], 'in a savepoint, the request carries on after the caught failure, still in its workspace');
    rlsCheck(DB::transactionLevel() === 0 && Rls::current() === null, 'and nothing is left on the connection');

    // Jobs: each runs in one transaction carrying the workspace spatie restored; without one it fails closed.
    $worker = $app->make('queue.worker');
    $options = new WorkerOptions(sleep: 0, maxTries: 1);
    $failed = null;
    $app['events']->listen(JobExceptionOccurred::class, function ($event) use (&$failed): void {
        $failed = $event->exception;
    });
    $work = function () use ($worker, $options, &$failed): ?Throwable {
        $failed = null;
        try {
            $worker->runNextJob('database', 'default', $options);
        } catch (Throwable $error) {
            $failed ??= $error;
        }

        return $failed;
    };
    rlsCheck($app->make(CallQueuedHandler::class) instanceof RlsQueuedHandler, 'with RLS on, queued jobs run through RlsQueuedHandler');
    rlsCheck(get_class($app->make(CallQueuedHandler::class)) === Tey\Concierge\Tenancy\RlsQueuedHandler::class && RlsQueuedHandler::class !== Tey\Concierge\Tenancy\RlsQueuedHandler::class, 'the runner is Concierge\'s, which the kit\'s deprecated RlsQueuedHandler names');
    RlsProbeJob::$seen = [];
    $request('/@northwind/rls-queue');
    Workspaces::run($b, function (): void {
        dispatch(new RlsAwareJob('in-acme'));
    });
    Workspace::forgetCurrent();
    $work();
    $work();
    rlsCheck(RlsProbeJob::$seen === ['from-request' => [2, $a], 'in-acme' => [2, $b]] && DB::table('jobs')->count() === 0, 'a job queued in a workspace (from a request or Workspaces::run) sees only that workspace\'s rows');
    rlsCheck(Rls::current() === null && DB::transactionLevel() === 0, 'after the jobs nothing is left on the worker\'s connection');
    Workspaces::run($a, function (): void {
        dispatch(new RlsFlagJob);
    });
    Workspace::forgetCurrent();
    $failedFlag = $work();
    rlsCheck($failedFlag === null && RlsFlagJob::$seen === ['scope' => [null, $a], 'tags' => [null, $a], 'taggables' => [$a], 'dismissals' => [$a]], 'a tenant-aware flagging job sees its workspace\'s tags and the shared flags through the global scope and through RLS, nothing of another');

    dispatch(new RlsAwareJob('orphan'));
    rlsCheck($work() instanceof CurrentTenantCouldNotBeDeterminedInTenantAwareJob && ! isset(RlsProbeJob::$seen['orphan']), 'a tenant-aware job queued with no workspace fails before handle() runs');
    rlsCheck(config('multitenancy.queues_are_tenant_aware_by_default') === false, 'queues are not tenant-aware by default: a job opts in with TenantAware');
    dispatch(new RlsPlainJob('plain'));
    rlsCheck($work() === null && RlsProbeJob::$seen['plain'] === [0, null], 'an undeclared job runs with no workspace id and sees no protected rows');
    Workspaces::run($b, function (): void {
        dispatch(new RlsPlainJob('plain-in-acme'));
    });
    Workspace::forgetCurrent();
    rlsCheck($work() === null && RlsProbeJob::$seen['plain-in-acme'] === [0, null], 'an undeclared job queued inside a workspace does not carry it');
    // Run synchronously inside a workspace (dispatchSync, the sync queue), a job that isn't tenant-aware no longer shares the caller's id: Concierge's
    // runner clears it for the job (Rls::outside) and puts it back after. A tenant-aware one still runs in the workspace.
    $inside = Workspaces::run($a, function () use ($b): array {
        dispatch_sync(new RlsPlainJob('sync-plain'));
        dispatch_sync(new RlsCentralJob('sync-central'));
        dispatch_sync(new RlsAwareJob('sync-aware'));

        return [Rls::current(), DB::table('rls_notes')->count()];
    });
    rlsCheck(RlsProbeJob::$seen['sync-plain'] === [0, null] && RlsProbeJob::$seen['sync-central'] === [0, null] && RlsProbeJob::$seen['sync-aware'] === [2, $a] && $inside === [$a, 2], 'run synchronously inside a workspace, a job that isn\'t tenant-aware sees no workspace id and no protected rows (it saw the caller\'s before v0.170.0), a tenant-aware one sees its own, and the caller keeps its id');
    // With a tenant model, only spatie's current tenant gives a tenant-aware job its workspace: Concierge's context alone, with no tenant, fails closed.
    $context = $app->make(Concierge::class)->context();
    $context->enter(Workspace::query()->findOrFail($b));
    try {
        $dispatch = new ReflectionMethod($app->make(CallQueuedHandler::class), 'dispatchThroughMiddleware');
        $refused = rlsRefusal(fn () => $dispatch->invoke($app->make(CallQueuedHandler::class), new Illuminate\Queue\Jobs\SyncJob($app, '{}', 'sync', 'default'), new RlsAwareJob('context-only')));
    } finally {
        $context->leave();
    }
    rlsCheck(Workspace::current() === null && str_starts_with((string) $refused, 'rls_workspace_required') && ! isset(RlsProbeJob::$seen['context-only']), 'a tenant-aware job with Concierge\'s context but no current tenant fails closed (rls_workspace_required) before handle()');
    dispatch(new RlsCentralJob('central'));
    rlsCheck($work() === null && RlsProbeJob::$seen['central'] === [0, null], 'a NotTenantAware job runs with no workspace id and sees no protected rows');
    $config->set('multitenancy.queues_are_tenant_aware_by_default', true);
    rlsCheck(RlsQueuedHandler::tenantAware(new RlsPlainJob('x')) && ! RlsQueuedHandler::tenantAware(new RlsCentralJob('x')), 'with the default on, an undeclared job is tenant-aware and NotTenantAware still opts out');
    $config->set('multitenancy.queues_are_tenant_aware_by_default', false);
    $config->set('multitenancy.tenant_aware_jobs', [RlsPlainJob::class]);
    rlsCheck(RlsQueuedHandler::tenantAware(new RlsPlainJob('x')), 'a job listed in multitenancy.tenant_aware_jobs is tenant-aware');
    $config->set('multitenancy.tenant_aware_jobs', [DeliverInvitation::class]);
    rlsCheck(RlsQueuedHandler::tenantAware(new DeliverInvitation(1, 1, 'token')) && ! RlsQueuedHandler::tenantAware(new DeliverTenantInvitation(1, 1, 'token')), 'Concierge\'s workspace invitation delivery is tenant-aware by the kit\'s defaults, its app-wide one is not');

    // A sole owner deletes their account from outside any workspace (as /me/delete runs), in an app that opts in (kit.lifecycle.sole_owner delete): their
    // one-person workspace goes with it through the workspace deletion, run inside that workspace, so its protected rows (tags, taggables, flag_dismissals,
    // and the host's own, purged by its handler) are deleted as the runtime role, not skipped. Another person's workspace, with the same kinds of rows and the
    // deleted person as a member, keeps every row.
    $registry = $app->make(Registry::class);
    $features = array_values(array_filter(['core', 'workspaces', 'access', 'settings'], fn (string $id): bool => $registry->adopts($id)));
    // This check migrates only core's and workspaces' tables.
    $registry->adopting(['core', 'workspaces']);
    $config->set('kit.lifecycle', ['account_delete' => true, 'workspace_delete' => false, 'confirm_password' => false, 'account_user_row' => 'delete', 'sole_owner' => 'delete']);
    $app->bind(PurgesWorkspaceData::class, RlsWorkspacePurge::class);
    $app->bind(PurgesAccountData::class, RlsAccountPurge::class);
    try {
        $soloId = (int) $admin->table('users')->insertGetId(['name' => 'Solo', 'email' => 'solo@example.test']);
        $otherId = (int) $admin->table('users')->insertGetId(['name' => 'Other', 'email' => 'other@example.test']);
        $member = function (int $workspace, int $user, bool $owner) use ($admin): void {
            $id = $admin->table('workspace_memberships')->insertGetId(['workspace_id' => $workspace, 'user_id' => $user, 'status' => MembershipStatus::Active->value, 'joined_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
            if ($owner) {
                $admin->table('workspace_ownerships')->insert(['workspace_id' => $workspace, 'membership_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
            }
        };
        $studio = (int) $admin->table('workspaces')->insertGetId(['name' => 'Solo Studio', 'slug' => 'solo-studio']);
        $kept = (int) $admin->table('workspaces')->insertGetId(['name' => 'Other Co', 'slug' => 'other-co']);
        $member($studio, $soloId, true);
        $member($kept, $otherId, true);
        $member($kept, $soloId, false);
        foreach ([$studio, $kept] as $ws) {
            $admin->table('rls_notes')->insert(['workspace_id' => $ws, 'title' => 'note-'.$ws]);
            $label = $tagRow($ws, null, 'label-'.$ws);
            $admin->table('taggables')->insert(['tag_id' => $label, 'taggable_type' => 'note', 'taggable_id' => $ws, 'workspace_id' => $ws]);
            $admin->table('flag_dismissals')->insert(['workspace_id' => $ws, 'flaggable_type' => 'note', 'flaggable_id' => $ws, 'flag' => 'duplicate', 'dismissed_at' => now()]);
        }
        $rows = fn (int $ws): array => [$admin->table('workspaces')->where('id', $ws)->count(), $admin->table('workspace_memberships')->where('workspace_id', $ws)->count(), $admin->table('workspace_ownerships')->where('workspace_id', $ws)->count(), $admin->table('rls_notes')->where('workspace_id', $ws)->count(), $admin->table('tags')->where('workspace_id', $ws)->count(), $admin->table('taggables')->where('workspace_id', $ws)->count(), $admin->table('flag_dismissals')->where('workspace_id', $ws)->count()];
        rlsCheck($rows($studio) === [1, 1, 1, 1, 1, 1, 1] && $rows($kept) === [1, 2, 1, 1, 1, 1, 1] && DB::table('tags')->where('workspace_id', $studio)->count() === 0, 'before: each workspace holds its rows, hidden from the runtime role outside it');
        Workspace::forgetCurrent();
        // The negative: the same workspace deletion run outside the workspace. RLS hides its tags, taggables and dismissals, the deletes skip them, and the
        // workspace row's delete fails on the tags' foreign key, so it rolls back with every row kept. Inside the workspace (below) they go.
        $outside = rlsRefusal(fn () => DB::transaction(fn () => app(DeleteWorkspace::class)->remove(RlsUser::query()->findOrFail($soloId), Workspace::query()->findOrFail($studio), new RlsWorkspacePurge)));
        rlsCheck($outside !== null && str_contains($outside, 'foreign key') && str_contains($outside, 'tags') && $rows($studio) === [1, 1, 1, 1, 1, 1, 1], 'run outside the workspace, the workspace deletion fails on the tags\' foreign key and every row is kept ('.$outside.')');
        RlsWorkspacePurge::$purged = [];
        $left = DeleteAccount::run(RlsUser::query()->findOrFail($soloId), null);
        rlsCheck($admin->table('users')->where('id', $soloId)->doesntExist() && $rows($studio) === [0, 0, 0, 0, 0, 0, 0], 'a sole owner\'s account deletion, as the runtime role with RLS forced, deletes their workspace with its protected rows');
        rlsCheck(RlsWorkspacePurge::$purged === [[$studio, $studio, 1]], 'the host\'s workspace purge ran inside that workspace (the transaction carried its id) and deleted its protected row');
        rlsCheck($left === [$kept] && $rows($kept) === [1, 1, 1, 1, 1, 1, 1] && $admin->table('workspace_memberships')->where('workspace_id', $kept)->value('user_id') == $otherId && Workspace::current() === null && Rls::current() === null, 'another person\'s workspace keeps every row; only the deleted person\'s membership there went, and no workspace stays current');
    } finally {
        $registry->adopting($features);
        $app->offsetUnset(PurgesWorkspaceData::class);
        $app->offsetUnset(PurgesAccountData::class);
    }

    // The guard and the preflight.
    $unprotected = Rls::unprotected();
    rlsCheck(in_array('rls_orphans', $unprotected, true) && ! in_array('rls_notes', $unprotected, true) && ! in_array('rls_later', $unprotected, true) && ! in_array('workspace_memberships', $unprotected, true), 'the guard lists a workspace table without the policy, not protected or excepted ones ('.implode(', ', $unprotected).')');
    $problems = Rls::problems();
    rlsCheck(count($problems) === 1 && str_contains($problems[0], 'without the RLS policy') && str_contains($problems[0], 'rls_orphans'), 'the preflight problems name the unprotected tables');
    [$code, $out] = $artisan('kit:preflight');
    rlsCheck($code === 1 && str_contains($out, 'Row-level security:') && str_contains($out, 'rls_orphans'), 'kit:preflight prints the RLS problem and fails');
    rlsConfig('except', array_merge($config->get('kit.tenancy.rls.except'), $unprotected));
    rlsCheck(Rls::problems() === [] && Rls::unprotected() === [], 'with every remaining table protected or excepted, there are no problems');
    [, $out] = $artisan('kit:preflight');
    rlsCheck(! str_contains($out, 'Row-level security:'), 'and kit:preflight prints none');
    rlsConfig('connection', 'pgsql_admin');
    $problems = Rls::problems();
    rlsCheck(count($problems) === 1 && str_contains($problems[0], 'is the admin connection'), 'the admin connection as the runtime one is a problem');
    rlsConfig('admin_connection', 'unused');
    $problems = implode("\n", Rls::problems());
    rlsCheck(str_contains($problems, 'is a superuser') && str_contains($problems, 'owns ') && str_contains($problems, 'rls_notes'), 'a superuser that owns the tables is a problem: '.str_replace("\n", '; ', $problems));
    $admin->statement('create role "'.$bypassRole.'" login bypassrls password '.$admin->getPdo()->quote($password));
    $admin->statement('grant usage on schema kit_rls to "'.$bypassRole.'"');
    $admin->statement('grant select, insert, update, delete on all tables in schema kit_rls to "'.$bypassRole.'"');
    $admin->statement('grant usage on all sequences in schema kit_rls to "'.$bypassRole.'"');
    rlsConfig('connection', 'bypass');
    $problems = Rls::problems();
    rlsCheck(count($problems) === 1 && str_contains($problems[0], 'has BYPASSRLS'), 'a runtime role with BYPASSRLS is a problem');
    rlsConfig('connection', null);
    rlsConfig('admin_connection', 'pgsql_admin');

    // Off, or on another driver: a no-op.
    rlsConfig('enabled', false);
    rlsCheck(! Rls::enabled() && Rls::within($a, fn () => DB::transactionLevel()) === 0 && Rls::problems() === [] && DB::table('rls_notes')->count() === 0, 'off: within() opens no transaction and sets nothing (the policy still hides every row), and there are no problems');
    rlsConfig('enabled', true);
    rlsConfig('connection', 'lite');
    rlsCheck(! Rls::enabled() && Rls::within($a, fn () => 'ran') === 'ran' && Rls::current() === null && Rls::problems() === [], 'on SQLite: enabled() is false, within() just runs, problems() is empty');
    $config->set('database.default', 'lite');
    Rls::protect('anything');
    rlsCheck(Rls::unprotected('lite') === [], 'protect() and the guard do nothing on SQLite');
    $config->set('database.default', 'pgsql');
    rlsConfig('connection', null);

    echo 'Row-level security on PostgreSQL: runtime role, policy, guard, request, jobs and preflight; '.($pooled ? 'through PgBouncer in transaction mode; ' : 'no pooler; ')."no Octane, Horizon or Laravel Cloud run.\n";
    $code = 0;
} catch (Throwable $error) {
    fwrite(STDERR, 'FAIL '.$error->getMessage()."\n".$error->getTraceAsString()."\n");
    $code = 1;
} finally {
    try {
        DB::disconnect('pgsql');
        DB::disconnect('bypass');
        DB::disconnect('owner');
        if (isset($drop)) {
            $drop();
        }
    } catch (Throwable $error) {
        fwrite(STDERR, 'Cleanup: '.$error->getMessage()."\n");
    }
}
exit($code);
