# Mail

All mail is a Notification composed with `Tey\Kit\Mail\FluentMailMessage`. No Mailables, no `Mail::` facade calls (ad-hoc recipients use `Notification::route('mail', …)`), no mail templates.

```php
public function toMail(object $notifiable): FluentMailMessage
{
    return (new FluentMailMessage)
        ->subject('Your report is ready')
        ->preheader('Open it before Friday')
        ->headline('Report ready')
        ->facts(['Client' => $this->client, 'Due' => $this->due])
        ->button('Open the report', $this->url);
}
```

Text is escaped exactly once: user text such as "Ada's talk" or `<b>` shows as typed, in the HTML part and the text part, and never as an entity like `&#039;`. `markdown()` is the raw escape hatch for author-written strings only, and `html()` the one for markup the app already rendered (below). The composer registers its own view namespace and component path, so no provider is needed. It uses the kit's branded layout when `mail.brand` is applied, Laravel's otherwise. Its paths are appended after the host's `mail.markdown.paths`, also on a renderer that was resolved first (a queue worker, an earlier mail), so a host's published `resources/views/vendor/mail` always wins.

The branded views read `mail.brand`: `identity` (the header), `footer_identity` (the footer's first line, `© {year} {identity}` unless `kit.brand.copyright` is false, as the web footer's), `sender`, `credit`, `legal_name`, `address`, `contact`, `manage_url`, `mark`, `lockup` and the colour tokens `accent`, `accent_foreground`, `accent_strong` and `ink` (from `kit.brand`). A host's own published mail views can read further keys it merges into `mail.brand` after the kit has applied it (for example in a service provider's `boot`).

## Trusted HTML and the fallback line

`html($html, $plain = null, $panel = false)` adds markup the app already rendered or escaped itself, such as a document's rendered wording or a note passed through `e()` and `nl2br()`. The HTML part gets it as written: it is not escaped and not read as markdown, so `*INV-7*` stays two asterisks, and a blank line inside it stays a blank line (a `<pre>` keeps it) without turning the rest into text or code. The text part gets `$plain` verbatim when given, else the markup's words: tags off, entities decoded, a line per `<br>` and list item, and a blank line between blocks. Link targets are dropped with the tags, so pass `$plain` when a URL must reach the text part. `$panel` sets it in a panel. Never pass it text a person typed: every other block escapes, and this one is the exception.

```php
(new FluentMailMessage)
    ->paragraph('They said:')
    ->html('<p>'.nl2br(e($note)).'</p>', $note);
```

Under the mail's action (`action()`, else the first filled `button()`), both parts carry Laravel's "If you're having trouble clicking…" line with the link. `withoutActionFallback()` leaves it out, for a mail whose buttons are each their own one-tap action. `actionText` and `actionUrl` stay set.

## The header: the brand lockup

The branded layout is Laravel's base markdown layout with the brand's lockup (the mark with the wordmark) centred above the message, linked to `app.url`. The button and links keep the brand accent. Set the image with `mail_lockup` in the app's `config/brand.php` (`kit.brand.mail_lockup`; the env `KIT_BRAND_MAIL_LOCKUP` is ignored since 0.17):

```php
// config/brand.php
return [
    'mail_lockup' => '/mail-lockup.png',
];
```

