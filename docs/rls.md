# Row-level security (PostgreSQL)

The kit's tenant model is a shared schema: every workspace table carries `workspace_id`, and the app scopes each query to the current workspace. Row-level security (RLS) adds a second lock under that scoping, in the database itself. If a query forgets its `where workspace_id = ?`, PostgreSQL still returns only the current workspace's rows and refuses writes into any other workspace.

It is opt-in (`kit.tenancy.rls.enabled`, off by default) and PostgreSQL only. **On any other driver it is a no-op:** nothing is set, nothing is checked, and the database enforces nothing. SQLite has no RLS.

## How it works

- **The policy.** `Rls::protect('notes')` enables and forces RLS on the table and creates the policy `kit_workspace`:
  `USING / WITH CHECK (workspace_id = nullif(current_setting('kit.workspace_id', true), '')::bigint)`.
  With no workspace set, the table shows no rows and refuses every insert.
- **Per transaction, never per session.** The workspace id is set only with `set_config('kit.workspace_id', ?, true)` (that is, `SET LOCAL`), always as a bound parameter, inside a transaction. It ends with the transaction, on commit or rollback. A session-level `SET` would carry over to the next request or job on a reused connection (PHP-FPM, Octane, a queue worker) or, behind a transaction pooler, to another client entirely. The kit never issues one.
- **One runtime, Concierge's.** Since v0.170.0 the kit's RLS runs on Concierge's `Tey\Concierge\Tenancy\Rls`. The kit passes `kit.tenancy.rls` to it at boot as `concierge.tenancy.rls`, with the kit's setting (`kit.workspace_id`) and policy (`kit_workspace`) and no tenant tables. Concierge binds the queue's job runner, grants the runtime role after every migrate and keeps the setting's cache honest, each once. The kit's `Rls` keeps its migration helpers, guard and preflight. Leave `concierge.tenancy.rls` unset in a kit app; set `kit.tenancy.rls`.
- **Requests.** `Workspaces::run()` runs its closure through `Concierge::inWorkspace()`, inside `Rls::within($workspaceId, ...)`. `ResolveWorkspace` already wraps the rest of a workspace request in `Workspaces::run()`, so with RLS on, each workspace request runs in **one request-wide transaction** that carries the workspace id. Membership admission runs before it, outside the workspace. A nested `Workspaces::run()` (or `Rls::within()`) inside an open transaction sets the id for its closure only and puts the previous value back afterwards, even when the closure throws. One for the workspace the transaction already carries (a page's own nested runs: the shell, its navigation, the settings sections) reads the setting and changes nothing: no `set_config` going in or coming out.
- **Jobs.** Queues are **not tenant-aware by default** (since v0.38.0): a job, queued notification, mailable or listener that needs its workspace opts in with spatie's `TenantAware` (or `multitenancy.tenant_aware_jobs`); one that runs centrally can say so with `NotTenantAware`. The make stubs workspaces scaffolds into `stubs/` (`make:job`, `make:listener --queued`, `make:notification`, `make:mail`) start with that choice written in. With RLS on, the queue runs jobs through Concierge's `RlsQueuedHandler` (the kit's name is a deprecated alias), which follows spatie's rule, unwrapping a mailable, notification, listener or broadcast as `multitenancy.queueable_to_job` does. A tenant-aware job runs in one transaction carrying the workspace spatie restored from its payload; queued with no workspace it fails in spatie (`CurrentTenantCouldNotBeDeterminedInTenantAwareJob`), and with no current tenant it **fails closed** (`rls_workspace_required`) before its middleware or `handle()` runs, also when Concierge's context still names a workspace. Any other job runs with no workspace id, also when it runs synchronously inside a workspace (`dispatchSync`, the sync queue), so protected tables show it nothing and refuse its inserts, and the kit's workspace models throw `workspace_required`. Use the admin connection explicitly for central work across workspaces.
- **Two connections.** The app's runtime connection logs in as a role with `NOBYPASSRLS` that owns no table. The admin connection logs in as the migrator, which owns the tables and (on most hosts) has `BYPASSRLS`. Migrations, seeders and operator tasks use the admin connection. The runtime role never gets a path to bypass, which is why the kit uses two connections rather than `SET ROLE`.

## Setup

1. **Connections** (`config/database.php`): keep the default `pgsql` connection as the runtime one, and add an admin connection with the migrator's credentials.

   ```php
   'pgsql' => [/* ... */ 'username' => env('DB_RUNTIME_USERNAME'), 'password' => env('DB_RUNTIME_PASSWORD')],
   'pgsql_admin' => [/* same host and database */ 'username' => env('DB_USERNAME'), 'password' => env('DB_PASSWORD')],
   ```

2. **The runtime role**, created once on the admin connection. Either use the command (the password is read from an environment variable, never an argument):

   ```sh
   DB_RUNTIME_PASSWORD=... php artisan kit:rls:role app_runtime --database=pgsql_admin
   ```

   or call the same helper from a migration that runs on the admin connection:

   ```php
   public function up(): void
   {
       \Tey\Kit\Features\Workspaces\Rls::grantRuntimeRole(env('DB_RUNTIME_USERNAME'), env('DB_RUNTIME_PASSWORD'));
   }
   ```

   The role is `LOGIN NOSUPERUSER NOBYPASSRLS NOINHERIT NOCREATEDB NOCREATEROLE`, with `SELECT, INSERT, UPDATE, DELETE` on every table in the schema and `USAGE, SELECT, UPDATE` on the sequences. `ALTER DEFAULT PRIVILEGES` grants the same on tables the migrator creates later. It gets no `TRUNCATE`, because `TRUNCATE` skips RLS. Running it again brings an existing role back to that shape.

3. **Turn it on**: `KIT_RLS=true`. The config keys are `kit.tenancy.rls.enabled`, `connection` (the runtime connection, null for the default), `admin_connection` (default `pgsql_admin`) and `except`.

4. **Protect the workspace tables** in migrations, run as the admin (`php artisan migrate --database=pgsql_admin`):

   ```php
   Schema::create('notes', function (Blueprint $table) { /* ... */ $table->foreignId('workspace_id')->index(); });
   Rls::protect('notes');
   // down(): Rls::unprotect('notes');
   ```

   **Grants after every migrate.** With RLS on, each `migrate` (also one with nothing to run) grants the runtime role every table and sequence again on the migrating connection, and sets that login's default privileges (`FOR ROLE current_user`) for the tables it creates later (`Rls::grantExisting()`). The role itself is never created or altered there, and it is skipped when the runtime connection logs in as the migrating login or the role does not exist yet. So a table made before the default privileges were in place, or by another login (an injected owner that changed), is granted by the deploy's own migrate: the once-only `kit:rls:role` is no longer the only line of defence. `kit:rls:role` also sets the default privileges of any other login that owns tables in the schema, where it may, and warns where it may not. A refused grant after migrate fails the migrate.

   `protect()` is idempotent, and it does nothing while RLS is off or the connection is not PostgreSQL. A table that existed before you turned RLS on needs a new migration that calls `protect()`. Lead any composite index with `workspace_id`.

5. **Preflight.** `php artisan kit:preflight` fails when RLS is on (PostgreSQL) and:
   - the runtime role is a superuser, has `BYPASSRLS`, or owns any table in the schema (an owner can turn RLS off);
   - the runtime connection is the admin connection;
   - a table with a `workspace_id` column lacks RLS, `FORCE` or the policy, and isn't listed in `kit.tenancy.rls.except`;
   - the runtime role lacks `SELECT, INSERT, UPDATE, DELETE` on a table, or `USAGE` on a sequence, in the schema (up to five named, with the count);
   - the runtime connection cannot be reached.

   `Rls::unprotected()` returns the same list of unprotected tables, for an architecture test.

6. **`kit:preflight`, and `/up` with `kit.health.deep`.** `/up` reads no table by default. The preflight, and `/up` once the app sets `kit.health.deep` (`KIT_HEALTH_DEEP`), read the kit's tables on the runtime connection with RLS on, and fail when the runtime role lacks `SELECT, INSERT, UPDATE, DELETE` on a table or `USAGE` on a sequence in the schema. Without RLS (or on SQLite) they read them on the default connection. A restore that leaves out the runtime role's grants makes every page a 500, so these checks report it too, until the next `migrate` grants them again.

## Backups and restores

Back up as a role with `BYPASSRLS` (on Neon, the injected owner, which has it through `neon_superuser`), never as a plain table owner. Under `FORCE ROW LEVEL SECURITY` the owner is held to the policy, and `pg_dump` sets no workspace:

- Run as the owner, `pg_dump` fails: "query would be affected by row-level security policy".
- Run as the owner with `--enable-row-security`, it **exits 0 and dumps no tenant row**. Each protected table's `COPY` is empty. Nothing in the output or the exit code says so.

Restore as the owner, then run `php artisan migrate` on the admin connection (or `kit:rls:role`), which grants the runtime role every table and sequence again. A restore with `--no-acl` or `--no-privileges`, or into a database where the runtime role didn't exist yet, leaves those grants out. Then run `php artisan kit:preflight`, which fails while any is still missing. `/up` doesn't notice by default, since it reads no table: set `kit.health.deep` to have it report down too.

## Shared tables (`except`)

Some tables have a `workspace_id` column but are read before a workspace is chosen, or hold rows for no workspace. They stay unprotected and are listed in `kit.tenancy.rls.except`:

- Concierge's membership tables (`workspace_memberships`, `membership_scopes`, `workspace_ownerships`, `member_invitations`, `owner_invitations`; Concierge 0.20 names), which admission reads before the workspace transaction starts;
- Concierge's support-session tables (`support_grants`, `support_sessions`, 0.14+), which an operator starts and ends a session from outside the workspace;
- the permission tables (`roles`, `model_has_roles`, `model_has_permissions`), whose team column is `workspace_id` and which hold global roles;
- `mcp_connection_workspaces` (0.76), the workspaces each MCP connection covers, which `/mcp` reads to choose the workspace a call runs in before entering it ([MCP workspaces](mcp-workspaces.md)).

The kit's other tables with a `workspace_id` column (`audit_events`, `kit_notes`, `workspace_entitlements`, `mcp_connections`, settings, MCP and delivery tables, and so on) have **not been verified under RLS**. Some are read outside a workspace, or keep rows whose `workspace_id` is null. Protect each one in your own migration once your app's paths are checked, or list it in `except`. The preflight lists every one you haven't decided on.

## Pitfalls

- **Silent zero-row writes.** An `UPDATE` or `DELETE` of another workspace's row affects 0 rows; it doesn't raise an error. Your 404s still come from app scoping. Only inserts and moves (`UPDATE ... SET workspace_id`) raise an error.
- **The outermost transaction.** A workspace request or job holds one transaction for its whole length. `DB::transaction()` inside it becomes a savepoint, which is fine. Code that calls `DB::commit()` early ends the transaction and loses the setting, so later queries see nothing. Streamed responses and slow external calls keep the transaction open, so move them to a job, or out of the workspace closure.
- **Errors rendered as responses.** The router turns a controller exception into a response before the transaction ends, so the transaction still commits. That matches running without RLS, where nothing was transactional. Use `DB::transaction()` in the action for all-or-nothing writes.
- **Seeders and tinker.** On the runtime connection, a seeder inserts nothing and fails the policy's check. Seed as the admin, or inside `Workspaces::run()`. Tinker on the default connection sees no workspace rows (failing closed). Operators use the admin connection explicitly, and that access should be audited.
- **Poolers (PgBouncer in transaction mode).** `SET LOCAL` inside a transaction is safe. Never use session-level `SET`, `SET ROLE` or `search_path` changes, and avoid SQL-level `PREPARE` (protocol-level prepared statements and PDO's emulated prepares are fine).
- **Advisory locks and LISTEN.** Session-scoped advisory locks (`pg_advisory_lock`, the database cache store's locks, `withoutOverlapping` and `onOneServer` on a database cache) and `LISTEN/NOTIFY` don't work through a transaction pooler: the next transaction may land on a different server connection. Use `pg_advisory_xact_lock` (released at commit) or Redis locks, and run `LISTEN` over a direct (non-pooled) connection.
- **Long-lived workers.** A queue worker or Octane process keeps one connection for many jobs or requests. That is safe only because every setting is `SET LOCAL`.
- **A custom queue handler.** RLS for jobs binds `Illuminate\Queue\CallQueuedHandler` to Concierge's `Tey\Concierge\Tenancy\RlsQueuedHandler`. An app that binds its own handler must extend that class instead.

## Laravel Cloud

Laravel Cloud's Serverless Postgres is Neon. From the documentation (not verified live):

- The injected `DB_USERNAME` is Neon's default role. It owns the tables (migrations run as it) and is a member of `neon_superuser`, which has `CREATEROLE` and, on projects created since August 2023, `BYPASSRLS`. Treat it as the **admin/migrator** connection and never as the runtime one.
- Cloud injects only that one set of credentials. Create the runtime role with `kit:rls:role` (or the migration above) on the injected user, then add `DB_RUNTIME_USERNAME` and `DB_RUNTIME_PASSWORD` as environment variables by hand, and point the default connection at them.
- The default `DB_HOST` is the direct endpoint. The `-pooler` hostname is PgBouncer in transaction mode, which you opt into by changing the host. Both work with the kit's `SET LOCAL` pattern. See the advisory lock and LISTEN caveats above before you switch.
- Before you rely on it, run on a non-production database: `select rolname, rolsuper, rolbypassrls, rolcreaterole from pg_roles where rolname = current_user;`, a trial `kit:rls:role`, and `kit:preflight` with the runtime credentials.
- `kit:rls:role` is safe to re-run here: on an existing role it alters only the attributes that differ from the runtime shape. Neon's owner may not run `ALTER ROLE ... NOSUPERUSER` even when the role already is not a superuser, so a re-run that changed nothing used to fail with "permission denied to alter role". A role that really is a superuser or bypasses RLS still gets the ALTER and fails loudly if the owner can't make it.
- If `CREATE ROLE` is refused, RLS cannot be enforced there: the only role has `BYPASSRLS`, and `FORCE` doesn't override that. `kit:preflight` fails in that setup, so leave RLS off and rely on app scoping.

## Coverage

`composer test:rls` (PostgreSQL only; CI runs it in the PostgreSQL job against a service container) covers:

- the runtime role command and its attributes, default privileges (also another table owner's, and the warning where they cannot be set), and the runtime role being refused `DISABLE ROW LEVEL SECURITY` and `TRUNCATE`;
- the policy helper and its idempotence;
- refusals with app scoping removed: select, update and delete across workspaces (0 rows), insert into and move to another workspace (errors);
- a missing setting, `SET LOCAL` leaving nothing behind, and nested `within()` (one for the workspace already set issues no `set_config`);
- a workspace request through `ResolveWorkspace`;
- the config handed to Concierge, one listener for the setting's cache, and Concierge's job runner;
- jobs run synchronously inside a workspace (one that isn't tenant-aware sees no workspace id) and a tenant-aware job with Concierge's context but no tenant (fails closed);
- queued jobs on the database queue: a tenant-aware job in its workspace and one without, an undeclared job with and without a workspace, a `NotTenantAware` job, the default on and the `tenant_aware_jobs` list, and Concierge's invitation jobs;
- the guard and `kit:preflight`'s RLS problems (superuser, `BYPASSRLS`, owner, unprotected table, admin as runtime, ungranted table and sequence);
- `/up` with `kit.health.deep` and the runtime role's table and sequence grants revoked: down, also when the default connection is the owner, and healthy again once the grants are back;
- the grants after every migrate: a table a second owner login created is granted by its next migrate (with nothing to run, then with a new table), and skipped when the runtime role is the migrating login or does not exist;
- `workspace_secrets` (protected by its own migration): forced RLS with the policy, and refused reads, updates and inserts across workspaces;
- the shared mail domain's kept local parts with `workspace_mail_identities` protected: a workspace that took another's old slug sees no other identity, still resolves to the platform address (`shared_mail_locals` holds no workspace id), keeps nothing on a send, and the unique index refuses it keeping the same local part;
- two runtime clients taking turns for 50 rounds, each through `within()` on its own connection: each transaction sees only its own workspace, and outside one neither sees any;
- the no-op on SQLite.

`composer test:switcher-rls` (PostgreSQL only, also in the PostgreSQL job) covers the shell's switcher on Inertia pages and its links (`GET /me/switcher`): the page reads only the workspace it shows, at the same queries with one workspace or five; the links read protected tables only inside their own workspace, also with one listed in `except` or a protected permission pivot; the tenant, permission team and RLS setting restored after each workspace, also when a check throws; and roles changed mid-request answered afresh.

The pooler job in CI runs both checks again through PgBouncer in transaction mode with one server connection per pool (`KIT_RLS_POOLER=pgbouncer`), where `test:rls` also asserts the two runtime clients really shared one backend: `SET LOCAL` carries no workspace from one client to the next. Rerunning by hand, restart PgBouncer between runs: the checks drop and recreate their roles, and a pooled backend keeps the old role's OID.

**Not covered:** Octane, Horizon or a long-running worker process, Laravel Cloud or Neon, Inertia pages under RLS other than the shell's switcher, MySQL, and the kit's own feature tables protected under RLS.
