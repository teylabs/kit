<?php

// The kit's own default colour tokens (resources/features/core/css/kit.css.stub) meet WCAG 2.2 AA: each text token on the surface it is drawn on reaches 4.5:1,
// in the light defaults, the .kit-theme-light subtree and dark. A host's own tokens override these; this keeps the kit's defaults from regressing.
// Page grounds (README, "Tinted page grounds"): in every theme, shipped and the sample tinted one (tests/fixtures/tinted-ground-theme.css, ground #f3f5e7),
// light and dark, --foreground and --muted-foreground reach 4.5:1 on the ground (--shell-ground, else --background), and --card-foreground and
// --muted-foreground on the surface (--card), whose text is text-card-foreground. A theme
// that declares `--kit-ground: tinted` also needs its surface to stand off the ground: --card against the ground at least 1.1:1 (and the card has a --border
// edge), --border against --card at least 1.5:1, and a control's edge (--input) against its surface (--card) at least 3:1. Since v0.48.0 the kit's own
// default is the near-white ground with lifted cards, so the shipped themes take those pairs too; --input is also checked against the ground.

function check(bool $ok, string $message): void
{
    if (! $ok) {
        fwrite(STDERR, 'FAIL '.$message."\n");
        exit(1);
    }
    echo 'PASS '.$message."\n";
}

/** @return array{0: float, 1: float, 2: float} sRGB 0..1 from `hsl(h s% l%)` or `#rrggbb` */
function hslToRgb(string $value): array
{
    if (preg_match('/\A#([0-9a-f]{2})([0-9a-f]{2})([0-9a-f]{2})\z/i', trim($value), $hex)) {
        return [hexdec($hex[1]) / 255, hexdec($hex[2]) / 255, hexdec($hex[3]) / 255];
    }
    if (! preg_match('/\Ahsl\(\s*([\d.]+)\s+([\d.]+)%\s+([\d.]+)%\s*\)\z/', trim($value), $m)) {
        throw new RuntimeException('Not an hsl() token: '.$value);
    }
    [$h, $s, $l] = [(float) $m[1] / 360, (float) $m[2] / 100, (float) $m[3] / 100];
    $q = $l < 0.5 ? $l * (1 + $s) : $l + $s - $l * $s;
    $p = 2 * $l - $q;
    $hue = function (float $t) use ($p, $q): float {
        $t = $t < 0 ? $t + 1 : ($t > 1 ? $t - 1 : $t);

        return $t < 1 / 6 ? $p + ($q - $p) * 6 * $t : ($t < 1 / 2 ? $q : ($t < 2 / 3 ? $p + ($q - $p) * (2 / 3 - $t) * 6 : $p));
    };

    return $s == 0.0 ? [$l, $l, $l] : [$hue($h + 1 / 3), $hue($h), $hue($h - 1 / 3)];
}

function contrast(string $a, string $b): float
{
    $luminance = function (string $colour): float {
        [$r, $g, $b] = array_map(fn (float $c): float => $c <= 0.04045 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4, hslToRgb($colour));

        return 0.2126 * $r + 0.7152 * $g + 0.0722 * $b;
    };
    [$x, $y] = [$luminance($a), $luminance($b)];

    return (max($x, $y) + 0.05) / (min($x, $y) + 0.05);
}

/** @return array<string, string> the custom properties declared in the first block whose selector is exactly `$selector` */
function block(string $css, string $selector): array
{
    if (! preg_match('/^'.preg_quote($selector, '/').'\s*\{([^}]*)\}/m', $css, $m)) {
        throw new RuntimeException('No block for '.$selector);
    }
    preg_match_all('/--([a-z-]+):\s*([^;]+);/', $m[1], $pairs, PREG_SET_ORDER);

    return array_column($pairs, 2, 1);
}

