<?php

// Security mail on a synthetic app (SQLite memory, notifications faked, so nothing is sent): the account owner is told when their password,
// two-factor setup, recovery codes or passkeys change, and the old address is told when the email address changes. The mail is security mail
// (no manage link), says when and from where, and offers a password reset. kit.security_mail off sends none; a failing mailer never stops the change.
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Bus\BusServiceProvider;
use Illuminate\Cache\CacheServiceProvider;
use Illuminate\Config\Repository;
use Illuminate\Container\Container;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Contracts\Notifications\Dispatcher;
use Illuminate\Database\DatabaseServiceProvider;
use Illuminate\Events\EventServiceProvider;
use Illuminate\Filesystem\FilesystemServiceProvider;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Http\Request;
use Illuminate\Mail\MailServiceProvider;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Notifications\NotificationServiceProvider;
use Illuminate\Queue\QueueServiceProvider;
use Illuminate\Routing\RoutingServiceProvider;
use Illuminate\Session\SessionServiceProvider;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Facade;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Illuminate\Translation\TranslationServiceProvider;
use Illuminate\Validation\ValidationServiceProvider;
use Illuminate\View\ViewServiceProvider;
use Laravel\Fortify\Events\PasswordUpdatedViaController;
use Monolog\Handler\NullHandler;
use Symfony\Component\HttpFoundation\Response;
use Tey\Kit\Features\Core\Kit;
use Tey\Kit\Features\SessionUi\Account\SecurityLog;
use Tey\Kit\Features\SessionUi\Fortify\UpdateProfile;
use Tey\Kit\Features\SessionUi\Models\SecurityEvent;
use Tey\Kit\Features\SessionUi\Notifications\SecurityNotice;

$loader = require $argv[1];
$loader->addPsr4('Tey\\Kit\\', dirname(__DIR__).'/src', true);

function securityCheck(bool $ok, string $message): void
{
    if (! $ok) {
        throw new RuntimeException($message);
    }
    echo 'PASS '.$message."\n";
}

class SecurityUser extends Authenticatable
{
    use Notifiable;

    protected $table = 'users';

    protected $guarded = [];
}

/** A user model that verifies email: a changed address is unconfirmed until its link is followed. */
class VerifyingSecurityUser extends SecurityUser implements Illuminate\Contracts\Auth\MustVerifyEmail {}

$root = sys_get_temp_dir().'/kit-security-mail-'.bin2hex(random_bytes(6));
mkdir($root.'/storage/framework/views', 0777, true);
file_put_contents($root.'/composer.json', '{"autoload":{"psr-4":{"App\\\\":"app/"}}}');
register_shutdown_function(fn () => exec('rm -rf '.escapeshellarg($root)));

