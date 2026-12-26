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

The branded views read `mail.brand`: `name` and `identity` (the header), the footer's parts (`support`, `manage_url`, `mail_credit`, `legal_name`, `address`, `private`; `contact` is the support contact's text), `mark`, `lockup` and the colour tokens `accent`, `accent_foreground`, `accent_strong` and `ink` (from `kit.brand`). A host's own published mail views can read further keys it merges into `mail.brand` after the kit has applied it (for example in a service provider's `boot`).

## The footer

Every kit mail ends with two lines that carry what Canada's anti-spam law (CASL) and CAN-SPAM ask of the sender: its legal name, postal address and a contact. The kit names no operator; each app sets its own in `config/brand.php`.

```php
// config/brand.php
return [
    'legal_name' => 'Acme Ltd.',
    'postal_address' => '1 Main St, Springfield',
    'support_email' => 'support@acme.test', // or 'support_url' => 'https://acme.test/help'
    // 'mail_credit' => 'Acme, made by Acme Ltd.', // optional; must contain the legal name
];
```

1. **The links:** `{support address} · Manage your account`, such as `support@acme.test · Manage your account`. The support address is its own link text (a `mailto:` link, or `support_url` shown as itself), so the contact still reads where a client strips links. "Manage your account" goes to `manage_url` (default `/me`, on `app.url`). All links are one colour.
2. **The legal line**, plain text: `{credit} · {postal address}`. The credit is `mail_credit` when set, else `{name}, by {legal name}` (`Acme, by Acme Ltd. · 1 Main St`). Mail sent for a customer starts it with `Sent for {customer}` (`sentFor()`): in the text part as `Sent for {customer} · {credit} · {postal address}`, and in the HTML on a line of its own above the rest, since with it the line would wrap on any width and leave a separator at a line's end. On a phone each part takes its own line and the separators go, so none dangles; no part breaks inside.

There is no product line above them: the sender name, the header and the subject already say who sent it. The footer is the system sans stack (`-apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Helvetica, Arial, sans-serif`), 12px, muted and centred; the brand's `font` and the app's web fonts are for the web only. The web footer (`credit_verb`, `credit_org`, `credit_for`) is separate and unchanged; `credit_org` has no default.

**Who reads it** picks line 1 (`recipient()`):