- **A local PNG.** Give a path in `public/` (`/mail-lockup.png`) or an absolute file path. It's embedded in every message as an inline (CID) attachment, never linked as a remote image, so it shows without "load images" and works offline. SVG isn't used: mail clients don't show it reliably.
- **Size.** It's shown 220px wide, with the height kept to the image's aspect ratio (a 1152x208 PNG shows at 220x55 on its plate, below). Use 2x that width or more so it's sharp on a high-density screen. Draw it for a light background.
- **Dark mode.** The lockup is sent on its own white plate, baked into the image, so dark ink reads on a dark header in every client. The Gmail apps ignore `prefers-color-scheme` and recolour the message but never an image's pixels, so a second dark image would not show there. The plate needs GD; without it the lockup is sent as drawn.
- **Alt text** is the product's name (`APP_NAME`).
- **Every transport.** The lockup part carries a fixed Content-ID, `kit-lockup@{app.url's host}`, and the html names it as written (`src="cid:kit-lockup@acme.test"`). Symfony rewrites a `cid:` only when it builds the MIME itself (SMTP); an API transport such as Resend or Postmark sends the html as written with the part's own Content-ID, so the two must already agree, or the client lists the image as an attachment. An app no longer needs a `MessageSending` listener that rewrites the reference.
- **Its filename.** A client that lists the inline part (Gmail on iPhone does, sometimes) shows its filename, so the lockup is named `{brand name} logo.png` and the mark `{brand name} mark.png`, with the extension of the file's actual type. The name is `mail.brand`'s (a tenant's under `as()`), else `app.name`; quotes, slashes, colons and control characters are dropped. The Content-ID and the html's `cid:` are unchanged.
- **With no lockup** (unset, a missing file, or a file that isn't a PNG), the header is the product's name, centred, as in Laravel's default. It's never a broken image.
- **A name that links nowhere.** Tenant mail with no `url` (see `as()`) prints the name unlinked, and Laravel's theme styles only a linked one, so it reads as body text. Set `mail.header_name` to `'heading'` (`kit.brand.mail.header_name`, or `'mail' => ['header_name' => 'heading']` in `as()`, which keeps the configured button colours) to print it as large and bold as a linked name, light and dark, with no published `header.blade.php`. Unset, the header is unchanged. Any other value refuses at boot in local and testing, as a bad colour does.

## The plain-text part

The text part opens with the message. Laravel's text header prints `{name}: {url}` as its first line, which inbox previews show, so the kit's text header prints nothing; the html header is unchanged. A host's own `resources/views/vendor/mail/text/header.blade.php` still wins, and one that only blanked the line can be dropped.

`composer test:mail-lockup` checks both on synthetic mail: that `getHtmlBody()`'s `cid:` equals the inline part's `getContentId()` before any SMTP preparation (what an API transport receives), and that the text part starts with the message. No transport, provider or mail client is part of the check.

## Dark mode and the button

The layout declares `light dark`. Apple Mail and iOS Mail apply its `prefers-color-scheme: dark` rules, and Outlook's dark mode gets the same colours through `[data-ogsc]` and `[data-ogsb]`. Every text colour holds 4.5:1 on its surface in both. The Gmail apps recolour the message on their own, so the parts they can't spoil are fixed in the message itself: the plated lockup, and the button.

The button's fill comes from config, so an app themes it without publishing a view or CSS. In `config/brand.php`, `mail.button` (`kit.brand.mail.button`) is the light fill and `mail.button_dark` the dark one, each a `#rgb` or `#rrggbb`; `null` uses the theme (the default below). Since 0.17 the env `KIT_BRAND_MAIL_BUTTON` and `KIT_BRAND_MAIL_BUTTON_DARK` are ignored:

```php
// config/brand.php
return [
    'mail' => ['button' => '#0e7490', 'button_dark' => null],
];
```

Unset, the light fill is the brand's own button: `ink` when the button role is ink (`style` is `mono` or `button` is `ink` in config/brand.php), else the accent (the theme's `--primary` when the accent is `null` in config/brand.php, as `kit:brand` reads it). Unset, the dark fill is `accent_dark` when set, else the light fill. A value that isn't a colour, or an empty string in config/brand.php, throws at boot in local and testing, naming the key; elsewhere it logs a warning and the default applies, so nothing is printed empty.

In dark mode the fill must show on the dark card (`#18181b`): a dark fill under 3:1 against it, set or derived, is mixed toward white until it holds 3:1, so a near-black button such as `#28231f` stays visible. Each label is white or near-black (`#09090b`), whichever holds 4.5:1 on its fill (white when both do), else whichever contrasts more. The light fill and label are inline on the button, so a client that ignores media queries shows them; the dark ones are in the layout's `prefers-color-scheme: dark` block and Outlook's `[data-ogsb]`/`[data-ogsc]` rules (`Brand::mailButton()`). 

A `success` button is green (`#15803d`) and an `error` button red (`#b91c1c`) whatever the brand, as Laravel's `color="success"` and `color="error"` are: each holds 4.5:1 under a white label, and in dark mode each fill is lifted to 3:1 on the dark card the same way (`Brand::MAIL_STATUS_BUTTONS`). `primary`, the default, keeps the brand's fill.

The label wraps only between words, never inside one, and the button fits a 320px screen. Keep the label a short verb phrase ("Sign in again", "Open the report") and put the account, provider or document name in the body copy, not the button.

`composer test:mail-render` checks this on rendered mail and keeps the snapshots in `browser/mail/` current; the browser suite opens them in light and dark. Real mail clients aren't part of any check.

`kit.brand.lockup` (`lockup` in config/brand.php) is a separate switch: it shows the lockup in the shell's header and guest pages, not in mail.

## Account mail

With session-ui, Fortify's password reset and email address check are the kit's (`Tey\Kit\Features\SessionUi\Notifications\AccountMail`), not Laravel's stock "Hello!" mail. They use the kit's copy and sentence-case buttons ("Reset password", "Verify email address"). They're security mail, which a person can't opt out of, so they have no "Manage notifications" link. The reset link is built on `app.url`, so it's https on an https app even when the request or worker sees http. A host's own `ResetPassword::toMailUsing()`, `VerifyEmail::toMailUsing()` or `ResetPassword::createUrlUsing()` still wins. The email check's link is Laravel's signed URL, unchanged, because rewriting it would break its signature.

Your own security mail can leave out the link too: call `security()` on the `FluentMailMessage`. Mail to someone with no account here (an on-demand recipient such as `Notification::route('mail', …)`, a client sent a report) calls `external()`, the same switch: the link would point at an account page they can't open. A host's published `message` and `footer` views get the same switch as the `manage` prop. The manage link on other mail is also built on `app.url`.

## Security mail

With session-ui, the account owner is mailed when something security-relevant changes on their account. The mail comes from `SecurityLog`, the listener that already writes the account's security history:

- the password changed (from the account page or a reset);
- the email address changed, sent to the **old** address and naming the new one, so a takeover that moves the address doesn't go unnoticed;
- two-factor authentication confirmed or turned off;
- recovery codes regenerated;
- a passkey added or removed.

Each one is `Tey\Kit\Features\SessionUi\Notifications\SecurityNotice`. It's security mail: it has no manage link and can't be turned off per person. It says what changed, when, and from which IP address and browser, and offers **Reset password** for "this wasn't me". An app turns all of it off with `kit.security_mail` (`KIT_SECURITY_MAIL=false`). A mail that can't be sent is reported (the class names only) and never stops the change it describes.

**A first password is set, not changed.** An account's first password is logged as "Password set" and mails nobody, so a brand-new owner or an invitee choosing a password doesn't hear "your password was changed". The kit counts it as a first password in two cases:

- **No password yet:** the account had none (null or empty), and the password event (`PasswordReset`, or Fortify's `PasswordUpdatedViaController`) carries the same model instance the password was saved on, as Fortify's reset and password update do. The flag is kept on that model and goes with it, so it never carries over to a later request in a long-lived worker (Octane). An event that carries a model fetched again is a change and is mailed; mark such accounts with `awaitFirstPassword()` instead.
- **Marked:** it was marked with `SecurityLog::awaitFirstPassword($user)`. Use the mark when your app provisions an account with a random password and sends a reset link (`Tey\Kit\Features\SessionUi\Account\SecurityLog`). The first set clears the mark, and every later change is mailed as usual.

**Not covered:** sign-in alerts from a new device. They need device tracking, which the kit doesn't have yet; a sign-in is still written to the security history.

## Workspace mail identity

With the settings feature, each workspace has **Settings → Email sending**. Every `FluentMailMessage` built inside a workspace takes its sender from there. One resolver does this when the message is built, so no notification sets it itself. Mail built outside a workspace (account mail, password resets) keeps the platform's `mail.from`.

- **Sender name.** The workspace's name unless the workspace sets one.
- **From.** The platform address (`mail.from.address`), or an address on the workspace's own domain:
  - The page recommends the domain itself (`from_mode: 'root'` on save): mail goes from `<local>@<domain>`. Under **Advanced**, the send. subdomain (`from_mode: 'domain'`) goes from `<local>@send.<domain>` instead. Both are stored as `domain`, with the domain as the provider holds it, so a row's choice is read from its `send.` prefix and an existing send. setup stays on it until someone picks another.
  - Saving a domain creates it at the mail provider, and the page shows its DNS records as a list to copy, each with a status: pending, verified or failed.
  - "Mail will show as" previews the From line and Replies-to as the form is typed; the line under it shows the address mail goes from right now, as the server resolved it.
  - **Check now** asks the provider to verify the domain.
  - **The guide.** The page names the domain's DNS host, read from the zone's NS records (Cloudflare, GoDaddy, Wix, Squarespace Domains including former Google Domains, Namecheap; anything else gets generic steps), with short numbered steps and a "Where do I add DNS records?" link to that host's help. Each record is listed as the host wants it typed: its name relative to the zone (`@` for the zone itself), its value, and its own status. A DMARC TXT (`v=DMARC1; p=none;` at `_dmarc`) is recommended and marked optional; its status is read from DNS. `DnsHosts` does the detection (cached an hour per domain) through `DnsLookup`, which the kit binds to `SystemDnsLookup`; tests bind a fake.
  - **Background re-check (opt-in).** `kit:mail-domains:recheck` checks a pending or failed domain on each run for 72 hours after it was saved (`domain_added_at`), then daily. The kit schedules it only when the app sets `kit.mail_identity.recheck` (`KIT_MAIL_RECHECK`) to `'hourly'` or `'daily'`; null, the default, schedules nothing, so an app on serverless hosting isn't woken for it. Anything faster than hourly (or any other value) refuses to boot. Off, saving a domain and Check now still check at once, the page tells people to press Check now once their records are added, and Settings → Setup shows a "Domain re-check" line saying it is off. An app that offers custom sending domains turns it on and redeploys so the schedule changes. The check that sees a domain verified dispatches `SendingDomainVerified` (workspace id and domain) once; the kit notifies nobody itself, so listen for it to send a mail or a notification. With it on, your app's scheduler must run (`schedule:run` or `schedule:work`).
  - Until the domain is verified, mail keeps the platform address (or the shared domain, below) with the workspace's sender name, so a pending or failed domain never stops mail.
- **Shared sending domain.** One domain for every workspace, so mail goes out as the workspace without each one setting up DNS. Set `kit.mail_identity.shared_domain` (`KIT_MAIL_SHARED_DOMAIN`), and a workspace without a verified domain of its own sends from `<slug>@<shared domain>`, under its sender name, in place of the platform address; Settings › Email shows it as the effective address. `WorkspaceMailIdentity::resolve()` returns `mode` (`domain`, `shared` or `platform`), so an app can tell which address a mail uses.
  - **The address stays.** The first mail that goes from `<slug>@<shared domain>` keeps that local part for the workspace (`shared_local`, written when the mail is sent, never when one is built or rendered; a failed write is reported and never fails the send), so a later slug change doesn't move the address its recipients know. A workspace that never sent follows its slug.
  - **A kept address is reserved.** No other workspace sends from a kept local part: a workspace whose slug spells one another workspace kept (it took the slug after a rename) sends from the platform address, and its mail keeps nothing. The kept local parts are listed in `shared_mail_locals`, which holds only the local part (no workspace id), so the check sees every kept local part under row-level security, also with `workspace_mail_identities` protected, and no other workspace's identity. `shared_local` is unique, so the database refuses a second workspace keeping the same one. The check runs again just before each mail goes (`MessageSending`): a mail built from `<slug>@` before a rename, and sent after another workspace kept that address, goes from the platform address under its own name, also while the provider says the shared domain is pending or failed. A failed check fails the send. A narrow window remains: a mail checked in the moment before another workspace's first mail from that address keeps it can still go once, as the address is kept only once a mail went from it.
  - **The re-check reads it.** `kit:mail-domains:recheck` reads the shared domain at the provider on the same pace (`kit.mail_identity.recheck`): on its first run, on each run for 72 hours while it isn't verified, then daily. **An app with `shared_domain` set turns the re-check on** (`kit.mail_identity.recheck` hourly or daily): off, nothing reads the shared domain again, so its last status stands and a domain that stops verifying is still sent from, and Settings → Setup's Domain re-check line warns. To read it once by hand, run `php artisan kit:mail-domains:recheck`. It reads it by `kit.mail_identity.shared_domain_id` (`KIT_MAIL_SHARED_DOMAIN_ID`) when the domain is already in the provider's account; without an id, the first re-check adds it there and prints its DNS records to publish. Each read asks the provider to verify only while the domain isn't verified, and keeps the read when the provider refuses to verify yet (Resend does while DNS is pending). A configured id the kit already recorded for another domain is ignored, so change or clear it when you change the domain. Each run prints the domain's status, with its records while it isn't verified, and exits nonzero when the provider could not read it.
  - **Only while verified.** Once a re-check has read the domain, mail goes from it only while the provider says verified, and from the platform address otherwise, so a domain that stops verifying stops being sent from. Before the first read, or while the provider can't be reached, mail keeps going from the shared domain as configured. The state is one row in the settings table (group `kit`); changing the domain starts it again.
  - Switching back to the platform address keeps the domain, so switching again doesn't create it twice.
- **Reply-To.**
  - `member`, the default: the member the mail is sent on behalf of, set with `->sentBy($user)` on the message. Mail with no sender falls back to the platform's `mail.reply_to`.
  - `fixed`: always the platform's `mail.reply_to`.
  - `custom`: an address the workspace sets.
- **Sign-off.** Optional, up to 500 characters. It closes every mail built in the workspace, after the last block, each line on its own line and shown as typed (no markdown, no HTML). Empty, a mail has none.
- **Mailing address.** Optional, up to 500 characters. Every mail built in the workspace leads its footer with the workspace's name and the address, its lines joined with commas ("Acme Workshop, 12 Harbour Road, Halifax NS"). Empty, the line is left out. It is the workspace's own address for its recipients; the platform's line below it stays.
- **Preview.** Under the form, a Preview shows how a mail ends as the two are typed: the sign-off, then the footer line.
- A save that leaves `sign_off` or `mailing_address` out keeps its value (the reply-to fix form, a page published before v0.171.12); one that sends it empty clears it. `resolve()` returns them as `sign_off` and `legal`, and `FluentMailMessage` renders them. A message given its own identity with `as()` has neither.

An explicit `->from()` or `->replyTo()` on a message after it's built still wins.

**Provider.** The kit binds `Tey\Kit\Features\Settings\Mail\SendingDomains` to `ResendSendingDomains`. It needs a Resend key that can manage domains, in `services.resend.domains_key` (falling back to `services.resend.key`). Without a key, adding or checking a domain fails closed with a message on the domain field, and mail still sends from the platform address. Bind your own `SendingDomains` for another provider; tests bind a fake (`tests/MailIdentityCheck.php`), so no check calls a provider.

**Provider errors.** A failed Resend call throws `MailDomainUnavailable`, a `RuntimeException` whose message is still `mail_domain_unavailable`, so existing catches and mappings keep working. Its `reason` is Resend's error `name` and `message` (for example `validation_error: The domain is invalid.`), `connection failed` when Resend could not be reached (no transport details), or null when Resend sent no error body; it never holds the key, headers or request. The call is logged at warning with that reason, and the domain field shows it ("The provider said: …") in place of the generic "Try again later".

**Reading a domain without verifying it.** `SendingDomains::check()` asks the provider to verify and then reads the domain, so it fails whenever verify fails. To read a domain's state and records only, implement `FindsSendingDomains::find(string $id): array` (one GET, no verify). `ResendSendingDomains` implements both. `find()` is a separate interface so a decorator of `SendingDomains` keeps working unchanged; `SendingDomainLookup::read($id)` uses `find()` when the bound implementation has it and falls back to `check()` otherwise. "Check now" still calls `check()`, since verifying is its job.

**Install.**
1. Run the settings feature's `create_workspace_mail_identities_table`, `add_domain_added_at_to_workspace_mail_identities`, `add_shared_local_to_workspace_mail_identities`, `reserve_shared_mail_locals` and `add_sign_off_to_workspace_mail_identities` migrations.
2. Publish the `Workspace/Settings/Email/Page` and `Workspace/Settings/PlatformMail/Page` pages.

Before the migration runs, mail resolves the defaults rather than failing.

**MCP.** `workspace_mail_identity_read` (the `settings.read` scope) returns the same fields as the page: sender name, from mode and address, the domain's status and DNS records, the reply-to, and `guide` (the detected DNS host with its steps, and each record as typed there with its own status).

**Setup row.** Settings → Setup's `mail.domain` row (Sending domain) carries a suggestion-level fix, **Finish your email domain**, that opens Email sending (docs/settings-blockers.md): info while mail goes from the platform address, held while the domain waits for DNS, failing when it failed, ok once verified. It is a suggestion, not a blocker, because mail keeps going from the platform address meanwhile. Apps don't register a fix for it. Beside it, the `mail.recheck` row (Domain re-check) is info while `kit.mail_identity.recheck` is off, with how to turn it on, a warning while it is off and `kit.mail_identity.shared_domain` is set, and ok naming the pace once it is on.

**Not covered.**
- No tool changes these settings over MCP.
- The provider's own domain-verification webhook isn't wired.

## Platform mail

The platform's operators (the `operators` table, `concierge.manage-tenants`) set the foot of the platform's email at **Settings › Platform mail** (`/@{workspace}/settings/platform-mail`, the `Platform` group): a mailing address, a credit line and a link for it. Anyone else gets a 404, and the section is listed only for operators. Like every kit settings page it sits inside a workspace, so an operator opens it from any workspace they are a member of; the values are the platform's, the same from every workspace. An operator who is a member of no workspace can't reach it.

- Each field is optional and shows what it keeps as its placeholder: `kit.brand.postal_address`, and the credit `{credit_verb} by {legal_name}`. Nothing saved, mail reads exactly as configured.
- A saved address takes the place of `postal_address` in the footer's sender line (its lines joined with commas); a saved credit line takes the place of the credit, linked in the html part when a link is saved with it (the text part gives the link in brackets after it). A link needs its line, and must be http or https. A saved value shows in private mode too, since an operator typed it.
- It reaches every mail drawn on the kit's layout: platform mail and workspace mail alike, not a tenant's own mail (`as()` with `powered_by`). It is read each time a mail renders (`Brand::mailBrand()`), so a long-running worker's next mail has it.
- It is one row in the settings table (group `kit`, name `mail.platform`); `PlatformMail::saved()` reads it. A save is audited as `platform.mail.updated` in the workspace it was made from. No migration: the settings table exists already.
- A host's own `resources/views/vendor/mail` footer that reads `config('mail.brand')` keeps config's values; read `Tey\Kit\Brand::mailBrand()` instead to show the saved ones.

**Not covered.** The sending name stays `APP_NAME` (`mail.from.name`); the page does not change it. No MCP tool reads or writes it.

## One message's own identity

An app that sends on behalf of a tenant gives the message the tenant's identity with `as()`, and changes no config. Swapping `mail.from` or `kit.brand` globally leaks: Laravel's mailer keeps the configured sender and reply-to for the life of the process, so a worker sends the next tenant's mail, or the product's, as the last one.

```php
use Symfony\Component\Mime\Address;

(new FluentMailMessage)
    ->as(['name' => 'Alder Studio', 'accent' => '#0f766e', 'legal_name' => 'Alder Studio LLP', 'support_email' => 'desk@alder.test', 'mail_lockup' => storage_path('brands/alder.png')], new Address('notices@alder.test'))
    ->subject('Your order shipped')
    ->paragraph('…');
```

- `$brand` takes `kit.brand`'s keys (`name`, `identity`, `accent`, `accent_foreground`, `mail_lockup`, `mail_mark`, `legal_name`, `postal_address`, `support_email`, `mail_from_address`, `credit_*`, `private`, `copyright`), layered over the configured brand. `Brand::mailFor($brand)` builds the same `mail.brand` array without sending anything.
- The header (lockup or name), the button colour, the HTML and text footers and the inline lockup are the tenant's. The lockup is embedded from the tenant's file, sized from it.
- The sender is `$from`, else the brand's `mail_from_address`, else `mail.from`'s address, always under the tenant's name. Replies go to `$replyTo`, else the brand's `support_email`, and only there: the configured `mail.reply_to`, which Laravel adds to every message, is removed.
- After `as()`, the workspace identity resolver and `sentBy()` leave the sender alone.

`composer test:mail-message-identity` sends three mails in one process (the product's, tenant A's, tenant B's) through Laravel's MailChannel and an array transport, and checks each one's sender, reply-to, colours, footers and lockup, and that config is unchanged after.

## Keeping the rule

`MailConformance::offenders()` returns the offending files (empty means conforming). In a host, one architecture test enforces it:

```php
use Tey\Kit\Mail\MailConformance;

test('app mail goes through notifications and the fluent composer', function (): void {
    expect(MailConformance::offenders(app_path()))->toBe([]);
});
```

Use `notificationsOnly()` or `fluentComposer()` to enforce one half.

A host that binds its own composer, a `FluentMailMessage` subclass, names it, and any interface that subclass implements which code typed against it uses instead of the kit's class: `MailConformance::offenders(app_path(), [AppMail::class, ComposedMail::class])` (or `fluentComposer()` with the same list). A file then conforms when it names one of them by its fully qualified name (a `use` or a qualified reference), or by its short name inside that class's own namespace; another class with the same short name does not count. A class that is neither throws, so the list cannot let a stock `MailMessage` through, and `new MailMessage` is still flagged. A file that reaches the composer only through a factory names one of the two, for example in its `toMail()` return type.
