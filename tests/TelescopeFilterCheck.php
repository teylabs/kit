<?php

// The shared production Telescope filter (docs/telescope.md): synthetic IncomingEntry objects through ProductionFilter on each branch, then through
// Telescope's own record and store on in-memory SQLite with the Telescope tables, counting every query. A guest's successful request must keep nothing,
// never call hasMonitoredTag() and run no query; a signed-in one must read telescope_monitoring (the control that shows the count can see it).
use Illuminate\Auth\GenericUser;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Laravel\Telescope\Contracts\EntriesRepository;
use Laravel\Telescope\EntryType;
use Laravel\Telescope\EntryUpdate;
use Laravel\Telescope\IncomingEntry;
use Laravel\Telescope\IncomingExceptionEntry;
use Laravel\Telescope\Storage\DatabaseEntriesRepository;
use Laravel\Telescope\Telescope;
use Tey\Concierge\Support\InvitationTokens;
use Tey\Kit\KitServiceProvider;
use Tey\Kit\Telescope\ProductionFilter;

require $argv[1] ?? 'vendor/autoload.php';

function telescopeFilterCheck(bool $ok, string $message): void
{
    if (! $ok) {
        throw new RuntimeException($message);
    }
    echo 'PASS '.$message."\n";
}

// Counts hasMonitoredTag() calls and still asks the real repository.
final class SpyEntry extends IncomingEntry
{
    public static int $monitoredTagCalls = 0;

    public function hasMonitoredTag()
    {
        self::$monitoredTagCalls++;

        return parent::hasMonitoredTag();
    }
}

