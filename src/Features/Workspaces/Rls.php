<?php

namespace Tey\Kit\Features\Workspaces;

use Closure;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use RuntimeException;
use Tey\Concierge\Tenancy\Rls as ConciergeRls;
use Throwable;

/**
 * PostgreSQL row-level security: a second tenant lock under the app's own workspace scoping. Opt-in (`kit.tenancy.rls.enabled`) and PostgreSQL only;
 * on any other driver every method here is a no-op and nothing is enforced by the database.
 *
 * A protected table carries the policy `workspace_id = the transaction's kit.workspace_id`. The id is set only with `set_config(..., true)` (SET LOCAL)
 * inside a transaction, never for the session, so it ends with the transaction and cannot reach the next request or job on a reused or pooled
 * connection. With no id set, a protected table shows no rows and refuses every insert.
 *
 * At run time this is Concierge's Rls (Tey\Concierge\Tenancy\Rls): WorkspacesProvider gives it `kit.tenancy.rls` (as `concierge.tenancy.rls`, with
 * this setting and policy name), so the transaction setting has one cache and Concierge's provider is its one listener. The migration helpers, the
 * guard and the preflight stay the kit's: they report Concierge's own tables too unless `except` lists them, and protect() runs on the migration's
 * connection.
 */
final class Rls
{
    /** The transaction setting the policies read. */
    public const SETTING = 'kit.workspace_id';

    /** The policy's name on the protected tables. */
    public const POLICY = 'kit_workspace';

    /** The policy's name on the flag and tag tables (`tags`, `taggables`, `flag_dismissals`), which carry no kit name in the schema. */
    public const ISOLATION = 'workspace_isolation';

    /** Whether RLS is on and the runtime connection is PostgreSQL. */
    public static function enabled(): bool
    {
        return ConciergeRls::enabled();
    }

    /** The runtime (app) connection: NOBYPASSRLS, not the tables' owner. */
    public static function connection(): string
    {
        return ConciergeRls::connection();
    }

    /**
     * Runs `$fn` with the workspace id set for the transaction. Outside a transaction it opens one around `$fn` (a request-wide or job-wide
     * transaction); inside one it sets the id for the rest of `$fn` and puts the previous value back afterwards, also when `$fn` throws.
     * Off, or on another driver, it just runs `$fn`.
     *
     * @template T
     *
     * @param  Closure(): T  $fn
     * @return T
     */
    public static function within(int $workspaceId, Closure $fn): mixed
    {
        return ConciergeRls::within($workspaceId, $fn);
    }

    /** The workspace id the current transaction carries, or null (none set, RLS off, or another driver). */
    public static function current(): ?int
    {
        return ConciergeRls::current();
    }

    /**
     * Migration helper, run after the table exists: enables and forces row-level security on `$table` and (re)creates the workspace policy. Idempotent.
     * A no-op while RLS is off or the migration connection is not PostgreSQL. Run migrations as the owner (the migrator/admin connection).
     */
    public static function protect(string $table, string $column = 'workspace_id', string $policy = self::POLICY): void
    {
        $db = DB::connection();
        if (! config('kit.tenancy.rls.enabled', false) || $db->getDriverName() !== 'pgsql') {
            return;
        }
        $t = self::identifier($table);
        $c = self::identifier($column);
        $match = $c.' = nullif(current_setting(\''.self::SETTING.'\', true), \'\')::bigint';
        $db->statement('alter table '.$t.' enable row level security');
        $db->statement('alter table '.$t.' force row level security');
        $db->statement('drop policy if exists '.self::identifier($policy).' on '.$t);
        $db->statement('create policy '.self::identifier($policy).' on '.$t.' using ('.$match.') with check ('.$match.')');
    }

    /** The reverse of protect(), for a migration's down(). */
    public static function unprotect(string $table, string $policy = self::POLICY): void
    {
        $db = DB::connection();
        if ($db->getDriverName() !== 'pgsql') {
            return;
        }
        $t = self::identifier($table);
        $db->statement('drop policy if exists '.self::identifier($policy).' on '.$t);
        $db->statement('alter table '.$t.' no force row level security');
        $db->statement('alter table '.$t.' disable row level security');
    }

    /**
     * The guard: tables in the current schema with a workspace_id column that lack RLS, FORCE or the policy, less `kit.tenancy.rls.except`.
     *
     * @return list<string>
     */
    public static function unprotected(?string $connection = null, string $column = 'workspace_id'): array
    {
        $db = DB::connection($connection ?? self::connection());
        if ($db->getDriverName() !== 'pgsql') {
            return [];
        }
        $rows = $db->select(<<<'SQL'
            select c.relname as name from pg_class c join pg_namespace n on n.oid = c.relnamespace
            where c.relkind in ('r', 'p') and n.nspname = current_schema()
              and exists (select 1 from pg_attribute a where a.attrelid = c.oid and a.attname = ? and not a.attisdropped)
              and not (c.relrowsecurity and c.relforcerowsecurity and exists (select 1 from pg_policy p where p.polrelid = c.oid and p.polname in (?, ?)))
            order by c.relname
            SQL, [$column, self::POLICY, self::ISOLATION]);
        $except = (array) config('kit.tenancy.rls.except', []);

        return array_values(array_filter(array_map(fn (object $row): string => (string) $row->name, $rows), fn (string $name): bool => ! in_array($name, $except, true)));
    }