$css = file_get_contents(__DIR__.'/../resources/features/core/css/kit.css.stub');
$light = block($css, ':where(:root)');
$themes = ['light' => $light, '.kit-theme-light' => [...$light, ...block($css, '.kit-theme-light')], 'dark' => [...$light, ...block($css, ':where(.dark)')]];
$pairs = [
    ['foreground', 'background'], ['card-foreground', 'card'], ['popover-foreground', 'popover'], ['primary-foreground', 'primary'],
    ['secondary-foreground', 'secondary'], ['accent-foreground', 'accent'], ['muted-foreground', 'muted'], ['muted-foreground', 'background'],
    ['destructive-foreground', 'destructive'], ['destructive-text', 'background'], ['success-text', 'background'], ['warning-text', 'background'], ['info-text', 'background'],
];
foreach ($themes as $theme => $tokens) {
    foreach ($pairs as [$text, $surface]) {
        $ratio = contrast($tokens[$text], $tokens[$surface]);
        check($ratio >= 4.5, sprintf('%s: --%s on --%s is %.2f:1 (AA 4.5:1)', $theme, $text, $surface, $ratio));
    }
}
// Destructive on every surface it is drawn on: the page, a card, a menu (the popover) and the Dialog's panel, whose surface is read from Dialog.vue. Both
// --destructive (a host's shadcn `text-destructive` menu item, an invalid field's edge, a filled button's edge) and --destructive-text are text there, so each
// needs 4.5:1, which also covers their 3:1 as an edge or icon (WCAG 1.4.11). The filled button's label is --destructive-foreground on --destructive, and
// shadcn-vue's own dark button, `dark:bg-destructive/60 text-white`, keeps its white label at 4.5:1 on that fill over each surface. A .kit-theme-light
// subtree under .dark is checked as it cascades: the dark tokens, then the subtree's own.
check(preg_match('/<AlertDialogContent[^>]*?class="[^"]*\bbg-(background|card|popover)\b/s', (string) file_get_contents(__DIR__.'/../resources/js/components/Kit/Overlay/Dialog.vue'), $dialog) === 1, 'Dialog.vue paints its panel on a kit surface token');
$destructiveSurfaces = ['page' => 'background', 'card' => 'card', 'menu' => 'popover', 'dialog' => $dialog[1]];
foreach ([...$themes, '.kit-theme-light under .dark' => [...$themes['dark'], ...block($css, '.kit-theme-light')]] as $theme => $tokens) {
    $ratio = contrast($tokens['destructive-foreground'], $tokens['destructive']);
    check($ratio >= 4.5, sprintf('%s: a filled destructive button\'s label (--destructive-foreground on --destructive) is %.2f:1 (4.5:1)', $theme, $ratio));
    foreach ($destructiveSurfaces as $place => $surface) {
        foreach (['destructive', 'destructive-text'] as $token) {
            $ratio = contrast($tokens[$token], $tokens[$surface]);
            check($ratio >= 4.5, sprintf('%s: --%s as text on the %s (--%s) is %.2f:1 (4.5:1, so 3:1 as an edge)', $theme, $token, $place, $surface, $ratio));
        }
        if ($theme === 'dark') {
            $fill = sprintf('#%02x%02x%02x', ...array_map(fn (float $d, float $s): int => (int) round(($d * 0.6 + $s * 0.4) * 255), hslToRgb($tokens['destructive']), hslToRgb($tokens[$surface])));
            $ratio = contrast('#ffffff', $fill);
            check($ratio >= 4.5, sprintf('dark: shadcn-vue\'s white label on bg-destructive/60 over the %s (--%s) is %.2f:1 (4.5:1)', $place, $surface, $ratio));
        }
    }
}
// Native controls follow the theme: .dark declares color-scheme: dark (a checkbox under .dark was a white box on the dark card), .kit-theme-light sets it back.
check(preg_match('/\n\.dark \{[^}]*\bcolor-scheme: dark;/', $css) === 1, '.dark declares color-scheme: dark, so native checkboxes, radios, selects and scrollbars paint dark');
check(preg_match('/\n\.kit-theme-light \{[^}]*\bcolor-scheme: light;/', $css) === 1, '.kit-theme-light declares color-scheme: light, so its subtree\'s native controls stay light under .dark');
// Page grounds.
$tinted = file_get_contents(__DIR__.'/fixtures/tinted-ground-theme.css');
$tintedLight = [...$light, ...block($tinted, ':root')];
$grounds = [...$themes, 'tinted sample' => $tintedLight, 'tinted sample dark' => [...$themes['dark'], ...$tintedLight, ...block($tinted, '.dark')]];
check(($light['kit-ground'] ?? null) === 'tinted' && $light['background'] === '#fafafa' && $light['card'] === '#ffffff', 'kit.css declares the near-white ground (#fafafa, --kit-ground: tinted) with white cards by default (v0.48.0; the warm palette since v0.51.4)');
check(($tintedLight['kit-ground'] ?? null) === 'tinted', 'the sample theme declares --kit-ground: tinted');
check($tintedLight['background'] === '#f3f5e7', 'the sample tinted ground is #f3f5e7');
$surface = file_get_contents(__DIR__.'/../resources/js/components/Kit/Surface/surface.ts');
check(preg_match("/export const groundCard =\s*'bg-card text-card-foreground rounded-xl border shadow-\\(--kit-card-shadow\\) \\[--avatar-ring:var\\(--card\\)\\]';/", $surface) === 1, 'the ground card is bg-card text-card-foreground rounded-xl border with --kit-card-shadow: a --border edge, as a dashboard widget, and the theme\'s shadow, and sets --avatar-ring to the card');
check(($light['kit-card-shadow'] ?? null) === null && str_contains($css, '--kit-card-shadow: var(--kit-elevation-1);'), 'kit.css defaults --kit-card-shadow to shadow-xs on :root, not on the :where(:root) tokens, so only a theme\'s own value counts as lifting its cards');
$nearWhite = [...$light, ...block(file_get_contents(__DIR__.'/fixtures/near-white-ground-theme.css'), ':root')];
$grounds['near-white sample (lifted)'] = $nearWhite;
$flat = contrast($nearWhite['card'], $nearWhite['background']);
check($flat >= 1.04 && $flat < 1.1, sprintf('the near-white sample\'s card is %.2f:1 on its ground: under the flat card\'s 1.1:1, so only its shadow lets it pass', $flat));
$edge = contrast($nearWhite['border'], $nearWhite['card']);
check($edge >= 1.25 && $edge < 1.5, sprintf('the near-white sample\'s border is %.2f:1 on its card: under the flat card\'s 1.5:1, so only its shadow lets it pass', $edge));
foreach ($grounds as $theme => $tokens) {
    $ground = $tokens['shell-ground'] ?? $tokens['background'];
    // Text on the ground is --foreground; a card sets text-card-foreground, so on the card it is --card-foreground. Muted text is on both.
    foreach ([['foreground', 'ground', $ground], ['muted-foreground', 'ground', $ground], ['card-foreground', 'card', $tokens['card']], ['muted-foreground', 'card', $tokens['card']]] as [$text, $name, $on]) {
        $ratio = contrast($tokens[$text], $on);
        check($ratio >= 4.5, sprintf('%s: --%s on the %s is %.2f:1 (4.5:1)', $theme, $text, $name, $ratio));
    }
    if (($tokens['kit-ground'] ?? null) !== 'tinted') {
        echo "SKIP {$theme}: a white ground (no --kit-ground: tinted), so no ground card and no surface pairs\n";

        continue;
    }
    // A card the theme lifts (a --kit-card-shadow other than none) stands off the ground by its edge and shadow, so it may sit as close as 1.04:1.
    // The kit lifts every card by default (--kit-card-shadow is elevation level 1), so a card is flat only when the theme sets the shadow to none.
    $lifted = ! in_array(trim($tokens['kit-card-shadow'] ?? 'var(--kit-elevation-1)'), ['0 0 #0000', 'none'], true);
    foreach ([['card', $ground, 'the ground', $lifted ? 1.04 : 1.1], ['border', $tokens['card'], '--card', $lifted ? 1.25 : 1.5], ['input', $tokens['card'], '--card', 3.0], ['input', $ground, 'the ground', 3.0]] as [$token, $on, $name, $minimum]) {
        $ratio = contrast($tokens[$token], $on);
        check($ratio >= $minimum, sprintf('%s: --%s against %s is %.2f:1 (%.2f:1)', $theme, $token, $name, $ratio, $minimum));
    }
}

