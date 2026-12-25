<?php

use Illuminate\Config\Repository;
use Illuminate\Container\Container;
use Illuminate\Foundation\Application;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Facade;
use Tey\Kit\Brand;
use Tey\Kit\BrandConfig;

require dirname(__DIR__).'/vendor/autoload.php';

/** The brand's variant tokens, its CSS, the local-only switch's bounds, and the 4.5:1 contrast guard. No client values: synthetic colours only. */
function variantCheck(bool $ok, string $message): void
{
    if (! $ok) {
        throw new RuntimeException($message);
    }
    echo 'PASS '.$message."\n";
}

$app = new Application(dirname(__DIR__));
Container::setInstance($app);
$app->instance('config', new Repository(['kit' => ['brand' => ['accent' => '#52525b', 'presets' => ['fill-one' => ['accent' => '#2563eb', 'accent_foreground' => '#ffffff', 'accent_strong' => '#1d4ed8', 'accent_dark' => '#60a5fa', 'accent_dark_foreground' => '#09090b'], 'mono-one' => ['accent' => '#16a34a', 'accent_strong' => '#15803d', 'accent_dark' => '#4ade80', 'style' => 'mono', 'ink' => '#050505'], 'Bad Name' => ['accent' => '#ff0000'], 'x' => 'not an array']]]]));
Facade::setFacadeApplication($app);

