<?php

namespace Tey\Kit;

use RuntimeException;
use Tey\Kit\Mail\FluentMailMessage;
use Tey\Kit\Mail\MailUrl;

/**
 * The platform's identity, read from `config('kit.brand')`: its name and logomark (the shell's mark, never a workspace's),
 * the lines of the web and mail footers, and the sender addresses. Nothing here is hard-coded to a product or a client.
 */
final class Brand
{
    /** The neutral default accent: zinc, no hue. */
    public const NEUTRAL_ACCENT = '#52525b';

    /** The theme's dark-mode page background, which dark-mode highlights are read against. */
    public const DARK_BACKGROUND = '#09090b';

    /** Config key => the placeholder values the kit and the starter ship, which a real brand replaces. */
    private const PLACEHOLDERS = [
        'name' => ['Laravel', 'Workspace starter', 'Product name', 'Example'],
        'logomark' => ['/logomark.svg'],
        'accent' => ['#52525b'],
        'hello_email' => ['hello@example.com'],
        'support_email' => ['support@example.com'],
        'privacy_email' => ['privacy@example.com'],
        'mail_from_address' => ['updates@example.com'],
        'legal_name' => ['Example Company'],
        'postal_address' => ['1 Example Street, Example City'],
        'terms_url' => ['/terms'],
        'privacy_url' => ['/privacy'],
    ];

    /** The placeholder keys the footers and mail leave out when empty, so an app may set them to null on purpose (placeholders() then does not ask for them). */
    private const OPTIONAL = ['hello_email', 'support_email', 'privacy_email', 'terms_url', 'privacy_url'];

    /** The keys kit mail is refused without in production (mailProblems()), so null is a placeholder outside private mode: only a private app may leave them out. */
    private const OPERATOR = ['legal_name', 'postal_address', 'support_email'];

    /** @var array<string, mixed>|null the brand mailFor() is building, read before config while it runs (never config itself) */
    private static ?array $scope = null;

    public static function get(string $key, mixed $default = null): mixed
    {
        if (self::$scope !== null && array_key_exists($key, self::$scope)) {
            return self::$scope[$key];
        }

        return config('kit.brand.'.$key, $default);
    }

    /**
     * The `mail.brand` array for one message, from brand values in `kit.brand`'s shape (`name`, `identity`, `accent`, `accent_foreground`, `mail_lockup`,
     * `mail_mark`, `legal_name`, `support_email` and the rest) layered over the configured brand. Config is only read: a tenant's brand never becomes the
     * process's, so a later mail, or another worker job, gets the platform brand as before.
     *
     * @param  array<string, mixed>  $brand
     * @return array<string, mixed>
     */
    public static function mailFor(array $brand): array
    {
        // `mail` merges per key over the configured one, so `['mail' => ['header_name' => 'heading']]` keeps a configured button. The two button
        // colours go together, as before: a brand that sets either sets both.
        if (is_array($brand['mail'] ?? null)) {
            $base = is_array($configured = self::get('mail')) ? $configured : [];
            if (array_key_exists('button', $brand['mail']) || array_key_exists('button_dark', $brand['mail'])) {
                unset($base['button'], $base['button_dark']);
            }
            $brand['mail'] = [...$base, ...$brand['mail']];
        }
        $previous = self::$scope;
        self::$scope = [...($previous ?? []), ...$brand];
        try {
            return self::mail();
        } finally {
            self::$scope = $previous;
        }
    }

    /** Whether this is a private app: no legal name, postal address, Terms or Privacy in the footers. */
    public static function isPrivate(): bool
    {
        return (bool) self::get('private', false);
    }

    /** The product's name: APP_NAME. */
    public static function name(): string
    {
        return (string) (self::$scope['name'] ?? config('app.name'));
    }

    /** Line one of both footers: the product identity, the product's name unless set. */
    public static function identity(): string
    {
        return (string) (self::get('identity') ?: self::name());
    }

    /** Line one of both footers as printed: `© {year} {identity}`, or the identity alone with `kit.brand.copyright` off. The mail header keeps the plain identity. */
    public static function footerIdentity(): string
    {
        return filter_var(self::get('copyright', true), FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE) === false ? self::identity() : '© '.now()->year.' '.self::identity();
    }

    /** The logomark's source SVG: a path in `public/`, or an absolute file path. Null when there is none. */
    public static function logomarkPath(): ?string
    {
        return self::svgPath(self::get('logomark'));
    }

    /** The source SVG for the favicons, touch icon and mail mark (`kit.brand.icon`): like logomarkPath(). Null when unset, so kit:brand uses the logomark. */
    public static function iconPath(): ?string
    {
        return self::svgPath(self::get('icon'));
    }

    private static function svgPath(mixed $logomark): ?string
    {
        if (! is_string($logomark) || $logomark === '') {
            return null;
        }
        $path = str_starts_with($logomark, '/') && is_file(public_path($logomark)) ? public_path($logomark) : $logomark;

        return is_file($path) ? $path : null;
    }

    /**
     * The web footer: the identity, the credit line (`{verb} by {org}`, then `, for …` when set). The identity carries `© {year}` unless `kit.brand.copyright` is off, so it reads `© {year} {Product} · Built by {credit_org}` and the legal links (no credit while `credit_org` is unset).
     *
     * @return array{identity: string, credit: string, links: list<array{label: string, url: string}>}
     */
    public static function webFooter(): array
    {
        return ['identity' => self::footerIdentity(), 'credit' => self::credit((string) self::get('credit_org')), 'links' => array_values(array_filter([
            ! self::isPrivate() && self::get('terms_url') ? ['label' => 'Terms', 'url' => (string) self::get('terms_url')] : null,
            ! self::isPrivate() && self::get('privacy_url') ? ['label' => 'Privacy', 'url' => (string) self::get('privacy_url')] : null,
            ! self::isPrivate() && self::get('privacy_email') ? ['label' => 'Privacy requests', 'url' => 'mailto:'.(string) self::get('privacy_email')] : null,
        ]))];
    }

