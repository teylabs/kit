<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// 0.76: one connection, several workspaces. Each workspace a connection covers is a row here, with that workspace's scopes and its own revocation, so an
// owner revokes or narrows the connection in their workspace only. mcp_connections.workspace_id stays the connection's default workspace. Every existing
// connection gets one row, copied from its own workspace, scopes and revocation, so it keeps working unchanged. mcp_intents gains workspace_id, so one
// intent_key is its own in each workspace. Read before a workspace is entered (as mcp_connections is): listed in kit.tenancy.rls.except, not protected.
return new class extends Migration
{
    public function up(): void
    {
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
        // A connection whose workspace is gone (possible only where foreign keys were off) works nowhere, and gets no row.
        foreach (DB::table('mcp_connections')->whereIn('workspace_id', DB::table('workspaces')->select('id'))->orderBy('id')->get(['id', 'workspace_id', 'scopes', 'revoked_at']) as $row) {
            DB::table('mcp_connection_workspaces')->insert(['connection_id' => $row->id, 'workspace_id' => $row->workspace_id, 'scopes' => $row->scopes, 'added_via' => 'backfill', 'created_at' => now(), 'revoked_at' => $row->revoked_at]);
        }
        Schema::table('mcp_intents', function (Blueprint $t): void {
            $t->unsignedBigInteger('workspace_id')->nullable();
        });
        DB::table('mcp_intents')->update(['workspace_id' => DB::table('mcp_connections')->select('workspace_id')->whereColumn('mcp_connections.id', 'mcp_intents.connection_id')->limit(1)]);
        // The old unique index keeps the name it was made with (kit_mcp_intents_… before the 0.18 rename): found by its columns.
        $old = collect(Schema::getIndexes('mcp_intents'))->first(fn (array $index): bool => $index['unique'] && $index['columns'] === ['actor_id', 'connection_id', 'intent_key']);
        Schema::table('mcp_intents', function (Blueprint $t) use ($old): void {
            if ($old !== null) {
                // A unique constraint on PostgreSQL, an index elsewhere: dropUnique() drops either.
                $t->dropUnique($old['name']);
            }
            $t->unique(['actor_id', 'connection_id', 'workspace_id', 'intent_key']);
        });
    }

    public function down(): void
    {
        Schema::table('mcp_intents', function (Blueprint $t): void {
            $t->dropUnique(['actor_id', 'connection_id', 'workspace_id', 'intent_key']);
        });
        // Intents for the same key in other workspaces cannot share the old index: only the default workspace's are kept.
        DB::table('mcp_intents')->whereNotNull('workspace_id')->whereNotIn('id', DB::table('mcp_intents as i')->join('mcp_connections as c', 'c.id', '=', 'i.connection_id')->whereColumn('c.workspace_id', 'i.workspace_id')->select('i.id'))->delete();
        Schema::table('mcp_intents', function (Blueprint $t): void {
            $t->dropColumn('workspace_id');
            $t->unique(['actor_id', 'connection_id', 'intent_key']);
        });
        Schema::dropIfExists('mcp_connection_workspaces');
    }
};