- `FluentMailMessage::ACCOUNT` (the default): an account holder, `{support} · Manage your account`.
- `GUEST` (`external()`, which used to drop only the account link and now also lets the reader stop the mail): someone with no account here, such as an invoice's client, a guest or an invitee. `{support} · Stop these emails`, a link that needs no sign-in and stops that sender's mail to that address (below). The kit's invitation to someone with no account and the early-access thanks are guest mail.
- `REQUESTED` (`security()`): mail the reader just asked for, such as a sign-in code, a password reset or an address check. Only the support address, never an opt-out. The kit's reset and email check are requested mail, and so is the security notice of an email change, which goes to the old address.
- `TRANSACTIONAL`: mail the reader needs whether or not they stopped this sender, such as an invoice they're owed, a receipt or a notice of a change to what they bought. `{support} · Stop these emails`, the same signed link, which still stops the sender's other mail. The mailer never skips it for a stop, and that is all it skips: CASL 6(6) lifts only the need for consent, so identification and an unsubscribe mechanism still apply. Its footer keeps the support contact and a working way to stop or manage email ("Manage your account" when the stop route isn't registered), and in production it is refused, like account and guest mail, without the legal name, postal address and support contact, or with neither link. Only requested mail is exempt from that refusal. It can't be `commercial()`: either order throws. There is no way to send other mail past a stop.

`commercial($url = null)` marks a commercial message (an offer, a newsletter): line 1 adds `Unsubscribe`, linking `$url`, else the signed stop link. A guest's "Stop these emails" already is one, so it adds nothing there.

**Stop these emails.** The footer links a placeholder; as the message is sent, `Tey\Kit\Mail\MailSuppressions` swaps in a link signed for the message's From and its recipient's address and adds `List-Unsubscribe` (the signed link alone, and only when `app.url` is https) and `List-Unsubscribe-Post: List-Unsubscribe=One-Click`, so a client's own unsubscribe button does the same: its one-click POST to the signed link records the stop with no confirm step. Account mail and mail the reader asked for get neither header; transactional mail gets both, as its footer has the stop link; mail marked `commercial()` gets both even for an account holder, as mailbox providers require of marketing mail. The link opens a page that asks first, so a scanner that follows every link stops nothing; its button, or a client's one-click POST, records the pair in `mail_suppressions` (core's migration). After that, guest and commercial mail from that sender skips that address, in To, Cc or Bcc, and is not sent only when no recipient is left. A skip is never silent: the mailer logs a notice and fires `Tey\Kit\Mail\MailStopped` (`sender`, the skipped `addresses`, and `cancelled` when nothing was sent), so an app can tell the person who sent it, such as "client@example.test asked to stop these emails; copy the link instead". A sender that can check first calls `MailSuppressions::suppressed($from, $to, $workspace)` and says so before sending. Account mail, transactional mail and mail the reader asks for always go, and another sender's mail to the address still goes. The link is signed only when the message goes to exactly one address; a message to several links "Stop these emails" to the support contact (a `mailto:` with that subject) and has no `List-Unsubscribe`, so no recipient can stop another's mail. 

**Where it works.** Branded mail registers the stop: its send-time listener, the `kit.mail.stop` route, its page and `kit:mail:suppress`. With `brand_mail` off, core registers the same whenever the kit's mail views are loaded, such as a host that appends them with `FluentMailMessage::appendMailPath()`, judged once every provider has booted. Each is registered once.

**A stopped To with a Bcc.** Each recipient is skipped on its own: a message whose To stopped the sender still goes to a Bcc copy that is left, and `MailStopped` fires with `cancelled` false. An app that records a send should read `MailStopped`'s `addresses` and count those as not delivered.

**Whose mail a stop stops.** Under CASL the company sends the mail, so a workspace's stop names the workspace, and the platform's own mail (no workspace) names its From address. A workspace's stop matches the workspace and the reader's address alone, whatever From address it was recorded under, so it holds when the workspace verifies or loses its own domain, its slug changes its shared `{slug}@` address, or a shared domain is added. On the platform's shared From address (Email sending's platform mode, where every workspace sends from the same address under its own name) stopping one workspace's mail never stops another workspace's, nor the kit's own mail such as an invitation, and a stop of the platform's own mail never stops a workspace's. The workspace is the one the workspace mail identity resolved as the mail was built or as `as()` was called, or `forWorkspace($key)` for mail built outside its request (a queued job without the tenant). Guest, transactional and commercial mail sent with `as()` inside a workspace whose identity gives no key is refused until `forWorkspace()` names it: without the key, its stop would stop every company on the From address. The From name is never part of it: renaming a workspace or the product changes the name, and a stop must hold (CASL, CAN-SPAM), so mail under a new name to a reader who stopped it is still skipped. The signed link carries the `sender`, the `workspace` and the reader's `address`, so a link changed to another workspace is refused 403; the page names the From address. A stop for a workspace that already has one for the address, under any From address, records nothing new, and Send them again lifts it under every From address it was recorded for.

**A single company with several From addresses.** `kit.mail.stop_scope` (`KIT_MAIL_STOP_SCOPE`) is only for a host without the workspaces feature; with workspaces on it is ignored, as each workspace is its own sender. A host that sends from more than one From address (one per document type, say, which its operator may change) sets it once, to a word of up to 58 characters such as its company's key. Its mail is then one sender, as the company is the sender under CASL: a stop matches the scope and the reader's address, whatever the From address, and the signed link and `List-Unsubscribe` carry the scope (`workspace=scope:<key>`). A stop recorded for any From address before the scope was set holds for the whole company too. Unsetting or renaming the scope drops no stop: mail with no workspace matches every stop recorded under any scope, and a link sent under an earlier scope records that scope. Under the scope, Send them again lifts the company's stops, the per-From ones recorded before it included; without one, lifting one From address's stop leaves a host-scope stop, which is lifted by its `scope:` label as the lookup lists it, and lifting that label leaves the per-From stops. A per-From stop never stands in for a host-scope one when a stop is recorded, so a stop made under the scope (or from an old scope link) holds whatever the scope becomes. No workspace key may start with `scope:` (in any case): `forWorkspace()`, `suppress()` and `suppressed()` refuse one. A scope too long to store is refused at send time rather than cut.

**A stop that arrives another way.** A reply to the support address asking to stop is a person's job. Record it with `MailSuppressions::suppress($from, $address, $workspace, MailSuppressions::SOURCE_STAFF)`, a bounce or complaint your provider reports with `SOURCE_PROVIDER`, or from the shell:

```sh
php artisan kit:mail:suppress client@example.test                     # the platform's own mail (mail.from, no workspace)
php artisan kit:mail:suppress client@example.test --sender=updates@acme.test --workspace=7
```

Without options it stops the platform's own guest and commercial mail (`mail.from`'s address, no workspace); give a workspace's key (with any of its From addresses) to stop that workspace's, as its stop link would.

