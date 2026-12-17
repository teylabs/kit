<?php

// MCP authorize: Passport's consent screen as the kit's Inertia page, the workspace chosen there, deny and approve through Passport's real routes, the code exchange binding the
// connection, and revoking from the Agent Integration page (own, another member's, an owner's), with real Passport, Concierge and kit tables, on SQLite memory with synthetic users.
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Laravel\Passport\AccessToken;
use Laravel\Passport\Client;
use Laravel\Passport\Events\AccessTokenCreated;
use Laravel\Passport\HasApiTokens;
use Laravel\Passport\Token;
use Tey\Concierge\Actions\SyncRoleDefinitions;
use Tey\Concierge\Contracts\Member;
use Tey\Concierge\Enums\MembershipStatus;
use Tey\Concierge\Support\ConciergeModels;
use Tey\Kit\Features\Core\Registry;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use Tey\Kit\Features\Core\Audit;
use Tey\Kit\Features\Mcp\ConsentGate;
use Tey\Kit\Features\Mcp\Http\Middleware\BindMcpConnection;
use Tey\Kit\Features\Mcp\Operations\WorkspaceConnection;
use Tey\Kit\Features\Core\Principal;
use Tey\Kit\Features\Workspaces\Concerns\HasWorkspaces;
use Tey\Kit\Features\Workspaces\Models\Workspace;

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

// The host's CSRF middleware, as a web group runs it; Laravel skips it under unit tests, which this check is not for CSRF's purposes.
final class EnforcedCsrf extends Illuminate\Foundation\Http\Middleware\PreventRequestForgery
{
    protected function runningUnitTests()
    {
        return false;
    }
}

// The kit's concierge defaults name the host's App\Models\User.
class_alias(HttpUser::class, 'App\Models\User');

final class KitAllowBroken
{
    public function __construct()
    {
        throw new RuntimeException('plan service unavailable');
    }

    public function __invoke(int $workspaceId): bool
    {
        return true;
    }
}

final class KitPhotoReadingProps
{
    public function __invoke(int $workspaceId): array
    {
        return ['plan' => 'pro'];
    }
}

final class KitAllowNone
{
    public function __invoke(int $workspaceId): bool
    {
        return false;
    }
}