    /**
     * The mail footer's parts, as `mail.brand` carries them: the support contact (`support`, its address as its own link text), the manage link, the credit
     * (`mail_credit`, else `{name}, by {legal name}`, else the name alone) and the postal address. Private mode leaves out the legal name and address. Tenant mail
     * (as() with `powered_by`) reads only the tenant's own values, never the platform's.
     *
     * @return array{private: bool, legal_name: string, support: ?array{label: string, url: string}, mail_credit: string, address: string, manage_url: string}
     */
    private static function mailFooter(): array
    {
        $manage = (string) self::get('manage_url');
        $scope = self::$scope ?? [];
        $own = is_array($scope['powered_by'] ?? null) && filled($scope['powered_by']['name'] ?? null);
        $value = fn (string $key): string => trim((string) ($own ? ($scope[$key] ?? '') : self::get($key)));
        $private = self::isPrivate();
        $legal = $private ? '' : $value('legal_name');
        $credit = $value('mail_credit');

        return [
            'private' => $private,
            'legal_name' => $legal,
            'support' => self::supportContact($value('support_email'), $value('support_url')),
            'mail_credit' => $credit !== '' ? $credit : self::name().($legal === '' ? '' : ', by '.$legal),
            'address' => $private ? '' : $value('postal_address'),
            'manage_url' => str_starts_with($manage, '/') ? MailUrl::to($manage) : $manage,
        ];
    }

    /** The support contact as the mail footer links it: the email address (a mailto link), else the support URL, each its own visible text. Null for neither. */
    private static function supportContact(string $email, string $url): ?array
    {
        return match (true) {
            $email !== '' => ['label' => $email, 'url' => 'mailto:'.$email],
            $url !== '' => ['label' => $url, 'url' => str_starts_with($url, '/') ? MailUrl::to($url) : $url],
            default => null,
        };
    }

    /** The configuration `mail.brand` carries for the mail views, and the sender and reply-to the mailers use. */
    public static function mail(): array
    {
        $footer = self::mailFooter();
        $tokens = self::tokens();

        // Tenant mail (as() with `powered_by`): the tenant leads, with its own contact, credit and address, then "Powered by {product}".
        // The header links to the brand's `url`, else nowhere; platform mail keeps app.url.
        $scope = self::$scope ?? [];
        $powered = is_array($scope['powered_by'] ?? null) && filled($scope['powered_by']['name'] ?? null) ? ['name' => (string) $scope['powered_by']['name'], 'url' => filled($scope['powered_by']['url'] ?? null) ? (string) $scope['powered_by']['url'] : null] : null;
        $headerUrl = array_key_exists('url', $scope) ? (filled($scope['url']) ? (string) $scope['url'] : null) : ($powered !== null ? null : config('app.url'));

        return ['header_url' => $headerUrl, 'powered_by' => $powered, 'name' => self::name(), 'identity' => self::identity(), ...$footer, 'contact' => $footer['support']['label'] ?? '', 'accent' => self::accent(), 'accent_foreground' => $tokens['accent_foreground'], 'accent_strong' => $tokens['accent_strong'], 'ink' => $tokens['ink'], 'button' => self::mailButtonColour($tokens), 'button_dark' => self::mailButtonDarkColour(), 'header_name' => self::mailHeaderName(), 'mark' => self::markFile(), 'lockup' => self::mailLockup()];
    }

    /**
     * `mail.brand` as the mail views read it for platform mail: config, with an operator's saved mailing address and credit line over it
     * (FluentMailMessage::platformFooterUsing(), which the settings feature's Platform mail page registers). A filled saved value takes the place of
     * `postal_address` (its lines joined with commas) or of the credit, private mode or not, since an operator typed it. Nothing saved returns config unchanged.
     *
     * @return array<string, mixed>
     */
    public static function mailBrand(): array
    {
        $brand = (array) config('mail.brand', []);
        $saved = FluentMailMessage::platformFooter();
        $address = implode(', ', array_values(array_filter(array_map('trim', explode("\n", str_replace("\r", '', (string) ($saved['mailing_address'] ?? '')))), fn (string $line): bool => $line !== '')));
        $credit = trim((string) ($saved['credit_text'] ?? ''));
        if ($address !== '') {
            $brand['address'] = $address;
        }
        if ($credit !== '') {
            $brand['mail_credit'] = $credit;
        }

        return $brand;
    }

    /**
     * What a platform mail's footer lacks that CASL and CAN-SPAM ask for: the legal name, the postal address, a support contact, and a credit that names the
     * legal name. None in private mode, and none for tenant mail (as() with `powered_by`), whose identity is the tenant's.
     *
     * @param  array<string, mixed>  $brand  `mail.brand`, as Brand::mailBrand() or as() gives it
     * @return list<string>
     */
    public static function mailProblems(array $brand): array
    {
        if (($brand['private'] ?? false) === true || is_array($brand['powered_by'] ?? null)) {
            return [];
        }
        $legal = trim((string) ($brand['legal_name'] ?? ''));
        $credit = trim((string) ($brand['mail_credit'] ?? ''));

        return array_values(array_filter([
            $legal === '' ? 'no legal name (kit.brand.legal_name)' : null,
            trim((string) ($brand['address'] ?? '')) === '' ? 'no postal address (kit.brand.postal_address)' : null,
            ! is_array($brand['support'] ?? null) ? 'no support contact (kit.brand.support_email or kit.brand.support_url)' : null,
            $legal !== '' && ! str_contains($credit, $legal) ? 'the mail credit "'.$credit.'" does not contain the legal name "'.$legal.'" (kit.brand.mail_credit, or the credit line saved in Settings › Platform mail)' : null,
        ]));
    }

