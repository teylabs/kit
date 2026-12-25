<?php

// Ownership transfer, workspace deletion and account deletion over HTTP: who may, the typed confirmations, the scoped-guest refusal, and the lifecycle events
// dispatched after the commit (never on a rollback). SQLite memory, real Concierge 0.8 tables, spatie teams, Pennant and Inertia, synthetic users.
use Illuminate\Auth\AuthServiceProvider;
use Illuminate\Auth\Middleware\Authenticate;
use Illuminate\Bus\BusServiceProvider;
use Illuminate\Cache\CacheServiceProvider;
use Illuminate\Config\Repository;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Cookie\CookieServiceProvider;
use Illuminate\Database\DatabaseServiceProvider;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Encryption\EncryptionServiceProvider;
use Illuminate\Events\CallQueuedListener;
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
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Routing\RoutingServiceProvider;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Session\SessionServiceProvider;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Facade;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Illuminate\Translation\TranslationServiceProvider;
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\ValidationServiceProvider;
use Illuminate\View\ViewServiceProvider;
use Inertia\ServiceProvider;
use InertiaUI\Modal\ModalServiceProvider;
use Laravel\Fortify\FortifyServiceProvider;
use Laravel\Passport\HasApiTokens;
use Laravel\Passport\PassportServiceProvider;
use Laravel\Pennant\Feature;
use Laravel\Pennant\PennantServiceProvider;
use Monolog\Handler\TestHandler;
use Spatie\LaravelData\LaravelDataServiceProvider;
use Spatie\LaravelSettings\LaravelSettingsServiceProvider;
use Spatie\MediaLibrary\MediaLibraryServiceProvider;
use Spatie\Multitenancy\MultitenancyServiceProvider;
use Spatie\Permission\PermissionRegistrar;
use Spatie\Permission\PermissionServiceProvider;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\NullOutput;
use Tey\Concierge\Actions\SyncRoleDefinitions;
use Tey\Concierge\Concierge;
use Tey\Concierge\ConciergeServiceProvider;
use Tey\Concierge\Contracts\Member;
use Tey\Concierge\Enums\MembershipStatus;
use Tey\Concierge\Models\Membership;
use Tey\Concierge\Support\ConciergeModels;
use Tey\Kit\Features\Access\Access;
use Tey\Kit\Features\Access\Console\SyncPermissionsCommand;
use Tey\Kit\Features\Core\Data\Action;
use Tey\Kit\Features\Core\Principal;
use Tey\Kit\Features\Core\Registry;
use Tey\Kit\Features\FeaturesServiceProvider;
use Tey\Kit\Features\SessionUi\Account\AnonymiseAccountRow;
use Tey\Kit\Features\SessionUi\Contracts\DefersAccountPurge;
use Tey\Kit\Features\SessionUi\Contracts\DeletesAccountRow;
use Tey\Kit\Features\SessionUi\Contracts\PurgesAccountData;
use Tey\Kit\Features\SessionUi\Events\AccountDeleted;
use Tey\Kit\Features\SessionUi\Events\AccountDeleting;
use Tey\Kit\Features\SessionUi\Http\Middleware\HandleInertiaRequests;
use Tey\Kit\Features\SessionUi\Models\UserAvatar;
use Tey\Kit\Features\SessionUi\Operations\DeleteAccount;
use Tey\Kit\Features\SessionUi\Operations\FinishAccountDeletion;
use Tey\Kit\Features\SessionUi\Operations\ManagePeople;
use Tey\Kit\Features\Settings\WorkspaceSettings;
use Tey\Kit\Features\Workspaces\Concerns\HasWorkspaces;
use Tey\Kit\Features\Workspaces\Contracts\DefersWorkspacePurge;
use Tey\Kit\Features\Workspaces\Contracts\PurgesWorkspaceData;
use Tey\Kit\Features\Workspaces\Events\WorkspaceDeleted;
use Tey\Kit\Features\Workspaces\Events\WorkspaceDeleting;
use Tey\Kit\Features\Workspaces\Models\Workspace;
use Tey\Kit\Features\Workspaces\Operations\DeleteWorkspace;
use Tey\Kit\Features\Workspaces\Operations\FinishWorkspaceDeletion;
use Tey\Kit\Features\Workspaces\Workspaces;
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

final class GuestAwareConcierge extends Concierge
{
    /** @var list<int> */
    public static array $guests = [];

    public function isScopedGuest(Membership $membership): bool
    {
        return in_array((int) $membership->getKey(), self::$guests, true);
    }
}

/** A deletion that forgets one RESTRICT table: the database must refuse it, and nothing may be deleted or announced. */
final class DeleteWorkspaceSkippingGrants extends DeleteWorkspace
{
    protected function featureTables(): array
    {
        return array_values(array_diff(parent::featureTables(), ['complimentary_grants']));
    }
}

/** The recommended purge listener: plain queued (not TenantAware), working from the ids in the event. */
final class PurgeWorkspaceData implements ShouldQueue
{
    public function handle(WorkspaceDeleted $event): void {}
}

final class PurgeAccountData implements ShouldQueue
{
    public function handle(AccountDeleted $event): void {}
}

/** The host's purge handlers: each records what it saw (the transaction level, whether the kit's rows were still there) and can be told to throw. */
final class RecordingWorkspacePurge implements PurgesWorkspaceData
{
    public static array $seen = [];

    public static bool $throw = false;

    public function purge(Tey\Concierge\Contracts\Workspace $workspace): void
    {
        self::$seen[] = [(int) $workspace->getKey(), DB::transactionLevel(), ConciergeModels::membership()::query()->where('workspace_id', $workspace->getKey())->count()];
        if (self::$throw) {
            throw new RuntimeException('host purge failed');
        }
    }
}

final class RecordingAccountPurge implements PurgesAccountData
{
    public static array $seen = [];

    public static bool $throw = false;

    public function purge(Model $user): void
    {
        self::$seen[] = [(int) $user->getKey(), DB::transactionLevel(), HttpUser::query()->whereKey($user->getKey())->exists()];
        if (self::$throw) {
            throw new RuntimeException('host purge failed');
        }
    }
}

/** Deferred purges: begin() records what it saw (the transaction level, whether the workspace or account was already closed); purge() must never run. */
final class DeferredWorkspacePurge implements DefersWorkspacePurge
{
    public static array $begun = [];

    /** begin() throws after recording, as a host's queue that is down would. */
    public static bool $throw = false;

    public function purge(Tey\Concierge\Contracts\Workspace $workspace): void
    {
        throw new RuntimeException('purge() ran in the deferred mode');
    }

    public function begin(Tey\Concierge\Contracts\Workspace $workspace): void
    {
        self::$begun[] = [(int) $workspace->getKey(), DB::transactionLevel(), DB::table('workspaces')->where('id', $workspace->getKey())->whereNotNull('deleting_at')->exists()];
        if (self::$throw) {
            throw new RuntimeException('workspace begin() failed');
        }
    }
}

final class DeferredAccountPurge implements DefersAccountPurge
{
    public static array $begun = [];

    public function purge(Model $user): void
    {
        throw new RuntimeException('purge() ran in the deferred mode');
    }

    public function begin(Model $user): void
    {
        self::$begun[] = [(int) $user->getKey(), DB::transactionLevel(), DB::table('account_deletions')->where('user_id', $user->getKey())->exists()];
    }
}

/** A host that keeps history on RESTRICT keys to users: the row is anonymised, never deleted. */
final class AnonymisingAccountRow implements DeletesAccountRow
{
    public function delete(Model $user): void
    {
        $user->forceFill(['name' => 'Deleted person', 'email' => 'deleted-'.$user->getKey().'@example.invalid'])->save();
    }
}

/** The refusal an operation throws, or null when it does not. */
function refusal(callable $operation): ?string
{
    try {
        $operation();
    } catch (RuntimeException $refused) {
        return $refused->getMessage();
    }

    return null;
}

function check(bool $ok, string $message): void
{
    if (! $ok) {
        throw new RuntimeException($message);
    }
    echo 'PASS '.$message."\n";
}