variantCheck(abs(Brand::contrast('#000000', '#ffffff') - 21.0) < 0.01 && abs(Brand::contrast('#ffffff', '#ffffff') - 1.0) < 0.01, 'contrast is the WCAG ratio (21:1 black on white, 1:1 alike)');
variantCheck(array_keys(Brand::presets()) === ['fill-one', 'mono-one'], 'only well-named presets that are arrays are offered');
$neutral = Brand::tokens();
variantCheck($neutral['accent'] === '#52525b' && $neutral['style'] === 'fill' && Brand::css($neutral) === '', 'the neutral default emits no overriding CSS');
variantCheck(Brand::contrastProblems($neutral) === [], 'the neutral default passes 4.5:1');
$fill = Brand::tokens('fill-one');
$css = Brand::css($fill);
variantCheck(str_contains($css, ':root{--primary:#2563eb;--primary-foreground:#ffffff;--ring:#2563eb;--brand-marker:#1d4ed8') && str_contains($css, '.dark{--primary:#60a5fa;--primary-foreground:#09090b'), 'fill: the accent fills primary and rings focus (it holds 3:1), the strong accent marks, the dark accent in dark mode');
$mono = Brand::tokens('mono-one');
$css = Brand::css($mono);
variantCheck($mono['style'] === 'mono' && str_contains($css, '--primary:#050505') && str_contains($css, '[data-shell-bar]{--background:#050505') && str_contains($css, '--brand-marker:#16a34a'), 'mono: ink header and primary, the accent only a highlight');
variantCheck(Brand::contrastProblems($fill) === [] && Brand::contrastProblems($mono) === [], 'the synthetic variants pass 4.5:1');
// Byte-identical for what was already configurable: these are the strings the base release printed for the neutral default and the two synthetic presets,
// except the light --ring, the accent rather than accent_strong since v0.141.1.
variantCheck(Brand::css(Brand::tokens()) === '', 'unconfigured: no CSS at all, byte for byte');
variantCheck(Brand::css(Brand::tokens('fill-one')) === ':root{--primary:#2563eb;--primary-foreground:#ffffff;--ring:#2563eb;--brand-marker:#1d4ed8}.dark{--primary:#60a5fa;--primary-foreground:#09090b;--ring:#60a5fa;--brand-marker:#60a5fa}', 'a fill preset prints exactly what the base release printed, with the accent as its ring');
variantCheck(Brand::css(Brand::tokens('mono-one')) === ':root{--ring:#16a34a;--brand-marker:#16a34a}:root:not(.dark){--primary:#050505;--primary-foreground:#ffffff}.dark{--ring:#4ade80;--brand-marker:#4ade80}[data-shell-bar]{--background:#050505;--foreground:#ffffff;--muted:#27272a;--muted-foreground:#a1a1aa;--accent:#27272a;--accent-foreground:#ffffff;--border:#27272a;--shell-bar-field:#27272a;--shell-bar-field-edge:#71717a;--kit-field:#27272a;--kit-field-edge:#71717a;--secondary:#27272a;--secondary-foreground:#ffffff;--ring:#16a34a;--brand-marker:#16a34a}', 'a mono preset prints what the base release printed, plus the bar\'s own --muted (v0.46.4)');
// The light ring is the accent when it holds 3:1 on the page and the card (WCAG 1.4.11), else accent_strong (v0.141.1). Blue buttons with a plum strong accent
// ring in the blue, and the plum stays the marker; a pale accent on white falls back to its strong accent; a card the accent misses 3:1 on does too.
config(['kit.brand.presets.blue-plum' => ['accent' => '#146bad', 'accent_strong' => '#912661', 'background' => '#fafaf9', 'card' => '#ffffff']]);
config(['kit.brand.presets.pale' => ['accent' => '#f9c319', 'accent_foreground' => '#1a181b', 'accent_strong' => '#8a6a00']]);
config(['kit.brand.presets.dim-card' => ['accent' => '#3b82f6', 'accent_strong' => '#1d4ed8', 'card' => '#bfdbfe']]);
$bluePlum = Brand::css(Brand::tokens('blue-plum'));
variantCheck(str_starts_with($bluePlum, ':root{--primary:#146bad;--primary-foreground:#ffffff;--ring:#146bad;--brand-marker:#912661;'), 'blue buttons with a plum strong accent: the ring is the blue, the marker the plum (got '.substr($bluePlum, 0, 90).')');
variantCheck(Brand::ring(Brand::tokens('pale')) === '#8a6a00' && Brand::contrast('#f9c319', '#ffffff') < 3, 'a pale accent under 3:1 on white rings in accent_strong');
variantCheck(Brand::ring(Brand::tokens('dim-card')) === '#1d4ed8' && Brand::contrast('#3b82f6', '#ffffff') >= 3 && Brand::contrast('#3b82f6', '#bfdbfe') < 3, 'an accent that holds 3:1 on white but not on the card rings in accent_strong');
// An ink header alone, on the neutral accent (starter review): the bar block only; buttons, ring and marker stay the theme's.
config(['kit.brand.presets.ink-only' => ['header' => 'ink']]);
$inkOnly = Brand::css(Brand::tokens('ink-only'));
variantCheck(str_starts_with($inkOnly, '[data-shell-bar]{') && ! str_contains($inkOnly, '--primary') && ! str_contains($inkOnly, ':root{--ring'), 'header ink alone prints only the bar, leaving primary buttons alone (got '.substr($inkOnly, 0, 60).')');
variantCheck(str_contains($inkOnly, '--secondary:#27272a;--secondary-foreground:#ffffff;--ring:#d4d4d8}') && ! str_contains($inkOnly, '--brand-marker') && Brand::contrast('#d4d4d8', '#09090b') >= 3 && Brand::contrast('#d4d4d8', '#27272a') >= 3, 'on the neutral accent the ink bar keeps a light ring (3:1 on the bar and its field), its foreground as the marker, and its own --secondary for the phone search button');
// An accent too dark for the ink bar (trades' Hi-vis: #9a3412 is 2.39:1 on #1c1917): the bar's ring and marker take the first of accent_dark and
// accent_strong that holds 3:1 there, and the light page keeps the accent; an accent that already holds 3:1 is left as it is.
config(['kit.brand.presets.hi-vis' => ['header' => 'ink', 'ink' => '#1c1917', 'accent' => '#9a3412', 'accent_dark' => '#fb923c']]);
$hiVis = Brand::tokens('hi-vis');
$bar = substr(Brand::css($hiVis), strpos(Brand::css($hiVis), '[data-shell-bar]{'));
variantCheck(Brand::barAccent($hiVis) === '#fb923c' && str_contains($bar, '--ring:#fb923c;--brand-marker:#fb923c}') && ! str_contains($bar, '#9a3412'), 'a Hi-vis accent below 3:1 on the ink bar falls back to accent_dark there (got '.$bar.')');
variantCheck(! in_array(true, array_map(fn (string $p): bool => str_contains($p, 'header highlight'), Brand::contrastProblems($hiVis)), true), 'and contrastProblems no longer flags the header highlight ('.json_encode(Brand::contrastProblems($hiVis)).')');
variantCheck(Brand::barAccent(Brand::tokens('mono-one')) === Brand::tokens('mono-one')['accent'], 'an accent that holds 3:1 on the ink keeps it');
// `bar_marker` (Bluecone: a cone-orange marker on a denim brand): the ink bar's marker alone, the ring stays the bar accent; checked at 3:1 on the ink.
config(['kit.brand.presets.cone' => ['header' => 'ink', 'ink' => '#1c1917', 'accent' => '#9a3412', 'accent_dark' => '#fb923c', 'bar_marker' => '#f97316']]);
$cone = Brand::tokens('cone');
$coneBar = substr(Brand::css($cone), strpos(Brand::css($cone), '[data-shell-bar]{'));
variantCheck(str_contains($coneBar, '--ring:#fb923c;--brand-marker:#f97316}') && substr_count($coneBar, '--brand-marker') === 1, 'bar_marker sets the ink bar\'s marker and leaves its ring on the bar accent (got '.$coneBar.')');
variantCheck(! in_array(true, array_map(fn (string $p): bool => str_contains($p, 'bar_marker'), Brand::contrastProblems($cone)), true), 'a bar_marker with 3:1 on the ink is not flagged');
config(['kit.brand.presets.cone-dim' => ['header' => 'ink', 'ink' => '#1c1917', 'accent' => '#9a3412', 'accent_dark' => '#fb923c', 'bar_marker' => '#7c2d12']]);
variantCheck(in_array(true, array_map(fn (string $p): bool => str_starts_with($p, 'bar_marker on ink'), Brand::contrastProblems(Brand::tokens('cone-dim'))), true), 'a bar_marker below 3:1 on the ink is reported');
config(['kit.brand.presets.cone-neutral' => ['header' => 'ink', 'bar_marker' => '#f97316']]);
variantCheck(str_contains(Brand::css(Brand::tokens('cone-neutral')), '--ring:#d4d4d8;--brand-marker:#f97316}'), 'on the neutral accent, bar_marker still sets the ink bar\'s marker');
// Mono on the neutral accent: in dark the theme's ring stays, not #52525b at 2.32:1 on the dark card.
config(['kit.brand.presets.mono-neutral' => ['style' => 'mono']]);
$monoNeutral = Brand::css(Brand::tokens('mono-neutral'));
variantCheck(! str_contains($monoNeutral, '.dark{') && str_contains($monoNeutral, ':root:not(.dark){--primary:#09090b'), 'mono on the neutral accent prints no dark ring or primary (got '.$monoNeutral.')');