try {
    $base = sys_get_temp_dir().'/kit-mcp-consent-'.bin2hex(random_bytes(4));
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
        'kit' => ['app_id' => null, 'features' => ['core', 'workspaces', 'access', 'settings', 'mcp', 'finalize', 'deliver'], 'models' => ['user' => HttpUser::class], 'capabilities' => ['workspace.settings' => true, 'workspace.finalize' => true, 'workspace.deliver' => true]],
        'logging' => ['default' => 'null', 'channels' => ['null' => ['driver' => 'monolog', 'handler' => Monolog\Handler\NullHandler::class]]],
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
        Laravel\Pennant\PennantServiceProvider::class, Tey\Kit\Features\FeaturesServiceProvider::class, Tey\Concierge\ConciergeServiceProvider::class, Laravel\Passport\PassportServiceProvider::class, Inertia\ServiceProvider::class,
    ] as $provider) {
        $app->register($provider);
    }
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
    foreach ($stubs as $file) {
        (require $file)->up();
    }

    $app['router']->middlewareGroup('web', [Illuminate\Session\Middleware\StartSession::class, EnforcedCsrf::class]);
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

    $client = function (string $name) use ($people): Client {
        return Client::query()->forceCreate(['owner_type' => null, 'owner_id' => null, 'name' => $name, 'secret' => null, 'provider' => 'users', 'redirect_uris' => ['https://assistant.test/callback'], 'grant_types' => ['authorization_code', 'refresh_token'], 'revoked' => false]);
    };
    $claude = $client('Assistant');
    $other = $client('Other assistant');
    // Issues a token the way Passport's token repository does: the row first, then AccessTokenCreated.
    $issue = function (HttpUser $user, Client $client, array $scopes = ['mcp:use', 'mcp:act']): Token {
        $token = Token::query()->forceCreate(['id' => bin2hex(random_bytes(40)), 'user_id' => $user->id, 'client_id' => $client->id, 'name' => null, 'scopes' => $scopes, 'revoked' => false, 'expires_at' => now()->addHour()]);
        event(new AccessTokenCreated($token->id, (string) $user->id, (string) $client->id));

        return $token;
    };
    // A refresh as league's refresh-token grant runs it: the old access token is revoked, then the new one is issued.
    $refresh = function (Token $old) use ($issue): Token {
        $old->revoke();

        return $issue(HttpUser::query()->findOrFail($old->user_id), Client::query()->findOrFail($old->client_id));
    };
    $connect = function (HttpUser $user, Token $token, array $scopes = ['mcp:act']) use ($workspace): int {
        return DB::table('mcp_connections')->insertGetId(['workspace_id' => $workspace->id, 'actor_id' => $user->id, 'oauth_token_id' => $token->id, 'scopes' => json_encode($scopes), 'intent_key' => bin2hex(random_bytes(4)), 'fingerprint' => 'x', 'expires_at' => $token->expires_at]);
    };
    // Runs $call inside the bound connection, as a tool call would: its result, or the HTTP status the binding refused with.
    $open = function (HttpUser $user, Token $token, int $connection, ?Closure $call = null) use ($app): mixed {
        $request = Request::create('/mcp/connections/'.$connection, 'POST', server: ['HTTP_AUTHORIZATION' => 'Bearer synthetic']);
        $request->setRouteResolver(fn () => (new Route('POST', '/mcp/connections/{connection}', []))->bind($request));
        $user = HttpUser::query()->findOrFail($user->id)->withAccessToken(new AccessToken(['oauth_access_token_id' => $token->id, 'oauth_client_id' => $token->client_id, 'oauth_user_id' => (string) $user->id, 'oauth_scopes' => $token->scopes]));
        // Binding the request resets its user resolver to the auth manager, so the token's user is set after.
        $app->instance('request', $request);
        $request->setUserResolver(fn () => $user);
        try {
            $result = null;
            $status = (new BindMcpConnection)->handle($request, function () use ($call, &$result) {
                $result = $call ? $call() : 'ok';

                return response('ok');
            })->getStatusCode();

            return $call ? $result : $status;
        } catch (Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $error) {
            return $error->getStatusCode();
        }
    };


    // Passport's signing keys, made for this run.
    $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
    openssl_pkey_export($key, $private);
    $config->set('passport.private_key', $private);
    $config->set('passport.public_key', openssl_pkey_get_details($key)['key']);
    $config->set('kit.mcp.ui', true);
    // Passport's token route is throttled, as a host's would be.
    $app['router']->aliasMiddleware('throttle', Illuminate\Routing\Middleware\ThrottleRequests::class);
    Illuminate\Support\Facades\RateLimiter::for('api', fn () => Illuminate\Cache\RateLimiting\Limit::none());

    $globex = Workspace::create(['name' => 'Globex', 'slug' => 'globex']);
    $initech = Workspace::create(['name' => 'Initech', 'slug' => 'initech']);
    foreach ([$globex, $initech] as $other) {
        $other->execute(function () use ($registry, $other): void {
            foreach ($registry->provisioners() as $provision) {
                $provision($other);
            }
        });
    }
    // The owner owns Acme and Globex; nobody here belongs to Initech.
    ConciergeModels::membership()::query()->create(['workspace_id' => $globex->id, 'user_id' => $people['owner']->id, 'status' => MembershipStatus::Active, 'joined_at' => now()]);
    app(Tey\Concierge\Concierge::class)->context()->run($globex, fn () => $people['owner']->assignRole('owner'), [$people['owner']]);
    $sync->run(new Symfony\Component\Console\Input\ArrayInput([]), new Symfony\Component\Console\Output\NullOutput);

    // One browser: the session cookie is carried from request to request, and the guard is signed in as $as (or signed out).
    $cookies = [];
    $send = function (?HttpUser $as, string $method, string $uri, array $input = [], array $headers = []) use ($app, &$cookies): Symfony\Component\HttpFoundation\Response {
        $guard = $app['auth']->guard('web');
        $as ? $guard->setUser($as) : $guard->forgetUser();
        $request = Request::create('https://kit.test'.$uri, $method, $input, $cookies, [], array_merge(['HTTP_ACCEPT' => 'text/html'], $headers));
        $app->instance('request', $request);
        try {
            $response = $app['router']->dispatch($request);
        } catch (Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $error) {
            $response = new Illuminate\Http\Response('', $error->getStatusCode());
        } catch (Illuminate\Session\TokenMismatchException) {
            $response = new Illuminate\Http\Response('', 419);
        } catch (Laravel\Passport\Exceptions\OAuthServerException $error) {
            $response = $error->render($request);
        } catch (Illuminate\Auth\AuthenticationException|Laravel\Passport\Exceptions\AuthenticationException) {
            $response = new Illuminate\Http\Response('', 401);
        }
        foreach ($response->headers->getCookies() as $cookie) {
            $cookies[$cookie->getName()] = $cookie->getValue();
        }

        return $response;
    };
    $client = Client::query()->forceCreate(['owner_type' => null, 'owner_id' => null, 'name' => 'Assistant', 'secret' => null, 'provider' => 'users', 'redirect_uris' => ['https://assistant.test/callback'], 'grant_types' => ['authorization_code', 'refresh_token'], 'revoked' => false]);
    $verifier = bin2hex(random_bytes(32));
    $authorize = fn (array $override = []) => '/oauth/authorize?'.http_build_query([...['client_id' => $client->id, 'redirect_uri' => 'https://assistant.test/callback', 'response_type' => 'code', 'scope' => 'mcp:use', 'state' => 'st4te',
        'code_challenge' => rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '='), 'code_challenge_method' => 'S256'], ...$override]);
    $inertia = ['HTTP_X_INERTIA' => 'true', 'HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest', 'HTTP_ACCEPT' => 'text/html, application/xhtml+xml'];
    $counts = fn (): array => [DB::table('mcp_connections')->count(), DB::table('oauth_auth_codes')->count(), DB::table('oauth_access_tokens')->count()];
    $query = function (Symfony\Component\HttpFoundation\Response $response): array {
        parse_str((string) parse_url((string) $response->headers->get('Location'), PHP_URL_QUERY), $query);

        return $query;
    };

    // Who may see it, and which redirect_uri.
    httpCheck($send(null, 'GET', $authorize())->getStatusCode() === 401, 'the consent page is refused to a guest (Passport asks them to sign in)');
    $before = $counts();
    $refused = $send($people['owner'], 'GET', $authorize(['redirect_uri' => 'https://evil.test/callback']), [], $inertia);
    httpCheck($refused->getStatusCode() === 400 && str_contains((string) $refused->getContent(), 'invalid_client') && str_contains((string) $refused->getContent(), 'cannot continue') && ! $refused->isRedirect() && $counts() === $before, "a redirect_uri not registered for the client is refused on the kit's 400 page naming invalid_client, never redirected to");
    $refusedJson = $send($people['owner'], 'GET', $authorize(['redirect_uri' => 'https://evil.test/callback']), [], ['HTTP_ACCEPT' => 'application/json']);
    httpCheck($refusedJson->getStatusCode() === 401 && (json_decode((string) $refusedJson->getContent(), true)['error'] ?? null) === 'invalid_client' && ! $refusedJson->isRedirect(), 'a JSON caller keeps Passport\'s own invalid_client answer');

    // The page: client, abilities in plain words, the workspace choice.
    $page = $send($people['owner'], 'GET', $authorize(), [], $inertia);
    $props = json_decode((string) $page->getContent(), true)['props'] ?? [];
    httpCheck(json_decode((string) $page->getContent(), true)['component'] === 'Mcp/Authorize/Page' && $props['client'] === 'Assistant', 'the consent page is the kit Inertia page and names the client');
    httpCheck($props['scopes'] === [['key' => 'mcp:use', 'label' => 'Act as you in the workspaces you approve, with what your role there allows']], 'the requested scope is shown in plain words');

    // Neutral agent wording (#1198): no visible "AI" text on the consent page or the Connections page, with no config set. Visible means
    // every string prop but tokens, ids, keys and URLs, plus the page stub's own template text (its comments are not shown).
    $visible = function (array $props) use (&$visible): array {
        $out = [];
        foreach ($props as $key => $value) {
            if (is_string($key) && preg_match('/token|url|_key$|^key$|^id$|host/i', $key) === 1) {
                continue;
            }
            $out = [...$out, ...(is_array($value) ? $visible($value) : (is_string($value) ? [$value] : []))];
        }

        return $out;
    };
    $stubText = fn (string $stub): string => (string) preg_replace(['#^\s*//.*$#m', '#<!--.*?-->#s'], '', (string) file_get_contents(dirname(__DIR__).'/resources/features/mcp/pages/'.$stub.'/Page.vue.stub'));
    $noAi = fn (array $strings): array => array_values(array_filter($strings, fn (string $text): bool => preg_match('/\bAI\b/', $text) === 1));
    $labelled = json_decode((string) $send($people['owner'], 'GET', $authorize(), [], $inertia)->getContent(), true)['props'] ?? [];
    httpCheck($labelled !== [] && $noAi($visible($labelled)) === [] && $noAi([$stubText('Mcp/Authorize')]) === [], 'the consent page shows no "AI" text ('.implode(' | ', $noAi($visible($labelled))).')');
    httpCheck(str_contains(Tey\Kit\Features\Mcp\Http\Middleware\RefuseCookieSessions::MESSAGE, 'Connecting an agent needs'), 'the cookie-session refusal says "agent"');
    httpCheck(array_column($props['workspaces'], 'name') === ['Acme', 'Globex'] && in_array($props['workspace'], [$workspace->id, $globex->id], true), "the workspace choice lists the person's active workspaces only (not Initech) with a default");
    httpCheck(is_string($props['auth_token']) && $props['auth_token'] !== '' && is_string($props['csrf_token']) && $props['csrf_token'] !== '', 'the page carries Passport\'s auth token and the CSRF token for its plain posts');
    // Passport refuses an undefined scope before the view, so the view itself is called with one: it is listed as it was asked for.
    $direct = Request::create('https://kit.test/oauth/authorize', 'GET', [], [], [], $inertia);
    $direct->setLaravelSession($app['session']->driver());
    $app->instance('request', $direct);
    $direct->setUserResolver(fn () => $people['owner']);
    $rendered = json_decode((string) (new Tey\Kit\Features\Mcp\Http\AuthorizationView)(['client' => $client, 'user' => $people['owner'], 'scopes' => [new Laravel\Passport\Scope('mcp:use', 'x'), new Laravel\Passport\Scope('vendor.custom', '')], 'request' => $direct, 'authToken' => 'a'])->getContent(), true);
    httpCheck(array_column($rendered['props']['scopes'], 'label') === ['Act as you in the workspaces you approve, with what your role there allows', 'vendor.custom'], 'a scope with no label is listed verbatim, a known one by its label');
    // CSRF: approve and deny need the session's token.
    httpCheck($send($people['owner'], 'POST', '/oauth/authorize', ['auth_token' => $props['auth_token'], 'workspace' => $globex->id])->getStatusCode() === 419 && $counts() === $before, 'approve without the CSRF token is refused (419) and issues nothing');
    httpCheck($send($people['owner'], 'DELETE', '/oauth/authorize', ['auth_token' => $props['auth_token']])->getStatusCode() === 419, 'deny without the CSRF token is refused (419)');

    // Deny: Passport's own deny path, back to the client with access_denied.
    $props = json_decode((string) $send($people['owner'], 'GET', $authorize(), [], $inertia)->getContent(), true)['props'];
    $denied = $send($people['owner'], 'DELETE', '/oauth/authorize', ['_token' => $props['csrf_token'], 'auth_token' => $props['auth_token']]);
    httpCheck($denied->isRedirect() && str_starts_with((string) $denied->headers->get('Location'), 'https://assistant.test/callback') && ($query($denied)['error'] ?? null) === 'access_denied' && ($query($denied)['state'] ?? null) === 'st4te', 'deny redirects to the client with error=access_denied and its state');
    httpCheck($counts() === $before, 'deny makes no connection, code or token');

    // A workspace the person is not a member of is refused before any code is issued.
    $props = json_decode((string) $send($people['owner'], 'GET', $authorize(), [], $inertia)->getContent(), true)['props'];
    httpCheck($send($people['owner'], 'POST', '/oauth/authorize', ['_token' => $props['csrf_token'], 'auth_token' => $props['auth_token'], 'workspace' => $initech->id])->getStatusCode() === 403 && $counts() === $before, 'approving into a workspace the person is not a member of is refused (403) and issues nothing');
    httpCheck($send($people['owner'], 'POST', '/oauth/authorize', ['_token' => $props['csrf_token'], 'auth_token' => $props['auth_token']])->getStatusCode() === 403 && $counts() === $before, 'approving with no workspace is refused (403)');

    // Approve: the code goes to the client, and the connection waits in the chosen workspace.
    $approved = $send($people['owner'], 'POST', '/oauth/authorize', ['_token' => $props['csrf_token'], 'auth_token' => $props['auth_token'], 'workspace' => $globex->id]);
    $code = $query($approved)['code'] ?? null;
    httpCheck($approved->isRedirect() && str_starts_with((string) $approved->headers->get('Location'), 'https://assistant.test/callback') && is_string($code) && ($query($approved)['state'] ?? null) === 'st4te', 'approve redirects to the client with a code and its state');
    $pending = DB::table('mcp_connections')->where('actor_id', $people['owner']->id)->orderByDesc('id')->first();
    httpCheck($pending && (int) $pending->workspace_id === $globex->id && $pending->oauth_token_id === null && $pending->oauth_client_id === (string) $client->id && json_decode($pending->scopes, true) === ['mcp:act'], 'approve makes an acts-as-me connection in the chosen workspace, waiting for its token');

    // The code exchange: the new access token takes the waiting connection, and MCP opens on it.
    $exchange = $send(null, 'POST', '/oauth/token', ['grant_type' => 'authorization_code', 'client_id' => $client->id, 'redirect_uri' => 'https://assistant.test/callback', 'code' => $code, 'code_verifier' => $verifier], ['HTTP_ACCEPT' => 'application/json']);
    httpCheck($exchange->getStatusCode() === 200 && is_string(json_decode((string) $exchange->getContent(), true)['access_token'] ?? null), 'the code is exchanged for an access token at Passport\'s token route');
    $token = Token::query()->where('user_id', $people['owner']->id)->where('client_id', $client->id)->latest('created_at')->firstOrFail();
    $bound = DB::table('mcp_connections')->where('id', $pending->id)->first();
    httpCheck($bound->oauth_token_id === $token->id && (int) $bound->workspace_id === $globex->id && $bound->expires_at !== null && $bound->revoked_at === null, 'the code exchange binds the connection to the new token, in the chosen workspace');
    // Runs the MCP binding as the route does: a connection's own address, or with $connection null the one address /mcp.
    $mcp = function (HttpUser $user, Token $token, ?int $connection) use ($app): int {
        $request = Request::create($connection === null ? '/mcp' : '/mcp/connections/'.$connection, 'POST', server: ['HTTP_AUTHORIZATION' => 'Bearer synthetic']);
        $request->setRouteResolver(fn () => (new Route('POST', $connection === null ? '/mcp' : '/mcp/connections/{connection}', []))->bind($request));
        $user = HttpUser::query()->findOrFail($user->id)->withAccessToken(new AccessToken(['oauth_access_token_id' => $token->id, 'oauth_client_id' => $token->client_id, 'oauth_user_id' => (string) $user->id, 'oauth_scopes' => $token->scopes]));
        $app->instance('request', $request);
        $request->setUserResolver(fn () => $user);
        try {
            return (new BindMcpConnection)->handle($request, fn () => response('ok'))->getStatusCode();
        } catch (Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $error) {
            return $error->getStatusCode();
        }
    };
    httpCheck($mcp($people['owner'], $token, (int) $pending->id) === 200, 'MCP opens on the bound connection with the exchanged token');

    // The one address: the token picks its connection.
    $mcpRoute = $app['router']->getRoutes()->match(Request::create('https://kit.test/mcp', 'POST'));
    httpCheck($mcpRoute->uri() === 'mcp' && in_array(BindMcpConnection::class, $mcpRoute->gatherMiddleware(), true) && in_array('auth:api', $mcpRoute->gatherMiddleware(), true), 'POST /mcp is an MCP route behind auth:api and the connection binding');
    httpCheck($mcp($people['owner'], $token, null) === 200, 'the one address /mcp opens MCP with a bound token');
    // Round 2 (Hubcommons): the MCP routes start the request's memos first, so ~100 tools' scope, membership and capability checks are read once, not per tool.
    foreach (['/mcp', '/mcp/connections/1'] as $uri) {
        $stack = $app['router']->getRoutes()->match(Request::create('https://kit.test'.$uri, 'POST'))->gatherMiddleware();
        $at = array_flip($stack);
        httpCheck(isset($at[Tey\Kit\Features\Core\Http\Middleware\StartKitRequest::class], $at['auth:api']) && $at[Tey\Kit\Features\Core\Http\Middleware\StartKitRequest::class] < $at['auth:api'], 'POST '.$uri.' starts the request memos before auth:api');
    }
    httpCheck(($app['router']->getMiddleware()['concierge.active'] ?? null) === Tey\Kit\Features\Core\Http\Middleware\EnsureAccountActive::class, 'concierge.active is the kit\'s, reading the account through RequestMemo');
    $accountReads = 0;
    Illuminate\Support\Facades\DB::listen(function ($query) use (&$accountReads): void {
        $accountReads += str_contains($query->sql, 'account_statuses') ? 1 : 0;
    });
    $app->forgetScopedInstances();
    $probe = Request::create('https://kit.test/mcp', 'POST');
    $app->instance('request', $probe);
    $probe->setUserResolver(fn () => $people['owner']);
    (new Tey\Kit\Features\Core\Http\Middleware\StartKitRequest)->handle($probe, fn () => (new Tey\Kit\Features\Core\Http\Middleware\EnsureAccountActive(app(Tey\Concierge\Concierge::class)))->handle($probe, function () use ($people) {
        Tey\Kit\Features\Core\RequestMemo::account($people['owner']);

        return response('ok');
    }));
    httpCheck($accountReads === 1, 'concierge.active and a later read share one account_statuses query ('.$accountReads.')');
    // Round 2 (Hubcommons): a list or call gates every registered tool; the bound connection's scopes are read once per request, not once per tool.
    $scopeReads = 0;
    Illuminate\Support\Facades\DB::listen(function ($query) use (&$scopeReads): void {
        $scopeReads += str_contains($query->sql, 'from "mcp_connections"') ? 1 : 0;
    });
    $gated = fn (): object => new class
    {
        use Tey\Kit\Features\Mcp\GatedByCapability;

        public const ABILITY = 'settings.read';
    };
    $gate = Request::create('https://kit.test/mcp', 'POST');
    $app->instance('request', $gate);
    $gate->setUserResolver(fn () => $people['owner']);
    $gate->attributes->set('mcp.principal', new Tey\Kit\Features\Core\Principal((int) $people['owner']->id, (int) $pending->id));
    (new Tey\Kit\Features\Core\Http\Middleware\StartKitRequest)->handle($gate, function () use ($gated) {
        foreach (range(1, 5) as $tool) {
            $gated()->unavailable();
        }

        return response('ok');
    });
    httpCheck($scopeReads === 1, 'five gated tools on one bound request share one read of the connection\'s scopes ('.$scopeReads.')');
    $unbound = Token::query()->forceCreate(['id' => bin2hex(random_bytes(40)), 'user_id' => $people['owner']->id, 'client_id' => $client->id, 'name' => null, 'scopes' => ['mcp:use'], 'revoked' => false, 'expires_at' => now()->addHour()]);
    httpCheck($mcp($people['owner'], $unbound, null) === 401, 'the one address refuses a token bound to no connection (401)');
    httpCheck($mcp($people['admin'], $token, null) === 401, "the one address refuses another person's token (401)");
    httpCheck($mcp($people['owner'], $token, (int) $pending->id) === 200 && $mcp($people['owner'], $unbound, (int) $pending->id) === 403, "a connection's own address still works, and refuses a token that is not that connection's (403)");
    $unbound->delete();

    // Skipped consent never skips the workspace. The owner holds a live token for the client now, so Passport would approve without the page.
    $remember = function (int $workspace) use ($app, &$cookies): void {
        $handler = $app['session']->driver()->getHandler();
        $data = (array) @unserialize((string) $handler->read($cookies['s']));
        $handler->write($cookies['s'], serialize([...$data, 'kit.workspace' => $workspace]));
    };
    $remember($workspace->id);
    $forced = $send($people['owner'], 'GET', $authorize(), [], $inertia);
    httpCheck(! $forced->isRedirect() && (json_decode((string) $forced->getContent(), true)['component'] ?? null) === 'Mcp/Authorize/Page', 'with a live token but no connection in the current workspace (Acme), consent is not skipped: the consent page shows');
    $none = $send($people['owner'], 'GET', $authorize(['prompt' => 'none']), [], $inertia);
    httpCheck($none->isRedirect() && ($query($none)['error'] ?? null) === 'consent_required', 'with prompt=none there it is consent_required, not a silent approval');
    $remember($globex->id);
    $connectionsBefore = DB::table('mcp_connections')->count();
    $skipped = $send($people['owner'], 'GET', $authorize(), [], $inertia);
    $skipCode = $query($skipped)['code'] ?? null;
    httpCheck($skipped->isRedirect() && is_string($skipCode), 'with a live connection for the client in the current workspace (Globex), consent is skipped and a code issued');
    $skipExchange = $send(null, 'POST', '/oauth/token', ['grant_type' => 'authorization_code', 'client_id' => $client->id, 'redirect_uri' => 'https://assistant.test/callback', 'code' => $skipCode, 'code_verifier' => $verifier], ['HTTP_ACCEPT' => 'application/json']);
    $reissued = Token::query()->where('user_id', $people['owner']->id)->where('client_id', $client->id)->whereKeyNot($token->id)->latest('created_at')->firstOrFail();
    httpCheck(DB::table('mcp_connections')->count() === $connectionsBefore && DB::table('mcp_connections')->where('id', $pending->id)->value('oauth_token_id') === $reissued->id && $mcp($people['owner'], $reissued, null) === 200, 'the skipped consent reuses that connection: the new token takes it over, no new connection, and /mcp opens with it');
    // A real refresh at Passport's token route (league's refresh-token grant) moves exactly that connection onto the refreshed token.
    $others = DB::table('mcp_connections')->where('id', '!=', $pending->id)->pluck('oauth_token_id', 'id')->all();
    $refreshed = $send(null, 'POST', '/oauth/token', ['grant_type' => 'refresh_token', 'client_id' => $client->id, 'refresh_token' => json_decode((string) $skipExchange->getContent(), true)['refresh_token'] ?? ''], ['HTTP_ACCEPT' => 'application/json']);
    $afterRefresh = Token::query()->where('user_id', $people['owner']->id)->where('client_id', $client->id)->whereKeyNot($reissued->id)->whereKeyNot($token->id)->latest('created_at')->first();
    httpCheck($refreshed->getStatusCode() === 200 && $afterRefresh !== null && Token::query()->findOrFail($reissued->id)->revoked && DB::table('mcp_connections')->where('id', $pending->id)->value('oauth_token_id') === $afterRefresh->id && $mcp($people['owner'], $afterRefresh, null) === 200, "a real refresh_token grant moves the refreshed token's connection onto the new token");
    httpCheck(DB::table('mcp_connections')->where('id', '!=', $pending->id)->pluck('oauth_token_id', 'id')->all() === $others, 'the refresh moves no other connection');
    $token = $afterRefresh;

    // Revoking. The member and the admin each have a connection in Acme; revoke runs as the Agent Integration page's DELETE does.
    $connectAs = function (HttpUser $user) use ($client, $workspace): array {
        $token = Token::query()->forceCreate(['id' => bin2hex(random_bytes(40)), 'user_id' => $user->id, 'client_id' => $client->id, 'name' => null, 'scopes' => ['mcp:use'], 'revoked' => false, 'expires_at' => now()->addHour()]);
        $id = DB::table('mcp_connections')->insertGetId(['workspace_id' => $workspace->id, 'actor_id' => $user->id, 'oauth_token_id' => $token->id, 'oauth_client_id' => (string) $client->id, 'scopes' => json_encode(['mcp:act']), 'expires_at' => $token->expires_at]);

        return [$token, $id];
    };
    $revoke = function (HttpUser $as, int $connection) use ($app, $workspace): string {
        try {
            Tey\Kit\Features\Workspaces\Workspaces::run($workspace->id, function () use ($app, $as, $connection) { return $app->make(WorkspaceConnection::class)->revoke(new Principal((int) $as->id), $connection); });

            return 'ok';
        } catch (Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $error) {
            return (string) $error->getStatusCode();
        } catch (RuntimeException $error) {
            return $error->getMessage();
        }
    };
    [$memberToken, $memberConnection] = $connectAs($people['member']);
    [$adminToken, $adminConnection] = $connectAs($people['admin']);
    [$spareToken, $spareConnection] = $connectAs($people['member']);

    // The page lists only your own connections, unless you may manage the workspace's.
    $listed = function (HttpUser $as) use ($app, $workspace): array {
        $request = Request::create('https://kit.test/workspaces/'.$workspace->id.'/settings/connections', 'GET', [], [], [], ['HTTP_ACCEPT' => 'application/json']);
        $app->instance('request', $request);
        $request->setUserResolver(fn () => $as);
        $model = json_decode((string) Tey\Kit\Features\Workspaces\Workspaces::run($workspace->id, function () use ($app, $request, $workspace) {
            // Called past ResolveWorkspace, which runs a workspace request inside its workspace.
            return $app->make(Tey\Kit\Features\Mcp\Http\ConnectionController::class)->index($request, $workspace->id);
        })->getContent(), true);

        return array_column($model['table']['rows'], 'connectedBy', 'id');
    };
    $serverUrl = function () use ($app, $workspace, $people): ?string {
        $request = Request::create('https://kit.test/workspaces/'.$workspace->id.'/settings/connections', 'GET', [], [], [], ['HTTP_ACCEPT' => 'application/json']);
        $app->instance('request', $request);
        $request->setUserResolver(fn () => $people['member']);

        return json_decode((string) Tey\Kit\Features\Workspaces\Workspaces::run($workspace->id, function () use ($app, $request, $workspace) {
            // Called past ResolveWorkspace, which runs a workspace request inside its workspace.
            return $app->make(Tey\Kit\Features\Mcp\Http\ConnectionController::class)->index($request, $workspace->id);
        })->getContent(), true)['server_url'] ?? null;
    };
    $connectionsProps = function () use ($app, $workspace, $people): array {
        $request = Request::create('https://kit.test/workspaces/'.$workspace->id.'/settings/connections', 'GET', [], [], [], ['HTTP_ACCEPT' => 'application/json']);
        $app->instance('request', $request);
        $request->setUserResolver(fn () => $people['member']);

        return json_decode((string) Tey\Kit\Features\Workspaces\Workspaces::run($workspace->id, fn () => $app->make(Tey\Kit\Features\Mcp\Http\ConnectionController::class)->index($request, $workspace->id))->getContent(), true);
    };
    $relabelled = $connectionsProps();
    httpCheck($relabelled['title'] === 'Agent Integration' && $noAi($visible($relabelled)) === [] && $noAi([$stubText('Workspace/Settings/Connections')]) === [], 'the Connections page is "Agent Integration" and shows no "AI" text ('.implode(' | ', $noAi($visible($relabelled))).')');
    httpCheck($serverUrl() === 'https://kit.test/mcp', 'the Agent Integration page props carry the one server URL, /mcp');
    httpCheck(array_unique(array_values($listed($people['member']))) === ['Member'] && ! isset($listed($people['member'])[$adminConnection]), "a member's Agent Integration page lists their own connections only, never another member's");
    httpCheck(isset($listed($people['owner'])[$memberConnection], $listed($people['owner'])[$adminConnection]), "an owner's Agent Integration page lists every member's connection in the workspace");

    httpCheck($revoke($people['member'], $adminConnection) === 'permission_denied' && $app->make(Registry::class)->status('permission_denied') === 403, "a member revoking another member's connection is refused with permission_denied (403)");
    httpCheck(DB::table('mcp_connections')->where('id', $adminConnection)->value('revoked_at') === null && ! Token::query()->findOrFail($adminToken->id)->revoked, 'the refused revoke changes nothing');
    httpCheck($revoke($people['member'], $memberConnection) === 'ok' && DB::table('mcp_connections')->where('id', $memberConnection)->value('revoked_at') !== null, 'a member revokes their own connection');
    httpCheck(Token::query()->findOrFail($memberToken->id)->revoked && $mcp($people['member'], $memberToken, $memberConnection) === 403, 'the revoked connection\'s token is revoked and no longer opens MCP');
    httpCheck($revoke($people['owner'], $adminConnection) === 'ok' && Token::query()->findOrFail($adminToken->id)->revoked && $mcp($people['admin'], $adminToken, $adminConnection) === 403, "an owner revokes another member's connection, and its token no longer opens MCP");
    [, $adminTarget] = $connectAs($people['member']);
    httpCheck(isset($listed($people['admin'])[$adminTarget]), "an admin's Agent Integration page lists other members' connections (connections.manage)");
    httpCheck($revoke($people['admin'], $adminTarget) === 'ok' && DB::table('mcp_connections')->where('id', $adminTarget)->value('revoked_at') !== null, "an admin revokes another member's connection (connections.manage)");
    httpCheck(WorkspaceConnection::manageAbility() === 'connections.manage' && $app->make(Registry::class)->permissionFor('connections.manage') === 'workspace.connections.manage', 'the manage ability is connections.manage, backed by the workspace.connections.manage permission');
    httpCheck($revoke($people['owner'], $spareConnection) === 'ok' && $revoke($people['member'], $spareConnection) === 'ok', 'revoking an already revoked connection is a no-op for its owner');
    httpCheck($revoke($people['owner'], (int) $pending->id) === '404', 'a connection in another workspace is not found from this one');
    httpCheck($mcp($people['owner'], $token, (int) $pending->id) === 200, 'revokes in Acme leave the Globex connection working');
    // kit.mcp.allowed: null (the default) lets every workspace in, exactly as before.
    $allowedProps = fn (): array => (function () use ($app, $globex, $people): array {
        $request = Request::create('https://kit.test/@globex/settings/connections', 'GET', [], [], [], ['HTTP_ACCEPT' => 'application/json']);
        $app->instance('request', $request);
        $request->setUserResolver(fn () => $people['owner']);

        return json_decode((string) Tey\Kit\Features\Workspaces\Workspaces::run($globex->id, fn () => $app->make(Tey\Kit\Features\Mcp\Http\ConnectionController::class)->index($request, $globex->id))->getContent(), true);
    })();
    $store = function (Token $with) use ($app, $globex, $people): string {
        $request = Request::create('https://kit.test/@globex/settings/connections', 'POST', ['token_id' => $with->id, 'scopes' => ['mcp:act'], 'intent_key' => bin2hex(random_bytes(4))], [], [], ['HTTP_ACCEPT' => 'application/json']);
        $app->instance('request', $request);
        $request->setUserResolver(fn () => $people['owner']);
        try {
            Tey\Kit\Features\Workspaces\Workspaces::run($globex->id, fn () => $app->make(Tey\Kit\Features\Mcp\Http\ConnectionController::class)->store($request, $globex->id));

            return 'ok';
        } catch (RuntimeException $error) {
            return $error->getMessage();
        }
    };
    $waiting = fn (): Token => Token::query()->forceCreate(['id' => bin2hex(random_bytes(40)), 'user_id' => $people['owner']->id, 'client_id' => $client->id, 'name' => null, 'scopes' => ['mcp:use'], 'revoked' => false, 'expires_at' => now()->addHour()]);
    $open = $allowedProps();
    httpCheck(config('kit.mcp.allowed') === null && Tey\Kit\Features\Mcp\McpProvider::allowed($globex->id) && $open['allowed'] === true && $open['server_url'] === 'https://kit.test/mcp' && $open['assistants'] !== [], 'with kit.mcp.allowed null every workspace is allowed: the page offers the address and cards');
    httpCheck($mcp($people['owner'], $token, null) === 200 && $store($waiting()) === 'ok', 'with kit.mcp.allowed null /mcp opens and an approval on the page goes ahead');

    // Refused for Globex: no consent, no approval, no /mcp, while Acme carries on. Asked per request: no answer is kept.
    $config->set('kit.mcp.allowed', fn (int $id): bool => $id !== $globex->id);
    httpCheck($mcp($people['owner'], $token, null) === 403 && $mcp($people['owner'], $token, (int) $pending->id) === 403, 'a disallowed workspace\'s connection cannot call /mcp, on either address (403)');
    [$acmeToken, $acmeConnection] = $connectAs($people['member']);
    httpCheck($mcp($people['member'], $acmeToken, null) === 200, 'an allowed workspace\'s connection still calls /mcp');
    httpCheck($store($waiting()) === 'connection_denied' && $app->make(Registry::class)->status('connection_denied') === 403, 'approving on a disallowed workspace\'s page is refused with connection_denied (403)');
    $shown = json_decode((string) $send($people['owner'], 'GET', $authorize(), [], $inertia)->getContent(), true) ?? [];
    $props = $shown['props'] ?? [];
    httpCheck(($shown['component'] ?? null) === 'Mcp/Authorize/Page' && isset($props['auth_token']), 'with a live Globex connection, consent is not skipped once Globex is disallowed: the consent page shows');
    $before = $counts();
    httpCheck($send($people['owner'], 'POST', '/oauth/authorize', ['_token' => $props['csrf_token'], 'auth_token' => $props['auth_token'], 'workspace' => $globex->id])->getStatusCode() === 403 && $counts() === $before, 'consent into a disallowed workspace is refused (403) and issues nothing');
    $props = json_decode((string) $send($people['owner'], 'GET', $authorize(), [], $inertia)->getContent(), true)['props'];
    httpCheck(is_string($query($send($people['owner'], 'POST', '/oauth/authorize', ['_token' => $props['csrf_token'], 'auth_token' => $props['auth_token'], 'workspace' => $workspace->id]))['code'] ?? null), 'consent into an allowed workspace still issues a code');
    $closed = $allowedProps();
    httpCheck($closed['allowed'] === false && $closed['approve'] === null && in_array($pending->id, array_column($closed['table']['rows'], 'id'), true), 'a disallowed workspace\'s page still renders and lists its connections to revoke, with allowed false and no Approve');
    httpCheck(str_contains((string) file_get_contents(dirname(__DIR__).'/resources/features/mcp/pages/Workspace/Settings/Connections/Page.vue.stub'), '<Alert v-else-if="section.key === \'add\' && !allowed"') && str_contains((string) file_get_contents(dirname(__DIR__).'/resources/features/mcp/pages/Workspace/Settings/Connections/Page.vue.stub'), '<SettingsSection v-else-if="section.key === \'add\' && cards"'), 'the page hides the address and cards when agents cannot connect');
    httpCheck(Tey\Kit\Features\Workspaces\Workspaces::run($globex->id, fn () => $app->make(WorkspaceConnection::class)->revoke(new Principal((int) $people['owner']->id), (int) $pending->id)) !== null && DB::table('mcp_connections')->where('id', $pending->id)->value('revoked_at') !== null, 'a connection in a disallowed workspace can still be revoked');
    $config->set('kit.mcp.allowed', KitAllowNone::class);
    httpCheck($mcp($people['member'], $acmeToken, null) === 403, 'an invokable class-string is resolved and asked on each request');
    $config->set('kit.mcp.allowed', null);
    httpCheck($mcp($people['member'], $acmeToken, null) === 200, 'back to null, the same connection opens again: nothing was cached');
    $config->set('kit.mcp.allowed', fn (int $id): bool => throw new RuntimeException('plan service down'));
    httpCheck($mcp($people['member'], $acmeToken, null) === 403 && ! Tey\Kit\Features\Mcp\McpProvider::allowed($workspace->id), 'a kit.mcp.allowed rule that throws denies (403, fail closed), never a 500');
    $config->set('kit.mcp.allowed', KitAllowBroken::class);
    httpCheck($mcp($people['member'], $acmeToken, null) === 403, 'a rule class whose construction throws denies too (403), never a 500');
    $config->set('kit.mcp.allowed', null);

    // kit.mcp.page: the section, the heading and the breadcrumb parent.
    $sections = function () use ($app): array {
        $fresh = new Registry;
        Tey\Kit\Features\Mcp\McpProvider::contribute($fresh, [], []);

        return array_column($fresh->settingsSections('workspace'), 'key');
    };
    httpCheck(in_array('connections', $sections(), true), 'by default the connections page is a settings section');
    $config->set('kit.mcp.page.section', false);
    httpCheck(! in_array('connections', $sections(), true), 'kit.mcp.page.section false registers no connections section');
    $config->set('kit.mcp.page', ['section' => true, 'parent' => 'workspaces.integrations', 'title' => 'Assistants']);
    httpCheck($allowedProps()['title'] === 'Assistants', 'kit.mcp.page.title is the page\'s heading');
    $app['router']->get('/integrations', fn () => 'integrations')->name('workspaces.integrations')->breadcrumb('Integrations');
    require dirname(__DIR__).'/src/Features/Mcp/routes/connections.php';
    $app['router']->getRoutes()->refreshNameLookups();
    $gretel = $app->make(Glhd\Gretel\Registry::class);
    $crumb = $gretel->get('workspaces.connections.index');
    $parentOf = $crumb?->parent?->resolve([], $gretel);
    httpCheck($crumb !== null && $crumb->title->resolve([], $gretel) === 'Assistants' && ($parentOf === 'workspaces.integrations' || ($parentOf->name ?? null) === 'workspaces.integrations'), 'kit.mcp.page.title and .parent are the page\'s crumb and its parent');
    httpCheck($allowedProps()['cards'] === true, 'kit.mcp.page.cards defaults to true: the page offers the address and the cards');
    $config->set('kit.mcp.page.cards', false);
    httpCheck($allowedProps()['cards'] === false && $allowedProps()['allowed'] === true, 'kit.mcp.page.cards false lists only the connections, while agents may still connect');
    $config->set('kit.mcp.page', ['section' => true, 'parent' => null, 'title' => null, 'cards' => true]);
    // 0.159: the app's own sections on the page, in order with the kit's, and the "Let agents connect" switch through the app's setter.
    $plain = $allowedProps();
    httpCheck(array_column($plain['sections'], 'key') === ['approve', 'connections', 'add', 'access'] && array_unique(array_column($plain['sections'], 'component')) === [null] && $plain['access'] === null, 'by default the page is the kit\'s four sections in order (approve, connections, add, access), and no switch without a toggle');
    $config->set('kit.mcp.page.order', ['access' => 900, 'connections' => 10]);
    $config->set('kit.mcp.page.sections', [
        ['component' => 'AgentKeys', 'order' => 150, 'props' => fn (int $id): array => ['workspace' => $id, 'keys' => 2]],
        ['component' => 'PhotoReading', 'order' => 50, 'props' => KitPhotoReadingProps::class],
        ['component' => 'NotForThisPlan', 'order' => 60, 'props' => fn (int $id): ?array => null],
        ['component' => 'DangerZone', 'order' => 1000],
    ]);
    $placed = $allowedProps();
    httpCheck(array_column($placed['sections'], 'key') === ['connections', 'PhotoReading', 'approve', 'AgentKeys', 'add', 'access', 'DangerZone'], 'app sections and the kit\'s are ordered together by order, with kit.mcp.page.order moving the kit\'s: '.implode(', ', array_column($placed['sections'], 'key')));
    httpCheck($placed['sections'][3] === ['key' => 'AgentKeys', 'component' => 'AgentKeys', 'props' => ['workspace' => $globex->id, 'keys' => 2]] && $placed['sections'][1]['props'] === ['plan' => 'pro'] && $placed['sections'][6]['props'] === [], 'each app section carries its component and the props its rule gives for this workspace (a closure, an invokable class, none)');
    httpCheck(! in_array('NotForThisPlan', array_column($placed['sections'], 'key'), true), 'a section whose props rule answers null is left out');
    foreach ([[['component' => 'agent-keys', 'order' => 1]], [['component' => 'AgentKeys', 'order' => '1']], [['component' => 'AgentKeys'], ['component' => 'AgentKeys']], [['component' => 'AgentKeys', 'props' => 'NoSuchClass']]] as $bad) {
        $config->set('kit.mcp.page.sections', $bad);
        try {
            $allowedProps();
            httpCheck(false, 'a malformed kit.mcp.page.sections is refused: '.json_encode($bad));
        } catch (RuntimeException $error) {
            httpCheck(str_contains($error->getMessage(), 'kit.mcp.page.sections'), 'a malformed kit.mcp.page.sections is refused, naming it: '.json_encode($bad));
        }
    }
    $config->set('kit.mcp.page.sections', []);
    $config->set('kit.mcp.page.order', []);
    $switched = [];
    $config->set('kit.mcp.allowed', fn (int $id): bool => $switched[$id] ?? true);
    $config->set('kit.mcp.page.toggle', function (int $id, bool $on) use (&$switched, $config): void {
        $switched[$id] = $on;
        $config->set('kit.mcp.allowed', fn (int $id): bool => $switched[$id] ?? true);
    });
    $owned = $allowedProps();
    httpCheck($owned['access'] === ['on' => true, 'save' => $owned['access']['save']] && $owned['access']['save']['method'] === 'put' && str_ends_with($owned['access']['save']['url'], '/settings/connections/allowed'), 'with a toggle, an owner\'s page has the switch on, saved by PUT settings/connections/allowed');
    httpCheck($connectionsProps()['access'] === ['on' => true, 'save' => null], 'a member without the manage ability sees the switch read-only (no save)');
    $allow = function (HttpUser $as, int $in, mixed $value) use ($app): int {
        $request = Request::create('https://kit.test/settings/connections/allowed', 'PUT', ['allowed' => $value], [], [], ['HTTP_ACCEPT' => 'text/html']);
        $app->instance('request', $request);
        $request->setUserResolver(fn () => $as);
        try {
            return Tey\Kit\Features\Workspaces\Workspaces::run($in, fn () => $app->make(Tey\Kit\Features\Mcp\Http\ConnectionAccessController::class)($request, $in))->getStatusCode();
        } catch (Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $error) {
            return $error->getStatusCode();
        } catch (Illuminate\Validation\ValidationException) {
            return 422;
        } catch (RuntimeException $error) {
            return $app->make(Registry::class)->status($error->getMessage()) ?? 500;
        }
    };
    httpCheck($allow($people['owner'], $globex->id, '0') === 302 && $switched[$globex->id] === false && ! Tey\Kit\Features\Mcp\McpProvider::allowed($globex->id), 'an owner turning the switch off calls the app\'s toggle and lands back on the page; kit.mcp.allowed now answers false');
    $off = $allowedProps();
    httpCheck($off['access']['on'] === false && $off['allowed'] === false && $off['approve'] === null, 'the page then shows the switch off and agents kept out: allowed false, no Approve');
    httpCheck(DB::table('audit_events')->where('event', 'workspace.connections.allowed')->where('workspace_id', $globex->id)->where('actor_id', $people['owner']->id)->where('details', 'like', '%"allowed":false%')->exists(), 'the change is audited as workspace.connections.allowed');
    httpCheck($allow($people['owner'], $globex->id, '1') === 302 && $switched[$globex->id] === true && $allowedProps()['access']['on'] === true && $allowedProps()['allowed'] === true, 'turned back on, the page shows it on and agents may connect again');
    httpCheck($allow($people['member'], $workspace->id, '0') === 403 && ! array_key_exists($workspace->id, $switched), 'a member without the manage ability is refused (403) and the toggle is never called');
    httpCheck($allow($people['owner'], $globex->id, 'maybe') === 422 && $switched[$globex->id] === true, 'a value that is not a boolean is refused (422) and changes nothing');
    $app['router']->getRoutes()->refreshNameLookups();
    httpCheck(collect($app['router']->getRoutes()->getRoutes())->contains(fn ($route) => in_array('PUT', $route->methods(), true) && str_ends_with($route->uri(), 'settings/connections/allowed') && str_contains((string) $route->getActionName(), 'ConnectionAccessController')), 'the switch posts to a real route: PUT …/settings/connections/allowed');
    $config->set('kit.mcp.page.toggle', null);
    $config->set('kit.mcp.allowed', null);
    httpCheck($allow($people['owner'], $globex->id, '0') === 404 && $allowedProps()['access'] === null, 'with no toggle there is no switch, and the address answers 404');
    // 0.77: choosing workspaces on the consent page.
    $consent = function (array $post) use ($send, $authorize, $inertia, $people, $counts, $query): array {
        $props = json_decode((string) $send($people['owner'], 'GET', $authorize(), [], $inertia)->getContent(), true)['props'];
        $before = $counts();
        $response = $send($people['owner'], 'POST', '/oauth/authorize', ['_token' => $props['csrf_token'], 'auth_token' => $props['auth_token'], ...$post]);
        $code = $query($response)['code'] ?? null;

        return [$response->getStatusCode(), is_string($code) ? (int) DB::table('mcp_connections')->max('id') : null, $counts() === $before];
    };
    $rows = fn (int $id): array => DB::table('mcp_connection_workspaces')->where('connection_id', $id)->orderBy('id')->pluck('scopes', 'workspace_id')->map(fn ($s) => json_decode($s, true))->all();
    $shown = json_decode((string) $send($people['owner'], 'GET', $authorize(), [], $inertia)->getContent(), true)['props'];
    httpCheck(array_column($shown['workspaces'], 'id') === [$workspace->id, $globex->id], 'the consent page offers both of the person\'s workspaces');
    $config->set('kit.mcp.allowed', fn (int $id): bool => $id !== $globex->id);
    $shown = json_decode((string) $send($people['owner'], 'GET', $authorize(), [], $inertia)->getContent(), true)['props'];
    httpCheck(array_column($shown['workspaces'], 'id') === [$workspace->id], 'a workspace agents are kept out of is not offered');
    $config->set('kit.mcp.allowed', null);
    [$status, , $nothing] = $consent(['workspaces' => [$workspace->id, $initech->id], 'workspace' => $workspace->id]);
    httpCheck($status === 403 && $nothing, 'a forged workspace id the person cannot use, beside a real one, refuses the whole approval (403) and issues nothing');
    [$status, , $nothing] = $consent(['workspaces' => ['x'], 'workspace' => $workspace->id]);
    httpCheck($status === 403 && $nothing, 'a non-numeric workspace id is refused');
    [$status, $two] = $consent(['workspaces' => [$workspace->id, $globex->id], 'workspace' => $globex->id]);
    httpCheck($two !== null && (int) DB::table('mcp_connections')->where('id', $two)->value('workspace_id') === $globex->id && $rows($two) === [$globex->id => ['mcp:act'], $workspace->id => ['mcp:act']], 'two ticked workspaces: one connection, a row each with the consented scopes, the posted default first');
    httpCheck(DB::table('mcp_connections')->where('id', $two)->value('all_workspaces') === null, 'and it does not cover workspaces joined later');
    httpCheck(DB::table('audit_events')->where('event', 'workspace.connection.approved')->whereIn('workspace_id', [$workspace->id, $globex->id])->where('details', 'like', '%"connection_id":'.$two.',%')->count() === 2, 'the approval is audited in each workspace');
    [$status, $every] = $consent(['workspaces' => [$workspace->id], 'workspace' => $workspace->id, 'all_workspaces' => '1']);
    httpCheck($every !== null && array_keys($rows($every)) === [$workspace->id, $globex->id] && json_decode((string) DB::table('mcp_connections')->where('id', $every)->value('all_workspaces'), true) === ['mcp:act'], '"every workspace" covers each offered workspace with a row, and records the scopes for ones joined later');
    [$status, $legacy] = $consent(['workspace' => $workspace->id]);
    httpCheck($legacy !== null && $rows($legacy) === [$workspace->id => ['mcp:act']], 'a page posting only `workspace` (one workspace, as before) still approves that one');

    // 0.82: a connection records when it was made, on the consent page and on the page's Approve.
    httpCheck(DB::table('mcp_connections')->where('id', $legacy)->value('created_at') !== null && DB::table('mcp_connections')->where('id', $legacy)->value('updated_at') !== null, 'a connection approved on the consent page records created_at and updated_at');
    $before = (int) DB::table('mcp_connections')->max('id');
    httpCheck($store($waiting()) === 'ok' && DB::table('mcp_connections')->where('id', '>', $before)->whereNull('created_at')->doesntExist() && DB::table('mcp_connections')->where('id', '>', $before)->exists(), 'a connection approved on the Agent Integration page records created_at');
    // 0.82: WorkspaceConnection::live(): unrevoked, with an unexpired access token or an unrevoked, unexpired refresh token.
    $lapsing = function (bool $accessLive, ?bool $refreshLive, bool $revoked = false) use ($client, $workspace, $people): int {
        $token = Token::query()->forceCreate(['id' => bin2hex(random_bytes(40)), 'user_id' => $people['owner']->id, 'client_id' => $client->id, 'name' => null, 'scopes' => ['mcp:use'], 'revoked' => false, 'expires_at' => $accessLive ? now()->addHour() : now()->subMinute()]);
        if ($refreshLive !== null) {
            DB::table('oauth_refresh_tokens')->insert(['id' => bin2hex(random_bytes(40)), 'access_token_id' => $token->id, 'revoked' => false, 'expires_at' => $refreshLive ? now()->addDays(30) : now()->subMinute()]);
        }

        return DB::table('mcp_connections')->insertGetId(['workspace_id' => $workspace->id, 'actor_id' => $people['owner']->id, 'oauth_token_id' => $token->id, 'oauth_client_id' => (string) $client->id, 'scopes' => json_encode(['mcp:act']), 'expires_at' => $token->expires_at, 'revoked_at' => $revoked ? now() : null, 'created_at' => now()]);
    };
    $isLive = fn (int $id): bool => WorkspaceConnection::live(DB::table('mcp_connections'))->where('mcp_connections.id', $id)->exists();
    $accessOnly = $lapsing(true, null);
    $refreshOnly = $lapsing(false, true);
    $revokedLive = $lapsing(true, true, true);
    $lapsed = $lapsing(false, false);
    httpCheck($isLive($accessOnly), 'live(): a connection with an unexpired access token is live');
    httpCheck($isLive($refreshOnly), 'live(): a connection whose access token expired but whose refresh token is live is live');
    httpCheck(! $isLive($revokedLive), 'live(): a revoked connection is not live, whatever its tokens');
    httpCheck(! $isLive($lapsed), 'live(): a connection whose access and refresh tokens have both lapsed is not live');
    $shownIds = array_keys($listed($people['owner']));
    httpCheck(in_array($refreshOnly, $shownIds, true) && in_array($accessOnly, $shownIds, true) && ! in_array($lapsed, $shownIds, true) && ! in_array($revokedLive, $shownIds, true), 'the Agent Integration page lists live connections and leaves out one whose tokens have all lapsed');
    $row = collect($connectionsProps()['table']['rows'] ?? [])->firstWhere('id', $accessOnly) ?? collect((function () use ($app, $workspace, $people): array {
        $request = Request::create('https://kit.test/workspaces/'.$workspace->id.'/settings/connections', 'GET', [], [], [], ['HTTP_ACCEPT' => 'application/json']);
        $app->instance('request', $request);
        $request->setUserResolver(fn () => $people['owner']);

        return json_decode((string) Tey\Kit\Features\Workspaces\Workspaces::run($workspace->id, fn () => $app->make(Tey\Kit\Features\Mcp\Http\ConnectionController::class)->index($request, $workspace->id))->getContent(), true)['table']['rows'];
    })())->firstWhere('id', $accessOnly);
    httpCheck(is_string($row['createdAt'] ?? null) && $row['connected'] === $row['createdAt'], 'each row carries the connection\'s createdAt, and Connected shows it');

    // An assistant asking for every scope (Slack, falling back to scopes_supported): consent grants what the person may hold and drops the rest, the token carries
    // only that, and "Act as you" is listed once.
    $asking = function (HttpUser $as, string $scope) use ($send, $authorize, $inertia, $query, $workspace, $client, $verifier): array {
        $page = $send($as, 'GET', $authorize(['scope' => $scope]), [], $inertia);
        $props = json_decode((string) $page->getContent(), true)['props'];
        $before = (int) DB::table('mcp_connections')->max('id');
        $approved = $send($as, 'POST', '/oauth/authorize', ['_token' => $props['csrf_token'], 'auth_token' => $props['auth_token'], 'workspace' => $workspace->id]);
        $code = $query($approved)['code'] ?? null;
        $exchange = is_string($code) ? json_decode((string) $send(null, 'POST', '/oauth/token', ['grant_type' => 'authorization_code', 'client_id' => $client->id, 'redirect_uri' => 'https://assistant.test/callback', 'code' => $code, 'code_verifier' => $verifier], ['HTTP_ACCEPT' => 'application/json'])->getContent(), true) : [];
        $jti = is_string($exchange['access_token'] ?? null) ? (json_decode(base64_decode(strtr(explode('.', $exchange['access_token'])[1], '-_', '+/')), true)['jti'] ?? null) : null;
        $connection = DB::table('mcp_connections')->where('id', '>', $before)->where('actor_id', $as->id)->first();

        return ['shown' => $props['scopes'], 'status' => $approved->getStatusCode(), 'body' => (string) $approved->getContent(), 'code' => $code, 'token' => $jti === null ? null : Token::query()->find($jti)?->scopes, 'connection' => $connection === null ? null : json_decode((string) $connection->scopes, true)];
    };
    $everything = 'mcp:use mcp:act settings.read settings.write';
    $member = $asking($people['member'], $everything);
    httpCheck(array_column($member['shown'], 'key') === ['mcp:use', 'settings.read', 'settings.write'] && count(array_filter(array_column($member['shown'], 'label'), fn (string $label): bool => str_contains($label, 'Act as you'))) === 1, 'mcp:act asked for beside mcp:use is listed once on the consent page ('.implode(' | ', array_column($member['shown'], 'label')).')');
    httpCheck(is_string($member['code']) && $member['connection'] === ['settings.read'], 'a member asking for settings.write too is granted what they may hold (settings.read), not refused ('.$member['status'].')');
    httpCheck($member['token'] === ['mcp:use', 'settings.read'], 'the member\'s token carries only the granted scopes ('.json_encode($member['token']).')');
    $owner = $asking($people['owner'], $everything);
    httpCheck($owner['connection'] === ['settings.read', 'settings.write'] && $owner['token'] === ['mcp:use', 'settings.read', 'settings.write'], 'an owner asking for the same is granted both settings scopes, and their token drops only mcp:act');
    // Scopes whose tools are all off: not offered on the consent page, and not granted even to someone who may hold them.
    $config->set('kit.mcp.tools', ['workspace_settings_update' => false, 'workspace_setup_read' => false]);
    $off = $asking($people['owner'], $everything);
    httpCheck(array_column($off['shown'], 'key') === ['mcp:use', 'settings.read'] && $off['connection'] === ['settings.read'] && $off['token'] === ['mcp:use', 'settings.read'], 'with every settings.write tool off, the consent page leaves settings.write out and the owner\'s connection and token do not get it');
    $config->set('kit.mcp.tools', []);
    // Bluecone's case: the app turns every finalize and deliver tool off, and Slack's saved client asks for every scope it was once offered, explicit ones included.
    // Consent connects, granting the rest; finalize.* and deliver.* are neither shown nor granted.
    $all = implode(' ', array_keys($app->make(Registry::class)->tokenScopes()));
    $offTools = array_values(array_filter($app->make(Registry::class)->registeredTools(), fn (string $class): bool => str_contains($class, '\\Finalize\\') || str_contains($class, '\\Deliver\\')));
    $isOff = fn (string $scope): bool => str_starts_with($scope, 'finalize.') || str_starts_with($scope, 'deliver.');
    $on = $asking($people['owner'], $all);
    httpCheck($offTools !== [] && array_filter($on['connection'] ?? [], $isOff) !== [], 'with the finalize and deliver tools on, an owner asking for every scope is granted finalize.* and deliver.* (the control)');
    $config->set('kit.mcp.tools', array_fill_keys(array_map(fn (string $class): string => $app->make($class)->name(), $offTools), false));
    $bluecone = $asking($people['owner'], $all);
    $tokenScopes = $bluecone['token'] ?? [];
    sort($tokenScopes);
    $expected = ['mcp:use', ...($bluecone['connection'] ?? [])];
    sort($expected);
    httpCheck(is_string($bluecone['code']) && in_array('settings.write', $bluecone['connection'] ?? [], true) && array_filter($bluecone['connection'], $isOff) === [] && $tokenScopes === $expected, 'with every finalize and deliver tool off, an owner asking for every scope connects with the rest (settings.*), and the connection and token carry no finalize.* or deliver.* ('.$bluecone['status'].', '.json_encode($bluecone['token']).')');
    httpCheck(array_filter(array_column($bluecone['shown'], 'key'), $isOff) === [], 'and the consent page lists no finalize.* or deliver.* scope');
    $memberAll = $asking($people['member'], $all);
    httpCheck(is_string($memberAll['code']) && $memberAll['connection'] === ['settings.read'] && $memberAll['token'] === ['mcp:use', 'settings.read'], 'a member asking for every scope with those tools off connects with what they may hold ('.json_encode($memberAll['token']).')');
    $config->set('kit.mcp.tools', []);
    // Nothing the person may hold: a clear page, no code, no connection.
    $before = $counts();
    $none = $asking($people['member'], 'mcp:use settings.write');
    httpCheck($none['status'] === 403 && $none['code'] === null && str_contains($none['body'], 'Nothing was connected') && str_contains($none['body'], 'access_denied') && $counts() === $before, 'when none of the asked-for scopes can be granted, the person gets a 403 page saying nothing was connected, and nothing is issued');

    echo "MCP authorize checks on SQLite memory through Passport's real authorize, approve, deny and token routes (session, CSRF), with the kit's Inertia consent page as JSON; no browser render, no consumer app, no MCP transport.\n";
} catch (Throwable $error) {
    fwrite(STDERR, (string) $error."\n");
    exit(1);
}
