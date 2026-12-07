<?php

// FluentMailMessage and the mail conformance scanner, on a synthetic app with no provider of the kit's: every block renders through the layout, escaped by
// default, text part without the preheader, macroable, and the scanner flags a Mailable, the Mail facade and a stock MailMessage.
use Carbon\CarbonImmutable;
use Illuminate\Config\Repository;
use Illuminate\Container\Container;
use Illuminate\Events\EventServiceProvider;
use Illuminate\Filesystem\FilesystemServiceProvider;
use Illuminate\Foundation\Application;
use Illuminate\Mail\MailServiceProvider;
use Illuminate\Mail\Markdown;
use Illuminate\Support\Facades\Facade;
use Illuminate\Translation\TranslationServiceProvider;
use Illuminate\View\ViewServiceProvider;
use Tey\Kit\Features\SessionUi\Notifications\AccountMail;
use Tey\Kit\Features\SessionUi\Notifications\InviteNotification;
use Tey\Kit\Mail\FluentMailMessage;
use Tey\Kit\Mail\MailConformance;

$loader = require $argv[1];
$loader->addPsr4('Tey\\Kit\\', dirname(__DIR__).'/src', true);

function mailCheck(bool $ok, string $message): void
{
    if (! $ok) {
        throw new RuntimeException($message);
    }
    echo 'PASS '.$message."\n";
}

function tidy(FluentMailMessage $mail): string
{
    return (string) preg_replace('/ style="[^"]*"/', '', (string) $mail->render());
}

$root = sys_get_temp_dir().'/kit-mail-'.bin2hex(random_bytes(8));
mkdir($root.'/storage/framework/views', 0777, true);
file_put_contents($root.'/composer.json', '{"autoload":{"psr-4":{"App\\\\":"app/"}}}');
register_shutdown_function(function () use ($root): void {
    exec('rm -rf '.escapeshellarg($root));
});