// The ink bar's muted text sits on the bar's own wash, not the page's #f5f5f5 (HC #1721: the ⌘K hint was 2.35:1): AA on --muted and on the ink itself.
variantCheck(Brand::contrast('#a1a1aa', '#27272a') >= 4.5 && Brand::contrast('#a1a1aa', '#050505') >= 4.5, 'the ink bar\'s muted text reaches 4.5:1 on the bar\'s --muted and on the ink');

$weak = Brand::tokens('fill-one');
$weak['accent_strong'] = '#93c5fd';
$weak['accent_foreground'] = '#bfdbfe';
variantCheck(count(Brand::contrastProblems($weak)) === 2, 'a weak accent-strong on white, or accent-foreground on the accent, fails the guard');
$dim = Brand::tokens('mono-one');
$dim['accent_dark'] = '#14532d';
variantCheck(Brand::contrastProblems($dim) !== [] && str_contains(implode(' ', Brand::contrastProblems($dim)), 'accent_dark on the dark background'), 'a mono preset with a dim accent_dark fails against the dark background');
$unsafe = Brand::tokens('fill-one');
config(['kit.brand.presets.fill-one.accent' => 'red;}body{display:none']);
variantCheck(Brand::tokens('fill-one')['accent'] === '#52525b', 'a colour that is not #rrggbb is never printed into CSS');

