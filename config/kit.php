<?php

use Tey\Kit\BrandConfig;

// tey/kit's defaults. Publish them with `php artisan vendor:publish --tag=kit-config`;
// the published config/kit.php is the app's own file, and kit updates never touch it.
return [
    // The adopted features, the only source of which are on (since 0.18), such as ['core', 'workspaces', 'access']. Null or empty registers none
    // and logs an error. kit:detach on 0.17.8 writes the app's list here.
    'features' => null,

    // The ISO 4217 currency for kit money inputs and amounts (InputNumber kind="money", Amount) that don't pass one, such as 'CAD'. Null: no symbol, never a guess.
    'currency' => env('KIT_CURRENCY'),

    // The clock times of day show in, under a person's own choice (Account › Profile) and the workspace's (Registry::workspaceClockUsing): 12h, 24h, or
    // auto, the locale's own (en-US 3:30 PM, en-GB 15:30). Read by core's Clock and shared to pages as `kitClock` (docs/date-time.md).
    'clock' => ['default' => env('KIT_CLOCK', 'auto')],

    // The font set <x-kit::fonts /> loads: instrument, instrument-inter, inter-serif or hanken.
    'fonts' => env('KIT_FONTS', 'instrument'),
    // Where the font set's faces come from: cdn (fonts.bunny.net) or self (the kit's files, published with vendor:publish --tag=kit-fonts and served from
    // the app's own origin: offline, and no third-party request).
    'fonts_source' => env('KIT_FONTS_SOURCE', 'cdn'),

    // Whether the brand reaches mail (sender name, reply-to, branded views). True: always, and /up fails in production while brand placeholders are unresolved.
    // False: never. Null (default): on with session-ui only once the brand is filled in (no placeholders), and /up never fails on placeholders. Neither asks for
    // the operator's legal name, postal address or support contact: in production kit mail is refused without them, and kit:preflight names them.
    'brand_mail' => null,

    // What /up checks (docs/deploy.md). It always checks the key and, in production, debug off and brand placeholders, with no query. `deep` true adds the
    // database checks (the kit's tables present and readable, and with RLS on the runtime role's grants), remembered for 30 seconds. False (the default)
    // leaves the database asleep on every probe; kit:preflight runs those checks either way.
    'health' => ['deep' => (bool) env('KIT_HEALTH_DEEP', false)],

    // The brand: one place for the platform's identity. Its values belong in the app's own config/brand.php (same keys), which wins over the defaults below. KIT_BRAND_* env values are not read (removed in 0.17). The shell's mark is the
    // product's logomark beside its name (never a workspace's); `php artisan kit:brand` makes the favicons, touch icon, mail mark
    // and social image from `logomark` and `accent`; mail and the footers read the rest. Values left at these placeholders are
    // listed by `Tey\Kit\Brand::placeholders()`, which a production preflight can refuse.
    // The product's name is APP_NAME (`app.name`).

    // PostgreSQL row-level security as a second tenant lock under the app's workspace scoping (docs/rls.md). Off by default. On any driver other than
    // pgsql it is a no-op and the database enforces nothing. `connection`: the runtime connection (null: the default), which must log in as a NOBYPASSRLS
    // role that owns no table (`php artisan kit:rls:role`). `admin_connection`: the owner/migrator, for migrations and operators. `except`: tables with a
    // workspace_id column left unprotected on purpose: Concierge's membership and support-session tables are read before a workspace is chosen, and the permission tables
    // (team column workspace_id) hold global roles, so they are listed. Every other kit table with a workspace_id is the app's call (docs/rls.md).
    'tenancy' => [
        'rls' => [
            'enabled' => filter_var(env('KIT_RLS', false), FILTER_VALIDATE_BOOL),
            'connection' => env('KIT_RLS_CONNECTION'),
            'admin_connection' => env('KIT_RLS_ADMIN_CONNECTION', 'pgsql_admin'),
            'except' => ['workspace_memberships', 'membership_scopes', 'mcp_connection_workspaces', 'workspace_ownerships', 'member_invitations', 'owner_invitations', 'support_grants', 'support_sessions', 'roles', 'model_has_roles', 'model_has_permissions', 'early_access_requests'],
        ],
    ],

    'brand' => [
        'identity' => null,
        'logomark' => '/logomark.svg',
        // The square mark kit:brand draws the favicons, touch icon and mail mark from (a path in `public/`, or an absolute path), for when `logomark` is cropped
        // tight or wide for the lockup. Unset, kit:brand uses `logomark`. Either way a mark that isn't square is padded to a centred square, never stretched.
        'icon' => null,
        // Output files the app made by hand (names in `public/`, from favicon.svg, favicon.ico, apple-touch-icon.png, mail-mark.png, og-image.png): kit:brand
        // skips each one and says so, and never overwrites it. Empty by default: kit:brand writes every file.
        'own' => [],
        // How kit:brand colours the mark. `mono` (default): one colour, white on the accent tile for the favicons and touch icon and on the social image, the accent
        // for the mail mark. `full`: the mark keeps its own fills and strokes in all four (only `currentColor` still takes that colour), for a multi-colour mark.
        // `icon_padding`: the space around the mark on the favicon and touch-icon tile, on each side, as a fraction of the tile (0 up to 0.5); null is today's 14/64.
        // `icon_background`: the tile's colour, a #rgb or #rrggbb; null is the accent; `none` leaves the favicons transparent (the touch icon, which iOS shows on black
        // when transparent, keeps the accent).
        'icon_colours' => 'mono',
        'icon_padding' => null,
        'icon_background' => null,
        // The logomark for dark mode (a path in `public/`, shown instead of `logomark` under `.dark`), and the lockup: with `lockup` on, the header and guest pages show the mark
        // with the `wordmark` image (and its `wordmark_dark`) or, with none, the product's name, instead of the mark alone. All null or off by default.
        'logomark_dark' => null,
        // The logomark for the signed-in bar (a path in `public/`): a mark drawn for the bar's colour, shown there unfiltered in both modes. Unset, the bar paints
        // `logomark` (or `logomark_dark`) to its mark colour with brightness/invert filters, as before.
        'logomark_bar' => null,
        'wordmark' => null,
        'wordmark_dark' => null,
        // `lockup` also takes a path (in `public/`, or a URL) to a full lockup image: shown as it is, named for the product, in place of the mark and the wordmark.
        'lockup' => false,
        // Where the lockup shows: `guest` (guest and focus pages only; the signed-in bar keeps the mark, so the workspace switcher always has room) or
        // `everywhere` (the signed-in bar too, capped in width so the switcher still shrinks).
        'lockup_scope' => 'guest',
        // The mail header's image: a PNG of the full lockup (the mark with the wordmark) for a light background, as a path in `public/` or an absolute file path. It is embedded
        // in every kit mail (an inline CID attachment, never a remote image), centred above the message at 220px wide, so give it 2x that or more. Null, or a missing or
        // non-PNG file, shows the default header instead: the mark (kit:brand's mail-mark.png) with the product's name beside it as live text, so the name shows when
        // a client blocks images. SVG is not used: mail clients do not show it reliably.
        'mail_lockup' => null,
        // The mail button's fill, each a #rrggbb: `button` in light mode and `button_dark` under prefers-color-scheme: dark. Null (or not a #rrggbb): the brand's own light button
        // (`ink` when the button role is ink, else the accent, the theme's when the accent is empty), and in dark mode the dark accent when set, else the light fill.
        // The dark fill is lightened until it holds 3:1 on the dark mail card, and each label is white or near-black, whichever holds 4.5:1.
        // `header_name`: 'heading' (the default) sets the header's name, when it shows instead of a lockup and links nowhere, as large and bold as a linked one. Null keeps it body text.
        'mail' => [
            'button' => null,
            'button_dark' => null,
            'header_name' => 'heading',
        ],
        // The default is a neutral zinc with no hue, so an unbranded build is plainly unbranded; the brand's accent overrides it. Set null, kit:brand draws in the
        // accent the theme resolves to (the light --primary in resources/css/app.css or its imports), and refuses when there is none.
        'accent' => '#52525b',
        // The accent's companions, each a #rrggbb: the text on the accent, the accent as links on white and focus where the accent misses 3:1 (it must pass 4.5:1 there),
        // the accent as fills in dark mode and the text on it. `style`: `fill` (the accent fills primary buttons) or `mono` (the header and primary
        // buttons are `ink`, and the accent is only a highlight: the active marker and focus).
        'accent_foreground' => '#ffffff',
        'accent_strong' => null,
        'accent_dark' => null,
        'accent_dark_foreground' => '#09090b',
        'style' => 'fill',
        'ink' => '#09090b',
        // The roles `style` picks, each settable alone (null follows `style`): `button` (`accent` or `ink`: the primary button in light mode), `button_dark` (`accent` or `theme`: the
        // accent or the theme's own in dark mode), `header` (`theme` or `ink`: ink forces the dark header), `marker` (`strong` or `accent`: the colour of the active nav marker). So ink
        // buttons in light mode and accent buttons in dark mode, on the theme's own header, is `button=ink`, `button_dark=accent`, `header=theme`.
        'button' => null,
        'button_dark' => null,
        'header' => null,
        'marker' => null,
        // A thin line under the header: `accent` (the accent, and `accent_dark` in dark mode) or a #rrggbb. Null for none.
        'header_rule' => null,
        // The ink header's current-page marker as a #rrggbb, set alone (the bar's focus ring stays the bar accent). Null: the first of accent, accent_dark and
        // accent_strong with 3:1 on the ink. Checked at 3:1 on the ink either way.
        'bar_marker' => null,
        // Surfaces, each a #rrggbb, null leaves the theme's neutral (page `background`, `card`, `border`, `muted`, and `input` for a control's edge, 3:1 against the card; the `_dark` twin for dark mode). `link` and `link_dark` set `--brand-link`,
        // which the kit's `text-link` reads (kit.css's `--color-link`); null leaves links in the foreground. `contrastProblems()` reads the accent and the links against these.
        'background' => null,
        'card' => null,
        'border' => null,
        'muted' => null,
        'input' => null,
        'background_dark' => null,
        'card_dark' => null,
        'border_dark' => null,
        'muted_dark' => null,
        'input_dark' => null,
        // The washes and the outline tier, each a #rrggbb with a `_dark` twin: `accent_surface` (--accent: hover and active items), `secondary` (--secondary)
        // and `outline` (--kit-outline: ButtonGroup's ring and the outline buttons), which follows `border` when unset. Null prints nothing.
        'accent_surface' => null,
        'secondary' => null,
        'outline' => null,
        'accent_surface_dark' => null,
        'secondary_dark' => null,
        'outline_dark' => null,
        'link' => null,
        'link_dark' => null,
        // Named variants to compare side by side: a JSON object of name => the keys above (any colour or role key above). Only in a local environment, `?brand=<name>` previews one for the session (`?brand=` clears it);
        // elsewhere the switch does nothing and these are never read. A brand's own values belong in its own environment, not in the template.
        'presets' => [],
        'hello_email' => 'hello@example.com',
        // The support contact, which the mail footer leads with as its own visible text: `support_email` (also the Reply-To of system mail), else `support_url`.
        'support_email' => null,
        'support_url' => null,
        // The other address roles: updates@ is the From of system mail, hello@ general contact, privacy@ data requests (omitted in a private app).
        'privacy_email' => 'privacy@example.com',
        'mail_from_address' => 'updates@example.com',
        // The operator: the legal entity that sends the platform's mail and its postal address. The kit ships none. In production, outside private mode, a kit mail
        // with no legal name, postal address or support contact is refused at send time, and `/up` and `kit:preflight` report it (CASL, CAN-SPAM).
        'legal_name' => null,
        'postal_address' => null,
        // The mail footer's credit, before the postal address: null prints `{name}, by {legal_name}`. Set, it must contain the legal name.
        'mail_credit' => null,
        // The web footer's credit: `{credit_verb} by {credit_org}`, then `, for {credit_for}` when set. Null credit_org prints no credit.
        'credit_verb' => 'Built',
        'credit_org' => null,
        // The web footer's identity line starts `© {year}` ("© 2026 Product · Built by Example Company"); false leaves the © and year out. The mail header never has it.
        'copyright' => true,
        'credit_for' => null,
        // A private app (an internal tool, a client's own workspace) has no public legal entity to name: with this on, the legal name, postal address, Terms and
        // Privacy are left out of both footers, `Brand::placeholders()` does not ask for them, and mail needs none of them. Anything left empty is omitted either way. Outside private mode,
        // null in config/brand.php hides one part on purpose, and is no placeholder: terms_url, privacy_url, privacy_email, hello_email. legal_name, postal_address and
        // the support contact (support_email, else support_url) can't be hidden: null or left out, each is a placeholder, and in production kit mail is refused
        // without it (only mail the reader asked for, such as a password reset, still goes). Any example value below is a placeholder too.
        'private' => false,
        'terms_url' => '/terms',
        'privacy_url' => '/privacy',
        'manage_url' => '/me',
        // A TrueType font for the social image's product name; null searches the usual system locations. Web only: mail always uses the system sans stack.
        'font' => null,
    ],
    // Which brand keys still have a KIT_BRAND_* variable set, read as this file loads so `config:cache` keeps the answer. Since 0.17 env brand values are
    // ignored: the boot logs a warning naming each one, so a leftover in .env, CI or a deploy is found. `php artisan kit:brand:migrate`
    // moves them into config/brand.php. See Tey\Kit\BrandConfig.
    'brand_env' => BrandConfig::fromEnv(),

    // Outside production, a quiet sign of where you are: `[Label] ` before the document title and a 2px edge across the top of the shell, per environment name (`label`, up to
    // 20 letters, digits, spaces or hyphens; `colour`, a #rrggbb that is 3:1 or better on the light and the dark shell). Never shown in production, whatever is set here; an entry that
    // fails either rule is not shown. `[]` turns it off everywhere. No product name belongs in a label.
    'environment_indicator' => ['staging' => ['label' => 'Staging', 'colour' => '#b45309']],

    // Where the shell's Toaster sits, per app: auto (top-center), top-center, top-right, bottom-right or bottom-center. A top position sits just under the shell's
    // top bar and any registered sticky top bar; a bottom one above the sticky bottom bars and the safe-area inset. Below `sm` each centres on its edge
    // (docs/toasts.md). Controllers decide whether to toast (Tey\Kit\Features\Core\Toast); pages never do.
    'toasts' => [
        'position' => env('KIT_TOASTS_POSITION', 'auto'),
        // Milliseconds per type; null stays until dismissed. A toast with an action stays at least 8000 (docs/toasts.md).
        'durations' => ['success' => 4000, 'info' => 4000, 'warning' => null, 'error' => null],
        // 'inertiaui' (the default: inertiaui/notifications delivers and renders; the kit's calls stay as they are) or 'kit' (the kit's own Toaster), docs/toasts.md.
        'driver' => env('KIT_TOASTS_DRIVER', 'inertiaui'),
    ],

    // The shell's notification centre (docs/notification-centre.md): a bell in the top bar with the signed-in person's notifications from inertiaui/notifications'
    // `inbox` channel. Off by default; an app turns it on, publishes and runs the package's migrations, and hands the package's NotificationCenter to the shell
    // in app.ts. On, the kit registers the package's routes and scopes the inbox to the current workspace. Off, it registers and shares nothing.
    'notification_centre' => [
        'enabled' => (bool) env('KIT_NOTIFICATION_CENTRE', false),
        // Real-time updates (docs/notification-centre.md#real-time-updates). `broadcast`: each inbox notification, and each change made in another session,
        // reaches the bell over Laravel Echo on the person's private channel, which the kit authorizes for that person only. Needs a broadcast connection
        // (Reverb) and the app's Echo handed to bridgeNotificationCentre. `poll`: seconds between count refreshes, for an app without broadcasting; null is off.
        'broadcast' => (bool) env('KIT_NOTIFICATION_CENTRE_BROADCAST', false),
        'poll' => env('KIT_NOTIFICATION_CENTRE_POLL'),
        // A full-page list at /me/notifications, linked from the panel's "View all notifications" (docs/notification-centre.md#the-notifications-page).
        'page' => (bool) env('KIT_NOTIFICATION_CENTRE_PAGE', false),
        // With the centre on: a Notifications section in each person's account settings (/me/notifications/preferences, linked from the notifications page) with inertiaui/notifications' own preferences,
        // per category and channel, and each category's digest frequency. The app declares its categories in the package's `preferences.categories`.
        'preferences' => (bool) env('KIT_NOTIFICATION_PREFERENCES', false),
        // With preferences: how often the kit schedules the package's inertia-notifications:send-digests, 'hourly' or 'daily'. null (the default) schedules
        // nothing, so held digests wait until the app schedules the command itself; anything faster than hourly refuses to boot.
        'digests' => env('KIT_NOTIFICATION_DIGESTS'),
        // With the centre on: web push, turned on per device in that section. Stays off (no endpoints, no control) until VAPID_PUBLIC_KEY, VAPID_PRIVATE_KEY
        // and VAPID_SUBJECT form a valid pair (php artisan inertia-notifications:vapid writes them).
        'push' => (bool) env('KIT_NOTIFICATION_PUSH', false),
    ],

    // Where the bar shows the workspace's Settings link: 'primary' (among the pages), 'menu' (the account menu) or false (nowhere, for an app that places
    // Settings itself, such as a module tab). Only the link moves; the settings pages, the landing and the switcher's "Workspace settings" stay.
    'shell' => ['settings_link' => 'primary'],

    // The workspace settings landing as a home (docs/settings-section.md › Settings home): `home` true draws it in the settings sidebar, led by itself, with
    // a search over the sections (the header palette finds the same ones), the sections recently opened on this device and `shortcuts`, a list of section
    // keys in the order offered. `title` names the landing, its crumb and its sidebar item. Off, the landing is the card grid.
    'settings' => ['home' => false, 'title' => 'Settings', 'shortcuts' => []],

    // Workspace mail identity (Settings › Email). `shared_domain`: a sending domain for every workspace (e.g. mail.example.com). Set, a workspace without
    // a verified domain of its own sends from `<slug>@<shared_domain>` in place of mail.from, keeping that address after a slug change; null keeps mail.from.
    // kit:mail-domains:recheck reads it at the provider and mail falls back to mail.from while it is not verified. `shared_domain_id`: its id at the
    // provider when it is already there; without one the first re-check adds it there and prints the DNS records to publish. `recheck`: how often the
    // kit schedules kit:mail-domains:recheck (custom domains waiting for DNS, and the shared domain), 'hourly' or 'daily'. null (the default) is off:
    // saving a domain and Check now still check at once, and Setup says it is off. Anything faster than hourly refuses to boot.
    'mail_identity' => [
        'recheck' => env('KIT_MAIL_RECHECK'),
        'shared_domain' => env('KIT_MAIL_SHARED_DOMAIN'),
        'shared_domain_id' => env('KIT_MAIL_SHARED_DOMAIN_ID'),
    ],

    // "Stop these emails" (docs/mail.md). `stop_scope`: only for a host without the workspaces feature (ignored when it is on), such as a single company
    // that sends from several From addresses its operator may change. Set (a word of up to 58 characters), its mail is one sender: a stop holds whatever
    // the From address, and so do the stops recorded per From address before it. Unsetting or renaming it drops no stop. Null (the default): each From
    // address is its own sender.
    'mail' => [
        'stop_scope' => env('KIT_MAIL_STOP_SCOPE'),
    ],

    // The kit's dashboard widgets to keep: you, activity, people and setup (docs/dashboard.md). An app registers its own with Registry::widget().
    // `aside` sizes the aside column from md: narrow (8 and 4 of 12, the default) or wide (7 and 5). `label` is what the dashboard is called: its
    // navigation link, its breadcrumb and document title, and the eyebrow over its greeting ("Dashboard" by default; "Home", "Overview").
    'dashboard' => ['widgets' => ['you', 'activity', 'people', 'setup'], 'aside' => env('KIT_DASHBOARD_ASIDE', 'narrow'), 'label' => 'Dashboard'],

    // Global search (docs/search.md), on once `workspace.search` is a capability that is on. `per_minute` is each person's searches a minute, across the
    // page, the header palette and the MCP tool; `people` keeps the kit's own provider (the workspace's members). An app adds providers with Registry::searchProvider().
    'search' => ['per_minute' => 30, 'people' => true],

    // Security mail (docs/mail.md): the account owner is mailed when their password, email address (to the old one), two-factor setup, recovery
    // codes or passkeys change. Off turns all of it off; it is never optional per person.
    'security_mail' => env('KIT_SECURITY_MAIL', true),

    // Signed-in devices on /me/security, on every session driver (one `signed_in_devices` row per signed-in session). Each signed-in request reads one
    // revocation marker from the cache store `store` (null: the default store; name one every server shares that isn't the database store, such as redis), so a device signed out
    // elsewhere is cut off on its next request. `touch_minutes` is how often a device's last-seen time is written, and how soon a device is signed out
    // when the cache store can't be reached. `country_header` null stores no country; CF-IPCountry (only behind Cloudflare, whose proxy sets it) stores its code.
    'devices' => ['touch_minutes' => 5, 'country_header' => null, 'store' => null],

    // Two-factor authentication for everyone who signs in (session-ui's RequireTwoFactor). On, a signed-in person without a confirmed authenticator is sent to
    // Security (/me/security) from every page until they confirm one; Security's two-factor and recovery-code actions, signing out, switching account,
    // password confirmation and Fortify's own two-factor and email routes still pass. Needs Fortify's twoFactorAuthentication feature and its trait on the user.
    // A KIT_TWO_FACTOR_REQUIRED that isn't a boolean reads as null, which stops every request rather than turning it off.
    'two_factor' => ['required' => filter_var(env('KIT_TWO_FACTOR_REQUIRED', false), FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE)],

    // Concierge grants (roles) whose holders the people lists leave out, such as a support role: People, the People widget and people search (docs/dashboard.md).
    'people' => ['hide_grants' => []],

    // The notes feature (docs/notes.md): the colours (the first is the default), the composer's placeholder, and what may be attached. Attachments
    // go on a private disk and are served only to someone who may read the note.
    'notes' => [
        'colours' => [['key' => 'yellow', 'label' => 'Yellow'], ['key' => 'pink', 'label' => 'Pink'], ['key' => 'blue', 'label' => 'Blue'], ['key' => 'green', 'label' => 'Green']],
        'placeholder' => 'Write a note…',
        'media' => ['disk' => env('KIT_NOTES_DISK', 'local'), 'accept' => ['image/png', 'image/jpeg', 'application/pdf'], 'max_files' => 5, 'max_kb' => (int) env('KIT_NOTES_MAX_KB', 10240)],
    ],

    // The early-access feature (docs/early-access.md): a public form any page places (EarlyAccessForm), kept in early_access_requests, told to every operator
    // and answered with a thank-you. Name and email are always asked. `fields`: the app's own questions, each ['key', 'label', 'type' (text, textarea,
    // select with 'options', phone), 'required' (default false), 'order' (default: listed order), and optional 'max', 'placeholder', 'autocomplete',
    // 'message']. `messages`: the default error per rule. Every request is checked by teylabs.com's shared Turnstile widget (`site_key`) through
    // `verify_url`; the app holds no secret. `updates`: the unticked "send me updates" box and its consent wording. `thanks`: what the page shows once
    // sent. `mail`: the thank-you's wording (:app, :first), its signature and who replies reach (`reply_to`, null: mail.from).
    'early_access' => [
        'fields' => [],
        'messages' => [
            'name.required' => 'Tell us your name.',
            'email.required' => 'Give us an email so we can reach you.',
            'email.email' => 'That doesn\'t look like an email address.',
            'required' => 'This one is needed.',
            'phone' => 'That doesn\'t look like a phone number.',
            'select' => 'Pick one of the choices.',
            'token' => 'Wait a moment for the security check to finish, then send again.',
            'rate_limited' => 'Too many requests just now. Try again in a minute.',
        ],
        'phone_pattern' => '/^[\d\s().+-]*\d{3}[\d\s().+-]*$/',
        'path' => 'early-access',
        'per_minute' => 5,
        'site_key' => env('KIT_EARLY_ACCESS_SITE_KEY', '0x4AAAAAAE8GJhB4mSxoxMpk'),
        'verify_url' => env('KIT_EARLY_ACCESS_VERIFY_URL', 'https://teylabs.com/api/turnstile/verify'),
        'verify_timeout' => 5,
        // The widget's action, which the verify endpoint checks exactly.
        'turnstile_action' => 'notify-subscribe',
        'updates' => [
            'label' => 'Send me occasional updates about :app by email.',
            'description' => 'We\'ll ask you to confirm by email first, and you can unsubscribe at any time.',
        ],
        'submit' => 'Request early access',
        'thanks' => ['heading' => 'Thanks, you\'re on the list.', 'body' => 'We\'ll be in touch personally to show you around.'],
        // A page to send the guest to after sending (EarlyAccessForm::thanks() gives it the wording and flags); null thanks them in place of the form.
        'thanks_url' => null,
        // Months after the last contact to delete a request from someone who never signed up (kit:early-access:prune, daily). null: kept.
        'retention_months' => env('KIT_EARLY_ACCESS_RETENTION_MONTHS'),
        'reply_to' => env('KIT_EARLY_ACCESS_REPLY_TO'),
        'mail' => [
            'subject' => 'Thanks for asking about :app',
            'preheader' => 'Thanks for asking about :app. I\'ll be in touch with you personally.',
            'greeting' => 'Hi :first,',
            'paragraphs' => [
                'Thanks for requesting early access to :app. I\'m building it for teams like yours, so the busywork stops eating into your evenings.',
                'I\'ll be in touch with you personally to show you around and hear how you run things.',
                'In the meantime, if you hit reply and tell me what slows you down most, I\'ll read it myself.',
            ],
            // The signature's lines: the name (null: mail.from's name) and the company under it (null: none).
            'signature' => ['name' => env('KIT_EARLY_ACCESS_SIGNATURE'), 'company' => null],
        ],
    ],

    // Settings → Setup's queue rows (docs/deploy.md › Queues). `worker_timeout`: the worker's --timeout, compared with the connection's retry_after (or
    // visibility_timeout). `flex`: the queue runs on Laravel Cloud Flex, which stops a job after 85 seconds. `failed_count`: a callable adding Cloud's
    // failed-job store to failed_jobs. `failed_url`: the failed-jobs list the row links to. Every key is read with a default, so this block is optional.
    'setup' => [
        'queue' => [
            'worker_timeout' => (int) env('KIT_QUEUE_WORKER_TIMEOUT', 85),
            'flex' => (bool) env('KIT_QUEUE_FLEX', true),
            'failed_count' => null,
            'failed_url' => env('KIT_QUEUE_FAILED_URL'),
            // tey/standards' queue report drives the timeout, worker and prune rows when it is installed; false keeps the kit's own rules.
            'standards' => true,
        ],
    ],

    // Direct uploads (docs/media.md › Large files: S3 multipart). Off by default. When on, a file over `threshold_bytes` on an S3 disk uploads in parts
    // of about `part_bytes` (at least 5 MiB, the S3 minimum) when the host also gives the client a `complete` route; any other upload is a single PUT.
    // `part_checksums` signs each part's SHA-256; turn it off for a store that rejects per-part checksum headers (R2, MinIO). Either way the server
    // re-hashes the whole object after the parts are joined, before the record is ready. Every key is read with a default, so this block is optional.
    // `signing` (docs/media.md › Signing): `full` (default) signs the PUT's type, length, Cache-Control and SHA-256 under a content-addressed key, and
    // dedupes. `content_type`, for a bucket or client that rejects the extra signed headers, signs only Content-Type under a random key, never dedupes,
    // and re-hashes every object on confirm. It applies to the single PUT; multipart parts follow `part_checksums` alone.
    'media' => [
        'signing' => env('KIT_UPLOADS_SIGNING', 'full'),
        'multipart' => [
            'enabled' => (bool) env('KIT_UPLOADS_MULTIPART', false),
            'threshold_bytes' => 100 * 1024 * 1024,
            'part_bytes' => 16 * 1024 * 1024,
            'part_checksums' => true,
        ],
    ],

    // Laravel's image API (docs/images.md). With ext-imagick, the kit registers the `kit-imagick` driver and makes it `images.default` while that is
    // still the framework's `gd`; set `default` false (env KIT_IMAGE_DEFAULT) to keep gd. `memory_limit`: Imagick pixel-cache bytes per image (null
    // for Imagick's own). `strip_metadata`: drop EXIF and profiles from the output. `progressive`: JPEG interlace (null keeps the source's).
    // `crop_to_ratio`: honour the CropToRatio transformation. Every key is read with a default, so this block is optional.
    'images' => [
        'default' => (bool) env('KIT_IMAGE_DEFAULT', true),
        'memory_limit' => 256 * 1024 * 1024,
        'strip_metadata' => true,
        'progressive' => null,
        'crop_to_ratio' => true,
    ],

    // The touched_at pattern (docs/touched-at.md): `console` false turns touching off in artisan commands and queue workers (imports, backfills),
    // where Touch::without(fn) is the per-block switch.
    'touch' => ['console' => true],

    // The models the kit reads and writes. `user`: the host's user model; null uses the `users` auth provider's model. `workspace`: null follows
    // concierge.models.workspace and multitenancy.tenant_model (set there). The domain models (since 0.19) are the kit's own classes, on the kit_ tables, until
    // the app adopts their feature: `php artisan kit:scaffold <feature> --adopt` writes the app's model (it uses the kit's trait and implements its contract),
    // the migration that renames or creates its table, and these entries. A feature is adopted whole: every model of it, or none.
    'models' => [
        'user' => null,
        'workspace' => null,
        'delivery' => Tey\Kit\Features\Deliver\Models\DeliveryRecord::class,
        'delivery_recipient' => Tey\Kit\Features\Deliver\Models\DeliveryRecipient::class,
        'delivery_event' => Tey\Kit\Features\Deliver\Models\DeliveryEvent::class,
        'finalization' => Tey\Kit\Features\Finalize\Models\Finalization::class,
        'finalization_confirmation' => Tey\Kit\Features\Finalize\Models\Confirmation::class,
        'note' => Tey\Kit\Features\Notes\Models\Note::class,
        'security_event' => Tey\Kit\Features\SessionUi\Models\SecurityEvent::class,
        'media_upload' => Tey\Kit\Media\Models\MediaUpload::class,
    ],

    // The domain tables the kit reads without a model (since 0.19). Null: the kit's own (`kit_note_intents`, and access's `workspace_entitlements` and
    // `complimentary_grants`). `kit:scaffold notes --adopt` and `kit:scaffold access --adopt` set them to the app's tables.
    'tables' => ['note_intent' => null, 'entitlement' => null, 'complimentary_grant' => null],

    // Workspace capabilities that are switched on.
    'capabilities' => ['workspace.dashboard' => true, 'workspace.settings' => true],

    // What a workspace's plan includes when it has no entitlement row, per capability a feature declared an entitlement for:
    // ['workspace.reports' => ['included' => true, 'limits' => ['seats' => 5]]]. A declared entitlement left out here is not included.
    'entitlements' => [],

    // Per-feature route options: enabled, prefix, middleware, name (a route-name prefix). session-ui also takes route-group switches, each on by default:
    // 'session-ui' => ['invitations' => false] leaves out the kit's invitation link (transitional, for a host with its own flow), and likewise `welcome`,
    // `passkey-offer` and `demo-login`. Without workspace-ui, 'session-ui' => ['account' => true] turns on the account home (/me, Profile, Password, with Security
    // under Account); it is off by default; with workspace-ui, which always serves those pages, or under a session-ui prefix, it stops the boot. An unknown key under session-ui stops the boot.
    // 'session-ui' => ['check_path' => '/auth/session'] moves the session check a kit form asks after a 419 (default /session, never under the prefix; an
    // absolute path of plain segments that no host route holds, else it stops the boot; a host catch-all that answers it first is logged). The deprecated /kit/session answers beside it until the next release.
    'routes' => [],

    // The kit's old addresses, kept as redirects for links made before they moved: /workspaces (to /me/workspaces), /workspaces/{id or slug}/... (to /@{slug}/...),
    // /tenant-invitations/accept (to /me/invitations), /@{workspace}/dashboard (to /@{workspace}) and /dashboard (to /). Off by default (since 0.162): each is a 404.
    // Read when the routes load, so run `php artisan route:cache` again after changing it.
    'legacy_redirects' => filter_var(env('KIT_LEGACY_REDIRECTS', false), FILTER_VALIDATE_BOOL),

    // The kit's home (workspace-ui): "/" by default. An app with its own public landing page at "/" moves the kit's home elsewhere ("/app"); its breadcrumbs root there.
    // Without workspace-ui (session-ui alone, the sign-in) the kit serves nothing here: it is the app's own page, where sign-in lands (fortify.home).
    'home' => env('KIT_HOME', '/'),

    // The kit's error page (session-ui's, with or without workspace-ui). `home_url` is its way back for a signed-in viewer ("Go to the home page"), such as "/next".
    // Null: "Return to your workspaces" (/me/workspaces) with workspace-ui, else the app's own home (fortify.home, which is kit.home by default).
    // `guest_home_url` is a signed-out visitor's "Go to the home page": a public page ("/" by default, or when unset), never one that sends them to sign in.
    'errors' => ['home_url' => null, 'guest_home_url' => '/'],

    // What a guest sees at the kit's home: the app's marketing page, as an invokable class (taking the Request) the container builds. Null sends a guest to sign in.
    // Anyone signed in is always redirected (302, no-store) to where `landing` sends them.
    'home_guest' => null,

    // Where a signed-in person lands from the kit's home and from sign-in (workspace-ui; an intended URL still wins). Null: a person with one workspace
    // goes to it (or to the one they last used and may still open), anyone with none or several to the workspace list, /me/workspaces. Or the app decides:
    // an invokable class the container builds, or a callable, given the signed-in user (and the Request) and returning a URL. A class name survives config:cache.
    'landing' => null,

    // The home route's name: "home" by default. An app that already names its own landing page `home` sets another ("app.home"); the kit's breadcrumbs follow it.
    'home_name' => env('KIT_HOME_NAME', 'home'),

    // A route name taking `workspace`, where an accepted invitation lands. Null uses the first navigation link.
    'invitation_redirect' => null,

    // How a person gets a workspace: `invite_only` (default) means only an invitation does, so a person with none sees the no-workspace page without a create action.
    // `adopt`: the host owns its workspaces table, so the kit's migration never creates one, on a fresh database too (it only adds the kit's missing columns).
    // Null adopts only a workspaces table the database already has.
    // move_ability: what MoveToWorkspace requires in BOTH the source and the target workspace (an Access ability).
    // timezone: the zone a new workspace starts on until an owner sets its own (Settings → General, the welcome step). Not app.timezone, which stays UTC for storage.
    // tags: whether `tags`, `taggables` and `flag_dismissals` are the kit's, keyed by workspace_id, and emptied with a workspace. False for an app that keeps its
    // own spatie/laravel-tags tables (its copies of the kit's tag migrations are no-ops): a workspace or account deletion leaves those three tables to the app.
    // On unless set to false explicitly.
    'workspaces' => ['provisioning' => env('KIT_WORKSPACES_PROVISIONING', 'invite_only'), 'adopt' => env('KIT_WORKSPACES_ADOPT'), 'move_ability' => 'members.manage', 'timezone' => env('KIT_WORKSPACES_TIMEZONE', 'UTC'), 'tags' => filter_var(env('KIT_WORKSPACES_TAGS', true), FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE) ?? true],

    // Workspace and account deletion: off by default (the routes 404, the settings sections hidden). Turning one on ALSO requires binding its purge handler for the
    // app's own data, Tey\Kit\Features\Workspaces\Contracts\PurgesWorkspaceData or Tey\Kit\Features\SessionUi\Contracts\PurgesAccountData (one that does nothing,
    // explicitly, if the app has none): it runs first, in the deletion's transaction. On without a handler, the deletion refuses.
    'lifecycle' => [
        'workspace_delete' => filter_var(env('KIT_WORKSPACE_DELETE', false), FILTER_VALIDATE_BOOL),
        'account_delete' => filter_var(env('KIT_ACCOUNT_DELETE', false), FILTER_VALIDATE_BOOL),
        // A workspace whose only member is the person deleting their account: `refuse` (default) refuses the account deletion and points them to People to make
        // someone else its owner, or to delete the workspace (or ask support to close it) first. `delete` deletes it with the account, with workspace_delete on
        // or off, and needs the PurgesWorkspaceData handler bound. Any other value refuses.
        'sole_owner' => env('KIT_SOLE_OWNER', 'refuse'),
        // Both deletions ask for the person's current password. On unless set to false explicitly: any other value keeps it on.
        'confirm_password' => filter_var(env('KIT_DELETE_CONFIRM_PASSWORD', true), FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE) ?? true,
        // What an account deletion does with the user row: `delete` (hard delete) or `anonymise` (a scrubbed "Deleted user" tombstone, for history that
        // points at users). A host's own DeletesAccountRow binding wins over both. The default becomes `anonymise` in 0.8.
        'account_user_row' => env('KIT_ACCOUNT_USER_ROW', 'delete'),
    ],

    // `adopt`: the host owns spatie/laravel-permission's tables, so the kit's permission migration never creates them. Null adopts only tables the database already has.
    'access' => ['adopt' => env('KIT_ACCESS_ADOPT')],

    // The hands-free deploy: the role and permission syncs run when migrations end. They skip under unit tests unless a test turns this on.
    'deploy' => ['sync_in_tests' => false],

    // A public form's bot trap (docs/honeypot.md): a submission sooner than `min_seconds` after the page was built is a bot (Honeypot::caught()); one later
    // than `max_seconds` (a day) is a person asked to send it again.
    'honeypot' => ['min_seconds' => 3, 'max_seconds' => 86400],

    // MCP: the ability every connection must hold, the AI assistants settings page (hidden until the connection rework), the address the "add an assistant" cards use (default: this app's
    // /mcp) and which cards it offers, in order (claude-ai, chatgpt, claude-code, amp, cursor, vscode), and how long, in seconds, a call's result is replayed for a retry with its intent_key.
    // Turnstile (docs/turnstile.md): teylabs.com's shared widget (`site_key`) and verify endpoint. The app holds no secret; each form names its own action.
    'turnstile' => [
        'site_key' => env('KIT_TURNSTILE_SITE_KEY', '0x4AAAAAAE8GJhB4mSxoxMpk'),
        'verify_url' => env('KIT_TURNSTILE_VERIFY_URL', 'https://teylabs.com/api/turnstile/verify'),
        'verify_timeout' => 5,
    ],
    'mcp' => [
        'connection_ability' => 'settings.read',
        // Seeing and revoking other members' connections (the workspace.connections.manage permission: owners and admins); a person may always revoke their own.
        'manage_ability' => 'connections.manage',
        'ui' => filter_var(env('KIT_MCP_UI', false), FILTER_VALIDATE_BOOL),
        // Who runs the OAuth consent: 'kit' (the kit's Authorize page and connection row) or 'host' (an app with its own consent page and grants; Passport's approve as shipped).
        'consent' => env('KIT_MCP_CONSENT', 'kit'),
        'server_url' => env('KIT_MCP_SERVER_URL'),
        'assistants' => ['claude-ai', 'chatgpt', 'claude-code', 'amp', 'cursor', 'vscode'],
        'intent_ttl' => 86400,
        // Queued runs (QueuedCapabilityTool, read back with runs_read): how long a run and its result can be read, and how long the assistant is told to wait between reads.
        'run_ttl' => 86400,
        'run_poll_after' => 5,
        // Turn off one of the kit's MCP tools by name, for an app that serves its own (an app-wide dashboard or search): `['workspace_dashboard' => false, 'workspace_search' => false]`.
        'tools' => [],
        // Mixed-case brand words a CapabilityTool's default title keeps whole, beyond the kit's own (CapabilityTool::TITLE_WORDS): `['Xero', 'ShipStation']`.
        'title_words' => [],
        // The workspace MCP server's name and instructions as assistants see them. Null: the name is app.name, and the instructions name the app and the areas
        // of its enabled tools (docs/mcp-tools.md); kit:preflight advises while the instructions are unset.
        // `page_size`: how many tools, resources or prompts one list answer carries (some assistants never follow nextCursor); clamped to laravel/mcp's maximum (50).
        'server' => ['name' => env('KIT_MCP_SERVER_NAME'), 'instructions' => null, 'page_size' => 50],
        // Dynamic client registration (RFC 7591): assistants such as Claude register themselves as public OAuth clients at POST /oauth/register. Off by default (the route
        // does not exist). Registration is rate limited per IP; a policy class (Tey\Kit\Features\Mcp\Registration\RegistrationPolicy) may refuse a registration.
        'registration' => filter_var(env('KIT_MCP_REGISTRATION', false), FILTER_VALIDATE_BOOL),
        'registration_per_minute' => 10,
        'registration_policy' => null,
        // Private-use redirect schemes a native client may register (`cursor`, `vscode`), exact match; https, and http to a loopback host, are always allowed, and
        // javascript, data, blob and file never are. Empty: only https and loopback http.
        'redirect_schemes' => [],
        // The Blade view for the OAuth 400 page (a request that cannot go back to its app); null keeps the kit's. A closure through OAuthErrorPage::using() wins over both.
        'oauth_error_view' => null,
        // /mcp guards against reconnect storms: requests per minute per token, requests in flight per token and across the app (0 = off), and the Retry-After (seconds) a
        // capped request gets. A slot frees when its request ends, or after hold_seconds if the worker died. Size total below the app's PHP worker count.
        'limits' => ['per_minute' => 120, 'per_token' => 4, 'total' => 0, 'retry_after' => 2, 'hold_seconds' => 30],
        // How long, in seconds, one connection's tools/list answer is reused (0 = never). A call still checks its tool's gate, so a stale list only lists.
        'list_cache_seconds' => 60,
        // The most workspaces one tools/list gates its tools in, for a connection covering several (docs/mcp-workspaces.md).
        'max_workspaces' => 25,
        // Whether agents may connect to a workspace: null allows every one, or a callable or invokable class-string `fn (int $workspaceId): bool` (a plan, a switch).
        // Asked on every consent, approval and /mcp request. Refused, consent and approval answer connection_denied and /mcp answers 403; the connections page still
        // lists and revokes, without the address or the cards.
        'allowed' => null,
        // The connections page: `section` false leaves it out of the settings sections (the app links to it itself); `parent` is its breadcrumb parent's route name and
        // `title` its heading and crumb (null keeps the workspace settings and "Agent Integration"); `cards` false lists only the connections, without the address and the
        // "add an agent" cards, for a page placed under the app's own connect page. `sections` adds the app's own (`['component' => 'Name', 'order' => int,
        // 'props' => null|callable|class-string]`, rendering resources/js/agent-sections/Name.vue), `order` moves the kit's (approve 100, connections 200, add 300,
        // access 400), and `toggle` (`fn (int $workspaceId, bool $allowed): void`) draws the "Let agents connect" switch (docs/mcp-consent.md › The page's sections).
        'page' => ['section' => true, 'parent' => null, 'title' => null, 'cards' => true, 'order' => [], 'sections' => [], 'toggle' => null],
    ],
];