**Send them again.** When someone who stopped a sender asks to get those emails again, an operator opens Settings › Platform mail, looks up the address under Stopped emails, and presses Send them again beside the sender, which asks first. The address, sender and workspace go in the request's body, and the address comes back flashed for one visit, never in a URL. It removes that one stop, writes `platform.mail.unsuppressed` to the audit log with the operator, sender, address and workspace, and refuses a stop that is already gone (`suppression_not_found`, 404). In code, `MailSuppressions::unsuppress($from, $address, $workspace, $source, $actorId)` does the same without the audit row, and `MailSuppressions::stops($address)` lists what an address stopped. Remove a stop only when the person asked: the sender's word is not consent.

**Events.** Each new stop fires `Tey\Kit\Mail\MailSuppressed` and each removed one `Tey\Kit\Mail\MailUnsuppressed`, with `sender`, `address`, `workspace` (null for the platform's own mail), `source` and `actorId` (the user who acted, when one did), so a host can log them or sync its provider's suppression list. The source is `link` (the stop link or a client's one-click), `staff` (Send them again), `command` (`kit:mail:suppress`), `provider`, or `app`, the default for a host's own call; a host may pass its own word, and an empty one throws. Both fire after the transaction commits (at once outside one): a stop or removal that rolls back, such as Send them again whose audit write fails, fires nothing. A stop that was already there, or a removal of one that wasn't, fires nothing.

**It refuses to send without the operator.** In production, outside private mode, a kit mail (other than mail the reader asked for, below) whose footer has no legal name, no postal address or no support contact, or a credit (`mail_credit`, or the credit line saved in Settings › Platform mail) that leaves out the legal name, throws as it renders, so it is never sent without them. `kit:preflight` exits non-zero naming the same, with branded mail on, reading Settings › Platform mail too. `/up` doesn't judge the footer: it runs no query, and an address saved in Settings needs the database. `'private' => true` (an internal app with no public legal entity) needs none of them and works as before. Tenant mail (`as()` with `powered_by`) carries the tenant's own values and is not checked. Outside production nothing throws, and an empty part is left out. The refusal covers every mail rendered with the kit's mail views, which replace Laravel's: an app's own Markdown mailables and `MailMessage` notifications too, not only the kit's.

Mail the reader asked for (`REQUESTED`: the kit's password reset and address check, and your own `security()` mail) is never refused: account recovery must keep working on a misconfigured app, so it goes with whatever the footer has. Setting `legal_name`, `postal_address` or `support_email` to null in config/brand.php no longer hides them on purpose: outside private mode each is a placeholder that `Brand::placeholders()` (what `kit:brand` lists) reports, and `kit:preflight` and the refusal name. `/up` and the `brand_mail` switch leave the three out (`Brand::placeholders(false)`): a missing one never turns branded mail off, and an address saved in Settings counts. Outside production, `kit:preflight` warns what production would refuse, a Platform mail row saved by an earlier release (a credit link, or a credit line without the legal name), and each published vendor mail view (`resources/views/vendor/mail/html/footer.blade.php` and the like) that replaces the kit's footer and so drops the operator's lines and the stop link.

`composer test:mail-footer` checks all of it on a synthetic app with an invented operator: each recipient type (transactional mail sent to an address that stopped its sender, still offering the stop, refused in production for each missing field and, without the stop route, falling back to "Manage your account" or refused with neither; never commercial), Sent for and commercial mail in both parts, the stop link through the HTTP kernel (the page, a changed link refused 403, the POST recording the pair), the mailer skipping a stopped send and nothing else, the table's rollback, each missing field refused in production while a password reset and an address check still go, the stop's scope (another workspace and the platform's own mail still reach a reader who stopped one workspace, and a new From name stays stopped), `kit:mail:suppress`, `MailSuppressed` from the link and the command with their sources, `List-Unsubscribe` as the https link alone and absent on an http `app.url`, the migration adopting only a table with exactly its columns and rolling back only its own, a published vendor footer named by `kit:preflight`, and no operator text from the kit anywhere. `composer test:mail-identity` checks Send them again through the router (a non-operator gets a 404, the audit row, the events with the staff source, a removed stop refused the second time) and Platform mail's credit hint with a legal name that ends in a full stop; `composer test:page-titles` renders the page's lookup and runs its action. `composer test:brand` checks the credit rules without rendering; `composer test:mail-render` and the browser suite check the rendered footer at 320 to 640px. Real mail clients aren't part of any check.

**Not covered:** tenant mail (`as()` with `powered_by`) is never checked or refused, so a tenant identity without a postal address or contact sends with those parts left out; the app that builds the tenant's brand is responsible for it. Real mail clients' handling of `List-Unsubscribe-Post`, and a stop that reaches the support address until someone records it.

## Trusted HTML and the fallback line

`html($html, $plain = null, $panel = false)` adds markup the app already rendered or escaped itself, such as a document's rendered wording or a note passed through `e()` and `nl2br()`. The HTML part gets it as written: it is not escaped and not read as markdown, so `*INV-7*` stays two asterisks, and a blank line inside it stays a blank line (a `<pre>` keeps it) without turning the rest into text or code. The text part gets `$plain` verbatim when given, else the markup's words: tags off, entities decoded, a line per `<br>` and list item, and a blank line between blocks. Link targets are dropped with the tags, so pass `$plain` when a URL must reach the text part. `$panel` sets it in a panel. Never pass it text a person typed: every other block escapes, and this one is the exception.

```php
(new FluentMailMessage)
    ->paragraph('They said:')
    ->html('<p>'.nl2br(e($note)).'</p>', $note);
```

Under the mail's action (`action()`, else the first filled `button()`), both parts carry Laravel's "If you're having trouble clicking…" line with the link. `withoutActionFallback()` leaves it out, for a mail whose buttons are each their own one-tap action. `actionText` and `actionUrl` stay set.

## The header: the mark and the name

By default the header is the brand's mark (`mail-mark.png`, which `kit:brand` makes, sent inline at 32px) with the product's name beside it as live text, centred and linked to `app.url`. The name shows when a client blocks images, so the mail says who sent it before the footer does. With no mark yet, the header is the name alone.

The header can be the brand's lockup instead (the mark with the wordmark, one image), centred above the message, linked to `app.url`. The button and links keep the brand accent. Set the image with `mail_lockup` in the app's `config/brand.php` (`kit.brand.mail_lockup`; the env `KIT_BRAND_MAIL_LOCKUP` is ignored since 0.17):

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
- **With no lockup** (unset, a missing file, or a file that isn't a PNG), the header is the default above: the mark and the name. It's never a broken image.
- **A name that links nowhere.** Tenant mail with no `url` (see `as()`) prints the name unlinked, and Laravel's theme styles only a linked one. `mail.header_name` is `'heading'` by default (`kit.brand.mail.header_name`, or `'mail' => ['header_name' => …]` in `as()`, which keeps the configured button colours), which prints it as large and bold as a linked name, light and dark. Set it to `null` for body text. Any other value refuses at boot in local and testing, as a bad colour does.

## The preview text

`preheader($text)` sets the line an inbox shows after the subject. The kit's layout prints it first in the body, hidden and padded with invisible characters, so the preview never falls through to the header's alt text or the button's label; Laravel's layout has no such slot, and a preheader placed in the message comes after the header, too late. The text part leaves it out. Under a host's published layout, or without the kit's branded views, the fluent message keeps it in the message instead. The kit's password reset, address check and security notice each set one.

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

With session-ui, Fortify's password reset and email address check are the kit's (`Tey\Kit\Features\SessionUi\Notifications\AccountMail`), not Laravel's stock "Hello!" mail. They use the kit's copy and sentence-case buttons ("Reset password", "Verify email address"). The reader just asked for them, so their footer keeps only the support address (`security()`, recipient `REQUESTED`). The reset link is built on `app.url`, so it's https on an https app even when the request or worker sees http. A host's own `ResetPassword::toMailUsing()`, `VerifyEmail::toMailUsing()` or `ResetPassword::createUrlUsing()` still wins. The email check's link is Laravel's signed URL, unchanged, because rewriting it would break its signature.

Your own mail picks its reader the same way (The footer, above): `security()` for a code or link the reader asked for, `external()` for someone with no account here (an on-demand recipient such as `Notification::route('mail', …)`, a client sent a report), whose footer offers "Stop these emails" instead of a link to an account they can't open. A host's published `message` and `footer` views get the `recipient`, `commercial`, `unsubscribe` and `sentFor` props. "Manage your account" is built on `app.url`.

## Security mail

With session-ui, the account owner is mailed when something security-relevant changes on their account. The mail comes from `SecurityLog`, the listener that already writes the account's security history:

- the password changed (from the account page or a reset);
- the email address changed, sent to the **old** address and naming the new one, so a takeover that moves the address doesn't go unnoticed;
- two-factor authentication confirmed or turned off;
- recovery codes regenerated;
- a passkey added or removed.

Each one is `Tey\Kit\Features\SessionUi\Notifications\SecurityNotice`. It can't be turned off per person. Its footer is an account holder's (the support address and **Manage your account**), except on the email change: that goes to the old address, which no longer reaches the account, so it keeps only the support address. It says what changed, when, and from which IP address and browser, in a preview line too ("This happened … If it wasn't you, reset your password now."), and offers **Reset password** for "this wasn't me". Its text part is plain text (`When: …`, `IP address: …`), with no Markdown. An app turns all of it off with `kit.security_mail` (`KIT_SECURITY_MAIL=false`). A mail that can't be sent is reported (the class names only) and never stops the change it describes.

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

The platform's operators (the `operators` table, `concierge.manage-tenants`) set the foot of the platform's email at **Settings › Platform mail** (`/@{workspace}/settings/platform-mail`, the `Platform` group): a mailing address and a credit line. Anyone else gets a 404, and the section is listed only for operators. Like every kit settings page it sits inside a workspace, so an operator opens it from any workspace they are a member of; the values are the platform's, the same from every workspace. An operator who is a member of no workspace can't reach it.

- Each field is optional and shows what it keeps as its placeholder: `kit.brand.postal_address`, and the credit (`mail_credit`, else `{name}, by {legal_name}`). Nothing saved, mail reads exactly as configured.
- A saved address takes the place of `postal_address` in the footer's legal line (its lines joined with commas); a saved credit line takes the place of the credit. Both are plain text. Outside private mode a credit line must contain the legal name, or the save is refused on that field. A saved value shows in private mode too, since an operator typed it. The credit link is gone since 0.190: the legal line has no links.
- It reaches every mail drawn on the kit's layout: platform mail and workspace mail alike, not a tenant's own mail (`as()` with `powered_by`). It is read each time a mail renders (`Brand::mailBrand()`), so a long-running worker's next mail has it.
- It is one row in the settings table (group `kit`, name `mail.platform`); `PlatformMail::saved()` reads it. A save is audited as `platform.mail.updated` in the workspace it was made from. No migration: the settings table exists already.
- A host's own `resources/views/vendor/mail` footer that reads `config('mail.brand')` keeps config's values; read `Tey\Kit\Brand::mailBrand()` instead to show the saved ones.
- **Stopped emails**, under the footer: look up an address to see each sender it stopped, and Send them again beside one when that person asked for it (The footer, Send them again). The removal is audited as `platform.mail.unsuppressed`.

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