// Surfaces, links and the header rule: printed only when set, light and dark apart.
config(['kit.brand.presets.surfaces' => ['background' => '#fafaf9', 'card' => '#ffffff', 'border' => '#e7e5e4', 'muted' => '#f5f5f4', 'background_dark' => '#0c0a09', 'card_dark' => '#1c1917', 'border_dark' => '#292524', 'muted_dark' => '#1c1917', 'link' => '#1d4ed8', 'link_dark' => '#93c5fd']]);
$surfaces = Brand::css(Brand::tokens('surfaces'));
variantCheck($surfaces === ':root{--background:#fafaf9;--card:#ffffff;--border:#e7e5e4;--muted:#f5f5f4;--kit-outline:#e7e5e4;--kit-outline-foreground:var(--foreground);--kit-outline-muted:var(--muted-foreground);--kit-outline-wash:var(--accent);--brand-link:#1d4ed8}.dark{--background:#0c0a09;--card:#1c1917;--border:#292524;--muted:#1c1917;--kit-outline:#292524;--kit-outline-foreground:var(--foreground);--kit-outline-muted:var(--muted-foreground);--kit-outline-wash:var(--accent);--brand-link:#93c5fd}', 'surface and link tokens alone: light and dark, with the neutral accent left to the theme; --kit-outline follows the border (v0.47.0)');
config(['kit.brand.presets.light-link' => ['link' => '#1d4ed8']]);
variantCheck(Brand::css(Brand::tokens('light-link')) === ':root{--brand-link:#1d4ed8}.dark{--brand-link:initial}', 'a light link alone is unset in dark mode, so dark links fall back to the foreground rather than keeping the light link (v0.164.0)');
variantCheck(! str_contains($surfaces, '--input') && ! array_key_exists('input', config('kit.brand.presets.surfaces')), 'with input unset no --input is printed: the surfaces print byte for byte as before');
config(['kit.brand.presets.edged' => ['card' => '#ffffff', 'border' => '#e7e5e4', 'muted' => '#f5f5f4', 'input' => '#8a8f7a', 'card_dark' => '#1c1917', 'border_dark' => '#292524', 'input_dark' => '#71717a']]);
variantCheck(Brand::css(Brand::tokens('edged')) === ':root{--card:#ffffff;--border:#e7e5e4;--input:#8a8f7a;--muted:#f5f5f4;--kit-outline:#e7e5e4;--kit-outline-foreground:var(--foreground);--kit-outline-muted:var(--muted-foreground);--kit-outline-wash:var(--accent);--kit-field-edge:#8a8f7a}.dark{--card:#1c1917;--border:#292524;--input:#71717a;--kit-outline:#292524;--kit-outline-foreground:var(--foreground);--kit-outline-muted:var(--muted-foreground);--kit-outline-wash:var(--accent);--kit-field-edge:#71717a}', 'input and input_dark print --input after --border, light and dark apart, and the fields\' edge --kit-field-edge (v0.47.0)');
config(['kit.brand.presets.washes' => ['border' => '#e7e5e4', 'accent_surface' => '#edefe1', 'secondary' => '#e6e8d8', 'outline' => '#d4d4c4', 'accent_surface_dark' => '#2e3324', 'secondary_dark' => '#2e3324']]);
variantCheck(Brand::css(Brand::tokens('washes')) === ':root{--border:#e7e5e4;--accent:#edefe1;--secondary:#e6e8d8;--kit-outline:#d4d4c4;--kit-outline-foreground:var(--foreground);--kit-outline-muted:var(--muted-foreground);--kit-outline-wash:var(--accent)}.dark{--accent:#2e3324;--secondary:#2e3324}', 'accent_surface, secondary and outline print --accent, --secondary and --kit-outline; an outline of its own wins over the border');
variantCheck(Brand::contrastProblems(Brand::tokens('edged')) === [], 'a control edge at 3:1 or more against the card raises nothing');
config(['kit.brand.presets.faint-edge' => ['background' => '#f3f5e7', 'card' => '#ffffff', 'input' => '#e4e4e7', 'input_dark' => '#27272a']]);
$edgeProblems = Brand::contrastProblems(Brand::tokens('faint-edge'));
variantCheck(count($edgeProblems) === 2 && str_contains($edgeProblems[0], 'input on the card') && str_contains($edgeProblems[0], 'below 3:1') && str_contains($edgeProblems[1], 'input_dark on the dark background'), 'a faint control edge fails 3:1 against the card, and input_dark against the dark page when no dark card is set');
config(['kit.brand.presets.bad-edge' => ['input' => 'red;}body{display:none']]);
variantCheck(Brand::css(Brand::tokens('bad-edge')) === '', 'an unsafe input value prints nothing');
config(['kit.brand.presets.half' => ['card_dark' => '#1c1917']]);
variantCheck(Brand::css(Brand::tokens('half')) === '.dark{--card:#1c1917}', 'a token set for one mode only prints for that mode');
config(['kit.brand.presets.bad' => ['background' => 'red;}body{display:none', 'link' => 'url(x)', 'button' => 'red;}', 'header_rule' => 'x}']]);
variantCheck(Brand::css(Brand::tokens('bad')) === '' && Brand::tokens('bad')['button'] === 'accent', 'unsafe surface, link, role and rule values print nothing');