// The hatches (Calendar's `held` event, ResourceTimeline's `held` and `hold` bars): stripes of the event's own text colour mixed into transparent over its
// fill. The share each ships with is read from the source; in every tone and the primary colour, light and dark, the text keeps 4.5:1 on a stripe (the worst spot)
// and a stripe stands off the fill by at least 1.3:1, so it reads as hatched at 1x and isn't taken for an empty outline. Mixed in OKLab, as color-mix does.
$oklab = function (array $c): array {
    [$r, $g, $b] = array_map(fn (float $v): float => $v <= 0.04045 ? $v / 12.92 : (($v + 0.055) / 1.055) ** 2.4, $c);
    [$l, $m, $s] = [(0.4122214708 * $r + 0.5363325363 * $g + 0.0514459929 * $b) ** (1 / 3), (0.2119034982 * $r + 0.6806995451 * $g + 0.1073969566 * $b) ** (1 / 3), (0.0883024619 * $r + 0.2817188376 * $g + 0.6299787005 * $b) ** (1 / 3)];

    return [0.2104542553 * $l + 0.7936177850 * $m - 0.0040720468 * $s, 1.9779984951 * $l - 2.4285922050 * $m + 0.4505937099 * $s, 0.0259040371 * $l + 0.7827717662 * $m - 0.8086757660 * $s];
};
$hex = function (array $lab): string {
    [$L, $a, $b] = $lab;
    [$l, $m, $s] = [($L + 0.3963377774 * $a + 0.2158037573 * $b) ** 3, ($L - 0.1055613458 * $a - 0.0638541728 * $b) ** 3, ($L - 0.0894841775 * $a - 1.2914855480 * $b) ** 3];
    $rgb = [4.0767416621 * $l - 3.3077115913 * $m + 0.2309699292 * $s, -1.2684380046 * $l + 2.6097574011 * $m - 0.3413193965 * $s, -0.0041960863 * $l - 0.7034186147 * $m + 1.7076147010 * $s];

    return '#'.implode('', array_map(fn (float $v): string => sprintf('%02x', (int) round(255 * ($v <= 0.0031308 ? 12.92 * max(0, $v) : 1.055 * min(1, $v) ** (1 / 2.4) - 0.055))), $rgb));
};
$all = function (string $selector) use ($css): array {
    preg_match_all('/^'.preg_quote($selector, '/').'\s*\{([^}]*)\}/m', $css, $blocks);
    $tokens = [];
    foreach ($blocks[1] as $body) {
        preg_match_all('/--([a-z0-9-]+):\s*([^;]+);/', $body, $pairs, PREG_SET_ORDER);
        foreach ($pairs as [, $name, $value]) {
            $tokens[$name] = trim($value);
        }
    }

    return $tokens;
};
$hatchLight = $all(':where(:root)');
$hatchThemes = ['light' => $hatchLight, 'dark' => [...$hatchLight, ...$all(':where(.dark)')]];
$resolve = function (array $tokens, string $name): string {
    $value = $tokens[$name];
    while (preg_match('/\Avar\(--([a-z0-9-]+)\)\z/', $value, $m)) {
        $value = $tokens[$m[1]];
    }

    return $value;
};
// A hold (a room's staff time) leans the other way at half the period, so it never reads as a held booking.
$sources = [['Calendar (calendar.ts)', 'resources/js/components/Kit/Calendar/calendar.ts', 'held', '135deg,transparent_0_6px', '6px_12px'], ['ResourceTimeline (resourceTimeline.ts, shared with ResourceWeek)', 'resources/js/components/Kit/Calendar/resourceTimeline.ts', 'held', '135deg,transparent_0_6px', '6px_12px'], ['ResourceTimeline (resourceTimeline.ts, shared with ResourceWeek)', 'resources/js/components/Kit/Calendar/resourceTimeline.ts', 'hold', '45deg,transparent_0_3px', '3px_6px']];
foreach ($sources as [$label, $file, $variant, $lead, $tail]) {
    check((bool) preg_match('/^\s*'.$variant.': \'bg-\[repeating-linear-gradient\('.$lead.',color-mix\(in_oklab,(?:var\(--fc-event-contrast-color\)|currentColor)_(\d+)%,transparent\)_'.$tail.'\)\]\',$/m', (string) file_get_contents(__DIR__.'/../'.$file), $share), "{$label} hatches a {$variant} event in its own text colour ({$lead} … {$tail})");
    $share = (int) $share[1] / 100;
    $label = "{$label} {$variant}";
    $worstText = $worstStripe = [INF, ''];
    foreach ($hatchThemes as $theme => $tokens) {
        foreach (['neutral', 'info', 'success', 'warning', 'error', 'purple', 'teal', 'pink', 'orange', 'slate', 'primary'] as $tone) {
            [$fg, $bg] = $tone === 'primary' ? [$resolve($tokens, 'primary-foreground'), $resolve($tokens, 'primary')] : [$resolve($tokens, "kit-tone-{$tone}-fg"), $resolve($tokens, "kit-tone-{$tone}-bg")];
            [$text, $fill] = [$oklab(hslToRgb($fg)), $oklab(hslToRgb($bg))];
            $stripe = $hex(array_map(fn (float $t, float $f): float => $t * $share + $f * (1 - $share), $text, $fill));
            $onStripe = contrast($fg, $stripe);
            $offFill = contrast($stripe, $bg);
            $worstText = $onStripe < $worstText[0] ? [$onStripe, "{$theme} {$tone}"] : $worstText;
            $worstStripe = $offFill < $worstStripe[0] ? [$offFill, "{$theme} {$tone}"] : $worstStripe;
        }
    }
    printf("%s hatch at %d%%: worst text on a stripe %.2f:1 (%s), worst stripe off its fill %.2f:1 (%s)\n", $label, $share * 100, ...$worstText, ...$worstStripe);
    check($worstText[0] >= 4.5, sprintf('%s hatch at %d%%: text on a stripe is at least %.2f:1 (%s; 4.5:1)', $label, $share * 100, ...$worstText));
    check($worstStripe[0] >= 1.3, sprintf('%s hatch at %d%%: a stripe stands off its fill by at least %.2f:1 (%s; 1.3:1, visible at 1x)', $label, $share * 100, ...$worstStripe));
}
// The named tones (Badge, Feedback/tones.ts): each tone's text on its fill keeps 4.5:1, light and dark, and every fill, edge and text is the kit's own colour
// in both blocks, never a theme token: neutral was the theme's --muted pair, so a host theme set its contrast (shadcn's default pair is 4.34:1).
foreach ($hatchThemes as $theme => $tokens) {
    foreach (['neutral', 'info', 'success', 'warning', 'error', 'purple', 'teal', 'pink', 'orange', 'slate'] as $tone) {
        foreach (['bg', 'border', 'fg'] as $part) {
            check(preg_match('/\A#[0-9a-f]{6}\z/i', $tokens["kit-tone-{$tone}-{$part}"] ?? '') === 1 && ($theme === 'light' || array_key_exists("kit-tone-{$tone}-{$part}", $all(':where(.dark)'))), "{$theme}: --kit-tone-{$tone}-{$part} is a colour of the kit's own, not a theme token");
        }
        $ratio = contrast($tokens["kit-tone-{$tone}-fg"], $tokens["kit-tone-{$tone}-bg"]);
        check($ratio >= 4.5, sprintf('%s: the %s Badge\'s text on its fill is %.2f:1 (4.5:1)', $theme, $tone, $ratio));
    }
}
// Toast translucency (v0.140.0): every kit toast's surface is `--kit-toast-opacity` of its token over a backdrop blur. The worst a busy page can put
// behind it is pure black or pure white (the composite's luminance is monotonic in the backdrop's), so each toast's text, icon and action is checked on its
// surface composited over both, light and dark, at 4.5:1: the kit's Toaster (each type's tone foreground on its tone background: title, description, icon
// and close button), inertiaui/notifications' toast (foreground, muted description and dismiss icon, the primary action, the type icons the kit maps onto
// the status text tokens) and the anchored bubble (--background on --foreground). Mixed in sRGB, as color-mix(in srgb) and the backdrop are.
check(preg_match('/--kit-toast-opacity:\s*(\d+)%;/', $css, $opacity) === 1, 'kit.css declares --kit-toast-opacity');
$alpha = (int) $opacity[1] / 100;
check($alpha >= 0.9 && $alpha < 1, sprintf('a toast is mostly opaque, not fully: %d%%', $alpha * 100));
check(preg_match('/@supports \(backdrop-filter: blur\(1px\)\) or \(-webkit-backdrop-filter: blur\(1px\)\) \{(.*?)\n\}/s', $css, $supported) === 1
    && substr_count($supported[1], 'var(--kit-toast-opacity)') === 6 && str_contains($supported[1], 'backdrop-filter: blur(var(--kit-toast-blur));'), 'the translucent surfaces and the blur are all inside @supports (backdrop-filter), so a browser without it keeps the opaque tokens');