    /** The placeholder the footer links "Stop these emails" (and commercial mail's "Unsubscribe") to; MailSuppressions swaps in the signed link as the mail is sent. */
    public const MAIL_STOP = 'kit-stop:';

    /**
     * The mail footer as the views print it. Line 1, links in one colour: the support contact, then by recipient (FluentMailMessage::recipient()) "Manage your
     * account" for an account holder, "Stop these emails" for a guest, nothing more for mail the reader asked for; transactional mail (an invoice they're owed)
     * keeps a way to stop or manage email, as CASL asks of it too: "Stop these emails", else "Manage your account". Commercial mail adds "Unsubscribe" (a guest's
     * "Stop these emails" already is one). Line 2, plain text: "Sent for {customer}" when set, the credit and the postal address. Empty parts are left out.
     * In production a platform mail that misses what mailProblems() names is refused: it throws, so the mail is never sent without them, and so is
     * transactional mail with neither link. Requested mail (a reset, an address check) is the exception: it goes with what the footer has, so a misconfigured
     * app still lets people back into their accounts.
     *
     * @param  array<string, mixed>  $brand  `mail.brand`
     * @return array{links: list<array{label: string, url: string}>, parts: list<string>}
     */
    public static function mailFooterLines(array $brand, string $recipient = 'account', bool $commercial = false, ?string $unsubscribe = null, ?string $sentFor = null): array
    {
        // Mail the reader just asked for (a password reset, an address check) is never refused: account recovery must keep working on a misconfigured app.
        if ($recipient !== 'requested' && app()->bound('env') && app()->isProduction() && ($problems = self::mailProblems($brand)) !== []) {
            throw new RuntimeException('Mail refused: its footer has '.implode('; ', $problems).'. Set them in config/brand.php, or set \'private\' => true for an internal-only app (docs/mail.md).');
        }
        // The signed stop link needs its route (registered with the kit's branded mail); without it a guest's footer keeps only the support address.
        $stop = app()->bound('router') && app('router')->has('kit.mail.stop') ? self::MAIL_STOP : null;
        $manage = filled($brand['manage_url'] ?? null) ? (string) $brand['manage_url'] : null;
        $unsubscribe = filled($unsubscribe) ? (string) $unsubscribe : ($stop ?? $manage);
        // Transactional mail skips only the stop check at send time (CASL 6(6) lifts consent, not identification or the unsubscribe mechanism).
        if ($recipient === 'transactional' && $stop === null && $manage === null && app()->bound('env') && app()->isProduction()) {
            throw new RuntimeException('Mail refused: transactional mail must offer a way to stop or manage email, and its footer has neither the "Stop these emails" route (kit.mail.stop) nor kit.brand.manage_url (docs/mail.md).');
        }

        return [
            'links' => array_values(array_filter([
                is_array($brand['support'] ?? null) ? ['label' => (string) $brand['support']['label'], 'url' => (string) $brand['support']['url']] : null,
                $recipient === 'account' && $manage !== null ? ['label' => __('Manage your account'), 'url' => $manage] : null,
                $recipient === 'guest' && $stop !== null ? ['label' => __('Stop these emails'), 'url' => $stop] : null,
                $recipient === 'transactional' ? ($stop !== null ? ['label' => __('Stop these emails'), 'url' => $stop] : ($manage !== null ? ['label' => __('Manage your account'), 'url' => $manage] : null)) : null,
                $commercial && ! ($recipient === 'guest' && $stop !== null) && $unsubscribe !== null ? ['label' => __('Unsubscribe'), 'url' => $unsubscribe] : null,
            ])),
            'parts' => array_values(array_filter([
                filled($sentFor) ? __('Sent for :customer', ['customer' => trim((string) $sentFor)]) : '',
                trim((string) ($brand['mail_credit'] ?? '')),
                trim((string) ($brand['address'] ?? '')),
            ], fn (string $part): bool => $part !== '')),
        ];
    }

    /** Applies the brand to the mailers: the sender is the product's name, replies go to the support address, and the mail views read `mail.brand`. */
    public static function applyToMail(): void
    {
        config([
            'mail.from' => ['address' => self::get('mail_from_address') ?: config('mail.from.address'), 'name' => self::name()],
            'mail.reply_to' => ['address' => self::get('support_email'), 'name' => self::name()],
            'mail.brand' => self::mail(),
        ]);
    }

    /** Whether the accent is still the neutral default (zinc), which `placeholders()` reports. */
    public static function accentIsNeutral(): bool
    {
        return self::accent() === self::NEUTRAL_ACCENT;
    }

    /** The accent as a literal hex colour. */
    public static function accent(): string
    {
        $accent = (string) self::get('accent');

        return preg_match('/\A#[0-9a-fA-F]{6}\z/', $accent) === 1 ? strtolower($accent) : '#52525b';
    }

    /** The variants the local preview switch offers: name => its keys, from `kit.brand.presets`; only names and hex values that are safe to print in CSS. */
    public static function presets(): array
    {
        $presets = [];
        foreach ((array) self::get('presets', []) as $name => $values) {
            if (is_string($name) && preg_match('/\A[a-z0-9-]{1,32}\z/', $name) === 1 && is_array($values)) {
                $presets[$name] = $values;
            }
        }

        return $presets;
    }

