<?php

// The kit's mail in light and dark, rendered on a synthetic app. This writes nothing unless asked: it renders the branded layout (a lockup drawn for a light
// background, the neutral brand and a light accent with dark text) and checks the parts a dark-mode client can't undo. The lockup is sent on its own opaque
// light plate, so dark ink stays on white wherever the header goes dark; the button is light text on a fill that holds 4.5:1; its label wraps only between
// words; the layout declares `light dark` with prefers-color-scheme and Outlook's [data-ogsc]/[data-ogsb] rules. It then compares the render with the
// snapshots in browser/mail/, which the browser suite opens in Chromium in light and dark (axe contrast, no mid-word wrap at phone width). After a change to the
// mail views, run it with --write to refresh them. No mail client, inbox or provider is used.
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Config\Repository;
use Illuminate\Container\Container;
use Illuminate\Filesystem\FilesystemServiceProvider;
use Illuminate\Foundation\Application;
use Illuminate\Http\Request;
use Illuminate\Mail\MailServiceProvider;
use Illuminate\Support\Facades\Facade;
use Illuminate\Translation\TranslationServiceProvider;
use Illuminate\View\ViewServiceProvider;
use Tey\Kit\Brand;
use Tey\Kit\Features\SessionUi\Notifications\AccountMail;
use Tey\Kit\Mail\FluentMailMessage;

$loader = require $argv[1];
$loader->addPsr4('Tey\\Kit\\', dirname(__DIR__).'/src', true);
$write = in_array('--write', $argv, true);

function renderCheck(bool $ok, string $message): void
{
    if (! $ok) {
        throw new RuntimeException($message);
    }
    echo 'PASS '.$message."\n";
}

$root = sys_get_temp_dir().'/kit-mail-render-'.bin2hex(random_bytes(8));
mkdir($root.'/storage/framework/views', 0777, true);
mkdir($root.'/storage/framework/cache', 0777, true);
mkdir($root.'/public', 0777, true);
file_put_contents($root.'/composer.json', '{"autoload":{"psr-4":{"App\\\\":"app/"}}}');
register_shutdown_function(function () use ($root): void {
    exec('rm -rf '.escapeshellarg($root));
});

