# Early access

`early-access` is an opt-in feature: a public form the app places on any page (in the PublicShell), with fields from config. teylabs.com's shared Turnstile widget checks each request. The request is kept in `early_access_requests`, every operator gets a notice, and the person gets a branded thank-you. The thanks shows in place of the form.

## Adopting it

1. Add `early-access` to `kit.features` (it needs `workspaces`, for the `operators` table).
2. Run `php artisan migrate`. The package migration `0001_01_02_001000_create_early_access_requests_table` creates the table, or widens an existing one (below).
3. Add the app's hostname to the shared widget, once, by hand:

   ```sh
   CLOUDFLARE_API_TOKEN=… CLOUDFLARE_ACCOUNT_ID=… php artisan kit:early-access:hostname   # app.url's host, or pass one
   ```

   It reads the widget, then PUTs back every field it returned, less the ones Cloudflare sets itself (`sitekey`, `secret`, `created_on`, `modified_on`, `deployed_via`, `last_modified_via`), with the hostname merged into `domains`. A hostname already there changes nothing. A widget already at Cloudflare's 10 hostnames is refused. The app keeps neither value.
4. Ask the teylabs.com lead to add a form entry for the app to teylabs.com's `config/notify.php`, with its origins and its TeyNotify topic. Until then the endpoint answers `unknown_hostname`: requests are kept with `verified=false`, and a warning is logged.
5. Place the form on a public page:

   ```php
   // the page's view model or controller
   'earlyAccess' => \Tey\Kit\Features\EarlyAccess\EarlyAccessForm::props(),
   ```

   The form posts to the named route `kit.early-access.store`, so a `kit.routes.early-access` prefix or name prefix moves it too.

   ```vue
   <script setup lang="ts">
   import EarlyAccessForm from '@/components/Kit/EarlyAccess/EarlyAccessForm.vue';
   defineProps<{ earlyAccess: import('@/components/Kit/EarlyAccess/earlyAccess').EarlyAccessFormView }>();
   </script>
   <template><section id="early-access"><EarlyAccessForm :form="earlyAccess" /></section></template>
   ```

The page's CSP must allow `https://challenges.cloudflare.com` (script and frame).

## Config

`kit.early_access` in `config/kit.php`. Name and email are always asked, first. `fields` holds the app's own questions:

```php
'early_access' => [
    'fields' => [
        ['key' => 'company', 'label' => 'Company', 'type' => 'text', 'required' => true, 'max' => 160, 'autocomplete' => 'organization', 'order' => 1],
        ['key' => 'trade', 'label' => 'Your trade', 'type' => 'text', 'required' => true, 'max' => 80, 'placeholder' => 'Decks, electrical, concrete…', 'order' => 2],
        ['key' => 'crew_size', 'label' => 'Crew size', 'type' => 'select', 'required' => true, 'options' => ['Just me', '2 to 5', '6 to 10', '11 to 20', 'More than 20'], 'message' => 'Pick a crew size.', 'order' => 3],
        ['key' => 'phone', 'label' => 'Phone (optional)', 'type' => 'phone', 'order' => 4],
        ['key' => 'notes', 'label' => 'Anything we should know? (optional)', 'type' => 'textarea', 'max' => 2000, 'order' => 5],
    ],
    'reply_to' => 'founder@example.com',
    'mail' => ['signature' => ['name' => 'Ada Founder', 'company' => 'Example Labs Inc.']] + /* the other mail keys */ [],
],
```