    /** The preset the local switch has chosen for this session: only in a local environment, and only a configured one. */
    public static function activePreset(): ?string
    {
        if (! app()->environment('local') || ! app()->bound('request') || ! request()->hasSession()) {
            return null;
        }
        $name = request()->session()->get('kit.brand_preset');

        return is_string($name) && isset(self::presets()[$name]) ? $name : null;
    }

    /**
     * The colour tokens in force: the configured brand, with the active preset's keys over them. Every colour is a #rrggbb (anything else falls
     * back), and the companions default from the accent. The roles default from `style` (`fill`: accent buttons, the theme's own header, the strong
     * accent as the marker; `mono`: ink buttons and header, the accent as the marker), so a brand that sets none of them gets what it always got.
     * The optional colours (surfaces, links, the header rule) are null until set, and nothing is printed for a null.
     *
     * @return array{accent: string, accent_foreground: string, accent_strong: string, accent_dark: string, accent_dark_foreground: string, style: string, ink: string, button: string, button_dark: string, header: string, marker: string, header_rule: ?string, bar_marker: ?string, background: ?string, card: ?string, border: ?string, muted: ?string, input: ?string, background_dark: ?string, card_dark: ?string, border_dark: ?string, muted_dark: ?string, input_dark: ?string, accent_surface: ?string, secondary: ?string, outline: ?string, accent_surface_dark: ?string, secondary_dark: ?string, outline_dark: ?string, link: ?string, link_dark: ?string}
     */
    public static function tokens(?string $preset = null): array
    {
        $values = array_merge(config('kit.brand', []), self::$scope ?? [], $preset !== null ? (self::presets()[$preset] ?? []) : []);
        $hex = fn (string $key, string $default): string => is_string($values[$key] ?? null) && preg_match('/\A#[0-9a-fA-F]{6}\z/', $values[$key]) === 1 ? strtolower($values[$key]) : $default;
        $optional = fn (string $key): ?string => is_string($values[$key] ?? null) && preg_match('/\A#[0-9a-fA-F]{6}\z/', $values[$key]) === 1 ? strtolower($values[$key]) : null;
        $role = fn (string $key, array $allowed, string $default): string => in_array($values[$key] ?? null, $allowed, true) ? $values[$key] : $default;
        $accent = $hex('accent', self::NEUTRAL_ACCENT);
        $mono = ($values['style'] ?? 'fill') === 'mono';
        $rule = ($values['header_rule'] ?? null) === 'accent' ? 'accent' : $optional('header_rule');

        return [
            'accent' => $accent, 'accent_foreground' => $hex('accent_foreground', '#ffffff'), 'accent_strong' => $hex('accent_strong', $accent), 'accent_dark' => $hex('accent_dark', $accent), 'accent_dark_foreground' => $hex('accent_dark_foreground', '#09090b'),
            'style' => $mono ? 'mono' : 'fill', 'ink' => $hex('ink', '#09090b'),
            'button' => $role('button', ['accent', 'ink'], $mono ? 'ink' : 'accent'), 'button_dark' => $role('button_dark', ['accent', 'theme'], $mono ? 'theme' : 'accent'),
            'header' => $role('header', ['theme', 'ink'], $mono ? 'ink' : 'theme'), 'marker' => $role('marker', ['strong', 'accent'], $mono ? 'accent' : 'strong'),
            'header_rule' => $rule, 'bar_marker' => $optional('bar_marker'),
            'background' => $optional('background'), 'card' => $optional('card'), 'border' => $optional('border'), 'muted' => $optional('muted'), 'input' => $optional('input'),
            'accent_surface' => $optional('accent_surface'), 'secondary' => $optional('secondary'), 'outline' => $optional('outline') ?? $optional('border'),
            'accent_surface_dark' => $optional('accent_surface_dark'), 'secondary_dark' => $optional('secondary_dark'), 'outline_dark' => $optional('outline_dark') ?? $optional('border_dark'),
            'background_dark' => $optional('background_dark'), 'card_dark' => $optional('card_dark'), 'border_dark' => $optional('border_dark'), 'muted_dark' => $optional('muted_dark'), 'input_dark' => $optional('input_dark'),
            'link' => $optional('link'), 'link_dark' => $optional('link_dark'),
        ];
    }