// Roles: ink buttons in light mode and accent buttons in dark mode, on the theme's own header, with the accent itself as the marker.
config(['kit.brand.presets.split' => ['accent' => '#2563eb', 'accent_strong' => '#1d4ed8', 'accent_dark' => '#60a5fa', 'ink' => '#09090b', 'button' => 'ink', 'button_dark' => 'accent', 'header' => 'theme', 'marker' => 'accent', 'header_rule' => 'accent']]);
$split = Brand::css(Brand::tokens('split'));
variantCheck(str_contains($split, ':root{--primary:#09090b;--primary-foreground:#ffffff;--ring:#2563eb;--brand-marker:#2563eb}') && str_contains($split, '.dark{--primary:#60a5fa;--primary-foreground:#09090b;') && ! str_contains($split, '[data-shell-bar]{--background'), 'roles split: ink buttons in light, accent in dark, no forced dark header, the accent as the marker');
variantCheck(str_contains($split, '[data-shell-bar]{border-bottom-width:2px;border-bottom-color:#2563eb}.dark [data-shell-bar]{border-bottom-color:#60a5fa}'), 'the header rule is the accent in light and accent_dark in dark');
config(['kit.brand.presets.mono-split' => ['accent' => '#16a34a', 'style' => 'mono', 'header' => 'theme', 'header_rule' => '#16a34a']]);
variantCheck(! str_contains(Brand::css(Brand::tokens('mono-split')), '[data-shell-bar]{--background') && str_contains(Brand::css(Brand::tokens('mono-split')), '--primary:#09090b'), 'mono with header=theme: ink buttons without the forced dark header');
variantCheck(Brand::tokens('mono-one')['header'] === 'ink' && Brand::tokens('fill-one')['header'] === 'theme', 'style still decides the header when no role is set');

// Contrast against the brand's own colours.
variantCheck(Brand::contrastProblems(Brand::tokens('surfaces')) === [], 'surfaces and links that pass 4.5:1 raise nothing');
config(['kit.brand.presets.dim-surface' => ['accent' => '#2563eb', 'accent_strong' => '#1d4ed8', 'background' => '#1e3a8a', 'card' => '#2563eb', 'link' => '#3b82f6', 'background_dark' => '#60a5fa', 'link_dark' => '#bfdbfe']]);
$dimProblems = implode(' | ', Brand::contrastProblems(Brand::tokens('dim-surface')));
variantCheck(str_contains($dimProblems, 'accent_strong on the page background') && str_contains($dimProblems, 'accent_strong on the card') && str_contains($dimProblems, 'link on the page background') && str_contains($dimProblems, 'link_dark on the dark background'), 'accent and links are read against the configured page, card and dark page, not white and #09090b');
variantCheck(Brand::contrastProblems(array_merge(Brand::tokens('fill-one'), ['accent_strong' => '#1d4ed8'])) === [], 'with no surface set the default page (white) is still what is read');

// The footers: every part optional, no dangling separator, and a private mode that leaves out the legal parts. An invented operator: the kit names none.
$footerBrand = ['name' => 'Product', 'credit_verb' => 'Built', 'credit_org' => 'Studio', 'credit_for' => null, 'legal_name' => 'Acme Ltd.', 'postal_address' => '1 Main St', 'support_email' => 'help@acme.test', 'terms_url' => '/terms', 'privacy_url' => '/privacy', 'manage_url' => 'https://acme.test/me', 'logomark' => '/logomark.svg', 'accent' => '#52525b', 'hello_email' => 'hello@acme.test', 'mail_from_address' => 'u@acme.test', 'private' => false];
$withBrand = function (array $over) use ($footerBrand): void {
    config(['kit.brand' => array_merge($footerBrand, $over), 'app.name' => 'Product']);
};
$noDangling = fn (string $text): bool => ! preg_match('/(^|\s)·(\s·|\s*$)|^\s*·|Built by\s*($|·|,)|,\s*for\s*$/u', $text) && ! str_contains($text, '·  ·');
$line2 = fn (): string => implode(' · ', array_filter([Brand::mail()['mail_credit'], Brand::mail()['address']]));

