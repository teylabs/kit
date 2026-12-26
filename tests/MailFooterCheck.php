<?php

// The mail footer on a synthetic app booted as a host boots it (core, branded mail on, SQLite file), with an invented operator (Acme Ltd., 1 Main St): the kit
// names none. Real notifications go to the array transport; the "Stop these emails" link is followed through the HTTP kernel. Covered: the footer's two lines
// for each recipient type, commercial mail and Sent for; the stop link's signature, its confirm page and the suppression it records; the mailer skipping a stopped
// send and nothing else; the suppression table's migration and rollback; and, in production, mail refused for each missing operator field and for a credit
// without the legal name, with /up and kit:preflight's probe naming the same, while private mode still sends. No mail client, provider or network.
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Auth\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Http\Request;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification as Notify;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\Mime\Email;
use Tey\Kit\Brand;
use Tey\Kit\Features\Core\Deploy\HealthChecks;
use Tey\Kit\Features\FeaturesServiceProvider;
use Tey\Kit\Features\SessionUi\Notifications\AccountMail;
use Tey\Kit\Mail\FluentMailMessage;
use Tey\Kit\Mail\MailStopped;
use Tey\Kit\Mail\MailSuppressed;
use Tey\Kit\Mail\MailSuppressions;

$loader = require $argv[1];
$loader->addPsr4('Tey\\Kit\\', dirname(__DIR__).'/src', true);

function footerCheck(bool $ok, string $message): void
{
    if (! $ok) {
        throw new RuntimeException($message);
    }
    echo 'PASS '.$message."\n";
}

/** One message, built by the test: `$compose` sets the recipient type, Sent for, commercial and the sender. */
final class FooterNote extends Notification
{
    public function __construct(private readonly Closure $compose) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): FluentMailMessage
    {
        return ($this->compose)((new FluentMailMessage)->subject('Invoice INV-12')->paragraph('Brooks Paving sent you invoice INV-12.')->button('View the invoice', 'https://acme.test/i/12'));
    }
}

$root = sys_get_temp_dir().'/kit-mail-footer-'.bin2hex(random_bytes(8));
register_shutdown_function(fn () => exec('rm -rf '.escapeshellarg($root)));
foreach (['bootstrap/cache', 'storage/framework/views', 'storage/framework/cache', 'storage/logs', 'config', 'database/migrations', 'public'] as $dir) {
    mkdir($root.'/'.$dir, 0700, true);
}
touch($root.'/database/database.sqlite');
file_put_contents($root.'/composer.json', '{"autoload":{"psr-4":{"App\\\\":"app/"}}}');
file_put_contents($root.'/database/migrations/0001_01_01_000000_create_users_table.php', "<?php\n\nreturn new class extends Illuminate\\Database\\Migrations\\Migration\n{\n    public function up(): void\n    {\n        Illuminate\\Support\\Facades\\Schema::create('users', fn (\$t) => \$t->id());\n    }\n\n    public function down(): void\n    {\n        Illuminate\\Support\\Facades\\Schema::drop('users');\n    }\n};\n");
$operator = ['legal_name' => 'Acme Ltd.', 'postal_address' => '1 Main St', 'support_email' => 'support@acme.test', 'mail_from_address' => 'updates@acme.test', 'manage_url' => '/me'];
file_put_contents($root.'/config/brand.php', '<?php return '.var_export($operator, true).';');
file_put_contents($root.'/config/kit.php', '<?php return '.var_export(['features' => ['core'], 'brand_mail' => true, 'models' => ['user' => User::class]], true).';');
file_put_contents($root.'/config/database.php', '<?php return '.var_export(['default' => 'kit', 'migrations' => ['table' => 'migrations'], 'connections' => ['kit' => ['driver' => 'sqlite', 'database' => $root.'/database/database.sqlite', 'prefix' => '', 'foreign_key_constraints' => false]]], true).';');
file_put_contents($root.'/config/cache.php', "<?php return ['default' => 'array', 'stores' => ['array' => ['driver' => 'array']]];");
file_put_contents($root.'/config/mail.php', "<?php return ['default' => 'array', 'mailers' => ['array' => ['transport' => 'array']], 'from' => ['address' => 'updates@acme.test', 'name' => 'Acme'], 'markdown' => ['theme' => 'default', 'paths' => []]];");
file_put_contents($root.'/config/app.php', '<?php return '.var_export(['name' => 'Acme', 'env' => 'testing', 'url' => 'https://acme.test', 'key' => 'base64:'.base64_encode(random_bytes(32)), 'cipher' => 'AES-256-CBC', 'locale' => 'en', 'fallback_locale' => 'en'], true).';');

