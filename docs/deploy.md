# Deploy

After pulling a release that adds or changes features:

```sh
php artisan migrate --force
php artisan kit:permissions:sync
```

`kit:permissions:sync` creates the permissions the adopted features and the app declare and grants each its default Concierge roles. It is safe to run on every deploy: it changes nothing when the database already matches, never revokes a grant, and lists custom grants and undeclared permissions it left alone. It exits nonzero when a default role does not exist; run `php artisan concierge:sync-roles` first on a new app.

## A missing build file

A page loaded before a deploy can ask for a file the deploy removed, such as a lazy chunk under `public/build/`. The web server should answer that itself: serve the build directory as static files and don't fall back to `index.php` under it.

Where the request reaches Laravel anyway, the kit answers it early. A request under the Vite build directory that names no file in `public/` gets a plain 404 (`text/plain`, `Not Found`) from global middleware (`Tey\Kit\Http\MissingBuildAsset`, prepended by the kit's service provider), before routing and the `web` group. So no session starts, no XSRF cookie is set and no HTML error page renders. The directory is `build` by default, or whatever the app set with `Vite::useBuildDirectory()`, read on each request. A file that does exist, and any path outside the directory (`/buildings`, `/build` itself), goes through to the app as before. A route the app registers under the build directory is never reached for a path with no file behind it.

The browser side, a reload or a "new version" notice, is in [toasts.md](toasts.md#after-a-deploy-a-new-version). `composer test:build-miss` covers the 404, a normal route's cookies, an existing file, a path outside the directory and a custom build directory, on a synthetic host through the real HTTP kernel.

## Queues

Settings → Setup reads the queue's configuration and shows one row for each rule below. Each failing row links here.

- **Connection.** `sync`, `database` or `cloud`, with the profile (`APP_PROFILE`: `iterating` or `production`). `sync` in production is fine for a new app: jobs run inline, in the request that dispatches them. Move to `database` or `cloud` once a job is slow.
- **Timeout.** The worker's `--timeout` (`kit.setup.queue.worker_timeout`, env `KIT_QUEUE_WORKER_TIMEOUT`) must stay below the connection's `retry_after` (or SQS's `visibility_timeout`). At or above it, a job still running is handed to a second worker. On a Laravel Cloud Flex queue (`KIT_QUEUE_FLEX=true`) it must also be 85 seconds or less. With tey/standards installed, the Setup page takes the timeout, worker and prune-failed rows from its queue report (the same checks as `standards:preflight`'s queue.config), which reads your committed worker command. Without it, and unset, the Setup page assumes the documented worker, `--timeout=85` on a Flex queue (`KIT_QUEUE_WORKER_TIMEOUT=85`, `KIT_QUEUE_FLEX=true`); set both to match yours. The Last job row is read from a cache mark each finished job leaves, which is not yet confirmed on Cloud's managed queue.
- **Failed jobs.** Failures in the last 24 hours, from `failed_jobs`, plus Cloud's store when `kit.setup.queue.failed_count` is a callable that counts them. Above 0 warns, above 25 fails. `kit.setup.queue.failed_url` is the list the row links to. Read each failure, fix the cause, then `php artisan queue:retry` or `queue:forget`.
- **Last job.** When the newest job finished (recorded on `JobProcessed`). With jobs waiting and none finished in 15 minutes, it warns: check a worker is running.
- **Pruning.** `queue:prune-failed` must be scheduled, or it fails: `Schedule::command('queue:prune-failed --hours=168')->daily();` in `routes/console.php`.

On a local or iterating app (`APP_ENV=local`, or `APP_PROFILE=iterating`) the production-only rules (the Flex limit, Cloud's store and pruning) show as not applicable.

## Health probes and trusted hosts

`/up` runs the kit's in-process checks only: `APP_KEY` set and, in production, debug off, no unresolved brand placeholders (with `kit.brand_mail` true) other than the operator's legal name, postal address and support contact. The mail footer is `kit:preflight`'s and send time's (docs/mail.md): an address saved in Settings › Platform mail needs the database. It runs no query, so a platform that probes it, or an app that sleeps between requests, doesn't wake the database. The database checks (the kit's tables present and readable on the connection requests use, and with RLS on the runtime role's grants) run in `kit:preflight`, which fails the deploy on them, so **run it after `migrate --force`**, against the migrated production database. `--ci`, `--skip=database` and a rehearsal (`--env-file=`) skip them. An app that wants them in `/up` too sets `kit.health.deep` (`KIT_HEALTH_DEEP=true`); a pass is then remembered in the cache for 30 seconds.

With two-factor on, `kit:preflight` also fails in production on any of Fortify's two-factor setup routes (`two-factor.enable`, `.confirm`, `.disable`, `.qr-code`, `.secret-key`, `.recovery-codes`, `.regenerate-recovery-codes`) without `password.confirm`. The kit puts it on Fortify's own whatever the app's config/fortify.php says, so this names an app's own copy of one.

Laravel Cloud's startup and readiness probes request `/up` with the pod's IP as the `Host`. An app that pins `trustHosts()` to `APP_URL`'s host answers that request 400, so Cloud restarts the app before it goes live. The kit doesn't set trusted hosts itself; the app's `bootstrap/app.php` does. Use TCP probes on the app's port (8080 on Cloud) for both, which check that the server is listening without sending a `Host`. An HTTP probe on `/up` works only while the host check is off.

## Telescope in production

laravel/telescope stays the app's own dependency; the kit doesn't require it. What the kit ships is one production filter, `Tey\Kit\Telescope\ProductionFilter`, so a guest's successful request writes nothing to `telescope_entries` and reads nothing from `telescope_monitoring`, and the database can sleep between signed-in visits. In the app's `TelescopeServiceProvider::register()`, replace its own `Telescope::filter(...)` call with:

```php
use Tey\Kit\Telescope\ProductionFilter;

ProductionFilter::register();
```

Keep the rest of the provider as it is: `hideSensitiveRequestDetails()`, `Telescope::hideRequestParameters()`, the gate. Telescope keeps an entry only when every filter passes it, so a filter of the app's own left beside this one narrows it further. Add the switch to `config/telescope.php`:

```php
'log_everything' => (bool) env('TELESCOPE_LOG_EVERYTHING', false),
```

In production it keeps:

- **for everyone:** reportable exceptions, failed requests (status 500 or above), slow queries (the query watcher's `slow` option) and logs at `warning` or above;
- **for a signed-in request, and for background work** (console commands, queued jobs, scheduled tasks): also every entry whose type is in `ProductionFilter::SIGNED_IN_TYPES` (request, exception, log, job, batch, schedule, mail, notification, client request), and any entry with a monitored tag;
- **for a guest's request:** nothing else. It never asks whether a tag is monitored, the one question that reads `telescope_monitoring`.

**In production every entry it keeps is redacted first**, after the app's own hiding, so both apply:

- **Mail** keeps the mailable, whether it was queued and the recipient count; **notifications** their class, notifiable and channel; **client requests** method, host and path, status and duration. Bodies, subjects, headers, payloads and responses go: they carry bearer links and one-time codes no key name marks.
- **Requests** keep no response body on Fortify's two-factor, two-factor challenge and password-confirmation routes (under any prefix), or when the response sends `Cache-Control: no-store`. Send that header on any answer of your own that carries a secret; the kit's sensitive answers already do, `/me/security` included (its props carry the QR code and key while two-factor setup is pending).
- **Everywhere** (URIs, headers, payloads, session, props, job payloads, log messages, exception messages): a string or list under a key containing `secret`, `token`, `password`, `passphrase`, `signature`, `authorization`, `cookie`, `apikey`, `private_key`, `qr_code` or `qr_svg`, named `code`, `recovery_code(s)` or `expires`, or starting or ending with `otp`, becomes `********`. A boolean or number under such a key stays (`cookie_consent`, `tokens_used`), and so does a timestamp key (`password_changed_at`). In strings the same names are masked as JSON pairs (`"confirm_token":"…"`, and `\"confirm_token\":\"…\"` once more escaped), query parameters (after `?`, `&`, `&amp;`, `\u0026`, or URL-encoded `%3F`, `%26`) and command-line options (`--token=…`, `--password …`), and so are `Bearer` and `Basic` credentials.
- **Random-looking URL tokens** in a path (after `/`, `\/` or `%2F`) or query value are masked: 20 characters or more of letters, digits, `-` and `_`, not a UUID, whose mix of case and digits a word never has. That covers `Str::random()`, hex, base64url (Concierge's invitation tokens) and all-letter tokens; a lowercase-only or all-letter token as short as 20 to 24 characters slips through about one time in fifteen. Slugs, UUIDs, numeric IDs, CamelCase and acronym class names and constants stay. Some ids that look random are masked too, which loses a little diagnosis and no secret: ULIDs, Stripe-style ids (`pi_3Mtw…`) in paths, compiled view hashes (`storage/framework/views/…`), a hashed Vite asset name of 20 characters or more, and the odd word run such as `strengths…`.
- **Updates** Telescope stores without filtering, such as a failed job's exception, are scrubbed the same way before each batch is stored.
- **A string the patterns can't finish** (PCRE's backtracking or JIT stack limit) is stored as `********`, never whole. Long values are scrubbed whole: the check runs a 20 KB JSON value and 500 KB strings.

`TELESCOPE_LOG_EVERYTHING=true` keeps everything in production, for a short investigation. Outside production everything is kept as recorded, unredacted. Pass a list of `Laravel\Telescope\EntryType` values to replace the signed-in types, such as `ProductionFilter::register([EntryType::REQUEST, EntryType::QUERY])`; they never reach a guest.

**Entries recorded before the auth middleware runs count as a guest's.** Telescope reads the user from the auth guard as it records each entry and never looks one up, so a query a signed-in person's request runs before its session is authenticated, or a whole request on a route without `auth` where nothing asks for the user, is kept only when it is one of the everyone entries above. The request entry itself is recorded at the end, so it knows a user the request resolved.

Telescope also asks the cache whether recording is paused (`telescope:pause-recording`) at the start of each request. On the `database` cache store that is a query per request, filter or not; use another store to let the database sleep.

`composer test:telescope-filter` drives synthetic entries through each branch and through Telescope's own record and store on SQLite, and checks that a guest's successful request calls `hasMonitoredTag()` never and runs no query, and that each known leak (two-factor answers and `/me/security`'s props, `?secret=`, signed links in mail bodies, JSON and URL-encoded text, bearer headers, secret JSON pairs inside strings, command-line tokens, a failed job's exception) is dropped or masked while a normal signed-in request keeps its fields. Not covered: an app's own provider, a real HTTP request through Telescope's watchers, and SQL text in query entries.