try {
    $app = new Application($root);
    Container::setInstance($app);
    $kit = require dirname(__DIR__).'/config/kit.php';
    $app->instance('config', new Repository([
        'app' => ['name' => 'Northwind', 'url' => 'https://acme.test', 'locale' => 'en', 'fallback_locale' => 'en', 'key' => 'base64:'.base64_encode(random_bytes(32)), 'cipher' => 'AES-256-CBC'],
        'kit' => [...$kit, 'models' => ['user' => SecurityUser::class]],
        'database' => ['default' => 'testing', 'connections' => ['testing' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']]],
        'view' => ['paths' => [], 'compiled' => $root.'/storage/framework/views'],
        'mail' => ['default' => 'array', 'mailers' => ['array' => ['transport' => 'array']], 'from' => ['address' => 'platform@acme.test', 'name' => 'Northwind']],
        'session' => ['driver' => 'array', 'lifetime' => 120, 'cookie' => 's', 'path' => '/', 'domain' => null, 'secure' => false, 'http_only' => true, 'same_site' => 'lax', 'expire_on_close' => false, 'encrypt' => false, 'lottery' => [0, 100]],
        'cache' => ['default' => 'array', 'stores' => ['array' => ['driver' => 'array']], 'prefix' => ''],
        'logging' => ['default' => 'null', 'channels' => ['null' => ['driver' => 'monolog', 'handler' => NullHandler::class]]],
    ]));
    Facade::clearResolvedInstances();
    Facade::setFacadeApplication($app);
    // The security log's model, as SessionUiProvider::register() names it (this harness boots no feature provider).
    Kit::defaults(['security_event' => SecurityEvent::class], []);
    foreach ([EventServiceProvider::class, FilesystemServiceProvider::class, DatabaseServiceProvider::class, RoutingServiceProvider::class, TranslationServiceProvider::class, ViewServiceProvider::class, MailServiceProvider::class, NotificationServiceProvider::class, BusServiceProvider::class, QueueServiceProvider::class, ValidationServiceProvider::class, SessionServiceProvider::class, CacheServiceProvider::class] as $provider) {
        $app->register($provider);
    }
    $app->singleton(ExceptionHandler::class, fn () => new class implements ExceptionHandler
    {
        public array $reported = [];

        public function report(Throwable $e): void
        {
            $this->reported[] = $e->getMessage();
        }

        public function shouldReport(Throwable $e): bool
        {
            return true;
        }

        public function render($request, Throwable $e): Response
        {
            throw $e;
        }

        public function renderForConsole($output, Throwable $e): void {}
    });
    $app->boot();
    $request = Request::create('https://acme.test/me', 'PUT', server: ['REMOTE_ADDR' => '203.0.113.9', 'HTTP_USER_AGENT' => 'Synthetic/1.0']);
    $app->instance('request', $request);
    $app['router']->get('forgot-password', fn () => '')->name('password.request');
    $app['router']->getRoutes()->refreshNameLookups();
    Schema::create('users', function ($t): void {
        $t->id();
        $t->string('name');
        $t->string('email')->unique();
        $t->timestamp('email_verified_at')->nullable();
        $t->string('password')->nullable();
        $t->timestamps();
    });
    foreach (glob(dirname(__DIR__).'/database/migrations/session-ui/*security_events*.php') as $stub) {
        (require $stub)->up();
    }
    $ada = SecurityUser::create(['name' => 'Ada', 'email' => 'ada@example.test']);
    // Everything the faked dispatcher holds, as [to, type, new email]: 'user' for the account, else the routed address.
    $sentNotices = function (): array {
        $out = [];
        foreach ((fn () => $this->notifications)->call(Notification::getFacadeRoot()) as $byKey) {
            foreach ($byKey as $entries) {
                foreach ($entries[SecurityNotice::class] ?? [] as $entry) {
                    $out[] = [$entry['notifiable'] instanceof AnonymousNotifiable ? $entry['notifiable']->routes['mail'] : 'user', $entry['notification']->type, $entry['notification']->newEmail];
                }
            }
        }

        return $out;
    };

    Notification::fake();
    foreach (array_keys(SecurityNotice::MESSAGES) as $type) {
        if ($type !== 'email_changed') {
            SecurityLog::record($ada->id, $type, $request);
        }
    }
    $sent = Notification::sent($ada, SecurityNotice::class)->map(fn (SecurityNotice $n) => $n->type)->all();
    securityCheck($sent === ['password_changed', 'two_factor_confirmed', 'two_factor_disabled', 'recovery_codes_regenerated', 'passkey_added', 'passkey_removed', 'device_signed_out'], 'each security change is mailed to the account owner, a signed-out device too');
    securityCheck(DB::table('kit_security_events')->where('user_id', $ada->id)->count() === 7, 'and is still written to the security log');

    // A device signed out from this one: the log names that device (its browser and platform, its network's prefix); the mail never does, only when and
    // from where the sign-out came (this request).
    Notification::fake();
    SecurityLog::record($ada->id, 'device_signed_out', $request, ['agent' => 'Safari on iOS', 'ip' => '198.51.100.0/24']);
    $row = DB::table('kit_security_events')->where('user_id', $ada->id)->latest('id')->first();
    securityCheck($row->type === 'device_signed_out' && $row->agent === 'Safari on iOS' && $row->ip === '198.51.100.0/24' && SecurityLog::describeAgent($row->agent) === 'Safari on iOS' && SecurityLog::LABELS['device_signed_out'] === 'Signed out a device', 'a signed-out device is logged as "Signed out a device" with its own browser, platform and network, shown as they are');
    $notice = Notification::sent($ada, SecurityNotice::class)->first();
    $html = (string) preg_replace('/ style="[^"]*"/', '', (string) $notice->toMail($ada)->render());
    securityCheck($notice->type === 'device_signed_out' && $notice->ip === '203.0.113.9' && $notice->agent === 'Synthetic/1.0' && str_contains($html, 'A device signed in to your Northwind account was signed out') && ! str_contains($html, 'Safari') && ! str_contains($html, '198.51.100'), 'its mail says a device was signed out, from this request\'s address and browser, and never names the device');
    $message = $notice->toMail($ada);
    $text = (string) app(Illuminate\Mail\Markdown::class)->renderText($message->markdown, $message->data());
    securityCheck(! str_contains($text, '**') && ! str_contains($text, '*') && preg_match('/^When: \S/m', $text) === 1 && preg_match('/^IP address: 203\.0\.113\.9$/m', $text) === 1 && preg_match('/^Browser: Synthetic\/1\.0$/m', $text) === 1, 'its text part is clean plain text: "When: …", "IP address: …" and "Browser: …" each on a line, no Markdown asterisks');
    securityCheck(str_starts_with((string) $message->preheaderText, 'This happened ') && str_contains((string) $message->preheaderText, 'reset your password'), 'it has preview text: when it happened, and what to do if it wasn\'t them');
    securityCheck(SecurityLog::describeAgent('Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X) AppleWebKit/605.1.15 Version/18.0 Mobile/15E148 Safari/604.1') === 'Safari on iOS' && SecurityLog::describeAgent('Safari on iOS (spoofed)') === 'Browser', 'a raw user agent is still read; only the kit\'s own exact readings pass through');

    Notification::fake();
    SecurityLog::record($ada->id, 'sign_in', $request);
    SecurityLog::record($ada->id, 'failed_sign_in', $request);
    SecurityLog::record($ada->id, 'two_factor_enabled', $request);
    securityCheck($sentNotices() === [], 'a sign-in, a failed sign-in and an unconfirmed two-factor setup send no mail');

    Notification::fake();
    (new UpdateProfile)->update($ada, ['name' => 'Ada', 'email' => 'ada@new.test']);
    $routed = $sentNotices();
    securityCheck(in_array(['ada@example.test', 'email_changed', 'ada@new.test'], $routed, true) && ! in_array(['user', 'email_changed', 'ada@new.test'], $routed, true), 'an email change is mailed to the old address, naming the new one');
    securityCheck(session('account_notice') === 'Your email address changed. Sign in with the new address from now on.' && $ada->fresh()->email === 'ada@new.test', 'for a user model without MustVerifyEmail the page says only that the address changed: no link is sent and nothing waits on one');
    Notification::fake();
    $grace = VerifyingSecurityUser::create(['name' => 'Grace', 'email' => 'grace@example.test', 'email_verified_at' => now()]);
    (new UpdateProfile)->update($grace, ['name' => 'Grace', 'email' => 'grace@new.test']);
    securityCheck(session('account_notice') === 'Your email address changed. We sent a link to the new address; until you confirm it, your access is limited.' && $grace->fresh()->email_verified_at === null && Notification::sent($grace, Illuminate\Auth\Notifications\VerifyEmail::class)->count() === 1, 'with MustVerifyEmail the address is unconfirmed, a link goes to the new address, and the page says so');

    $mail = (new SecurityNotice('password_changed', 'Fri, Nov 6, 2026 11:00 AM UTC', '203.0.113.9', 'Synthetic/1.0'))->toMail($ada);
    $html = (string) preg_replace('/ style="[^"]*"/', '', (string) $mail->render());
    securityCheck($mail->subject === 'Your Northwind password was changed' && str_contains($html, '203.0.113.9') && str_contains($html, 'Synthetic/1.0') && str_contains($html, 'Fri, Nov 6, 2026'), 'the mail says what changed, when and from where');
    securityCheck(str_contains($html, '>Reset password<') && str_contains($html, 'https://acme.test/forgot-password') && ! str_contains($html, 'Manage notifications'), 'it offers a password reset and, as security mail, has no manage link');

    // A first password is set, not changed: no "your password was changed" mail, whether the account had none or was marked with awaitFirstPassword().
    // The user state table, created under its 0.17 name and renamed as the package's migrations do.
    if (! Schema::hasTable('user_state')) {
        foreach (glob(dirname(__DIR__).'/database/migrations/session-ui/{*create_kit_user_state_table,*rename_session_ui_tables}.php', GLOB_BRACE) as $migration) {
            (require $migration)->up();
        }
    }
    if (! $app['events']->hasListeners(PasswordReset::class)) {
        SecurityLog::listen($app['events']);
    }
    $types = fn (int $id): array => DB::table('kit_security_events')->where('user_id', $id)->orderBy('id')->pluck('type')->all();
    $resetTo = function (SecurityUser $user, string $password): void {
        $user->forceFill(['password' => 'hashed:'.$password])->save();
        event(new PasswordReset($user));
    };

    Notification::fake();
    $invitee = SecurityUser::create(['name' => 'Ivy', 'email' => 'ivy@example.test', 'password' => null]);
    $resetTo($invitee, 'first-password-1');
    securityCheck($sentNotices() === [] && $types($invitee->id) === ['password_set'], 'an account with no password setting its first one is logged as password_set and mailed nothing');
    $resetTo($invitee, 'second-password-2');
    securityCheck(Notification::sent($invitee, SecurityNotice::class)->map(fn (SecurityNotice $n) => $n->type)->all() === ['password_changed'], 'its next password change is mailed as a change');

    Notification::fake();
    $owner = SecurityUser::create(['name' => 'Owen', 'email' => 'owen@example.test', 'password' => 'unusable-'.bin2hex(random_bytes(24))]);
    SecurityLog::awaitFirstPassword($owner);
    $resetTo($owner, 'chosen-password-1');
    securityCheck($sentNotices() === [] && $types($owner->id) === ['password_set'], 'an owner provisioned with a random password and marked awaitFirstPassword() sets the first one without a mail');
    $resetTo($owner, 'chosen-password-2');
    securityCheck(Notification::sent($owner, SecurityNotice::class)->map(fn (SecurityNotice $n) => $n->type)->all() === ['password_changed'], 'the mark is cleared by that first set: the next change is mailed');

    Notification::fake();
    $kept = SecurityUser::create(['name' => 'Kim', 'email' => 'kim@example.test', 'password' => 'hashed:existing']);
    $resetTo($kept, 'new-password-1');
    securityCheck(Notification::sent($kept, SecurityNotice::class)->count() === 1 && $types($kept->id) === ['password_changed'], 'an account that had a password, unmarked, is still mailed on a reset');

    // Two requests in one process, as a long-lived worker (Octane) runs them, forgetting scoped instances between them. Each loads its own model of the user.
    // The first sets an account's first password with no password event (a seeder, an admin tool); the second is the person's real change, which is mailed.
    Notification::fake();
    $seeded = SecurityUser::create(['name' => 'Sam', 'email' => 'sam@example.test', 'password' => null]);
    $app['router']->put('seed-password/{id}', function (string $id) {
        SecurityUser::query()->findOrFail($id)->forceFill(['password' => 'hashed:seeded'])->save();

        return '';
    });
    $app['router']->put('user/password/{id}', function (string $id) {
        $user = SecurityUser::query()->findOrFail($id);
        $user->forceFill(['password' => 'hashed:chosen'])->save();
        event(new PasswordUpdatedViaController($user));

        return '';
    });
    foreach (['seed-password', 'user/password'] as $path) {
        $app->forgetScopedInstances();
        $app->instance('request', $call = Request::create("https://acme.test/{$path}/{$seeded->id}", 'PUT', server: ['REMOTE_ADDR' => '203.0.113.9']));
        $app['router']->dispatch($call);
    }
    $app->instance('request', $request);
    securityCheck(Notification::sent($seeded, SecurityNotice::class)->map(fn (SecurityNotice $n) => $n->type)->all() === ['password_changed'] && $types($seeded->id) === ['password_changed'], 'a first password set without its event in one request does not make the next request\'s change a silent password_set');
    // The same model object reused: a first password saved with no event, then a real change on that object with its event, is still a change.
    Notification::fake();
    $reused = SecurityUser::create(['name' => 'Ria', 'email' => 'ria@example.test', 'password' => null]);
    $reused->forceFill(['password' => 'hashed:seeded'])->save();
    $reused->forceFill(['password' => 'hashed:chosen'])->save();
    event(new PasswordUpdatedViaController($reused));
    securityCheck(Notification::sent($reused, SecurityNotice::class)->map(fn (SecurityNotice $n) => $n->type)->all() === ['password_changed'] && $types($reused->id) === ['password_changed'], 'a first password saved without its event, then a real change on the same model object, is logged and mailed as a change');

    Notification::fake();
    config(['kit.security_mail' => false]);
    SecurityLog::record($ada->id, 'password_changed', $request);
    securityCheck($sentNotices() === [], 'kit.security_mail off sends no security mail');
    config(['kit.security_mail' => true]);

} catch (Throwable $error) {
    fwrite(STDERR, (string) $error."\n");
    exit(1);
}

// A mailer that fails is reported (scrubbed); the change it describes is still logged.
try {
    $before = DB::table('kit_security_events')->count();
    $app->instance(Dispatcher::class, new class implements Dispatcher
    {
        public function send($notifiables, $notification): void
        {
            throw new RuntimeException('transport down');
        }

        public function sendNow($notifiables, $notification, ?array $channels = null): void
        {
            throw new RuntimeException('transport down');
        }
    });
    Facade::clearResolvedInstances();
    SecurityLog::record($ada->id, 'passkey_added', $request);
    $handler = $app->make(ExceptionHandler::class);
    securityCheck(DB::table('kit_security_events')->count() === $before + 1 && $handler->reported !== [] && str_contains(end($handler->reported), 'could not be sent') && ! str_contains(implode(' ', $handler->reported), '203.0.113.9'), 'a failing mailer is reported (scrubbed) and the change is still logged');
    echo "Security mail checks on SQLite memory with faked notifications: nothing is sent.\n";
} catch (Throwable $error) {
    fwrite(STDERR, (string) $error."\n");
    exit(1);
}