try {
    renderCheck(function_exists('imagecreatefrompng'), 'GD is loaded (the lockup plate needs it)');
    $app = new Application($root);
    Container::setInstance($app);
    $kit = require dirname(__DIR__).'/config/kit.php';
    $kit['brand']['copyright'] = false;
    // An invented operator: the kit ships none.
    $kit['brand'] = [...$kit['brand'], 'legal_name' => 'Acme Ltd.', 'postal_address' => '1 Main St, Springfield, ON A1A 1A1, Canada', 'support_email' => 'support@acme.test'];
    $app->instance('config', new Repository(['app' => ['name' => 'Northwind Farms', 'url' => 'https://acme.test', 'locale' => 'en', 'fallback_locale' => 'en'], 'kit' => $kit, 'view' => ['paths' => [], 'compiled' => $root.'/storage/framework/views'], 'mail' => ['markdown' => ['theme' => 'default', 'paths' => []]], 'auth' => ['defaults' => ['passwords' => 'users'], 'passwords' => ['users' => ['expire' => 60]]]]));
    Facade::setFacadeApplication($app);
    $app->register(new FilesystemServiceProvider($app));
    $app->register(new TranslationServiceProvider($app));
    $app->register(new ViewServiceProvider($app));
    $app->register(new MailServiceProvider($app));
    $app->instance('request', Request::create('https://acme.test/'));
    $app['url']->setRequest($app['request']);
    $app['router']->get('reset-password/{token}', fn () => '')->name('password.reset');
    // The stop link's route, as the kit's branded mail registers it (MailSuppressions), so a guest's footer offers "Stop these emails".
    $app['router']->match(['GET', 'POST'], 'mail/stop', fn () => '')->name('kit.mail.stop');
    $app['router']->getRoutes()->refreshNameLookups();
    FluentMailMessage::appendMailPath(dirname(__DIR__).'/resources/views/mail');

    // A lockup drawn for a light background: near-black ink (a mark and a wordmark's bars) on transparency, 2x the 220px it shows at.
    $ink = imagecreatetruecolor(440, 80);
    imagealphablending($ink, false);
    imagesavealpha($ink, true);
    imagefill($ink, 0, 0, imagecolorallocatealpha($ink, 0, 0, 0, 127));
    $dark = imagecolorallocatealpha($ink, 24, 24, 27, 0);
    imagefilledellipse($ink, 40, 40, 64, 64, $dark);
    foreach ([[96, 18, 250, 34], [96, 46, 400, 62]] as [$x1, $y1, $x2, $y2]) {
        imagefilledrectangle($ink, $x1, $y1, $x2, $y2, $dark);
    }
    imagepng($ink, $root.'/public/mail-lockup.png');

    // The plate: opaque white at the corners' inside and the margin, the ink kept, the lockup 220px wide in the header.
    $plated = Brand::plateMailLockup($root.'/public/mail-lockup.png');
    renderCheck(is_string($plated) && is_file($plated), 'the lockup is plated');
    $image = imagecreatefrompng($plated);
    [$w, $h] = [imagesx($image), imagesy($image)];
    $rgba = fn (int $x, int $y): array => (static fn (int $c): array => [($c >> 16) & 255, ($c >> 8) & 255, $c & 255, ($c >> 24) & 127])(imagecolorat($image, $x, $y));
    renderCheck($w === 440 + 40 && $h === 80 + 40, 'the plate adds a margin of a quarter of the lockup\'s height on each side ('.$w.'x'.$h.')');
    renderCheck($rgba(12, 4) === [255, 255, 255, 0] && $rgba(intdiv($w, 2), 2) === [255, 255, 255, 0] && $rgba($w - 3, intdiv($h, 2)) === [255, 255, 255, 0], 'the margin is opaque white, so no dark header shows through it');
    renderCheck($rgba(0, 0)[3] === 127, 'the plate\'s corners are rounded (transparent outside the radius)');
    renderCheck(Brand::contrast(sprintf('#%02x%02x%02x', ...array_slice($rgba(20 + 40, 20 + 40), 0, 3)), '#ffffff') >= 4.5, 'the ink reads on the plate at 4.5:1 or more');
    renderCheck(Brand::plateMailLockup($root.'/public/mail-lockup.png') === $plated, 'the plate is made once per lockup (keyed by its content)');
    file_put_contents($root.'/public/broken.png', "\x89PNG\r\n\x1a\nnot really");
    renderCheck(Brand::plateMailLockup($root.'/public/broken.png') === null, 'a PNG GD can\'t read is not plated (the lockup goes as it is)');

    // The button: the configured fill or the brand's, with white or near-black text at 4.5:1, in light and dark; the dark fill holds 3:1 on the dark card.
    $aa = fn (array $b): bool => Brand::contrast($b['foreground'], $b['background']) >= 4.5 && Brand::contrast($b['foreground_dark'], $b['background_dark']) >= 4.5;
    $visible = fn (array $b): bool => Brand::contrast($b['background_dark'], Brand::MAIL_CARD_DARK) >= 3.0;
    foreach ([
        'the neutral brand (as before: zinc, white text)' => [[], '#52525b', '#ffffff'],
        'a dark accent' => [['accent' => '#1d4ed8'], '#1d4ed8', '#ffffff'],
        'a light accent (the accent, near-black text)' => [['accent' => '#facc15'], '#facc15', '#09090b'],
        'an ink brand (style mono, ink #28231f): near-black fill, white text' => [['style' => 'mono', 'ink' => '#28231f'], '#28231f', '#ffffff'],
        'a configured button #28231f' => [['mail' => ['button' => '#28231F']], '#28231f', '#ffffff'],
        'a configured light button' => [['mail' => ['button' => '#fde68a']], '#fde68a', '#09090b'],
        'an invalid button colour (the accent instead)' => [['accent' => '#1d4ed8', 'mail' => ['button' => 'orange', 'button_dark' => '']], '#1d4ed8', '#ffffff'],
        'an empty button colour (the accent instead)' => [['accent' => '#1d4ed8', 'mail' => ['button' => '  ']], '#1d4ed8', '#ffffff'],
    ] as $label => [$brand, $background, $foreground]) {
        $button = Brand::mailButton(Brand::mailFor($brand));
        renderCheck($button['background'] === $background && $button['foreground'] === $foreground && $aa($button) && $visible($button), 'the mail button for '.$label.' is '.$foreground.' on '.$background.' ('.round(Brand::contrast($foreground, $background), 2).':1), dark '.$button['foreground_dark'].' on '.$button['background_dark'].' ('.round(Brand::contrast($button['background_dark'], Brand::MAIL_CARD_DARK), 2).':1 on the card)');
    }
    $ab = Brand::mailButton(Brand::mailFor(['mail' => ['button' => '#28231f']]));
    renderCheck($ab['background_dark'] !== '#28231f' && Brand::contrast($ab['background_dark'], Brand::MAIL_CARD_DARK) >= 3.0 && Brand::contrast($ab['foreground_dark'], $ab['background_dark']) >= 4.5, '#28231f with no dark value is lifted in dark mode to '.$ab['background_dark'].' ('.round(Brand::contrast($ab['background_dark'], Brand::MAIL_CARD_DARK), 2).':1 on the card), with '.$ab['foreground_dark'].' text at AA');
    $set = Brand::mailButton(Brand::mailFor(['mail' => ['button' => '#28231f', 'button_dark' => '#fb923c']]));
    renderCheck($set['background_dark'] === '#fb923c' && $set['foreground_dark'] === '#09090b', 'a configured dark button that holds 3:1 is used as it is, with near-black text');
    $low = Brand::mailButton(Brand::mailFor(['mail' => ['button_dark' => '#1c1917']]));
    renderCheck($low['background_dark'] !== '#1c1917' && $visible($low) && $aa($low), 'a configured dark button under 3:1 on the card is lifted to '.$low['background_dark']);
    $accentDark = Brand::mailButton(Brand::mailFor(['accent' => '#1d4ed8', 'accent_dark' => '#93c5fd']));
    renderCheck($accentDark['background_dark'] === '#93c5fd' && $accentDark['foreground_dark'] === '#09090b', 'with no dark button set, a set dark accent is the dark fill');
    renderCheck(Brand::labelOn('#777777') === '#09090b' && Brand::contrast('#09090b', '#777777') < 4.5 || Brand::labelOn('#777777') === '#ffffff', 'a fill where neither label holds 4.5:1 takes the higher contrast');
    renderCheck(Brand::labelOn('#767676') === '#ffffff' && Brand::labelOn('#808080') === '#09090b', 'the label is white while white holds 4.5:1, else near-black');

    // In the rendered mail: the light fill inline, the dark one in the prefers-color-scheme block (and Outlook's), never an empty colour.
    $sample = fn (array $brand): string => (string) (new FluentMailMessage)->as($brand)->subject('Sample')->paragraph('A sample message.')->button('Open the report', 'https://acme.test/r/1')->render();
    $html = $sample(['mail' => ['button' => '#28231f']]);
    preg_match('~@media \(prefers-color-scheme: dark\) \{(.*?)\[data-ogsb\]~s', $html, $media);
    renderCheck(str_contains($html, ' color: #ffffff; background-color: #28231f;') && str_contains($media[1] ?? '', '.button {'."\n".'background-color: '.$ab['background_dark'].' !important;') && str_contains($media[1] ?? '', 'color: '.$ab['foreground_dark'].' !important;') && str_contains($html, '[data-ogsb] .button {'), 'a configured button renders #28231f inline, and its dark fill and label in the prefers-color-scheme block and Outlook\'s');
    $bad = $sample(['accent' => '#1d4ed8', 'mail' => ['button' => 'not-a-colour', 'button_dark' => '']]);
    renderCheck(str_contains($bad, 'background-color: #1d4ed8;') && ! str_contains($bad, 'not-a-colour') && preg_match('~(background-)?color: ?(!important)?;~', $bad) === 0, 'an invalid button colour renders the accent, never an empty or invalid value');
    if (is_string($out = getenv('KIT_MAIL_SAMPLE_DIR')) && $out !== '') {
        foreach (['default' => [], 'ink' => ['style' => 'mono', 'ink' => '#28231f'], 'light' => ['mail' => ['button' => '#fde68a']], 'dark-set' => ['mail' => ['button' => '#28231f', 'button_dark' => '#fb923c']]] as $name => $brand) {
            file_put_contents($out.'/mailbutton-'.$name.'.html', $sample($brand));
        }
    }

    config(['kit.brand.mail_lockup' => '/mail-lockup.png']);
    Brand::applyToMail();
    $orange = ['accent' => '#f97316', 'accent_foreground' => '#18181b', 'accent_strong' => '#c2410c'];
    ResetPassword::$toMailCallback = null;
    AccountMail::register();
    $user = new class
    {
        public function getEmailForPasswordReset(): string
        {
            return 'ada@acme.test';
        }
    };
    $mails = [
        'reset-password' => (new ResetPassword('tok123'))->toMail($user),
        'sign-in-again' => (new FluentMailMessage)->as($orange)->subject('Northwind Ledger Online needs you to sign in again')->headline('Sign in to Northwind Ledger Online again')->paragraph('Northwind Ledger Online stopped accepting the saved connection, so new statements aren\'t coming in. Sign in again to pick up where it left off.')->button('Sign in again', 'https://acme.test/connections/7'),
        'long-label' => (new FluentMailMessage)->as($orange)->subject('A long button label')->paragraph('A label longer than the usual verb phrase still wraps only between words.')->button('Reconnect Northwind Ledger Online Accounts Portal', 'https://acme.test/connections/8'),
    ];
    $snapshots = dirname(__DIR__).'/browser/mail';
    foreach ($mails as $name => $mail) {
        $html = (string) $mail->render();
        renderCheck(str_contains($html, '<meta name="color-scheme" content="light dark">') && str_contains($html, '@media (prefers-color-scheme: dark)') && str_contains($html, '[data-ogsc]') && str_contains($html, '[data-ogsb]'), $name.': the layout declares light and dark, with prefers-color-scheme and Outlook\'s dark-mode rules');
        renderCheck(preg_match_all('~<a [^>]*class="button button-primary"[^>]*style="([^"]*)"~', $html, $buttons) === 1 && str_contains($buttons[1][0], 'word-break: keep-all') && ! str_contains($buttons[1][0], 'break-all'), $name.': the button label wraps only between words (keep-all, not the theme\'s break-all)');
        if ($name === 'reset-password') {
            $body = (string) preg_replace('~^.*?<body[^>]*>\s*~s', '', $html);
            renderCheck(preg_match('~^<div class="preheader" style="[^"]*display: none;[^"]*" data-mail-preheader>The link works for 60 minutes\\.(?:\x{034F}\x{200C}\x{00A0}|&#847;&zwnj;&nbsp;){60}</div>~u', $body) === 1 && substr_count($html, 'The link works for 60 minutes.') === 2, 'reset-password: the preview text is first in the body, hidden and padded, before the header\'s image and its alt text, and appears once more in the message');
            renderCheck(str_contains($html, ' color: #ffffff; background-color: #52525b; border-top: 10px solid #52525b;'), 'reset-password: an app that sets nothing keeps the neutral button inline (white on #52525b), as before');
        }
        renderCheck(str_contains($html, 'src="kit-lockup:"') && preg_match('~<img src="kit-lockup:" width="220" height="55"~', $html) === 1, $name.': the header is the plated lockup at 220x55');
        // The snapshot shows the plated lockup from a file beside it: a browser can't resolve the cid the sent message uses.
        $html = str_replace('src="kit-lockup:"', 'src="lockup.png"', $html);
        // Laravel 13.47's theme wraps a body link with overflow-wrap where earlier releases broke it anywhere; the subcopy's break-all span round the URL
        // still breaks it anywhere, so the snapshot keeps the earlier rule and one file serves every Laravel version composer.json allows.
        $html = str_replace('overflow-wrap: break-word; word-wrap: break-word;', 'word-break: break-all;', $html);
        $file = $snapshots.'/'.$name.'.html';
        if ($write) {
            file_put_contents($file, $html);
        }
        renderCheck(is_file($file) && file_get_contents($file) === $html, $name.': browser/mail/'.$name.'.html is the current render (run with --write after changing the mail views)');
    }
    // Status buttons, a trusted HTML block and a heading-sized unlinked name, as a business's reminder mail has them: green and red at 4.5:1 in light and dark,
    // the dark fills 3:1 on the card, no fallback line. The browser suite opens this snapshot too.
    $status = (new FluentMailMessage)->as([...$orange, 'name' => 'Alder & Birch Studio', 'url' => null, 'mail_lockup' => null, 'mail' => ['header_name' => 'heading']])->subject('Invoice INV-7 is due')
        ->headline('Invoice INV-7 is due')->paragraph('Alder & Birch Studio · Kitchen refit')
        ->html('<p>Owing <strong>$1,240.00</strong><br>Due 12 January 2027</p>')
        ->button('Already paid', 'https://acme.test/r/paid', 'success')->button('Remind client', 'https://acme.test/r/remind', 'error')->button('Open the invoice', 'https://acme.test/r/open')
        ->withoutActionFallback();
    $html = (string) $status->render();
    foreach (['success', 'error'] as $name) {
        $fill = Brand::mailButton([], $name);
        renderCheck(str_contains($html, 'class="button button-'.$name.'"') && str_contains($html, ' color: '.$fill['foreground'].'; background-color: '.$fill['background'].';') && Brand::contrast($fill['foreground'], $fill['background']) >= 4.5 && Brand::contrast($fill['foreground_dark'], $fill['background_dark']) >= 4.5 && Brand::contrast($fill['background_dark'], Brand::MAIL_CARD_DARK) >= 3.0, 'status-buttons: the '.$name.' button is '.$fill['foreground'].' on '.$fill['background'].' ('.round(Brand::contrast($fill['foreground'], $fill['background']), 2).':1), dark '.$fill['foreground_dark'].' on '.$fill['background_dark'].' ('.round(Brand::contrast($fill['background_dark'], Brand::MAIL_CARD_DARK), 2).':1 on the card)');
    }
    $bare = (string) preg_replace('/ style="[^"]*"/', '', $html);
    renderCheck(str_contains($bare, '<span class="header-name">Alder &amp; Birch Studio</span>') && ! str_contains($html, 'kit-lockup:') && ! str_contains($html, 'having trouble clicking') && str_contains($bare, '<p>Owing <strong>$1,240.00</strong><br>Due 12 January 2027</p>'), 'status-buttons: the unlinked name is a heading, the trusted block is as written, and there is no fallback line');
    $file = $snapshots.'/status-buttons.html';
    $html = str_replace('overflow-wrap: break-word; word-wrap: break-word;', 'word-break: break-all;', $html);
    if ($write) {
        file_put_contents($file, $html);
    }
    renderCheck(is_file($file) && file_get_contents($file) === $html, 'status-buttons: browser/mail/status-buttons.html is the current render (run with --write after changing the mail views)');

    // The default header and a guest's footer: kit:brand's mark beside the product's name as live text, then "{support} · Stop these emails" and the legal line,
    // "Sent for {customer} · {credit} · {postal address}". The browser suite checks the legal line's parts stay whole and on a phone take a line each.
    $mark = imagecreatetruecolor(128, 128);
    imagefill($mark, 0, 0, imagecolorallocate($mark, 249, 115, 22));
    imagefilledellipse($mark, 64, 64, 64, 64, imagecolorallocate($mark, 255, 255, 255));
    imagepng($mark, $root.'/public/mail-mark.png');
    config(['kit.brand.mail_lockup' => null]);
    Brand::applyToMail();
    $guest = (new FluentMailMessage)->external()->sentFor('Brooks Paving')->subject('Invoice INV-12 from Brooks Paving')->headline('Invoice INV-12 from Brooks Paving')
        ->paragraph('Brooks Paving sent you invoice INV-12 for $2,480.00, due 15 January 2027.')->button('View the invoice', 'https://acme.test/i/12')->withoutActionFallback();
    $html = (string) $guest->render();
    $bare = (string) preg_replace('/ style="[^"]*"/', '', $html);
    renderCheck(str_contains($bare, '<img src="kit-mark:" width="32" height="32" alt="">') && str_contains($bare, '<a href="https://acme.test">Northwind Farms</a>'), 'guest-footer: the header is the mark beside the product\'s name as live text');
    renderCheck(str_contains($bare, '<p data-mail-links><a href="mailto:support@acme.test">support@acme.test</a> · <a href="kit-stop:">Stop these emails</a></p>') && ! str_contains($html, 'Manage your account'), 'guest-footer: line 1 is the support address as its own link text and "Stop these emails", never "Manage your account"');
    renderCheck(str_contains($bare, '<p data-mail-sender><span class="footer-part footer-lead">Sent for Brooks Paving</span> <span class="footer-part">Northwind Farms, by Acme Ltd.</span> <span class="footer-separator">·</span> <span class="footer-part">1 Main St, Springfield, ON A1A 1A1, Canada</span></p>') && preg_match('~class="footer-part footer-lead" style="[^"]*\bdisplay: block;~', $html) === 1, 'guest-footer: line 2 is "Northwind Farms, by Acme Ltd. · 1 Main St, …", plain text in whole parts, led by "Sent for Brooks Paving" on a line of its own');
    preg_match_all('~<a [^>]*style="[^"]*\bcolor: (#[0-9a-f]{6})[^"]*"[^>]*>(?:support@acme\.test|Stop these emails)</a>~', $html, $colours);
    renderCheck(count($colours[1]) === 2 && count(array_unique($colours[1])) === 1, 'guest-footer: both links are one colour ('.implode(', ', array_unique($colours[1])).')');
    preg_match('~<td class="content-cell" align="center"[^>]*>\s*<p [^>]*style="([^"]*)"[^>]*data-mail-links~', $html, $type);
    renderCheck(str_contains($type[1] ?? '', "font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif") && str_contains($type[1] ?? '', 'font-size: 12px;') && str_contains($type[1] ?? '', 'text-align: center;') && str_contains($type[1] ?? '', 'color: #71717a;') && ! str_contains($html, 'Instrument') && ! str_contains($html, 'Tey Labs'), 'guest-footer: the footer is the system sans stack (the mail theme\'s, on every element), 12px, centred and muted; no web font and no Tey Labs text');
    $html = str_replace(['src="kit-mark:"', 'overflow-wrap: break-word; word-wrap: break-word;'], ['src="mark.png"', 'word-break: break-all;'], $html);
    $file = $snapshots.'/guest-footer.html';
    if ($write) {
        file_put_contents($file, $html);
        copy($root.'/public/mail-mark.png', $snapshots.'/mark.png');
    }
    renderCheck(is_file($file) && file_get_contents($file) === $html && is_file($snapshots.'/mark.png'), 'guest-footer: browser/mail/guest-footer.html is the current render (run with --write after changing the mail views)');
    if ($write) {
        copy($plated, $snapshots.'/lockup.png');
    }
    // Pixel by pixel, not byte for byte: GD's PNG encoding may differ between builds while the image is the same.
    $snapshot = is_file($snapshots.'/lockup.png') ? @imagecreatefrompng($snapshots.'/lockup.png') : false;
    $same = $snapshot !== false && imagesx($snapshot) === $w && imagesy($snapshot) === $h;
    for ($y = 0; $same && $y < $h; $y++) {
        for ($x = 0; $same && $x < $w; $x++) {
            $same = imagecolorat($snapshot, $x, $y) === imagecolorat($image, $x, $y);
        }
    }
    renderCheck($same, 'browser/mail/lockup.png is the current plated lockup, pixel for pixel (run with --write after changing the plate)');

    echo "Mail render checks passed. Rendered HTML and a GD image only; no mail client, inbox or provider was used.\n";
} catch (Throwable $error) {
    fwrite(STDERR, 'FAIL '.$error->getMessage()."\n".$error->getTraceAsString()."\n");
    exit(1);
}