check(substr_count($css, 'var(--kit-toast-opacity)') === 6, 'nothing outside @supports mixes a toast surface with transparency');
check(preg_match('/@media \(prefers-reduced-transparency: reduce\) \{\s*:is\(\[data-kit-toaster\]\[data-sonner-toaster\], \[data-kit-toaster\] \[data-sonner-toaster\], \.iui-toast, \[data-kit-toast-anchored\]\) \{\s*--kit-toast-opacity: 100%;\s*\}\s*:is\(\[data-kit-toaster\] \[data-sonner-toast\], \.iui-toast, \[data-kit-toast-anchored\]\) \{\s*-webkit-backdrop-filter: none;\s*backdrop-filter: none;/', $css) === 1, 'prefers-reduced-transparency makes every toast surface opaque and drops the blur');
$composite = function (string $colour, float $share, array $backdrop): string {
    $rgb = array_map(fn (float $c, float $b): float => $c * $share + $b * (1 - $share), hslToRgb($colour), $backdrop);

    return sprintf('#%02x%02x%02x', ...array_map(fn (float $v): int => (int) round($v * 255), $rgb));
};
$worstToast = [INF, ''];
foreach ($hatchThemes as $theme => $tokens) {
    $toastPairs = [];
    foreach (['success', 'info', 'warning', 'error'] as $type) {
        $toastPairs["Toaster {$type}"] = [$resolve($tokens, "kit-tone-{$type}-fg"), $resolve($tokens, "kit-tone-{$type}-bg")];
    }
    $surface = $resolve($tokens, 'popover');
    foreach (['popover-foreground' => 'title', 'muted-foreground' => 'description and dismiss', 'primary' => 'action', 'info-text' => 'info icon', 'success-text' => 'success icon', 'warning-text' => 'warning icon', 'destructive-text' => 'error icon'] as $token => $part) {
        $toastPairs["inertiaui {$part}"] = [$resolve($tokens, $token), $surface];
    }
    $toastPairs['anchored bubble'] = [$resolve($tokens, 'background'), $resolve($tokens, 'foreground')];
    foreach ($toastPairs as $label => [$fg, $bg]) {
        foreach (['black' => [0, 0, 0], 'white' => [1, 1, 1]] as $behind => $backdrop) {
            $ratio = contrast($fg, $composite($bg, $alpha, $backdrop));
            check($ratio >= 4.5, sprintf('%s %s at %d%% over %s: %.2f:1 (4.5:1)', $theme, $label, $alpha * 100, $behind, $ratio));
            $worstToast = $ratio < $worstToast[0] ? [$ratio, "{$theme} {$label} over {$behind}"] : $worstToast;
        }
    }
}
printf("Toast worst case at %d%%: %.2f:1 (%s)\n", $alpha * 100, ...$worstToast);
// The shell's notification centre (kit.notification_centre.enabled): kit.css maps inertiaui/notifications' inbox tokens onto the kit's on `[data-inbox]`, so the
// bell and panel follow the kit's theme. Each mapped text pair keeps 4.5:1 and the focus ring and unread mark 3:1 (WCAG 1.4.11), light and dark, read from the
// mapping itself, so a token remapped to a weaker one fails here.
check(preg_match('/^\[data-inbox\] \{([^}]*)\}/m', $css, $inboxBlock) === 1, 'kit.css maps the notification centre\'s tokens on [data-inbox]');
preg_match_all('/--color-iui-inbox-([a-z-]+):\s*var\(--([a-z-]+)\);/', $inboxBlock[1], $inboxPairs, PREG_SET_ORDER);
$inbox = array_column($inboxPairs, 2, 1);
check(count($inbox) === 15 && preg_match('/--radius-iui-inbox:\s*var\(--radius\);/', $inboxBlock[1]) === 1, sprintf('every one of the package\'s 15 inbox colour tokens and its radius is mapped to a kit token (%d mapped)', count($inbox)));
foreach ($hatchThemes as $theme => $tokens) {
    $on = fn (string $part): string => $resolve($tokens, $inbox[$part]);
    foreach ([['foreground', 'surface', 4.5], ['muted-foreground', 'surface', 4.5], ['icon', 'surface', 4.5], ['icon-hover', 'control-hover', 4.5], ['accent', 'surface', 4.5], ['accent', 'accent-subtle', 4.5], ['badge-foreground', 'badge', 4.5], ['tooltip-foreground', 'tooltip', 4.5], ['ring', 'surface', 3.0], ['unread', 'surface', 3.0]] as [$fg, $bg, $minimum]) {
        $ratio = contrast($on($fg), $on($bg));
        check($ratio >= $minimum, sprintf('%s notification centre: %s (--%s) on %s (--%s) is %.2f:1 (%.1f:1)', $theme, $fg, $inbox[$fg], $bg, $inbox[$bg], $ratio, $minimum));
    }
}
// The primary hover (--color-primary-hover, `hover:bg-primary-hover`): a host's --primary-hover, else the primary at 90% over what is behind it, the look
// `hover:bg-primary/90` had. With the kit's own tokens the text on that fill keeps 4.5:1 over every surface a primary fill sits on, light and dark, so the
// default changes nothing where contrast holds. A light primary (#2f73c4, 4.81:1 with white text) falls under 4.5:1 at 90% over white: the case --primary-hover exists for.
check(str_contains($css, '--color-primary-hover: var(--primary-hover, color-mix(in oklab, var(--primary) 90%, transparent));'), 'kit.css maps --color-primary-hover to a host\'s --primary-hover, else the primary at 90% (the old hover:bg-primary/90), read where it is used');
foreach ($hatchThemes as $theme => $tokens) {
    foreach (['card', 'background', 'popover'] as $behind) {
        $ratio = contrast($resolve($tokens, 'primary-foreground'), $composite($resolve($tokens, 'primary'), 0.9, hslToRgb($resolve($tokens, $behind))));
        check($ratio >= 4.5, sprintf('%s: --primary-foreground on the default primary hover over --%s is %.2f:1 (4.5:1)', $theme, $behind, $ratio));
    }
}
$lightPrimary = '#2f73c4';
$atRest = contrast('#ffffff', $lightPrimary);
$hovered = contrast('#ffffff', $composite($lightPrimary, 0.9, [1, 1, 1]));
check($atRest >= 4.5 && $hovered < 4.5, sprintf('a light primary (%s) passes at rest (%.2f:1) and fails at 90%% over white (%.2f:1), so the hover is a token a host can darken', $lightPrimary, $atRest, $hovered));
echo "Token contrast is computed from the stub's hsl() and the sample's hex values (WCAG 2.x relative luminance); no browser.\n";