    /**
     * Why RLS is not enforced as configured, for the preflight; empty when it is, or when it is off. Fails closed: a runtime role that is a superuser,
     * has BYPASSRLS or owns a table in the schema, an unprotected workspace table, or a runtime connection that cannot be reached is each a problem.
     *
     * @return list<string>
     */
    public static function problems(): array
    {
        if (! config('kit.tenancy.rls.enabled', false)) {
            return [];
        }
        $name = self::connection();
        if (self::driver($name) !== 'pgsql') {
            return [];
        }
        if ($name === config('kit.tenancy.rls.admin_connection')) {
            return ['the runtime connection '.$name.' is the admin connection: the app would run as the migrator'];
        }
        try {
            $db = DB::connection($name);
            $role = $db->selectOne('select current_user as name, rolsuper as super, rolbypassrls as bypass from pg_roles where rolname = current_user');
            $owned = $db->select('select tablename from pg_tables where schemaname = current_schema() and tableowner = current_user order by tablename');
            $unprotected = self::unprotected($name);
            $ungranted = self::ungranted($db);
        } catch (Throwable $error) {
            return ['the runtime connection '.$name.' cannot be checked ('.get_class($error).')'];
        }
        $problems = [];
        if ($role->super) {
            $problems[] = 'the runtime role '.$role->name.' is a superuser, which bypasses RLS';
        }
        if ($role->bypass) {
            $problems[] = 'the runtime role '.$role->name.' has BYPASSRLS';
        }
        if ($owned !== []) {
            $problems[] = 'the runtime role '.$role->name.' owns '.implode(', ', array_map(fn (object $row): string => $row->tablename, $owned)).' (an owner can turn RLS off)';
        }
        if ($unprotected !== []) {
            $problems[] = 'workspace tables without the RLS policy: '.implode(', ', $unprotected).' (protect them with Rls::protect() in a migration, or list them in kit.tenancy.rls.except)';
        }
        foreach (['r' => ['tables', 'SELECT, INSERT, UPDATE and DELETE'], 'S' => ['sequences', 'USAGE']] as $kind => [$noun, $privileges]) {
            $names = array_map(fn (object $row): string => $row->name, array_values(array_filter($ungranted, fn (object $row): bool => ($kind === 'r' ? in_array($row->kind, ['r', 'p'], true) : $row->kind === 'S'))));
            if ($names !== []) {
                $problems[] = 'the runtime role '.$role->name.' lacks '.$privileges.' on '.count($names).' '.$noun.': '.implode(', ', array_slice($names, 0, 5)).(count($names) > 5 ? ', …' : '')
                    .' (php artisan migrate on the admin connection grants them again, as does kit:rls:role)';
            }
        }

        return $problems;
    }

    /**
     * The tables (kind `r` or `p`) and sequences (`S`) in the current schema that `$db`'s login cannot use: SELECT, INSERT, UPDATE and DELETE, or USAGE.
     * has_table_privilege() with a list is true for any one of them, so each privilege is asked alone. For the preflight, and for /up (HealthChecks).
     *
     * @return list<object{name: string, kind: string}>
     */
    public static function ungranted(Connection $db): array
    {
        return array_values($db->select("select c.relname as name, c.relkind as kind from pg_class c join pg_namespace n on n.oid = c.relnamespace where n.nspname = current_schema() and ((c.relkind in ('r', 'p') and not (has_table_privilege(c.oid, 'SELECT') and has_table_privilege(c.oid, 'INSERT') and has_table_privilege(c.oid, 'UPDATE') and has_table_privilege(c.oid, 'DELETE'))) or (c.relkind = 'S' and not has_sequence_privilege(c.oid, 'USAGE'))) order by c.relkind, c.relname"));
    }