try {
    $app = new Application($root);
    Container::setInstance($app);
    $app->instance('config', new Repository(['app' => ['name' => 'Synthetic', 'url' => 'https://example.test', 'locale' => 'en', 'fallback_locale' => 'en'], 'view' => ['paths' => [], 'compiled' => $root.'/storage/framework/views'], 'mail' => ['markdown' => ['theme' => 'default', 'paths' => []]]]));
    Facade::setFacadeApplication($app);
    $app->register(new FilesystemServiceProvider($app));
    $app->register(new EventServiceProvider($app));
    $app->register(new TranslationServiceProvider($app));
    $app->register(new ViewServiceProvider($app));
    $app->register(new MailServiceProvider($app));
    // The repro: a renderer resolved before the first composer (a queue worker, an earlier mail) has already read its component paths.
    $app->make(Markdown::class);

    $mail = (new FluentMailMessage)->subject('Hi')->preheader('Quick look inside')->headline('Report <b>ready</b>')
        ->paragraph('Value is *not* bold & <script>alert(1)</script>')
        ->facts(['Client' => 'Jane_Doe', 'Skipped' => null])
        ->table(['Item', 'Amount'], [['Pipe | split', '$10']])
        ->panel('Panel text')->callout('Heads up', 'Expires soon')
        ->bullets(['- one', 'two'])->quote('> quoted')->divider()
        ->section('Next steps', fn (FluentMailMessage $m) => $m->paragraph('Inside section'))
        ->button('Open', 'https://example.test/a')->button('Details', 'https://example.test/b', 'secondary')
        ->markdown('**raw bold**');
    $html = tidy($mail);

    mailCheck(str_contains($html, 'Quick look inside'), 'the preheader reaches the html part, with Markdown resolved before the composer');
    mailCheck(str_contains($html, '<h1>Report &lt;b&gt;ready&lt;/b&gt;</h1>') && ! str_contains($html, '<script>') && ! str_contains($html, '<em>not</em>'), 'text is escaped by default, HTML and markdown');
    mailCheck(str_contains($html, '<strong>Client:</strong> Jane_Doe') && ! str_contains($html, 'Skipped'), 'facts render bold labels and skip empty values');
    mailCheck(str_contains($html, '<th>Item</th>') && str_contains($html, 'Pipe | split'), 'a table escapes its pipes');
    mailCheck(str_contains($html, 'Panel text') && str_contains($html, '<strong>Heads up</strong>') && str_contains($html, '- one'), 'panel, callout and escaped bullets render');
    mailCheck(str_contains($html, '<blockquote>') && str_contains($html, '<hr') && str_contains($html, '<h2>Next steps</h2>'), 'quote, divider and section render');
    mailCheck(str_contains($html, 'href="https://example.test/a"') && str_contains($html, '<a href="https://example.test/b">Details</a>'), 'primary buttons and secondary links render');
    mailCheck(str_contains($html, '<strong>raw bold</strong>'), 'markdown() is the explicit raw escape hatch');

    $text = (string) $app->make(Markdown::class)->renderText($mail->markdown, $mail->data());
    mailCheck(str_contains($text, 'Open: https://example.test/a') && ! str_contains($text, 'Quick look inside'), 'the text part lists button URLs and omits the preheader');

    FluentMailMessage::macro('signoff', fn () => $this->note('The team'));
    mailCheck(str_contains(tidy((new FluentMailMessage)->signoff()), '<em>The team</em>'), 'the composer is macroable');
    mailCheck(count(array_filter((array) config('mail.markdown.paths'), fn ($path) => str_ends_with($path, 'fluent-mail'))) === 1, 'registering twice adds the component path once');

    $mail = (new FluentMailMessage)->line('One')->button('Verify', 'https://example.test/verify')->button('Other', 'https://example.test/other')->button('Help', 'https://example.test/help', 'secondary');
    mailCheck($mail->actionText === 'Verify' && $mail->actionUrl === 'https://example.test/verify', 'the first filled button() is the mail\'s action (actionText and actionUrl, as Laravel\'s action() sets them); later buttons and plain links do not replace it');
    $mail = (new FluentMailMessage)->button('Help', 'https://example.test/help', 'secondary');
    mailCheck($mail->actionUrl === null, 'a plain-link (secondary) button is not the action');
    $mail = (new FluentMailMessage)->greeting('Hello!')->line('One')->action('Go', 'https://example.test/go');
    mailCheck($mail->actionUrl === 'https://example.test/go' && str_contains(tidy($mail), 'Hello!'), 'stock greeting, line and action keep working in order');

    $app_dir = $root.'/app';
    mkdir($app_dir.'/Notifications', 0777, true);
    file_put_contents($app_dir.'/Notifications/Good.php', "<?php\nuse Tey\\Kit\\Mail\\FluentMailMessage;\nclass Good { public function toMail() { return new FluentMailMessage; } }\n");
    mailCheck(MailConformance::offenders($app_dir) === [], 'a notification composed with FluentMailMessage conforms');
    file_put_contents($app_dir.'/Notifications/Stock.php', "<?php\nuse Illuminate\\Notifications\\Messages\\MailMessage;\nclass Stock { public function toMail() { return new MailMessage; } }\n");
    file_put_contents($app_dir.'/Notifications/Mailer.php', "<?php\nuse Illuminate\\Mail\\Mailable;\nclass Mailer extends Mailable {}\nMail::to('a@example.test')->send(new Mailer);\n");
    $offenders = MailConformance::offenders($app_dir);
    mailCheck(count($offenders) === 3 && in_array('Notifications/Stock.php composes mail without FluentMailMessage', $offenders, true) && in_array('Notifications/Mailer.php extends Mailable', $offenders, true) && in_array('Notifications/Mailer.php uses the Mail facade', $offenders, true), 'a stock MailMessage, a Mailable and the Mail facade are each flagged');

    // The kit's branded views are appended: a host's published vendor/mail wins, and the kit's apply where the host has none.
    $kitMail = dirname(__DIR__).'/resources/views/mail';
    mkdir($root.'/host-mail/html', 0777, true);
    file_put_contents($root.'/host-mail/html/header.blade.php', '<tr><td>HOST HEADER {{ $slot }}</td></tr>');
    config(['mail.brand' => ['identity' => 'Synthetic', 'sender' => '', 'manage_url' => 'https://example.test/n', 'accent' => '#52525b', 'accent_foreground' => '#fefefe', 'button' => '#123456']]);
    config(['mail.markdown.paths' => [$root.'/host-mail']]);
    FluentMailMessage::appendMailPath($kitMail);
    FluentMailMessage::appendMailPath($kitMail);
    mailCheck(config('mail.markdown.paths') === [$root.'/host-mail', $kitMail], 'the kit mail path is appended once, after the host\'s');
    $html = (string) (new FluentMailMessage)->subject('Hi')->button('Go', 'https://example.test/go')->render();
    mailCheck(str_contains($html, 'HOST HEADER') && str_contains($html, 'background-color: #123456;'), 'a host vendor/mail header beats the kit\'s while the kit\'s button (its configured fill) still applies');
    config(['mail.markdown.paths' => []]);
    FluentMailMessage::appendMailPath($kitMail);
    FluentMailMessage::register();
    $html = (string) (new FluentMailMessage)->subject('Hi')->paragraph('x')->render();
    mailCheck(! str_contains($html, 'HOST HEADER') && str_contains($html, '<td class="header" align="center"') && ! str_contains($html, 'border-bottom: 2px solid'), 'with no host views the kit\'s centred header applies');

    // Laravel's standard subcopy for the primary action, in both parts: the first filled button, or action(); none without a button.
    $subcopy = static fn (FluentMailMessage $m): array => [(string) preg_replace('/ style="[^"]*"/', '', (string) $m->render()), (string) app(Markdown::class)->renderText($m->markdown, $m->data())];
    [$html, $text] = $subcopy((new FluentMailMessage)->subject('Report')->paragraph('Ready.')->button('Download the report', 'https://example.test/r/1')->button('Later', 'https://example.test/later'));
    mailCheck(str_contains($html, 'If you\'re having trouble clicking the "Download the report" button') && str_contains($html, '<span class="break-all"><a href="https://example.test/r/1">https://example.test/r/1</a></span>') && ! str_contains($html, '"Later" button'), 'the html part has Laravel\'s subcopy for the first button only');
    mailCheck(str_contains($text, 'If you\'re having trouble clicking the "Download the report" button') && str_contains($text, 'https://example.test/r/1'), 'the text part has the same subcopy');
    [$html, $text] = $subcopy((new FluentMailMessage)->subject('Preview')->paragraph('Ready.')->button('Open the report', '#'));
    mailCheck(! str_contains($html, 'having trouble clicking') && ! str_contains($text, 'having trouble clicking') && ! str_contains($html, '>#</a>'), 'a button with no real URL yet ("#", as a preview or test send has) gets no fallback line, never a bare "#"');
    [$html] = $subcopy((new FluentMailMessage)->subject('Hi')->button('Plain', 'https://example.test/p')->action('Open it', 'https://example.test/o'));
    mailCheck(str_contains($html, '"Open it" button') && ! str_contains($html, '"Plain" button'), 'action() is the primary action when set');
    [$html, $text] = $subcopy((new FluentMailMessage)->subject('Hi')->paragraph('No buttons.')->button('Docs', 'https://example.test/d', 'secondary'));
    mailCheck(! str_contains($html, 'having trouble clicking') && ! str_contains($text, 'having trouble clicking'), 'no subcopy without a filled button');
    app('translator')->addLines(['*.If you\'re having trouble clicking the ":actionText" button, copy and paste the URL below'."\n".'into your web browser:' => 'Klappt der Knopf ":actionText" nicht? Diese Adresse öffnen:'], 'de');
    app()->setLocale('de');
    [$html] = $subcopy((new FluentMailMessage)->subject('Hi')->button('Öffnen', 'https://example.test/o'));
    app()->setLocale('en');
    mailCheck(str_contains($html, 'Klappt der Knopf &quot;Öffnen&quot; nicht?') || str_contains($html, 'Klappt der Knopf "Öffnen" nicht?'), 'the subcopy uses Laravel\'s lang key, so a translation applies');

    $invite = new InviteNotification('Ada', 'Acme', 'Synthetic', 'https://example.test/i/1', CarbonImmutable::parse('2026-01-02'), 'Come & see');
    $mail = $invite->toMail(new stdClass);
    $html = tidy($mail);
    mailCheck($mail instanceof FluentMailMessage && $mail->preheaderText === 'Come & see' && str_contains($html, 'Ada invited you to Acme') && str_contains($html, 'Come &amp; see') && str_contains($html, 'href="https://example.test/i/1"'), 'the kit\'s invitation is composed with FluentMailMessage');
    mailCheck(MailConformance::offenders(dirname(__DIR__).'/src') === [], 'the kit\'s own src conforms to the mail rules');

    // Laravel's fallback only (#1179, #1192): its "having trouble clicking" line once in each part, the link once in that line, and no hand-rolled
    // fallback paragraph ("If the button does not work…") in any kit mail.
    $fallback = static function (FluentMailMessage $m, string $url) use ($subcopy): array {
        [$html, $text] = $subcopy($m);
        $visible = html_entity_decode(strip_tags($html));
        // The text part's button line ("Label: url") is the button itself, not a fallback.
        $text = (string) preg_replace('/^.*: '.preg_quote($url, '/').'$/m', '', $text, 1);
        $handRolled = (int) preg_match('/button (does not|doesn.t) work|open this link/i', $visible.$text);

        return [substr_count($visible, 'having trouble clicking'), substr_count($text, 'having trouble clicking'), substr_count($visible, $url), substr_count($text, $url), $handRolled];
    };
    foreach ([
        'generic' => [(new FluentMailMessage)->subject('Report')->paragraph('Ready.')->button('Download the report', 'https://example.test/r/9'), 'https://example.test/r/9'],
        'action()' => [(new FluentMailMessage)->subject('Hi')->paragraph('Ready.')->action('Open it', 'https://example.test/o/9'), 'https://example.test/o/9'],
        'invite' => [$invite->toMail(new stdClass), 'https://example.test/i/1'],
        'reset' => [(static function () { \Illuminate\Auth\Notifications\ResetPassword::createUrlUsing(fn () => 'https://example.test/reset/tok'); $m = AccountMail::resetPassword(new stdClass, 'tok'); \Illuminate\Auth\Notifications\ResetPassword::$createUrlCallback = null; return $m; })(), 'https://example.test/reset/tok'],
        'verify' => [AccountMail::verifyEmail('https://example.test/verify/1'), 'https://example.test/verify/1'],
    ] as $name => [$m, $url]) {
        mailCheck($fallback($m, $url) === [1, 1, 1, 1, 0], "the {$name} mail has Laravel's fallback line once, its link once in it, and no hand-rolled fallback, HTML and text (".implode(', ', $fallback($m, $url)).')');
    }

    // The invitation's button stays neutral (#1182): a long workspace name lives in the heading and paragraph, which wrap, never the fixed-width button.
    $long = '10C Shared Space for the Northern Regional Appraisal Cooperative';
    $mail = (new InviteNotification('Ada', $long, 'Synthetic', 'https://example.test/i/2', CarbonImmutable::parse('2026-01-02'), null))->toMail(new stdClass);
    $html = tidy($mail);
    $label = (string) preg_replace('/\s+/', ' ', trim(strip_tags((string) preg_replace('/^.*?<a[^>]*href="https:\/\/example\.test\/i\/2"[^>]*>(.*?)<\/a>.*$/s', '$1', $html))));
    mailCheck($label === 'Accept invitation' && substr_count(html_entity_decode(strip_tags($html)), $long) >= 2, "a long workspace name stays out of the invitation's button and in its body (button: {$label})");

    // Tenant mail: powered_by leads with the tenant (no ©, no credit), its address and contact, then Powered by; the header has no product link.
    $tenant = (new FluentMailMessage)->as(['name' => 'Ronnie Renos', 'identity' => 'Ronnie Renos', 'postal_address' => '12 Main St, Guelph', 'support_email' => 'ronnie@example.test', 'powered_by' => ['name' => 'Bluecone', 'url' => 'https://bluecone.example']])->subject('Job update')->paragraph('x');
    $th = (string) $tenant->render();
    $tt = (string) app(Markdown::class)->renderText($tenant->markdown, $tenant->data());
    mailCheck(str_contains($th, 'Ronnie Renos') && str_contains($th, '12 Main St, Guelph · ronnie@example.test') && str_contains($th, 'href="https://bluecone.example"') && str_contains($th, 'Powered by Bluecone') && ! str_contains($th, '©') && ! str_contains($th, ' by Tey') && ! str_contains($th, 'href="'.config('app.url').'"'), 'tenant mail: tenant name, address and contact, Powered by linked, no ©, credit or product header link');
    mailCheck(str_contains($tt, '12 Main St, Guelph · ronnie@example.test') && str_contains($tt, 'Powered by Bluecone: https://bluecone.example') && ! str_contains($tt, '©'), 'tenant mail text part matches');
    $linked = (string) (new FluentMailMessage)->as(['name' => 'Ronnie Renos', 'url' => 'https://ronnie.example', 'powered_by' => ['name' => 'Bluecone']])->subject('x')->paragraph('x')->render();
    mailCheck(str_contains($linked, 'href="https://ronnie.example"'), 'a brand url links the tenant header');
    $platform = (string) (new FluentMailMessage)->subject('x')->paragraph('x')->render();
    mailCheck(! str_contains($platform, 'Powered by') && str_contains($platform, 'href="'.config('app.url').'"'), 'platform mail is unchanged');

    echo "Fluent mail checks passed.\n";
} catch (Throwable $error) {
    fwrite(STDERR, 'FAIL '.$error->getMessage()."\n");
    exit(1);
}
