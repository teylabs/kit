<?php

// One MCP connection across several workspaces (0.76): a connection covers its default workspace and each live mcp_connection_workspaces row. A tools/call naming
// `workspace` (a slug) runs there, in that workspace's tenant context and RLS, as the person under their role there; anything outside the connection's live set is
// not_found. tools/list is the union with a per-tool note; confirm tokens and intents are per workspace; revoke and deletion are per workspace; extend() adds one.
// Synthetic SQLite memory with real Passport, Concierge and kit tables; BindMcpConnection, CallTool and ListTools driven directly (no HTTP transport, no PostgreSQL RLS).

use Illuminate\Auth\AuthServiceProvider;
use Illuminate\Auth\Middleware\Authenticate;
use Illuminate\Bus\BusServiceProvider;
use Illuminate\Cache\CacheServiceProvider;
use Illuminate\Config\Repository;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Contracts\JsonSchema\JsonSchema;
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
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Facade;
use Illuminate\Support\Facades\Schema;
use Illuminate\Translation\TranslationServiceProvider;
use Illuminate\Validation\ValidationServiceProvider;
use Illuminate\View\ViewServiceProvider;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Transport\FakeTransporter;
use Laravel\Mcp\Transport\JsonRpcRequest;
use Laravel\Passport\AccessToken;
use Laravel\Passport\Client;
use Laravel\Passport\HasApiTokens;
use Laravel\Passport\PassportServiceProvider;
use Laravel\Passport\Token;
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
use Tey\Kit\Features\Core\Principal;
use Tey\Kit\Features\Core\Registry;
use Tey\Kit\Features\FeaturesServiceProvider;
use Tey\Kit\Features\Mcp\Capability;
use Tey\Kit\Features\Mcp\CapabilityTool;
use Tey\Kit\Features\Mcp\Http\Middleware\BindMcpConnection;
use Tey\Kit\Features\Mcp\Methods\CallTool;
use Tey\Kit\Features\Mcp\Methods\ListTools;
use Tey\Kit\Features\Mcp\Operations\WorkspaceConnection;
use Tey\Kit\Features\Mcp\WorkspaceServer;
use Tey\Kit\Features\Workspaces\Concerns\HasWorkspaces;
use Tey\Kit\Features\Workspaces\Models\Workspace;
use Tey\Kit\Features\Workspaces\Operations\DeleteWorkspace;
use Tey\Kit\Features\Workspaces\Workspaces;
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

class_alias(HttpUser::class, 'App\Models\User');

// Reads the workspace the call runs in: every role may.
#[Capability('workspace.settings')]
#[Laravel\Mcp\Server\Tools\Annotations\IsReadOnly]
class WhereTool extends CapabilityTool
{
    public const ABILITY = 'settings.read';

    protected string $name = 'where_am_i';

    protected string $description = 'Say which workspace this runs in.';

    public function schema(JsonSchema $schema): array
    {
        return ['intent_key' => $schema->string()];
    }

    protected function rules(): array
    {
        return ['intent_key' => ['sometimes', 'string', 'max:120']];
    }

    protected function call(Principal $principal, int $workspace, array $validated): array
    {
        return ['workspace' => $workspace, 'current' => (int) Workspaces::current()?->getKey(), 'n' => random_int(1, PHP_INT_MAX)];
    }
}

// A plain write every role may make; it records the workspace each run wrote in.
#[Capability('workspace.settings')]
#[Laravel\Mcp\Server\Tools\Annotations\IsReadOnly(false)]
#[Laravel\Mcp\Server\Tools\Annotations\IsDestructive(false)]
class StampTool extends CapabilityTool
{
    public const ABILITY = 'settings.read';

    /** @var list<int> */
    public static array $wrote = [];

    protected string $name = 'stamp_write';

    protected string $description = 'Stamp the workspace.';

    public function schema(JsonSchema $schema): array
    {
        return [];
    }

    protected function rules(): array
    {
        return [];
    }

    protected function call(Principal $principal, int $workspace, array $validated): array
    {
        self::$wrote[] = $workspace;

        return ['stamped' => $workspace];
    }
}

// A host's WriteGuard holding one workspace read only; it records the workspace it is asked about.
class LockOneWorkspace implements Tey\Kit\Features\Mcp\WriteGuard
{
    /** @var list<int> */
    public array $asked = [];

    public function __construct(private readonly int $locked) {}

    public function refuse(Illuminate\Database\Eloquent\Model $workspace, Principal $principal, Laravel\Mcp\Server\Tool $tool): ?string
    {
        $this->asked[] = (int) $workspace->getKey();

        return (int) $workspace->getKey() === $this->locked ? 'Read only.' : null;
    }
}