    /**
     * The CSS variables for a set of tokens (empty for the neutral default, which leaves the theme alone). The roles: the primary button is the accent or
     * `ink` (light) and the accent or the theme's own (dark); the header is the theme's or `ink`; the ring is the accent where it holds 3:1 (ring()) and the active marker the strong accent or the
     * accent itself. Then, only when set: the surfaces (`--background`, `--card`, `--border`, `--muted`), a control's edge (`--input`), `--brand-link` and a rule under the header.
     */
    public static function css(array $t): string
    {
        $light = $dark = $bar = '';
        // An ink header alone leaves the buttons, ring and marker as the theme's: the header is the bar block's (below).
        $lightOnly = '';
        if (! self::rolesAreDefault(['header' => 'theme'] + $t)) {
            $primary = $t['button'] === 'accent' ? '--primary:'.$t['accent'].';--primary-foreground:'.$t['accent_foreground'] : '--primary:'.$t['ink'].';--primary-foreground:#ffffff';
            // A dark button that is the theme's own (mono's default) must not inherit the light one: :root and .dark are equally specific and this prints
            // later, so the light pair is scoped to light mode.
            $lightOnly = $t['button_dark'] === 'theme' ? $primary : '';
            $light = ($lightOnly === '' ? $primary.';' : '').'--ring:'.self::ring($t).';--brand-marker:'.($t['marker'] === 'strong' ? $t['accent_strong'] : $t['accent']);
            // The neutral accent (#52525b) is a light-mode ring; in dark, where no dark accent was chosen, the theme's own ring and marker stay.
            $darkAccent = $t['accent_dark'] === self::NEUTRAL_ACCENT ? '' : '--ring:'.$t['accent_dark'].';--brand-marker:'.$t['accent_dark'];
            $dark = trim(($t['button_dark'] === 'accent' ? '--primary:'.$t['accent_dark'].';--primary-foreground:'.$t['accent_dark_foreground'].';' : '').$darkAccent, ';');
        }
        // Each surface prints under its token: `accent_surface` is the hover and active wash (--accent, not the brand accent), and `outline` (ButtonGroup's
        // ring, the outline tier) follows the brand's border unless set itself.
        foreach (['background' => 'background', 'card' => 'card', 'border' => 'border', 'input' => 'input', 'muted' => 'muted', 'accent_surface' => 'accent', 'secondary' => 'secondary', 'outline' => 'kit-outline'] as $surface => $token) {
            $light .= ($t[$surface] ?? null) !== null ? ($light === '' ? '' : ';').'--'.$token.':'.$t[$surface] : '';
            $dark .= ($t[$surface.'_dark'] ?? null) !== null ? ($dark === '' ? '' : ';').'--'.$token.':'.$t[$surface.'_dark'] : '';
        }
        // With its own outline (or border), the outline tier's text, icons and hover wash follow the brand's greys too, rather than the kit's cool default (C5).
        $outlineTones = '--kit-outline-foreground:var(--foreground);--kit-outline-muted:var(--muted-foreground);--kit-outline-wash:var(--accent)';
        $light .= ($t['outline'] ?? null) !== null ? ($light === '' ? '' : ';').$outlineTones : '';
        $dark .= ($t['outline_dark'] ?? null) !== null ? ($dark === '' ? '' : ';').$outlineTones : '';
        // A brand's `input` is also the fields' edge; in dark it's `input_dark`, else --input (the kit's dark edge).
        if (($t['input'] ?? null) !== null) {
            $light .= ($light === '' ? '' : ';').'--kit-field-edge:'.$t['input'];
            $dark .= ($dark === '' ? '' : ';').'--kit-field-edge:'.($t['input_dark'] ?? 'var(--input)');
        }
        $light .= $t['link'] !== null ? ($light === '' ? '' : ';').'--brand-link:'.$t['link'] : '';
        // A light link alone must not reach dark mode (it was chosen against the light page): `initial` unsets it there, so links fall back to the foreground.
        $linkDark = $t['link_dark'] ?? ($t['link'] !== null ? 'initial' : null);
        $dark .= $linkDark !== null ? ($dark === '' ? '' : ';').'--brand-link:'.$linkDark : '';
        if ($t['header'] === 'ink') {
            $bar = '[data-shell-bar]{--background:'.$t['ink'].';--foreground:#ffffff;--muted:#27272a;--muted-foreground:#a1a1aa;--accent:#27272a;--accent-foreground:#ffffff;--border:#27272a;--shell-bar-field:#27272a;--shell-bar-field-edge:#71717a;--kit-field:#27272a;--kit-field-edge:#71717a;--secondary:#27272a;--secondary-foreground:#ffffff;'
                // The neutral accent (#52525b) is 2.57:1 on ink: the bar keeps a light ring and its foreground as the current-page marker.
                .'--ring:'.($t['accent'] === self::NEUTRAL_ACCENT ? '#d4d4d8' : self::barAccent($t))
                // `bar_marker` sets the current-page marker alone (the ring keeps the bar accent); contrastProblems() checks it at 3:1. Unset, the marker is the bar accent.
                .(($marker = $t['bar_marker'] ?? ($t['accent'] === self::NEUTRAL_ACCENT ? null : self::barAccent($t))) !== null ? ';--brand-marker:'.$marker : '').'}';
        }
        $css = ($light === '' ? '' : ':root{'.$light.'}').($lightOnly === '' ? '' : ':root:not(.dark){'.$lightOnly.'}').($dark === '' ? '' : '.dark{'.$dark.'}').$bar;
        if ($t['header_rule'] !== null) {
            $css .= '[data-shell-bar]{border-bottom-width:2px;border-bottom-color:'.($t['header_rule'] === 'accent' ? $t['accent'] : $t['header_rule']).'}'
                .($t['header_rule'] === 'accent' && $t['accent_dark'] !== $t['accent'] ? '.dark [data-shell-bar]{border-bottom-color:'.$t['accent_dark'].'}' : '');
        }

        return $css;
    }

    /** Whether the accent and its roles are the neutral default, which leaves the theme's own primary, ring and marker alone. */
    private static function rolesAreDefault(array $t): bool
    {
        return $t['accent'] === self::NEUTRAL_ACCENT && $t['style'] === 'fill' && $t['button'] === 'accent' && $t['button_dark'] === 'accent' && $t['header'] === 'theme' && $t['marker'] === 'strong';
    }

    /**
     * The light focus ring: the accent, the primary buttons' own colour, when it holds 3:1 (WCAG 1.4.11, a graphic) on the page and on the card, else
     * accent_strong. A ring in the buttons' hue reads as part of the brand where a second accent (a plum beside blue buttons) clashed with it; an accent too
     * pale to show on the page falls back to the strong one, which contrastProblems() holds to 4.5:1.
     */
    public static function ring(array $t): string
    {
        foreach (array_filter([$t['background'] ?? '#ffffff', $t['card'] ?? null]) as $surface) {
            if (self::contrast($t['accent'], $surface) < 3.0) {
                return $t['accent_strong'];
            }
        }

        return $t['accent'];
    }

