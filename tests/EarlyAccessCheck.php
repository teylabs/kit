<?php

// The early-access feature: rules built from kit.early_access.fields, the bot trap, the stored answers (email lowercased, the page's path), one operator
// notice each and the thank-you (wording, signature, Reply-To), a failed mail that keeps the request, each verify reason (refused, rate limited, kept
// unverified), the verify payload (action, remote_ip, subscribe only when ticked), the migration's fresh and legacy-table paths, and the hostname command
// against a faked Cloudflare. SQLite memory (with DB_CONNECTION=pgsql and the DB_* env, the migration's paths run on PostgreSQL too), synthetic users, no network.
use Illuminate\Auth\AuthServiceProvider;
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
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Http\Request;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Mail\MailServiceProvider;
use Illuminate\Notifications\NotificationServiceProvider;
use Illuminate\Pipeline\PipelineServiceProvider;
use Illuminate\Queue\QueueServiceProvider;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Routing\RouteCollection;
use Illuminate\Routing\RoutingServiceProvider;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Session\SessionServiceProvider;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Facade;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Translation\TranslationServiceProvider;
use Illuminate\Validation\ValidationServiceProvider;
use Illuminate\View\ViewServiceProvider;
use Monolog\Handler\TestHandler;
use Spatie\Permission\PermissionServiceProvider;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;
use Tey\Concierge\ConciergeServiceProvider;
use Tey\Concierge\Contracts\Member;
use Tey\Kit\Features\EarlyAccess\Console\HostnameCommand;
use Tey\Kit\Features\EarlyAccess\Console\PruneCommand;
use Tey\Kit\Features\EarlyAccess\Models\EarlyAccessRequest as PruneRow;
use Tey\Kit\Features\EarlyAccess\EarlyAccessFields;
use Tey\Kit\Features\EarlyAccess\EarlyAccessForm;
use Tey\Kit\Features\EarlyAccess\Models\EarlyAccessRequest;
use Tey\Kit\Features\EarlyAccess\Turnstile\FakeTurnstileVerifier;
use Tey\Kit\Features\EarlyAccess\Turnstile\HttpTurnstileVerifier;
use Tey\Kit\Features\EarlyAccess\Turnstile\TurnstileVerifier;
use Tey\Kit\Features\EarlyAccess\Turnstile\Verdict;
use Tey\Kit\Features\FeaturesServiceProvider;
use Tey\Kit\Features\Workspaces\Concerns\HasWorkspaces;
use Tey\Mod\ModServiceProvider;

$loader = require $argv[1];
$loader->addPsr4('Tey\\Kit\\', dirname(__DIR__).'/src', true);

// A host user as the kit requires it (Member, HasWorkspaces), and deliberately not Notifiable: operator mail is routed by address.
final class EarlyUser extends Authenticatable implements Member
{
    use HasWorkspaces;

    protected $table = 'users';

    protected $guarded = [];
}

class_alias(EarlyUser::class, 'App\Models\User');

// A transport whose provider never answers.
final class EarlyBoomTransport extends AbstractTransport
{
    protected function doSend(SentMessage $message): void
    {
        throw new RuntimeException('provider timed out');
    }

    public function __toString(): string
    {
        return 'boom';
    }
}

function check(bool $ok, string $message): void
{
    if (! $ok) {
        throw new RuntimeException($message);
    }
    echo 'PASS '.$message."\n";
}

const MIGRATION = __DIR__.'/../database/migrations/early-access/0001_01_02_001000_create_early_access_requests_table.php';

// The app's own fields, as a trades app might ask them.
const FIELDS = [
    ['key' => 'company', 'label' => 'Company', 'type' => 'text', 'required' => true, 'max' => 160, 'order' => 1],
    ['key' => 'notes', 'label' => 'Anything we should know?', 'type' => 'textarea', 'max' => 2000, 'order' => 5],
    ['key' => 'crew_size', 'label' => 'Crew size', 'type' => 'select', 'required' => true, 'options' => ['Just me', '2 to 5', 'More than 20'], 'message' => 'Pick a crew size.', 'order' => 3],
    ['key' => 'trade', 'label' => 'Your trade', 'type' => 'text', 'required' => true, 'max' => 80, 'order' => 2],
    ['key' => 'phone', 'label' => 'Phone', 'type' => 'phone', 'order' => 4],
];

/** An app's own table, as one app shipped it (two migrations): company, trade and crew_size nullable, notify_id unique and nullable, wants_updates. */
function legacyTable(string $connection): void
{
    $schema = Schema::connection($connection);
    $schema->dropIfExists('early_access_requests');
    $schema->create('early_access_requests', function (Blueprint $t): void {
        $t->id();
        $t->string('name', 120);
        $t->string('company', 300)->nullable();
        $t->string('trade', 80);
        $t->string('crew_size', 20)->nullable();
        $t->string('email', 255)->nullable();
        $t->string('phone', 40)->nullable();
        $t->text('notes')->nullable();
        $t->timestamps();
        $t->index('created_at');
        $t->uuid('notify_id')->nullable()->unique();
        $t->boolean('wants_updates')->default(false);
    });
}