// A destructive write only owners and admins may make (settings.write).
#[Capability('workspace.settings', scope: 'settings.write', destructive: true)]
class WipeTool extends CapabilityTool
{
    public const ABILITY = 'settings.write';

    protected string $name = 'settings_wipe';

    protected string $title = 'Wipe the settings';

    protected string $description = 'Wipe the settings.';

    public function schema(JsonSchema $schema): array
    {
        return ['confirm_token' => $schema->string()];
    }

    protected function rules(): array
    {
        return ['confirm_token' => ['sometimes', 'string']];
    }

    protected function call(Principal $principal, int $workspace, array $validated): array
    {
        return ['wiped' => $workspace];
    }
}

// Never registered: its default title, from the class name, keeps an acronym and brand words whole.
#[Capability('workspace.settings')]
class SyncQuickBooksQBOTaxCodesToXeroTool extends CapabilityTool
{
    public const ABILITY = 'settings.read';

    protected function rules(): array
    {
        return [];
    }

    protected function call(Principal $principal, int $workspace, array $validated): array
    {
        return [];
    }
}

// An explicit grant: never carried to a workspace extend() adds.
#[Capability('workspace.publish', scope: 'presentations:publish', explicit: true, explains: 'Publish presentations.')]
class PublishTool extends CapabilityTool
{
    public const ABILITY = 'presentations:publish';

    protected string $name = 'presentations_publish';

    public function schema(JsonSchema $schema): array
    {
        return [];
    }

    protected function rules(): array
    {
        return [];
    }

    protected function call(Principal $principal, int $workspace, array $validated): array
    {
        return ['published' => $workspace];
    }
}

