<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// "Stop these emails" (Tey\Kit\Mail\MailSuppressions) matches a workspace's stop by the workspace and the address alone, whatever From address it was
// recorded under, so the mailer's lookup needs an index that leads with them: the unique key leads with `sender`. Existing rows are kept as they are and
// match under the new lookup. Only on the kit's own table (one with `workspace` and `address`), and only when no index already leads with both. On
// PostgreSQL the index is built concurrently, outside a transaction, so sends go on meanwhile; a half-built one of its name is built again. Additive:
// down() leaves the index (the table's own down() drops it with the table).
return new class extends Migration
{
    // CREATE INDEX CONCURRENTLY refuses to run in a transaction.
    public $withinTransaction = false;

    private const array COLUMNS = ['workspace', 'address'];

    public function up(): void
    {
        if (! Schema::hasTable('mail_suppressions') || ! Schema::hasColumns('mail_suppressions', self::COLUMNS)) {
            return;
        }
        $connection = Schema::getConnection();
        $pgsql = $connection->getDriverName() === 'pgsql';
        $name = strtolower($connection->getTablePrefix().'mail_suppressions_workspace_address_index');
        $grammar = $connection->getSchemaGrammar();
        $invalid = $pgsql ? array_column($connection->select('select c.relname as name from pg_index i join pg_class c on c.oid = i.indexrelid where i.indrelid = ?::regclass and not i.indisvalid', [$grammar->wrapTable('mail_suppressions')]), 'name') : [];
        foreach (Schema::getIndexes('mail_suppressions') as $index) {
            $leading = array_slice($index['columns'], 0, 2);
            sort($leading);
            if (! in_array($index['name'], $invalid, true) && ($leading === ['address', 'workspace'] || $index['name'] === $name)) {
                return;
            }
        }
        if (! $pgsql) {
            Schema::table('mail_suppressions', fn (Blueprint $t) => $t->index(self::COLUMNS, $name));

            return;
        }
        if (in_array($name, $invalid, true)) {
            $connection->statement('drop index concurrently if exists '.$grammar->wrap($name));
        }
        $connection->statement('create index concurrently if not exists '.$grammar->wrap($name).' on '.$grammar->wrapTable('mail_suppressions').' ('.$grammar->columnize(self::COLUMNS).')');
    }

    public function down(): void
    {
        // Nothing: one of the same name may be the host's own (up() keeps it), so dropping by name could take it.
    }
};