try {
    $app = Application::configure($root)->withMiddleware(fn ($m) => null)->withExceptions(fn ($e) => null)->withProviders([FeaturesServiceProvider::class])->create();
    $console = $app->make(Kernel::class);
    $console->bootstrap();
    // What an app's routing provider does after every provider has loaded its routes (the kit's included).
    $app['router']->getRoutes()->refreshNameLookups();
    footerCheck($console->call('migrate', ['--force' => true]) === 0 && Schema::hasTable('mail_suppressions'), 'core\'s migration creates mail_suppressions');
    footerCheck(array_column(Schema::getColumns('mail_suppressions'), 'name') === ['id', 'sender', 'workspace', 'address', 'created_at'] && ! Schema::hasColumn('mail_suppressions', 'workspace_id'), 'a suppression names a sender (From address and workspace, never the From name) and an address, and no tenant row');
    $console->call('migrate:rollback', ['--force' => true]);
    footerCheck(! Schema::hasTable('mail_suppressions'), 'rolled back, the table is gone');
    // An app's own table of that name (a bounce list) is never taken over: migrate refuses, naming it, and leaves the app's table and rows alone.
    Schema::create('mail_suppressions', fn ($t) => [$t->id(), $t->string('email')]);
    DB::table('mail_suppressions')->insert(['email' => 'bounced@example.test']);
    try {
        $refusal = $console->call('migrate', ['--force' => true]) === 0 ? '' : 'nonzero';
    } catch (Throwable $error) {
        $refusal = $error->getMessage();
    }
    footerCheck(str_contains($refusal, 'mail_suppressions table already exists without exactly the kit\'s columns') && DB::table('mail_suppressions')->pluck('email')->all() === ['bounced@example.test'], 'an app\'s own mail_suppressions table is refused by name and kept with its rows');
    $migration = require dirname(__DIR__).'/database/migrations/core/2026_12_25_000103_create_mail_suppressions_table.php';
    $migration->down();
    footerCheck(DB::table('mail_suppressions')->pluck('email')->all() === ['bounced@example.test'], 'the rollback drops only the kit\'s own table: the app\'s stays, with its rows');
    Schema::drop('mail_suppressions');
    // A table with the kit's columns plus one more is not the kit's either.
    $migration->up();
    Schema::table('mail_suppressions', fn ($t) => $t->string('reason')->nullable());
    try {
        $migration->up();
        $extra = '';
    } catch (Throwable $error) {
        $extra = $error->getMessage();
    }
    footerCheck(str_contains($extra, 'without exactly the kit\'s columns'), 'a table with one column more than the kit\'s is refused too, never adopted');
    Schema::drop('mail_suppressions');
    // Exactly the kit's columns (its migration's row lost, say) is the kit's own: adopted with its rows.
    $migration->up();
    DB::table('mail_suppressions')->insert([['sender' => 'kept@acme.test', 'workspace' => '', 'address' => 'kept@example.test'], ['sender' => 'old@acme.test', 'workspace' => '5', 'address' => 'kept@example.test']]);
    $console->call('migrate', ['--force' => true]);
    footerCheck(DB::table('mail_suppressions')->where('sender', 'kept@acme.test')->exists(), 'a table with exactly the kit\'s columns is adopted, with its rows');
    footerCheck(in_array(['workspace', 'address'], array_column(Schema::getIndexes('mail_suppressions'), 'columns'), true) && MailSuppressions::suppressed('new@acme.test', 'kept@example.test', 5) && MailSuppressions::suppressed('kept@acme.test', 'kept@example.test') && ! MailSuppressions::suppressed('new@acme.test', 'kept@example.test'), 'the index migration indexes stops by workspace and address, and a stop recorded before it holds: a workspace\'s under a new From address, the platform\'s under its own');
    DB::table('mail_suppressions')->delete();
    MailSuppressions::forget();
    footerCheck(Schema::hasTable('mail_suppressions') && $app['router']->has(MailSuppressions::ROUTE), 'migrated again, and the stop route is registered with branded mail');

    $transport = fn () => $app['mailer']->getSymfonyTransport();
    $send = function (Closure $compose, string|array $to = 'client@example.test') use ($transport): ?Email {
        $before = count($transport()->messages());
        Notify::route('mail', $to)->notifyNow(new FooterNote($compose));
        $messages = iterator_to_array($transport()->messages());

        return count($messages) > $before ? end($messages)->getOriginalMessage() : null;
    };
    $line = fn (Email $mail, string $attr): string => trim((string) preg_replace('/\s+/', ' ', html_entity_decode(strip_tags((string) preg_replace('~^.*<p [^>]*'.$attr.'[^>]*>(.*?)</p>.*$~s', '$1', (string) $mail->getHtmlBody())))));
    $all = '';

    // An account holder: "{support} · Manage your account", then the credit and the address; the default credit is "{name}, by {legal name}".
    $mail = $send(fn (FluentMailMessage $m) => $m);
    $all .= $mail->getHtmlBody().$mail->getTextBody();
    footerCheck($line($mail, 'data-mail-links') === 'support@acme.test · Manage your account' && str_contains((string) $mail->getHtmlBody(), 'href="mailto:support@acme.test">support@acme.test</a>') && str_contains((string) $mail->getHtmlBody(), 'href="https://acme.test/me"'), 'account mail: line 1 is the support address as its own link text and "Manage your account" on app.url');
    footerCheck($line($mail, 'data-mail-sender') === 'Acme, by Acme Ltd. · 1 Main St' && str_contains((string) $mail->getTextBody(), "support@acme.test · Manage your account: https://acme.test/me\nAcme, by Acme Ltd. · 1 Main St"), 'account mail: line 2 is "Acme, by Acme Ltd. · 1 Main St", in the html and the text part');
    footerCheck(! str_contains((string) $mail->getHtmlBody(), '©') && ! $mail->getHeaders()->has('List-Unsubscribe') && ! $mail->getHeaders()->has('List-Unsubscribe-Post'), 'no product line above it, and account mail has neither List-Unsubscribe header');

    // A guest: "Stop these emails", a signed link swapped in as the message is sent, with List-Unsubscribe; Sent for leads line 2.
    $mail = $send(fn (FluentMailMessage $m) => $m->external()->sentFor('Brooks Paving'));
    $all .= $mail->getHtmlBody().$mail->getTextBody();
    preg_match('~href="(https://acme\.test/mail/stop\?[^"]+)">Stop these emails</a>~', html_entity_decode((string) $mail->getHtmlBody()), $stop);
    $url = $stop[1] ?? '';
    footerCheck($line($mail, 'data-mail-links') === 'support@acme.test · Stop these emails' && $url !== '' && ! str_contains((string) $mail->getHtmlBody().$mail->getTextBody(), Brand::MAIL_STOP) && ! str_contains((string) $mail->getHtmlBody(), 'Manage your account'), 'guest mail: line 1 is the support address and "Stop these emails", its link signed at send time, never "Manage your account"');
    footerCheck(str_contains((string) $mail->getTextBody(), 'Stop these emails: '.$url) && $mail->getHeaders()->getHeaderBody('List-Unsubscribe') === '<'.$url.'>' && $mail->getHeaders()->getHeaderBody('List-Unsubscribe-Post') === 'List-Unsubscribe=One-Click', 'the text part carries the same link, and List-Unsubscribe is the signed https link alone (no mailto to the support address), with one-click POST');
    footerCheck($line($mail, 'data-mail-sender') === 'Sent for Brooks Paving Acme, by Acme Ltd. · 1 Main St' && preg_match('~<span class="footer-part footer-lead" style="[^"]*\bdisplay: block;[^"]*">Sent for Brooks Paving</span>~', (string) $mail->getHtmlBody()) === 1 && str_contains((string) $mail->getTextBody(), 'Sent for Brooks Paving · Acme, by Acme Ltd. · 1 Main St'), 'Sent for leads line 2: on a line of its own above "Acme, by Acme Ltd. · 1 Main St" in the html, "Sent for Brooks Paving · Acme, by Acme Ltd. · 1 Main St" in the text part');

    // On an http app.url the signed link is no List-Unsubscribe: RFC 8058's one-click needs https. The footer link still works.
    config(['app.url' => 'http://acme.test']);
    $plain = $send(fn (FluentMailMessage $m) => $m->external(), 'http-only@example.test');
    config(['app.url' => 'https://acme.test']);
    footerCheck($plain !== null && str_contains((string) $plain->getHtmlBody(), 'http://acme.test/mail/stop?') && ! $plain->getHeaders()->has('List-Unsubscribe') && ! $plain->getHeaders()->has('List-Unsubscribe-Post'), 'on an http app.url the footer keeps its stop link, and the message has no List-Unsubscribe: it is https only');

    // Transactional mail (an invoice the reader is owed): the support address and "Stop these emails" (CASL 6(6) lifts consent, not the unsubscribe mechanism).
    $mail = $send(fn (FluentMailMessage $m) => $m->recipient(FluentMailMessage::TRANSACTIONAL)->sentFor('Brooks Paving'), 'owed@example.test');
    footerCheck($line($mail, 'data-mail-links') === 'support@acme.test · Stop these emails' && str_contains((string) $mail->getTextBody(), 'Stop these emails: https://acme.test/mail/stop?') && str_starts_with((string) $mail->getHeaders()->getHeaderBody('List-Unsubscribe'), '<https://acme.test/mail/stop?') && $line($mail, 'data-mail-sender') === 'Sent for Brooks Paving Acme, by Acme Ltd. · 1 Main St', 'transactional mail: line 1 keeps the support address and a signed "Stop these emails" (with List-Unsubscribe), line 2 the legal name and address');
    foreach ([fn (FluentMailMessage $m) => $m->recipient(FluentMailMessage::TRANSACTIONAL)->commercial(), fn (FluentMailMessage $m) => $m->commercial()->recipient(FluentMailMessage::TRANSACTIONAL)] as $order => $build) {
        $threw = '';
        try {
            $build(new FluentMailMessage);
        } catch (LogicException $error) {
            $threw = $error->getMessage();
        }
        footerCheck(str_contains($threw, 'never transactional'), 'commercial mail can\'t be transactional, whichever is set first ('.$order.')');
    }
    footerCheck(! method_exists(FluentMailMessage::class, 'despiteStop') && str_contains((string) rescue(fn () => (new FluentMailMessage)->recipient('everyone'), fn (Throwable $e): string => $e->getMessage(), false), 'account, guest, requested or transactional'), 'there is no despiteStop() escape hatch, and an unknown recipient type is refused, naming the four');

    // Mail the reader asked for: only the support address.
    $mail = $send(fn (FluentMailMessage $m) => $m->recipient(FluentMailMessage::REQUESTED));
    footerCheck($line($mail, 'data-mail-links') === 'support@acme.test' && ! $mail->getHeaders()->has('List-Unsubscribe') && ! $mail->getHeaders()->has('List-Unsubscribe-Post'), 'requested mail (a sign-in code): line 1 is only the support address, and neither List-Unsubscribe header');

    // Commercial account mail: "Unsubscribe", the signed stop link.
    $mail = $send(fn (FluentMailMessage $m) => $m->commercial());
    footerCheck($line($mail, 'data-mail-links') === 'support@acme.test · Manage your account · Unsubscribe' && preg_match('~href="https://acme\.test/mail/stop\?[^"]+">Unsubscribe</a>~', (string) $mail->getHtmlBody()) === 1 && $mail->getHeaders()->has('List-Unsubscribe'), 'commercial mail adds "Unsubscribe", the signed stop link');
    $mail = $send(fn (FluentMailMessage $m) => $m->commercial('https://acme.test/preferences'));
    footerCheck(str_contains((string) $mail->getHtmlBody(), 'href="https://acme.test/preferences">Unsubscribe</a>'), 'commercial mail with its own unsubscribe URL links there');


    $recorded = [];
    Event::listen(MailSuppressed::class, function (MailSuppressed $event) use (&$recorded): void {
        $recorded[] = [$event->sender, $event->address, $event->workspace, $event->source];
    });
    // The stop link: a page that asks first (a link scanner's GET stops nothing), its button records, a changed link is refused.
    $http = $app->make(HttpKernel::class);
    $response = $http->handle(Request::create($url));
    footerCheck($response->getStatusCode() === 200 && str_contains((string) $response->getContent(), 'Stop these emails?') && str_contains((string) $response->getContent(), 'updates@acme.test will stop emailing client@example.test') && DB::table('mail_suppressions')->count() === 0, 'GET on the stop link asks first, naming the sender and the address, and records nothing');
    footerCheck(substr_count((string) $response->getContent(), '<button') === 1 && $response->headers->get('Referrer-Policy') === 'no-referrer' && str_contains((string) $response->headers->get('Cache-Control'), 'no-store'), 'the page has one confirm button, and is never cached or sent on as a referrer');
    $tampered = str_replace('client%40example.test', 'other%40example.test', $url);
    footerCheck($http->handle(Request::create($tampered))->getStatusCode() === 403 && $http->handle(Request::create($tampered, 'POST'))->getStatusCode() === 403 && DB::table('mail_suppressions')->count() === 0, 'a link changed to another address is refused 403, GET or POST, and records nothing');
    $response = $http->handle(Request::create($url, 'POST', ['List-Unsubscribe' => 'One-Click']));
    footerCheck($response->getStatusCode() === 200 && str_contains((string) $response->getContent(), 'Emails stopped') && DB::table('mail_suppressions')->where(['sender' => 'updates@acme.test', 'workspace' => ''])->where('address', 'client@example.test')->count() === 1, 'POST (the page\'s button, or a client\'s one-click) records the sender and the address, with no sign-in');
    $http->handle(Request::create($url, 'POST'));
    footerCheck(DB::table('mail_suppressions')->count() === 1, 'a second POST records nothing new');
    footerCheck($recorded === [['updates@acme.test', 'client@example.test', null, MailSuppressions::SOURCE_LINK]], 'the stop fires MailSuppressed once, with the link as its source; the repeat fires nothing (got '.json_encode($recorded).')');

    // The mailer honours it: that sender's guest and commercial mail to that address is skipped; asked-for and account mail still go; other senders still go.
    $stops = [];
    Event::listen(MailStopped::class, function (MailStopped $event) use (&$stops): void {
        $stops[] = [$event->sender, $event->addresses, $event->cancelled];
    });
    footerCheck($send(fn (FluentMailMessage $m) => $m->external()) === null, 'a stopped guest send is skipped');
    footerCheck($stops === [['updates@acme.test', ['client@example.test'], true]], 'the skip is reported, not silent: MailStopped names the sender and the stopped address, and that nothing was sent');
    footerCheck($send(fn (FluentMailMessage $m) => $m->commercial(), 'CLIENT@example.test') === null, 'a stopped commercial send is skipped, the address matched case-insensitively');
    footerCheck($send(fn (FluentMailMessage $m) => $m->recipient(FluentMailMessage::REQUESTED)) !== null && $send(fn (FluentMailMessage $m) => $m) !== null, 'a sign-in code the reader asks for, and account mail, still go');
    $owed = $send(fn (FluentMailMessage $m) => $m->recipient(FluentMailMessage::TRANSACTIONAL), 'client@example.test');
    footerCheck($owed !== null && str_contains((string) $owed->getHtmlBody(), 'Stop these emails</a>') && $owed->getHeaders()->has('List-Unsubscribe'), 'transactional mail (an invoice they\'re owed) still goes to the address that stopped its sender, and still offers the stop');
    footerCheck(count($stops) === 2, 'none of those reports a stop (only the commercial skip above did)');
    footerCheck($send(fn (FluentMailMessage $m) => $m->external()->from('billing@acme.test', 'Acme Billing')) !== null && $send(fn (FluentMailMessage $m) => $m->external(), 'someone@example.test') !== null, 'another sender to that address, and that sender to another address, still go');
    // Several recipients: a stopped one is dropped from To and Cc, and no one gets a link that stops someone else's mail.
    $mail = $send(fn (FluentMailMessage $m) => $m->external(), ['client@example.test', 'other@example.test']);
    $signedFor = fn (Email $mail): string => (string) preg_replace('~^.*[?&]address=([^&"]+).*$~s', '$1', (string) $mail->getHeaders()->getHeaderBody('List-Unsubscribe'));
    footerCheck($mail !== null && array_map(fn ($a) => $a->getAddress(), $mail->getTo()) === ['other@example.test'] && urldecode($signedFor($mail)) === 'other@example.test', 'a stopped address among several is dropped, and the one left gets the link signed for itself');
    footerCheck(end($stops) === ['updates@acme.test', ['client@example.test'], false], 'that partial skip is reported too, as sent to the rest');
    $mail = $send(fn (FluentMailMessage $m) => $m->external()->cc('client@example.test'), 'third@example.test');
    footerCheck($mail !== null && $mail->getCc() === [] && urldecode($signedFor($mail)) === 'third@example.test', 'a stopped address in Cc is dropped too');
    $mail = $send(fn (FluentMailMessage $m) => $m->external(), ['a@example.test', 'b@example.test']);
    footerCheck($mail !== null && str_contains((string) $mail->getHtmlBody(), 'href="mailto:support@acme.test?subject=Stop%20these%20emails">Stop these emails</a>') && ! str_contains((string) $mail->getHtmlBody().$mail->getTextBody(), '/mail/stop') && ! $mail->getHeaders()->has('List-Unsubscribe'), 'mail to two addresses links "Stop these emails" to the support address, with no signed link or List-Unsubscribe either could use for the other');

    // The scope: on the platform's shared From address, a stop names the workspace too, so it never stops another workspace's mail or the kit's own. It never
    // names the From name, which a rename changes: a stop must hold. client@ stopped the platform's own mail (no workspace) above.
    footerCheck($send(fn (FluentMailMessage $m) => $m->external()->forWorkspace(7)) !== null, 'the same From address for workspace 7 still goes: a stop is scoped to the workspace');
    footerCheck($send(fn (FluentMailMessage $m) => $m->external()->from('updates@acme.test', 'Acme, renamed')) === null && $send(fn (FluentMailMessage $m) => $m->external()->from('updates@acme.test', str_repeat('A very long product name ', 40))) === null, 'the same From address under another From name stays stopped, however long the name: a product rename never undoes a stop');
    $mail = $send(fn (FluentMailMessage $m) => $m->external()->forWorkspace(7)->from('updates@acme.test', 'Brooks Paving'), 'payer@example.test');
    preg_match('~<(https://acme\.test/mail/stop\?[^>]+)>$~', (string) $mail->getHeaders()->getHeaderBody('List-Unsubscribe'), $scoped);
    parse_str((string) parse_url($scoped[1] ?? '', PHP_URL_QUERY), $query);
    footerCheck(($query['sender'] ?? null) === 'updates@acme.test' && ! array_key_exists('name', $query) && ($query['workspace'] ?? null) === '7' && ($query['address'] ?? null) === 'payer@example.test', 'a workspace\'s stop link is signed for its From address, workspace and the reader, and carries no From name');
    $response = $http->handle(Request::create($scoped[1] ?? '', 'POST'));
    footerCheck($response->getStatusCode() === 200 && str_contains((string) $response->getContent(), 'updates@acme.test won\'t email payer@example.test again') && DB::table('mail_suppressions')->where(['sender' => 'updates@acme.test', 'workspace' => '7', 'address' => 'payer@example.test'])->exists(), 'its page names the From address, and its POST records that scope');
    footerCheck($send(fn (FluentMailMessage $m) => $m->external()->forWorkspace(7)->from('updates@acme.test', 'Brooks Paving'), 'payer@example.test') === null, 'workspace 7\'s next guest mail to that reader is skipped');
    footerCheck($send(fn (FluentMailMessage $m) => $m->external()->forWorkspace(7)->from('updates@acme.test', 'Brooks Paving & Sealing'), 'payer@example.test') === null, 'renamed, workspace 7 under its new From name is still skipped');
    footerCheck($send(fn (FluentMailMessage $m) => $m->external()->forWorkspace(8)->from('updates@acme.test', 'Brooks Paving'), 'payer@example.test') !== null && $send(fn (FluentMailMessage $m) => $m->external(), 'payer@example.test') !== null, 'workspace 8 under the same From, and the platform\'s own mail (an invitation), still reach that reader');
    $tampered = str_replace('workspace=7', 'workspace=8', $scoped[1] ?? '');
    footerCheck($http->handle(Request::create($tampered, 'POST'))->getStatusCode() === 403, 'a stop link changed to another workspace is refused 403');
    // Under CASL the workspace is the sender: its stop holds when its From address changes (it verifies its own domain, its shared address follows a new slug).
    footerCheck($send(fn (FluentMailMessage $m) => $m->external()->forWorkspace(7)->from('brooks@mail.acme.test', 'Brooks Paving'), 'payer@example.test') === null && $send(fn (FluentMailMessage $m) => $m->commercial()->forWorkspace(7)->from('billing@brookspaving.test', 'Brooks Paving'), 'payer@example.test') === null && MailSuppressions::suppressed('billing@brookspaving.test', 'payer@example.test', 7), 'workspace 7\'s guest and commercial mail from a new From address (shared or its own domain) stays skipped');
    footerCheck($send(fn (FluentMailMessage $m) => $m->external()->forWorkspace(8)->from('brooks@mail.acme.test', 'Beta Paving'), 'payer@example.test') !== null && ! MailSuppressions::suppressed('updates@acme.test', 'payer@example.test', 8), 'two workspaces on the same From address stay independent: workspace 8\'s mail still reaches the reader who stopped workspace 7');
    $count = count($recorded);
    footerCheck(MailSuppressions::suppress('brooks@mail.acme.test', 'payer@example.test', 7) === false && DB::table('mail_suppressions')->where(['workspace' => '7', 'address' => 'payer@example.test'])->count() === 1 && count($recorded) === $count, 'a stop for the same workspace under its new From address is the stop it already has: no second row, no MailSuppressed');
    // The platform's own mail (no workspace) is its From address: client@ stopped updates@acme.test above, and payer@ only workspace 7.
    footerCheck(! MailSuppressions::suppressed('billing@acme.test', 'client@example.test') && $send(fn (FluentMailMessage $m) => $m->external()->from('brooks@mail.acme.test', 'Acme'), 'payer@example.test') !== null, 'platform mail still matches by From: another platform address reaches client@, and a workspace\'s stop never stops platform mail on its From address');
    footerCheck(MailSuppressions::unsuppress('billing@brookspaving.test', 'payer@example.test', 7, MailSuppressions::SOURCE_STAFF) && $send(fn (FluentMailMessage $m) => $m->external()->forWorkspace(7), 'payer@example.test') !== null, 'Send them again under the workspace\'s new From address lifts its stop recorded under the old one');
    // as() sets the sender itself; inside a workspace it still takes the workspace's key, so a stop scopes to that company, also for a mail built before.
    $built = new FluentMailMessage;
    FluentMailMessage::resolveIdentityUsing(fn (?object $sender): array => ['from' => ['address' => 'updates@acme.test', 'name' => 'Brooks Paving'], 'reply_to' => null, 'workspace' => 9]);
    footerCheck($built->workspaceKey === null && $built->as(['name' => 'Brooks Paving'])->workspaceKey === '9', 'a mail built outside the workspace and sent as() inside it takes the workspace key');
    FluentMailMessage::resolveIdentityUsing(fn (?object $sender): array => ['from' => ['address' => 'updates@acme.test', 'name' => 'Brooks Paving'], 'reply_to' => null, 'workspace' => 9]);
    $branded = $send(fn (FluentMailMessage $m) => $m->external()->as(['name' => 'Brooks Paving']), 'as@example.test');
    preg_match('~<(https://acme\.test/mail/stop\?[^>]+)>$~', (string) $branded?->getHeaders()->getHeaderBody('List-Unsubscribe'), $asLink);
    parse_str((string) parse_url($asLink[1] ?? '', PHP_URL_QUERY), $query);
    footerCheck(($query['workspace'] ?? null) === '9', 'as() mail inside a workspace has its stop link signed for workspace 9');
    $http->handle(Request::create($asLink[1] ?? '', 'POST'));
    footerCheck($send(fn (FluentMailMessage $m) => $m->external()->as(['name' => 'Brooks Paving']), 'as@example.test') === null && $send(fn (FluentMailMessage $m) => $m->external()->as(['name' => 'Acme']), 'as@example.test') === null, 'its stop skips workspace 9\'s next as() mail to that reader, under any brand');
    FluentMailMessage::resolveIdentityUsing(fn (?object $sender): array => ['from' => ['address' => 'updates@acme.test', 'name' => 'Brooks Paving'], 'reply_to' => null]);
    $unscoped = rescue(fn (): string => (string) $send(fn (FluentMailMessage $m) => $m->external()->as(['name' => 'Brooks Paving']), 'as@example.test')?->getSubject(), fn (Throwable $e): string => $e->getMessage(), false);
    $owedUnscoped = rescue(fn (): string => (string) $send(fn (FluentMailMessage $m) => $m->recipient(FluentMailMessage::TRANSACTIONAL)->as(['name' => 'Brooks Paving']), 'as@example.test')?->getSubject(), fn (Throwable $e): string => $e->getMessage(), false);
    footerCheck(str_contains($unscoped, 'Mail refused') && str_contains($unscoped, 'forWorkspace()') && str_contains($owedUnscoped, 'Mail refused'), 'inside a workspace the resolver gives no key for, as() guest and transactional mail is refused: a stop would stop every company on the shared From address');
    footerCheck($send(fn (FluentMailMessage $m) => $m->as(['name' => 'Brooks Paving']), 'as@example.test') !== null && $send(fn (FluentMailMessage $m) => $m->external()->as(['name' => 'Brooks Paving'])->forWorkspace(10), 'as@example.test') !== null, 'its account mail still goes, and guest mail goes once forWorkspace() names the workspace');
    FluentMailMessage::resolveIdentityUsing(null);

    // A request that reached the support address: kit:mail:suppress, the platform's sender by default, or a workspace's with its From and key.
    footerCheck($console->call('kit:mail:suppress', ['address' => 'Replied@Example.test']) === 0 && MailSuppressions::suppressed('updates@acme.test', 'replied@example.test'), 'kit:mail:suppress stops the platform\'s own guest mail (mail.from, no workspace) to the address, lowercased');
    footerCheck($send(fn (FluentMailMessage $m) => $m->external(), 'replied@example.test') === null && $send(fn (FluentMailMessage $m) => $m->external()->forWorkspace(7), 'replied@example.test') !== null, 'the mailer then skips the platform\'s guest mail to it, and a workspace\'s still goes');
    footerCheck($console->call('kit:mail:suppress', ['address' => 'replied@example.test', '--workspace' => '7']) === 0 && $send(fn (FluentMailMessage $m) => $m->external()->forWorkspace(7)->from('updates@acme.test', 'Brooks Paving'), 'replied@example.test') === null, 'with --workspace it stops that workspace\'s mail');
    footerCheck($console->call('kit:mail:suppress', ['address' => 'not an address']) === 1, 'kit:mail:suppress refuses something that is not an address');
    footerCheck(array_slice($recorded, -2) === [['updates@acme.test', 'replied@example.test', null, MailSuppressions::SOURCE_COMMAND], ['updates@acme.test', 'replied@example.test', '7', MailSuppressions::SOURCE_COMMAND]], 'each kit:mail:suppress fires MailSuppressed with the command as its source and its scope (got '.json_encode(array_slice($recorded, -2)).')');

    // A single company with no workspaces, sending from a From address per document type: kit.mail.stop_scope makes it one sender, whatever the From.
    config(['kit.mail.stop_scope' => 'acme-co']);
    $invoice = $send(fn (FluentMailMessage $m) => $m->external()->from('invoices@acme.test', 'Acme Invoices'), 'scoped@example.test');
    $scopedLink = (string) preg_replace('~^.*href="(https://acme\.test/mail/stop\?[^"]+)">Stop these emails</a>.*$~s', '$1', (string) $invoice?->getHtmlBody());
    parse_str((string) parse_url(html_entity_decode($scopedLink), PHP_URL_QUERY), $query);
    footerCheck(($query['workspace'] ?? null) === 'scope:acme-co' && (string) $invoice?->getHeaders()->getHeaderBody('List-Unsubscribe') === '<'.html_entity_decode($scopedLink).'>', 'with kit.mail.stop_scope set, the signed stop link and List-Unsubscribe carry the host\'s scope');
    $http->handle(Request::create(html_entity_decode($scopedLink), 'POST'));
    footerCheck($send(fn (FluentMailMessage $m) => $m->external()->from('quotes@acme.test', 'Acme Quotes'), 'scoped@example.test') === null && $send(fn (FluentMailMessage $m) => $m->commercial()->from('invoices@acme.test', 'Acme Invoices'), 'scoped@example.test') === null && MailSuppressions::suppressed('anything@acme.test', 'scoped@example.test'), 'a stop recorded from one From address blocks the host\'s mail from another');
    footerCheck($send(fn (FluentMailMessage $m) => $m->external()->from('billing@acme-renamed.test', 'Acme'), 'scoped@example.test') === null && MailSuppressions::suppress('billing@acme-renamed.test', 'scoped@example.test') === false, 'changing the From keeps the stop, and a stop under the new From is the one it already has');
    footerCheck($send(fn (FluentMailMessage $m) => $m->external(), 'client@example.test') === null && $send(fn (FluentMailMessage $m) => $m->external()->from('billing@acme.test', 'Acme Billing'), 'client@example.test') === null, 'a stop recorded for one From address before the scope was set now holds for the company: its mail from another From address is skipped too');
    footerCheck($send(fn (FluentMailMessage $m) => $m->external()->forWorkspace(7)->from('quotes@acme.test', 'Brooks Paving'), 'scoped@example.test') !== null, 'workspace mail keeps its own scope: the host\'s stop never stops a workspace\'s mail');
    // Renaming or unsetting the scope drops no stop: mail with no workspace matches every host-scope stop, whatever the From address.
    $renamedLink = html_entity_decode((string) preg_replace('~^.*href="(https://acme\.test/mail/stop\?[^"]+)">Stop these emails</a>.*$~s', '$1', (string) $send(fn (FluentMailMessage $m) => $m->external()->from('invoices@acme.test', 'Acme'), 'late@example.test')?->getHtmlBody()));
    config(['kit.mail.stop_scope' => 'acme-renamed']);
    $http->handle(Request::create($renamedLink, 'POST'));
    footerCheck(DB::table('mail_suppressions')->where(['workspace' => 'scope:acme-co', 'address' => 'late@example.test'])->exists() && $send(fn (FluentMailMessage $m) => $m->external()->from('quotes@acme.test', 'Acme Quotes'), 'scoped@example.test') === null && $send(fn (FluentMailMessage $m) => $m->external()->from('quotes@acme.test', 'Acme Quotes'), 'late@example.test') === null, 'renamed, the stops under the earlier scope hold, and a link sent under it records its own scope');
    config(['kit.mail.stop_scope' => null]);
    footerCheck($send(fn (FluentMailMessage $m) => $m->external()->from('another@acme.test', 'Acme'), 'scoped@example.test') === null && MailSuppressions::suppressed('another@acme.test', 'scoped@example.test') && $send(fn (FluentMailMessage $m) => $m->external()->forWorkspace(7)->from('another@acme.test', 'Brooks Paving'), 'scoped@example.test') !== null, 'stopped under the scope, then the scope unset: the host\'s mail from another From address is still skipped, and workspace mail still goes');
    footerCheck(MailSuppressions::unsuppress('another@acme.test', 'scoped@example.test') === false && MailSuppressions::suppressed('another@acme.test', 'scoped@example.test'), 'with no scope, lifting one From address\'s stop leaves the host-scope stop');
    // Under the scope, Send them again lifts the company's stops: every host-scope one and those recorded per From address before it.
    config(['kit.mail.stop_scope' => 'acme-co']);
    footerCheck(MailSuppressions::unsuppress('any@acme.test', 'client@example.test', null, MailSuppressions::SOURCE_STAFF) && ! DB::table('mail_suppressions')->where('address', 'client@example.test')->where('workspace', '')->exists() && $send(fn (FluentMailMessage $m) => $m->external()->from('updates@acme.test', 'Acme'), 'client@example.test') !== null, 'under the scope, unsuppress() lifts the stops recorded per From address before it, whatever their From');
    footerCheck(MailSuppressions::unsuppress('any@acme.test', 'late@example.test', 'scope:acme-co', MailSuppressions::SOURCE_STAFF) && $send(fn (FluentMailMessage $m) => $m->external()->from('quotes@acme.test', 'Acme'), 'late@example.test') !== null, 'a host-scope stop is lifted by its label, as stops() lists it');
    $labelRefused = fn (Closure $call): string => (string) rescue(fn (): string => is_object($call()) ? 'not refused' : 'not refused', fn (Throwable $e): string => $e->getMessage(), false);
    footerCheck(str_contains($labelRefused(fn () => (new FluentMailMessage)->forWorkspace('scope:acme-co')), 'never starts with "scope:"') && str_contains($labelRefused(fn () => (new FluentMailMessage)->forWorkspace('SCOPE:x')), 'never starts with') && str_contains($labelRefused(fn () => MailSuppressions::suppress('a@acme.test', 'b@example.test', 'scope:acme-co')), 'never starts with') && str_contains($labelRefused(fn () => MailSuppressions::suppressed('a@acme.test', 'b@example.test', 'scope:x')), 'never starts with'), 'a workspace key starting with "scope:" is refused, in forWorkspace(), suppress() and suppressed(), in any case');
    // A per-From stop never stands in for a host-scope one when a stop is recorded, nor is lifted with an earlier scope's label.
    config(['kit.mail.stop_scope' => null]);
    MailSuppressions::suppress('pre@acme.test', 'e1@example.test');
    config(['kit.mail.stop_scope' => 'acme-co']);
    $http->handle(Request::create(MailSuppressions::url('other@acme.test', 'e1@example.test'), 'POST'));
    config(['kit.mail.stop_scope' => null]);
    footerCheck(DB::table('mail_suppressions')->where(['workspace' => 'scope:acme-co', 'address' => 'e1@example.test'])->exists() && $send(fn (FluentMailMessage $m) => $m->external()->from('third@acme.test', 'Acme'), 'e1@example.test') === null, 'E1: a reader with a per-From stop who stops again under the scope from another From gets a host-scope stop, which holds once the scope is unset');
    MailSuppressions::suppress('pre@acme.test', 'e2@example.test');
    config(['kit.mail.stop_scope' => 'acme-co']);
    $oldLink = MailSuppressions::url('x@acme.test', 'e2@example.test');
    config(['kit.mail.stop_scope' => null]);
    $http->handle(Request::create($oldLink, 'POST'));
    footerCheck(DB::table('mail_suppressions')->where(['workspace' => 'scope:acme-co', 'address' => 'e2@example.test'])->exists() && $send(fn (FluentMailMessage $m) => $m->external()->from('y@acme.test', 'Acme'), 'e2@example.test') === null, 'E2: with the scope unset, an old scope link beside a per-From stop records its host-scope stop, and mail from another From is skipped');
    DB::table('mail_suppressions')->insert([['sender' => 'pre@acme.test', 'workspace' => '', 'address' => 'e3@example.test'], ['sender' => 'x@acme.test', 'workspace' => 'scope:acme-co', 'address' => 'e3@example.test']]);
    footerCheck(MailSuppressions::unsuppress('x@acme.test', 'e3@example.test', 'scope:acme-co', MailSuppressions::SOURCE_STAFF) && DB::table('mail_suppressions')->where(['workspace' => '', 'sender' => 'pre@acme.test', 'address' => 'e3@example.test'])->exists() && $send(fn (FluentMailMessage $m) => $m->external()->from('pre@acme.test', 'Acme'), 'e3@example.test') === null && $send(fn (FluentMailMessage $m) => $m->external()->from('y@acme.test', 'Acme'), 'e3@example.test') !== null, 'E3: with no scope, Send them again on a scope row lifts only that row: the separate per-From stop stays and still skips its From');
    config(['kit.mail.stop_scope' => str_repeat('x', 59)]);
    footerCheck(str_contains((string) rescue(fn () => MailSuppressions::suppressed('invoices@acme.test', 'scoped@example.test'), fn (Throwable $e): string => $e->getMessage(), false), 'kit.mail.stop_scope is at most 58 characters'), 'a stop scope too long to store is refused, never cut');
    config(['kit.mail.stop_scope' => null]);

    // Nothing of the kit's own operator anywhere: every mail above and the kit's defaults.
    $defaults = implode('', array_map('file_get_contents', [dirname(__DIR__).'/config/kit.php', dirname(__DIR__).'/resources/stubs/brand.php', dirname(__DIR__).'/src/Brand.php', dirname(__DIR__).'/src/BrandConfig.php', ...glob(dirname(__DIR__).'/resources/views/mail/*/*.blade.php')]));
    footerCheck(! str_contains($all.$defaults, 'Tey Labs') && ! str_contains($all.$defaults, 'Carden') && ! str_contains($all.$defaults, 'Guelph'), 'no Tey Labs text in the mail or the kit\'s brand defaults');

    // In production: mail missing what CASL and CAN-SPAM ask for is refused at send time, and /up and kit:preflight's probe name it. Private mode still sends.
    $app['env'] = 'production';
    $refused = function (array $brand) use ($send, $operator): string {
        config(['kit.brand' => [...config('kit.brand'), 'private' => false, 'mail_credit' => null, 'support_url' => null, ...$operator, ...$brand]]);
        Brand::applyToMail();
        try {
            $send(fn (FluentMailMessage $m) => $m, 'prod@example.test');
        } catch (Throwable $error) {
            return $error->getMessage();
        }

        return '';
    };
    footerCheck($refused([]) === '', 'production: a complete operator sends');
    foreach (['legal_name' => 'no legal name', 'postal_address' => 'no postal address', 'support_email' => 'no support contact'] as $key => $problem) {
        $message = $refused([$key => null]);
        footerCheck(str_contains($message, 'Mail refused') && str_contains($message, $problem), "production: mail with no {$key} is refused, naming it ({$problem})");
    }
    $refusedTransactional = function (array $brand) use ($refused, $send): string {
        $refused($brand);
        try {
            $send(fn (FluentMailMessage $m) => $m->recipient(FluentMailMessage::TRANSACTIONAL), 'owed@example.test');
        } catch (Throwable $error) {
            return $error->getMessage();
        }

        return '';
    };
    footerCheck($refusedTransactional([]) === '', 'production: complete, transactional mail sends');
    foreach (['legal_name' => 'no legal name', 'postal_address' => 'no postal address', 'support_email' => 'no support contact'] as $key => $problem) {
        $message = $refusedTransactional([$key => null]);
        footerCheck(str_contains($message, 'Mail refused') && str_contains($message, $problem), "production: transactional mail with no {$key} is refused too ({$problem}); only requested mail is exempt");
    }
    // Without the stop route, transactional mail keeps "Manage your account"; with neither, production refuses it: it must offer a way to stop or manage email.
    $refused([]);
    $routes = $app['router']->getRoutes();
    $app['router']->setRoutes(new Illuminate\Routing\RouteCollection);
    $manage = Brand::mailFooterLines(Brand::mailBrand(), FluentMailMessage::TRANSACTIONAL);
    $none = rescue(fn () => Brand::mailFooterLines([...Brand::mailBrand(), 'manage_url' => null], FluentMailMessage::TRANSACTIONAL), fn (Throwable $e): string => $e->getMessage(), false);
    $guestNone = rescue(fn () => Brand::mailFooterLines([...Brand::mailBrand(), 'manage_url' => null], FluentMailMessage::GUEST), fn (Throwable $e): string => $e->getMessage(), false);
    $app['router']->setRoutes($routes);
    footerCheck(array_column($manage['links'], 'label') === ['support@acme.test', 'Manage your account'], 'production, no stop route: transactional mail\'s footer keeps the support address and "Manage your account" (got '.json_encode($manage['links']).')');
    footerCheck(is_string($none) && str_contains($none, 'Mail refused') && str_contains($none, 'way to stop or manage email') && is_array($guestNone), 'production, neither the stop route nor a manage link: transactional mail is refused (guest mail keeps its old rule)');
    footerCheck($refused(['support_email' => null, 'support_url' => 'https://acme.test/help']) === '', 'production: a support URL is a contact');
    footerCheck($refused(['mail_credit' => 'Acme, baked by Acme Ltd.']) === '', 'production: a custom credit that contains the legal name sends');
    $message = $refused(['mail_credit' => 'Acme, baked with care']);
    footerCheck(str_contains($message, 'does not contain the legal name "Acme Ltd."'), 'production: a custom credit without the legal name is refused');
    footerCheck($refused(['private' => true, 'legal_name' => null, 'postal_address' => null, 'support_email' => null, 'mail_credit' => null]) === '', 'production, private mode: an internal app with none of them still sends');
    // Account recovery never stops: a password reset and an address check go from a misconfigured production app; everything else is still refused.
    $refused(['legal_name' => null, 'postal_address' => null, 'support_email' => null]);
    ResetPassword::createUrlUsing(fn (object $notifiable, string $token): string => 'https://acme.test/reset-password/'.$token);
    $reset = $send(fn (FluentMailMessage $m) => AccountMail::resetPassword(new User, 'reset-token'), 'locked-out@example.test');
    $verify = $send(fn (FluentMailMessage $m) => AccountMail::verifyEmail('https://acme.test/verify/1'), 'locked-out@example.test');
    ResetPassword::createUrlUsing(null);
    footerCheck($reset !== null && str_contains((string) $reset->getHtmlBody(), 'https://acme.test/reset-password/reset-token') && $verify !== null, 'production, no legal name, address or contact: a password reset and an address check still go');
    footerCheck(str_contains($refused(['legal_name' => null, 'postal_address' => null, 'support_email' => null]), 'Mail refused') && str_contains((string) rescue(fn (): string => (string) $send(fn (FluentMailMessage $m) => $m->external(), 'guest@example.test')?->getSubject(), fn (Throwable $e): string => $e->getMessage(), false), 'Mail refused'), 'the same app\'s account and guest mail are still refused');
    $refused(['legal_name' => null]);
    $failures = (new HealthChecks(fn (): array => Brand::placeholders(false), ['core']))->failures();
    footerCheck(! str_contains(implode('; ', $failures), 'legal_name') && ! str_contains(implode('; ', $failures), 'refused') && in_array('brand.legal_name', Brand::placeholders(), true) && ! in_array('brand.legal_name', Brand::placeholders(false), true) && ($app->make('kit.mail-problems'))() === ['no legal name (kit.brand.legal_name)'], 'kit:preflight\'s probe names the missing legal name, and /up (placeholders without the operator\'s) stays up');
    // A host's published vendor mail views replace the kit's footer: kit:preflight names each one.
    mkdir($root.'/resources/views/vendor/mail/html', 0700, true);
    file_put_contents($root.'/resources/views/vendor/mail/html/footer.blade.php', '<tr><td>{{ $slot }}</td></tr>');
    $paths = config('mail.markdown.paths');
    config(['mail.markdown.paths' => [$root.'/resources/views/vendor/mail', ...$paths]]);
    footerCheck(($app->make('kit.mail-view-overrides'))() === [$root.'/resources/views/vendor/mail/html/footer.blade.php'], 'a published vendor mail footer is found ahead of the kit\'s');
    $console->call('kit:preflight');
    footerCheck(str_contains($console->output(), 'A published mail view replaces the kit\'s: '.$root.'/resources/views/vendor/mail/html/footer.blade.php'), 'kit:preflight warns, naming the file');
    config(['mail.markdown.paths' => $paths]);
    footerCheck(($app->make('kit.mail-view-overrides'))() === [], 'without it, no warning');
    $refused([]);
    footerCheck(($app->make('kit.mail-problems'))() === [], 'with the operator complete, kit:preflight\'s probe names no mail problem');

    echo "Mail footer checks on a synthetic SQLite app: real notifications to the array transport, the stop link through the HTTP kernel. No mail client, provider or network.\n";
} catch (Throwable $error) {
    fwrite(STDERR, 'FAIL '.$error->getMessage()."\n".$error->getTraceAsString()."\n");
    exit(1);
}