/** The legacy path on one connection: columns kept, values copied into answers, notify_id dropped only when all null. */
function legacyChecks(string $connection, string $label): void
{
    $previous = DB::getDefaultConnection();
    DB::setDefaultConnection($connection);
    try {
        legacyTable($connection);
        $db = DB::connection($connection);
        $db->table('early_access_requests')->insert([
            ['name' => 'Robin Vale', 'company' => 'Vale Decks', 'trade' => 'Decks', 'crew_size' => '2 to 5', 'email' => 'robin@example.test', 'phone' => '555 010 2000', 'notes' => 'Busy spring.', 'notify_id' => null, 'wants_updates' => false, 'created_at' => now(), 'updated_at' => now()],
            ['name' => 'Sam Lee', 'company' => str_repeat('Long Company ', 20), 'trade' => '', 'crew_size' => null, 'email' => 'sam@example.test', 'phone' => null, 'notes' => null, 'notify_id' => null, 'wants_updates' => false, 'created_at' => now(), 'updated_at' => now()],
        ]);
        (require MIGRATION)->up();
    (require dirname(__DIR__).'/database/migrations/early-access/2026_12_07_001001_add_last_contacted_at_to_early_access_requests.php')->up();
        $columns = Schema::connection($connection)->getColumnListing('early_access_requests');
        check(array_diff(['id', 'name', 'company', 'trade', 'crew_size', 'email', 'phone', 'notes', 'wants_updates', 'answers', 'source', 'verified', 'created_at', 'updated_at'], $columns) === [], $label.': the legacy table keeps every column and gains answers, source and verified');
        check(! in_array('notify_id', $columns, true), $label.': notify_id, null on every row, is dropped');
        $rows = $db->table('early_access_requests')->orderBy('id')->get();
        check(json_decode((string) $rows[0]->answers, true) === ['company' => 'Vale Decks', 'trade' => 'Decks', 'crew_size' => '2 to 5', 'phone' => '555 010 2000', 'notes' => 'Busy spring.'] && $rows[0]->company === 'Vale Decks', $label.': company, trade, crew_size, phone and notes are copied into answers and stay in their columns');
        check($rows[1]->company === str_repeat('Long Company ', 20), $label.': a legacy column wider than the kit would make keeps its width and its long value');
        check(collect(Schema::connection($connection)->getColumns('early_access_requests'))->firstWhere('name', 'trade')['nullable'] === true, $label.': a NOT NULL legacy column is made nullable');
        check(json_decode((string) $rows[1]->answers, true) === ['company' => trim(str_repeat('Long Company ', 20))] && (bool) $rows[1]->verified === false && (bool) $rows[1]->wants_updates === false, $label.': a row with nothing to move gets empty answers, verified false, wants_updates kept');
        // A new row, written the kit's way, fits the widened table.
        $db->table('early_access_requests')->insert(['name' => 'New', 'email' => 'new@example.test', 'answers' => '{}', 'wants_updates' => true, 'verified' => true, 'created_at' => now(), 'updated_at' => now()]);
        check($db->table('early_access_requests')->count() === 3, $label.': a new row without the legacy columns is accepted');
        (require MIGRATION)->up();
        check(json_decode((string) $db->table('early_access_requests')->where('id', $rows[0]->id)->value('answers'), true)['company'] === 'Vale Decks', $label.': running it again changes nothing');

        // A notify_id that holds a value is data: it stays.
        legacyTable($connection);
        $db->table('early_access_requests')->insert(['name' => 'Held', 'email' => 'held@example.test', 'trade' => 'Roofing', 'notify_id' => '0b6f5f0e-6a42-4b6e-9a43-111111111111', 'wants_updates' => true, 'created_at' => now(), 'updated_at' => now()]);
        (require MIGRATION)->up();
        check(Schema::connection($connection)->hasColumn('early_access_requests', 'notify_id') && $db->table('early_access_requests')->value('notify_id') === '0b6f5f0e-6a42-4b6e-9a43-111111111111' && (bool) $db->table('early_access_requests')->value('wants_updates') === true, $label.': a notify_id with a value is kept, as is wants_updates');

        Schema::connection($connection)->dropIfExists('early_access_requests');
        (require MIGRATION)->up();
        check(array_diff(['id', 'name', 'email', 'answers', 'wants_updates', 'source', 'verified', 'created_at', 'updated_at'], Schema::connection($connection)->getColumnListing('early_access_requests')) === [] && ! Schema::connection($connection)->hasColumn('early_access_requests', 'workspace_id'), $label.': a fresh install creates the table, with no workspace_id');
    } finally {
        DB::setDefaultConnection($previous);
    }
}