- **A field** is `key` (lower case; not `name`, `email`, `website`, `token`, `wants_updates` or `source`), `label`, `type` (`text`, `textarea`, `select` with `options`, `phone`), `required` (default false) and `order` (default: its place in the list). Optional keys are `max`, `placeholder`, `autocomplete` and `message`. A malformed field throws at once.
- **Validation** is built from the same list: required or nullable, `max`, `in:` the options for a select, and `phone_pattern` for a phone. `messages` holds the defaults: `required`, `phone`, `select`, `name.required`, `email.required`, `email.email`, `token` and `rate_limited`. A field's own `message` wins.
- `path` (default `early-access`) and `per_minute` (default 5) set the POST route `kit.early-access.store` and its throttle.
- `site_key` (default `0x4AAAAAAE8GJhB4mSxoxMpk`, the shared widget), `turnstile_action` (default `notify-subscribe`), `verify_url` (default `https://teylabs.com/api/turnstile/verify`) and `verify_timeout` (seconds) set up the check.
- `updates` holds the label and description of the "send me updates" box. The box is always unticked when the form loads.
- `submit` is the button's label, and `thanks` the heading and body shown once a request is sent.
- `thanks_url` (null by default) sends the guest to the app's own thanks page instead of thanking them in place of the form, which a phone may show below the fold. Every outcome a guest sees as thanks goes there alike. The page reads `EarlyAccessForm::thanks()`: `{heading, body, sent, updates}`, where `sent` is false when the page is opened directly and `updates` says the box was ticked (a bot's tick too, so nothing tells it apart). The flags are the session's `kit_early_access_sent` and `kit_early_access_updates`.
- `mail` is the thank-you: `subject`, `preheader`, `greeting` and `paragraphs` (`:app` and `:first` are replaced), and `signature.name` (null: mail.from's name) with `signature.company`. Replies go to `reply_to`, else mail.from.

## Retention

`retention_months` (null by default, so nothing is deleted) turns on a daily prune at 03:30, `kit:early-access:prune`. It deletes the requests of an
email whose latest `last_contacted_at` is older than that many months, unless that email has a user account. `last_contacted_at` is set when a request
comes in and when an operator calls `$request->recordContact()`; rows from before it existed start at `created_at`. `php artisan kit:early-access:prune --dry-run`
counts what it would delete. The app's scheduler must run (`schedule:run`). Removal from the updates list stays with that list's unsubscribe link.

## What happens on a submit

- **A filled `website` field (the hidden bot trap):** checked before any rule, so a bot that sends no token is answered the same; nothing is kept, sent or verified, and the guest sees the same thanks.
- **The email** is trimmed and lowercased.
- **The check:** the token goes to teylabs.com (below), and the kit acts on the answer like this:

  | Answer | The kit |
  |---|---|
  | `ok: true` | Keeps the request with `verified=true` |
  | `invalid_token`, `hostname_mismatch` | Refuses it like a bot: the same thanks, nothing kept |
  | `rate_limited` | Shows "Too many requests just now. Try again in a minute." on the form, keeps nothing |
  | `unknown_hostname` | Keeps it with `verified=false` and logs a warning that the hostname isn't in teylabs.com's notify forms |
  | `unavailable`, no answer, a body without `ok`, a blank token (`missing`, nothing sent) | Keeps it with `verified=false` |

  A 422 with no `ok` key is Laravel validation JSON, which means a bug in the kit's request: it is reported with `report()` and the request is kept unverified.
- **Stored:** `name`, `email`, `answers` (json, non-empty answers only), `wants_updates`, `source` (the page's path, which the form posts and the server accepts only as a path on this site) and `verified`.
- **Mail:** each effective operator (a row in `operators` on a verified, active account, as the `concierge.manage-tenants` Gate has it) gets their own notice, sent to the account's email address (the user model need not be Notifiable), listing every answer, whether they asked for updates, the check and the page. The person gets the thank-you, which promises no date. A failed send is reported, never shown to the guest, and never loses the request.

## The verify endpoint

`POST https://teylabs.com/api/turnstile/verify`, as JSON.

Request:

| Field | Type | |
|---|---|---|
| `token` | string | The Turnstile token from the widget |
| `hostname` | string | The request's host, bare: no scheme, port or path |
| `remote_ip` | string, optional | The visitor's IP (`$request->ip()`, trusting proxies as the app does) |
| `subscribe` | object, optional | `{email, name?}`, sent only when "send me updates" is ticked |

The Turnstile action is not a body field. The widget renders with action `notify-subscribe`, and teylabs.com checks it from Cloudflare's result.

Response, whatever the status:

| Status | Body |
|---|---|
| 200 | `{"ok": true}` |
| 422 | `{"ok": false, "reason": "invalid_token" \| "hostname_mismatch" \| "unknown_hostname"}` |
| 429 | `{"ok": false, "reason": "rate_limited"}` |
| 503 | `{"ok": false, "reason": "unavailable"}` |

The kit reads `reason` from the JSON, not from the status. The outcome of the subscription isn't reported. When `subscribe` is sent, teylabs.com subscribes the email to the TeyNotify segment for that hostname, with double opt-in.

The kit talks to it through `Tey\Kit\Features\EarlyAccess\Turnstile\TurnstileVerifier`. Tests bind `FakeTurnstileVerifier`, which answers a given `Verdict` and records each call.

## A table the app already has

If `early_access_requests` exists (an app's own, with `company`, `trade`, `crew_size`, `phone` and `notes`), the migration only expands it:

- It adds `answers`, `wants_updates`, `source` and `verified` where missing. An existing `wants_updates` is kept.
- It makes the legacy columns and `email` nullable in their own type and length (never narrowed: `DROP NOT NULL` on PostgreSQL, `MODIFY` with the column's type on MySQL), and copies each non-empty legacy value into `answers`. The columns keep their values.
- It drops `notify_id`, and its unique index, only when the column is there and null on every row. Otherwise it stays.
- It can run again safely, and `down()` leaves the table alone.

The app's old model, controller and mails can then go, and its fields move into `kit.early_access.fields` under the same keys.

## Row-level security

The table has no `workspace_id`. It is platform data that only operators read, and it is listed in the shipped `kit.tenancy.rls.except`.
