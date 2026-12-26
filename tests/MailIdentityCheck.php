<?php

// Workspace mail identity over HTTP, on SQLite memory with synthetic users and a fake SendingDomains: no provider is called, and mail goes only to the array transport.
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
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Request;
use Illuminate\Mail\MailServiceProvider;
use Illuminate\Notifications\Notification as BaseNotification;
use Illuminate\Notifications\NotificationServiceProvider;
use Illuminate\Pipeline\PipelineServiceProvider;
use Illuminate\Queue\QueueServiceProvider;
use Illuminate\Routing\RoutingServiceProvider;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Session\SessionServiceProvider;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Tey\Kit\Mail\MailSuppressed;
use Tey\Kit\Mail\MailSuppressions;
use Tey\Kit\Mail\MailUnsuppressed;
use Symfony\Component\Mime\Email;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Support\Facades\Facade;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Illuminate\Translation\TranslationServiceProvider;
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\ValidationServiceProvider;
use Illuminate\View\ViewServiceProvider;
use Laravel\Pennant\Feature;
use Laravel\Pennant\PennantServiceProvider;
use Monolog\Handler\NullHandler;
use Psr\Log\AbstractLogger;
use Spatie\LaravelData\LaravelDataServiceProvider;
use Spatie\LaravelSettings\LaravelSettingsServiceProvider;
use Spatie\Multitenancy\MultitenancyServiceProvider;
use Spatie\Permission\PermissionServiceProvider;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\Console\Output\NullOutput;
use Tey\Concierge\Actions\SyncRoleDefinitions;
use Tey\Concierge\Concierge;
use Tey\Concierge\ConciergeServiceProvider;
use Tey\Concierge\Contracts\Member;
use Tey\Concierge\Enums\MembershipStatus;
use Tey\Concierge\Support\ConciergeModels;
use Tey\Kit\Features\Access\Console\SyncPermissionsCommand;
use Tey\Kit\Features\Core\Http\OperationForm;
use Tey\Kit\Features\Core\Principal;
use Tey\Kit\Features\Core\Registry;
use Tey\Kit\Features\FeaturesServiceProvider;
use Tey\Kit\Features\SessionUi\SettingsSections;
use Tey\Kit\Features\Settings\Console\RecheckMailDomainsCommand;
use Tey\Kit\Features\Settings\Mail\DnsLookup;
use Tey\Kit\Features\Settings\Mail\FindsSendingDomains;
use Tey\Kit\Features\Settings\Mail\MailDomainUnavailable;
use Tey\Kit\Features\Settings\Mail\ResendSendingDomains;
use Tey\Kit\Features\Settings\Mail\SendingDomainLookup;
use Tey\Kit\Features\Settings\Mail\SendingDomains;
use Tey\Kit\Features\Settings\Mail\SendingDomainVerified;
use Tey\Kit\Features\Settings\Mail\WorkspaceMailIdentity;
use Tey\Kit\Features\Workspaces\Concerns\HasWorkspaces;
use Tey\Kit\Features\Workspaces\AdoptableTables;
use Tey\Kit\Features\Workspaces\Models\Workspace;
use Tey\Kit\Brand;
use Tey\Kit\Mail\FluentMailMessage;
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
    use HasWorkspaces;

    protected $table = 'users';

    protected $guarded = [];
}

// The kit's concierge defaults name the host's App\Models\User.
class_alias(HttpUser::class, 'App\Models\User');

