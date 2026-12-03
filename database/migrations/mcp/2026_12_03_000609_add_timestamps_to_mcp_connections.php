<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// 0.82: when a connection was made (created_at) and last changed (updated_at), so an app can show when an agent was connected; its access token's created_at
// resets on every refresh. Expand-only: two nullable columns, nothing dropped or renamed. New connections set them; an existing one takes created_at from its
// earliest `workspace.connection.approved` audit entry, written in the same transaction as the connection, and stays null without one. Not from its
// mcp_connection_workspaces rows: those 0.76 backfilled carry the time the migration ran. updated_at stays null on existing rows.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('mcp_connections', function (Blueprint $t): void {
            $t->timestamp('created_at')->nullable();
            $t->timestamp('updated_at')->nullable();
        });
        if (! Schema::hasTable('audit_events')) {
            return;
        }
        $first = [];
        DB::table('audit_events')->where('event', 'workspace.connection.approved')->orderBy('id')->select(['id', 'details', 'created_at'])->chunk(500, function ($events) use (&$first): void {
            foreach ($events as $event) {
                $id = json_decode((string) $event->details, true)['connection_id'] ?? null;
                if (is_int($id) && $event->created_at !== null && (! isset($first[$id]) || $event->created_at < $first[$id])) {
                    $first[$id] = $event->created_at;
                }
            }
        });
        foreach ($first as $id => $at) {
            DB::table('mcp_connections')->where('id', $id)->whereNull('created_at')->update(['created_at' => $at]);
        }
    }

    public function down(): void
    {
        Schema::table('mcp_connections', function (Blueprint $t): void {
            $t->dropColumn(['created_at', 'updated_at']);
        });
    }
};
