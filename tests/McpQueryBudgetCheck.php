<?php

// #991: an MCP request's query cost. A tools/list or tools/call gates every registered tool, and each gate (the connection's coverage, the capability, the
// person's membership and role) is read once per request, not once per tool; the connection's covered workspaces are read once, shared by the binding,
// workspaces_list and the consent gate. Every connection authorization (the binding's guard, Context::principal, the operation's guard) still reads afresh.
// Budgets for a list and a call with 13 gated tools, and a scope revoked mid-request (a write) still denied in that same request. Synthetic SQLite memory with
// real Passport, Concierge and kit tables; StartKitRequest, concierge.active, BindMcpConnection and the server driven directly (no HTTP transport, no Passport bearer guard: its own reads are not counted, no PostgreSQL RLS).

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
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Facade;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Once;
use Illuminate\Translation\TranslationServiceProvider;
use Illuminate\Validation\ValidationServiceProvider;
use Illuminate\View\ViewServiceProvider;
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
use Tey\Kit\Features\Access\Access;
use Tey\Kit\Features\Access\Console\SyncPermissionsCommand;
use Tey\Kit\Features\Core\Http\Middleware\EnsureAccountActive;
use Tey\Kit\Features\Core\Http\Middleware\StartKitRequest;
use Tey\Kit\Features\Core\Principal;
use Tey\Kit\Features\Core\Registry;
use Tey\Kit\Features\FeaturesServiceProvider;
use Tey\Kit\Features\Mcp\Capability;
use Tey\Kit\Features\Mcp\CapabilityTool;
use Tey\Kit\Features\Mcp\Http\Middleware\BindMcpConnection;
use Tey\Kit\Features\Mcp\Operations\WorkspaceConnection;
use Tey\Kit\Features\Mcp\WorkspaceServer;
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

class HttpUser extends Authenticatable implements Member
{
    use HasApiTokens, HasWorkspaces;

    protected $table = 'users';

    protected $guarded = [];
}

class_alias(HttpUser::class, 'App\Models\User');

// A read tool that queries nothing itself, so what a call costs is the kit's own admission.
#[Capability('workspace.settings')]
abstract class ReadThingTool extends CapabilityTool
{
    public const ABILITY = 'settings.read';

    public function name(): string
    {
        return 'read_thing_'.preg_replace('/\D/', '', static::class);
    }

    protected string $description = 'Read a thing.';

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
        return ['tool' => $this->name()];
    }
}

#[Capability('workspace.settings')]
#[Laravel\Mcp\Server\Tools\Annotations\IsReadOnly]
class ReadThing1Tool extends ReadThingTool {}
#[Capability('workspace.settings')]
#[Laravel\Mcp\Server\Tools\Annotations\IsReadOnly]
class ReadThing2Tool extends ReadThingTool {}
#[Capability('workspace.settings')]
#[Laravel\Mcp\Server\Tools\Annotations\IsReadOnly]
class ReadThing3Tool extends ReadThingTool {}
#[Capability('workspace.settings')]
#[Laravel\Mcp\Server\Tools\Annotations\IsReadOnly]
class ReadThing4Tool extends ReadThingTool {}
#[Capability('workspace.settings')]
#[Laravel\Mcp\Server\Tools\Annotations\IsReadOnly]
class ReadThing5Tool extends ReadThingTool {}
#[Capability('workspace.settings')]
#[Laravel\Mcp\Server\Tools\Annotations\IsReadOnly]
class ReadThing6Tool extends ReadThingTool {}
#[Capability('workspace.settings')]
#[Laravel\Mcp\Server\Tools\Annotations\IsReadOnly]
class ReadThing7Tool extends ReadThingTool {}
#[Capability('workspace.settings')]
#[Laravel\Mcp\Server\Tools\Annotations\IsReadOnly]
class ReadThing8Tool extends ReadThingTool {}
#[Capability('workspace.settings')]
#[Laravel\Mcp\Server\Tools\Annotations\IsReadOnly]
class ReadThing9Tool extends ReadThingTool {}
#[Capability('workspace.settings')]
#[Laravel\Mcp\Server\Tools\Annotations\IsReadOnly]
class ReadThing10Tool extends ReadThingTool {}
#[Capability('workspace.settings')]
#[Laravel\Mcp\Server\Tools\Annotations\IsReadOnly]
class ReadThing11Tool extends ReadThingTool {}
#[Capability('workspace.settings')]
#[Laravel\Mcp\Server\Tools\Annotations\IsReadOnly]
class ReadThing12Tool extends ReadThingTool {}