$withBrand([]);
variantCheck(Brand::mail()['support'] === ['label' => 'help@acme.test', 'url' => 'mailto:help@acme.test'] && $line2() === 'Product, by Acme Ltd. · 1 Main St' && Brand::mailProblems(Brand::mail()) === [], 'the mail footer, all set: the support address as its own link text, then "{name}, by {legal name} · {postal address}", and nothing missing');
variantCheck(array_column(Brand::webFooter()['links'], 'label') === ['Terms', 'Privacy'] && Brand::webFooter()['credit'] === 'Built by Studio', 'the web footer, all set: the credit and both links, unchanged by the mail credit');
variantCheck(! array_key_exists('footer_identity', Brand::mail()) && ! array_key_exists('sender', Brand::mail()), 'the mail footer has no product line above it');
$withBrand(['mail_credit' => 'Product, baked by Acme Ltd.']);
variantCheck($line2() === 'Product, baked by Acme Ltd. · 1 Main St' && Brand::mailProblems(Brand::mail()) === [] && Brand::webFooter()['credit'] === 'Built by Studio', 'a custom mail_credit that contains the legal name replaces the default credit, mail only');
$withBrand(['mail_credit' => 'Product, baked with love']);
$problems = Brand::mailProblems(Brand::mail());
variantCheck(count($problems) === 1 && str_contains($problems[0], 'does not contain the legal name "Acme Ltd."'), 'a mail_credit without the legal name is a problem, naming it');
$withBrand(['support_email' => null, 'support_url' => 'https://acme.test/help']);
variantCheck(Brand::mail()['support'] === ['label' => 'https://acme.test/help', 'url' => 'https://acme.test/help'] && Brand::mailProblems(Brand::mail()) === [] && ! in_array('brand.support_email', Brand::placeholders(), true), 'a support URL is the contact when there is no support address, shown as its own link text');
Carbon::setTestNow('2026-03-01 12:00:00');
variantCheck(Brand::webFooter()['identity'] === '© 2026 Product', 'the web footer leads with © and the current year by default');
variantCheck(Brand::mail()['identity'] === 'Product', 'the mail header keeps the plain identity');
$withBrand(['identity' => 'Hubline', 'credit_org' => 'Acme Ltd.']);
variantCheck(Brand::webFooter()['identity'].' · '.Brand::webFooter()['credit'] === '© 2026 Hubline · Built by Acme Ltd.', 'the identity setting is what the © names');
$withBrand(['copyright' => false]);
variantCheck(Brand::webFooter()['identity'] === 'Product', 'kit.brand.copyright false leaves the © out of the web footer');
$withBrand(['copyright' => 'false']);
variantCheck(Brand::webFooter()['identity'] === 'Product', 'an env-style "false" turns it off too');
Carbon::setTestNow();
$withBrand([]);

foreach (['legal_name' => 'no legal name', 'postal_address' => 'no postal address', 'support_email' => 'no support contact'] as $key => $problem) {
    $withBrand([$key => null]);
    $line = $line2();
    variantCheck($noDangling($line) && ! str_contains($line.json_encode(Brand::mail()['support']), $footerBrand[$key]) && array_values(array_filter(Brand::mailProblems(Brand::mail()), fn (string $p): bool => str_starts_with($p, $problem))) !== [] && count(Brand::mailProblems(Brand::mail())) === 1, "the mail footer with no {$key} leaves it out cleanly ({$line}) and names it as the one problem");
}
$withBrand(['legal_name' => null, 'postal_address' => null, 'support_email' => null]);
variantCheck($line2() === 'Product' && Brand::mail()['support'] === null && count(Brand::mailProblems(Brand::mail())) === 3, 'with no operator at all the credit is the name alone, there is no contact, and all three are problems');
$withBrand(['terms_url' => '']);
variantCheck(array_column(Brand::webFooter()['links'], 'label') === ['Privacy'], 'the web footer with no Terms link has no empty link');
$withBrand(['terms_url' => '', 'privacy_url' => '']);
variantCheck(Brand::webFooter()['links'] === [], 'the web footer with neither link has none');
$withBrand(['credit_org' => '']);
variantCheck(Brand::webFooter()['credit'] === '' && $noDangling(Brand::webFooter()['credit']), 'a web credit with no organisation is not "Built by" and nothing');
$withBrand(['credit_for' => 'Client']);
variantCheck(Brand::webFooter()['credit'] === 'Built by Studio, for Client' && $line2() === 'Product, by Acme Ltd. · 1 Main St', 'the "for" client goes after the web credit; the mail credit is the operator\'s');