try {
    $base = sys_get_temp_dir().'/kit-permissions-http-'.bin2hex(random_bytes(4));
    register_shutdown_function(fn () => exec('rm -rf '.escapeshellarg($base)));
    mkdir($base.'/bootstrap/cache', 0777, true);
    mkdir($base.'/storage/framework/views', 0777, true);
    // Mail rendering's Blade components ask for the app namespace.
    file_put_contents($base.'/composer.json', '{"autoload":{"psr-4":{"App\\\\":"app/"}}}');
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
        'kit' => ['app_id' => null, 'features' => ['core', 'workspaces', 'access', 'settings'], 'models' => ['user' => HttpUser::class], 'capabilities' => ['workspace.settings' => true]],
        'mail' => ['default' => 'array', 'mailers' => ['array' => ['transport' => 'array']], 'from' => ['address' => 'platform@kit.test', 'name' => 'Kit'], 'reply_to' => ['address' => 'support@kit.test', 'name' => 'Kit support']],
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
        BusServiceProvider::class, HashServiceProvider::class, PipelineServiceProvider::class, QueueServiceProvider::class, MailServiceProvider::class, NotificationServiceProvider::class,
        ModServiceProvider::class, PermissionServiceProvider::class, MultitenancyServiceProvider::class, LaravelSettingsServiceProvider::class, LaravelDataServiceProvider::class,
        PennantServiceProvider::class, FeaturesServiceProvider::class, ConciergeServiceProvider::class,
    ] as $provider) {
        $app->register($provider);
    }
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

    // The provider is a fake that records its calls: no check reaches Resend.
    $fake = new class implements FindsSendingDomains, SendingDomains
    {
        public array $calls = [];

        public string $next = 'pending';

        public bool $down = false;

        public ?string $reason = null;

        public ?string $checkReason = null;

        public function create(string $domain): array
        {
            $this->calls[] = ['create', $domain];
            if ($this->down) {
                throw $this->reason === null ? new RuntimeException('mail_domain_unavailable') : new MailDomainUnavailable($this->reason);
            }

            return ['id' => 'dom_1', 'status' => 'pending', 'records' => [['type' => 'TXT', 'name' => 'resend._domainkey.'.$domain, 'value' => 'p=KEY', 'priority' => null, 'status' => 'pending'], ['type' => 'MX', 'name' => $domain, 'value' => 'feedback-smtp.example.test', 'priority' => 10, 'status' => 'pending']]];
        }

        public function check(string $id): array
        {
            $this->calls[] = ['check', $id];
            if ($this->checkReason !== null) {
                throw new MailDomainUnavailable($this->checkReason);
            }

            return ['id' => $id, 'status' => $this->next, 'records' => []];
        }

        public ?string $findReason = null;

        public function find(string $id): array
        {
            $this->calls[] = ['find', $id];
            if ($this->findReason !== null) {
                throw new MailDomainUnavailable($this->findReason);
            }

            return ['id' => $id, 'status' => $this->next, 'records' => [['type' => 'TXT', 'name' => 'resend._domainkey', 'value' => 'p=KEY', 'priority' => null, 'status' => $this->next]]];
        }
    };
    $app->instance(SendingDomains::class, $fake);
    // DNS is a fake too: acme.example is a zone on Namecheap's nameservers, send.acme.example has none of its own, and there is no DMARC yet.
    $dns = new class implements DnsLookup
    {
        public array $txt = [];

        public function nameservers(string $domain): array
        {
            return $domain === 'acme.example' ? ['dns1.registrar-servers.com'] : [];
        }

        public function txt(string $name): array
        {
            return $this->txt[$name] ?? [];
        }
    };
    $app->instance(DnsLookup::class, $dns);
    $sync->run(new ArrayInput([]), new NullOutput);
    $other = Workspace::create(['name' => 'Beta', 'slug' => 'beta']);
    $other->execute(function () use ($registry, $other): void {
        foreach ($registry->provisioners() as $provision) {
            $provision($other);
        }
    });

    $call = function (string $who, string $method, string $path, array $input = [], bool $inertia = false) use ($app, $people): array {
        Auth::guard('web')->setUser($people[$who]);
        $server = $inertia ? ['HTTP_X_INERTIA' => 'true', 'HTTP_ACCEPT' => 'text/html, application/xhtml+xml', 'HTTP_REFERER' => 'https://kit.test/@acme/settings/email'] : ['HTTP_ACCEPT' => 'application/json'];
        $request = Request::create('https://kit.test/@acme/settings/email'.$path, $method, $input, server: $server);
        $request->setUserResolver(fn () => $people[$who]);
        $app->instance('request', $request);
        try {
            $response = $app['router']->dispatch($request);
        } catch (Throwable $error) {
            $response = $app->make(ExceptionHandler::class)->render($request, $error);
        }
        Feature::flushCache();

        return [$response->getStatusCode(), json_decode((string) $response->getContent(), true), $response];
    };
    // The identity a mail built in a workspace gets, via the one resolver every FluentMailMessage uses.
    $mail = function (Workspace $in, ?object $sender = null): array {
        return $in->execute(function () use ($sender): array {
            $message = new FluentMailMessage;
            if ($sender) {
                $message->sentBy($sender);
            }

            return ['from' => $message->from, 'reply_to' => $message->replyTo];
        });
    };

    // Defaults, with no row: the workspace's name, the platform address, replies to the sending member (or the platform's reply-to without one).
    $plain = (new FluentMailMessage)->from;
    httpCheck($plain === [] || $plain === null, 'outside a workspace a mail keeps the platform identity (nothing set on the message)');
    $m = $mail($workspace);
    httpCheck($m['from'] === ['platform@kit.test', 'Acme'] && $m['reply_to'] === [['support@kit.test', 'Kit support']], 'by default a workspace mail is from the workspace name at the platform address, replying to the platform');
    $m = $mail($workspace, $people['member']);
    httpCheck($m['reply_to'] === [['member@example.test', 'Member']], 'by default replies go to the member who sent it');
    $mode = fn (Workspace $in): array => $in->execute(fn (): array => array_intersect_key(WorkspaceMailIdentity::resolve() ?? [], ['mode' => 1, 'from' => 1]));
    httpCheck($mode($workspace) === ['mode' => 'platform', 'from' => ['address' => 'platform@kit.test', 'name' => 'Acme']], 'resolve() says it chose the platform address');
    $config->set('kit.mail_identity.shared_domain', 'Mail.Kit.Test');
    httpCheck($mode($workspace) === ['mode' => 'shared', 'from' => ['address' => 'acme@mail.kit.test', 'name' => 'Acme']] && $mail($other)['from'] === ['beta@mail.kit.test', 'Beta'], 'with a shared domain each workspace sends from <slug>@<shared domain>, mode shared');
    [, $body] = $call('member', 'GET', '');
    httpCheck($body['effective_from'] === 'acme@mail.kit.test', 'Settings › Email shows the shared address as the effective From ('.$body['effective_from'].')');

    // The shared address stays once mail went from it: a real send through the mailer (array transport), then a slug change.
    $send = function (Workspace $in, ?string $from = null): void {
        $in->execute(fn () => Notification::route('mail', 'client@example.test')->notifyNow(new class($from) extends BaseNotification
        {
            public function __construct(private ?string $from) {}

            public function via(object $notifiable): array
            {
                return ['mail'];
            }

            public function toMail(object $notifiable): FluentMailMessage
            {
                $mail = (new FluentMailMessage)->subject('Your visit')->paragraph('See you Tuesday.');

                return $this->from === null ? $mail : $mail->from($this->from);
            }
        }));
    };
    $sent = fn (): array => array_map(fn ($m): string => $m->getOriginalMessage()->getFrom()[0]->getAddress(), iterator_to_array($app['mailer']->getSymfonyTransport()->messages()));
    $shared = fn (Workspace $in): ?string => DB::table('workspace_mail_identities')->where('workspace_id', $in->getKey())->value('shared_local');
    $workspace->execute(fn () => (string) (new FluentMailMessage)->subject('Preview')->paragraph('Only rendered.')->render());
    $send($other, 'noreply@mail.kit.test');
    httpCheck(DB::table('workspace_mail_identities')->count() === 0, 'building or rendering a mail, or one sent from another address on the shared domain, keeps nothing');
    $send($workspace);
    httpCheck($sent() === ['noreply@mail.kit.test', 'acme@mail.kit.test'] && $shared($workspace) === 'acme' && $shared($other) === null, 'a mail sent from <slug>@<shared domain> keeps its local part, for that workspace only');
    $workspace->forceFill(['slug' => 'acme-dental'])->save();
    $other->forceFill(['slug' => 'beta-dental'])->save();
    httpCheck($mode($workspace)['from']['address'] === 'acme@mail.kit.test' && $mail($other)['from'] === ['beta-dental@mail.kit.test', 'Beta'], 'after a slug change a workspace that sent keeps its address; one that never sent follows its slug');
    // The mail has gone before the write: a failing write is reported, never thrown, so the send is not retried.
    DB::statement("CREATE TRIGGER refuse_write BEFORE INSERT ON workspace_mail_identities BEGIN SELECT RAISE(ABORT, 'write refused'); END");
    $failed = null;
    try {
        $send($other);
    } catch (Throwable $error) {
        $failed = $error;
    }
    DB::statement('DROP TRIGGER refuse_write');
    $all = $sent();
    httpCheck($failed === null && end($all) === 'beta-dental@mail.kit.test' && $shared($other) === null, 'a send whose write fails still succeeds, keeping nothing');
    $send($workspace);
    $all = $sent();
    httpCheck(end($all) === 'acme@mail.kit.test' && $shared($workspace) === 'acme', 'the next mail goes from the kept address');
    // A kept local part is reserved: Acme kept acme and renamed to acme-dental; Beta takes the slug acme and must not send as Acme.
    $other->forceFill(['slug' => 'acme'])->save();
    httpCheck($mail($other)['from'] === ['platform@kit.test', 'Beta'] && $mode($other)['mode'] === 'platform', 'a workspace whose slug spells another workspace\'s kept local part sends from the platform address');
    $send($other);
    $all = $sent();
    httpCheck(end($all) === 'platform@kit.test' && $shared($other) === null && $mode($workspace)['from']['address'] === 'acme@mail.kit.test', 'its sent mail keeps nothing, and the address stays with the workspace that kept it');
    // A mail Beta built as acme@ before Acme kept it (queued across the rename) goes from the platform address when it is sent.
    $send($other, 'acme@mail.kit.test');
    $all = $sent();
    httpCheck(end($all) === 'platform@kit.test' && $shared($other) === null, 'a mail from another workspace\'s kept address goes from the platform address when it is sent (got '.end($all).')');
    // The same mail after the provider last said the shared domain is pending: still checked against the configured domain.
    DB::table(AdoptableTables::settingsTable())->insert(['group' => 'kit', 'name' => 'mail_identity.shared_domain', 'locked' => false, 'payload' => json_encode(['domain' => 'mail.kit.test', 'id' => 'dom_1', 'status' => 'pending', 'records' => [], 'checked_at' => null, 'added_at' => now()->toDateTimeString()]), 'created_at' => now(), 'updated_at' => now()]);
    $send($other, 'acme@mail.kit.test');
    DB::table(AdoptableTables::settingsTable())->where('group', 'kit')->where('name', 'mail_identity.shared_domain')->delete();
    $all = $sent();
    httpCheck(end($all) === 'platform@kit.test' && $shared($other) === null, 'it goes from the platform address while the shared domain is pending, too (got '.end($all).')');
    $refused = null;
    try {
        DB::table('workspace_mail_identities')->insert(['workspace_id' => $other->getKey(), 'shared_local' => 'acme', 'created_at' => now(), 'updated_at' => now()]);
    } catch (Throwable $error) {
        $refused = $error;
    }
    httpCheck($refused !== null && DB::table('workspace_mail_identities')->where('shared_local', 'acme')->count() === 1, 'the database refuses a second workspace keeping the same local part');
    // An app that already kept a local part twice (before v0.171.2): the migration keeps the earliest and the later one fails closed.
    $reserve = require dirname(__DIR__).'/database/migrations/settings/0001_01_02_000407_reserve_shared_mail_locals.php';
    $reserve->down();
    DB::table('workspace_mail_identities')->insert(['workspace_id' => $other->getKey(), 'shared_local' => 'acme', 'created_at' => now()->addMinute(), 'updated_at' => now()->addMinute()]);
    $reserve->up();
    httpCheck($shared($workspace) === 'acme' && $shared($other) === null && DB::table('shared_mail_locals')->pluck('local')->all() === ['acme'] && $mail($other)['from'] === ['platform@kit.test', 'Beta'], 'the migration keeps a duplicated local part with the earliest row, clears the later one and reserves it, so the later workspace sends from the platform address');
    $other->forceFill(['slug' => 'beta'])->save();
    $workspace->forceFill(['slug' => 'acme'])->save();
    [$status, $body] = $call('admin', 'PUT', '', ['sender_name' => 'Acme Dental', 'from_mode' => 'platform', 'reply_to_mode' => 'member', 'expected_version' => 1]);
    httpCheck($status === 200 && $body['effective_from'] === 'acme@mail.kit.test' && $shared($workspace) === 'acme', 'saving Email sending keeps the kept local part (and a row made by the send has the default version)');

    // The re-check reads the shared domain at the provider; mail keeps the platform address while it says not verified.
    $settingsRow = fn () => DB::table(AdoptableTables::settingsTable())->where('group', 'kit')->where('name', 'mail_identity.shared_domain');
    $exit = null;
    $shell = function () use ($app, &$exit): string {
        $command = $app->make(RecheckMailDomainsCommand::class);
        $command->setLaravel($app);
        $exit = $command->run(new ArrayInput([]), $out = new BufferedOutput);

        return $out->fetch();
    };
    $fake->calls = [];
    $fake->next = 'pending';
    httpCheck(RecheckMailDomainsCommand::sharedDue() && WorkspaceMailIdentity::sharedState() === null, 'a shared domain never read is due, and has no state yet');
    $out = $shell();
    httpCheck($fake->calls === [['create', 'mail.kit.test']] && WorkspaceMailIdentity::sharedState()['status'] === 'pending' && str_contains($out, 'Shared domain mail.kit.test: pending.') && str_contains($out, 'resend._domainkey.mail.kit.test'), 'the first re-check adds the domain at the provider and prints its DNS records');
    httpCheck($mode($workspace) === ['mode' => 'platform', 'from' => ['address' => 'platform@kit.test', 'name' => 'Acme Dental']] && $mail($other)['from'] === ['platform@kit.test', 'Beta'], 'while the provider says pending, mail goes from the platform address, mode platform');
    $send($other);
    httpCheck($shared($other) === null, 'a mail sent from the platform address keeps nothing');
    httpCheck(! RecheckMailDomainsCommand::sharedDue(), 'a domain read just now is not due');
    $age = fn (string $checked, ?string $added = null) => $settingsRow()->update(['payload' => json_encode(['checked_at' => $checked, 'added_at' => $added ?? WorkspaceMailIdentity::sharedState()['added_at']] + WorkspaceMailIdentity::sharedState())]);
    $age(now()->subMinutes(11)->toDateTimeString());
    httpCheck(RecheckMailDomainsCommand::sharedDue(), 'a pending shared domain is read again 10 minutes later');
    $fake->next = 'verified';
    $fake->calls = [];
    $shell();
    httpCheck($fake->calls === [['find', 'dom_1']] && $mode($workspace) === ['mode' => 'shared', 'from' => ['address' => 'acme@mail.kit.test', 'name' => 'Acme Dental']], 'once the provider says verified (read by its stored id, not added again or asked to verify), mail goes from the shared domain');
    $age(now()->subHours(2)->toDateTimeString());
    httpCheck(! RecheckMailDomainsCommand::sharedDue(), 'a verified shared domain is not read again within the day');
    $age(now()->subHours(25)->toDateTimeString());
    httpCheck(RecheckMailDomainsCommand::sharedDue(), 'a verified shared domain is read again daily');
    $fake->findReason = 'rate_limit_exceeded: Too many requests.';
    $out = $shell();
    httpCheck(str_contains($out, 'Shared domain mail.kit.test: unreachable. The provider said: rate_limit_exceeded: Too many requests.') && WorkspaceMailIdentity::sharedState()['status'] === 'verified' && $mode($workspace)['mode'] === 'shared' && $exit === 1, 'a provider that cannot be read keeps the last state, says why, and fails the run');
    $fake->findReason = null;
    $fake->next = 'failed';
    $shell();
    httpCheck($mode($workspace)['mode'] === 'platform' && $mail($workspace)['from'] === ['platform@kit.test', 'Acme Dental'], 'a shared domain that stops verifying stops being sent from');
    // A domain already at the provider: its id in config, so the first read checks it rather than adding it.
    $settingsRow()->delete();
    $config->set('kit.mail_identity.shared_domain_id', 'dom_shared');
    $fake->next = 'verified';
    $fake->calls = [];
    $shell();
    httpCheck($fake->calls === [['find', 'dom_shared']] && WorkspaceMailIdentity::sharedState()['id'] === 'dom_shared' && $mode($workspace)['mode'] === 'shared', 'with shared_domain_id the first read reads that domain and never adds one');
    // Pending at the provider, which refuses to verify yet: the read stands, with its records, and mail holds on the platform address.
    $age(now()->subDays(2)->toDateTimeString());
    $fake->next = 'pending';
    $fake->checkReason = 'validation_error: Domain cannot be verified yet.';
    $fake->calls = [];
    $out = $shell();
    $fake->checkReason = null;
    httpCheck($fake->calls === [['find', 'dom_shared'], ['check', 'dom_shared']] && WorkspaceMailIdentity::sharedState()['status'] === 'pending' && str_contains($out, 'Shared domain mail.kit.test: pending.') && str_contains($out, 'resend._domainkey') && $mode($workspace)['mode'] === 'platform', 'a pending domain is asked to verify; when the provider refuses, the read is kept with its records and mail holds on the platform address');
    $age(now()->subDays(2)->toDateTimeString());
    $fake->next = 'verified';
    $fake->calls = [];
    $shell();
    $fake->next = 'pending';
    $age(now()->subDays(2)->toDateTimeString());
    $shell();
    $fake->next = 'failed';
    $age(now()->subDays(2)->toDateTimeString());
    $fake->calls = [];
    $shell();
    httpCheck($fake->calls === [['find', 'dom_shared'], ['check', 'dom_shared']] && $mode($workspace)['mode'] === 'platform', 'a verified domain that later fails is asked to verify again and stops being sent from');
    // Another domain with the last one's id left in config: that id is not used, so the new domain can't inherit a verified state.
    $fake->next = 'verified';
    $shell();
    $config->set('kit.mail_identity.shared_domain', 'notices.kit.test');
    httpCheck($mode($workspace)['from']['address'] === 'acme@notices.kit.test' && RecheckMailDomainsCommand::sharedDue(), 'another shared domain starts unread: the last domain\'s state does not hold it back');
    $fake->next = 'pending';
    $fake->calls = [];
    $shell();
    httpCheck($fake->calls === [['create', 'notices.kit.test']] && WorkspaceMailIdentity::sharedState()['status'] === 'pending' && $mode($workspace)['mode'] === 'platform', 'a shared_domain_id the kit recorded for the last domain is ignored: the new domain is added and read on its own');
    $config->set('kit.mail_identity.shared_domain', null);
    $config->set('kit.mail_identity.shared_domain_id', null);
    httpCheck(! RecheckMailDomainsCommand::sharedDue(), 'with no shared domain there is nothing to read');
    $settingsRow()->delete();
    DB::table('workspace_mail_identities')->delete();
    $fake->next = 'pending';
    $fake->calls = [];

    [$status, $body] = $call('member', 'GET', '');
    httpCheck($status === 200 && $body['from_mode'] === 'platform' && $body['sender_name_default'] === 'Acme' && $body['effective_from'] === 'platform@kit.test' && $body['version'] === 1, 'a member can read Email sending, with its defaults');
    [$status] = $call('member', 'PUT', '', ['sender_name' => 'Hijack', 'from_mode' => 'platform', 'reply_to_mode' => 'member', 'expected_version' => 1]);
    httpCheck($status === 403 && $mail($workspace)['from'][1] === 'Acme', 'a member cannot change it, and nothing changes');
    [$status] = $call('outsider', 'GET', '');
    httpCheck($status === 404, 'a non-member cannot read it');

    [$status, $body] = $call('admin', 'PUT', '', ['sender_name' => "Acme\r\nBcc: x@evil.test", 'from_mode' => 'platform', 'reply_to_mode' => 'member', 'expected_version' => 1]);
    httpCheck($status === 422 && isset($body['errors']['sender_name']), 'a sender name with a line break (header injection) is refused');

    $fake->down = true;
    [$status, $body] = $call('admin', 'PUT', '', ['sender_name' => 'Acme Mail', 'from_mode' => 'domain', 'domain' => 'acme.example', 'reply_to_mode' => 'member', 'expected_version' => 1]);
    httpCheck($status === 422 && isset($body['errors']['domain']) && DB::table('workspace_mail_identities')->count() === 0, 'when the provider cannot add the domain the save is refused and nothing is stored');
    httpCheck(str_contains($body['errors']['domain'][0], 'Try again later.'), 'without a provider reason the domain error is the generic text');
    $fake->reason = 'validation_error: The domain is invalid.';
    [$status, $body] = $call('admin', 'PUT', '', ['sender_name' => 'Acme Mail', 'from_mode' => 'domain', 'domain' => 'acme.example', 'reply_to_mode' => 'member', 'expected_version' => 1]);
    httpCheck($status === 422 && $body['errors']['domain'][0] === 'The mail provider could not add this domain. The provider said: validation_error: The domain is invalid.', 'with a provider reason the domain error shows it');
    $fake->reason = null;
    $fake->down = false;
    $fake->calls = [];

    [$status, $body] = $call('admin', 'PUT', '', ['sender_name' => 'Acme Mail', 'from_mode' => 'domain', 'domain' => 'Acme.Example', 'from_local' => 'reports', 'reply_to_mode' => 'member', 'expected_version' => 1]);
    httpCheck($status === 200 && $fake->calls === [['create', 'send.acme.example']] && $body['domain'] === 'send.acme.example' && $body['domain_status'] === 'pending' && count($body['dns_records']) === 2 && $body['version'] === 2, 'a custom domain is created at the provider on its send. subdomain, with its DNS records to copy');
    httpCheck(array_key_exists('recheck', $body) && $body['recheck'] === null, 'the page is told the background re-check is off (kit.mail_identity.recheck unset), so it asks for Check now');
    $config->set('kit.mail_identity.recheck', 'hourly');
    httpCheck($call('admin', 'GET', '')[1]['recheck'] === 'hourly', 'with kit.mail_identity.recheck hourly the page is told so');
    $config->set('kit.mail_identity.recheck', null);
    $guide = $body['guide'];
    httpCheck($guide['zone'] === 'acme.example' && $guide['host']['key'] === 'namecheap' && $guide['host']['help_url'] !== null && count($guide['host']['steps']) > 1, 'the guide finds the zone above send. and names its DNS host from the zone\'s nameservers, with its steps and help page');
    httpCheck(array_column($guide['records'], 'host') === ['resend._domainkey.send', 'send', '_dmarc'] && array_column($guide['records'], 'status') === ['pending', 'pending', 'pending'], 'each record is typed as the host wants it, without the zone (send for the domain itself), with its own status');
    httpCheck(end($guide['records'])['optional'] === true && str_starts_with(end($guide['records'])['value'], 'v=DMARC1; p=none') && $guide['records'][0]['optional'] === false, 'a DMARC record with p=none is recommended, marked optional');
    $m = $mail($workspace);
    httpCheck($m['from'] === ['platform@kit.test', 'Acme Mail'], 'until the domain is verified mail keeps the platform address, with the custom sender name');
    httpCheck($mail($other)['from'] === ['platform@kit.test', 'Beta'], 'another workspace\'s mail is untouched');

    [$status] = $call('admin', 'PUT', '', ['sender_name' => 'Stale', 'from_mode' => 'platform', 'reply_to_mode' => 'member', 'expected_version' => 1]);
    httpCheck($status === 409 && $mail($workspace)['from'][1] === 'Acme Mail', 'a stale save is refused with 409 and changes nothing');
    [$status, , $response] = $call('admin', 'PUT', '', ['sender_name' => 'Stale', 'from_mode' => 'platform', 'reply_to_mode' => 'member', 'expected_version' => 1], inertia: true);
    $bag = $app['session.store']->get('errors');
    httpCheck(in_array($status, [302, 303], true) && $bag && $bag->getBag('default')->has('stale_mail_identity'), 'on an Inertia visit a stale save goes back with errors.stale_mail_identity, like validation');

    $fake->next = 'pending';
    DB::table('workspace_mail_identities')->where('workspace_id', $workspace->getKey())->update(['checked_at' => '2020-01-01 00:00:00']);
    [$status, $body] = $call('admin', 'POST', '/domain-checks');
    httpCheck($status === 200 && end($fake->calls) === ['check', 'dom_1'] && $body['domain_status'] === 'pending' && $body['checked_at'] !== null, 'Check now asks the provider and records it is still pending');
    httpCheck($body['checked_at'] !== '2020-01-01 00:00:00' && strtotime((string) $body['checked_at']) > strtotime('2020-01-02'), 'Last checked moves forward after a check');
    // The background re-check, when scheduled: on each run (10 minutes or more apart) for 72 hours after the save, then daily; it never touches a verified domain.
    $set = fn (array $values) => DB::table('workspace_mail_identities')->where('workspace_id', $workspace->getKey())->update($values);
    $set(['checked_at' => now()->subMinutes(5), 'domain_added_at' => now()->subHour()]);
    httpCheck(RecheckMailDomainsCommand::due() === [], 'a domain checked 5 minutes ago is not re-checked yet');
    $set(['checked_at' => now()->subMinutes(11)]);
    httpCheck(count(RecheckMailDomainsCommand::due()) === 1, 'within 72 hours of the save, a pending domain is re-checked 10 minutes after its last check');
    $set(['domain_added_at' => now()->subHours(80)]);
    httpCheck(RecheckMailDomainsCommand::due() === [], 'after 72 hours it is not re-checked every 10 minutes');
    $set(['checked_at' => now()->subHours(23)]);
    httpCheck(RecheckMailDomainsCommand::due() === [], 'after 72 hours a domain checked 23 hours ago is not due');
    $set(['checked_at' => now()->subDay()->addMinutes(2)]);
    httpCheck(count(RecheckMailDomainsCommand::due()) === 1, 'after 72 hours it is re-checked daily, also by a daily run that starts a moment before the last one did');
    $verified = [];
    Event::listen(SendingDomainVerified::class, function (SendingDomainVerified $e) use (&$verified): void {
        $verified[] = [$e->workspaceId, $e->domain];
    });
    $recheck = function () use ($app): void {
        $command = $app->make(RecheckMailDomainsCommand::class);
        $command->setLaravel($app);
        $command->run(new ArrayInput([]), new NullOutput);
    };
    $fake->next = 'verified';
    $recheck();
    httpCheck(DB::table('workspace_mail_identities')->where('workspace_id', $workspace->getKey())->value('domain_status') === 'verified' && $verified === [[(int) $workspace->getKey(), 'send.acme.example']], 'the re-check records a verified domain and dispatches SendingDomainVerified once');
    $set(['checked_at' => now()->subDays(2)]);
    $recheck();
    httpCheck(count($verified) === 1 && RecheckMailDomainsCommand::due() === [], 'a verified domain is never re-checked, and the event is not sent again');
    $stale = DB::table('workspace_mail_identities')->where('workspace_id', $workspace->getKey())->first();
    $stale->domain_status = 'pending';
    $workspace->execute(fn () => WorkspaceMailIdentity::recheck($stale));
    httpCheck(count($verified) === 1, 'a check holding a stale pending row (it raced another) does not send the event a second time');
    $set(['domain_status' => 'pending']);
    $fake->next = 'verified';
    [$status, $body] = $call('admin', 'POST', '/domain-checks');
    httpCheck($status === 200 && $body['domain_status'] === 'verified' && $body['effective_from'] === 'reports@send.acme.example', 'once verified the page says mail goes from the domain');
    httpCheck($mail($workspace)['from'] === ['reports@send.acme.example', 'Acme Mail'], 'and mail goes from it');
    $fake->checkReason = 'validation_error: Domain cannot be verified yet.';
    [$status, $body] = $call('admin', 'POST', '/domain-checks');
    httpCheck($status === 422 && $body['errors']['domain'][0] === 'The mail provider could not check this domain. The provider said: validation_error: Domain cannot be verified yet.', 'when Check now gets a provider reason it shows it, without saying the provider could not be reached');
    // On a page visit the refusal goes back as errors.domain (the page shows it by Check now), with no success toast and Last checked unchanged.
    $before = DB::table('workspace_mail_identities')->where('workspace_id', $workspace->getKey())->first(['checked_at', 'domain_status']);
    $app['session.store']->forget('errors');
    $app['session.store']->forget('kit.toast');
    [$status] = $call('admin', 'POST', '/domain-checks', inertia: true);
    $bag = $app['session.store']->get('errors');
    $after = DB::table('workspace_mail_identities')->where('workspace_id', $workspace->getKey())->first(['checked_at', 'domain_status']);
    $flashed = json_encode($app['session.store']->all());
    httpCheck(in_array($status, [302, 303], true) && $bag && str_contains((string) $bag->getBag('default')->first('domain'), 'The provider said: validation_error: Domain cannot be verified yet.'), 'on an Inertia visit a refused check goes back with the provider\'s reason in errors.domain');
    httpCheck(! str_contains($flashed, 'Your domain is verified') && ! str_contains($flashed, 'Still waiting') && $after == $before, 'a refused check claims no success and records nothing');
    $app['session.store']->forget('errors');
    $fake->checkReason = null;
    [$status] = $call('member', 'POST', '/domain-checks');
    httpCheck($status === 403, 'a member cannot run Check now');

    [$status, $body] = $call('admin', 'PUT', '', ['sender_name' => '', 'from_mode' => 'domain', 'domain' => 'acme.example', 'from_local' => 'reports', 'reply_to_mode' => 'custom', 'reply_to_address' => 'desk@acme.example', 'expected_version' => 3 - 1]);
    httpCheck($status === 200 && count(array_filter($fake->calls, fn ($c) => $c[0] === 'create')) === 1, 'saving the same domain again does not create it twice');
    $m = $mail($workspace, $people['member']);
    httpCheck($m['from'] === ['reports@send.acme.example', 'Acme'] && $m['reply_to'] === [['desk@acme.example', 'Acme']], 'an empty sender name falls back to the workspace name; a custom reply-to wins over the member');
    $config->set('kit.mail_identity.shared_domain', 'mail.kit.test');
    httpCheck($mode($workspace)['mode'] === 'domain' && $mail($workspace)['from'] === ['reports@send.acme.example', 'Acme'], 'a verified own domain wins over the shared domain, mode domain');
    $config->set('kit.mail_identity.shared_domain', null);
    [$status, $body] = $call('admin', 'PUT', '', ['sender_name' => '', 'from_mode' => 'platform', 'reply_to_mode' => 'fixed', 'expected_version' => $body['version']]);
    $m = $mail($workspace, $people['member']);
    httpCheck($status === 200 && $body['domain'] === 'send.acme.example' && $m['from'] === ['platform@kit.test', 'Acme'] && $m['reply_to'] === [['support@kit.test', 'Kit support']], 'switching back to the platform address keeps the domain for later; the fixed reply-to is the platform\'s');

    // Root-domain sending: the page's `root` choice stores the domain itself, as `domain`; an existing send. setup keeps its subdomain until someone picks another.
    $row = fn () => DB::table('workspace_mail_identities')->where('workspace_id', $workspace->getKey())->first();
    [$status, $body] = $call('admin', 'GET', '');
    httpCheck($status === 200 && $body['domain'] === 'send.acme.example' && $row()->domain === 'send.acme.example', '(b) reading Email sending leaves an existing send. domain as it is: nothing migrates it');
    $version = $body['version'];
    [$status, $body] = $call('admin', 'PUT', '', ['sender_name' => '', 'from_mode' => 'domain', 'domain' => 'acme.example', 'from_local' => 'reports', 'reply_to_mode' => 'fixed', 'expected_version' => $version]);
    httpCheck($status === 200 && $body['from_mode'] === 'domain' && $body['domain'] === 'send.acme.example' && $row()->domain === 'send.acme.example', '(b) a save that keeps the domain choice keeps the send. subdomain; a bare domain posted as domain still gets send. (the server default is unchanged)');
    $creates = count(array_filter($fake->calls, fn ($c) => $c[0] === 'create'));
    [$status, $body] = $call('admin', 'PUT', '', ['sender_name' => '', 'from_mode' => 'root', 'domain' => 'send.acme.example', 'from_local' => 'reports', 'reply_to_mode' => 'fixed', 'expected_version' => $body['version']]);
    httpCheck($status === 422 && str_contains($body['errors']['domain'][0], 'without send.') && $row()->domain === 'send.acme.example' && count(array_filter($fake->calls, fn ($c) => $c[0] === 'create')) === $creates, 'root refuses a send. domain (it would read back as the subdomain), creating and changing nothing');
    $fake->calls = [];
    $version = (int) $row()->version;
    [$status, $body] = $call('admin', 'PUT', '', ['sender_name' => 'Acme Mail', 'from_mode' => 'root', 'domain' => 'Acme.Example', 'from_local' => 'Reports', 'reply_to_mode' => 'fixed', 'expected_version' => $version]);
    httpCheck($status === 200 && $fake->calls === [['create', 'acme.example']] && $row()->from_mode === 'domain' && $row()->domain === 'acme.example' && $body['from_mode'] === 'domain' && $body['domain'] === 'acme.example' && $body['domain_status'] === 'pending', '(a) saving root stores the domain itself, lowercased, with no send. prefix, created at the provider as such; the stored mode is still domain');
    httpCheck($body['effective_from'] === 'platform@kit.test' && $mail($workspace)['from'] === ['platform@kit.test', 'Acme Mail'], '(c) until the root domain is verified effective_from is the platform address, and mail goes from it');
    $fake->next = 'verified';
    [$status, $body] = $call('admin', 'POST', '/domain-checks');
    httpCheck($status === 200 && $body['effective_from'] === 'reports@acme.example' && $mail($workspace)['from'] === ['reports@acme.example', 'Acme Mail'], '(c) once verified effective_from is <local>@<domain> with no send., the address mail actually uses');
    [$status, $body] = $call('member', 'PUT', '', ['sender_name' => 'Hijack', 'from_mode' => 'root', 'domain' => 'evil.example', 'reply_to_mode' => 'fixed', 'expected_version' => $body['version']]);
    httpCheck($status === 403 && $row()->domain === 'acme.example', 'a member cannot save root, and nothing changes');
    $version = (int) $row()->version;
    [$status] = $call('admin', 'PUT', '', ['sender_name' => 'Stale', 'from_mode' => 'root', 'domain' => 'other.example', 'reply_to_mode' => 'fixed', 'expected_version' => $version - 1]);
    httpCheck($status === 409 && $row()->domain === 'acme.example', 'a stale root save is refused with 409 and changes nothing');
    httpCheck($mail($other)['from'] === ['platform@kit.test', 'Beta'], 'another workspace\'s mail is untouched by root');
    // Switching modes: root to the send. subdomain and back, each an explicit choice, each domain created once at the provider.
    $fake->calls = [];
    [$status, $body] = $call('admin', 'PUT', '', ['sender_name' => 'Acme Mail', 'from_mode' => 'domain', 'domain' => 'acme.example', 'from_local' => 'reports', 'reply_to_mode' => 'fixed', 'expected_version' => $version]);
    httpCheck($status === 200 && $body['domain'] === 'send.acme.example' && $fake->calls === [['create', 'send.acme.example']] && $body['effective_from'] === 'platform@kit.test', 'switching root to the send. subdomain stores send.<domain>, creates it, and mail keeps the platform address until it is verified');
    [$status, $body] = $call('admin', 'PUT', '', ['sender_name' => 'Acme Mail', 'from_mode' => 'root', 'domain' => 'acme.example', 'from_local' => 'reports', 'reply_to_mode' => 'fixed', 'expected_version' => $body['version']]);
    httpCheck($status === 200 && $body['domain'] === 'acme.example' && $fake->calls === [['create', 'send.acme.example'], ['create', 'acme.example']], 'switching back to root stores the domain itself again');
    [$status, $body] = $call('admin', 'PUT', '', ['sender_name' => 'Acme Mail', 'from_mode' => 'platform', 'reply_to_mode' => 'fixed', 'expected_version' => $body['version']]);
    httpCheck($status === 200 && $body['from_mode'] === 'platform' && $body['domain'] === 'acme.example' && $body['effective_from'] === 'platform@kit.test' && $mail($workspace)['from'] === ['platform@kit.test', 'Acme Mail'], 'switching root to the platform address keeps the domain for later and mails from the platform');

    // The page posts only its own fields: a stray browser field is dropped and the save goes through; a bad value comes back inline on its field.
    $app['session.store']->forget('errors');
    [$status] = $call('admin', 'PUT', '', ['sender_name' => 'Acme Desk', 'from_mode' => 'platform', 'reply_to_mode' => 'fixed', 'expected_version' => $body['version'], 'stray_field' => 'x', 'remember' => '1'], inertia: true);
    httpCheck(in_array($status, [302, 303], true) && ! $app['session.store']->has('errors') && $mail($workspace)['from'][1] === 'Acme Desk', 'an Inertia save with a stray form field drops it and saves');
    $version = (int) DB::table('workspace_mail_identities')->where('workspace_id', $workspace->getKey())->value('version');
    [$status] = $call('admin', 'PUT', '', ['sender_name' => 'Acme Desk', 'from_mode' => 'platform', 'reply_to_mode' => 'custom', 'reply_to_address' => 'not-an-address', 'expected_version' => $version, 'stray_field' => 'x'], inertia: true);
    $bag = $app['session.store']->get('errors');
    httpCheck(in_array($status, [302, 303], true) && $bag && $bag->getBag('default')->has('reply_to_address') && ! $bag->getBag('default')->has('unknown_arguments'), 'a bad reply-to on an Inertia save goes back with errors.reply_to_address, not the 422 error page');
    $app['session.store']->forget('errors');
    $refused = null;
    try {
        $workspace->execute(fn () => $app->make(WorkspaceMailIdentity::class)->update(new Principal((int) $people['admin']->getKey()), ['sender_name' => 'X', 'from_mode' => 'platform', 'reply_to_mode' => 'fixed', 'expected_version' => $version, 'stray_field' => 'x']));
    } catch (RuntimeException $error) {
        $refused = $error->getMessage();
    }
    httpCheck($refused === 'unknown_arguments', 'the operation itself still refuses an argument it does not name (unknown_arguments)');
    [$status, $body] = $call('admin', 'PUT', '', ['sender_name' => 'X', 'from_mode' => 'platform', 'reply_to_mode' => 'fixed', 'expected_version' => $version, 'stray_field' => 'x']);
    httpCheck($status === 422 && ($body['error'] ?? null) === 'unknown_arguments', 'a JSON caller sending an argument it does not name is still refused (422 unknown_arguments)');
    // The shared web mapper: a field-level operation error becomes a validation error on its field for a page visit; any other refusal, and any JSON request, is untouched.
    $mapped = function (Request $request, string $code, array $fields = []): string {
        try {
            OperationForm::run($request, fn () => throw new RuntimeException($code), $fields);
        } catch (ValidationException $error) {
            return 'field:'.implode(',', array_keys($error->errors()));
        } catch (RuntimeException $error) {
            return 'code:'.$error->getMessage();
        }

        return 'none';
    };
    $visit = Request::create('https://kit.test/@acme/settings', 'PUT', server: ['HTTP_X_INERTIA' => 'true', 'HTTP_ACCEPT' => 'text/html']);
    $json = Request::create('https://kit.test/@acme/settings', 'PUT', server: ['HTTP_ACCEPT' => 'application/json']);
    httpCheck($mapped($visit, 'slug_taken') === 'field:slug' && $mapped($visit, 'slug_invalid') === 'field:slug', 'on a page visit slug_taken and slug_invalid become a validation error on slug');
    httpCheck($mapped($visit, 'stale_note', ['stale_note' => 'body']) === 'field:body', 'a form can name further field-level codes');
    httpCheck($mapped($visit, 'permission_denied') === 'code:permission_denied' && $mapped($visit, 'workspace_not_found') === 'code:workspace_not_found', 'permission_denied and workspace_not_found keep their own refusal');
    httpCheck($mapped($json, 'slug_taken') === 'code:slug_taken', 'a JSON request keeps the operation\'s code and status');

    // ResendSendingDomains on faked HTTP: no request leaves the process.
    $logged = new class extends AbstractLogger
    {
        public array $records = [];

        public function log($level, string|Stringable $message, array $context = []): void
        {
            $this->records[] = [$level, (string) $message, $context];
        }
    };
    $app->instance('log', $logged);
    $config->set('services.resend.domains_key', 're_SECRET_domains_key');
    Http::preventStrayRequests();
    Http::fake([
        'api.resend.com/domains/dom_bad/verify' => Http::response(['statusCode' => 422, 'name' => 'validation_error', 'message' => 'Domain dom_bad cannot be verified yet.'], 422),
        'api.resend.com/domains/dom_bad' => Http::response(['id' => 'dom_bad', 'status' => 'pending', 'records' => [['type' => 'TXT', 'name' => 'resend._domainkey', 'value' => 'p=KEY', 'status' => 'pending']]]),
        'api.resend.com/domains' => Http::response(['statusCode' => 403, 'name' => 'restricted_api_key', 'message' => 'This API key is restricted to only send emails.'], 403),
        'api.resend.com/domains/dom_down' => Http::response('upstream down', 502),
    ]);
    $resend = new ResendSendingDomains;
    try {
        $resend->create('send.acme.example');
        $caught = null;
    } catch (RuntimeException $error) {
        $caught = $error;
    }
    httpCheck($caught instanceof MailDomainUnavailable && $caught->getMessage() === 'mail_domain_unavailable' && $caught->reason === 'restricted_api_key: This API key is restricted to only send emails.', 'a failed Resend call keeps the message mail_domain_unavailable and carries Resend\'s name and message as its reason');
    $warning = end($logged->records);
    httpCheck($warning[0] === 'warning' && $warning[2]['reason'] === $caught->reason && $warning[2]['status'] === 403, 'the reason is logged at warning');
    $leak = json_encode([$caught->reason, $caught->getMessage(), $logged->records]);
    httpCheck(! str_contains($leak, 're_SECRET') && ! str_contains($leak, 'Bearer') && ! str_contains($leak, 'Authorization') && ! str_contains($leak, 'send.acme.example'), 'neither the reason nor the log holds the key, headers or the request');
    try {
        $resend->find('dom_down');
        $caught = null;
    } catch (MailDomainUnavailable $error) {
        $caught = $error;
    }
    httpCheck($caught !== null && $caught->reason === null, 'a failure without a Resend error body has no reason');

    $before = count(Http::recorded());
    $found = $resend->find('dom_bad');
    $sent = Http::recorded()->slice($before)->values()->all();
    httpCheck($found['id'] === 'dom_bad' && count($found['records']) === 1 && count($sent) === 1 && $sent[0][0]->method() === 'GET' && ! str_contains($sent[0][0]->url(), '/verify'), 'find() reads the domain with one GET and no verify POST, so it works where verify fails');
    try {
        $resend->check('dom_bad');
        $caught = null;
    } catch (MailDomainUnavailable $error) {
        $caught = $error;
    }
    httpCheck($caught !== null && str_starts_with((string) $caught->reason, 'validation_error:'), 'check() still verifies first, and says why verify failed');
    $verify = Http::recorded()->first(fn (array $pair): bool => str_ends_with($pair[0]->url(), '/domains/dom_bad/verify'));
    httpCheck($verify !== null && $verify[0]->method() === 'POST' && $verify[0]->body() === '{}' && $verify[0]->hasHeader('Content-Type', 'application/json'), 'verify posts a {} JSON object, never [] (Resend refuses an array with 422)');
    Http::fake(['api.resend.com/domains/dom_ok/verify' => Http::response(['object' => 'domain', 'id' => 'dom_ok']), 'api.resend.com/domains/dom_ok' => Http::response(['id' => 'dom_ok', 'status' => 'pending', 'records' => []])]);
    $before = count(Http::recorded());
    $resend->check('dom_ok');
    $read = Http::recorded()->slice($before)->first(fn (array $pair): bool => $pair[0]->method() === 'GET');
    httpCheck($read !== null && $read[0]->body() === '' && ! $read[0]->hasHeader('Content-Type', 'application/json'), 'the GET after verify carries no body and no JSON content type');

    // A 422 from get after a verify that went through still fails closed with Resend's reason.
    Http::fake([
        'api.resend.com/domains/dom_get/verify' => Http::response(['object' => 'domain', 'id' => 'dom_get']),
        'api.resend.com/domains/dom_get' => Http::response(['statusCode' => 422, 'name' => 'validation_error', 'message' => 'Invalid domain id.'], 422),
    ]);
    try {
        $resend->check('dom_get');
        $caught = null;
    } catch (MailDomainUnavailable $error) {
        $caught = $error;
    }
    httpCheck($caught !== null && $caught->reason === 'validation_error: Invalid domain id.', 'a 422 from get after verify throws with Resend\'s reason, so Check now shows it');

    Http::fake(fn () => throw new ConnectionException('cURL error 28: Connection timed out after 10001 ms for https://api.resend.com/domains/dom_bad'));
    $count = count($logged->records);
    try {
        $resend->find('dom_bad');
        $caught = null;
    } catch (MailDomainUnavailable $error) {
        $caught = $error;
    }
    $warning = end($logged->records);
    httpCheck($caught !== null && $caught->getMessage() === 'mail_domain_unavailable' && $caught->reason === 'connection failed' && count($logged->records) === $count + 1 && $warning[0] === 'warning' && $warning[2]['reason'] === 'connection failed' && ! str_contains(json_encode($warning), 'cURL') && ! str_contains(json_encode($warning), 're_SECRET'), 'a connection failure throws MailDomainUnavailable with reason "connection failed", logged at warning without its details');

    // An app's decorator of SendingDomains alone (no find()) still binds and works; the lookup falls back to check().
    $decorator = new class($fake) implements SendingDomains
    {
        public function __construct(private SendingDomains $inner) {}

        public function create(string $domain): array
        {
            return $this->inner->create($domain);
        }

        public function check(string $id): array
        {
            return $this->inner->check($id);
        }
    };
    $fake->calls = [];
    $app->instance(SendingDomains::class, $decorator);
    httpCheck(SendingDomainLookup::read('dom_1')['id'] === 'dom_1' && $fake->calls === [['check', 'dom_1']], 'with a SendingDomains-only decorator the lookup falls back to check()');
    [$status, $body] = $call('admin', 'POST', '/domain-checks');
    httpCheck($status === 200 && $body['domain_status'] === $fake->next, 'and Check now still works through the decorator');
    $fake->calls = [];
    $app->instance(SendingDomains::class, $fake);
    httpCheck(SendingDomainLookup::read('dom_1')['id'] === 'dom_1' && $fake->calls === [['find', 'dom_1']], 'with an implementation that also finds, the lookup uses find() and no check');

    // Sign-off and mailing address (v0.171.12): empty by default, so mail reads as before until a workspace fills them in.
    // The kit's branded mail views and brand, as a branded app boots them, so the footer is the kit's. An invented operator: the kit ships none.
    config(['kit.brand.legal_name' => 'Acme Ltd.', 'kit.brand.postal_address' => '1 Main St', 'kit.brand.support_email' => 'support@acme.test']);
    Brand::applyToMail();
    FluentMailMessage::appendMailPath(dirname(__DIR__).'/resources/views/mail');
    $last = function () use ($app): array {
        $messages = iterator_to_array($app['mailer']->getSymfonyTransport()->messages());
        $message = end($messages)->getOriginalMessage();

        return [(string) $message->getHtmlBody(), (string) $message->getTextBody()];
    };
    DB::table('workspace_mail_identities')->where('workspace_id', $workspace->getKey())->update(['sign_off' => null, 'mailing_address' => null]);
    $send($workspace);
    [$beforeHtml, $beforeText] = $last();
    httpCheck(! str_contains($beforeHtml, 'data-mail-legal') && WorkspaceMailIdentity::legal('Acme', "  \n ") === null, 'with no sign-off or mailing address a workspace mail has neither');
    [$status, $body] = $call('admin', 'PUT', '', ['sender_name' => 'Acme Dental', 'from_mode' => 'platform', 'reply_to_mode' => 'member', 'sign_off' => "Thanks,\r\nThe *Acme* <b>team</b>", 'mailing_address' => "12 Harbour Road\n\n  Halifax NS  ", 'expected_version' => DB::table('workspace_mail_identities')->where('workspace_id', $workspace->getKey())->value('version')]);
    httpCheck($status === 200 && $body['sign_off'] === "Thanks,\nThe *Acme* <b>team</b>" && $body['mailing_address'] === "12 Harbour Road\n\n  Halifax NS", 'Email sending saves the sign-off and mailing address, trimmed, with Windows line ends made plain');
    $resolved = $workspace->execute(fn (): array => WorkspaceMailIdentity::resolve());
    httpCheck($resolved['sign_off'] === "Thanks,\nThe *Acme* <b>team</b>" && $resolved['legal'] === 'Acme, 12 Harbour Road, Halifax NS', 'resolve() returns the sign-off and the foot line: the workspace name, then each address line, blank lines dropped ('.$resolved['legal'].')');
    $send($workspace);
    [$html, $text] = $last();
    httpCheck(preg_match('#Thanks,<br\s*/?>\s*The \*Acme\* &lt;b&gt;team&lt;/b&gt;</p>#', $html) === 1 && str_contains($html, 'The *Acme* &lt;b&gt;team&lt;/b&gt;') && ! str_contains($html, '<b>team</b>') && ! str_contains($html, '<em>Acme</em>'), 'the html part closes with the sign-off on its own lines, as typed: no markdown and no HTML from it');
    httpCheck(strpos($html, 'See you Tuesday.') < strpos($html, 'Thanks,') && preg_match('#<p [^>]*data-mail-legal[^>]*>Acme, 12 Harbour Road, Halifax NS</p>#', $html) === 1, 'the sign-off comes after the message, and the foot leads with the workspace line');
    httpCheck(str_contains($text, "Thanks,\nThe *Acme* <b>team</b>") && str_contains($text, 'Acme, 12 Harbour Road, Halifax NS'), 'the text part has both, verbatim');
    httpCheck(! str_contains((string) $other->execute(fn () => (new FluentMailMessage)->paragraph('Hi.')->render()), 'Thanks,') && ! str_contains((string) (new FluentMailMessage)->paragraph('Hi.')->render(), 'Halifax'), 'another workspace\'s mail and mail outside a workspace have neither');
    $tenant = (string) $workspace->execute(fn () => (new FluentMailMessage)->as(['name' => 'Alder Studio'])->paragraph('Hi.')->render());
    httpCheck(! str_contains($tenant, 'Thanks,') && ! str_contains($tenant, 'Halifax'), 'a message given its own identity with as() drops the workspace sign-off and foot line');
    [$status, $body] = $call('admin', 'PUT', '', ['sender_name' => 'Acme Dental', 'from_mode' => 'platform', 'reply_to_mode' => 'fixed', 'expected_version' => $body['version']]);
    httpCheck($status === 200 && $body['reply_to_mode'] === 'fixed' && $body['sign_off'] === "Thanks,\nThe *Acme* <b>team</b>" && $body['mailing_address'] !== null, 'a save that leaves them out (the reply-to fix form, an older page) keeps them');
    [$status, $body2] = $call('admin', 'PUT', '', ['sender_name' => 'Acme Dental', 'from_mode' => 'platform', 'reply_to_mode' => 'member', 'sign_off' => str_repeat('x', 501), 'expected_version' => $body['version']]);
    httpCheck($status === 422 && isset($body2['errors']['sign_off']), 'a sign-off over 500 characters is refused');
    [$status, $body] = $call('admin', 'PUT', '', ['sender_name' => 'Acme Dental', 'from_mode' => 'platform', 'reply_to_mode' => 'member', 'sign_off' => '', 'mailing_address' => '  ', 'expected_version' => $body['version']]);
    $send($workspace);
    [$html, $text] = $last();
    httpCheck($status === 200 && $body['sign_off'] === null && $body['mailing_address'] === null && $html === $beforeHtml && $text === $beforeText, 'emptied again, the mail is byte for byte what it was before either was set');

    // Platform mail: an operator's mailing address and credit line over kit.brand's, for the platform's mail; anyone else gets a 404.
    $platform = function (string $who, string $method, array $input = [], string $path = '') use ($app, $people): array {
        Auth::guard('web')->setUser($people[$who]);
        $request = Request::create('https://kit.test/@acme/settings/platform-mail'.$path, $method, $input, server: ['HTTP_ACCEPT' => 'application/json']);
        $request->setUserResolver(fn () => $people[$who]);
        $app->instance('request', $request);
        try {
            $response = $app['router']->dispatch($request);
        } catch (Throwable $error) {
            $response = $app->make(ExceptionHandler::class)->render($request, $error);
        }


        return [$response->getStatusCode(), json_decode((string) $response->getContent(), true)];
    };
    $platformMail = fn (): string => (string) (new FluentMailMessage)->subject('Reset')->paragraph('Hi.')->render();
    $beforePlatform = $platformMail();
    $beforeWorkspaceHtml = $beforeHtml;
    $saved = fn () => DB::table(AdoptableTables::settingsTable())->where('group', 'kit')->where('name', 'mail.platform');
    $visible = fn (string $who): array => array_column($workspace->execute(fn (): array => SettingsSections::visible('workspace', $workspace, new Principal((int) $people[$who]->getKey()), Request::create('https://kit.test/@acme/settings'))), 'key');
    [$status] = $platform('owner', 'GET');
    [$putStatus] = $platform('owner', 'PUT', ['mailing_address' => 'Hijack Street']);
    httpCheck($status === 404 && $putStatus === 404 && $saved()->count() === 0 && ! in_array('platform-mail', $visible('owner'), true) && in_array('email', $visible('owner'), true), 'a workspace owner who is not an operator gets a 404, saves nothing, and never sees the section');
    DB::table('operators')->insert(['actor_id' => $people['member']->getKey()]);
    [$status, $body] = $platform('member', 'GET');
    httpCheck($status === 200 && $body['mailing_address'] === null && $body['credit_text'] === null && ! array_key_exists('credit_url', $body) && $body['default_mailing_address'] === '1 Main St' && $body['default_credit'] === 'Kit, by Acme Ltd.' && $body['contact'] === 'support@acme.test' && $body['legal_name'] === 'Acme Ltd.' && in_array('platform-mail', $visible('member'), true), 'an operator (here a plain member of the workspace) reads it, with what each empty field keeps, and sees the section');
    $landing = $workspace->execute(fn (): array => SettingsSections::grouped(SettingsSections::visible('workspace', $workspace, new Principal((int) $people['member']->getKey()), Request::create('https://kit.test/@acme/settings'))));
    // The kit's own sections each draw their own icon: Email sending the envelope, Platform mail the mailbox. This landing, as the real route lists it to an
    // operator, is the browser job's fixture (tests/fixtures/settings-landing/kit.json); KIT_SETTINGS_LANDING_WRITE=1 rewrites it.
    $icons = array_column(array_merge(...array_column($landing, 'sections')), 'icon', 'key');
    httpCheck(count(array_unique($icons)) === count($icons) && $icons['email'] === 'mail' && $icons['platform-mail'] === 'mailbox', 'an operator\'s settings landing draws each section with its own icon: Email sending the envelope, Platform mail the mailbox (got '.json_encode($icons).')');
    $landingJson = json_encode($landing, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)."\n";
    $landingFixture = dirname(__DIR__).'/tests/fixtures/settings-landing/kit.json';
    if (getenv('KIT_SETTINGS_LANDING_WRITE')) {
        file_put_contents($landingFixture, $landingJson);
    }
    httpCheck(is_file($landingFixture) && file_get_contents($landingFixture) === $landingJson, 'the browser job\'s landing fixture is this landing (tests/fixtures/settings-landing/kit.json)');
    [$status, $body] = $platform('member', 'PUT', ['credit_text' => 'Run by Harbour Ops']);
    httpCheck($status === 422 && str_contains((string) ($body['errors']['credit_text'][0] ?? ''), 'Acme Ltd.') && $saved()->count() === 0, 'a credit line that leaves out the legal name is refused, naming it, and nothing is saved');
    [$status, $body] = $platform('member', 'PUT', ['credit_text' => 'Harbour Ops, run by Acme Ltd.', 'credit_url' => 'https://harbour.example/about']);
    httpCheck($status === 422 && ($body['error'] ?? null) === 'unknown_arguments' && $saved()->count() === 0, 'the credit link is gone: a JSON save that still sends credit_url is refused as an unknown argument');
    [$status, $body] = $platform('member', 'PUT', ['mailing_address' => "PO Box 42\nHalifax NS", 'credit_text' => 'Harbour Ops, run by Acme Ltd.']);
    $html = $platformMail();
    $sender = (string) preg_replace('~^.*<p [^>]*data-mail-sender[^>]*>(.*?)</p>.*$~s', '$1', $html);
    httpCheck($status === 200 && $body['credit_text'] === 'Harbour Ops, run by Acme Ltd.' && ! array_key_exists('credit_url', $body) && trim((string) preg_replace('/\s+/', ' ', strip_tags($sender))) === 'Harbour Ops, run by Acme Ltd. · PO Box 42, Halifax NS' && ! str_contains($sender, '<a') && ! str_contains($html, 'harbour.example') && ! str_contains($html, '1 Main St'), 'a saved address and credit line take the place of kit.brand\'s in platform mail as plain text, read at render time with no reboot');
    $send($workspace);
    [$html, $text] = $last();
    httpCheck(str_contains($html, 'PO Box 42, Halifax NS') && str_contains($text, 'Harbour Ops, run by Acme Ltd. · PO Box 42, Halifax NS') && str_contains($text, 'support@acme.test · Manage your account: '), 'workspace mail carries the platform footer too, in both parts');
    $tenant = (string) (new FluentMailMessage)->as(['name' => 'Alder Studio', 'postal_address' => '9 Alder Lane', 'powered_by' => ['name' => 'Kit', 'url' => null]])->paragraph('Hi.')->render();
    httpCheck(str_contains($tenant, '9 Alder Lane') && ! str_contains($tenant, 'Harbour Ops') && ! str_contains($tenant, 'PO Box 42'), 'a tenant\'s own mail (as()) keeps the tenant\'s footer, not the platform\'s');
    [$status, $body] = $platform('member', 'PUT', ['mailing_address' => '', 'credit_text' => '']);
    $send($workspace);
    [$html] = $last();
    httpCheck($status === 200 && $body['mailing_address'] === null && $body['credit_text'] === null && $platformMail() === $beforePlatform && $html === $beforeWorkspaceHtml, 'saved empty, platform and workspace mail are byte for byte what they were before');
    // The page's credit hint names the legal name and ends the sentence once: "Acme Ltd." already ends in its full stop. Evaluated as the stub has it, in node.
    $stub = (string) file_get_contents(dirname(__DIR__).'/resources/features/settings/pages/Workspace/Settings/PlatformMail/Page.vue.stub');
    $hint = preg_match('/^const creditHint = computed\(\(\) => (.+)\);$/m', $stub, $expression) === 1 ? $expression[1] : '';
    $hints = [];
    foreach (['Acme Ltd.', 'Acme Ltd', ''] as $legal) {
        exec('node -e '.escapeshellarg('const props = { mail: { legal_name: '.json_encode($legal).' } }; process.stdout.write('.$hint.');').' 2>&1', $out, $exit);
        $hints[] = $exit === 0 ? implode("\n", $out) : 'node failed: '.implode(' ', $out);
        $out = [];
    }
    httpCheck($hint !== '' && $hints === ['Who sends the platform’s email. It must name Acme Ltd.', 'Who sends the platform’s email. It must name Acme Ltd.', 'Who sends the platform’s email.'], 'Platform mail\'s credit hint ends with one full stop, whether or not the legal name ends in one (got '.json_encode($hints, JSON_UNESCAPED_UNICODE).')');

    // Send them again: an operator looks up an address and removes one of its stops, recorded in the audit log and fired with the staff source; nobody else can.
    MailSuppressions::forget();
    $events = [];
    Event::listen(MailSuppressed::class, function (MailSuppressed $e) use (&$events): void {
        $events[] = ['suppressed', $e->sender, $e->address, $e->workspace, $e->source, $e->actorId];
    });
    Event::listen(MailUnsuppressed::class, function (MailUnsuppressed $e) use (&$events): void {
        $events[] = ['unsuppressed', $e->sender, $e->address, $e->workspace, $e->source, $e->actorId];
    });
    MailSuppressions::suppress('updates@kit.test', 'Asked@Example.test', null, MailSuppressions::SOURCE_PROVIDER);
    MailSuppressions::suppress('updates@kit.test', 'asked@example.test', 7, MailSuppressions::SOURCE_LINK);
    $member = (int) $people['member']->getKey();
    $audits = fn (): array => DB::table('audit_events')->where('event', 'platform.mail.unsuppressed')->get(['actor_id', 'details'])->map(fn (object $row): array => [(int) $row->actor_id, json_decode((string) $row->details, true)])->all();
    $one = ['address' => 'asked@example.test', 'sender' => 'updates@kit.test', 'workspace' => '7'];
    [$lookStatus] = $platform('owner', 'GET', ['address' => 'asked@example.test']);
    [$sendStatus] = $platform('owner', 'DELETE', $one, '/stops');
    httpCheck($lookStatus === 404 && $sendStatus === 404 && MailSuppressions::suppressed('updates@kit.test', 'asked@example.test', 7) && $audits() === [], 'Send them again: a workspace owner who is not an operator can neither look an address up nor remove its stop (404), and nothing is recorded');
    [$status, $body] = $platform('member', 'GET', ['address' => ' ASKED@example.test ']);
    httpCheck($status === 200 && $body['address'] === 'ASKED@example.test' && array_map(fn (array $stop): array => [$stop['sender'], $stop['workspace']], $body['stops']) === [['updates@kit.test', '7'], ['updates@kit.test', null]], 'an operator looks the address up, case aside, and sees each sender it stopped, newest first, with its workspace (got '.json_encode($body).')');
    [$status] = $platform('member', 'DELETE', $one, '/stops');
    httpCheck($status === 200 && ! MailSuppressions::suppressed('updates@kit.test', 'asked@example.test', 7) && MailSuppressions::suppressed('updates@kit.test', 'asked@example.test'), 'an operator removes that one stop (workspace 7); the platform\'s own stop stays (got '.$status.')');
    httpCheck($audits() === [[$member, ['sender' => 'updates@kit.test', 'address' => 'asked@example.test', 'workspace' => '7']]], 'the removal is recorded in the audit log, with the operator, the sender, the address and the workspace (got '.json_encode($audits()).')');
    httpCheck($events === [['suppressed', 'updates@kit.test', 'asked@example.test', null, 'provider', null], ['suppressed', 'updates@kit.test', 'asked@example.test', '7', 'link', null], ['unsuppressed', 'updates@kit.test', 'asked@example.test', '7', 'staff', $member]], 'MailSuppressed fires for each new stop with its source, and MailUnsuppressed for the removal with the staff source and the operator (got '.json_encode($events).')');
    [$status, $body] = $platform('member', 'DELETE', $one, '/stops');
    httpCheck($status === 404 && ($body['error'] ?? null) === 'suppression_not_found' && count($audits()) === 1 && count($events) === 3, 'removing a stop that is no longer there is refused (suppression_not_found), records nothing and fires nothing');
    [$status, $body] = $platform('member', 'DELETE', [...$one, 'workspace' => null, 'reason' => 'x'], '/stops');
    httpCheck($status === 422 && ($body['error'] ?? null) === 'unknown_arguments' && MailSuppressions::suppressed('updates@kit.test', 'asked@example.test'), 'an argument it does not name is refused, and the stop stays');
    [$status, $body] = $platform('member', 'DELETE', ['address' => 'not an address', 'sender' => 'updates@kit.test'], '/stops');
    httpCheck($status === 422 && isset($body['errors']['address']), 'an address that is not one is refused');
    [$status] = $platform('member', 'DELETE', ['address' => 'asked@example.test', 'sender' => 'updates@kit.test', 'workspace' => ''], '/stops');
    httpCheck($status === 200 && ! MailSuppressions::suppressed('updates@kit.test', 'asked@example.test') && count($events) === 4 && MailSuppressions::stops('asked@example.test') === [], 'an empty workspace is the platform\'s own mail: its stop goes too, and the address holds none');
    httpCheck(MailSuppressions::suppress('updates@kit.test', 'asked@example.test', null, MailSuppressions::SOURCE_STAFF, $member) && ! MailSuppressions::suppress('updates@kit.test', 'ASKED@example.test', null, MailSuppressions::SOURCE_STAFF, $member) && count($events) === 5 && ! MailSuppressions::unsuppress('nobody@kit.test', 'asked@example.test') && count($events) === 5, 'a repeated stop fires nothing more, and nor does removing a stop that was never there');
    // The events fire after the commit: a stop or a removal that rolls back fires nothing, so no listener lifts or blocks the address at a provider for it.
    DB::table('mail_suppressions')->delete();
    $count = count($events);
    DB::beginTransaction();
    MailSuppressions::suppress('updates@kit.test', 'rolled@example.test', null, MailSuppressions::SOURCE_PROVIDER);
    $inside = count($events);
    DB::rollBack();
    httpCheck($inside === $count && count($events) === $count && ! MailSuppressions::suppressed('updates@kit.test', 'rolled@example.test'), 'a stop inside a transaction that rolls back fires no MailSuppressed, neither inside it nor after');
    MailSuppressions::suppress('updates@kit.test', 'rolled@example.test', null, MailSuppressions::SOURCE_PROVIDER);
    DB::beginTransaction();
    MailSuppressions::unsuppress('updates@kit.test', 'rolled@example.test', null, MailSuppressions::SOURCE_STAFF, $member);
    $inside = count($events);
    DB::rollBack();
    httpCheck($inside === $count + 1 && count($events) === $count + 1 && MailSuppressions::suppressed('updates@kit.test', 'rolled@example.test'), 'a removal inside a transaction that rolls back fires no MailUnsuppressed, and the stop stays');
    DB::beginTransaction();
    MailSuppressions::unsuppress('updates@kit.test', 'rolled@example.test', null, MailSuppressions::SOURCE_STAFF, $member);
    $inside = count($events);
    DB::commit();
    httpCheck($inside === $count + 1 && end($events) === ['unsuppressed', 'updates@kit.test', 'rolled@example.test', null, 'staff', $member], 'a removal that commits fires MailUnsuppressed once the commit is done, not before');
    // Send them again whose audit write fails: the removal rolls back and nothing fires.
    MailSuppressions::suppress('updates@kit.test', 'rolled@example.test', null, MailSuppressions::SOURCE_PROVIDER);
    $count = count($events);
    DB::statement('ALTER TABLE audit_events RENAME TO audit_events_away');
    [$status] = $platform('member', 'DELETE', ['address' => 'rolled@example.test', 'sender' => 'updates@kit.test', 'workspace' => ''], '/stops');
    DB::statement('ALTER TABLE audit_events_away RENAME TO audit_events');
    httpCheck($status >= 500 && count($events) === $count && MailSuppressions::suppressed('updates@kit.test', 'rolled@example.test'), 'Send them again whose audit write fails keeps the stop and fires no MailUnsuppressed (got '.$status.')');
    DB::table('mail_suppressions')->delete();
    $threw = '';
    try {
        MailSuppressions::suppress('updates@kit.test', 'asked@example.test', null, '  ');
    } catch (InvalidArgumentException $error) {
        $threw = $error->getMessage();
    }
    httpCheck(str_contains($threw, 'source') && count($events) === $count, 'a stop with no source is refused: every event says where it came from');
    DB::table('mail_suppressions')->delete();
    DB::table('operators')->where('actor_id', $member)->delete();
    [$status] = $platform('member', 'GET');
    httpCheck($status === 404 && ! in_array('platform-mail', $visible('member'), true), 'once no longer an operator, a 404 again and no section');

    // A mail built inside a workspace takes its key from the workspace mail identity, which scopes its "Stop these emails" (MailSuppressions); the platform's own has none.
    httpCheck($workspace->execute(fn (): ?string => (new FluentMailMessage)->workspaceKey) === (string) $workspace->getKey() && (new FluentMailMessage)->workspaceKey === null, 'a workspace\'s mail carries its workspace key for the stop link\'s scope; the platform\'s own carries none');
    // A stop holds when the workspace is renamed: the From name follows the rename, and a stop matches the From address and the workspace, never the name.
    Event::listen(MessageSending::class, [MailSuppressions::class, 'handle']);
    MailSuppressions::forget();
    // `$as`: a brand the mail is sent as (FluentMailMessage::as()), else the workspace mail identity.
    $guest = function (string $to, ?Workspace $in = null, ?array $as = null) use ($app, $workspace): ?Email {
        $before = count($app['mailer']->getSymfonyTransport()->messages());
        ($in ?? $workspace)->execute(fn () => Notification::route('mail', $to)->notifyNow(new class($as) extends BaseNotification
        {
            public function __construct(private ?array $as) {}

            public function via(object $notifiable): array
            {
                return ['mail'];
            }

            public function toMail(object $notifiable): FluentMailMessage
            {
                $mail = (new FluentMailMessage)->external()->subject('Your invoice')->paragraph('Attached.');

                return $this->as === null ? $mail : $mail->as($this->as);
            }
        }));
        $messages = iterator_to_array($app['mailer']->getSymfonyTransport()->messages());

        return count($messages) > $before ? end($messages)->getOriginalMessage() : null;
    };
    // The stop the reader's link records (MailSuppressions' POST): the From address and the workspace the mail carried.
    $before = $guest('payer@example.test')?->getFrom()[0];
    MailSuppressions::suppress((string) $before?->getAddress(), 'payer@example.test', $workspace->getKey());
    httpCheck($guest('payer@example.test') === null, 'the workspace\'s guest mail to the reader who stopped it is skipped');
    $renamedFrom = 'Acme Renamed Dental Group';
    $workspace->update(['name' => $renamedFrom]);
    DB::table('workspace_mail_identities')->where('workspace_id', $workspace->getKey())->update(['sender_name' => null]);
    $after = $guest('other@example.test')?->getFrom()[0];
    httpCheck($before !== null && $after !== null && $after->getAddress() === $before->getAddress() && $after->getName() === $renamedFrom && $after->getName() !== $before->getName(), 'renaming the workspace changes its mail\'s From name, not its From address');
    httpCheck($guest('payer@example.test') === null, 'after the rename, the reader who stopped the workspace\'s mail still gets none of it');
    // The workspace is the sender (CASL), not its From address: once it verifies its own domain, its From changes and the stop still holds.
    $identityRow = DB::table('workspace_mail_identities')->where('workspace_id', $workspace->getKey());
    $kept = (array) (clone $identityRow)->first(['from_mode', 'from_local', 'domain', 'domain_status']);
    (clone $identityRow)->update(['from_mode' => 'domain', 'from_local' => 'billing', 'domain' => 'acme-dental.example', 'domain_status' => 'verified']);
    $moved = $guest('other@example.test')?->getFrom()[0];
    httpCheck($moved?->getAddress() === 'billing@acme-dental.example' && $guest('payer@example.test') === null, 'after the workspace verifies its own domain its From address changes, and the reader who stopped it still gets none of its mail');
    httpCheck($guest('payer@example.test', $other) !== null, 'another workspace\'s guest mail still reaches that reader');
    (clone $identityRow)->update($kept);
    // Mail a workspace sends with as() (a tenant's own brand) is still that workspace's: it takes its key, so the stop holds for it and no other.
    $built = new FluentMailMessage;
    httpCheck($built->workspaceKey === null && $workspace->execute(fn (): ?string => $built->as(['name' => 'Acme Co'])->workspaceKey) === (string) $workspace->getKey() && (new FluentMailMessage)->as(['name' => 'Acme Co'])->workspaceKey === null, 'a mail built outside the workspace and sent as() inside it takes the workspace key; as() outside one has none');
    httpCheck($guest('payer@example.test', null, ['name' => 'Acme Co']) === null && $guest('payer@example.test', $other, ['name' => 'Beta Co']) !== null, 'as() mail from the workspace to the reader who stopped it is skipped; another workspace\'s as() mail on the same From address still goes');
    $workspace->update(['name' => 'Acme']);
    DB::table('mail_suppressions')->delete();
    // kit.mail.stop_scope is for a host without workspaces: with the feature on, mail with no workspace keeps its From address as its sender.
    config(['kit.mail.stop_scope' => 'acme-co']);
    MailSuppressions::suppress('updates@kit.test', 'solo@example.test');
    httpCheck(DB::table('mail_suppressions')->where('address', 'solo@example.test')->pluck('workspace')->all() === [''] && ! MailSuppressions::suppressed('other@kit.test', 'solo@example.test'), 'with the workspaces feature on, kit.mail.stop_scope is ignored: a stop of mail with no workspace names its From address');
    config(['kit.mail.stop_scope' => null]);
    DB::table('mail_suppressions')->delete();

    // A row saved by an earlier release: its credit link (dropped) and a credit line without the legal name each get a kit:preflight warning, until the page is saved again.
    $saved()->delete();
    DB::table(AdoptableTables::settingsTable())->insert(['group' => 'kit', 'name' => 'mail.platform', 'locked' => false, 'payload' => json_encode(['mailing_address' => null, 'credit_text' => 'Run by Harbour Ops', 'credit_url' => 'https://harbour.example/about'])]);
    $warnings = ($app->make('kit.platform-mail-warnings'))();
    httpCheck(count($warnings) === 2 && str_contains($warnings[0], 'saved credit link (https://harbour.example/about)') && str_contains($warnings[1], '"Run by Harbour Ops" leaves out the legal name "Acme Ltd."'), 'a Platform mail row saved by an earlier release warns of its credit link and of a credit line without the legal name');
    $saved()->update(['payload' => json_encode(['mailing_address' => null, 'credit_text' => 'Harbour Ops, run by Acme Ltd.'])]);
    httpCheck(($app->make('kit.platform-mail-warnings'))() === [], 'saved again with the legal name and no link, no warning');
    $saved()->delete();

    httpCheck(Workspace::current() === null, 'no tenant context leaks out of the checks');
    echo "Workspace mail identity checks on SQLite memory: router dispatch, a fake provider, mail only to the array transport.\n";
} catch (Throwable $error) {
    fwrite(STDERR, (string) $error."\n");
    exit(1);
}