    /** The WCAG 2 contrast ratio of two #rrggbb colours (1 to 21). */
    /**
     * The accent the ink bar draws its focus ring and current-page marker in: the accent when it holds 3:1 on the ink (WCAG 1.4.11, a graphic),
     * else accent_dark, then accent_strong, the first that does. When none does, the accent, which contrastProblems() reports.
     */
    public static function barAccent(array $t): string
    {
        foreach ([$t['accent'], $t['accent_dark'], $t['accent_strong']] as $candidate) {
            if ($candidate !== self::NEUTRAL_ACCENT && self::contrast($candidate, $t['ink']) >= 3.0) {
                return $candidate;
            }
        }

        return $t['accent'];
    }

    public static function contrast(string $foreground, string $background): float
    {
        $luminance = function (string $hex): float {
            $channels = array_map(fn (string $part): float => (static fn (float $c): float => $c <= 0.03928 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4)(hexdec($part) / 255), str_split(ltrim($hex, '#'), 2));

            return 0.2126 * $channels[0] + 0.7152 * $channels[1] + 0.0722 * $channels[2];
        };
        [$light, $dark] = [max($luminance($foreground), $luminance($background)), min($luminance($foreground), $luminance($background))];

        return ($light + 0.05) / ($dark + 0.05);
    }

    /**
     * What fails 4.5:1 in a set of tokens: text on the accent (primary buttons), the accent as links and focus on the page (white unless the brand sets a background), and the same in dark mode
     * (against the dark page, `#09090b` unless set). With a configured card, link or dark surface the same colours are read against those too.
     * The accent itself is never text on the page. A configured control edge (`input`, `input_dark`) must hold 3:1 against its card (the page when no card is set).
     *
     * @return list<string>
     */
    public static function contrastProblems(array $t): array
    {
        if (self::css($t) === '') {
            return [];
        }
        $page = $t['background'] ?? '#ffffff';
        $darkPage = $t['background_dark'] ?? self::DARK_BACKGROUND;
        // The neutral default leaves the accent to the theme's own zinc, so only what the brand set (the links) is read against its surfaces.
        $accented = ! self::rolesAreDefault($t);
        $checks = [];
        if ($accented) {
            $checks[$t['background'] === null ? 'accent_strong on white' : 'accent_strong on the page background'] = [$t['accent_strong'], $page];
            if ($t['card'] !== null) {
                $checks['accent_strong on the card'] = [$t['accent_strong'], $t['card']];
            }
        }
        if ($t['link'] !== null) {
            $checks['link on the page background'] = [$t['link'], $page];
            if ($t['card'] !== null) {
                $checks['link on the card'] = [$t['link'], $t['card']];
            }
        }
        if ($accented && $t['button'] === 'accent') {
            $checks['accent_foreground on accent'] = [$t['accent_foreground'], $t['accent']];
        }
        if ($accented && $t['button'] === 'ink') {
            $checks['white on ink'] = ['#ffffff', $t['ink']];
        }
        if ($accented && $t['button_dark'] === 'accent') {
            $checks['accent_dark_foreground on accent_dark'] = [$t['accent_dark_foreground'], $t['accent_dark']];
        }
        if ($t['header'] === 'ink') {
            $checks['the bar accent on ink (the header highlight)'] = [self::barAccent($t), $t['ink']];
        }
        if ($accented && ($t['style'] === 'mono' || $t['background_dark'] !== null)) {
            $checks['accent_dark on the dark background (focus and the marker in dark mode)'] = [$t['accent_dark'], $darkPage];
        }
        if ($accented && $t['card_dark'] !== null) {
            $checks['accent_dark on the dark card'] = [$t['accent_dark'], $t['card_dark']];
        }
        if ($t['link_dark'] !== null) {
            $checks['link_dark on the dark background'] = [$t['link_dark'], $darkPage];
            if ($t['card_dark'] !== null) {
                $checks['link_dark on the dark card'] = [$t['link_dark'], $t['card_dark']];
            }
        }
        $problems = [];
        foreach ($checks as $label => [$foreground, $background]) {
            if (self::contrast($foreground, $background) < 4.5) {
                $problems[] = $label.' is '.round(self::contrast($foreground, $background), 2).':1, below 4.5:1';
            }
        }
        // A control's edge is not text: WCAG 1.4.11 asks 3:1 against the surface it sits on.
        $edges = [];
        if ($t['input'] !== null) {
            $edges[$t['card'] !== null ? 'input on the card' : ($t['background'] !== null ? 'input on the page background' : 'input on white')] = [$t['input'], $t['card'] ?? $page];
        }
        if ($t['input_dark'] !== null) {
            $edges[$t['card_dark'] !== null ? 'input_dark on the dark card' : 'input_dark on the dark background'] = [$t['input_dark'], $t['card_dark'] ?? $darkPage];
        }
        // The ink bar's own marker colour is a graphic too: 3:1 on the ink.
        if ($t['header'] === 'ink' && $t['bar_marker'] !== null) {
            $edges['bar_marker on ink (the current-page marker)'] = [$t['bar_marker'], $t['ink']];
        }
        foreach ($edges as $label => [$foreground, $background]) {
            if (self::contrast($foreground, $background) < 3.0) {
                $problems[] = $label.' is '.round(self::contrast($foreground, $background), 2).':1, below 3:1';
            }
        }

        return $problems;
    }

    /** The mail lockup's file (`kit.brand.mail_lockup`): a path in `public/`, or an absolute file path. Null when unset, missing or not a PNG. */
    public static function mailLockupFile(): ?string
    {
        $lockup = self::get('mail_lockup');
        if (! is_string($lockup) || trim($lockup) === '') {
            return null;
        }
        $path = str_starts_with($lockup, '/') && is_file(public_path(ltrim($lockup, '/'))) ? public_path(ltrim($lockup, '/')) : $lockup;

        return is_file($path) && (string) file_get_contents($path, length: 8) === "\x89PNG\r\n\x1a\n" ? $path : null;
    }