try {
    $base = sys_get_temp_dir().'/kit-mcp-workspaces-'.bin2hex(random_bytes(4));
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
        'kit' => ['app_id' => null, 'features' => ['core', 'workspaces', 'access', 'settings', 'mcp'], 'models' => ['user' => HttpUser::class], 'capabilities' => ['workspace.settings' => true, 'workspace.publish' => true]],
        'queue' => ['default' => 'null', 'connections' => ['null' => ['driver' => 'null']]],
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
        BusServiceProvider::class, HashServiceProvider::class, PipelineServiceProvider::class, QueueServiceProvider::class,
        ModServiceProvider::class, PermissionServiceProvider::class, MultitenancyServiceProvider::class, LaravelSettingsServiceProvider::class, LaravelDataServiceProvider::class,
        PennantServiceProvider::class, FeaturesServiceProvider::class, ConciergeServiceProvider::class, PassportServiceProvider::class, Laravel\Mcp\Server\McpServiceProvider::class,
    ] as $provider) {
        $app->register($provider);
    }
    $app->make(Registry::class)->capabilities(['workspace.publish'])->abilities(['presentations:publish' => 'workspace.publish'])->scopes(['presentations:publish' => 'Publish presentations'])
        ->permission('workspace.publish', ['owner'], null, ['presentations:publish'])->capabilityTools([WhereTool::class, WipeTool::class, PublishTool::class, StampTool::class]);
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
    foreach ($stubs as $file) {
        (require $file)->up();
    }

    $app['router']->middlewareGroup('web', [StartSession::class]);
    $config->set('concierge.roles', ['owner' => ['label' => 'Owner', 'grantable_by' => []], 'admin' => ['label' => 'Admin', 'grantable_by' => ['owner']], 'member' => ['label' => 'Member', 'grantable_by' => ['owner', 'admin']]]);
    SyncRoleDefinitions::run();
    // The console kernel would bootstrap the app again and reload its config, so the command runs on its own.
    $sync = new SyncPermissionsCommand;
    $sync->setLaravel($app);
    $registry = $app->make(Registry::class);

    // A pre-0.76 database: the migration rolled back, an old-shape connection and intent, then migrated again: one live row per connection, intents in its workspace.
    $migration = require dirname(__DIR__).'/database/migrations/mcp/2026_12_03_000607_create_mcp_connection_workspaces_table.php';
    $migration->down();
    $old = Workspace::create(['name' => 'Old', 'slug' => 'old']);
    $legacy = DB::table('mcp_connections')->insertGetId(['workspace_id' => $old->id, 'actor_id' => 999, 'scopes' => json_encode(['mcp:act']), 'intent_key' => 'legacy', 'fingerprint' => 'x', 'expires_at' => now()->addHour()]);
    DB::table('mcp_intents')->insert(['actor_id' => 999, 'connection_id' => $legacy, 'intent_key' => 'k', 'fingerprint' => 'x', 'result' => '{}', 'created_at' => now(), 'expires_at' => now()->addHour()]);
    $migration->up();
    $rows = DB::table('mcp_connection_workspaces')->where('connection_id', $legacy)->get();
    httpCheck(count($rows) === 1 && (int) $rows[0]->workspace_id === (int) $old->id && $rows[0]->scopes === json_encode(['mcp:act']) && $rows[0]->revoked_at === null && $rows[0]->added_via === 'backfill', 'a pre-migration connection backfills to exactly one live row in its own workspace, with its scopes');
    httpCheck((int) DB::table('mcp_intents')->where('connection_id', $legacy)->value('workspace_id') === (int) $old->id, 'and its intents take its workspace');
    // MySQL and MariaDB refused 0.76's generated unique name (65 characters) after every step before it had run, outside any transaction: up() again
    // finishes with the named index and repeats none of them.
    Schema::table('mcp_intents', fn (Blueprint $t) => $t->dropUnique('mcp_intents_actor_connection_workspace_intent_unique'));
    $migration->up();
    $unique = collect(Schema::getIndexes('mcp_intents'))->filter(fn (array $index): bool => $index['unique'] && ! $index['primary'])->map(fn (array $index): array => [$index['name'], $index['columns']])->values()->all();
    httpCheck($unique === [['mcp_intents_actor_connection_workspace_intent_unique', ['actor_id', 'connection_id', 'workspace_id', 'intent_key']]] && DB::table('mcp_connection_workspaces')->where('connection_id', $legacy)->count() === 1 && (int) DB::table('mcp_intents')->where('connection_id', $legacy)->value('workspace_id') === (int) $old->id, 'up() again after a run that stopped at the unique index adds it under its name, and backfills nothing twice');
    // A mcp_connection_workspaces of another shape is not one that run left: up() stops before changing anything, naming its columns.
    $migration->down();
    Schema::create('mcp_connection_workspaces', fn (Blueprint $t) => $t->id());
    $refused = rescue(fn () => $migration->up(), fn (Throwable $error): string => $error->getMessage(), false);
    httpCheck(is_string($refused) && str_contains($refused, 'mcp_connection_workspaces already exists with the columns id,') && ! Schema::hasColumn('mcp_intents', 'workspace_id'), 'up() refuses a mcp_connection_workspaces of another shape, before it changes mcp_intents');
    Schema::drop('mcp_connection_workspaces');
    $migration->up();
    DB::table('mcp_intents')->delete();
    DB::table('mcp_connection_workspaces')->delete();
    DB::table('mcp_connections')->delete();

    // Workspaces: pat is a member (no settings.write) in Acme, owner in Beta and Cedar, a member in Echo (never covered). Olga owns Acme; Dana owns Delta alone.
    $made = [];
    foreach (['acme' => 'Acme', 'beta' => 'Beta', 'cedar' => 'Cedar', 'delta' => 'Delta', 'echo' => 'Echo'] as $slug => $name) {
        $made[$slug] = Workspace::create(['name' => $name, 'slug' => $slug]);
        $made[$slug]->execute(function () use ($registry, $made, $slug): void {
            foreach ($registry->provisioners() as $provision) {
                $provision($made[$slug]);
            }
        });
    }
    $people = [];
    foreach (['pat', 'olga', 'dana'] as $name) {
        $people[$name] = HttpUser::create(['name' => ucfirst($name), 'email' => $name.'@example.test', 'email_verified_at' => now()]);
    }
    foreach ([['pat', 'acme', 'member'], ['pat', 'beta', 'owner'], ['pat', 'cedar', 'owner'], ['pat', 'echo', 'member'], ['olga', 'acme', 'owner'], ['dana', 'delta', 'owner']] as [$who, $slug, $role]) {
        ConciergeModels::membership()::query()->create(['workspace_id' => $made[$slug]->id, 'user_id' => $people[$who]->id, 'status' => MembershipStatus::Active, 'joined_at' => now()]);
        app(Concierge::class)->context()->run($made[$slug], fn () => $people[$who]->assignRole($role), [$people[$who]]);
    }
    $sync->run(new ArrayInput([]), new NullOutput);
    [$a, $b, $c, $d, $e] = [$made['acme'], $made['beta'], $made['cedar'], $made['delta'], $made['echo']];

    $client = Client::query()->forceCreate(['owner_type' => null, 'owner_id' => null, 'name' => 'Assistant', 'secret' => null, 'provider' => 'users', 'redirect_uris' => ['https://assistant.test/callback'], 'grant_types' => ['authorization_code', 'refresh_token'], 'revoked' => false]);
    $connect = function (string $who, Workspace $workspace, array $scopes = ['mcp:act']) use ($people, $client): array {
        $token = Token::query()->forceCreate(['id' => bin2hex(random_bytes(40)), 'user_id' => $people[$who]->id, 'client_id' => $client->id, 'name' => null, 'scopes' => ['mcp:use', 'mcp:act'], 'revoked' => false, 'expires_at' => now()->addHour()]);
        $id = DB::table('mcp_connections')->insertGetId(['workspace_id' => $workspace->id, 'actor_id' => $people[$who]->id, 'oauth_token_id' => $token->id, 'scopes' => json_encode($scopes), 'intent_key' => bin2hex(random_bytes(4)), 'fingerprint' => 'x', 'expires_at' => $token->expires_at]);
        WorkspaceConnection::cover($id, (int) $workspace->id, $scopes, 'consent');

        return [$token, $id];
    };
    [$patToken, $conn] = $connect('pat', $a, ['mcp:act', 'presentations:publish']);
    [$danaToken] = $connect('dana', $d);
    [$olgaToken] = $connect('olga', $a);

    // One JSON-RPC message through BindMcpConnection, then ListTools or CallTool in the workspace it entered: the result, or the HTTP status it refused with.
    $rpc = function (string $who, Token $token, string $method, array $params) use ($app, $people): mixed {
        $app->forgetScopedInstances();
        $request = Request::create('https://kit.test/mcp', 'POST', [], [], [], ['HTTP_AUTHORIZATION' => 'Bearer synthetic', 'CONTENT_TYPE' => 'application/json'], json_encode(['jsonrpc' => '2.0', 'id' => 1, 'method' => $method, 'params' => $params]));
        $request->setRouteResolver(fn () => (new Illuminate\Routing\Route('POST', '/mcp', []))->bind($request));
        $user = HttpUser::query()->findOrFail($people[$who]->id)->withAccessToken(new AccessToken(['oauth_access_token_id' => $token->id, 'oauth_client_id' => $token->client_id, 'oauth_user_id' => (string) $people[$who]->id, 'oauth_scopes' => $token->scopes]));
        $app->instance('request', $request);
        $request->setUserResolver(fn () => $user);
        $out = null;
        try {
            (new BindMcpConnection)->handle($request, function () use ($method, $params, &$out) {
                $server = new WorkspaceServer(new FakeTransporter);
                (new ReflectionMethod($server, 'boot'))->invoke($server);
                // laravel/mcp's own dispatch (WorkspaceServer::runMethodHandle), so the tool's arguments are bound as in a served call.
                $response = (new ReflectionMethod($server, 'runMethodHandle'))->invoke($server, new JsonRpcRequest(1, $method, $params), $server->createContext());
                $out = json_decode(json_encode($response->toArray()['result'] ?? null), true);

                return response('ok');
            });
        } catch (Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $error) {
            return $error->getStatusCode();
        }

        return $out;
    };
    $call = function (string $tool, array $arguments = [], string $who = 'pat', ?Token $token = null) use ($rpc, &$patToken): array {
        $result = $rpc($who, $token ?? $patToken, 'tools/call', ['name' => $tool, 'arguments' => $arguments]);
        if (! is_array($result)) {
            return ['status', $result];
        }

        return ($result['isError'] ?? false) ? ['error', (string) ($result['content'][0]['text'] ?? '')] : ['ok', $result['structuredContent'] ?? null];
    };
    $list = function (string $who = 'pat', ?Token $token = null) use ($rpc, &$patToken): array {
        $tools = [];
        foreach ($rpc($who, $token ?? $patToken, 'tools/list', [])['tools'] ?? [] as $tool) {
            $tools[$tool['name']] = $tool;
        }

        return $tools;
    };
    $patPrincipal = new Principal((int) $people['pat']->id, $conn);

    // One workspace: unchanged.
    httpCheck($call('where_am_i')[1]['workspace'] === (int) $a->id && $call('where_am_i')[1]['current'] === (int) $a->id, 'a call naming no workspace runs in the connection\'s default workspace');
    $single = $list();
    httpCheck(! isset($single['workspaces_list']) && ! isset($single['where_am_i']['_meta']['workspaces']) && ! isset($single['where_am_i']['inputSchema']['properties']['workspace']) && ! str_contains($single['where_am_i']['description'], 'Usable in'), 'a one-workspace connection lists as before: no workspaces_list, no note, no workspace argument');

    // Isolation before anything is added.
    httpCheck($call('where_am_i', ['workspace' => 'beta']) === ['error', 'not_found'], 'a workspace the connection does not cover (the person\'s own) is not_found');
    httpCheck($call('where_am_i', ['workspace' => 'delta']) === ['error', 'not_found'], 'another person\'s workspace slug is not_found');
    httpCheck($call('where_am_i', ['workspace' => 'nowhere']) === ['error', 'not_found'] && $call('where_am_i', ['workspace' => 7]) === ['error', 'not_found'], 'an unknown slug, or a non-string, is not_found');
    httpCheck($call('where_am_i', ['workspace' => 'acme'])[1]['workspace'] === (int) $a->id, 'naming the default workspace runs there, and the argument is never seen by the tool');

    // extend(): adds Beta; never an explicit grant; refused where pat is no member or agents are kept out.
    $added = $app->make(WorkspaceConnection::class)->extend($patPrincipal, (int) $b->id);
    httpCheck($added === ['workspace_id' => (int) $b->id, 'added' => true] && $app->make(WorkspaceConnection::class)->extend($patPrincipal, (int) $b->id)['added'] === false, 'extend() adds Beta once; again it adds nothing');
    httpCheck(WorkspaceConnection::coverage($conn, (int) $people['pat']->id, (int) $b->id) === ['mcp:act'], 'the explicit grant held in Acme is not carried to Beta');
    httpCheck(DB::table('audit_events')->where('workspace_id', $b->id)->where('event', 'workspace.connection.extended')->exists(), 'extend() is audited in the added workspace');
    $refused = function (callable $fn): ?string {
        try {
            $fn();
        } catch (RuntimeException $error) {
            return $error->getMessage();
        }

        return null;
    };
    httpCheck($refused(fn () => $app->make(WorkspaceConnection::class)->extend($patPrincipal, (int) $d->id)) === 'connection_denied', 'extend() refuses a workspace the person is not a member of');
    httpCheck($call('presentations_publish', ['workspace' => 'beta']) === ['error', 'scope_required'], 'the explicit tool is refused in Beta, where no consent named its scope');
    httpCheck($call('where_am_i', ['workspace' => 'beta'])[1]['current'] === (int) $b->id, 'a call naming Beta runs in Beta\'s tenant context');
    httpCheck($call('where_am_i')[1]['workspace'] === (int) $a->id, 'a call naming nothing still runs in Acme');
    // A host's WriteGuard locking Beta only: it is asked about the workspace the call names, not the connection's default.
    $guard = new LockOneWorkspace((int) $b->id);
    $app->instance(Tey\Kit\Features\Mcp\WriteGuard::class, $guard);
    httpCheck($call('stamp_write', ['workspace' => 'beta']) === ['error', 'write_blocked'] && $guard->asked === [(int) $b->id] && StampTool::$wrote === [], 'with only Beta locked, a write naming Beta is write_blocked, the guard is asked about Beta, and nothing is written');
    httpCheck($call('stamp_write') === ['ok', ['stamped' => (int) $a->id]] && $guard->asked === [(int) $b->id, (int) $a->id] && StampTool::$wrote === [(int) $a->id], 'the same write in Acme runs, the guard asked about Acme');
    $app->instance(Tey\Kit\Features\Mcp\WriteGuard::class, new Tey\Kit\Features\Mcp\AllowWrites);

    // Viewer in Acme, owner in Beta: calls and list notes.
    httpCheck($call('settings_wipe') === ['error', 'permission_denied'], 'in Acme, where pat is a member, the owner-only tool is permission_denied');
    $prompt = $call('settings_wipe', ['workspace' => 'beta']);
    httpCheck(($prompt[1]['status'] ?? null) === 'confirmation_required' && str_contains($prompt[1]['summary'], 'Beta'), 'in Beta, where pat is owner, it asks to confirm, naming the workspace');
    httpCheck($call('settings_wipe', ['workspace' => 'beta', 'confirm_token' => $prompt[1]['confirm_token']]) === ['ok', ['wiped' => (int) $b->id]], 'and runs in Beta with its token');
    $tools = $list();
    httpCheck(($tools['settings_wipe']['_meta']['workspaces'] ?? null) === ['beta'] && str_contains($tools['settings_wipe']['description'], 'Usable in: beta.'), 'tools/list notes the owner-only tool as usable in Beta only');
    httpCheck(($tools['where_am_i']['_meta']['workspaces'] ?? null) === ['acme', 'beta'] && isset($tools['where_am_i']['inputSchema']['properties']['workspace']) && isset($tools['workspaces_list']), 'a tool every role may use is noted in both, takes workspace, and workspaces_list is listed');
    // 0.138.4: hints Slack reads. A tool without readOnlyHint is a write there, asked about before every call; a title is what its Marketplace checklist shows.
    foreach (['workspace_settings_read', 'workspace_mail_identity_read', 'workspace_setup_read', 'workspaces_list'] as $read) {
        httpCheck(($tools[$read]['annotations']['readOnlyHint'] ?? null) === true, 'tools/list marks '.$read.' readOnlyHint true');
    }
    httpCheck(($tools['workspace_settings_update']['annotations']['readOnlyHint'] ?? null) === false && ($tools['workspace_settings_update']['annotations']['destructiveHint'] ?? null) === false, 'and workspace_settings_update says it is a write, and not destructive (0.171.6)');
    httpCheck($tools['where_am_i']['title'] === 'Where' && $tools['where_am_i']['annotations']['title'] === 'Where', 'a CapabilityTool\'s default title drops the class name\'s trailing "Tool" ('.$tools['where_am_i']['title'].')');
    httpCheck($tools['settings_wipe']['title'] === 'Wipe the settings', 'and an explicit $title still wins');
    $config->set('kit.mcp.title_words', ['Xero']);
    $synced = (new SyncQuickBooksQBOTaxCodesToXeroTool)->title();
    httpCheck($synced === 'Sync QuickBooks QBO Tax Codes To Xero', 'a default title keeps an acronym (QBO), a kit brand word (QuickBooks) and an app\'s kit.mcp.title_words (Xero) whole ('.$synced.')');
    $config->set('kit.mcp.title_words', []);
    $listed = $call('workspaces_list')[1]['workspaces'] ?? [];
    httpCheck($listed === [['slug' => 'acme', 'name' => 'Acme', 'role' => 'member', 'default' => true], ['slug' => 'beta', 'name' => 'Beta', 'role' => 'owner', 'default' => false]], 'workspaces_list gives each covered workspace with the person\'s own role there ('.json_encode($listed).')');
    $olga = $list('olga', $olgaToken);
    httpCheck(! isset($olga['workspaces_list']) && isset($olga['settings_wipe']) && ! isset($olga['settings_wipe']['_meta']['workspaces']), 'another person\'s one-workspace list is unchanged');

    // A confirm token from Beta is not spent in Cedar (pat is owner in both).
    $app->make(WorkspaceConnection::class)->extend($patPrincipal, (int) $c->id);
    $prompt = $call('settings_wipe', ['workspace' => 'beta']);
    httpCheck($call('settings_wipe', ['workspace' => 'cedar', 'confirm_token' => $prompt[1]['confirm_token']]) === ['error', 'confirmation_invalid'], 'a confirm token minted in Beta is confirmation_invalid in Cedar');

    // The same intent_key in Acme and Beta: each runs once, and each replays its own.
    $inA = $call('where_am_i', ['intent_key' => 'same']);
    $inB = $call('where_am_i', ['intent_key' => 'same', 'workspace' => 'beta']);
    httpCheck($inA[0] === 'ok' && $inB[0] === 'ok' && $inA[1]['workspace'] === (int) $a->id && $inB[1]['workspace'] === (int) $b->id, 'the same intent_key runs once in Acme and once in Beta, with no intent_conflict');
    httpCheck($call('where_am_i', ['intent_key' => 'same']) === $inA && $call('where_am_i', ['intent_key' => 'same', 'workspace' => 'beta']) === $inB, 'and a retry in each replays that workspace\'s own result');

    // kit.mcp.allowed off in Beta only.
    $config->set('kit.mcp.allowed', fn (int $id): bool => $id !== (int) $b->id);
    httpCheck($call('where_am_i', ['workspace' => 'beta']) === ['error', 'not_found'] && $call('where_am_i')[1]['workspace'] === (int) $a->id, 'with agents kept out of Beta only, naming Beta is not_found and Acme still works');
    httpCheck(($list()['where_am_i']['_meta']['workspaces'] ?? null) === ['acme', 'cedar'] && array_column($call('workspaces_list')[1]['workspaces'], 'slug') === ['acme', 'cedar'], 'and Beta leaves the list notes and workspaces_list');
    $config->set('kit.mcp.allowed', null);
    $config->set('kit.mcp.allowed', fn (int $id): bool => $id !== (int) $a->id);
    httpCheck($call('where_am_i') === ['status', 403] && $call('where_am_i', ['workspace' => 'beta'])[1]['workspace'] === (int) $b->id, 'with agents kept out of the default only, a call naming nothing keeps its 403, and Beta still works');
    httpCheck($call('where_am_i', ['workspace' => 'delta']) === ['error', 'not_found'], 'and a refused slug is still not_found, not the default\'s 403: nothing is entered');
    $config->set('kit.mcp.allowed', null);
    httpCheck($call('where_am_i', ['workspace' => 'echo']) === ['error', 'not_found'], 'a workspace pat belongs to but never added stays not_found');

    // Revoke in Beta (pat as its owner): Acme and Cedar keep working, the token stays, and extend() never brings Beta back.
    Workspaces::run((int) $b->id, fn () => $app->make(WorkspaceConnection::class)->revoke($patPrincipal, $conn));
    httpCheck($call('where_am_i', ['workspace' => 'beta']) === ['error', 'not_found'] && $call('where_am_i')[1]['workspace'] === (int) $a->id && $call('where_am_i', ['workspace' => 'cedar'])[1]['workspace'] === (int) $c->id, 'revoked in Beta: Beta is not_found, Acme and Cedar still work');
    httpCheck(! $patToken->fresh()->revoked && DB::table('mcp_connections')->where('id', $conn)->value('revoked_at') === null, 'and the connection and its token stay');
    httpCheck($refused(fn () => $app->make(WorkspaceConnection::class)->extend($patPrincipal, (int) $b->id)) === 'connection_denied', 'extend() refuses Beta, which was revoked there');
    httpCheck(! isset($list()['where_am_i']['_meta']['workspaces']) || ! in_array('beta', $list()['where_am_i']['_meta']['workspaces'], true), 'and tools/list no longer notes Beta (its cache moved on)');

    // Another member's connection: Olga (owner of Acme) revokes pat's connection in Acme only.
    // A token minted in the default (Acme) just before: once the default moves to Cedar, it must not confirm there.
    $mint = fn (?string $token) => $app->make(Tey\Kit\Features\Mcp\ConsentGate::class)->confirm(WipeTool::class, $patPrincipal, new Laravel\Mcp\Request($token === null ? [] : ['confirm_token' => $token]), 'Wipe the settings.', true);
    $stale = Workspaces::run((int) $a->id, fn () => $mint(null))->getStructuredContent()['confirm_token'] ?? '';
    Workspaces::run((int) $a->id, fn () => $app->make(WorkspaceConnection::class)->revoke(new Principal((int) $people['olga']->id), $conn));
    $spent = Workspaces::run((int) $c->id, fn () => $mint($stale));
    httpCheck($stale !== '' && $spent !== null && (string) $spent->content() === 'confirmation_invalid', 'a confirm token minted in the old default is confirmation_invalid in the new default');
    httpCheck($call('where_am_i')[1]['workspace'] === (int) $c->id && $call('where_am_i', ['workspace' => 'acme']) === ['error', 'not_found'], 'an Acme owner revoking it in Acme moves the default to Cedar; Acme is not_found');

    // Deleting a workspace keeps the connection in the others.
    $app->make(WorkspaceConnection::class)->extend($patPrincipal, (int) $e->id);
    httpCheck(in_array('cedar', $list()['where_am_i']['_meta']['workspaces'] ?? [], true), 'before the deletion the (now cached) list notes Cedar');
    $app->make(DeleteWorkspace::class)->deleteRows((int) $c->id);
    $c->delete();
    httpCheck(DB::table('mcp_connections')->where('id', $conn)->whereNull('revoked_at')->exists() && $call('where_am_i')[1]['workspace'] === (int) $e->id, 'deleting the default workspace keeps the connection, now in Echo');
    $noted = $list()['where_am_i']['_meta']['workspaces'] ?? [];
    httpCheck(! in_array('cedar', $noted, true), 'tools/list stops noting the deleted workspace at once, though the workspaces feature never touches the list cache ('.json_encode($noted).')');
    httpCheck(DB::table('mcp_connection_workspaces')->where('workspace_id', $c->id)->doesntExist() && DB::table('mcp_intents')->where('workspace_id', $c->id)->doesntExist() && $call('where_am_i', ['workspace' => 'cedar']) === ['error', 'not_found'], 'and its rows and intents there are gone; naming it is not_found');

    // A revoke race's outcome (the default moved onto a row revoked at the same moment): the default covers nothing.
    DB::table('mcp_connection_workspaces')->where('connection_id', $conn)->where('workspace_id', $e->id)->update(['revoked_at' => now()]);
    httpCheck(WorkspaceConnection::coverage($conn, (int) $people['pat']->id, (int) $e->id) === null && $refused(fn () => $call('where_am_i')) === 'connection_denied', 'a default whose own row is revoked covers nothing: calls there are refused (connection_denied, 403)');
    DB::table('mcp_connection_workspaces')->where('connection_id', $conn)->where('workspace_id', $e->id)->update(['revoked_at' => null]);

    // Revoking the last workspace revokes the connection and its token.
    Workspaces::run((int) $e->id, fn () => $app->make(WorkspaceConnection::class)->revoke($patPrincipal, $conn));
    httpCheck(DB::table('mcp_connections')->where('id', $conn)->value('revoked_at') !== null && $patToken->fresh()->revoked, 'revoking its last workspace revokes the connection and its token');
    httpCheck($call('where_am_i') === ['status', 401], 'and the one address then asks the assistant to authorize again (401)');

    // 0.77: "every workspace, including new ones". Dana covers Delta, then joins Beta later (viewer there); revoked in Beta, it stays out; leaving Beta ends it.
    [$allToken, $all] = $connect('dana', $d);
    DB::table('mcp_connections')->where('id', $all)->update(['all_workspaces' => json_encode(['mcp:act'])]);
    httpCheck($call('where_am_i', ['workspace' => 'beta'], 'dana', $allToken) === ['error', 'not_found'], 'before joining Beta, an every-workspace connection does not reach it');
    $joined = ConciergeModels::membership()::query()->create(['workspace_id' => $b->id, 'user_id' => $people['dana']->id, 'status' => MembershipStatus::Active, 'joined_at' => now()]);
    app(Concierge::class)->context()->run($b, fn () => $people['dana']->assignRole('member'), [$people['dana']]);
    httpCheck($call('where_am_i', ['workspace' => 'beta'], 'dana', $allToken)[1]['workspace'] === (int) $b->id, 'after joining Beta, the same connection runs there with no new consent');
    httpCheck($call('settings_wipe', ['workspace' => 'beta'], 'dana', $allToken) === ['error', 'permission_denied'], 'under the role held there (a member cannot wipe)');
    httpCheck(DB::table('mcp_connection_workspaces')->where('connection_id', $all)->where('workspace_id', $b->id)->doesntExist(), 'covered without a row: nothing was granted ahead of the join');
    $config->set('kit.mcp.allowed', fn (int $id): bool => $id !== (int) $b->id);
    httpCheck($call('where_am_i', ['workspace' => 'beta'], 'dana', $allToken) === ['error', 'not_found'], 'kit.mcp.allowed still applies to a joined workspace at call time');
    $config->set('kit.mcp.allowed', null);
    $listedIn = fn (Workspace $in): bool => WorkspaceConnection::coveringWorkspace(DB::table('mcp_connections'), (int) $in->id)->where('id', $all)->exists();
    httpCheck($listedIn($b) && ! $listedIn($c), 'Beta\'s AI assistants page (and skipped consent) finds the every-workspace connection once Dana joined, and Cedar\'s does not');
    Workspaces::run((int) $b->id, fn () => $app->make(WorkspaceConnection::class)->revoke(new Principal((int) $people['pat']->id), $all));
    httpCheck(! $listedIn($b), 'once revoked in Beta, Beta\'s page no longer lists it');
    httpCheck($call('where_am_i', ['workspace' => 'beta'], 'dana', $allToken) === ['error', 'not_found'] && $call('where_am_i', [], 'dana', $allToken)[1]['workspace'] === (int) $d->id, 'a Beta owner revokes it in Beta only: Beta stays out, Delta keeps working');
    DB::table('mcp_connection_workspaces')->where('connection_id', $all)->where('workspace_id', $b->id)->delete();
    $joined->update(['status' => MembershipStatus::Suspended]);
    httpCheck($call('where_am_i', ['workspace' => 'beta'], 'dana', $allToken) === ['error', 'not_found'], 'a lapsed membership ends coverage at call time');

    // Deleting the default of an every-workspace connection with no row elsewhere: a workspace it still covers by membership takes over, not a revoke everywhere.
    $joined->update(['status' => MembershipStatus::Active]);
    $app->make(DeleteWorkspace::class)->deleteRows((int) $d->id);
    $d->delete();
    httpCheck(DB::table('mcp_connections')->where('id', $all)->whereNull('revoked_at')->value('workspace_id') === (int) $b->id && $call('where_am_i', [], 'dana', $allToken)[1]['workspace'] === (int) $b->id, 'deleting an every-workspace connection\'s default moves it to a workspace it covers by membership (Beta), instead of deleting it');

    echo "Multi-workspace MCP checks on SQLite memory with real Passport tables, Concierge and spatie teams, through BindMcpConnection, CallTool, ListTools and the real ConsentGate (no HTTP transport, no PostgreSQL RLS here: test:rls covers Rls::within).\n";
} catch (Throwable $error) {
    fwrite(STDERR, (string) $error."\n");
    exit(1);
}