try {
    $base = sys_get_temp_dir().'/kit-early-access-'.bin2hex(random_bytes(4));
    register_shutdown_function(fn () => exec('rm -rf '.escapeshellarg($base)));
    mkdir($base.'/bootstrap/cache', 0777, true);
    mkdir($base.'/storage/framework/views', 0777, true);
    file_put_contents($base.'/composer.json', json_encode(['autoload' => ['psr-4' => ['App\\' => 'app/']]]));
    $app = new Application($base);
    $app->useStoragePath($base.'/storage');
    $app->singleton(Kernel::class, Illuminate\Foundation\Http\Kernel::class);
    $app->singleton(Illuminate\Contracts\Console\Kernel::class, Illuminate\Foundation\Console\Kernel::class);
    $app->singleton(ExceptionHandler::class, Handler::class);
    $app->instance('env', 'testing');
    $kitConfig = require dirname(__DIR__).'/config/kit.php';
    // The app's own block, as a published config/kit.php holds it: only what it changes, and a verify URL left null (an unset env).
    $earlyAccess = ['fields' => FIELDS, 'per_minute' => 1000, 'reply_to' => 'founder@example.test', 'site_key' => '0xSHARED', 'verify_url' => null, 'messages' => ['name.required' => 'Your name, please.']];
    $earlyAccess['mail']['signature'] = ['name' => 'Ada Founder', 'company' => 'Example Labs Inc.'];
    $connections = ['testing' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '', 'foreign_key_constraints' => false]];
    if (getenv('DB_CONNECTION') === 'pgsql') {
        $connections['pgsql'] = ['driver' => 'pgsql', 'host' => getenv('DB_HOST') ?: '127.0.0.1', 'port' => getenv('DB_PORT') ?: '5432', 'database' => getenv('DB_DATABASE') ?: 'kit_adopt_check',
            'username' => getenv('DB_USERNAME') ?: 'kit', 'password' => getenv('DB_PASSWORD') ?: 'kit', 'charset' => 'utf8', 'prefix' => '', 'schema' => 'public', 'sslmode' => 'prefer'];
    }
    $app->instance('config', $config = new Repository([
        'app' => ['name' => 'Example Product', 'url' => 'https://example.test', 'locale' => 'en', 'key' => 'base64:'.base64_encode(random_bytes(32)), 'cipher' => 'AES-256-CBC', 'debug' => false, 'env' => 'testing'],
        'auth' => ['defaults' => ['guard' => 'web'], 'guards' => ['web' => ['driver' => 'session', 'provider' => 'users']], 'providers' => ['users' => ['driver' => 'eloquent', 'model' => EarlyUser::class]]],
        'cache' => ['default' => 'array', 'stores' => ['array' => ['driver' => 'array']], 'prefix' => ''],
        'session' => ['driver' => 'array', 'lifetime' => 120, 'cookie' => 's', 'path' => '/', 'domain' => null, 'secure' => false, 'http_only' => true, 'same_site' => 'lax', 'partitioned' => false, 'lottery' => [0, 100], 'expire_on_close' => false, 'encrypt' => false],
        'view' => ['paths' => [], 'compiled' => $base.'/storage/framework/views'],
        'database' => ['default' => 'testing', 'connections' => $connections],
        'kit' => ['features' => ['core', 'workspaces', 'early-access'], 'models' => ['user' => EarlyUser::class], 'early_access' => $earlyAccess, 'tenancy' => $kitConfig['tenancy']],
        'mail' => ['default' => 'array', 'mailers' => ['array' => ['transport' => 'array'], 'boom' => ['transport' => 'boom']], 'from' => ['address' => 'hello@example.test', 'name' => 'Example Product'], 'markdown' => ['theme' => 'default', 'paths' => []]],
        'logging' => ['default' => 'test', 'channels' => ['test' => ['driver' => 'monolog', 'handler' => TestHandler::class]]],
    ]));
    $app->instance('request', Request::create('https://example.test'));
    Facade::clearResolvedInstances();
    Facade::setFacadeApplication($app);
    foreach ([
        EventServiceProvider::class, FilesystemServiceProvider::class, CacheServiceProvider::class, DatabaseServiceProvider::class, RoutingServiceProvider::class,
        AuthServiceProvider::class, SessionServiceProvider::class, ViewServiceProvider::class, TranslationServiceProvider::class, ValidationServiceProvider::class,
        EncryptionServiceProvider::class, CookieServiceProvider::class, BusServiceProvider::class, MailServiceProvider::class, NotificationServiceProvider::class,
        HashServiceProvider::class, PipelineServiceProvider::class, QueueServiceProvider::class, ModServiceProvider::class, PermissionServiceProvider::class, FeaturesServiceProvider::class, ConciergeServiceProvider::class,
    ] as $provider) {
        $app->register($provider);
    }
    $app->make(Kernel::class)->setMiddlewareGroups(['web' => [StartSession::class]]);
    $app->boot();
    $merged = $config->get('kit.early_access');
    check($merged['site_key'] === '0xSHARED' && $merged['verify_url'] === $kitConfig['early_access']['verify_url'] && $merged['messages']['name.required'] === 'Your name, please.' && $merged['messages']['token'] === $kitConfig['early_access']['messages']['token'] && $merged['mail']['subject'] === $kitConfig['early_access']['mail']['subject'] && $merged['mail']['signature']['name'] === 'Ada Founder' && $merged['fields'] === FIELDS, 'an app\'s own early_access block keeps its keys and takes the kit\'s for the rest, at every keyed level (a null verify_url too)');
    // The host's alias, as Laravel's own HTTP kernel gives it.
    $app['router']->aliasMiddleware('throttle', ThrottleRequests::class);
    app('mail.manager')->extend('boom', fn () => new EarlyBoomTransport);
    $logged = [];
    Event::listen(MessageLogged::class, function (MessageLogged $event) use (&$logged): void {
        $logged[] = [$event->level, $event->message];
    });

    Schema::create('users', function (Blueprint $t): void {
        $t->id();
        $t->string('name');
        $t->string('email')->unique();
        $t->timestamp('email_verified_at')->nullable();
        $t->timestamps();
    });
    foreach (glob(dirname(__DIR__).'/vendor/tey/concierge/database/migrations/*.php') as $file) {
        (require $file)->up();
    }
    (require dirname(__DIR__).'/database/migrations/workspaces/0001_01_02_000202_create_kit_operators_table.php')->up();
    (require MIGRATION)->up();
    $app['router']->getRoutes()->refreshNameLookups();
    // Una is listed in operators but never verified her email: a stale row, so she hears nothing.
    foreach (['Olive Operator' => 'olive@example.test', 'Omar Operator' => 'omar@example.test', 'Una Operator' => 'una@example.test', 'Nia Member' => 'nia@example.test'] as $name => $email) {
        $user = EarlyUser::create(['name' => $name, 'email' => $email, 'email_verified_at' => str_starts_with($name, 'Una') ? null : now()]);
        if (str_contains($name, 'Operator')) {
            DB::table('operators')->insert(['actor_id' => $user->id]);
        }
    }

    // ── Config shape and rules ───────────────────────────────────────────────────────────────────────────────
    check(in_array('early_access_requests', $kitConfig['tenancy']['rls']['except'], true), 'the shipped kit.tenancy.rls.except lists early_access_requests (no workspace_id)');
    check($kitConfig['early_access']['site_key'] === '0x4AAAAAAE8GJhB4mSxoxMpk' && $kitConfig['early_access']['verify_url'] === 'https://teylabs.com/api/turnstile/verify' && $kitConfig['early_access']['turnstile_action'] === 'notify-subscribe', 'the defaults: the shared widget\'s site key, the teylabs.com verify endpoint and the notify-subscribe action');
    check(array_column(EarlyAccessFields::extra(), 'key') === ['company', 'trade', 'crew_size', 'phone', 'notes'], 'the app\'s fields come in their order, not their listed order');
    $rules = EarlyAccessFields::rules();
    check(array_keys($rules) === ['name', 'email', 'website', 'token', 'wants_updates', 'source', 'company', 'trade', 'crew_size', 'phone', 'notes'], 'name, email, the trap, the token, the updates box and the page come first, then each configured field');
    check($rules['company'][0] === 'required' && $rules['notes'][0] === 'nullable' && in_array('max:80', $rules['trade'], true) && str_starts_with((string) end($rules['phone']), 'regex:'), 'required, optional, max and the phone pattern come from each field\'s config');
    check(array_column(EarlyAccessForm::props()['fields'], 'key') === ['name', 'email', 'company', 'trade', 'crew_size', 'phone', 'notes'] && EarlyAccessForm::props()['turnstileAction'] === 'notify-subscribe' && EarlyAccessForm::props()['siteKey'] === '0xSHARED', 'the form\'s props carry the same fields, the site key and the action');
    $view = EarlyAccessForm::view();
    check([...get_object_vars($view), 'fields' => array_map(fn ($field): array => get_object_vars($field), $view->fields)] === EarlyAccessForm::props() && $view->fields[2] instanceof \Tey\Kit\Features\EarlyAccess\EarlyAccessFieldData, 'view() is props() as typed data: the same values in the same order, each field an EarlyAccessFieldData');
    foreach ([[['key' => 'email'], 'reserved'], [['key' => 'x', 'type' => 'radio'], 'type'], [['key' => 'x', 'type' => 'select'], 'options'], [['key' => 'x'], ['key' => 'x']]] as $bad) {
        $config->set('kit.early_access.fields', isset($bad[0]['key']) && isset($bad[1]['key']) ? $bad : [$bad[0]]);
        $refused = false;
        try {
            EarlyAccessFields::extra();
        } catch (RuntimeException) {
            $refused = true;
        }
        check($refused, 'a malformed field is refused at once ('.json_encode($bad[0]).')');
    }
    $config->set('kit.early_access.fields', FIELDS);

    $verifier = new FakeTurnstileVerifier;
    $app->instance(TurnstileVerifier::class, $verifier);
    $sent = fn (): array => app('mail.manager')->mailer('array')->getSymfonyTransport()->messages()->all();
    $flush = function (): void {
        app('mail.manager')->mailer('array')->getSymfonyTransport()->flush();
    };
    $post = function (array $data, bool $json = true, string $ip = '203.0.113.9') use ($app): array {
        $request = Request::create('https://early.example.test/early-access', 'POST', $data, server: ['REMOTE_ADDR' => $ip] + ($json ? ['HTTP_ACCEPT' => 'application/json'] : []));
        $request->setLaravelSession($app['session']->driver());
        $app->instance('request', $request);
        try {
            $response = $app['router']->dispatch($request);
        } catch (Throwable $error) {
            $response = $app->make(ExceptionHandler::class)->render($request, $error);
        }

        return [$response->getStatusCode(), json_decode((string) $response->getContent(), true), $response->headers->get('Location')];
    };
    $good = ['name' => 'Robin Vale', 'email' => ' Robin@Example.TEST ', 'company' => 'Vale Decks', 'trade' => 'Decks', 'crew_size' => '2 to 5', 'phone' => '(555) 010-2000', 'notes' => '', 'token' => 'tok', 'source' => '/pricing'];

    [$status, $body] = $post(['name' => 'Robin', 'email' => 'robin@example.test', 'token' => 'tok', 'crew_size' => 'Huge', 'phone' => 'call me']);
    check($status === 422 && isset($body['errors']['company'], $body['errors']['trade']) && ! isset($body['errors']['notes']), 'a required field left out is refused; an optional one is not');
    check(($body['errors']['crew_size'][0] ?? null) === 'Pick a crew size.' && ($body['errors']['phone'][0] ?? null) === 'That doesn\'t look like a phone number.' && ($body['errors']['company'][0] ?? null) === 'This one is needed.', 'a field\'s own message, then the configured defaults');
    [, $body] = $post(['name' => 'Robin', 'token' => 'tok']);
    check(($body['errors']['email'][0] ?? null) === 'Give us an email so we can reach you.', 'email is always required');
    $config->set('kit.early_access.fields', [FIELDS[0]]);
    [$status, $body] = $post(['name' => 'Robin', 'email' => 'robin@example.test', 'token' => 'tok', 'company' => 'Vale']);
    check($status === 302 && $verifier->calls !== [], 'with trade and crew size gone from config, they are no longer asked');
    $config->set('kit.early_access.fields', FIELDS);
    EarlyAccessRequest::query()->delete();
    $verifier->calls = [];
    $flush();
    [$status, $body] = $post([...$good, 'source' => '//evil.test/x']);
    check($status === 422 && isset($body['errors']['source']), 'the page must be a path on this site, never another address');
    check(EarlyAccessForm::action() === '/early-access', 'the form posts to the named route');
    $routes = $app['router']->getRoutes();
    $app['router']->setRoutes(new RouteCollection);
    $app['router']->prefix('public')->name('site.')->group(dirname(__DIR__).'/src/Features/EarlyAccess/routes/early-access.php');
    $app['router']->getRoutes()->refreshNameLookups();
    $app['url']->setRoutes($app['router']->getRoutes());
    $config->set('kit.routes.early-access.name', 'site.');
    check(EarlyAccessForm::action() === '/public/early-access', 'under a kit.routes prefix and name prefix, the form posts where the route is');
    $config->set('kit.routes.early-access.name', '');
    $app['router']->setRoutes($routes);
    $app['url']->setRoutes($routes);
    check(in_array('throttle:1000,1', $app['router']->getRoutes()->getByName('kit.early-access.store')->gatherMiddleware(), true), 'the POST route is rate limited from kit.early_access.per_minute');

    // ── The bot trap ──────────────────────────────────────────────────────────────────────────────────────────
    $app['session']->driver()->forget(EarlyAccessForm::SENT);
    [$status] = $post([...$good, 'website' => 'https://spam.test'], false);
    check($status === 302 && $app['session']->driver()->get(EarlyAccessForm::SENT) === true, 'a filled trap gets the same redirect and thanks');
    check(EarlyAccessRequest::query()->count() === 0 && $sent() === [] && $verifier->calls === [], 'and nothing is kept, sent or verified');
    $app['session']->driver()->forget(EarlyAccessForm::SENT);
    [$status] = $post(['website' => 'https://spam.test', 'name' => 'x'], false);
    check($status === 302 && $app['session']->driver()->get(EarlyAccessForm::SENT) === true && EarlyAccessRequest::query()->count() === 0 && $verifier->calls === [], 'a filled trap with no token or email gets the same thanks too, before any rule');

    // ── A thanks page (kit.early_access.thanks_url) ───────────────────────────────────────────────────────────
    $config->set('kit.early_access.thanks_url', '/early-access/thanks');
    $app['session']->driver()->forget([EarlyAccessForm::SENT, EarlyAccessForm::UPDATES]);
    $thanks = EarlyAccessForm::thanks();
    check($thanks['sent'] === false && $thanks['updates'] === false && $thanks['heading'] === $kitConfig['early_access']['thanks']['heading'], 'reached directly, the thanks page reads the wording with nothing sent');
    [$status, , $location] = $post([...$good, 'website' => 'https://spam.test', 'wants_updates' => '1'], false);
    $thanks = EarlyAccessForm::thanks();
    check($status === 302 && $location === 'https://early.example.test/early-access/thanks' && $thanks['sent'] === true && $thanks['updates'] === true && EarlyAccessRequest::query()->count() === 0, 'a bot that ticked updates is thanked on the page with updates true, as a person would be');
    $app['session']->driver()->forget([EarlyAccessForm::SENT, EarlyAccessForm::UPDATES]);
    $config->set('kit.early_access.thanks_url', null);

    // ── Stored answers, the operator notice and the thank-you ─────────────────────────────────────────────────
    [$status] = $post($good, false);
    $row = EarlyAccessRequest::query()->sole();
    check($status === 302 && $row->email === 'robin@example.test' && $row->name === 'Robin Vale', 'the request is kept, its email lowercased and trimmed');
    check($row->answers === ['company' => 'Vale Decks', 'trade' => 'Decks', 'crew_size' => '2 to 5', 'phone' => '(555) 010-2000'] && $row->source === '/pricing' && $row->verified === true && $row->wants_updates === false, 'its answers (empty ones left out), its page and verified=true are stored');
    $messages = $sent();
    $to = fn ($message): string => $message->getOriginalMessage()->getTo()[0]->getAddress();
    $notices = array_values(array_filter($messages, fn ($m): bool => str_starts_with((string) $m->getOriginalMessage()->getSubject(), 'Early access:')));
    check(count($messages) === 3 && array_map($to, $notices) === ['olive@example.test', 'omar@example.test'], 'each effective operator gets one notice of their own; the unverified operator and the member none');
    $notice = (string) $notices[0]->getOriginalMessage()->getHtmlBody();
    foreach (['Robin Vale', 'robin@example.test', 'Vale Decks', 'Your trade', 'Decks', 'Crew size', '2 to 5', '(555) 010-2000', 'Anything we should know?', 'Not given', '/pricing', 'Didn'] as $needle) {
        check(str_contains(html_entity_decode($notice), $needle), 'the notice lists '.$needle);
    }
    $thanks = array_values(array_filter($messages, fn ($m): bool => $to($m) === 'robin@example.test'))[0]->getOriginalMessage();
    $thanksText = html_entity_decode((string) $thanks->getHtmlBody());
    check($thanks->getSubject() === 'Thanks for asking about Example Product' && str_contains($thanksText, 'Hi Robin,') && str_contains($thanksText, 'Thanks for requesting early access to Example Product.'), 'the thank-you greets them by first name and opens "Thanks for requesting early access"');
    check(str_contains($thanksText, 'Ada Founder') && str_contains($thanksText, 'Example Labs Inc.') && $thanks->getReplyTo()[0]->getAddress() === 'founder@example.test' && $thanks->getReplyTo()[0]->getName() === 'Ada Founder' && count($thanks->getReplyTo()) === 1, 'its signature is configured and replies reach kit.early_access.reply_to alone');
    check(preg_match('/\b(20\d\d|January|February|March|April|May|June|July|August|September|October|November|December|within \d|days?\b|weeks?\b)/', preg_replace('/©[^\n<]*/u', '', strip_tags($thanksText))) === 0, 'it promises no date (the footer\'s copyright year aside)');
    $config->set('kit.early_access.reply_to', null);
    $config->set('kit.early_access.mail.signature.name', null);
    $flush();
    $post([...$good, 'email' => 'second@example.test'], false);
    $thanks = array_values(array_filter($sent(), fn ($m): bool => $to($m) === 'second@example.test'))[0]->getOriginalMessage();
    check($thanks->getReplyTo()[0]->getAddress() === 'hello@example.test' && str_contains(html_entity_decode((string) $thanks->getHtmlBody()), 'Example Product'), 'with no reply_to or signature name, mail.from answers and signs');
    $config->set('kit.early_access.reply_to', 'founder@example.test');

    // ── A failed mail keeps the request ───────────────────────────────────────────────────────────────────────
    EarlyAccessRequest::query()->delete();
    $config->set('mail.default', 'boom');
    [$status] = $post($good, false);
    check($status === 302 && EarlyAccessRequest::query()->count() === 1 && $app['session']->driver()->get(EarlyAccessForm::SENT) === true, 'with every mail failing, the request is kept and the guest thanked');
    check(count(array_filter($logged, fn ($l): bool => str_contains($l[1], 'provider timed out'))) === 3, 'each failed send (two notices, one thank-you) is reported');
    $config->set('mail.default', 'array');

    // ── Each verify reason ────────────────────────────────────────────────────────────────────────────────────
    foreach (['invalid_token', 'hostname_mismatch'] as $reason) {
        EarlyAccessRequest::query()->delete();
        $flush();
        $verifier->verdict = new Verdict(false, $reason);
        [$status] = $post($good, false);
        check($status === 302 && $app['session']->driver()->get(EarlyAccessForm::SENT) === true && EarlyAccessRequest::query()->count() === 0 && $sent() === [], $reason.': refused like a bot (the same thanks, nothing kept or sent)');
    }
    EarlyAccessRequest::query()->delete();
    $verifier->verdict = new Verdict(false, 'rate_limited');
    [$status, $body] = $post($good);
    check($status === 422 && ($body['errors']['form'][0] ?? null) === 'Too many requests just now. Try again in a minute.' && EarlyAccessRequest::query()->count() === 0 && $sent() === [], 'rate_limited: a "try again in a minute" error on the form, nothing kept');
    foreach (['unavailable', 'unreachable', 'unknown_hostname'] as $reason) {
        EarlyAccessRequest::query()->delete();
        $flush();
        $logged = [];
        $verifier->verdict = new Verdict(false, $reason);
        [$status] = $post($good, false);
        check($status === 302 && EarlyAccessRequest::query()->sole()->verified === false && count($sent()) === 3, $reason.': kept with verified=false, and everyone is still told');
        $warned = array_filter($logged, fn ($l): bool => $l[0] === 'warning' && str_contains($l[1], 'early.example.test is not in teylabs.com\'s notify forms'));
        check($reason === 'unknown_hostname' ? count($warned) === 1 : $warned === [], $reason.($reason === 'unknown_hostname' ? ': a warning names the hostname' : ': no hostname warning'));
    }
    $verifier->verdict = new Verdict(true);

    // ── What the verifier is asked, and the subscribe flag ────────────────────────────────────────────────────
    $verifier->calls = [];
    $post($good, false);
    $post([...$good, 'wants_updates' => '1'], false);
    check($verifier->calls[0]['subscribe'] === null && $verifier->calls[1]['subscribe'] === ['email' => 'robin@example.test', 'name' => 'Robin Vale'], 'subscribe is passed only when the box is ticked');
    check($verifier->calls[0]['hostname'] === 'early.example.test' && $verifier->calls[0]['remote_ip'] === '203.0.113.9' && $verifier->calls[0]['token'] === 'tok', 'with the token, the request\'s hostname and the visitor\'s IP');
    check(EarlyAccessRequest::query()->latest('id')->first()->wants_updates === true, 'and wants_updates is stored');

    $http = new HttpTurnstileVerifier;
    $bodies = [];
    $answer = null;
    Http::fake(function (ClientRequest $request) use (&$bodies, &$answer) {
        $bodies[] = [$request->method(), $request->url(), $request->data()];

        return $answer instanceof Closure ? $answer($request) : $answer;
    });
    $answer = Http::response(['ok' => true]);
    $verdict = $http->verify('tok', 'early.example.test', '203.0.113.9', null);
    check($verdict->ok && $bodies[0][0] === 'POST' && $bodies[0][1] === 'https://teylabs.com/api/turnstile/verify', 'the HTTP verifier POSTs to kit.early_access.verify_url');
    check($bodies[0][2] === ['token' => 'tok', 'hostname' => 'early.example.test', 'remote_ip' => '203.0.113.9'], 'the payload: token, hostname and remote_ip; no subscribe when unticked, and no action (teylabs.com reads it from Cloudflare\'s result)');
    $http->verify('tok', 'early.example.test', null, ['email' => 'robin@example.test', 'name' => 'Robin Vale']);
    check($bodies[1][2] === ['token' => 'tok', 'hostname' => 'early.example.test', 'subscribe' => ['email' => 'robin@example.test', 'name' => 'Robin Vale']], 'ticked: subscribe carries the email and name');
    $http->verify('tok', 'https://Early.Example.TEST:8443/x', null, null);
    check($bodies[2][2]['hostname'] === 'early.example.test' && HttpTurnstileVerifier::bare('early.example.test.') === 'early.example.test', 'the hostname is sent bare: no scheme, port, path or trailing dot');
    foreach ([[['ok' => false, 'reason' => 'invalid_token'], 422, 'invalid_token'], [['ok' => false, 'reason' => 'hostname_mismatch'], 422, 'hostname_mismatch'], [['ok' => false, 'reason' => 'unknown_hostname'], 422, 'unknown_hostname'],
        [['ok' => false, 'reason' => 'rate_limited'], 429, 'rate_limited'], [['ok' => false, 'reason' => 'unavailable'], 503, 'unavailable'], [['ok' => false, 'reason' => 'invalid_token'], 200, 'invalid_token'], [['ok' => true], 200, null], ['<html>Bad gateway</html>', 502, 'unreachable']] as [$json, $code, $reason]) {
        $answer = Http::response($json, $code);
        $verdict = $http->verify('tok', 'h.test', null, null);
        check($verdict->ok === ($reason === null) && $verdict->reason === $reason, 'HTTP '.$code.' '.(is_array($json) ? json_encode($json) : 'HTML').' reads as '.($reason ?? 'ok').' (the reason from the JSON, whatever the status)');
    }
    $logged = [];
    $answer = Http::response(['message' => 'The hostname field format is invalid.', 'errors' => ['hostname' => ['The hostname field format is invalid.']]], 422);
    $verdict = $http->verify('tok', 'h.test', null, null);
    check($verdict->reason === 'unreachable' && $verdict->unverified() && count(array_filter($logged, fn ($l): bool => $l[0] === 'error' && str_contains($l[1], 'refused the kit\'s request as malformed'))) === 1, 'a 422 with no ok (Laravel validation JSON, the kit\'s own bug) is reported and kept unverified');
    $logged = [];
    $sentBefore = count($bodies);
    $answer = Http::response(['message' => 'The token field is required.', 'errors' => ['token' => ['The token field is required.']]], 422);
    $verdict = $http->verify('', 'h.test', null, null);
    check($verdict->reason === 'missing' && $verdict->unverified() && count($bodies) === $sentBefore && $logged === [], 'a blank token (a widget that never solved) is missing: nothing sent, nothing reported, kept unverified');
    $answer = Http::failedConnection('could not resolve teylabs.com');
    check($http->verify('tok', 'h.test', null, null)->reason === 'unreachable', 'a connection failure reads as unreachable');
    check((new Verdict(false, 'invalid_token'))->refused() && (new Verdict(false, 'rate_limited'))->rateLimited() && (new Verdict(false, 'unknown_hostname'))->unverified() && ! (new Verdict(true))->unverified(), 'the verdict maps each reason');

    // ── The hostname command, against a faked Cloudflare ──────────────────────────────────────────────────────
    $widget = ['sitekey' => '0xSHARED', 'secret' => 'never-sent', 'created_on' => '2026-01-01T00:00:00Z', 'modified_on' => '2026-01-02T00:00:00Z', 'deployed_via' => 'dashboard', 'last_modified_via' => 'dashboard',
        'name' => 'Notify', 'mode' => 'managed', 'region' => 'world', 'bot_fight_mode' => false, 'clearance_level' => 'no_clearance', 'ephemeral_id' => false, 'offlabel' => false, 'domains' => ['teylabs.com', 'one.example.test'], 'future_field' => 'kept'];
    $calls = [];
    Http::swap(new Factory);
    Http::fake(function (ClientRequest $request) use (&$calls, &$widget) {
        $calls[] = [$request->method(), $request->url(), $request->data(), $request->header('Authorization')[0] ?? null];

        return $request->method() === 'GET' ? Http::response(['success' => true, 'result' => $widget]) : Http::response(['success' => true, 'result' => $request->data()]);
    });
    $run = function (array $arguments) use ($app): array {
        $command = new HostnameCommand;
        $command->setLaravel($app);
        $output = new BufferedOutput;
        $code = $command->run(new ArrayInput($arguments), $output);

        return [$code, $output->fetch()];
    };
    putenv('CLOUDFLARE_API_TOKEN');
    putenv('CLOUDFLARE_ACCOUNT_ID');
    [$code, $out] = $run(['hostname' => 'early.example.test']);
    check($code === 1 && str_contains($out, 'CLOUDFLARE_API_TOKEN') && $calls === [], 'without the Cloudflare env the command refuses and calls nothing');
    putenv('CLOUDFLARE_API_TOKEN=cf-token');
    putenv('CLOUDFLARE_ACCOUNT_ID=acct123');
    [$code, $out] = $run(['hostname' => 'Early.Example.Test']);
    check($code === 0 && count($calls) === 2 && $calls[0][0] === 'GET' && $calls[1][0] === 'PUT' && $calls[1][1] === 'https://api.cloudflare.com/client/v4/accounts/acct123/challenges/widgets/0xSHARED' && $calls[1][3] === 'Bearer cf-token', 'it reads the widget, then PUTs it back to the account\'s widget with the token');
    $expected = $widget;
    foreach (HostnameCommand::READ_ONLY as $key) {
        unset($expected[$key]);
    }
    $expected['domains'] = ['teylabs.com', 'one.example.test', 'early.example.test'];
    check($calls[1][2] == $expected, 'the PUT sends back every field the GET returned (an unknown one too), less sitekey, secret, created_on, modified_on, deployed_via and last_modified_via, with the hostname merged into domains');
    $calls = [];
    $widget['domains'][] = 'early.example.test';
    [$code, $out] = $run(['hostname' => 'early.example.test']);
    check($code === 0 && count($calls) === 1 && str_contains($out, 'already'), 'a hostname already there changes nothing');
    $calls = [];
    $widget['domains'] = array_map(fn (int $i): string => 'h'.$i.'.example.test', range(1, 10));
    [$code, $out] = $run(['hostname' => 'early.example.test']);
    check($code === 1 && count($calls) === 1 && str_contains($out, '10'), 'a widget at Cloudflare\'s ten hostnames is refused, not overwritten');
    [$code] = $run(['hostname' => 'not a host']);
    check($code === 1, 'a value that is not a hostname is refused');
    putenv('CLOUDFLARE_API_TOKEN');
    putenv('CLOUDFLARE_ACCOUNT_ID');

    // ── The migration's legacy path ───────────────────────────────────────────────────────────────────────────
    legacyChecks('testing', 'SQLite');
    if (isset($connections['pgsql'])) {
        legacyChecks('pgsql', 'PostgreSQL');
    } else {
        echo "NOTE PostgreSQL not checked here: set DB_CONNECTION=pgsql and DB_* to run the migration's paths on it\n";
    }
    // Retention: off by default; on, an email past its months since the last contact goes unless it has an account; a recorded contact resets it.
    (require dirname(__DIR__).'/database/migrations/early-access/2026_12_07_001001_add_last_contacted_at_to_early_access_requests.php')->up();
    PruneRow::query()->delete();
    $prune = function (array $arguments) use ($app): array {
        $command = new PruneCommand;
        $command->setLaravel($app);
        $output = new BufferedOutput;

        return [$command->run(new ArrayInput($arguments), $output), $output->fetch()];
    };
    $row = function (string $email, string $ago): PruneRow { $r = new PruneRow; $r->forceFill(['name' => 'X', 'email' => $email, 'answers' => [], 'created_at' => now()->modify("-{$ago}"), 'last_contacted_at' => $email === 'fresh@example.test' ? null : now()->modify("-{$ago}")])->save(); return $r; };
    $old = $row('gone@example.test', '13 months');
    $row('back@example.test', '13 months');
    $row('back@example.test', '2 months');
    $row('olive@example.test', '20 months');
    $contacted = $row('called@example.test', '13 months');
    $row('fresh@example.test', '11 months'); // no last_contacted_at: counted from created_at
    $row('Olive@Example.test', '20 months'); // a legacy mixed-case row of an account holder
    DB::table('early_access_requests')->insert(['name' => 'Y', 'email' => null, 'last_contacted_at' => now()]); // a null email never blocks the rest
    DB::table('early_access_requests')->insert(['name' => 'Z', 'email' => 'undated@example.test']); // no date: kept
    config(['kit.early_access.retention_months' => null]);
    [$code, $out] = $prune([]);
    check($code === 0 && PruneRow::query()->count() === 9 && str_contains($out, 'off'), 'retention off by default: nothing deleted');
    check(PruneCommand::months() === null, 'no schedule without retention_months');
    config(['kit.early_access.retention_months' => 12]);
    $contacted->recordContact();
    [, $out] = $prune(['--dry-run' => true]);
    check(str_contains($out, '1 early-access') && PruneRow::query()->count() === 9, 'the dry run counts one and deletes nothing ('.trim($out).')');
    [$code] = $prune([]);
    $left = PruneRow::query()->orderBy('id')->pluck('email')->map(fn ($e) => $e ?? 'null')->all();
    check($code === 0 && $left === ['back@example.test', 'back@example.test', 'olive@example.test', 'called@example.test', 'fresh@example.test', 'Olive@Example.test', 'null', 'undated@example.test'], 'only the old email with no account and no recent contact goes; an email\'s rows go together ('.implode(',', $left).')');
    $schedule = new Illuminate\Console\Scheduling\Schedule;
    PruneCommand::schedule($schedule);
    check(count($schedule->events()) === 1 && str_contains($schedule->events()[0]->command, 'kit:early-access:prune'), 'with retention set the prune is scheduled daily');

    echo "early-access: all checks passed\n";
} catch (Throwable $exception) {
    fwrite(STDERR, 'FAIL '.$exception->getMessage()."\n".$exception->getTraceAsString()."\n");
    exit(1);
}