    /**
     * The mail header's lockup: the file, sent inline (a CID attachment), at 220px wide with the height kept to the image's aspect ratio. A 2x or wider source stays sharp on
     * a high-density screen. Null with no usable lockup, and the header shows the product's name instead.
     *
     * @return array{file: string, width: int, height: int}|null
     */
    public static function mailLockup(): ?array
    {
        $file = self::mailLockupFile();
        $file = $file === null ? null : (self::plateMailLockup($file) ?? $file);
        $size = $file === null ? false : @getimagesize($file);
        if ($file === null || $size === false || $size[0] < 1 || $size[1] < 1) {
            return null;
        }
        $width = min(220, (int) $size[0]);

        return ['file' => $file, 'width' => $width, 'height' => max(1, (int) round($width * $size[1] / $size[0]))];
    }

    /**
     * The lockup on its own light plate, baked into the PNG: a white rounded rectangle with a margin of a quarter of the lockup's height. A lockup drawn for a light
     * background is dark ink on transparency, and a dark-mode client paints the header dark under it. Apple Mail and Outlook could swap in a second image
     * (`prefers-color-scheme`, `[data-ogsc]`), but the Gmail apps honour neither: they recolour the message's backgrounds and text and never an image's pixels. A plate
     * inside the image is the one thing every client shows as drawn, so the ink reads on a light page, a dark page and a recoloured one. Written once per source
     * (keyed by its content) next to Laravel's cache, or the system temp directory. Null without GD or for a PNG GD can't read, and the lockup goes as it is.
     */
    public static function plateMailLockup(string $file): ?string
    {
        $hash = @sha1_file($file);
        if (! function_exists('imagecreatefrompng') || $hash === false) {
            return null;
        }
        try {
            $cache = storage_path('framework/cache');
        } catch (\Throwable) {
            $cache = '';
        }
        $cache = is_dir($cache) && is_writable($cache) ? $cache : sys_get_temp_dir();
        $plated = $cache.'/kit-mail-lockup-'.$hash.'.png';
        if (is_file($plated)) {
            return $plated;
        }
        $source = @imagecreatefrompng($file);
        if ($source === false) {
            return null;
        }
        [$width, $height] = [imagesx($source), imagesy($source)];
        $margin = max(4, (int) round($height / 4));
        [$plateWidth, $plateHeight] = [$width + 2 * $margin, $height + 2 * $margin];
        // About 6px at the 220px it shows at.
        $radius = max(2, min((int) round($plateWidth * 6 / 220), intdiv($plateHeight, 2)));
        $plate = imagecreatetruecolor($plateWidth, $plateHeight);
        imagealphablending($plate, false);
        imagesavealpha($plate, true);
        imagefill($plate, 0, 0, imagecolorallocatealpha($plate, 255, 255, 255, 127));
        $white = imagecolorallocatealpha($plate, 255, 255, 255, 0);
        imagefilledrectangle($plate, $radius, 0, $plateWidth - 1 - $radius, $plateHeight - 1, $white);
        imagefilledrectangle($plate, 0, $radius, $plateWidth - 1, $plateHeight - 1 - $radius, $white);
        foreach ([[$radius, $radius], [$plateWidth - 1 - $radius, $radius], [$radius, $plateHeight - 1 - $radius], [$plateWidth - 1 - $radius, $plateHeight - 1 - $radius]] as [$x, $y]) {
            imagefilledellipse($plate, $x, $y, 2 * $radius + 1, 2 * $radius + 1, $white);
        }
        imagealphablending($plate, true);
        imagecopy($plate, $source, $margin, $margin, 0, 0, $width, $height);
        $temporary = $plated.'.'.bin2hex(random_bytes(4));
        $written = @imagepng($plate, $temporary) && @rename($temporary, $plated);
        @unlink($temporary);

        return $written ? $plated : null;
    }

    /** The `success` and `error` mail buttons' light fill: Tailwind's green-700 and red-700, each holding 4.5:1 under a white label. */
    public const MAIL_STATUS_BUTTONS = ['success' => '#15803d', 'error' => '#b91c1c'];

    /** The dark mail card (`.inner-body` under `prefers-color-scheme: dark` in the mail layout): the dark button holds 3:1 against it. */
    public const MAIL_CARD_DARK = '#18181b';

    /**
     * The mail button's fill and label, in light and dark. The fill is `kit.brand.mail.button`, else the brand's light button: `ink`
     * when the `button` role is ink (`style` mono), else the accent (BrandAssets::configuredAccent(), so an empty accent takes the theme's). The dark fill is
     * `kit.brand.mail.button_dark`, else the dark accent when one is set, else the light fill. A colour that isn't a #rrggbb is
     * ignored, never printed. The label is white or near-black, whichever holds 4.5:1 on the fill (white when both do), else the higher of the two.
     * A `success` or `error` button is green or red (MAIL_STATUS_BUTTONS) whatever the brand, in both schemes, its dark fill lifted and its label chosen the same way.
     *
     * @param  array<string, mixed>  $brand  `mail.brand`
     * @return array{background: string, foreground: string, background_dark: string, foreground_dark: string}
     */
    public static function mailButton(array $brand, string $color = 'primary'): array
    {
        $valid = fn (mixed $value): ?string => is_string($value) && preg_match('/\A#[0-9a-fA-F]{6}\z/', trim($value)) === 1 ? strtolower(trim($value)) : null;
        $light = self::MAIL_STATUS_BUTTONS[$color] ?? $valid($brand['button'] ?? null) ?? $valid($brand['accent'] ?? null) ?? self::NEUTRAL_ACCENT;
        $dark = isset(self::MAIL_STATUS_BUTTONS[$color]) ? $light : ($valid($brand['button_dark'] ?? null) ?? $light);
        // A dark fill under 3:1 on the dark card vanishes there (a near-black button on a near-black card), set or derived: it is lightened until it holds 3:1.
        $dark = self::mailButtonForDarkCard($dark);

        return ['background' => $light, 'foreground' => self::labelOn($light), 'background_dark' => $dark, 'foreground_dark' => self::labelOn($dark)];
    }

