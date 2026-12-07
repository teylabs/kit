<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// 0.77: "Every workspace, including new ones" on the consent page. Null (every existing connection, and one approved for chosen workspaces) covers only its
// default and its mcp_connection_workspaces rows. Set, it holds the consented non-explicit scopes, and the connection also covers each workspace the person is an
// active member of that has no row for it; a row revoked there keeps it out.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('mcp_connections', function (Blueprint $t): void {
            $t->json('all_workspaces')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('mcp_connections', function (Blueprint $t): void {
            $t->dropColumn('all_workspaces');
        });
    }
};