// Revokes its own connection from the workspace mid-call (a write), then reports what the checks after it say in the same request.
#[Capability('workspace.settings')]
#[Laravel\Mcp\Server\Tools\Annotations\IsDestructive(false)]
class RevokeHereTool extends CapabilityTool
{
    public const ABILITY = 'settings.read';

    protected string $name = 'revoke_here';

    protected string $description = 'Revoke this connection here.';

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
        DB::table('mcp_connection_workspaces')->where('connection_id', $principal->connectionId)->where('workspace_id', $workspace)->update(['revoked_at' => now()]);
        try {
            app(Access::class)->authorize($principal, 'settings.read');
            $guard = 'allowed';
        } catch (RuntimeException $e) {
            $guard = $e->getMessage();
        }

        return ['coverage' => WorkspaceConnection::coverage((int) $principal->connectionId, $principal->actorId, $workspace), 'guard' => $guard, 'gate' => (new ReadThing1Tool)->unavailable()];
    }
}

try {
    $base = sys_get_temp_dir().'/kit-mcp-query-budget-'.bin2hex(random_bytes(4));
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
        'kit' => ['app_id' => null, 'features' => ['core', 'workspaces', 'access', 'settings', 'mcp'], 'models' => ['user' => HttpUser::class], 'capabilities' => ['workspace.settings' => true], 'mcp' => ['list_cache_seconds' => 0]],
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
    $app->make(Registry::class)->capabilityTools([...array_map(fn (int $n): string => 'ReadThing'.$n.'Tool', range(1, 12)), RevokeHereTool::class]);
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

    $acme = Workspace::create(['name' => 'Acme', 'slug' => 'acme']);
    $acme->execute(function () use ($registry, $acme): void {
        foreach ($registry->provisioners() as $provision) {
            $provision($acme);
        }
    });
    $pat = HttpUser::create(['name' => 'Pat', 'email' => 'pat@example.test', 'email_verified_at' => now()]);
    ConciergeModels::membership()::query()->create(['workspace_id' => $acme->id, 'user_id' => $pat->id, 'status' => MembershipStatus::Active, 'joined_at' => now()]);
    app(Concierge::class)->context()->run($acme, fn () => $pat->assignRole('member'), [$pat]);
    $sync->run(new ArrayInput([]), new NullOutput);
    $client = Client::query()->forceCreate(['owner_type' => null, 'owner_id' => null, 'name' => 'Assistant', 'secret' => null, 'provider' => 'users', 'redirect_uris' => ['https://assistant.test/callback'], 'grant_types' => ['authorization_code', 'refresh_token'], 'revoked' => false]);
    $token = Token::query()->forceCreate(['id' => bin2hex(random_bytes(40)), 'user_id' => $pat->id, 'client_id' => $client->id, 'name' => null, 'scopes' => ['mcp:use', 'mcp:act'], 'revoked' => false, 'expires_at' => now()->addHour()]);
    $conn = DB::table('mcp_connections')->insertGetId(['workspace_id' => $acme->id, 'actor_id' => $pat->id, 'oauth_token_id' => $token->id, 'scopes' => json_encode(['mcp:act']), 'intent_key' => 'k', 'fingerprint' => 'x', 'expires_at' => $token->expires_at]);
    WorkspaceConnection::cover($conn, (int) $acme->id, ['mcp:act'], 'consent');

    // One JSON-RPC message through the /mcp route's kit middleware (StartKitRequest, concierge.active, BindMcpConnection) and laravel/mcp's dispatch: its result and every statement it ran.
    $queries = [];
    DB::listen(function ($query) use (&$queries): void {
        $queries[] = $query->sql;
    });
    $rpc = function (string $method, array $params) use ($app, $pat, $token, &$queries): array {
        $app->forgetScopedInstances();
        Once::flush();
        $request = Request::create('https://kit.test/mcp', 'POST', [], [], [], ['HTTP_AUTHORIZATION' => 'Bearer synthetic', 'CONTENT_TYPE' => 'application/json'], json_encode(['jsonrpc' => '2.0', 'id' => 1, 'method' => $method, 'params' => $params]));
        $request->setRouteResolver(fn () => (new Illuminate\Routing\Route('POST', '/mcp', []))->bind($request));
        $user = HttpUser::query()->findOrFail($pat->id)->withAccessToken(new AccessToken(['oauth_access_token_id' => $token->id, 'oauth_client_id' => $token->client_id, 'oauth_user_id' => (string) $pat->id, 'oauth_scopes' => $token->scopes]));
        $app->instance('request', $request);
        $request->setUserResolver(fn () => $user);
        $queries = [];
        $result = new stdClass;
        $serve = function () use ($method, $params, $result) {
            $server = new WorkspaceServer(new FakeTransporter);
            (new ReflectionMethod($server, 'boot'))->invoke($server);
            $response = (new ReflectionMethod($server, 'runMethodHandle'))->invoke($server, new JsonRpcRequest(1, $method, $params), $server->createContext());
            $result->value = json_decode(json_encode($response->toArray()['result'] ?? null), true);

            return response('ok');
        };
        (new StartKitRequest)->handle($request, fn (Request $request) => (new EnsureAccountActive(app(Concierge::class)))->handle($request, fn (Request $request) => (new BindMcpConnection)->handle($request, $serve)));

        return [$result->value ?? null, $queries];
    };
    $repeats = fn (array $queries): array => array_filter(array_count_values($queries), fn (int $n): bool => $n > 1);

    $covered = fn (array $queries): int => count(array_filter($queries, fn (string $sql): bool => str_contains($sql, '"mcp_connection_workspaces" where "connection_id" = ? and "workspace_id" != ?')));
    $coverage = fn (array $queries): int => count(array_filter($queries, fn (string $sql): bool => str_contains($sql, 'from "mcp_connections" where "id" = ? and "actor_id" = ? and "revoked_at" is null limit 1')));

    // tools/list: every gated tool is present, and the request's gates cost one read each, whatever the number of tools.
    [$list, $queries] = $rpc('tools/list', []);
    $names = array_column($list['tools'] ?? [], 'name');
    httpCheck(count(array_intersect($names, ['read_thing_1', 'read_thing_12', 'revoke_here'])) === 3, 'tools/list lists the gated tools ('.count($names).')');
    httpCheck(count($queries) <= 18, 'tools/list with 13 gated tools stays within 18 queries ('.count($queries).')');
    httpCheck(max(array_count_values($queries)) <= 2 && $covered($queries) === 1, 'tools/list reads the covered workspaces once and no statement more than twice ('.json_encode($repeats($queries)).')');
    httpCheck($coverage($queries) === 2, 'the connection\'s coverage is read by the binding\'s guard and once for all the tool gates');

    // tools/call: the covered workspaces are read once; the binding's guard, the tool gates and Context::principal each read the coverage.
    [$call, $queries] = $rpc('tools/call', ['name' => 'read_thing_3', 'arguments' => []]);
    httpCheck(($call['structuredContent'] ?? null) === ['tool' => 'read_thing_3'] && ($call['isError'] ?? true) === false, 'tools/call answers as before');
    httpCheck(count($queries) <= 23, 'tools/call stays within 23 queries ('.count($queries).')');
    httpCheck($covered($queries) === 1, 'tools/call reads the covered workspaces once (the binding, workspaces_list and the consent gate share it)');
    httpCheck($coverage($queries) === 3, 'and reads the connection\'s coverage at the binding, for the gates, and fresh in Context::principal');

    // Fail closed: a revoke mid-request is a write, which empties the request's memos, so the next guard and gate in the same request read it and are denied.
    [$revoked] = $rpc('tools/call', ['name' => 'revoke_here', 'arguments' => []]);
    httpCheck(($revoked['structuredContent'] ?? null) === ['coverage' => null, 'guard' => 'connection_denied', 'gate' => 'connection_denied'], 'a connection revoked from the workspace mid-request is denied by the next guard and gate in the same request ('.json_encode($revoked['structuredContent'] ?? $revoked).')');
    try {
        $rpc('tools/call', ['name' => 'read_thing_3', 'arguments' => []]);
        $next = 'allowed';
    } catch (RuntimeException $e) {
        $next = $e->getMessage();
    }
    httpCheck($next === 'connection_denied', 'and the next request is refused at the binding ('.$next.')');

    echo "PASS MCP query budget\n";
} catch (Throwable $e) {
    fwrite(STDERR, 'FAIL '.$e->getMessage()."\n");
    exit(1);
}