    /** The colour mixed toward white in small steps until it holds 3:1 (WCAG non-text contrast) against the dark mail card; unchanged when it already does. */
    public static function mailButtonForDarkCard(string $fill): string
    {
        $rgb = array_map('hexdec', str_split(ltrim($fill, '#'), 2));
        for ($step = 0; $step <= 20; $step++) {
            $mixed = sprintf('#%02x%02x%02x', ...array_map(fn (int $c): int => (int) round($c + (255 - $c) * $step / 20), $rgb));
            if (self::contrast($mixed, self::MAIL_CARD_DARK) >= 3.0) {
                return $mixed;
            }
        }

        return '#ffffff';
    }

    /** White or near-black text on a fill: whichever holds 4.5:1 (white when both do), else whichever contrasts more. */
    public static function labelOn(string $fill): string
    {
        [$white, $black] = [self::contrast('#ffffff', $fill), self::contrast('#09090b', $fill)];
        if ($white >= 4.5) {
            return '#ffffff';
        }

        return $black >= 4.5 || $black > $white ? '#09090b' : '#ffffff';
    }

    /** The mail button's light fill before mailButton() reads it: `kit.brand.mail.button`, else ink for an ink button role, else the configured accent. */
    private static function mailButtonColour(array $tokens): string
    {
        $mail = self::get('mail');
        $set = is_array($mail) && is_string($mail['button'] ?? null) && preg_match('/\A#[0-9a-fA-F]{6}\z/', trim($mail['button'])) === 1 ? strtolower(trim($mail['button'])) : null;
        if ($set !== null) {
            return $set;
        }
        if ($tokens['button'] === 'ink') {
            return $tokens['ink'];
        }
        try {
            return BrandAssets::configuredAccent();
        } catch (\Throwable) {
            return self::accent();
        }
    }

    /** How the mail header prints a name that links nowhere: `heading` (`kit.brand.mail.header_name`) as large and bold as a linked one, else null (body text). */
    private static function mailHeaderName(): ?string
    {
        $mail = self::get('mail');

        return is_array($mail) && ($mail['header_name'] ?? null) === 'heading' ? 'heading' : null;
    }

    /** The mail button's dark fill before mailButton() lifts it to 3:1: `kit.brand.mail.button_dark`, else a set `accent_dark`, else null (the light fill). */
    private static function mailButtonDarkColour(): ?string
    {
        $mail = self::get('mail');
        foreach ([is_array($mail) ? ($mail['button_dark'] ?? null) : null, self::get('accent_dark')] as $value) {
            if (is_string($value) && preg_match('/\A#[0-9a-fA-F]{6}\z/', trim($value)) === 1) {
                return strtolower(trim($value));
            }
        }

        return null;
    }

    /** The local PNG that mail embeds as an inline attachment, or null while `kit:brand` has not made it. */
    public static function markFile(): ?string
    {
        $mark = self::get('mail_mark');
        $file = is_string($mark) && $mark !== '' ? (str_starts_with($mark, '/') && is_file(public_path(ltrim($mark, '/'))) ? public_path(ltrim($mark, '/')) : $mark) : public_path('mail-mark.png');

        return is_file($file) ? $file : null;
    }

    /**
     * The brand keys still at their placeholder, by name only: a deploy check can warn on them, or block in production.
     *
     * @param  bool  $operator  false leaves out the operator's keys (legal name, postal address, support address), which mailProblems() judges instead: an operator's
     *                          saved Platform mail row can supply the address, and reading it needs the database, so `/up` and the branded-mail switch don't ask
     * @return list<string>
     */
    public static function placeholders(bool $operator = true): array
    {
        $left = [];
        foreach (self::PLACEHOLDERS as $key => $values) {
            if (! $operator && in_array($key, self::OPERATOR, true)) {
                continue;
            }
            // A private app has no legal entity, address, Terms or Privacy to fill in.
            if (self::isPrivate() && in_array($key, ['legal_name', 'postal_address', 'terms_url', 'privacy_url', 'privacy_email'], true)) {
                continue;
            }
            // A support URL is the support contact when there is no support address.
            if ($key === 'support_email' && filled(self::get('support_url'))) {
                continue;
            }
            $value = $key === 'name' ? self::name() : self::get($key);
            // An optional part set to null (or blank) in config/brand.php is hidden on purpose, a choice rather than a placeholder; left out, it keeps the kit's placeholder.
            // The operator's keys are optional only in a private app; elsewhere mail is refused without them, so null is no choice (mailProblems() agrees).
            $optional = in_array($key, self::OPTIONAL, true) && ! (in_array($key, self::OPERATOR, true) && ! self::isPrivate());
            if (($value === null || $value === '') && $optional && (BrandConfig::sources()[$key] ?? null) === BrandConfig::SOURCE_CONFIG) {
                continue;
            }
            if ($value === null || $value === '' || in_array($value, $values, true)) {
                $left[] = 'brand.'.$key;
            }
        }

        return $left;
    }

    private static function credit(string $who): string
    {
        $for = (string) self::get('credit_for');

        // Nobody to credit: no "Built by" with nothing after it.
        if (trim($who) === '') {
            return '';
        }

        return trim(self::get('credit_verb').' by '.$who).($for === '' ? '' : ', for '.$for);
    }
}
