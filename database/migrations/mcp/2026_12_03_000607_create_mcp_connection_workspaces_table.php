<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// 0.76: one connection, several workspaces. Each workspace a connection covers is a row here, with that workspace's scopes and its own revocation, so an
// owner revokes or narrows the connection in their workspace only. mcp_connections.workspace_id stays the connection's default workspace. Every existing
// connection gets one row, copied from its own workspace, scopes and revocation, so it keeps working unchanged. mcp_intents gains workspace_id, so one
// intent_key is its own in each workspace. Read before a workspace is entered (as mcp_connections is): listed in kit.tenancy.rls.except, not protected.
// The new unique index is named: the generated name is 65 characters, past MySQL's and MariaDB's 64, which refused it (error 1059) after the
// steps before it had run, since their DDL is not transactional. So up() skips each step that is already done, and a rerun after that failure finishes it.
// PostgreSQL cut the generated name to 63 and SQLite kept it whole: an app that ran this there keeps that name, and down() finds the index by its columns.
return new class extends Migration
{
    private const WORKSPACE_COLUMNS = ['id', 'connection_id', 'workspace_id', 'scopes', 'added_via', 'created_at', 'revoked_at', 'revoked_by'];

    private const INTENT_COLUMNS = ['actor_id', 'connection_id', 'workspace_id', 'intent_key'];

    public function up(): void
    {
        if (Schema::hasTable('mcp_connection_workspaces')) {
            // Left by a run that failed later on: trusted only with the columns it creates, so a table of another shape stops the migration.
            $columns = Schema::getColumnListing('mcp_connection_workspaces');
            if ($columns !== self::WORKSPACE_COLUMNS) {
                throw new RuntimeException('mcp_connection_workspaces already exists with the columns '.implode(', ', $columns).', not the ones this migration creates ('.implode(', ', self::WORKSPACE_COLUMNS).'). Drop or rename it, then migrate again.');
            }
        } else {
            Schema::create('mcp_connection_workspaces', function (Blueprint $t): void {
                $t->id();
                $t->foreignId('connection_id')->constrained('mcp_connections')->cascadeOnDelete();
                $t->foreignId('workspace_id')->constrained()->cascadeOnDelete();
                $t->json('scopes');
                $t->string('added_via', 20);
                $t->timestamp('created_at')->nullable();
                $t->timestamp('revoked_at')->nullable();
                $t->unsignedBigInteger('revoked_by')->nullable();
                $t->unique(['connection_id', 'workspace_id']);
                $t->index('workspace_id');
            });
        }
        // A connection whose workspace is gone (possible only where foreign keys were off) works nowhere, and gets no row; one backfilled already keeps its row.
        foreach (DB::table('mcp_connections')->whereIn('workspace_id', DB::table('workspaces')->select('id'))->whereNotIn('id', DB::table('mcp_connection_workspaces')->select('connection_id'))->orderBy('id')->get(['id', 'workspace_id', 'scopes', 'revoked_at']) as $row) {
            DB::table('mcp_connection_workspaces')->insert(['connection_id' => $row->id, 'workspace_id' => $row->workspace_id, 'scopes' => $row->scopes, 'added_via' => 'backfill', 'created_at' => now(), 'revoked_at' => $row->revoked_at]);
        }
        if (! Schema::hasColumn('mcp_intents', 'workspace_id')) {
            Schema::table('mcp_intents', function (Blueprint $t): void {
                $t->unsignedBigInteger('workspace_id')->nullable();
            });
        }
        DB::table('mcp_intents')->whereNull('workspace_id')->update(['workspace_id' => DB::table('mcp_connections')->select('workspace_id')->whereColumn('mcp_connections.id', 'mcp_intents.connection_id')->limit(1)]);
        // The old unique index keeps the name it was made with (kit_mcp_intents_… before the 0.18 rename): found by its columns.
        $old = $this->uniqueOn(['actor_id', 'connection_id', 'intent_key']);
        $new = $this->uniqueOn(self::INTENT_COLUMNS);
        Schema::table('mcp_intents', function (Blueprint $t) use ($old, $new): void {
            if ($old !== null) {
                // A unique constraint on PostgreSQL, an index elsewhere: dropUnique() drops either.
                $t->dropUnique($old);
            }
            if ($new === null) {
                $t->unique(self::INTENT_COLUMNS, 'mcp_intents_actor_connection_workspace_intent_unique');
            }
        });
    }

    public function down(): void
    {
        $new = $this->uniqueOn(self::INTENT_COLUMNS);
        Schema::table('mcp_intents', function (Blueprint $t) use ($new): void {
            if ($new !== null) {
                $t->dropUnique($new);
            }
        });
        // Intents for the same key in other workspaces cannot share the old index: only the default workspace's are kept.
        DB::table('mcp_intents')->whereNotNull('workspace_id')->whereNotIn('id', DB::table('mcp_intents as i')->join('mcp_connections as c', 'c.id', '=', 'i.connection_id')->whereColumn('c.workspace_id', 'i.workspace_id')->select('i.id'))->delete();
        Schema::table('mcp_intents', function (Blueprint $t): void {
            $t->dropColumn('workspace_id');
            $t->unique(['actor_id', 'connection_id', 'intent_key']);
        });
        Schema::dropIfExists('mcp_connection_workspaces');
    }

    /** The name of mcp_intents' unique index on exactly these columns, whatever it was named, or null. */
    private function uniqueOn(array $columns): ?string
    {
        return collect(Schema::getIndexes('mcp_intents'))->first(fn (array $index): bool => $index['unique'] && $index['columns'] === $columns)['name'] ?? null;
    }
};