    /**
     * Creates the runtime role, or brings an existing one back to the runtime shape, on the current (admin) connection: LOGIN, NOSUPERUSER, NOBYPASSRLS,
     * NOINHERIT, no CREATEDB or CREATEROLE; DML on every table in the schema (no TRUNCATE, which skips RLS) and the sequences, now and, through
     * ALTER DEFAULT PRIVILEGES, for tables the current role creates later, and those another login that owns tables here creates, where this login may.
     * A null password leaves an existing role's password alone.
     *
     * @return list<string> warnings: the table owners whose default privileges could not be set
     */
    public static function grantRuntimeRole(string $role, ?string $password, ?Connection $db = null): array
    {
        $db ??= DB::connection();
        if ($db->getDriverName() !== 'pgsql') {
            throw new RuntimeException('The runtime role is PostgreSQL only.');
        }
        $r = self::identifier($role);
        $current = $db->selectOne('select rolcanlogin, rolsuper, rolbypassrls, rolinherit, rolcreatedb, rolcreaterole from pg_roles where rolname = ?', [$role]);
        if ($current === null && ($password === null || $password === '')) {
            throw new InvalidArgumentException('A new runtime role needs a password.');
        }
        // An existing role is altered only where it differs from the runtime shape: on a host whose owner is not a superuser (Neon, Laravel Cloud),
        // ALTER ROLE ... NOSUPERUSER is refused even when nothing would change, so a re-run must not issue it. A role that really is a superuser or
        // bypasses RLS still gets the ALTER, and fails loudly if this connection may not make it.
        $want = ['rolcanlogin' => 'login', 'rolsuper' => 'nosuperuser', 'rolbypassrls' => 'nobypassrls', 'rolinherit' => 'noinherit', 'rolcreatedb' => 'nocreatedb', 'rolcreaterole' => 'nocreaterole'];
        $options = $current === null
            ? array_values($want)
            : array_values(array_filter($want, fn (string $option, string $column): bool => (bool) $current->{$column} !== ($column === 'rolcanlogin'), ARRAY_FILTER_USE_BOTH));
        if ($password !== null && $password !== '') {
            $options[] = 'password '.$db->getPdo()->quote($password);
        }
        if ($current === null || $options !== []) {
            $db->statement(($current === null ? 'create role ' : 'alter role ').$r.' '.implode(' ', $options));
        }
        $schema = (string) $db->selectOne('select current_schema() as name')->name;
        self::grant($db, $r, self::identifier($schema));
        // The tables may belong to a login other than this one (an owner Laravel Cloud injects, a migrator that changed): its default privileges are the
        // ones its new tables get, so they are set too where this login may (a member of that role, or a superuser). Refused, it warns and goes on.
        $warnings = [];
        $owners = $db->select('select distinct tableowner as name from pg_tables where schemaname = ? and tableowner not in (current_user, ?) order by tableowner', [$schema, $role]);
        foreach ($owners as $owner) {
            try {
                $db->transaction(function () use ($db, $owner, $r, $schema): void {
                    foreach (['select, insert, update, delete on tables', 'usage, select, update on sequences'] as $grant) {
                        $db->statement('alter default privileges for role '.self::identifier($owner->name).' in schema '.self::identifier($schema).' grant '.$grant.' to '.$r);
                    }
                });
            } catch (Throwable $error) {
                $warnings[] = 'the tables here belong to '.$owner->name.', whose default privileges this login may not set ('.trim(strtok($error->getMessage(), "\n")).'): its new tables are granted only when the migrate that creates them ends';
            }
        }

        return $warnings;
    }

    /**
     * Grants an existing runtime role every table and sequence in the schema and sets the current role's default privileges for its later tables, on the
     * current (admin) connection; the role itself is never created or altered. Runs after every migrate (RuntimeGrants), so a table made by another login,
     * or before the role's default privileges were in place, is granted by the next deploy. Idempotent. Skipped, returning false, off PostgreSQL, when
     * the runtime role is the login running it, or when no such role exists.
     */
    public static function grantExisting(string $role, ?Connection $db = null): bool
    {
        $db ??= DB::connection();
        if ($db->getDriverName() !== 'pgsql' || $role === '') {
            return false;
        }
        $state = $db->selectOne('select current_user as login, current_schema() as schema, exists (select 1 from pg_roles where rolname = ?) as found', [$role]);
        if ($state->login === $role || ! $state->found) {
            return false;
        }
        self::grant($db, self::identifier($role), self::identifier((string) $state->schema));

        return true;
    }

    /** DML (no TRUNCATE) on every table and the sequences in the schema, and the current role's default privileges for the ones it creates later. */
    private static function grant(Connection $db, string $role, string $schema): void
    {
        $db->statement('grant usage on schema '.$schema.' to '.$role);
        $db->statement('grant select, insert, update, delete on all tables in schema '.$schema.' to '.$role);
        $db->statement('grant usage, select, update on all sequences in schema '.$schema.' to '.$role);
        $db->statement('alter default privileges for role current_user in schema '.$schema.' grant select, insert, update, delete on tables to '.$role);
        $db->statement('alter default privileges for role current_user in schema '.$schema.' grant usage, select, update on sequences to '.$role);
    }

    /** Drops Concierge's remembered setting for `$db`. */
    public static function forget(Connection $db): void
    {
        ConciergeRls::forget($db);
    }

    /** Whether a statement that just ran may have changed the setting behind Rls's back. */
    public static function touches(string $sql): bool
    {
        return ConciergeRls::touches($sql);
    }

    private static function driver(string $connection): ?string
    {
        $driver = config('database.connections.'.$connection.'.driver');

        return is_string($driver) ? $driver : null;
    }

    private static function identifier(string $name): string
    {
        if (preg_match('/^[A-Za-z_][A-Za-z0-9_]{0,62}$/', $name) !== 1) {
            throw new InvalidArgumentException('Not a plain identifier: '.$name);
        }

        return '"'.$name.'"';
    }
}