try {
    // laravel/telescope is the app's dependency: only this class may name it, so a kit without Telescope still boots.
    $naming = array_filter(iterator_to_array(new RecursiveIteratorIterator(new RecursiveDirectoryIterator(dirname(__DIR__).'/src', FilesystemIterator::SKIP_DOTS))), fn (SplFileInfo $file): bool => ! str_contains($file->getPathname(), '/src/Telescope/') && str_contains((string) file_get_contents($file->getPathname()), 'Laravel\\Telescope'));
    telescopeFilterCheck($naming === [], 'no kit source outside src/Telescope names Laravel\\Telescope'.($naming === [] ? '' : ': '.implode(', ', array_keys($naming))));
    $composer = json_decode((string) file_get_contents(dirname(__DIR__).'/composer.json'), true, 512, JSON_THROW_ON_ERROR);
    telescopeFilterCheck(! isset($composer['require']['laravel/telescope']) && isset($composer['suggest']['laravel/telescope']), 'composer.json suggests laravel/telescope and never requires it');

    $root = sys_get_temp_dir().'/kit-telescope-'.bin2hex(random_bytes(8));
    foreach (['bootstrap/cache', 'storage/framework/views', 'storage/logs'] as $dir) {
        mkdir($root.'/'.$dir, 0700, true);
    }
    $app = Application::configure($root)->withExceptions(fn ($e) => null)->withProviders([KitServiceProvider::class])->create();
    $app->make(Kernel::class)->bootstrap();
    config([
        'database.default' => 'telescope',
        'database.connections.telescope' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '', 'foreign_key_constraints' => true],
        'telescope.storage.database.connection' => 'telescope',
        'cache.default' => 'array',
        'cache.stores.array' => ['driver' => 'array'],
    ]);
    (require dirname(__DIR__).'/vendor/laravel/telescope/database/migrations/2018_08_08_100000_create_telescope_entries_table.php')->up();
    DB::table('telescope_monitoring')->insert(['tag' => 'watched']);
    $app->singleton(EntriesRepository::class, fn () => new DatabaseEntriesRepository('telescope'));

    $queries = 0;
    DB::listen(function () use (&$queries): void {
        $queries++;
    });
    $console = new ReflectionProperty(Application::class, 'isRunningInConsole');
    $as = function (string $env, bool $console_) use ($app, $console): void {
        $app['env'] = $env;
        $console->setValue($app, $console_);
    };
    $user = new GenericUser(['id' => 7, 'name' => 'Ada', 'email' => 'ada@example.test']);
    $entry = fn (string $type, array $content = [], array $tags = [], bool $signedIn = false): SpyEntry => tap(SpyEntry::make($content)->type($type)->tags($tags), fn ($e) => $signedIn ? $e->user($user) : null);
    $filter = new ProductionFilter;
    // [kept, hasMonitoredTag() calls, queries] for one entry.
    $run = function (IncomingEntry $e, ?ProductionFilter $f = null) use ($app, $filter, &$queries): array {
        // A fresh repository each time, so monitored tags are read again rather than remembered from the last entry.
        $app->forgetInstance(EntriesRepository::class);
        SpyEntry::$monitoredTagCalls = 0;
        $queries = 0;
        $kept = ($f ?? $filter)($e);

        return [$kept, SpyEntry::$monitoredTagCalls, $queries];
    };

    $request = ['method' => 'GET', 'uri' => '/', 'response_status' => 200];
    $reportable = fn (bool $signedIn = false) => tap(new IncomingExceptionEntry(new RuntimeException('boom'), ['class' => RuntimeException::class, 'file' => __FILE__, 'line' => 1]), fn ($e) => $e->type(EntryType::EXCEPTION) && $signedIn && $e->user($user));
    $notReportable = new IncomingExceptionEntry(ValidationException::withMessages(['x' => 'y']), ['class' => ValidationException::class, 'file' => __FILE__, 'line' => 1]);
    $notReportable->type(EntryType::EXCEPTION);

    // Production, a guest's web request.
    $as('production', false);
    telescopeFilterCheck($run($reportable())[0] === true, 'production guest: a reportable exception is kept');
    telescopeFilterCheck($run($entry(EntryType::REQUEST, ['response_status' => 500] + $request))[0] === true && $run($entry(EntryType::REQUEST, ['response_status' => 503] + $request))[0] === true, 'production guest: a failed request (500, 503) is kept');
    telescopeFilterCheck($run($entry(EntryType::QUERY, ['sql' => 'select 1', 'slow' => true]))[0] === true, 'production guest: a slow query is kept');
    foreach (['warning', 'error', 'critical', 'alert', 'emergency'] as $level) {
        telescopeFilterCheck($run($entry(EntryType::LOG, ['level' => $level, 'message' => 'x']))[0] === true, "production guest: a {$level} log is kept");
    }
    $guestDropped = [
        'a successful request (200)' => $entry(EntryType::REQUEST, $request),
        'a 499 request (the boundary below failed)' => $entry(EntryType::REQUEST, ['response_status' => 499] + $request),
        'a fast query' => $entry(EntryType::QUERY, ['sql' => 'select 1', 'slow' => false]),
        'a notice log' => $entry(EntryType::LOG, ['level' => 'notice', 'message' => 'x']),
        'an info log' => $entry(EntryType::LOG, ['level' => 'info', 'message' => 'x']),
        'a non-reportable exception (validation)' => $notReportable,
        'a request with a monitored tag' => $entry(EntryType::REQUEST, $request, ['watched']),
        'a mail' => $entry(EntryType::MAIL, [], ['watched']),
        'a view' => $entry(EntryType::VIEW),
    ];
    foreach ($guestDropped as $label => $e) {
        [$kept, $calls, $count] = $run($e);
        telescopeFilterCheck($kept === false && $calls === 0 && $count === 0, "production guest: {$label} is dropped, without hasMonitoredTag() and with no query (kept ".var_export($kept, true).", {$calls} calls, {$count} queries)");
    }

    // Production, a signed-in web request.
    telescopeFilterCheck($run($reportable(true))[0] === true && $run($entry(EntryType::REQUEST, ['response_status' => 500] + $request, signedIn: true))[0] === true, 'production signed-in: a reportable exception and a failed request are kept');
    foreach (ProductionFilter::SIGNED_IN_TYPES as $type) {
        [$kept, $calls] = $run($entry($type, $type === EntryType::REQUEST ? $request : [], signedIn: true));
        telescopeFilterCheck($kept === true && $calls === 0, "production signed-in: a {$type} entry (a default type) is kept without a monitored-tag lookup");
    }
    [$kept, $calls, $count] = $run($entry(EntryType::QUERY, ['sql' => 'select 1', 'slow' => false], ['watched'], signedIn: true));
    telescopeFilterCheck($kept === true && $calls === 1 && $count === 1, "production signed-in: a fast query with a monitored tag is kept, after one telescope_monitoring read ({$calls} calls, {$count} queries)");
    [$kept, $calls, $count] = $run($entry(EntryType::QUERY, ['sql' => 'select 1', 'slow' => false], ['other'], signedIn: true));
    telescopeFilterCheck($kept === false && $calls === 1 && $count === 1, 'production signed-in: a fast query with an unmonitored tag is dropped');
    telescopeFilterCheck($run($entry(EntryType::VIEW, [], [], signedIn: true))[0] === false, 'production signed-in: a view (not a default type, no tags) is dropped');
    $narrow = new ProductionFilter([EntryType::QUERY]);
    telescopeFilterCheck($run($entry(EntryType::QUERY, ['sql' => 'select 1', 'slow' => false], signedIn: true), $narrow)[0] === true && $run($entry(EntryType::REQUEST, $request, signedIn: true), $narrow)[0] === false, 'production signed-in: the configured types replace the defaults (query kept, request dropped)');
    telescopeFilterCheck($run($entry(EntryType::REQUEST, $request), $narrow)[0] === false, 'production guest: the configured types never reach a guest');

    // Production, background work (console, queue, schedule): no user, kept as a signed-in request is.
    $as('production', true);
    telescopeFilterCheck($run($entry(EntryType::JOB, ['status' => 'processed']))[0] === true && $run($entry(EntryType::SCHEDULED_TASK))[0] === true && $run($entry(EntryType::JOB, ['status' => 'failed']))[0] === true, 'production console: jobs (processed and failed) and scheduled tasks are kept with no user');
    [$kept, $calls] = $run($entry(EntryType::QUERY, ['sql' => 'select 1', 'slow' => false], ['watched']));
    telescopeFilterCheck($kept === true && $calls === 1, 'production console: a query with a monitored tag is kept: the guest rule never applies to background work');
    telescopeFilterCheck($run($entry(EntryType::QUERY, ['sql' => 'select 1', 'slow' => false]))[0] === false && $run($entry(EntryType::QUERY, ['sql' => 'select 1', 'slow' => true]))[0] === true && $run($entry(EntryType::LOG, ['level' => 'error']))[0] === true, 'production console: a fast query without tags is dropped; a slow query and an error log are kept');

    // telescope.log_everything, and every other environment.
    $as('production', false);
    config(['telescope.log_everything' => true]);
    foreach ($guestDropped as $label => $e) {
        telescopeFilterCheck($run($e)[0] === true, "production guest with telescope.log_everything: {$label} is kept");
    }
    config(['telescope.log_everything' => false]);
    foreach (['local', 'staging', 'testing'] as $env) {
        $as($env, false);
        telescopeFilterCheck(array_filter($guestDropped, fn ($e) => $run($e)[0] !== true) === [], "{$env} guest: every entry is kept");
    }

    // Redaction: in production every kept entry is redacted, on top of the app's own hiding. Each leak below was stored in full by v0.188.1.
    $as('production', false);
    $invite = substr(strtr(base64_encode(hash('sha256', 'invite', true)), '+/', '-_'), 0, 43);
    $signUp = substr((string) preg_replace('/[^A-Za-z0-9]/', '', base64_encode(hash('sha512', 'sign-up', true))), 0, 48);
    $delivery = hash('sha256', 'delivery');
    $signature = hash('sha256', 'signature');
    $link = "https://app.test/invitations/{$invite}?expires=1767225600&signature={$signature}";
    $leaks = [$invite, $signUp, $delivery, $signature, '1767225600', 'TOTPKEY1JBSWY3DPEHPK3PXP', 'QRSECRET', 'RECOVERY-ONE', 'eyJhbGciOiJIUzI1NiJ9.payload.sig', 'hunter2-password', 'oauth-client-secret-value', '654321'];
    // [kept, content as stored, the leaks still in it, raw or JSON-escaped].
    $redact = function (IncomingEntry $e) use ($filter, &$leaks): array {
        $kept = $filter($e);
        $stored = json_encode($e->content, JSON_UNESCAPED_SLASHES).json_encode($e->content);

        return [$kept, $e->content, array_values(array_filter($leaks, fn (string $leak): bool => str_contains($stored, $leak)))];
    };
    $signedInRequest = fn (string $uri, array $more = []): SpyEntry => $entry(EntryType::REQUEST, $more + ['method' => 'GET', 'uri' => $uri, 'headers' => [], 'payload' => [], 'response_status' => 200, 'response_headers' => ['content-type' => 'application/json']], signedIn: true);

    foreach ([
        '/user/two-factor-secret-key' => ['secretKey' => 'TOTPKEY1JBSWY3DPEHPK3PXP'],
        '/user/two-factor-qr-code' => ['svg' => '<svg><path d="M0 0h1"/></svg>', 'url' => 'otpauth://totp/Kit:ada%40example.test?secret=QRSECRET&issuer=Kit'],
        '/user/two-factor-recovery-codes' => ['RECOVERY-ONE', 'RECOVERY-TWO'],
        '/auth/user/confirmed-password-status' => ['confirmed' => true],
    ] as $uri => $response) {
        [$kept, $content, $left] = $redact($signedInRequest($uri, ['response' => $response]));
        telescopeFilterCheck($kept && $content['response'] === ProductionFilter::MASK && $content['uri'] === $uri && $left === [], "a signed-in {$uri} answer is kept without its body (left: ".implode(', ', $left).')');
    }
    [$kept, $content, $left] = $redact($signedInRequest('/user/confirm-password', ['method' => 'POST', 'payload' => ['password' => 'hunter2-password']]));
    telescopeFilterCheck($kept && $content['payload']['password'] === ProductionFilter::MASK && $left === [], 'confirm-password: the password in the payload is masked');
    [$kept, $content, $left] = $redact($signedInRequest('/two-factor-challenge', ['method' => 'POST', 'payload' => ['code' => '654321', 'recovery_code' => 'RECOVERY-ONE']]));
    telescopeFilterCheck($kept && $content['payload'] === ['code' => ProductionFilter::MASK, 'recovery_code' => ProductionFilter::MASK] && $left === [], 'the two-factor challenge: code and recovery_code are masked');
    [$kept, $content, $left] = $redact($signedInRequest('/settings/mcp/clients', ['response_headers' => ['cache-control' => 'no-store, private'], 'response' => ['client_id' => 'abc', 'client_secret' => 'oauth-client-secret-value']]));
    telescopeFilterCheck($kept && $content['response'] === ProductionFilter::MASK && $left === [], 'a response marked Cache-Control: no-store is kept without its body');

    [$kept, $content, $left] = $redact($signedInRequest('/next?secret=QRSECRET&expires=1767225600&signature='.$signature.'&page=2', [
        'headers' => ['authorization' => 'Bearer eyJhbGciOiJIUzI1NiJ9.payload.sig', 'x-forwarded-auth' => 'Bearer eyJhbGciOiJIUzI1NiJ9.payload.sig', 'cookie' => 'kit_session=abc', 'x-xsrf-token' => 'xsrf', 'accept' => 'application/json'],
        'payload' => ['secretKey' => 'TOTPKEY1JBSWY3DPEHPK3PXP', 'current_password' => 'hunter2-password', 'note' => 'see otpauth://totp/Kit:ada?secret=QRSECRET&issuer=Kit'],
        'session' => ['_token' => 'csrf', 'url' => ['intended' => $link]],
        'response' => ['props' => ['invite' => $link, 'signUp' => "https://app.test/sign-up/{$signUp}"]],
    ]));
    telescopeFilterCheck($kept && $left === [], '?secret=, signature and expires in the URI, bearer headers, secret payload keys, the session and links in the props are all masked (left: '.implode(', ', $left).')');
    telescopeFilterCheck(str_contains($content['uri'], 'page=2') && $content['headers']['accept'] === 'application/json' && $content['headers']['authorization'] === ProductionFilter::MASK && str_contains($content['payload']['note'], 'issuer=Kit') && $content['response']['props']['invite'] === 'https://app.test/invitations/'.ProductionFilter::MASK.'?expires='.ProductionFilter::MASK.'&signature='.ProductionFilter::MASK, 'around them, page=2, the accept header, issuer=Kit and the link\'s shape stay');

    $mail = $entry(EntryType::MAIL, [
        'mailable' => 'App\Mail\Invitation', 'queued' => true, 'from' => ['office@example.test' => 'Office'], 'to' => ['ada@example.test' => 'Ada', 'bo@example.test' => null], 'cc' => null, 'bcc' => ['audit@example.test' => null],
        'subject' => 'Your code is 654321', 'html' => "<a href=\"{$link}\">Accept</a>", 'raw' => 'Content-Type: text/html'."\r\n\r\n".'<a href="'.str_replace('&', '&amp;', $link).'">Accept</a>',
    ], signedIn: true);
    [$kept, $content, $left] = $redact($mail);
    telescopeFilterCheck($kept && $left === [] && $content === ['mailable' => 'App\Mail\Invitation', 'queued' => true, 'recipients' => 3, 'user' => ['id' => 7, 'name' => 'Ada', 'email' => 'ada@example.test']], 'a mail with a signed invitation link is kept as its class, queued and recipient count, without subject or body');
    [$kept, $content, $left] = $redact($entry(EntryType::NOTIFICATION, ['notification' => 'App\Notifications\StatusLink', 'queued' => false, 'notifiable' => 'App\Models\User:7', 'channel' => 'mail', 'response' => "<a href=\"https://app.test/d/4/{$delivery}/accept\">"], signedIn: true));
    telescopeFilterCheck($kept && $left === [] && $content['notification'] === 'App\Notifications\StatusLink' && $content['channel'] === 'mail' && ! isset($content['response']), 'a notification keeps its class, notifiable and channel, without the response');
    [$kept, $content, $left] = $redact($entry(EntryType::CLIENT_REQUEST, ['method' => 'POST', 'uri' => "https://api.example.test/v1/calendars/{$signUp}.ics?key={$signature}", 'headers' => ['authorization' => 'Bearer eyJhbGciOiJIUzI1NiJ9.payload.sig'], 'payload' => ['link' => $link], 'response_status' => 201, 'response_headers' => [], 'response' => ['token' => $invite], 'duration' => 120], signedIn: true));
    telescopeFilterCheck($kept && $left === [] && $content === ['uri' => 'https://api.example.test/v1/calendars/'.ProductionFilter::MASK.'.ics', 'method' => 'POST', 'response_status' => 201, 'duration' => 120, 'user' => $content['user']], 'a client request keeps method, host and path (its token masked, no query), status and duration');

    $as('production', true);
    $json = json_encode(['url' => "https://app.test/invite/{$invite}?expires=1767225600&signature={$signature}", 'status' => "https://app.test/d/4/{$delivery}/accept"]);
    [$kept, $content, $left] = $redact($entry(EntryType::JOB, ['connection' => 'database', 'queue' => 'default', 'name' => 'App\Jobs\SendInvite', 'data' => ['payload' => $json, 'token' => $invite, 'mail' => ['viewData' => ['acceptUrl' => $link]], 'invoice' => 12]]));
    telescopeFilterCheck($kept && $left === [] && $content['data']['invoice'] === 12 && $content['name'] === 'App\Jobs\SendInvite' && str_contains($content['data']['payload'], '\/d\/4\/'.ProductionFilter::MASK.'\/accept'), 'a job payload: a signed link inside JSON (escaped slashes), a token key and a link in view data are masked; the rest stays');
    [, $content] = $redact($entry(EntryType::LOG, ['level' => 'error', 'message' => "Delivery https://app.test/d/4/{$delivery}/accept failed for /sign-up/{$signUp}", 'context' => ['token' => 'x']]));
    telescopeFilterCheck($content['message'] === 'Delivery https://app.test/d/4/'.ProductionFilter::MASK.'/accept failed for /sign-up/'.ProductionFilter::MASK && $content['context']['token'] === ProductionFilter::MASK, 'a log message: delivery and sign-up tokens in links are masked');

    // /me/security while two-factor setup is pending: its props carry the QR code (which decodes to the secret) and the key. Without the page's
    // no-store header too, as a first load (Telescope keeps the view's data) and as an Inertia visit (the JSON page).
    $as('production', false);
    $leaks = [...$leaks, 'QRSVGPATHDATA', 'CONFIRMTOK123', 'CLITOKENVALUE1', 'PRIVKEYMATERIAL', 'PASSPHRASEVALUE', 'OTPVALUE99', 'QwErTyUiOpAsDfGhJkLzXcVb', 'xkqzvbnmwrtplsdfghjcvbnq'];
    $security = ['component' => 'Workspace/Account/Security/Page', 'props' => ['two_factor' => ['state' => 'pending', 'qr_svg' => '<svg><path d="QRSVGPATHDATA"/></svg>', 'secret_key' => 'TOTPKEY1JBSWY3DPEHPK3PXP', 'codes_left' => 0, 'recovery_codes' => []]]];
    foreach (['a first load' => ['view' => 'app', 'data' => ['page' => $security]], 'an Inertia visit' => $security] as $label => $response) {
        foreach (['without' => ['content-type' => 'text/html'], 'with' => ['cache-control' => 'no-store, private']] as $header => $headers) {
            [$kept, $content, $left] = $redact($signedInRequest('/me/security', ['response' => $response, 'response_headers' => $headers]));
            $props = ($content['response']['data']['page'] ?? $content['response'])['props']['two_factor'] ?? null;
            telescopeFilterCheck($kept && $left === [] && ($header === 'with' ? $content['response'] === ProductionFilter::MASK : $props['state'] === 'pending' && $props['qr_svg'] === ProductionFilter::MASK), "/me/security, {$label} {$header} no-store: the QR code and key are not stored".($header === 'without' ? ' (qr_svg masked by its key, state kept)' : ' (no body)'));
        }
    }

    // JSON inside strings: MCP's structured text repeats a pair as escaped JSON; a Livewire snapshot holds one unescaped.
    $mcp = json_encode(['content' => [['type' => 'text', 'text' => json_encode(['confirm_token' => 'CONFIRMTOK123', 'workspace' => 4])]]]);
    [$kept, $content, $left] = $redact($signedInRequest('/mcp', ['method' => 'POST', 'response' => $mcp, 'payload' => ['snapshot' => '{"data":{"password":"hunter2-password","name":"Ada"},"memo":{"id":"x"}}']]));
    telescopeFilterCheck($kept && $left === [] && str_contains($content['response'], '\"workspace\":4') && str_contains($content['payload']['snapshot'], '"name":"Ada"'), 'a secret JSON pair inside a string is masked, escaped (\"confirm_token\":\"…\") or not ("password":"…"); its neighbours stay');

    // Keys: private keys, passphrases and one-time passwords are secret; a boolean, a number or a timestamp under a secret-ish key is not.
    [, $content, $left] = $redact($entry(EntryType::LOG, ['level' => 'error', 'message' => 'x', 'context' => ['private_key' => 'PRIVKEYMATERIAL', 'ssh_passphrase' => 'PASSPHRASEVALUE', 'otp' => 'OTPVALUE99', 'emailOtp' => 'OTPVALUE99', 'cookie_consent' => true, 'tokens_used' => 5, 'password_changed_at' => '2026-12-01T10:00:00Z', 'otp_enabled' => false, 'footprint' => 'small']]));
    telescopeFilterCheck($left === [] && $content['context']['otp'] === ProductionFilter::MASK && array_slice($content['context'], 4, 5) === ['cookie_consent' => true, 'tokens_used' => 5, 'password_changed_at' => '2026-12-01T10:00:00Z', 'otp_enabled' => false, 'footprint' => 'small'], 'private_key, passphrase and otp keys are masked; cookie_consent, tokens_used, password_changed_at, otp_enabled and footprint stay ('.json_encode($content['context']).')');

    // URLs and command lines in other encodings.
    $encoded = rawurlencode($link);
    $lines = [
        'an encoded link (%2F, %3F, %26, %3D)' => "https://app.test/login?redirect={$encoded}",
        'a JSON \u0026 separator' => 'https://app.test/x?page=2\u0026signature='.$signature,
        '--token= on a command line' => 'php artisan kit:sync --token=CLITOKENVALUE1 --force',
        '--password with a space' => 'deploy --password hunter2-password --verbose',
        'a mixed-case all-letter token' => 'https://app.test/s/QwErTyUiOpAsDfGhJkLzXcVb',
        'a lowercase all-letter token' => 'https://app.test/calendars/xkqzvbnmwrtplsdfghjcvbnq.ics',
    ];
    foreach ($lines as $label => $line) {
        [, $content, $left] = $redact($entry(EntryType::LOG, ['level' => 'error', 'message' => $line]));
        telescopeFilterCheck($left === [], "{$label} is masked: ".$content['message']);
    }
    telescopeFilterCheck(str_contains($redact($entry(EntryType::LOG, ['level' => 'error', 'message' => $lines['--token= on a command line']]))[1]['message'], '--force') && str_contains($redact($entry(EntryType::LOG, ['level' => 'error', 'message' => $lines['a JSON \u0026 separator']]))[1]['message'], 'page=2'), 'around them, --force and page=2 stay');
    // Concierge's invitation token (InviteMember: InvitationTokens::generate(), 43 base64url characters, - and _ included).
    $tokens = array_map(fn (): string => InvitationTokens::generate()['token'], range(1, 300));
    $tokens[] = 'a-B_c9-D_e8-F_g7-H_i6-J_k5-L_m4-N_o3-P_q2r';
    $unmasked = array_filter($tokens, fn (string $token): bool => str_contains($redact($entry(EntryType::LOG, ['level' => 'error', 'message' => "https://app.test/invitations/{$token}/accept"]))[1]['message'], $token));
    telescopeFilterCheck($unmasked === [], '300 invitation tokens from Concierge\'s InvitationTokens::generate(), and one dense with - and _, are masked in a link');
    $words = ['annual-roof-inspection-2026-north', 'AuthenticateSessionMiddleware', 'confirmed-two-factor-authentication', 'XMLHttpRequestUploadHandler', 'HTTPRequestHandlerFactory', 'EnsureEmailIsVerifiedForWorkspace', 'IsAValidUUIDTokenForAUser', 'SESSION_SECURE_COOKIE_DEFAULT', 'HttpClientRequestSentListener'];
    $masked = array_filter($words, fn (string $word): bool => ! str_contains($redact($entry(EntryType::LOG, ['level' => 'error', 'message' => "/var/www/app/{$word}/{$word}.php"]))[1]['message'], $word));
    telescopeFilterCheck($masked === [], 'slugs, CamelCase and acronym names and constants in paths stay ('.implode(', ', $masked).')');

    // Long strings: a JSON value past the JIT stack (about 8.5 KB without possessive groups) once made preg fail, and the string was stored as "".
    $note = str_repeat('roof repair notes ', 1150);
    [$kept, $content, $left] = $redact($signedInRequest('/mcp', ['method' => 'POST', 'response' => json_encode(['note' => $note, 'confirm_token' => 'CONFIRMTOK123', 'workspace' => 4])]));
    telescopeFilterCheck($kept && $left === [] && strlen($note) > 20000 && str_contains($content['response'], json_encode($note)) && str_contains($content['response'], '"workspace":4'), 'a 20 KB JSON value keeps its non-secret neighbours and masks confirm_token ('.strlen($content['response']).' bytes stored)');
    $long = [
        'a 500 KB query value' => 'https://app.test/x?data='.str_repeat('a%20b', 100000).'&signature='.$signature,
        'a 500 KB escaped JSON value' => '{\"note\":\"'.str_repeat('x', 500000).'\",\"confirm_token\":\"CONFIRMTOK123\"}',
        'a 500 KB JSON value' => '{"note":"'.str_repeat('y\"', 250000).'","confirm_token":"CONFIRMTOK123"}',
    ];
    foreach ($long as $label => $line) {
        [, $content, $left] = $redact($entry(EntryType::LOG, ['level' => 'error', 'message' => $line]));
        telescopeFilterCheck($left === [] && strlen($content['message']) > 500000 && strlen($content['message']) < strlen($line) + 16, "{$label} is stored with its secret masked, not as \"\" (".strlen($content['message']).' bytes)');
    }
    // A pass that still fails masks the whole string.
    [$jit, $backtrack] = [ini_get('pcre.jit'), ini_get('pcre.backtrack_limit')];
    $failing = $entry(EntryType::LOG, ['level' => 'error', 'message' => "see {$link}"]);
    ini_set('pcre.jit', '0');
    ini_set('pcre.backtrack_limit', '1');
    try {
        $filter($failing);
    } finally {
        ini_set('pcre.jit', (string) $jit);
        ini_set('pcre.backtrack_limit', (string) $backtrack);
    }
    telescopeFilterCheck($failing->content['message'] === ProductionFilter::MASK, 'when preg fails (backtrack limit 1, JIT off), the string is stored as the mask, never "" or whole ('.json_encode($failing->content['message']).')');

    // A normal signed-in request keeps every useful field as recorded.
    $as('production', false);
    $normal = [
        'method' => 'POST', 'uri' => '/workspaces/12/invoices/0f0e6d8a-4b1f-4c55-9f0e-6a1b2c3d4e5f?page=2&sort=-date', 'controller_action' => 'App\Http\Controllers\InvoiceController@update',
        'middleware' => ['web', 'auth'], 'headers' => ['accept' => 'text/html', 'user-agent' => 'Mozilla/5.0', 'x-inertia' => 'true'],
        'payload' => ['title' => 'Roof repair', 'amount' => 1200, 'postal_code' => 'M5V 2T6', 'slug' => 'annual-roof-inspection-2026-north'],
        'session' => ['_flash' => ['old' => []]], 'response_status' => 200, 'response_headers' => ['cache-control' => 'no-cache, private'],
        'response' => ['component' => 'Invoices/Edit', 'props' => ['invoice' => ['id' => 12, 'number' => 'INV-2026-0012'], 'back' => '/workspaces/12/invoices']],
        'duration' => 42, 'memory' => 8, 'trace' => ['/var/www/vendor/laravel/framework/src/Illuminate/Foundation/Http/Middleware/AuthenticateSessionMiddleware.php'],
    ];
    [$kept, $content] = $redact($e = $signedInRequest('/x', $normal));
    unset($content['user'], $content['hostname']);
    telescopeFilterCheck($kept && $content === $normal, 'a normal signed-in request is kept with every field as recorded: URI, UUID, slug, postal code, headers, payload, props, duration, file path');
    $as('local', false);
    [$kept, $content] = $redact($signedInRequest('/user/two-factor-secret-key', ['response' => ['secretKey' => 'TOTPKEY1JBSWY3DPEHPK3PXP']]));
    telescopeFilterCheck($kept && $content['response'] === ['secretKey' => 'TOTPKEY1JBSWY3DPEHPK3PXP'], 'outside production nothing is redacted');
    $as('production', false);
    config(['telescope.log_everything' => true]);
    [$kept, , $left] = $redact($signedInRequest('/user/two-factor-secret-key', ['response' => ['secretKey' => 'TOTPKEY1JBSWY3DPEHPK3PXP']]));
    [$guestKept, , $guestLeft] = $redact($entry(EntryType::MAIL, ['mailable' => 'App\Mail\SignUp', 'html' => "https://app.test/sign-up/{$signUp}"]));
    telescopeFilterCheck($kept && $left === [] && $guestKept && $guestLeft === [], 'telescope.log_everything keeps everything in production, still redacted');
    config(['telescope.log_everything' => false]);

    // Through Telescope itself: register(), record and store, as a request's terminate would.
    $as('production', false);
    Telescope::$filterUsing = [];
    ProductionFilter::register();
    telescopeFilterCheck(count(Telescope::$filterUsing) === 1, 'register() adds one filter to Telescope');
    Telescope::startRecording(false);
    $store = function () use ($app, &$queries): int {
        $queries = 0;
        Telescope::store($app->make(EntriesRepository::class));

        return $queries;
    };
    SpyEntry::$monitoredTagCalls = 0;
    $queries = 0;
    Telescope::recordQuery($entry(EntryType::QUERY, ['sql' => 'select 1', 'slow' => false, 'time' => 1.0], ['watched']));
    Telescope::recordLog($entry(EntryType::LOG, ['level' => 'info', 'message' => 'hello']));
    Telescope::recordView($entry(EntryType::VIEW, ['name' => 'welcome']));
    Telescope::recordRequest($entry(EntryType::REQUEST, $request, ['watched']));
    $recorded = $queries;
    $stored = $store();
    $calls = SpyEntry::$monitoredTagCalls;
    telescopeFilterCheck($recorded === 0 && $stored === 0 && $calls === 0 && DB::table('telescope_entries')->count() === 0, "a guest's successful request through Telescope: nothing stored, no hasMonitoredTag(), zero queries ({$recorded} while recording, {$stored} storing)");
    Telescope::recordRequest($entry(EntryType::REQUEST, ['response_status' => 500] + $request));
    Telescope::recordQuery($entry(EntryType::QUERY, ['sql' => 'select 1', 'slow' => true, 'time' => 900.0]));
    $store();
    telescopeFilterCheck(DB::table('telescope_entries')->orderBy('sequence')->pluck('type')->all() === ['request', 'query'], "a guest's failed request through Telescope: the request and the slow query are stored");
    DB::table('telescope_entries')->delete();
    Telescope::recordRequest($entry(EntryType::REQUEST, $request, signedIn: true));
    Telescope::recordView($entry(EntryType::VIEW, ['name' => 'welcome'], ['watched'], signedIn: true));
    $store();
    telescopeFilterCheck(DB::table('telescope_entries')->orderBy('sequence')->pluck('type')->all() === ['request', 'view'], 'a signed-in request through Telescope: the request and the view with a monitored tag are stored');
    DB::table('telescope_entries')->delete();
    Telescope::recordRequest($signedInRequest('/user/two-factor-secret-key', ['response' => ['secretKey' => 'TOTPKEY1JBSWY3DPEHPK3PXP']]));
    Telescope::recordMail($entry(EntryType::MAIL, ['mailable' => 'App\Mail\Invitation', 'to' => ['ada@example.test' => null], 'html' => "<a href=\"{$link}\">Accept</a>", 'raw' => $link], signedIn: true));
    $store();
    $rows = DB::table('telescope_entries')->pluck('content')->implode("\n");
    telescopeFilterCheck(DB::table('telescope_entries')->count() === 2 && array_filter($leaks, fn (string $leak): bool => str_contains($rows, $leak)) === [], 'through Telescope: a two-factor answer and an invitation mail are stored with no secret in telescope_entries');
    // A failed job: the job entry is stored when queued, and its failure arrives later as an update, which passes no filter.
    DB::table('telescope_entries')->delete();
    $as('production', true);
    $job = $entry(EntryType::JOB, ['status' => 'pending', 'name' => 'App\Jobs\Deliver', 'data' => ['invoice' => 12]]);
    Telescope::recordJob($job);
    $store();
    Telescope::recordUpdate(EntryUpdate::make($job->uuid, EntryType::JOB, ['status' => 'failed', 'exception' => ['message' => "Delivery https://app.test/d/4/{$delivery}/accept refused --token=CLITOKENVALUE1", 'trace' => []]]));
    $store();
    $stored = json_decode((string) DB::table('telescope_entries')->where('uuid', $job->uuid)->value('content'), true);
    telescopeFilterCheck(($stored['status'] ?? null) === 'failed' && ($stored['exception']['message'] ?? null) === 'Delivery https://app.test/d/4/'.ProductionFilter::MASK.'/accept refused --token='.ProductionFilter::MASK, 'through Telescope: a failed job\'s exception message, an update, is masked like the exception entry ('.json_encode($stored['exception']['message'] ?? null).')');
    Telescope::stopRecording();
    Telescope::$filterUsing = [];

    echo "Telescope production filter checks on synthetic entries and Telescope's database storage (SQLite); not covered: an app's own TelescopeServiceProvider and a real HTTP request.\n";
} catch (Throwable $error) {
    fwrite(STDERR, 'FAIL '.$error->getMessage()."\n");
    exit(1);
}