try {
    // SQLite memory with foreign keys enforced by default. DB_CONNECTION=pgsql runs against the PostgreSQL the DB_* variables name (CI's service container),
    // in a schema this check creates and drops itself: never an existing one.
    $pgsql = getenv('DB_CONNECTION') === 'pgsql';
    $schema = 'kit_lifecycle_'.bin2hex(random_bytes(4));
    $pg = ['driver' => 'pgsql', 'host' => getenv('DB_HOST') ?: '127.0.0.1', 'port' => getenv('DB_PORT') ?: '5432', 'database' => getenv('DB_DATABASE') ?: 'kit_adopt_check', 'username' => getenv('DB_USERNAME') ?: 'postgres', 'password' => getenv('DB_PASSWORD') ?: '', 'charset' => 'utf8', 'prefix' => '', 'sslmode' => 'prefer'];
    $testing = $pgsql ? $pg + ['search_path' => $schema] : ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '', 'foreign_key_constraints' => true];
    $base = sys_get_temp_dir().'/kit-lifecycle-pages-'.bin2hex(random_bytes(4));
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
        'database' => ['default' => 'testing', 'connections' => ['testing' => $testing]],
        'kit' => ['app_id' => null, 'features' => ['core', 'workspaces', 'access', 'settings', 'session-ui', 'workspace-ui', 'mcp', 'notes', 'finalize', 'deliver'], 'models' => ['user' => HttpUser::class], 'capabilities' => ['workspace.settings' => true, 'workspace.dashboard' => true, 'workspace.notes' => true], 'mcp' => ['ui' => true]],
        'filesystems' => ['default' => 'local', 'disks' => ['local' => ['driver' => 'local', 'root' => $base.'/storage/app/private', 'throw' => false]]],
        'logging' => ['default' => 'test', 'channels' => ['test' => ['driver' => 'monolog', 'handler' => TestHandler::class]]],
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
        PennantServiceProvider::class, FeaturesServiceProvider::class, ConciergeServiceProvider::class, PassportServiceProvider::class, FortifyServiceProvider::class, ServiceProvider::class, ModalServiceProvider::class, MediaLibraryServiceProvider::class,
    ] as $provider) {
        $app->register($provider);
    }
    // A stand-in for Concierge 0.9's scoped guests (0.8 has none): the kit's guard calls isScopedGuest() whenever Concierge has it.
    $app->singleton(Concierge::class, GuestAwareConcierge::class);
    // The host's `web` group, with an Inertia middleware (the kit's plain one): session-ui's props are shared by its provider, not by a middleware.
    $app->make(Kernel::class)->setMiddlewareGroups(['web' => [StartSession::class, HandleInertiaRequests::class]]);
    $app->boot();
    $app['router']->aliasMiddleware('auth', Authenticate::class);
    // The transfer and the deletions are rate limited, as on a host.
    $app['router']->aliasMiddleware('throttle', ThrottleRequests::class);

    // Real tables: the host's users, Concierge's, spatie's, and the kit's own migration stubs.
    if ($pgsql) {
        $config->set('database.connections.pg_admin', $pg + ['search_path' => 'public']);
        DB::connection('pg_admin')->statement('create schema '.$schema);
        register_shutdown_function(function () use ($schema): void {
            DB::disconnect('testing');
            DB::connection('pg_admin')->statement('drop schema if exists '.$schema.' cascade');
        });
    }
    Schema::create('users', function (Blueprint $table) {
        $table->id();
        $table->string('name');
        $table->string('email')->unique();
        $table->timestamp('email_verified_at')->nullable();
        $table->string('password')->nullable();
        // A host's remember-me column (Laravel's default): signing out after the deletion must not save the deleted user back.
        $table->rememberToken();
        $table->timestamps();
    });
    foreach (glob(dirname(__DIR__).'/database/migrations/*/*.php') as $file) {
        $stubs[basename($file)] = $file;
    }
    ksort($stubs);
    // Core's and workspaces' stubs first: Concierge's tables reference `workspaces`, which PostgreSQL (unlike SQLite) needs to exist already.
    foreach ($stubs as $name => $file) {
        if (strcmp($name, '0001_01_02_000300') < 0) {
            (require $file)->up();
            unset($stubs[$name]);
        }
    }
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
    $sync = new SyncPermissionsCommand;
    $sync->setLaravel($app);
    $registry = $app->make(Registry::class);
    $concierge = app(Concierge::class);
    check($concierge instanceof GuestAwareConcierge, 'the scoped-guest stand-in is the Concierge the kit resolves');
    // Foreign keys are enforced: a RESTRICT row a deletion missed fails it, instead of passing silently.
    check($pgsql ? DB::selectOne('select current_schema() as name')->name === $schema : (int) (DB::selectOne('PRAGMA foreign_keys')->foreign_keys ?? 0) === 1, $pgsql ? 'PostgreSQL runs in the schema this check created' : 'SQLite enforces foreign keys in this check');

    $people = [];
    foreach (['owner', 'admin', 'member', 'guest', 'leaver', 'outsider'] as $name) {
        $people[$name] = HttpUser::create(['name' => ucfirst($name), 'email' => $name.'@example.test', 'email_verified_at' => now(), 'password' => Hash::make('secret-'.$name)]);
    }
    $join = function (Workspace $workspace, string $who, string $role) use (&$people, $concierge): Membership {
        $membership = ConciergeModels::membership()::query()->create(['workspace_id' => $workspace->id, 'user_id' => $people[$who]->id, 'status' => MembershipStatus::Active, 'joined_at' => now()]);
        $concierge->context()->run($workspace, fn () => $people[$who]->assignRole($role), [$people[$who]]);
        if ($role === 'owner') {
            ConciergeModels::ownership()::query()->create(['workspace_id' => $workspace->id, 'membership_id' => $membership->id]);
        }

        return $membership;
    };
    $workspace = function (string $name, string $slug, array $members) use ($registry, $join): array {
        $created = Workspace::create(['name' => $name, 'slug' => $slug]);
        $created->execute(function () use ($registry, $created): void {
            foreach ($registry->provisioners() as $provision) {
                $provision($created);
            }
        });
        $memberships = [];
        foreach ($members as $who => $role) {
            $memberships[$who] = $join($created, $who, $role);
        }

        return [$created->refresh(), $memberships];
    };
    [$acme, $am] = $workspace('Acme Travel', 'acme', ['owner' => 'owner', 'admin' => 'admin', 'member' => 'member', 'guest' => 'member', 'leaver' => 'member']);
    [$beta, $bm] = $workspace('Northwind Farms', 'northwind', ['outsider' => 'owner', 'leaver' => 'member']);
    GuestAwareConcierge::$guests = [(int) $am['guest']->id];
    $sync->run(new ArrayInput([]), new NullOutput);
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    $http = function (string $who, string $method, string $path, array $data = [], bool $inertia = false) use ($app, &$people): array {
        $user = $people[$who];
        Auth::guard('web')->setUser($user);
        $server = $inertia ? ['HTTP_X_INERTIA' => 'true', 'HTTP_ACCEPT' => 'text/html, application/xhtml+xml', 'HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest'] : ['HTTP_ACCEPT' => 'application/json'];
        $request = Request::create('https://kit.test'.$path, $method, $data, server: $server);
        $request->setUserResolver(fn () => $user);
        $request->setLaravelSession($app['session']->driver());
        $app->instance('request', $request);
        try {
            $response = $app['router']->dispatch($request);
        } catch (Throwable $error) {
            $response = $app->make(ExceptionHandler::class)->render($request, $error);
            if (getenv('KIT_DEBUG') && $response->getStatusCode() >= 500) {
                fwrite(STDERR, get_class($error).': '.$error->getMessage().' @ '.$error->getFile().':'.$error->getLine()."\n");
            }
        }
        Feature::flushCache();

        return [$response->getStatusCode(), (string) $response->getContent()];
    };
    $owner = fn (Workspace $at): int => (int) ConciergeModels::ownership()::query()->whereKey($at->id)->value('membership_id');
    $roles = fn (Workspace $at, string $who): array => $concierge->roleNames(ConciergeModels::membership()::query()->where('workspace_id', $at->id)->where('user_id', $people[$who]->id)->firstOrFail());

    // Transfer ownership.
    $transfer = fn (string $who, int $to, string $confirmation = 'Acme Travel', ?string $password = null) => $http($who, 'PUT', '/@acme/settings/ownership', ['membership' => $to, 'password' => $password ?? 'secret-'.$who, 'confirmation' => $confirmation]);
    [$status, $body] = $http('owner', 'GET', '/@acme/settings/people');
    check($status === 200 && str_contains($body, '\/members\/'.$am['member']->id.'\/transfer') && ! str_contains($body, '\/members\/'.$am['guest']->id.'\/transfer'), 'People offers Make owner on a full member, as the Transfer modal, and never on a scoped guest');
    [$status, $body] = $http('owner', 'GET', '/@acme/settings/people/members/'.$am['member']->id.'/transfer', inertia: true);
    check($status === 200 && str_contains($body, 'Workspace\/Settings\/People\/Transfer\/Page') && str_contains($body, '"workspace_name":"Acme Travel"'), 'the owner opens the Transfer ownership modal, which names the workspace to type');
    check($http('admin', 'GET', '/@acme/settings/people/members/'.$am['member']->id.'/transfer', inertia: true)[0] === 403, 'an admin cannot open the Transfer modal (403)');
    check($http('owner', 'GET', '/@acme/settings/people/members/'.$am['guest']->id.'/transfer', inertia: true)[0] === 403, 'the Transfer modal is refused for a scoped guest (403)');
    check($transfer('admin', $am['member']->id)[0] === 403 && $owner($acme) === $am['owner']->id, 'an admin is refused the transfer (403) and nothing changes');
    check($transfer('member', $am['admin']->id)[0] === 403 && $owner($acme) === $am['owner']->id, 'a member is refused the transfer (403) and nothing changes');
    check($transfer('outsider', $am['member']->id)[0] === 404 && $owner($acme) === $am['owner']->id, 'a non-member gets 404 and nothing changes');
    check($transfer('owner', $am['guest']->id)[0] === 403 && $owner($acme) === $am['owner']->id, 'a scoped guest is refused as the recipient on the server (403)');
    [$status, $body] = $transfer('owner', $am['member']->id, 'Acme');
    check($status === 422 && str_contains($body, 'confirmation') && $owner($acme) === $am['owner']->id, 'a wrong typed confirmation is refused (422) and nothing changes');
    check($transfer('owner', $am['member']->id, 'Acme Travel', 'wrong-password')[0] === 422 && $owner($acme) === $am['owner']->id, 'a wrong password is refused (422)');
    [$status] = $transfer('owner', $am['member']->id);
    check($status === 200 && $owner($acme) === $am['member']->id && $roles($acme, 'member') === ['owner'] && $roles($acme, 'owner') === ['admin'], 'the owner transfers to a full member: they become owner and the old owner is demoted to admin (Concierge)');
    [$status] = $transfer('member', $am['owner']->id);
    check($status === 200 && $owner($acme) === $am['owner']->id && $roles($acme, 'owner') === ['owner'] && $roles($acme, 'member') === ['admin'], 'the new owner can transfer it back');

    // `throttle:5,1` keys on the signed-in user, across routes: each section starts with a fresh limiter, as a minute later would.
    $app['cache']->store()->clear();

    // Workspace deletion: a third workspace with a note, a setting, an override and an audit row.
    [$doomed, $dm] = $workspace('Doomed Co', 'doomed', ['owner' => 'owner', 'admin' => 'admin', 'member' => 'member']);
    $doomed->execute(function (): void {
        $settings = WorkspaceSettings::current();
        $settings->display_name = 'Doomed display';
        $settings->save();
    });
    DB::table('kit_notes')->insert(['workspace_id' => $doomed->id, 'author_id' => $people['owner']->id, 'body' => 'A note', 'colour' => 'yellow', 'pinned' => false, 'version' => 1, 'created_at' => now(), 'updated_at' => now()]);
    DB::table('capability_overrides')->insert(['workspace_id' => $doomed->id, 'user_id' => $people['member']->id, 'capability' => 'workspace.dashboard', 'enabled' => true]);
    // Commercial records: RESTRICT foreign keys, so the deletion removes them itself, before the workspace row.
    DB::table('workspace_entitlements')->insert(['workspace_id' => $doomed->id, 'kind' => 'synthetic-plan']);
    DB::table('complimentary_grants')->insert(['workspace_id' => $doomed->id, 'granted_by' => $people['owner']->id, 'intent_key' => 'grant-1', 'fingerprint' => 'synthetic', 'reason' => 'synthetic', 'expires_at' => now()->addMonth()]);
    DB::table('audit_events')->insert(['actor_id' => $people['owner']->id, 'workspace_id' => $doomed->id, 'event' => 'synthetic.audit', 'details' => '{}', 'created_at' => now()]);
    $counts = fn (): array => [Workspace::query()->whereKey($doomed->id)->count(), ConciergeModels::membership()::query()->where('workspace_id', $doomed->id)->count(), ConciergeModels::ownership()::query()->whereKey($doomed->id)->count(), DB::table('kit_notes')->where('workspace_id', $doomed->id)->count(), DB::table('settings')->where('group', 'workspace.'.$doomed->id)->count() > 0 ? 1 : 0, DB::table('capability_overrides')->where('workspace_id', $doomed->id)->count(), DB::table('workspace_entitlements')->where('workspace_id', $doomed->id)->count(), DB::table('complimentary_grants')->where('workspace_id', $doomed->id)->count()];
    $refused = false;
    try {
        DB::transaction(fn () => DB::table('workspaces')->where('id', $doomed->id)->delete());
    } catch (QueryException) {
        $refused = true;
    }
    check($refused, 'a raw delete of a workspace that still has rows on RESTRICT keys is refused by the database');
    check($counts() === [1, 3, 1, 1, 1, 1, 1, 1], 'the doomed workspace has its membership, ownership, note, settings, override, entitlement and complimentary grant rows');
    $seen = [];
    Event::listen(WorkspaceDeleting::class, function (WorkspaceDeleting $event) use (&$seen): void {
        $seen[] = ['deleting', DB::transactionLevel(), Workspace::query()->whereKey($event->workspaceId)->exists()];
    });
    Event::listen(WorkspaceDeleted::class, function (WorkspaceDeleted $event) use (&$seen): void {
        $seen[] = ['deleted', DB::transactionLevel(), Workspace::query()->whereKey($event->workspaceId)->exists(), $event->workspaceId, $event->slug, $event->memberUserIds, $event->actorId];
    });
    Event::listen(WorkspaceDeleted::class, PurgeWorkspaceData::class);
    $delete = fn (string $who, string $confirmation = 'Doomed Co', ?string $password = null) => $http($who, 'DELETE', '/@doomed/settings/delete', ['confirmation' => $confirmation, 'password' => $password ?? 'secret-'.$who]);
    // Off by default: the page and the action are 404, the settings landing does not list it, and nothing is deleted.
    check($config->get('kit.lifecycle.workspace_delete') === false && $http('owner', 'GET', '/@doomed/settings/delete', inertia: true)[0] === 404, 'workspace deletion is off by default: its page is 404');
    check($delete('owner')[0] === 404 && $counts() === [1, 3, 1, 1, 1, 1, 1, 1] && $seen === [], 'while off the deletion is 404: nothing deleted, no event');
    check(! str_contains($http('owner', 'GET', '/@doomed/settings', inertia: true)[1], 'settings\/delete'), 'while off the settings landing does not list Delete workspace');
    // On without a purge handler: refused as a configuration error, nothing deleted.
    $config->set('kit.lifecycle.workspace_delete', true);
    check($delete('owner')[0] === 500 && $counts() === [1, 3, 1, 1, 1, 1, 1, 1] && $seen === [], 'on without a PurgesWorkspaceData handler the deletion refuses: nothing deleted, no event');
    check(str_contains($http('owner', 'GET', '/@doomed/settings', inertia: true)[1], 'settings\/delete'), 'when on the settings landing lists Delete workspace');
    $app->bind(PurgesWorkspaceData::class, RecordingWorkspacePurge::class);
    // A handler that throws rolls the whole deletion back.
    RecordingWorkspacePurge::$throw = true;
    check($delete('owner')[0] === 500 && $counts() === [1, 3, 1, 1, 1, 1, 1, 1] && count(RecordingWorkspacePurge::$seen) === 1, 'a purge handler that throws rolls the deletion back: nothing deleted');
    RecordingWorkspacePurge::$throw = false;
    RecordingWorkspacePurge::$seen = [];
    $seen = [];
    $app['cache']->store()->clear();
    [$status, $body] = $http('owner', 'GET', '/@doomed/settings/delete', inertia: true);
    check($status === 200 && str_contains($body, 'Workspace\/Settings\/Delete\/Page'), 'the owner opens Settings › Delete workspace');
    check($http('admin', 'GET', '/@doomed/settings/delete', inertia: true)[0] === 403, 'an admin cannot open Delete workspace (403)');
    check($delete('admin')[0] === 403 && $counts()[0] === 1, 'an admin is refused the deletion (403)');
    check($delete('member')[0] === 403 && $counts()[0] === 1, 'a member is refused the deletion (403)');
    check($delete('outsider')[0] === 404 && $counts()[0] === 1, 'a non-member gets 404');
    [$status, $body] = $delete('owner', 'Doomed');
    check($status === 422 && str_contains($body, 'confirmation') && $counts() === [1, 3, 1, 1, 1, 1, 1, 1] && $seen === [], 'a wrong typed confirmation is refused (422): nothing deleted, no event');

    // The current password is asked for too, on by default: missing or wrong is a 422 and nothing changes. Only `false` exactly turns it off (fails closed).
    check(str_contains($http('owner', 'GET', '/@doomed/settings/delete', inertia: true)[1], '"confirms_password":true'), 'the Delete workspace page asks for the password by default');
    // The warning lists notes only where the notes feature is installed (the server decides; the page joins the list).
    check(str_contains($http('owner', 'GET', '/@doomed/settings/delete', inertia: true)[1], '"removes":["settings","notes","invitations"]'), 'with notes installed, the Delete workspace warning names its notes');
    $registry = app(Registry::class);
    $adopted = array_values(array_filter(['core', 'workspaces', 'access', 'settings', 'session-ui', 'workspace-ui', 'mcp', 'notes', 'finalize', 'deliver'], fn (string $id): bool => $registry->adopts($id)));
    try {
        $registry->adopting(array_values(array_diff($adopted, ['notes'])));
        check(str_contains($http('owner', 'GET', '/@doomed/settings/delete', inertia: true)[1], '"removes":["settings","invitations"]'), 'without the notes feature, the warning never mentions notes');
    } finally {
        $registry->adopting($adopted);
    }
    [$status, $body] = $http('owner', 'DELETE', '/@doomed/settings/delete', ['confirmation' => 'Doomed Co']);
    check($status === 422 && str_contains($body, 'password') && $counts() === [1, 3, 1, 1, 1, 1, 1, 1] && $seen === [], 'a workspace deletion without the password is refused (422): nothing deleted, no event');
    [$status, $body] = $delete('owner', 'Doomed Co', 'wrong-password');
    check($status === 422 && str_contains($body, 'password') && $counts() === [1, 3, 1, 1, 1, 1, 1, 1] && $seen === [], 'a workspace deletion with a wrong password is refused (422): nothing deleted, no event');
    $config->set('kit.lifecycle.confirm_password', 'nope');
    check($http('owner', 'DELETE', '/@doomed/settings/delete', ['confirmation' => 'Doomed Co'])[0] === 422 && $counts()[0] === 1, 'a confirm_password value other than false keeps the password required (fails closed)');
    $config->set('kit.lifecycle.confirm_password', true);
    $app['cache']->store()->clear();

    // A failure inside the transaction (a WorkspaceDeleting listener throws after the event): everything rolls back and WorkspaceDeleted never fires.
    $fail = true;
    Event::listen(WorkspaceDeleting::class, function () use (&$fail): void {
        if ($fail) {
            throw new RuntimeException('forced failure inside the deletion');
        }
    });
    Queue::fake();
    [$status] = $delete('owner');
    check($status === 500 && $counts() === [1, 3, 1, 1, 1, 1, 1, 1], 'a failure inside the transaction rolls the deletion back');
    check(array_column($seen, 0) === ['deleting'] && $seen[0][1] >= 1 && $seen[0][2] === true, 'WorkspaceDeleting ran inside the transaction with the workspace still there');
    check(Queue::pushedJobs() === [], 'on the rollback WorkspaceDeleted was never dispatched and no queued listener was pushed');

    $fail = false;
    // A failure after WorkspaceDeleted was dispatched: the deletion runs to its end inside an outer transaction that then rolls back. The deferred event is dropped.
    $seen = [];
    Auth::guard('web')->setUser($people['owner']);
    DB::beginTransaction();
    try {
        Workspaces::run($doomed->id, function () use ($people) {
            return DeleteWorkspace::run($people['owner'], 'Doomed Co', 'secret-owner');
        });
        $inside = Workspace::query()->whereKey($doomed->id)->exists();
    } finally {
        DB::rollBack();
    }
    check($inside === false && $counts() === [1, 3, 1, 1, 1, 1, 1, 1], 'a deletion that completed inside a transaction which then rolled back leaves every row');
    check(array_column($seen, 0) === ['deleting'] && Queue::pushedJobs() === [], 'WorkspaceDeleted, dispatched before the rollback, is dropped with it: no listener ran and nothing was queued');

    $seen = [];
    $app['cache']->store()->clear();
    [$status, $body] = $delete('owner');
    $members = [(int) $people['owner']->id, (int) $people['admin']->id, (int) $people['member']->id];
    sort($members);
    check(($purged = end(RecordingWorkspacePurge::$seen)) !== false && $purged[0] === (int) $doomed->id && $purged[1] >= 1 && $purged[2] === 3, 'the purge handler ran inside the transaction, before the kit\'s rows went (its memberships were still there)');
    check($status === 200 && $counts() === [0, 0, 0, 0, 0, 0, 0, 0], 'the owner deletes the workspace with the right confirmation: its memberships, ownership, notes, settings, overrides, entitlement and complimentary grant go with it');
    check(DB::table('audit_events')->where('event', 'synthetic.audit')->count() === 1, 'the audit row is never deleted (its foreign key, not the deletion, decides its workspace_id)');
    check(count($seen) === 2 && $seen[1][0] === 'deleted' && $seen[1][1] === 0 && $seen[1][2] === false, 'WorkspaceDeleted is dispatched after the commit: no open transaction, the workspace already gone');
    check(array_slice($seen[1], 3) === [(int) $doomed->id, 'doomed', $members, (int) $people['owner']->id], 'WorkspaceDeleted carries the workspace id, slug, member user ids and actor id');
    check(Queue::pushed(CallQueuedListener::class, fn (CallQueuedListener $job): bool => $job->class === PurgeWorkspaceData::class && $job->data[0] instanceof WorkspaceDeleted && $job->data[0]->workspaceId === (int) $doomed->id && $job->data[0]->memberUserIds === $members)->count() === 1, 'a queued (not TenantAware) purge listener is pushed once, with the deleted ids');
    check($http('owner', 'GET', '/@doomed/settings', inertia: true)[0] === 404 && Workspace::current() === null, 'the deleted workspace is gone (404) and no tenant stays current');

    // Negative: one RESTRICT table's cleanup skipped. The workspace row's delete fails on the foreign key, everything rolls back, and WorkspaceDeleted never fires.
    $app['cache']->store()->clear();
    [$skipped] = $workspace('Skipped Grants', 'skipped', ['owner' => 'owner']);
    DB::table('complimentary_grants')->insert(['workspace_id' => $skipped->id, 'granted_by' => $people['owner']->id, 'intent_key' => 'grant-skipped', 'fingerprint' => 'synthetic', 'reason' => 'synthetic', 'expires_at' => now()->addMonth()]);
    DB::table('kit_notes')->insert(['workspace_id' => $skipped->id, 'author_id' => $people['owner']->id, 'body' => 'Kept', 'colour' => 'yellow', 'pinned' => false, 'version' => 1, 'created_at' => now(), 'updated_at' => now()]);
    $kept = fn (): array => [Workspace::query()->whereKey($skipped->id)->count(), ConciergeModels::membership()::query()->where('workspace_id', $skipped->id)->count(), ConciergeModels::ownership()::query()->whereKey($skipped->id)->count(), DB::table('complimentary_grants')->where('workspace_id', $skipped->id)->count(), DB::table('kit_notes')->where('workspace_id', $skipped->id)->count()];
    $app->bind(DeleteWorkspace::class, DeleteWorkspaceSkippingGrants::class);
    $seen = [];
    $pushed = count(Queue::pushedJobs()[CallQueuedListener::class] ?? []);
    try {
        [$status] = $http('owner', 'DELETE', '/@skipped/settings/delete', ['confirmation' => 'Skipped Grants', 'password' => 'secret-owner']);
    } finally {
        $app->offsetUnset(DeleteWorkspace::class);
    }
    check($status === 500 && $kept() === [1, 1, 1, 1, 1], 'with complimentary_grants\' cleanup skipped the deletion fails on its RESTRICT key and everything rolls back, the notes it had already deleted included');
    check(array_column($seen, 0) === ['deleting'] && count(Queue::pushedJobs()[CallQueuedListener::class] ?? []) === $pushed, 'and WorkspaceDeleted is never dispatched: no listener ran and nothing was queued');
    $app['cache']->store()->clear();
    [$status] = $http('owner', 'DELETE', '/@skipped/settings/delete', ['confirmation' => 'Skipped Grants', 'password' => 'secret-owner']);
    check($status === 200 && array_sum($kept()) === 0, 'the rolled-back workspace is intact, and the real deletion then removes it with its grant');

    // One deletion per installed feature: a workspace holding only that feature's rows, deleted over HTTP, leaves none of them behind.
    $seeds = [
        'access' => function (int $id) use ($people): array {
            DB::table('workspace_entitlements')->insert(['workspace_id' => $id, 'kind' => 'synthetic-plan']);
            DB::table('complimentary_grants')->insert(['workspace_id' => $id, 'granted_by' => $people['owner']->id, 'intent_key' => 'grant-'.$id, 'fingerprint' => 'synthetic', 'reason' => 'synthetic', 'expires_at' => now()->addMonth()]);
            DB::table('plan_entitlements')->insert(['workspace_id' => $id, 'entitlement' => 'synthetic', 'included' => true, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('capability_overrides')->insert(['workspace_id' => $id, 'user_id' => $people['member']->id, 'capability' => 'workspace.dashboard', 'enabled' => true]);

            return ['workspace_entitlements', 'complimentary_grants', 'plan_entitlements', 'capability_overrides'];
        },
        'mcp' => function (int $id) use ($people): array {
            $connection = DB::table('mcp_connections')->insertGetId(['workspace_id' => $id, 'actor_id' => $people['owner']->id, 'scopes' => '[]', 'intent_key' => 'connect-'.$id]);
            DB::table('mcp_intents')->insert(['actor_id' => $people['owner']->id, 'connection_id' => $connection, 'intent_key' => 'intent-'.$id, 'fingerprint' => 'synthetic', 'result' => '{}', 'created_at' => now(), 'expires_at' => now()->addDay()]);

            return ['mcp_connections', 'mcp_intents' => $connection];
        },
        'notes' => function (int $id) use ($people): array {
            DB::table('kit_notes')->insert(['workspace_id' => $id, 'author_id' => $people['owner']->id, 'body' => 'A note', 'colour' => 'yellow', 'pinned' => false, 'version' => 1, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('kit_note_intents')->insert(['workspace_id' => $id, 'actor_id' => $people['owner']->id, 'intent_key' => 'note-'.$id, 'fingerprint' => 'synthetic', 'result' => '{}', 'created_at' => now()]);

            return ['kit_notes', 'kit_note_intents'];
        },
        'settings' => function (int $id) use ($people): array {
            DB::table('settings_intents')->insert(['workspace_id' => $id, 'actor_id' => $people['owner']->id, 'intent_key' => 'settings-'.$id, 'fingerprint' => 'synthetic', 'result' => '{}']);

            return ['settings_intents', 'settings'];
        },
    ];
    foreach ($seeds as $feature => $seed) {
        $app['cache']->store()->clear();
        [$each] = $workspace('Feature '.$feature, 'feature-'.$feature, ['owner' => 'owner']);
        $tables = $seed((int) $each->id);
        $rows = function () use ($tables, $each): array {
            $found = [];
            foreach ($tables as $key => $value) {
                $found[] = match (true) {
                    $value === 'settings' => DB::table('settings')->where('group', 'workspace.'.$each->id)->count(),
                    is_string($key) => DB::table($key)->where('connection_id', $value)->count(),
                    default => DB::table($value)->where('workspace_id', $each->id)->count(),
                };
            }

            return $found;
        };
        check(! in_array(0, $rows(), true), 'the '.$feature.' workspace holds a row in each of its tables before the deletion');
        // The first one with kit.lifecycle.confirm_password off: no password is asked for.
        $off = $feature === array_key_first($seeds);
        $config->set('kit.lifecycle.confirm_password', ! $off);
        [$status] = $http('owner', 'DELETE', '/@feature-'.$feature.'/settings/delete', ['confirmation' => 'Feature '.$feature] + ($off ? [] : ['password' => 'secret-owner']));
        $config->set('kit.lifecycle.confirm_password', true);
        check($status === 200 && Workspace::query()->whereKey($each->id)->doesntExist() && array_sum($rows()) === 0, 'deleting a workspace with '.$feature.' rows succeeds and leaves none behind');
    }

    // Fail closed (#967): a feature that is on must have its table. With notes on and its table gone (a migration that never ran, a table renamed away), the
    // deletion refuses and rolls back rather than report success with the workspace's notes left behind; with notes off, the same missing table is skipped.
    $app['cache']->store()->clear();
    [$missing] = $workspace('Missing Notes', 'missing-notes', ['owner' => 'owner']);
    DB::table('kit_note_intents')->insert(['workspace_id' => $missing->id, 'actor_id' => $people['owner']->id, 'intent_key' => 'note-missing', 'fingerprint' => 'synthetic', 'result' => '{}', 'created_at' => now()]);
    $remaining = fn (): array => [Workspace::query()->whereKey($missing->id)->count(), ConciergeModels::membership()::query()->where('workspace_id', $missing->id)->count(), DB::table('kit_note_intents')->where('workspace_id', $missing->id)->count()];
    $registry = app(Registry::class);
    $adopted = array_values(array_filter(['core', 'workspaces', 'access', 'settings', 'session-ui', 'workspace-ui', 'mcp', 'notes', 'finalize', 'deliver'], fn (string $id): bool => $registry->adopts($id)));
    Schema::rename('kit_notes', 'kit_notes_away');
    try {
        [$status] = $http('owner', 'DELETE', '/@missing-notes/settings/delete', ['confirmation' => 'Missing Notes', 'password' => 'secret-owner']);
        check($status === 500 && $remaining() === [1, 1, 1], 'with the notes feature on and its table missing, the workspace deletion fails closed: it rolls back, its note intents and memberships kept (#967)');
        $registry->adopting(array_values(array_diff($adopted, ['notes'])));
        DB::table('kit_note_intents')->where('workspace_id', $missing->id)->delete();
        $app['cache']->store()->clear();
        [$status] = $http('owner', 'DELETE', '/@missing-notes/settings/delete', ['confirmation' => 'Missing Notes', 'password' => 'secret-owner']);
        check($status === 200 && $remaining() === [0, 0, 0], 'with the notes feature off, its missing table is skipped and the workspace is deleted');
    } finally {
        $registry->adopting($adopted);
        Schema::rename('kit_notes_away', 'kit_notes');
    }
    // The same for a notes table that is there but has lost its workspace_id: deleting by a column it lacks would leave the notes behind.
    $app['cache']->store()->clear();
    [$columnless] = $workspace('Columnless Notes', 'columnless-notes', ['owner' => 'owner']);
    $left = fn (): array => [Workspace::query()->whereKey($columnless->id)->count(), ConciergeModels::membership()::query()->where('workspace_id', $columnless->id)->count(), DB::table('kit_note_intents')->where('workspace_id', $columnless->id)->count()];
    DB::table('kit_note_intents')->insert(['workspace_id' => $columnless->id, 'actor_id' => $people['owner']->id, 'intent_key' => 'note-columnless', 'fingerprint' => 'synthetic', 'result' => '{}', 'created_at' => now()]);
    Schema::rename('kit_notes', 'kit_notes_away');
    Schema::create('kit_notes', fn ($t) => $t->id());
    try {
        [$status] = $http('owner', 'DELETE', '/@columnless-notes/settings/delete', ['confirmation' => 'Columnless Notes', 'password' => 'secret-owner']);
        check($status === 500 && $left() === [1, 1, 1], 'with the notes feature on and its table missing workspace_id, the workspace deletion fails closed: it rolls back, its note intents and memberships kept');
    } finally {
        Schema::drop('kit_notes');
        Schema::rename('kit_notes_away', 'kit_notes');
    }
    $app['cache']->store()->clear();
    [$status] = $http('owner', 'DELETE', '/@columnless-notes/settings/delete', ['confirmation' => 'Columnless Notes', 'password' => 'secret-owner']);
    check($status === 200 && $left() === [0, 0, 0], 'with the notes table whole again, the same deletion succeeds and leaves nothing behind');
    // With teams on, the permission tables are deleted by their team column: one that has lost it refuses rather than leave the workspace's role rows behind.
    [$teamless] = $workspace('Teamless Roles', 'teamless-roles', ['owner' => 'owner']);
    $roleRows = fn (string $table): int => DB::table($table)->where((string) config('permission.column_names.team_foreign_key'), $teamless->id)->count();
    $held = $roleRows('model_has_roles');
    Schema::rename('model_has_roles', 'model_has_roles_away');
    Schema::create('model_has_roles', fn ($t) => $t->unsignedBigInteger('role_id')->index('teamless_role_id_index'));
    $error = null;
    try {
        DB::transaction(fn () => app(DeleteWorkspace::class)->deleteRows((int) $teamless->id));
    } catch (Throwable $thrown) {
        $error = $thrown->getMessage();
    } finally {
        Schema::drop('model_has_roles');
        Schema::rename('model_has_roles_away', 'model_has_roles');
    }
    check((bool) config('permission.teams') && $held > 0 && $error !== null && str_contains($error, 'model_has_roles') && Workspace::query()->whereKey($teamless->id)->exists() && $roleRows('model_has_roles') === $held && ConciergeModels::membership()::query()->where('workspace_id', $teamless->id)->count() === 1, 'with teams on and model_has_roles missing its team column, the workspace deletion fails closed: its role rows, memberships and workspace are kept');
    $app['cache']->store()->clear();
    [$status] = $http('owner', 'DELETE', '/@teamless-roles/settings/delete', ['confirmation' => 'Teamless Roles', 'password' => 'secret-owner']);
    check($status === 200 && Workspace::query()->whereKey($teamless->id)->doesntExist() && $roleRows('model_has_roles') === 0, 'with the team column back, the same deletion succeeds and its role rows go');

    // Deferred workspace deletion: the handler implements DefersWorkspacePurge. The workspace closes at once and nothing is deleted until the finish hook.
    $app['cache']->store()->clear();
    [$closing, $cm] = $workspace('Closing Co', 'closing', ['owner' => 'owner', 'admin' => 'admin', 'member' => 'member']);
    DB::table('kit_notes')->insert(['workspace_id' => $closing->id, 'author_id' => $people['owner']->id, 'body' => 'A note', 'colour' => 'yellow', 'pinned' => false, 'version' => 1, 'created_at' => now(), 'updated_at' => now()]);
    DB::table('capability_overrides')->insert(['workspace_id' => $closing->id, 'user_id' => $people['member']->id, 'capability' => 'workspace.dashboard', 'enabled' => true]);
    $closingRows = fn (): array => [Workspace::query()->whereKey($closing->id)->count(), ConciergeModels::membership()::query()->where('workspace_id', $closing->id)->count(), ConciergeModels::ownership()::query()->whereKey($closing->id)->count(), DB::table('kit_notes')->where('workspace_id', $closing->id)->count(), DB::table('capability_overrides')->where('workspace_id', $closing->id)->count()];
    $admits = fn (string $who, Workspace $at): ?string => refusal(fn () => Workspaces::run((int) $at->id, fn () => app(Access::class)->authorize(new Principal((int) $people[$who]->id), 'dashboard.read')));
    check($admits('member', $closing) === null && $closing->conciergeAcceptsMembers() && in_array((int) $closing->id, Workspace::query()->memberOf($people['member'])->pluck('id')->map(fn ($id): int => (int) $id)->all(), true), 'before its deletion the workspace admits its members, accepts members and is listed');
    $app->bind(PurgesWorkspaceData::class, DeferredWorkspacePurge::class);
    $seen = [];
    $deletedBefore = count(Queue::pushedJobs()[CallQueuedListener::class] ?? []);
    [$status, $body] = $http('owner', 'DELETE', '/@closing/settings/delete', ['confirmation' => 'Closing Co', 'password' => 'secret-owner']);
    $closing->refresh();
    check($status === 200 && str_contains($body, '"deleting":true') && $closing->isDeleting() && (int) $closing->deleting_by === (int) $people['owner']->id, 'deferred: the owner\'s deletion closes the workspace at once (deleting_at, deleting_by) and answers deleting');
    check($closingRows() === [1, 3, 1, 1, 1], 'deferred: nothing is deleted in the request, the kit\'s and Concierge\'s rows included');
    check(DeferredWorkspacePurge::$begun === [[(int) $closing->id, 0, true]], 'deferred: begin() ran once, after the commit (no open transaction), with the workspace already closed; purge() never ran');
    check(array_column($seen, 0) === ['deleting'] && count(Queue::pushedJobs()[CallQueuedListener::class] ?? []) === $deletedBefore, 'deferred: WorkspaceDeleting is dispatched at the close, WorkspaceDeleted not yet');
    check(DB::table('audit_events')->where('workspace_id', $closing->id)->where('event', 'workspace.deletion_started')->where('actor_id', $people['owner']->id)->count() === 1, 'deferred: the close is audited, with the owner as actor');
    check($admits('owner', $closing) === 'workspace_deleting' && $admits('admin', $closing) === 'workspace_deleting' && $admits('member', $closing) === 'workspace_deleting', 'closed: admission is refused for every member, the owner included, as workspace_deleting');
    check($admits('outsider', $closing) === 'workspace_not_found', 'closed: a non-member still finds it absent (workspace_not_found), never told it is being deleted');
    check(! $closing->conciergeAcceptsMembers(), 'closed: the workspace accepts no new members (Concierge sees workspace_unavailable)');
    check(! in_array((int) $closing->id, Workspace::query()->memberOf($people['member'])->pluck('id')->map(fn ($id): int => (int) $id)->all(), true), 'closed: it is hidden from its members\' workspaces (the switcher and lists)');
    [$status, $body] = $http('member', 'GET', '/@acme/settings', inertia: true);
    check($status === 200 && ! str_contains($body, 'Closing Co') && str_contains($body, 'Acme Travel'), 'closed: the switcher on another workspace\'s page does not offer it, and still offers the others');
    [$status, $body] = $http('member', 'GET', '/@closing/settings', inertia: true);
    check($status === 302 && str_contains($body, '/me/workspaces') && str_contains(json_encode($app['session']->driver()->get('inertia.flash_data', $app['session']->driver()->all())), 'Closing Co is being deleted.'), 'closed: a member opening its pages is sent to the workspace list with a notice that the deletion is in progress');
    check($http('owner', 'GET', '/@closing/settings/delete')[0] === 403 && $http('outsider', 'GET', '/@closing/settings')[0] === 404, 'closed: a JSON request is refused (403 workspace_deleting) and a non-member gets 404');
    $invitations = ConciergeModels::invitation()::query()->where('workspace_id', $closing->id)->count();
    check($http('owner', 'POST', '/@closing/settings/people/invitations', ['email' => 'new@example.test', 'role' => 'member'])[0] === 403 && ConciergeModels::invitation()::query()->where('workspace_id', $closing->id)->count() === $invitations, 'closed: no invitation can be sent');
    check(refusal(fn () => Workspaces::run((int) $closing->id, fn () => app(ManagePeople::class)->invite($people['owner'], 'new@example.test', 'member'))) === 'workspace_deleting', 'closed: the invite operation itself refuses (workspace_deleting), whatever route reaches it');
    $app['cache']->store()->clear();
    check($http('owner', 'DELETE', '/@closing/settings/delete', ['confirmation' => 'Closing Co', 'password' => 'secret-owner'])[0] === 403 && count(DeferredWorkspacePurge::$begun) === 1, 'closed: deleting it again is refused and begin() is not run twice');
    // The finish hook.
    check(refusal(fn () => app(FinishWorkspaceDeletion::class)((int) $acme->id)) === 'workspace_not_deleting' && Workspace::query()->whereKey($acme->id)->exists() && ConciergeModels::membership()::query()->where('workspace_id', $acme->id)->count() > 0, 'the finish hook refuses a workspace that is not being deleted, and deletes nothing');
    $seen = [];
    $finished = app(FinishWorkspaceDeletion::class)((int) $closing->id);
    check($finished === true && $closingRows() === [0, 0, 0, 0, 0], 'the finish hook deletes the workspace with its kit and Concierge rows');
    $members = [(int) $people['owner']->id, (int) $people['admin']->id, (int) $people['member']->id];
    sort($members);
    check(array_column($seen, 0) === ['deleted'] && $seen[0][1] === 0 && array_slice($seen[0], 3) === [(int) $closing->id, 'closing', $members, (int) $people['owner']->id], 'the finish hook dispatches WorkspaceDeleted after its commit, with the ids and the owner who closed it');
    check(Queue::pushed(CallQueuedListener::class, fn (CallQueuedListener $job): bool => $job->class === PurgeWorkspaceData::class && $job->data[0]->workspaceId === (int) $closing->id)->count() === 1, 'after the finish hook a queued WorkspaceDeleted listener is pushed once');
    $seen = [];
    check(app(FinishWorkspaceDeletion::class)((int) $closing->id) === false && $seen === [] && Queue::pushed(CallQueuedListener::class, fn (CallQueuedListener $job): bool => $job->class === PurgeWorkspaceData::class && $job->data[0]->workspaceId === (int) $closing->id)->count() === 1, 'calling the finish hook twice is a no-op: nothing deleted or announced again');
    $app->bind(PurgesWorkspaceData::class, RecordingWorkspacePurge::class);

    // Account deletion.
    $app['cache']->store()->clear();
    $seen = [];
    Event::listen(AccountDeleting::class, function (AccountDeleting $event) use (&$seen): void {
        $seen[] = ['deleting', DB::transactionLevel(), HttpUser::query()->whereKey($event->userId)->exists()];
    });
    Event::listen(AccountDeleted::class, function (AccountDeleted $event) use (&$seen): void {
        $seen[] = ['deleted', DB::transactionLevel(), HttpUser::query()->whereKey($event->userId)->exists(), $event->userId, $event->workspaceIds];
    });
    Event::listen(AccountDeleted::class, PurgeAccountData::class);
    // Off by default: the page and the action are 404, and nothing is deleted.
    check($http('leaver', 'GET', '/me/delete', inertia: true)[0] === 404 && $http('leaver', 'DELETE', '/me/delete', ['password' => 'secret-leaver'])[0] === 404 && HttpUser::query()->whereKey($people['leaver']->id)->exists() && $seen === [], 'account deletion is off by default: 404, nothing deleted, no event');
    check(! str_contains($http('leaver', 'GET', '/me', inertia: true)[1], 'me\/delete'), 'while off the account settings do not list Delete account');
    $config->set('kit.lifecycle.account_delete', true);
    $memberships = fn (): int => ConciergeModels::membership()::query()->where('user_id', $people['leaver']->id)->count();
    $before = $memberships();
    check($http('leaver', 'DELETE', '/me/delete', ['password' => 'secret-leaver'])[0] === 500 && HttpUser::query()->whereKey($people['leaver']->id)->exists() && $memberships() === $before && $seen === [], 'on without a PurgesAccountData handler the deletion refuses: nothing deleted, no event');
    check(str_contains($http('leaver', 'GET', '/me', inertia: true)[1], 'me\/delete'), 'when on the account settings list Delete account');
    $app->bind(PurgesAccountData::class, RecordingAccountPurge::class);
    RecordingAccountPurge::$throw = true;
    check($http('leaver', 'DELETE', '/me/delete', ['password' => 'secret-leaver'])[0] === 500 && HttpUser::query()->whereKey($people['leaver']->id)->exists() && $memberships() === $before && count(RecordingAccountPurge::$seen) === 1, 'a purge handler that throws rolls the account deletion back: nothing deleted');
    RecordingAccountPurge::$throw = false;
    RecordingAccountPurge::$seen = [];
    $seen = [];
    $app['cache']->store()->clear();
    [$status, $body] = $http('owner', 'GET', '/me/delete', inertia: true);
    check($status === 200 && str_contains($body, 'Workspace\/Account\/Delete\/Page') && str_contains($body, '"owned":["Acme Travel"]'), 'the Delete account page names the workspaces the person owns');
    [$status, $body] = $http('owner', 'DELETE', '/me/delete', ['password' => 'secret-owner']);
    check($status === 422 && str_contains($body, 'Acme Travel') && HttpUser::query()->whereKey($people['owner']->id)->exists() && $seen === [], 'the owner of a workspace with other members is refused, with the workspace named: nothing deleted, no event');
    // With workspace deletion on, the refusal and the page may offer deleting it; with it off, only the transfer, on the page and in the refusal.
    check(str_contains($body, 'Transfer ownership or delete that workspace') && str_contains($http('owner', 'GET', '/me/delete', inertia: true)[1], '"deletes_workspaces":true'), 'with workspace_delete on, the owner is told to transfer ownership or delete that workspace');
    $config->set('kit.lifecycle.workspace_delete', false);
    [, $page] = $http('owner', 'GET', '/me/delete', inertia: true);
    [$status, $body] = $http('owner', 'DELETE', '/me/delete', ['password' => 'secret-owner']);
    check(str_contains($page, '"owned":["Acme Travel"]') && str_contains($page, '"deletes":[]') && str_contains($page, '"deletes_workspaces":false') && $status === 422 && str_contains($body, 'Transfer ownership of that workspace') && ! str_contains($body, 'delete that workspace') && ! str_contains($body, 'or delete'), 'with workspace_delete off, the owner is told only to transfer ownership: no workspace deletion is offered');
    $config->set('kit.lifecycle.workspace_delete', true);
    [$status, $body] = $http('leaver', 'DELETE', '/me/delete', ['password' => 'wrong']);
    check($status === 422 && str_contains($body, 'password') && HttpUser::query()->whereKey($people['leaver']->id)->exists() && $seen === [], 'a wrong password is refused (422): nothing deleted, no event');
    $leaverId = (int) $people['leaver']->id;
    $session = $app['session']->driver();
    $session->put('marker', 'before');
    $before = $session->getId();
    DB::table('oauth_access_tokens')->insert(['id' => str_repeat('b', 80), 'user_id' => $leaverId, 'client_id' => '00000000-0000-0000-0000-000000000000', 'name' => 'synthetic', 'scopes' => '[]', 'revoked' => false, 'created_at' => now(), 'updated_at' => now(), 'expires_at' => now()->addDay()]);
    DB::table('oauth_auth_codes')->insert(['id' => str_repeat('e', 80), 'user_id' => $leaverId, 'client_id' => '00000000-0000-0000-0000-000000000000', 'scopes' => '[]', 'revoked' => false, 'expires_at' => now()->addMinutes(10)]);
    DB::table('oauth_device_codes')->insert(['id' => str_repeat('e', 80), 'user_id' => $leaverId, 'client_id' => '00000000-0000-0000-0000-000000000000', 'user_code' => strtoupper(str_repeat('e', 8)), 'scopes' => '[]', 'revoked' => false, 'user_approved_at' => now(), 'expires_at' => now()->addMinutes(10)]);
    // Fail closed (#967): session-ui is on, so its security log must be there. Without its table the account deletion refuses and rolls back rather than
    // report success with the person's security history left behind.
    $held = ConciergeModels::membership()::query()->where('user_id', $leaverId)->count();
    Schema::rename('kit_security_events', 'kit_security_events_away');
    try {
        [$status] = $http('leaver', 'DELETE', '/me/delete', ['password' => 'secret-leaver']);
        check($status === 500 && $held > 0 && HttpUser::query()->whereKey($leaverId)->exists() && ConciergeModels::membership()::query()->where('user_id', $leaverId)->count() === $held, 'with session-ui on and its security log table missing, the account deletion fails closed: the user and memberships are kept (#967)');
    } finally {
        Schema::rename('kit_security_events_away', 'kit_security_events');
    }
    // The same for its signed-in devices (0.23): without signed_in_devices the deletion refuses and rolls back, rather than leave the person's devices signed in.
    Schema::rename('signed_in_devices', 'signed_in_devices_away');
    try {
        [$status] = $http('leaver', 'DELETE', '/me/delete', ['password' => 'secret-leaver']);
        check($status === 500 && HttpUser::query()->whereKey($leaverId)->exists() && ConciergeModels::membership()::query()->where('user_id', $leaverId)->count() === $held, 'with session-ui on and its signed_in_devices table missing, the account deletion fails closed: the user and memberships are kept (#967)');
    } finally {
        Schema::rename('signed_in_devices_away', 'signed_in_devices');
    }
    RecordingAccountPurge::$seen = [];
    $seen = [];
    $session->put('marker', 'before');
    $before = $session->getId();
    [$status] = $http('leaver', 'DELETE', '/me/delete', ['password' => 'secret-leaver']);
    check($status === 200 && ! HttpUser::query()->whereKey($leaverId)->exists() && ConciergeModels::membership()::query()->where('user_id', $leaverId)->count() === 0 && DB::table('model_has_roles')->where('model_id', $leaverId)->count() === 0, 'a member who owns nothing deletes their account: the user, memberships and role rows go');
    check(RecordingAccountPurge::$seen === [[$leaverId, RecordingAccountPurge::$seen[0][1] ?? 0, true]] && RecordingAccountPurge::$seen[0][1] >= 1, 'the account purge handler ran once, inside the transaction, before the user row went');
    check(Auth::guard('web')->guest() && $session->get('marker') === null && $session->getId() !== $before, 'they are logged out and the session is invalidated');
    check((bool) DB::table('oauth_access_tokens')->where('id', str_repeat('b', 80))->value('revoked'), 'immediate: their API tokens are revoked with the account, as in the deferred mode');
    check((bool) DB::table('oauth_auth_codes')->where('id', str_repeat('e', 80))->value('revoked') && (bool) DB::table('oauth_device_codes')->where('id', str_repeat('e', 80))->value('revoked'), 'immediate: their unexchanged authorization and approved device codes are revoked too');
    $left = [(int) $acme->id, (int) $beta->id];
    sort($left);
    check(array_column($seen, 0) === ['deleting', 'deleted'] && $seen[0][1] >= 1 && $seen[0][2] === true, 'AccountDeleting runs inside the transaction, before the user row goes');
    check($seen[1][1] === 0 && $seen[1][2] === false && $seen[1][3] === $leaverId && $seen[1][4] === $left, 'AccountDeleted is dispatched after the commit with the user id and the workspaces they left');
    check(Queue::pushed(CallQueuedListener::class, fn (CallQueuedListener $job): bool => $job->class === PurgeAccountData::class && $job->data[0]->userId === $leaverId)->count() === 1, 'a queued purge listener is pushed once, with the deleted user id');
    check($owner($acme) === $am['owner']->id && $owner($beta) === $bm['outsider']->id, 'the workspaces they left keep their owners');

    // A sole owner, by default (kit.lifecycle.sole_owner unset, read as `refuse`): the account deletion is refused in plain words naming the workspace, with
    // its People page linked on the page, whether or not PurgesWorkspaceData is bound. Nothing is deleted, nothing purged, no event. The last part of the
    // copy follows workspace_delete. Settings › Delete workspace still deletes the workspace, and then the account goes.
    $app['cache']->store()->clear();
    check(config('kit.lifecycle.sole_owner') === 'refuse', 'kit.lifecycle.sole_owner is refuse by default (config/kit.php)');
    $people['alone'] = HttpUser::create(['name' => 'Alone', 'email' => 'alone@example.test', 'email_verified_at' => now(), 'password' => Hash::make('secret-alone')]);
    $aloneId = (int) $people['alone']->id;
    [$paving] = $workspace('Brooks Paving', 'brooks-paving', ['alone' => 'owner']);
    DB::table('kit_notes')->insert(['workspace_id' => $paving->id, 'author_id' => $aloneId, 'body' => 'Mine', 'colour' => 'yellow', 'pinned' => false, 'version' => 1, 'created_at' => now(), 'updated_at' => now()]);
    DB::table('settings_intents')->insert(['workspace_id' => $paving->id, 'actor_id' => $aloneId, 'intent_key' => 'settings-alone', 'fingerprint' => 'synthetic', 'result' => '{}']);
    $pavingRows = fn (): array => [HttpUser::query()->whereKey($aloneId)->count(), Workspace::query()->whereKey($paving->id)->count(), ConciergeModels::membership()::query()->where('workspace_id', $paving->id)->count(), ConciergeModels::ownership()::query()->whereKey($paving->id)->count(), DB::table('kit_notes')->where('workspace_id', $paving->id)->count(), DB::table('settings_intents')->where('workspace_id', $paving->id)->count(), DB::table('model_has_roles')->where((string) config('permission.column_names.team_foreign_key'), $paving->id)->count()];
    $pavingBefore = $pavingRows();
    check(! in_array(0, $pavingBefore, true), 'the sole owner of Brooks Paving holds a row in each table');
    $onDelete = "You're the only member of Brooks Paving. Make someone else its owner in People, or delete the workspace first.";
    $onClose = "You're the only member of Brooks Paving. Make someone else its owner in People, or ask support to close it.";
    $props = fn (string $page): array => json_decode($page, true, 512, JSON_THROW_ON_ERROR)['props'];
    foreach ([[true, $onDelete, true], [true, $onDelete, false], [false, $onClose, true], [false, $onClose, false]] as [$workspaceDelete, $copy, $bound]) {
        $when = 'workspace_delete '.($workspaceDelete ? 'on' : 'off').', PurgesWorkspaceData '.($bound ? 'bound' : 'unbound');
        $config->set('kit.lifecycle.workspace_delete', $workspaceDelete);
        $bound ? $app->bind(PurgesWorkspaceData::class, RecordingWorkspacePurge::class) : $app->offsetUnset(PurgesWorkspaceData::class);
        $seen = [];
        RecordingAccountPurge::$seen = [];
        RecordingWorkspacePurge::$seen = [];
        $app['cache']->store()->clear();
        [$status, $page] = $http('alone', 'GET', '/me/delete', inertia: true);
        $shown = $props($page);
        // A person with one workspace gets the short form, which resolves to it (WorkspaceUrl).
        check($status === 200 && $shown['unavailable'] === $copy && array_map(fn (array $action): array => [$action['label'], $action['url']], $shown['unavailable_actions']) === [['Make owner in People', $shown['unavailable_actions'][0]['url'] ?? null]] && in_array($shown['unavailable_actions'][0]['url'], ['/settings/people', '/@brooks-paving/settings/people'], true) && $shown['deletes'] === ['Brooks Paving'] && $shown['owned'] === [], $when.': the page shows the refusal in place of the form, naming Brooks Paving, with Make owner in People under it');
        [$status, $body] = $http('alone', 'DELETE', '/me/delete', ['password' => 'secret-alone']);
        check($status === 422 && (json_decode($body, true)['errors']['account'][0] ?? null) === $copy && $pavingRows() === $pavingBefore && $seen === [] && RecordingAccountPurge::$seen === [] && RecordingWorkspacePurge::$seen === [], $when.': the account deletion is refused 422 with "'.$copy.'", nothing deleted, no purge, no event');
    }
    $app->bind(PurgesWorkspaceData::class, RecordingWorkspacePurge::class);
    // Any value but `delete` refuses (fails closed).
    $config->set('kit.lifecycle.sole_owner', 'remove');
    check($http('alone', 'DELETE', '/me/delete', ['password' => 'secret-alone'])[0] === 422 && $pavingRows() === $pavingBefore, 'kit.lifecycle.sole_owner set to anything but delete refuses too: nothing deleted');
    $config->set('kit.lifecycle.sole_owner', 'refuse');
    // Two workspaces only they belong to: both named, in the plural.
    [$second] = $workspace('Alder Supply', 'alder-supply', ['alone' => 'owner']);
    $config->set('kit.lifecycle.workspace_delete', true);
    $app['cache']->store()->clear();
    $shown = $props($http('alone', 'GET', '/me/delete', inertia: true)[1]);
    [$status, $body] = $http('alone', 'DELETE', '/me/delete', ['password' => 'secret-alone']);
    $plural = "You're the only member of Alder Supply and Brooks Paving. Make someone else the owner of each in People, or delete those workspaces first.";
    check($shown['unavailable'] === $plural && array_column($shown['unavailable_actions'], 'label') === ['Make owner in People (Alder Supply)', 'Make owner in People (Brooks Paving)'] && array_column($shown['unavailable_actions'], 'url') === ['/@alder-supply/settings/people', '/@brooks-paving/settings/people'] && $status === 422 && (json_decode($body, true)['errors']['account'][0] ?? null) === $plural && $pavingRows() === $pavingBefore, 'two workspaces only they belong to: both named, each with its People page, and the deletion refused');
    $config->set('kit.lifecycle.workspace_delete', false);
    check(str_ends_with((string) json_decode($http('alone', 'DELETE', '/me/delete', ['password' => 'secret-alone'])[1], true)['errors']['account'][0], 'or ask support to close them.'), 'and with workspace_delete off, "or ask support to close them"');
    // The app's own links follow the kit's, given the person and the workspaces (DeleteAccount::unavailableActionsUsing()); anything but a GET Action is dropped.
    DeleteAccount::unavailableActionsUsing(fn (Model $user, array $names): array => [new Action('Close the company', '/close-company?for='.$user->getKey().'&n='.count($names), 'get'), 'not an action', new Action('Close now', '/close-company')]);
    $shown = $props($http('alone', 'GET', '/me/delete', inertia: true)[1]);
    check(array_map(fn (array $action): array => [$action['label'], $action['url']], $shown['unavailable_actions']) === [['Make owner in People (Alder Supply)', '/@alder-supply/settings/people'], ['Make owner in People (Brooks Paving)', '/@brooks-paving/settings/people'], ['Close the company', '/close-company?for='.$aloneId.'&n=2']], 'an app\'s own link (a Close the company page) follows Make owner in People');
    DeleteAccount::unavailableActionsUsing(null);
    check(count($props($http('alone', 'GET', '/me/delete', inertia: true)[1])['unavailable_actions']) === 2, 'and goes once the app unsets it');
    // Settings › Delete workspace works under refuse; once they own nothing alone, the account goes. Alder Supply goes through a deferred purge and is
    // still closed (deleting_at) when the account is deleted: a workspace already being deleted refuses nothing, and only the person's own membership and
    // ownership there go with the account, the rest left for the host's job.
    $config->set('kit.lifecycle.workspace_delete', true);
    $app->bind(PurgesWorkspaceData::class, DeferredWorkspacePurge::class);
    DeferredWorkspacePurge::$begun = [];
    DB::table('kit_notes')->insert(['workspace_id' => $second->id, 'author_id' => $aloneId, 'body' => 'Alder', 'colour' => 'yellow', 'pinned' => false, 'version' => 1, 'created_at' => now(), 'updated_at' => now()]);
    $app['cache']->store()->clear();
    check($http('alone', 'DELETE', '/@alder-supply/settings/delete', ['confirmation' => 'Alder Supply', 'password' => 'secret-alone'])[0] === 200 && Workspace::query()->findOrFail($second->id)->isDeleting() && count(DeferredWorkspacePurge::$begun) === 1, 'under refuse, Settings › Delete workspace still deletes a workspace they own alone (here closing it for a deferred purge)');
    $app->bind(PurgesWorkspaceData::class, RecordingWorkspacePurge::class);
    $app['cache']->store()->clear();
    check($http('alone', 'DELETE', '/@brooks-paving/settings/delete', ['confirmation' => 'Brooks Paving', 'password' => 'secret-alone'])[0] === 200 && array_sum(array_slice($pavingRows(), 1)) === 0, 'and Brooks Paving, with its rows');
    $app['cache']->store()->clear();
    $shown = $props($http('alone', 'GET', '/me/delete', inertia: true)[1]);
    check($shown['unavailable'] === null && $shown['unavailable_actions'] === [] && $shown['deletes'] === [] && $shown['owned'] === [], 'Alder Supply, closed for its deferred purge, refuses nothing: the page offers the form and names no workspace');
    [$status] = $http('alone', 'DELETE', '/me/delete', ['password' => 'secret-alone']);
    $alder = Workspace::query()->find($second->id);
    check($status === 200 && HttpUser::query()->whereKey($aloneId)->doesntExist() && $alder?->isDeleting() === true && ConciergeModels::membership()::query()->where('workspace_id', $second->id)->count() === 0 && ConciergeModels::ownership()::query()->whereKey($second->id)->count() === 0 && DB::table('kit_notes')->where('workspace_id', $second->id)->count() === 1 && count(DeferredWorkspacePurge::$begun) === 1, 'owning nothing alone any more, the person deletes their account: the closed Alder Supply stays closed for the host\'s job, without their membership and ownership, its other rows kept and begin() not run again');
    check(app(FinishWorkspaceDeletion::class)((int) $second->id) === true && Workspace::query()->whereKey($second->id)->doesntExist() && DB::table('kit_notes')->where('workspace_id', $second->id)->count() === 0, 'the host\'s job then finishes Alder Supply');

    // A sole owner with kit.lifecycle.sole_owner `delete` (v0.187.0's behaviour, for an app that opts in): the workspace goes with the account, through the
    // workspace deletion (its purge, rows and events), and with workspace_delete off too, since the flag turns on the Delete workspace page, not this. Another
    // person's workspace is never touched. Every check below runs with `delete`.
    $config->set('kit.lifecycle.sole_owner', 'delete');
    $app['cache']->store()->clear();
    $people['solo'] = HttpUser::create(['name' => 'Solo', 'email' => 'solo@example.test', 'email_verified_at' => now(), 'password' => Hash::make('secret-solo')]);
    $people['former'] = HttpUser::create(['name' => 'Former', 'email' => 'former@example.test', 'email_verified_at' => now(), 'password' => Hash::make('secret-former')]);
    [$studio, $sm] = $workspace('Solo Studio', 'solo-studio', ['solo' => 'owner', 'former' => 'member']);
    // A former member: their removed membership does not make the workspace shared, and goes with it.
    $sm['former']->forceFill(['status' => MembershipStatus::Removed, 'removed_at' => now()])->save();
    $join($acme, 'solo', 'member');
    $soloId = (int) $people['solo']->id;
    DB::table('kit_notes')->insert(['workspace_id' => $studio->id, 'author_id' => $soloId, 'body' => 'Mine', 'colour' => 'yellow', 'pinned' => false, 'version' => 1, 'created_at' => now(), 'updated_at' => now()]);
    DB::table('workspace_entitlements')->insert(['workspace_id' => $studio->id, 'kind' => 'synthetic-plan']);
    DB::table('complimentary_grants')->insert(['workspace_id' => $studio->id, 'granted_by' => $soloId, 'intent_key' => 'grant-solo', 'fingerprint' => 'synthetic', 'reason' => 'synthetic', 'expires_at' => now()->addMonth()]);
    DB::table('settings_intents')->insert(['workspace_id' => $studio->id, 'actor_id' => $soloId, 'intent_key' => 'settings-solo', 'fingerprint' => 'synthetic', 'result' => '{}']);
    DB::table('audit_events')->insert(['actor_id' => $soloId, 'workspace_id' => $studio->id, 'event' => 'synthetic.solo', 'details' => '{}', 'created_at' => now()]);
    $studioRows = fn (): array => [Workspace::query()->whereKey($studio->id)->count(), ConciergeModels::membership()::query()->where('workspace_id', $studio->id)->count(), ConciergeModels::ownership()::query()->whereKey($studio->id)->count(), DB::table('kit_notes')->where('workspace_id', $studio->id)->count(), DB::table('workspace_entitlements')->where('workspace_id', $studio->id)->count(), DB::table('complimentary_grants')->where('workspace_id', $studio->id)->count(), DB::table('settings_intents')->where('workspace_id', $studio->id)->count(), DB::table('model_has_roles')->where((string) config('permission.column_names.team_foreign_key'), $studio->id)->count()];
    // Every other person's workspace, as it stands: rows by workspace, and each membership's status.
    $others = fn (): array => Workspace::query()->whereKeyNot($studio->id)->orderBy('id')->get()->mapWithKeys(fn (Workspace $at): array => [$at->id => [$at->name, $owner($at), ConciergeModels::membership()::query()->where('workspace_id', $at->id)->where('user_id', '!=', $soloId)->orderBy('id')->get()->map(fn ($m): string => $m->id.':'.$m->status->value)->all(), DB::table('kit_notes')->where('workspace_id', $at->id)->count(), DB::table('model_has_roles')->where((string) config('permission.column_names.team_foreign_key'), $at->id)->where('model_id', '!=', $soloId)->count()]])->all();
    $othersBefore = $others();
    check(! in_array(0, $studioRows(), true) && count($othersBefore) >= 2, 'the sole owner\'s workspace holds a row in each table before the deletion');
    $config->set('kit.lifecycle.workspace_delete', false);
    [$status, $page] = $http('solo', 'GET', '/me/delete', inertia: true);
    check($status === 200 && str_contains($page, '"owned":[]') && str_contains($page, '"deletes":["Solo Studio"]'), 'the page names the workspace the sole owner\'s account deletion takes with it, and asks for no transfer');
    // Someone else in it makes it shared, whatever their membership: a suspended member, then a scoped guest (active, guest-only). Refused, every row kept.
    $people['helper'] = HttpUser::create(['name' => 'Helper', 'email' => 'helper@example.test', 'email_verified_at' => now(), 'password' => Hash::make('secret-helper')]);
    $helper = $join($studio, 'helper', 'member');
    $before = $studioRows();
    $seen = [];
    RecordingAccountPurge::$seen = [];
    RecordingWorkspacePurge::$seen = [];
    $helper->forceFill(['status' => MembershipStatus::Suspended, 'suspended_at' => now()])->save();
    [$status, $body] = $http('solo', 'DELETE', '/me/delete', ['password' => 'secret-solo']);
    check($status === 422 && str_contains($body, 'You own Solo Studio, where other people are members') && HttpUser::query()->whereKey($soloId)->exists() && $studioRows() === $before && $seen === [] && RecordingAccountPurge::$seen === [] && RecordingWorkspacePurge::$seen === [], 'with a suspended member in it, the sole owner is told to transfer (422): every row kept, no purge, no event');
    $helper->forceFill(['status' => MembershipStatus::Active, 'suspended_at' => null])->save();
    GuestAwareConcierge::$guests[] = (int) $helper->id;
    check($concierge->isScopedGuest($helper->fresh()), 'the second case\'s membership is a scoped guest');
    [$status, $body] = $http('solo', 'DELETE', '/me/delete', ['password' => 'secret-solo']);
    check($status === 422 && str_contains($body, 'You own Solo Studio, where other people are members') && HttpUser::query()->whereKey($soloId)->exists() && $studioRows() === $before && $seen === [] && RecordingAccountPurge::$seen === [] && RecordingWorkspacePurge::$seen === [], 'with a scoped guest in it, the sole owner is told to transfer (422): every row kept, no purge, no event');
    // The helper leaves: a removed membership, which doesn't make the workspace shared and goes with it.
    GuestAwareConcierge::$guests = array_values(array_diff(GuestAwareConcierge::$guests, [(int) $helper->id]));
    $helper->forceFill(['status' => MembershipStatus::Removed, 'removed_at' => now()])->save();
    // Deleting the workspace needs the host's workspace purge, flag or not. Unbound, it is refused in the same plain words as under refuse: the page shows
    // them in place of the form, the deletion is a 422 with the same words (never a 500), nothing is deleted, and kit:preflight's probe warns.
    $app->offsetUnset(PurgesWorkspaceData::class);
    [$status, $page] = $http('solo', 'GET', '/me/delete', inertia: true);
    $unbound = "You're the only member of Solo Studio. Make someone else its owner in People, or ask support to close it.";
    check($status === 200 && $props($page)['unavailable'] === $unbound && array_column($props($page)['unavailable_actions'], 'label') === ['Make owner in People'] && ($app->make('kit.account-delete-workspace-purge-missing'))() === true, 'sole_owner delete with no PurgesWorkspaceData bound: the page shows the plain refusal in place of the form, with People linked, and kit:preflight\'s probe is on');
    $config->set('kit.lifecycle.sole_owner', 'refuse');
    check(($app->make('kit.account-delete-workspace-purge-missing'))() === false, 'under refuse, an unbound workspace purge needs no warning: kit:preflight\'s probe is off');
    $config->set('kit.lifecycle.sole_owner', 'delete');
    [$status, $body] = $http('solo', 'DELETE', '/me/delete', ['password' => 'secret-solo']);
    check($status === 422 && (json_decode($body, true)['errors']['account'][0] ?? null) === $unbound && HttpUser::query()->whereKey($soloId)->exists() && ! in_array(0, $studioRows(), true) && $seen === [] && RecordingAccountPurge::$seen === [], 'with no PurgesWorkspaceData bound, the sole owner\'s account deletion is refused 422 with the same words: nothing deleted, no event');
    // A person who owns nothing needs no workspace purge: their deletion goes ahead unbound.
    $people['leaver2'] = HttpUser::create(['name' => 'Leaver Two', 'email' => 'leaver2@example.test', 'email_verified_at' => now(), 'password' => Hash::make('secret-leaver2')]);
    $join($acme, 'leaver2', 'member');
    $leaver2Id = (int) $people['leaver2']->id;
    check($props($http('leaver2', 'GET', '/me/delete', inertia: true)[1])['unavailable'] === null, 'a person who owns nothing sees the form with no workspace purge bound');
    check($http('leaver2', 'DELETE', '/me/delete', ['password' => 'secret-leaver2'])[0] === 200 && HttpUser::query()->whereKey($leaver2Id)->doesntExist() && ConciergeModels::membership()::query()->where('user_id', $leaver2Id)->doesntExist(), 'a leaver deletes their account with no PurgesWorkspaceData bound');
    $app->bind(PurgesWorkspaceData::class, RecordingWorkspacePurge::class);
    check(($app->make('kit.account-delete-workspace-purge-missing'))() === false, 'with the workspace purge bound, kit:preflight\'s probe is off');
    $seen = [];
    RecordingAccountPurge::$seen = [];
    RecordingWorkspacePurge::$seen = [];
    $lifecycle = [];
    Event::listen(WorkspaceDeleting::class, function (WorkspaceDeleting $event) use (&$lifecycle): void {
        $lifecycle[] = ['workspace.deleting', DB::transactionLevel(), $event->workspaceId, $event->memberUserIds, $event->actorId];
    });
    Event::listen(WorkspaceDeleted::class, function (WorkspaceDeleted $event) use (&$lifecycle): void {
        $lifecycle[] = ['workspace.deleted', DB::transactionLevel(), $event->workspaceId, $event->memberUserIds, $event->actorId];
    });
    Event::listen(AccountDeleted::class, function (AccountDeleted $event) use (&$lifecycle): void {
        $lifecycle[] = ['account.deleted', DB::transactionLevel(), $event->userId, $event->workspaceIds];
    });
    $memberIds = [$soloId, (int) $people['former']->id, (int) $people['helper']->id];
    sort($memberIds);
    [$status] = $http('solo', 'DELETE', '/me/delete', ['password' => 'secret-solo']);
    check($status === 200 && ! HttpUser::query()->whereKey($soloId)->exists() && array_sum($studioRows()) === 0, 'with workspace_delete off, the sole owner deletes their account: their workspace goes with it, its memberships, ownership, roles, notes, settings intents, entitlement and grant included');
    check(RecordingWorkspacePurge::$seen === [[(int) $studio->id, RecordingWorkspacePurge::$seen[0][1] ?? 0, 3]] && RecordingWorkspacePurge::$seen[0][1] >= 1, 'the host\'s workspace purge ran once for it, inside the transaction, before the kit\'s rows went');
    check($lifecycle === [['workspace.deleting', $lifecycle[0][1] ?? 0, (int) $studio->id, $memberIds, $soloId], ['workspace.deleted', 0, (int) $studio->id, $memberIds, $soloId], ['account.deleted', 0, $soloId, [(int) $acme->id]]] && $lifecycle[0][1] >= 1, 'WorkspaceDeleting inside the transaction, then WorkspaceDeleted and AccountDeleted after the commit; the account\'s event lists only the workspace they left');
    check(DB::table('audit_events')->where('event', 'synthetic.solo')->count() === 1, 'the workspace\'s audit row outlives it, as in a workspace deletion');
    check($others() === $othersBefore, 'every other person\'s workspace is untouched: its owner, members, roles and notes; only the deleted person\'s own membership there went');
    $config->set('kit.lifecycle.workspace_delete', true);

    // A deferred workspace purge: the sole owner's workspace closes as Settings › Delete workspace closes it (audited, begin() after the commit), and the
    // person's own membership and ownership go, so the account goes now and the host's job finishes the workspace.
    $app['cache']->store()->clear();
    $people['solo2'] = HttpUser::create(['name' => 'Solo Two', 'email' => 'solo2@example.test', 'email_verified_at' => now(), 'password' => Hash::make('secret-solo2')]);
    [$second] = $workspace('Second Studio', 'second-studio', ['solo2' => 'owner']);
    $solo2Id = (int) $people['solo2']->id;
    DB::table('kit_notes')->insert(['workspace_id' => $second->id, 'author_id' => $solo2Id, 'body' => 'Mine', 'colour' => 'yellow', 'pinned' => false, 'version' => 1, 'created_at' => now(), 'updated_at' => now()]);
    $app->bind(PurgesWorkspaceData::class, DeferredWorkspacePurge::class);
    DeferredWorkspacePurge::$begun = [];
    [$status] = $http('solo2', 'DELETE', '/me/delete', ['password' => 'secret-solo2']);
    $second->refresh();
    check($status === 200 && ! HttpUser::query()->whereKey($solo2Id)->exists() && $second->isDeleting() && (int) $second->deleting_by === $solo2Id && DB::table('kit_notes')->where('workspace_id', $second->id)->count() === 1, 'deferred workspace purge: the account goes and its workspace is closed, its rows kept for the host\'s job');
    check(DeferredWorkspacePurge::$begun === [[(int) $second->id, 0, true]] && DB::table('audit_events')->where('workspace_id', $second->id)->where('event', 'workspace.deletion_started')->where('actor_id', $solo2Id)->count() === 1, 'the close is audited as a workspace deletion\'s, and begin() ran once after the account\'s commit');
    check(app(FinishWorkspaceDeletion::class)((int) $second->id) === true && Workspace::query()->whereKey($second->id)->doesntExist() && DB::table('kit_notes')->where('workspace_id', $second->id)->count() === 0, 'the finish hook then deletes the workspace with its rows');
    // A workspace begin() that throws (the host's queue is down) is reported, and the account's commit still owes, and delivers, AccountDeleted.
    $people['solo5'] = HttpUser::create(['name' => 'Solo Five', 'email' => 'solo5@example.test', 'email_verified_at' => now(), 'password' => Hash::make('secret-solo5')]);
    [$fifth] = $workspace('Fifth Studio', 'fifth-studio', ['solo5' => 'owner']);
    $solo5Id = (int) $people['solo5']->id;
    DeferredWorkspacePurge::$begun = [];
    DeferredWorkspacePurge::$throw = true;
    $lifecycle = [];
    try {
        [$status] = $http('solo5', 'DELETE', '/me/delete', ['password' => 'secret-solo5']);
    } finally {
        DeferredWorkspacePurge::$throw = false;
    }
    check($status === 200 && HttpUser::query()->whereKey($solo5Id)->doesntExist() && Workspace::query()->findOrFail($fifth->id)->isDeleting() && DeferredWorkspacePurge::$begun === [[(int) $fifth->id, 0, true]], 'a workspace begin() that throws after the account\'s commit leaves the account deleted and the workspace closed, for the host to dispatch again');
    check(in_array(['account.deleted', 0, $solo5Id, []], $lifecycle, true), 'and AccountDeleted is still dispatched after the commit');
    $app->bind(PurgesWorkspaceData::class, RecordingWorkspacePurge::class);

    // Deferred account deletion: the handler implements DefersAccountPurge. The account closes at once and nothing is deleted until the finish hook.
    $app['cache']->store()->clear();
    $people['closer'] = HttpUser::create(['name' => 'Closer', 'email' => 'closer@example.test', 'email_verified_at' => now(), 'password' => Hash::make('secret-closer')]);
    $join($acme, 'closer', 'member');
    $closerId = (int) $people['closer']->id;
    DB::table('oauth_access_tokens')->insert(['id' => str_repeat('a', 80), 'user_id' => $closerId, 'client_id' => '00000000-0000-0000-0000-000000000000', 'name' => 'synthetic', 'scopes' => '[]', 'revoked' => false, 'created_at' => now(), 'updated_at' => now(), 'expires_at' => now()->addDay()]);
    $app->bind(PurgesAccountData::class, DeferredAccountPurge::class);
    $seen = [];
    $accountsBefore = Queue::pushed(CallQueuedListener::class, fn (CallQueuedListener $job): bool => $job->class === PurgeAccountData::class)->count();
    DB::table('oauth_auth_codes')->insert(['id' => str_repeat('f', 80), 'user_id' => $closerId, 'client_id' => '00000000-0000-0000-0000-000000000000', 'scopes' => '[]', 'revoked' => false, 'expires_at' => now()->addMinutes(10)]);
    DB::table('oauth_device_codes')->insert(['id' => str_repeat('f', 80), 'user_id' => $closerId, 'client_id' => '00000000-0000-0000-0000-000000000000', 'user_code' => strtoupper(str_repeat('f', 8)), 'scopes' => '[]', 'revoked' => false, 'user_approved_at' => now(), 'expires_at' => now()->addMinutes(10)]);
    [$status, $body] = $http('closer', 'DELETE', '/me/delete', ['password' => 'secret-closer']);
    check($status === 200 && str_contains($body, '"deleting":true') && HttpUser::query()->whereKey($closerId)->exists(), 'deferred: the account deletion answers deleting and the user row stays for the host\'s job');
    check(! ConciergeModels::account()::query()->find($closerId)?->isActive() && DB::table('account_deletions')->where('user_id', $closerId)->exists(), 'deferred: the account is closed at once (its Concierge account deactivated, a account_deletions row)');
    check(ConciergeModels::membership()::query()->where('user_id', $closerId)->where('status', MembershipStatus::Active)->doesntExist() && (bool) DB::table('oauth_access_tokens')->where('user_id', $closerId)->value('revoked') && Auth::guard('web')->guest(), 'deferred: their workspaces are left, their API tokens revoked and the session signed out');
    check((bool) DB::table('oauth_auth_codes')->where('id', str_repeat('f', 80))->value('revoked') && (bool) DB::table('oauth_device_codes')->where('id', str_repeat('f', 80))->value('revoked'), 'deferred: their unexchanged authorization and approved device codes are revoked too');
    check(DeferredAccountPurge::$begun === [[$closerId, 0, true]] && array_column($seen, 0) === ['deleting'], 'deferred: begin() ran once after the commit, with the account already closed; AccountDeleting at the close, AccountDeleted not yet');
    $signIn = null;
    try {
        Auth::guard('web')->attempt(['email' => 'closer@example.test', 'password' => 'secret-closer']);
    } catch (ValidationException $refused) {
        $signIn = $refused->errors()['email'][0] ?? null;
    }
    check(is_string($signIn) && Auth::guard('web')->guest(), 'closed: signing in is refused with a message ('.$signIn.')');
    check(refusal(fn () => app(FinishAccountDeletion::class)((int) $people['member']->id)) === 'account_not_deleting' && HttpUser::query()->whereKey($people['member']->id)->exists(), 'the account finish hook refuses an account that is not being deleted, and deletes nothing');
    $seen = [];
    check(app(FinishAccountDeletion::class)($closerId) === true && ! HttpUser::query()->whereKey($closerId)->exists() && ConciergeModels::membership()::query()->where('user_id', $closerId)->count() === 0 && ConciergeModels::account()::query()->whereKey($closerId)->doesntExist() && DB::table('account_deletions')->where('user_id', $closerId)->doesntExist(), 'the account finish hook deletes the user, their memberships, Concierge account and the deletion record');
    check(array_column($seen, 0) === ['deleted'] && $seen[0][1] === 0 && $seen[0][3] === $closerId && $seen[0][4] === [(int) $acme->id] && Queue::pushed(CallQueuedListener::class, fn (CallQueuedListener $job): bool => $job->class === PurgeAccountData::class)->count() === $accountsBefore + 1, 'AccountDeleted follows the finish hook\'s commit, with the workspaces they left');
    $seen = [];
    check(app(FinishAccountDeletion::class)($closerId) === false && $seen === [], 'calling the account finish hook twice is a no-op');
    // A sole owner in the deferred account mode: their workspace is deleted at the close, before the host's job, and the finish hook then deletes the user.
    $people['solo3'] = HttpUser::create(['name' => 'Solo Three', 'email' => 'solo3@example.test', 'email_verified_at' => now(), 'password' => Hash::make('secret-solo3')]);
    [$third] = $workspace('Third Studio', 'third-studio', ['solo3' => 'owner']);
    $solo3Id = (int) $people['solo3']->id;
    [$status] = $http('solo3', 'DELETE', '/me/delete', ['password' => 'secret-solo3']);
    check($status === 200 && Workspace::query()->whereKey($third->id)->doesntExist() && ConciergeModels::membership()::query()->where('workspace_id', $third->id)->doesntExist() && DB::table('account_deletions')->where('user_id', $solo3Id)->value('workspace_ids') === '[]', 'deferred account: the sole owner\'s workspace is deleted at the close, and is not among the workspaces they left');
    check(app(FinishAccountDeletion::class)($solo3Id) === true && HttpUser::query()->whereKey($solo3Id)->doesntExist(), 'deferred account: the finish hook then deletes the sole owner');
    // Deferred account and a deferred workspace whose begin() throws: the account's own begin() still runs, so the closed account is never stranded.
    $people['solo4'] = HttpUser::create(['name' => 'Solo Four', 'email' => 'solo4@example.test', 'email_verified_at' => now(), 'password' => Hash::make('secret-solo4')]);
    [$fourth] = $workspace('Fourth Studio', 'fourth-studio', ['solo4' => 'owner']);
    $solo4Id = (int) $people['solo4']->id;
    $app->bind(PurgesWorkspaceData::class, DeferredWorkspacePurge::class);
    DeferredWorkspacePurge::$begun = [];
    DeferredWorkspacePurge::$throw = true;
    DeferredAccountPurge::$begun = [];
    try {
        [$status] = $http('solo4', 'DELETE', '/me/delete', ['password' => 'secret-solo4']);
    } finally {
        DeferredWorkspacePurge::$throw = false;
        $app->bind(PurgesWorkspaceData::class, RecordingWorkspacePurge::class);
    }
    check($status === 200 && DeferredWorkspacePurge::$begun === [[(int) $fourth->id, 0, true]] && DeferredAccountPurge::$begun === [[$solo4Id, 0, true]], 'deferred account: a workspace begin() that throws is reported, and the account\'s own begin() still runs after the commit');
    check(Workspace::query()->findOrFail($fourth->id)->isDeleting() && DB::table('account_deletions')->where('user_id', $solo4Id)->exists() && app(FinishAccountDeletion::class)($solo4Id) === true && HttpUser::query()->whereKey($solo4Id)->doesntExist(), 'the workspace stays closed for the host, and the account\'s finish hook deletes the person');

    // A host that keeps the user row (RESTRICT history): DeletesAccountRow anonymises it. The finish hook succeeds, the row stays closed, and a retry is a no-op.
    $app['cache']->store()->clear();
    check($http('member', 'DELETE', '/me/delete', [])[0] === 422 && HttpUser::query()->whereKey($people['member']->id)->exists(), 'an account deletion without the password is refused (422)');
    $people['anon'] = HttpUser::create(['name' => 'Anon', 'email' => 'anon@example.test', 'email_verified_at' => now(), 'password' => Hash::make('secret-anon')]);
    $join($acme, 'anon', 'member');
    $anonId = (int) $people['anon']->id;
    $app->bind(DeletesAccountRow::class, AnonymisingAccountRow::class);
    check($http('anon', 'DELETE', '/me/delete', ['password' => 'secret-anon'])[0] === 200 && DB::table('account_deletions')->where('user_id', $anonId)->exists(), 'deferred: the account to anonymise is closed');
    $seen = [];
    check(app(FinishAccountDeletion::class)($anonId) === true && HttpUser::query()->whereKey($anonId)->value('name') === 'Deleted person' && ConciergeModels::membership()::query()->where('user_id', $anonId)->doesntExist(), 'with DeletesAccountRow bound the finish hook anonymises the user row instead of deleting it, and the kit\'s rows go');
    check(! ConciergeModels::account()::query()->find($anonId)?->isActive() && DB::table('account_deletions')->where('user_id', $anonId)->whereNotNull('finished_at')->exists() && array_column($seen, 0) === ['deleted'], 'the anonymised row stays closed (Concierge account deactivated), its record is marked finished, and AccountDeleted is dispatched');
    $refused = false;
    try {
        Auth::guard('web')->attempt(['email' => HttpUser::query()->whereKey($anonId)->value('email'), 'password' => 'secret-anon']);
    } catch (ValidationException) {
        $refused = true;
    }
    check($refused && Auth::guard('web')->guest(), 'the anonymised account cannot sign in');
    $seen = [];
    check(app(FinishAccountDeletion::class)($anonId) === false && $seen === [] && HttpUser::query()->whereKey($anonId)->exists(), 'calling the finish hook again on the anonymised account is a no-op (false)');
    $app->offsetUnset(DeletesAccountRow::class);

    // The kit's own anonymiser (kit.lifecycle.account_user_row = anonymise, nothing bound): a "Deleted user" tombstone with every personal trace erased.
    if (! Schema::hasTable('sessions')) {
        Schema::create('sessions', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->foreignId('user_id')->nullable()->index();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->longText('payload');
            $table->integer('last_activity')->index();
        });
    }
    $config = $app['config'];
    $config->set('kit.lifecycle.account_user_row', 'anonymise');
    $people['tomb'] = HttpUser::create(['name' => 'Tomb Stone', 'email' => 'tomb@example.test', 'email_verified_at' => now(), 'password' => Hash::make('secret-tomb')]);
    $join($acme, 'tomb', 'member');
    $tombId = (int) $people['tomb']->id;
    $image = $base.'/avatar.png';
    imagepng(imagecreatetruecolor(4, 4), $image);
    $media = UserAvatar::query()->findOrFail($tombId)->addMedia($image)->toMediaCollection('avatar', 'local');
    $file = $media->getPath();
    DB::table('sessions')->insert(['id' => 'tomb-session', 'user_id' => $tombId, 'payload' => '', 'last_activity' => time()]);
    check(is_file($file), 'the person has an avatar file before deletion');
    check($http('tomb', 'DELETE', '/me/delete', ['password' => 'secret-tomb'])[0] === 200, 'deferred: the account to anonymise (kit anonymiser) is closed');
    check(app(FinishAccountDeletion::class)($tombId) === true, 'the finish hook anonymises with the kit\'s AnonymiseAccountRow when account_user_row is anonymise');
    $tomb = DB::table('users')->where('id', $tombId)->first();
    check($tomb !== null && $tomb->name === AnonymiseAccountRow::NAME && $tomb->email === 'deleted-'.$tombId.'@deleted.invalid' && $tomb->email_verified_at === null && ! Hash::check('secret-tomb', (string) $tomb->password), 'the row stays as a "Deleted user" tombstone: name and email replaced, unverified, the old password no longer works');
    check(! str_contains(json_encode($tomb), 'Tomb') && ! str_contains(json_encode($tomb), 'tomb@'), 'no trace of the name or email is left on the row');
    check(! is_file($file) && DB::table('media')->where('model_id', (string) $tombId)->doesntExist(), 'their avatar file and media rows are deleted');
    check(DB::table('sessions')->where('user_id', $tombId)->doesntExist() && ConciergeModels::membership()::query()->where('user_id', $tombId)->doesntExist() && ! ConciergeModels::account()::query()->find($tombId)?->isActive(), 'their sessions and memberships are gone, and the account stays deactivated');
    $refused = false;
    try {
        Auth::guard('web')->attempt(['email' => 'deleted-'.$tombId.'@deleted.invalid', 'password' => 'secret-tomb']);
    } catch (ValidationException) {
        $refused = true;
    }
    check(Auth::guard('web')->guest(), 'the tombstone cannot sign in');
    // Fails closed: an unknown mode deletes nothing.
    $config->set('kit.lifecycle.account_user_row', 'shred');
    $people['odd'] = HttpUser::create(['name' => 'Odd Mode', 'email' => 'odd@example.test', 'email_verified_at' => now(), 'password' => Hash::make('secret-odd')]);
    $join($acme, 'odd', 'member');
    $oddId = (int) $people['odd']->id;
    $http('odd', 'DELETE', '/me/delete', ['password' => 'secret-odd']);
    $error = refusal(fn () => app(FinishAccountDeletion::class)($oddId));
    check(is_string($error) && str_contains($error, 'account_user_row') && HttpUser::query()->whereKey($oddId)->value('name') === 'Odd Mode' && ConciergeModels::membership()::query()->where('user_id', $oddId)->exists(), 'an unknown account_user_row is a configuration error, and nothing is deleted');
    $config->set('kit.lifecycle.account_user_row', 'delete');
    check(app(FinishAccountDeletion::class)($oddId) === true && HttpUser::query()->whereKey($oddId)->doesntExist(), 'account_user_row delete (the 0.7 default) hard-deletes the row');

    // Immediate mode with the kit's anonymiser: the kept row closes like the deferred mode's, so neither a token nor a password gets back in.
    $app->bind(PurgesAccountData::class, RecordingAccountPurge::class);
    $config->set('kit.lifecycle.account_user_row', 'anonymise');
    $people['kept'] = HttpUser::create(['name' => 'Kept Row', 'email' => 'kept@example.test', 'email_verified_at' => now(), 'password' => Hash::make('secret-kept')]);
    $join($acme, 'kept', 'member');
    $keptId = (int) $people['kept']->id;
    DB::table('oauth_access_tokens')->insert(['id' => str_repeat('c', 80), 'user_id' => $keptId, 'client_id' => '00000000-0000-0000-0000-000000000000', 'name' => 'synthetic', 'scopes' => '[]', 'revoked' => false, 'created_at' => now(), 'updated_at' => now(), 'expires_at' => now()->addDay()]);
    DB::table('sessions')->insert(['id' => 'kept-session', 'user_id' => $keptId, 'payload' => '', 'last_activity' => time()]);
    check($http('kept', 'DELETE', '/me/delete', ['password' => 'secret-kept'])[0] === 200 && HttpUser::query()->whereKey($keptId)->value('name') === 'Deleted user' && DB::table('account_deletions')->where('user_id', $keptId)->doesntExist(), 'immediate + anonymise: the row is kept, anonymised, in the request');
    check(! ConciergeModels::account()::query()->find($keptId)?->isActive() && ConciergeModels::account()::query()->whereKey($keptId)->exists(), 'immediate + anonymise: its Concierge account is kept, deactivated, rather than deleted');
    check((bool) DB::table('oauth_access_tokens')->where('id', str_repeat('c', 80))->value('revoked') && DB::table('sessions')->where('user_id', $keptId)->doesntExist(), 'immediate + anonymise: its API tokens are revoked and its sessions ended');
    Auth::guard('web')->logout();
    try {
        Auth::guard('web')->attempt(['email' => 'deleted-'.$keptId.'@deleted.invalid', 'password' => 'secret-kept']);
    } catch (ValidationException) {
    }
    check(Auth::guard('web')->guest(), 'immediate + anonymise: the kept row cannot sign in');
    $config->set('kit.lifecycle.account_user_row', 'delete');

    // Every table with a foreign key to a workspace or to its memberships, or a workspace_id column, read from the migrated schema (the kit's migrations,
    // Concierge's and the others this check runs): each is seeded for a workspace, which then goes through Settings › Delete workspace, and another through
    // a sole owner's account deletion (sole_owner delete), on SQLite and PostgreSQL. Afterwards none holds a row for either. A migration that adds such a
    // key or column fails here until the table is seeded below and deleted by DeleteWorkspace::deleteRows(). The audit trail is the exception: its rows
    // stay, their workspace_id nulled, as does any other key that nulls on delete. A table whose key to one already collected neither cascades nor nulls
    // (a second-order child, such as a RESTRICT key to kit_notes) blocks that table's delete just the same, so it is collected too, until nothing changes.
    $membershipsTable = (new (ConciergeModels::membership()))->getTable();
    $referencing = function () use ($pgsql, $schema, $membershipsTable): array {
        $keys = [];
        $tables = array_values(array_unique(array_column(array_filter(Schema::getTables(), fn (array $table): bool => ! $pgsql || $table['schema'] === $schema), 'name')));
        $foreign = array_combine($tables, array_map(fn (string $table): array => Schema::getForeignKeys($table), $tables));
        foreach ($tables as $table) {
            foreach ($foreign[$table] as $key) {
                if (in_array($key['foreign_table'], ['workspaces', $membershipsTable], true) && strtolower((string) $key['on_delete']) !== 'set null') {
                    $keys[] = [$table, $key['columns'], $key['foreign_table'], null];
                }
            }
            // A workspace_id with no key to the workspace (mcp_runs, user_state) is the workspace's all the same.
            if ($table !== 'audit_events' && ! in_array($table, array_column($keys, 0), true) && Schema::hasColumn($table, 'workspace_id')) {
                $keys[] = [$table, ['workspace_id'], 'workspaces', null];
            }
        }
        do {
            $added = false;
            foreach ($tables as $table) {
                foreach (in_array($table, array_column($keys, 0), true) ? [] : $foreign[$table] as $key) {
                    if (in_array($key['foreign_table'], array_column($keys, 0), true) && ! in_array(strtolower((string) $key['on_delete']), ['cascade', 'set null'], true)) {
                        $keys[] = [$table, $key['columns'], $key['foreign_table'], $key['foreign_columns']];
                        $added = true;
                        break;
                    }
                }
            }
        } while ($added);

        return $keys;
    };
    // [table => rows] for the workspace and its memberships (their ids read before a deletion).
    $held = function (int $id, array $memberships) use ($referencing): array {
        $counts = [];
        foreach ($referencing() as [$table, $columns, $to, $through]) {
            $column = $to === 'workspaces' || in_array('workspace_id', $columns, true) ? 'workspace_id' : $columns[0];
            // A second-order child: its rows under the workspace's rows of the table it references (one keyed by workspace_id).
            $counts[$table] = ($counts[$table] ?? 0) + match (true) {
                $through !== null => Schema::hasColumn($to, 'workspace_id') ? DB::table($table)->whereIn($columns[0], DB::table($to)->where('workspace_id', $id)->select($through[0]))->count() : 0,
                $column === 'workspace_id' => DB::table($table)->where('workspace_id', $id)->count(),
                default => DB::table($table)->whereIn($column, $memberships ?: [0])->count(),
            };
        }
        ksort($counts);

        return $counts;
    };
    // A row with the given values, and a stand-in for each other required column, by its type.
    $insert = function (string $table, array $values): int {
        foreach (Schema::getColumns($table) as $column) {
            if (! array_key_exists($column['name'], $values) && ! $column['nullable'] && $column['default'] === null && ! $column['auto_increment']) {
                $type = strtolower((string) $column['type_name']);
                $values[$column['name']] = match (true) {
                    str_contains($type, 'bool') || $type === 'tinyint' => false,
                    str_contains($type, 'int') => 0,
                    str_contains($type, 'time') || str_contains($type, 'date') => now(),
                    str_contains($type, 'json') => '{}',
                    default => 's'.bin2hex(random_bytes(3)),
                };
            }
        }

        return (int) DB::table($table)->insertGetId($values);
    };
    // One row in each table that references the workspace or its memberships. Memberships, the ownership and the owner's role come with the workspace.
    // `$moveTo`: a second MCP connection also covers that workspace, so the deletion moves it there, and its run for this workspace must still go.
    $seedAll = function (Workspace $at, int $userId, ?int $moveTo = null) use ($insert): array {
        $id = (int) $at->id;
        $membership = (int) ConciergeModels::membership()::query()->where('workspace_id', $id)->where('user_id', $userId)->value('id');
        $note = $insert('kit_notes', ['workspace_id' => $id, 'author_id' => $userId, 'body' => 'Mine', 'colour' => 'yellow', 'pinned' => false, 'version' => 1]);
        $insert('kit_note_intents', ['workspace_id' => $id, 'actor_id' => $userId, 'result' => '{}']);
        $tag = $insert('tags', ['workspace_id' => $id, 'name' => json_encode(['en' => 'VIP']), 'slug' => json_encode(['en' => 'vip']), 'type' => null]);
        DB::table('taggables')->insert(['tag_id' => $tag, 'taggable_type' => 'note', 'taggable_id' => $note, 'workspace_id' => $id]);
        $insert('flag_dismissals', ['workspace_id' => $id, 'flaggable_type' => 'note', 'flaggable_id' => $note, 'flag' => 'duplicate', 'dismissed_by' => $userId]);
        $connection = $insert('mcp_connections', ['workspace_id' => $id, 'actor_id' => $userId, 'scopes' => '[]']);
        $insert('mcp_connection_workspaces', ['connection_id' => $connection, 'workspace_id' => $id, 'scopes' => '[]', 'added_via' => 'consent']);
        $insert('mcp_intents', ['actor_id' => $userId, 'connection_id' => $connection, 'workspace_id' => $id, 'result' => '{}', 'expires_at' => now()->addDay()]);
        $run = fn (int $on): bool => DB::table('mcp_runs')->insert(['id' => 'run-'.bin2hex(random_bytes(8)), 'tool' => 'synthetic', 'class' => 'synthetic', 'ability' => 'synthetic', 'actor_id' => $userId, 'connection_id' => $on, 'workspace_id' => $id, 'arguments' => '{}', 'status' => 'done', 'expires_at' => now()->addDay()]);
        $run($connection);
        if ($moveTo !== null) {
            $moving = $insert('mcp_connections', ['workspace_id' => $id, 'actor_id' => $userId, 'scopes' => '[]']);
            $insert('mcp_connection_workspaces', ['connection_id' => $moving, 'workspace_id' => $id, 'scopes' => '[]', 'added_via' => 'consent']);
            $insert('mcp_connection_workspaces', ['connection_id' => $moving, 'workspace_id' => $moveTo, 'scopes' => '[]', 'added_via' => 'consent']);
            $run($moving);
        }
        $insert('settings_intents', ['workspace_id' => $id, 'actor_id' => $userId, 'result' => '{}']);
        $insert('workspace_mail_identities', ['workspace_id' => $id]);
        $insert('workspace_secrets', ['workspace_id' => $id, 'key' => 'synthetic', 'value' => 'synthetic']);
        $insert('kit_finalize_confirmations', ['workspace_id' => $id, 'confirmed_by' => $userId]);
        $insert('kit_finalizations', ['workspace_id' => $id, 'finalized_by' => $userId]);
        $delivery = $insert('kit_deliveries', ['workspace_id' => $id, 'created_by' => $userId, 'message' => 'synthetic']);
        $recipient = $insert('kit_delivery_recipients', ['workspace_id' => $id, 'delivery_id' => $delivery, 'address' => 'someone@example.test']);
        $insert('kit_delivery_events', ['workspace_id' => $id, 'recipient_id' => $recipient]);
        $insert('complimentary_grants', ['workspace_id' => $id, 'granted_by' => $userId, 'expires_at' => now()->addMonth()]);
        $insert('workspace_entitlements', ['workspace_id' => $id, 'kind' => 'synthetic-plan']);
        $insert('plan_entitlements', ['workspace_id' => $id, 'included' => true, 'limits' => null]);
        $insert('capability_overrides', ['workspace_id' => $id, 'user_id' => $userId, 'capability' => 'workspace.notes', 'enabled' => true]);
        $grant = $insert('support_grants', ['workspace_id' => $id, 'user_id' => $userId, 'expires_at' => now()->addDay()]);
        $insert('support_sessions', ['support_grant_id' => $grant, 'workspace_id' => $id, 'user_id' => $userId]);
        $insert('member_invitations', ['workspace_id' => $id, 'email' => 'invited@example.test', 'grants' => '[]', 'status' => 'pending', 'expires_at' => now()->addDay()]);
        $insert('owner_invitations', ['workspace_id' => $id, 'email' => 'owner-invited@example.test', 'status' => 'pending', 'expires_at' => now()->addDay()]);
        $insert('membership_scopes', ['membership_id' => $membership, 'scope_type' => 'project', 'scope_id' => '1', 'active' => true]);
        $insert('user_state', ['user_id' => $userId, 'workspace_id' => $id, 'key' => 'synthetic']);
        $insert('roles', ['workspace_id' => $id, 'name' => 'custom-'.bin2hex(random_bytes(4)), 'guard_name' => 'web']);
        $permission = $insert('permissions', ['name' => 'synthetic.'.bin2hex(random_bytes(4)), 'guard_name' => 'web']);
        DB::table('model_has_permissions')->insert(['permission_id' => $permission, 'model_type' => (new HttpUser)->getMorphClass(), 'model_id' => $userId, 'workspace_id' => $id]);

        return array_map('intval', ConciergeModels::membership()::query()->where('workspace_id', $id)->pluck('id')->all());
    };
    $seeded = ['capability_overrides', 'complimentary_grants', 'flag_dismissals', 'kit_deliveries', 'kit_delivery_events', 'kit_delivery_recipients', 'kit_finalizations', 'kit_finalize_confirmations', 'kit_note_intents', 'kit_notes', 'mcp_connection_workspaces', 'mcp_connections', 'mcp_intents', 'mcp_runs', 'member_invitations', 'membership_scopes', 'model_has_permissions', 'model_has_roles', 'owner_invitations', 'plan_entitlements', 'roles', 'settings_intents', 'support_grants', 'support_sessions', 'taggables', 'tags', 'user_state', $membershipsTable, 'workspace_entitlements', 'workspace_mail_identities', 'workspace_ownerships', 'workspace_secrets'];
    sort($seeded);
    $found = array_values(array_unique(array_column($referencing(), 0)));
    sort($found);
    check($found === $seeded, 'every table with a foreign key to a workspace or its memberships, or a workspace_id column, is seeded here (a new one: seed it and delete it in DeleteWorkspace::deleteRows()): '.json_encode(array_values(array_diff($found, $seeded))));
    // The check itself: a RESTRICT key to kit_notes (collected, by its workspace_id) from a table without workspace_id, and a RESTRICT key to that table in
    // turn, each fail it; a key that cascades from kit_notes doesn't.
    Schema::create('check_note_holds', function (Blueprint $table) {
        $table->id();
        $table->foreignId('note_id')->constrained('kit_notes')->restrictOnDelete();
    });
    Schema::create('check_note_hold_marks', function (Blueprint $table) {
        $table->id();
        $table->foreignId('hold_id')->constrained('check_note_holds')->restrictOnDelete();
    });
    Schema::create('check_note_echoes', function (Blueprint $table) {
        $table->id();
        $table->foreignId('note_id')->constrained('kit_notes')->cascadeOnDelete();
    });
    $mutated = array_values(array_diff(array_unique(array_column($referencing(), 0)), $seeded));
    sort($mutated);
    check($mutated === ['check_note_hold_marks', 'check_note_holds'], 'a RESTRICT key to a collected table from one without workspace_id fails the coverage check, and so does a RESTRICT key to that one; a cascading key does not: '.json_encode($mutated));
    Schema::drop('check_note_echoes');
    Schema::drop('check_note_hold_marks');
    Schema::drop('check_note_holds');
    $config->set('kit.lifecycle.workspace_delete', true);
    $config->set('kit.lifecycle.confirm_password', true);
    $app->bind(PurgesWorkspaceData::class, RecordingWorkspacePurge::class);
    $app->offsetUnset(DeletesAccountRow::class);
    $config->set('kit.lifecycle.account_user_row', 'delete');
    // A bystander workspace holds a row in each too, and keeps them.
    $people['keeper'] = HttpUser::create(['name' => 'Keeper', 'email' => 'keeper@example.test', 'email_verified_at' => now(), 'password' => Hash::make('secret-keeper')]);
    [$kept] = $workspace('Kept Co', 'kept-co', ['keeper' => 'owner']);
    $keptMemberships = $seedAll($kept, (int) $people['keeper']->id);
    $keptBefore = $held((int) $kept->id, $keptMemberships);
    // Where a moved MCP connection lands: not checked for its rows, since it gains the connections.
    [$elsewhere] = $workspace('Elsewhere Co', 'elsewhere-co', ['keeper' => 'owner']);
    $moved = fn (): array => DB::table('mcp_connections')->where('workspace_id', $elsewhere->id)->pluck('id')->map(fn ($connection): int => (int) $connection)->all();
    // Settings › Delete workspace.
    $people['closer'] = HttpUser::create(['name' => 'Closer', 'email' => 'closer@example.test', 'email_verified_at' => now(), 'password' => Hash::make('secret-closer')]);
    [$closing] = $workspace('Closing Co', 'closing-co', ['closer' => 'owner']);
    $closingMemberships = $seedAll($closing, (int) $people['closer']->id, (int) $elsewhere->id);
    check(! in_array(0, $held((int) $closing->id, $closingMemberships), true), 'a workspace holds a row in every table that references it or its memberships: '.json_encode(array_keys(array_filter($held((int) $closing->id, $closingMemberships), fn (int $n): bool => $n === 0))));
    $app['cache']->store()->clear();
    [$status] = $http('closer', 'DELETE', '/@closing-co/settings/delete', ['confirmation' => 'Closing Co', 'password' => 'secret-closer']);
    check($status === 200 && Workspace::query()->whereKey($closing->id)->doesntExist() && array_sum($held((int) $closing->id, $closingMemberships)) === 0, 'Settings › Delete workspace leaves no row in any table that references the workspace or its memberships: '.json_encode(array_filter($held((int) $closing->id, $closingMemberships))));
    check(count($moved()) === 1 && DB::table('mcp_runs')->whereIn('connection_id', $moved())->where('workspace_id', $closing->id)->doesntExist(), 'the MCP connection that also covered another workspace moved there, and its run for the deleted workspace went');
    // A sole owner's account deletion, whose person also holds a scoped membership in another workspace (its scope goes with their membership there).
    $people['last'] = HttpUser::create(['name' => 'Last', 'email' => 'last@example.test', 'email_verified_at' => now(), 'password' => Hash::make('secret-last')]);
    $lastId = (int) $people['last']->id;
    [$lastWorks] = $workspace('Last Works', 'last-works', ['last' => 'owner']);
    $lastMemberships = $seedAll($lastWorks, $lastId, (int) $elsewhere->id);
    $scoped = $join($kept, 'last', 'member');
    $insert('membership_scopes', ['membership_id' => $scoped->id, 'scope_type' => 'project', 'scope_id' => '2', 'active' => true]);
    check(! in_array(0, $held((int) $lastWorks->id, $lastMemberships), true), 'the sole owner\'s workspace holds a row in every such table too');
    $config->set('kit.lifecycle.workspace_delete', false);
    $app['cache']->store()->clear();
    [$status] = $http('last', 'DELETE', '/me/delete', ['password' => 'secret-last']);
    check($status === 200 && HttpUser::query()->whereKey($lastId)->doesntExist() && Workspace::query()->whereKey($lastWorks->id)->doesntExist() && array_sum($held((int) $lastWorks->id, $lastMemberships)) === 0, 'a sole owner\'s account deletion (sole_owner delete) leaves no row in any table that references their workspace or its memberships: '.json_encode(array_filter($held((int) $lastWorks->id, $lastMemberships))));
    check(DB::table('membership_scopes')->where('membership_id', $scoped->id)->doesntExist() && ConciergeModels::membership()::query()->whereKey($scoped->id)->doesntExist(), 'their scoped membership in another workspace goes with its scope');
    check($held((int) $kept->id, $keptMemberships) === $keptBefore, 'the bystander workspace keeps every row');
    $config->set('kit.lifecycle.workspace_delete', true);

    // The flag and tag tables (`kit.workspaces.tags`). A sole owner's account deletion, immediate, in three apps: one without `flag_dismissals`, one that keeps
    // its own spatie/laravel-tags `tags` and `taggables` keyed by `tenant_id` (its copies of the kit's tag migrations no-ops) with the setting left on, and the
    // same app with it off. Every case runs last, since it changes those tables for good.
    $app->bind(PurgesWorkspaceData::class, RecordingWorkspacePurge::class);
    $app->bind(PurgesAccountData::class, RecordingAccountPurge::class);
    $app->offsetUnset(DeletesAccountRow::class);
    $config->set('kit.lifecycle.workspace_delete', false);
    check(config('kit.workspaces.tags') === true, 'kit.workspaces.tags is on by default (config/kit.php)');
    $team = (string) config('permission.column_names.team_foreign_key');
    // Every table with a workspace_id column but the audit trail, which outlives the workspace: [table => rows for $id].
    // On PostgreSQL only this check's schema: Schema::getTables() lists every schema's.
    $keyed = function (int $id) use ($team, $pgsql, $schema): array {
        $counts = [];
        foreach (array_unique(array_column(array_filter(Schema::getTables(), fn (array $table): bool => ! $pgsql || $table['schema'] === $schema), 'name')) as $table) {
            foreach (array_unique(['workspace_id', $team]) as $column) {
                if ($table !== 'audit_events' && Schema::hasColumn($table, $column)) {
                    $counts[$table.'.'.$column] = DB::table($table)->where($column, $id)->count();
                }
            }
        }
        ksort($counts);

        return $counts;
    };
    // A person who owns a one-person workspace and belongs nowhere else, with a row in each table the kit keys by workspace, and one tag on a note.
    $soloCase = function (string $who) use (&$people, $workspace): array {
        $people[$who] = HttpUser::create(['name' => ucfirst($who), 'email' => $who.'@example.test', 'email_verified_at' => now(), 'password' => Hash::make('secret-'.$who)]);
        $userId = (int) $people[$who]->id;
        [$at] = $workspace(ucfirst($who).' Works', $who.'-works', [$who => 'owner']);
        $id = (int) $at->id;
        $note = DB::table('kit_notes')->insertGetId(['workspace_id' => $id, 'author_id' => $userId, 'body' => 'Mine', 'colour' => 'yellow', 'pinned' => false, 'version' => 1, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('kit_note_intents')->insert(['workspace_id' => $id, 'actor_id' => $userId, 'intent_key' => 'note-'.$who, 'fingerprint' => 'synthetic', 'result' => '{}', 'created_at' => now()]);
        DB::table('workspace_entitlements')->insert(['workspace_id' => $id, 'kind' => 'synthetic-plan']);
        DB::table('complimentary_grants')->insert(['workspace_id' => $id, 'granted_by' => $userId, 'intent_key' => 'grant-'.$who, 'fingerprint' => 'synthetic', 'reason' => 'synthetic', 'expires_at' => now()->addMonth()]);
        DB::table('settings_intents')->insert(['workspace_id' => $id, 'actor_id' => $userId, 'intent_key' => 'settings-'.$who, 'fingerprint' => 'synthetic', 'result' => '{}']);
        // The kit's tag tables key by workspace_id, the app's own by tenant_id.
        $key = Schema::hasColumn('tags', 'tenant_id') ? 'tenant_id' : 'workspace_id';
        $tag = DB::table('tags')->insertGetId(['name' => json_encode(['en' => 'VIP '.$who]), 'slug' => json_encode(['en' => 'vip-'.$who]), 'type' => null, 'order_column' => 1, $key => $id, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('taggables')->insert(['tag_id' => $tag, 'taggable_type' => 'note', 'taggable_id' => $note, $key => $id]);

        return [$at, $userId];
    };
    // The app's own tag rows, as they stand: [tags, taggables] by tenant_id.
    $appTags = fn (): array => [DB::table('tags')->orderBy('id')->get(['id', 'tenant_id', 'name'])->map(fn ($row): string => $row->id.':'.$row->tenant_id.':'.$row->name)->all(), DB::table('taggables')->orderBy('tag_id')->get(['tag_id', 'tenant_id', 'taggable_id'])->map(fn ($row): string => $row->tag_id.':'.$row->tenant_id.':'.$row->taggable_id)->all()];

    // An app without flag_dismissals, the setting on: the missing table is skipped, not refused, and the kit's tags and taggables still go with the workspace.
    $app['cache']->store()->clear();
    Schema::drop('flag_dismissals');
    [$plain, $plainUser] = $soloCase('plain');
    [$bystander] = $workspace('Bystander Co', 'bystander', ['outsider' => 'owner']);
    $bystanderTag = DB::table('tags')->insertGetId(['name' => json_encode(['en' => 'Kept']), 'slug' => json_encode(['en' => 'kept']), 'type' => null, 'order_column' => 1, 'workspace_id' => $bystander->id, 'created_at' => now(), 'updated_at' => now()]);
    DB::table('taggables')->insert(['tag_id' => $bystanderTag, 'taggable_type' => 'note', 'taggable_id' => 1, 'workspace_id' => $bystander->id]);
    $bystanderBefore = $keyed((int) $bystander->id);
    check($keyed((int) $plain->id)['taggables.workspace_id'] === 1 && $keyed((int) $plain->id)['tags.workspace_id'] === 1 && $keyed((int) $plain->id)['kit_notes.workspace_id'] === 1, 'without flag_dismissals: the sole owner\'s workspace holds a note, a tag and its taggable');
    [$status] = $http('plain', 'DELETE', '/me/delete', ['password' => 'secret-plain']);
    check($status === 200 && HttpUser::query()->whereKey($plainUser)->doesntExist() && Workspace::query()->whereKey($plain->id)->doesntExist() && array_sum($keyed((int) $plain->id)) === 0, 'an app without flag_dismissals: the sole owner\'s account deletion skips the missing table and empties every workspace-keyed table, tags and taggables included');
    check($keyed((int) $bystander->id) === $bystanderBefore && $bystanderBefore['taggables.workspace_id'] === 1, 'another workspace keeps its rows, its tag and taggable included');

    // The app's own spatie/laravel-tags tables, keyed by tenant_id (the tenant is the workspace's id), and still no flag_dismissals.
    Schema::drop('taggables');
    Schema::drop('tags');
    Schema::create('tags', function (Blueprint $table) {
        $table->id();
        $table->unsignedBigInteger('tenant_id')->nullable()->index();
        $table->json('name');
        $table->json('slug');
        $table->string('type')->nullable();
        $table->integer('order_column')->nullable();
        $table->timestamps();
    });
    Schema::create('taggables', function (Blueprint $table) {
        $table->foreignId('tag_id')->constrained()->cascadeOnDelete();
        $table->morphs('taggable');
        $table->unsignedBigInteger('tenant_id')->index();
        $table->unique(['tag_id', 'taggable_id', 'taggable_type']);
    });
    $app['cache']->store()->clear();
    [$tenant, $tenantUser] = $soloCase('tenant');
    $otherTag = DB::table('tags')->insertGetId(['tenant_id' => $bystander->id, 'name' => json_encode(['en' => 'Theirs']), 'slug' => json_encode(['en' => 'theirs']), 'type' => null, 'order_column' => 1, 'created_at' => now(), 'updated_at' => now()]);
    DB::table('taggables')->insert(['tag_id' => $otherTag, 'taggable_type' => 'note', 'taggable_id' => 2, 'tenant_id' => $bystander->id]);
    $tagsBefore = $appTags();
    $tenantBefore = $keyed((int) $tenant->id);
    $bystanderBefore = $keyed((int) $bystander->id);
    check(count($tagsBefore[0]) === 2 && count($tagsBefore[1]) === 2 && ! isset($tenantBefore['taggables.workspace_id']) && ! in_array(0, array_intersect_key($tenantBefore, array_flip(['kit_notes.workspace_id', 'kit_note_intents.workspace_id', 'workspace_entitlements.workspace_id', 'complimentary_grants.workspace_id', 'settings_intents.workspace_id', 'workspace_memberships.workspace_id', 'workspace_ownerships.workspace_id'])), true), 'the app keeps its own tags keyed by tenant_id, one for the sole owner\'s workspace and one for another, and the workspace holds a row in each kit table');

    // Still refused while the kit claims them: a tag table that is there without workspace_id fails closed, the v0.187.0 refusal, with nothing deleted.
    RecordingWorkspacePurge::$seen = [];
    [$status] = $http('tenant', 'DELETE', '/me/delete', ['password' => 'secret-tenant']);
    check($status === 500 && HttpUser::query()->whereKey($tenantUser)->exists() && $keyed((int) $tenant->id) === $tenantBefore && $appTags() === $tagsBefore, 'with kit.workspaces.tags on, the tenant_id-keyed taggables is refused: the deletion rolls back, the account, workspace and every row kept');
    check(RecordingWorkspacePurge::$seen === [], 'refused before the host\'s purge: the app\'s own data was never touched');
    $app->bind(PurgesWorkspaceData::class, DeferredWorkspacePurge::class);
    DeferredWorkspacePurge::$begun = [];
    [$status] = $http('tenant', 'DELETE', '/me/delete', ['password' => 'secret-tenant']);
    check($status === 500 && DeferredWorkspacePurge::$begun === [] && ! Workspace::query()->findOrFail($tenant->id)->isDeleting() && HttpUser::query()->whereKey($tenantUser)->exists() && $keyed((int) $tenant->id) === $tenantBefore, 'deferred: refused before the workspace closes, so the host\'s job never begins and nothing is deleted');
    $app->bind(PurgesWorkspaceData::class, RecordingWorkspacePurge::class);
    DB::beginTransaction();
    $refused = refusal(fn () => app(DeleteWorkspace::class)->deleteRows((int) $tenant->id));
    DB::rollBack();
    check(is_string($refused) && str_contains($refused, 'its table taggables has no workspace_id column') && $keyed((int) $tenant->id) === $tenantBefore, 'the refusal names taggables and its missing workspace_id column');
    $config->set('kit.workspaces.tags', 'off');
    [$status] = $http('tenant', 'DELETE', '/me/delete', ['password' => 'secret-tenant']);
    check($status === 500 && HttpUser::query()->whereKey($tenantUser)->exists() && $keyed((int) $tenant->id) === $tenantBefore, 'any value but false keeps the tag tables the kit\'s (fails closed): still refused, nothing deleted');

    // kit.workspaces.tags false: the three tables are the app's, so the deletion goes ahead and leaves them alone.
    $config->set('kit.workspaces.tags', false);
    $app['cache']->store()->clear();
    RecordingWorkspacePurge::$seen = [];
    [$status] = $http('tenant', 'DELETE', '/me/delete', ['password' => 'secret-tenant']);
    check($status === 200 && HttpUser::query()->whereKey($tenantUser)->doesntExist() && Workspace::query()->whereKey($tenant->id)->doesntExist() && RecordingWorkspacePurge::$seen !== [] && RecordingWorkspacePurge::$seen[0][0] === (int) $tenant->id, 'with kit.workspaces.tags false, the sole owner\'s account deletion succeeds: the account and the workspace go, through the host\'s purge');
    check(array_sum($keyed((int) $tenant->id)) === 0 && count(array_filter($tenantBefore)) >= 7, 'every workspace-keyed table is emptied for that workspace: notes, note intents, entitlement, grant, settings intents, roles, memberships and ownership');
    check($keyed((int) $bystander->id) === $bystanderBefore, 'another workspace keeps every row');
    check($appTags() === $tagsBefore, 'the app\'s own tags and taggables are untouched, the deleted workspace\'s tenant rows included: they are the app\'s to purge');
    $config->set('kit.workspaces.tags', true);
    $config->set('kit.lifecycle.workspace_delete', true);

    echo 'Lifecycle page checks on '.($pgsql ? 'PostgreSQL (a throwaway schema)' : 'SQLite memory').' with foreign keys enforced, real Concierge 0.8 (scoped guests by a stand-in), spatie teams, Pennant and Inertia; router dispatch without the global middleware stack, no browser, no real queue worker.'."\n";
} catch (Throwable $error) {
    fwrite(STDERR, (string) $error."\n");
    exit(1);
}
