# Turnstile

Bot checks on public forms through teylabs.com's shared Cloudflare Turnstile widget. The app holds no Turnstile secret: the server posts the token to teylabs.com's verify endpoint, which checks it with Cloudflare.

## Client

```vue
<Turnstile v-model="form.token" :site-key="siteKey" action="invoice-start" />
```

`Turnstile` (from `@kit/ui`) renders the widget with this form's `action` and writes the token to v-model and to a hidden `cf-turnstile-response` field (`name` changes it). Call `reset()` (template ref) after a refused submit. Pass `config('kit.turnstile.site_key')` as `siteKey`.

## Server

```php
$verdict = HttpTurnstileVerifier::request($request, 'invoice-start'); // or app(TurnstileVerifier::class)->verify($token, $action, $host, $ip)
if ($verdict->refused()) { /* a bot */ }
if ($verdict->rateLimited()) { /* ask to try again */ }
if ($verdict->unverified()) { /* the endpoint couldn't vouch: fail closed or keep unverified, the app's call */ }
```

- **Action:** 1 to 32 of `A-Za-z0-9_-`, the same on client and server. The endpoint checks it exactly against Cloudflare's result; a mismatch is `invalid_token`. A malformed action throws `InvalidArgumentException`.
- **Answers:** `ok`, or a reason: `invalid_token`, `hostname_mismatch` (refused), `rate_limited`, `unknown_hostname`, `unavailable`, `unreachable` when no answer came, or `missing` when the token is blank (a widget that never solved; nothing is sent or reported). The last three are unverified.
- **Config:** `kit.turnstile.site_key`, `verify_url` (`https://teylabs.com/api/turnstile/verify`), `verify_timeout`.
- **Tests:** bind `FakeTurnstileVerifier`, which records each call and answers with the verdict it was given.

## Onboarding an app

Two one-off steps: add the app's hostnames to the shared widget, and ask teylabs.com to add a form entry (origins) for them; until then every check answers `unknown_hostname`.
