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

`/up` runs the kit's in-process checks only: `APP_KEY` set and, in production, debug off and no unresolved brand placeholders (with `kit.brand_mail` true). It runs no query, so a platform that probes it, or an app that sleeps between requests, doesn't wake the database. The database checks (the kit's tables present and readable on the connection requests use, and with RLS on the runtime role's grants) run in `kit:preflight`, which fails the deploy on them, so **run it after `migrate --force`**, against the migrated production database. `--ci`, `--skip=database` and a rehearsal (`--env-file=`) skip them. An app that wants them in `/up` too sets `kit.health.deep` (`KIT_HEALTH_DEEP=true`); a pass is then remembered in the cache for 30 seconds.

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

`TELESCOPE_LOG_EVERYTHING=true` keeps everything in production, for a short investigation. Outside production everything is kept. Pass a list of `Laravel\Telescope\EntryType` values to replace the signed-in types, such as `ProductionFilter::register([EntryType::REQUEST, EntryType::QUERY])`; they never reach a guest.

**Entries recorded before the auth middleware runs count as a guest's.** Telescope reads the user from the auth guard as it records each entry and never looks one up, so a query a signed-in person's request runs before its session is authenticated, or a whole request on a route without `auth` where nothing asks for the user, is kept only when it is one of the everyone entries above. The request entry itself is recorded at the end, so it knows a user the request resolved.

Telescope also asks the cache whether recording is paused (`telescope:pause-recording`) at the start of each request. On the `database` cache store that is a query per request, filter or not; use another store to let the database sleep.

`composer test:telescope-filter` drives synthetic entries through each branch and through Telescope's own record and store on SQLite, and checks that a guest's successful request calls `hasMonitoredTag()` never and runs no query. Not covered: an app's own provider and a real HTTP request through Telescope's watchers.