$withBrand(['private' => true]);
variantCheck(Brand::isPrivate() && Brand::webFooter()['links'] === [] && Brand::webFooter()['credit'] === 'Built by Studio', 'private mode: the web footer has no Terms or Privacy, and keeps the credit');
variantCheck($line2() === 'Product' && Brand::mail()['support']['label'] === 'help@acme.test' && Brand::mail()['legal_name'] === '' && Brand::mail()['address'] === '' && Brand::mailProblems(Brand::mail()) === [], 'private mode: the mail footer has no legal name or address, only the name and the contact, and nothing is missing');
$withBrand(['private' => true, 'support_email' => null, 'legal_name' => null, 'postal_address' => null]);
variantCheck(Brand::mail()['support'] === null && Brand::mailProblems(Brand::mail()) === [], 'private mode with nothing set is still no problem: an internal app works as before');

// Placeholders: example values are reported as unset; private mode does not ask for the legal parts, and nothing else changes.
$withBrand(['legal_name' => 'Example Company', 'postal_address' => '1 Example Street, Example City', 'terms_url' => '/terms', 'privacy_url' => '/privacy', 'support_email' => 'support@example.com', 'private' => false]);
$open = Brand::placeholders();
variantCheck(['brand.legal_name', 'brand.postal_address', 'brand.terms_url', 'brand.privacy_url', 'brand.support_email'] === array_values(array_intersect(['brand.legal_name', 'brand.postal_address', 'brand.terms_url', 'brand.privacy_url', 'brand.support_email'], $open)), 'placeholders report the example legal parts as unset');
$withBrand(['legal_name' => 'Example Company', 'postal_address' => '1 Example Street, Example City', 'terms_url' => '/terms', 'privacy_url' => '/privacy', 'support_email' => 'support@example.com', 'private' => true]);
$private = Brand::placeholders();
variantCheck(array_values(array_intersect(['brand.legal_name', 'brand.postal_address', 'brand.terms_url', 'brand.privacy_url', 'brand.privacy_email'], $private)) === [] && in_array('brand.support_email', $private, true), 'private mode: the legal parts are not reported as unset, the rest still is');
variantCheck(array_values(array_diff($open, ['brand.legal_name', 'brand.postal_address', 'brand.terms_url', 'brand.privacy_url', 'brand.privacy_email'])) === $private, 'private mode changes only those five placeholders');

// Null set on purpose in config/brand.php: an optional part (Terms, Privacy) is a choice, but the operator's keys mail is refused without are placeholders
// outside private mode, so placeholders() (and /up with it) agree with the refusal.
$sources = config('kit.brand_sources');
config(['kit.brand_sources' => array_fill_keys(['legal_name', 'postal_address', 'support_email', 'terms_url', 'privacy_url'], BrandConfig::SOURCE_CONFIG) + (array) $sources]);
$withBrand(['legal_name' => null, 'postal_address' => null, 'support_email' => null, 'support_url' => null, 'terms_url' => null, 'privacy_url' => null, 'private' => false]);
$nulled = Brand::placeholders();
variantCheck(array_values(array_intersect(['brand.legal_name', 'brand.postal_address', 'brand.support_email'], $nulled)) === ['brand.legal_name', 'brand.postal_address', 'brand.support_email'] && ! in_array('brand.terms_url', $nulled, true) && ! in_array('brand.privacy_url', $nulled, true) && count(Brand::mailProblems(Brand::mail())) === 3, 'null on purpose: the legal name, postal address and support contact are still placeholders (mail is refused without them); Terms and Privacy stay a choice');
$withBrand(['legal_name' => null, 'postal_address' => null, 'support_email' => null, 'support_url' => 'https://acme.test/help', 'terms_url' => null, 'privacy_url' => null, 'private' => false]);
variantCheck(! in_array('brand.support_email', Brand::placeholders(), true), 'a support URL fills the support contact');
$withBrand(['legal_name' => null, 'postal_address' => null, 'support_email' => null, 'support_url' => null, 'terms_url' => null, 'privacy_url' => null, 'private' => true]);
variantCheck(array_values(array_intersect(['brand.legal_name', 'brand.postal_address', 'brand.support_email'], Brand::placeholders())) === [] && Brand::mailProblems(Brand::mail()) === [], 'private mode: null on purpose is a choice for all three, as mail needs none of them');
config(['kit.brand_sources' => $sources]);
