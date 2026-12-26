<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Tey\Kit\Features\Core\Kit;

// Foreign keys the kit's and Concierge's migrations declared without an index. PostgreSQL and SQLite never index a foreign key themselves (MySQL and
// MariaDB always do, so this adds nothing there), so each delete of a workspace, user, membership or connection scanned the table that points at it.
// Each feature with such keys indexes its own tables in its own migration, so a feature turned on later gets its indexes when its migrations run.
// One index per key, by its table's name today (a domain table an app adopted under its own name is found through kit.tables and kit.models), and only
// where the table and its columns exist and no index already covers the key: one whose leading columns are the key's, or a unique one on a leading part
// of it. A half-built index of its own name (a cut-off concurrent build) is built again. No table is rewritten: PostgreSQL builds each index
// concurrently, outside a transaction, so writes go on meanwhile (the build waits for transactions older than it to end); MySQL and MariaDB add a
// secondary index in place. Additive: down() leaves the indexes.
return new class extends Migration
{
    // CREATE INDEX CONCURRENTLY refuses to run in a transaction.
    public $withinTransaction = false;

    /**
     * [kit table key or null, table, key columns]: workspaces' tables (role_has_permissions is spatie/laravel-permission's, created by workspaces' 000201),
     * then Concierge's, which need workspaces and run after the kit's (an app publishes them once it has workspaces).
     */
    private const array KEYS = [
        [null, 'role_has_permissions', ['role_id']],
        [null, 'tags', ['workspace_id']],
        [null, 'taggables', ['workspace_id']],
        [null, 'flag_dismissals', ['workspace_id']],
        [null, 'member_invitations', ['inviter_id']],
        [null, 'member_invitations', ['accepted_by_id']],
        [null, 'member_invitations', ['accepted_membership_id']],
        [null, 'member_invitations', ['revoked_by_id']],
        [null, 'membership_scopes', ['invitation_id']],
        [null, 'membership_scopes', ['invited_by_id']],
        [null, 'membership_scopes', ['revoked_by_id']],
        [null, 'owner_invitations', ['workspace_id']],
        [null, 'owner_invitations', ['inviter_id']],
        [null, 'owner_invitations', ['accepted_by_id']],
        [null, 'owner_invitations', ['revoked_by_id']],
        [null, 'support_grants', ['user_id']],
        [null, 'support_grants', ['revoked_by_id']],
        [null, 'support_sessions', ['workspace_id']],
        [null, 'support_sessions', ['user_id']],
        [null, 'support_sessions', ['operator_id']],
        [null, 'user_statuses', ['invitation_id']],
        [null, 'user_statuses', ['deactivated_by_id']],
        [null, 'workspace_memberships', ['invitation_id']],
        [null, 'workspace_memberships', ['suspended_by_id']],
        [null, 'workspace_memberships', ['removed_by_id']],
        [null, 'workspace_ownerships', ['previous_membership_id']],
    ];

    public function up(): void
    {
        $pgsql = Schema::getConnection()->getDriverName() === 'pgsql';
        foreach (self::KEYS as [$key, $table, $columns]) {
            $table = $this->table($key, $table);
            if ($table === 'role_has_permissions') {
                $table = config('permission.table_names.role_has_permissions') ?: $table;
                $columns = [config('permission.column_names.role_pivot_key') ?: 'role_id'];
            }
            if (! Schema::hasTable($table) || ! Schema::hasColumns($table, $columns)) {
                continue;
            }
            $name = $this->name($table, $columns);
            $invalid = $pgsql ? $this->invalid($table) : [];
            $indexes = array_filter(Schema::getIndexes($table), fn (array $index): bool => ! in_array($index['name'], $invalid, true));
            if ($this->covered($indexes, $columns) || in_array($name, array_column($indexes, 'name'), true)) {
                continue;
            }
            if (! $pgsql) {
                Schema::table($table, fn (Blueprint $t) => $t->index($columns, $name));

                continue;
            }
            $grammar = Schema::getConnection()->getSchemaGrammar();
            if (in_array($name, $invalid, true)) {
                Schema::getConnection()->statement('drop index concurrently if exists '.$grammar->wrap($name));
            }
            Schema::getConnection()->statement('create index concurrently if not exists '.$grammar->wrap($name).' on '.$grammar->wrapTable($table).' ('.$grammar->columnize($columns).')');
        }
    }

    public function down(): void
    {
        // Nothing: nothing records which indexes up() built, and one of the same name may be the host's own (up() keeps it), so dropping by name could take it.
    }

    /** A domain table under the name the app gave it (kit.tables, kit.models); the kit's own name while its feature is off. */
    private function table(?string $key, string $default): string
    {
        if ($key === null) {
            return $default;
        }
        try {
            return Kit::table($key);
        } catch (RuntimeException $error) {
            if (str_starts_with($error->getMessage(), 'Unknown kit table: ')) {
                return $default;
            }

            throw $error;
        }
    }

    /** Laravel's own name for the index, the connection's table prefix included, cut to fit MySQL's and MariaDB's 64 characters and PostgreSQL's 63 when the name is long. */
    private function name(string $table, array $columns): string
    {
        $name = strtolower(str_replace(['-', '.'], '_', Schema::getConnection()->getTablePrefix().$table.'_'.implode('_', $columns).'_index'));

        return strlen($name) <= 63 ? $name : substr($name, 0, 54).'_'.substr(sha1($name), 0, 8);
    }

    /** @param  list<array{name: string, columns: list<string>, unique: bool}>  $indexes */
    private function covered(array $indexes, array $columns): bool
    {
        foreach ($indexes as $index) {
            $leading = array_slice($index['columns'], 0, count($columns));
            sort($leading);
            $sorted = $columns;
            sort($sorted);
            if ($leading === $sorted || ($index['unique'] && array_slice($columns, 0, count($index['columns'])) === $index['columns'])) {
                return true;
            }
        }

        return false;
    }

    /** @return list<string> the table's indexes PostgreSQL left invalid (a concurrent build that was cut off) */
    private function invalid(string $table): array
    {
        $grammar = Schema::getConnection()->getSchemaGrammar();

        return array_column(Schema::getConnection()->select('select c.relname as name from pg_index i join pg_class c on c.oid = i.indexrelid where i.indrelid = ?::regclass and not i.indisvalid', [$grammar->wrapTable($table)]), 'name');
    }
};
