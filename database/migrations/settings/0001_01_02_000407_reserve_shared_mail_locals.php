<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// A local part kept on the shared sending domain (`shared_local`) is reserved: no other workspace may send from it, also once its slug spells it.
// `shared_mail_locals` lists the reserved local parts and nothing else (no workspace id), so a workspace can see every reservation under row-level
// security without seeing another workspace's mail identity. `shared_local` becomes unique (nulls allowed). A local part two workspaces kept stays with
// the one whose row is oldest (created_at, then id); the others lose it and fall back to their slug, which sends from the platform address while it
// spells a reserved local part. Run it as the owner (the admin/migrator connection), like the kit's other migrations.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shared_mail_locals', function (Blueprint $t): void {
            $t->string('local')->primary();
            $t->timestamp('created_at')->nullable();
        });
        $kept = [];
        $cleared = [];
        foreach (DB::table('workspace_mail_identities')->whereNotNull('shared_local')->orderBy('created_at')->orderBy('id')->get(['id', 'shared_local']) as $row) {
            if (isset($kept[$row->shared_local])) {
                $cleared[] = $row->id;
            } else {
                $kept[$row->shared_local] = true;
            }
        }
        foreach (array_chunk($cleared, 500) as $ids) {
            DB::table('workspace_mail_identities')->whereIn('id', $ids)->update(['shared_local' => null, 'updated_at' => now()]);
        }
        foreach (array_chunk(array_keys($kept), 500) as $locals) {
            DB::table('shared_mail_locals')->insert(array_map(fn ($local): array => ['local' => (string) $local, 'created_at' => now()], $locals));
        }
        Schema::table('workspace_mail_identities', function (Blueprint $t): void {
            $t->unique('shared_local');
        });
    }

    public function down(): void
    {
        Schema::table('workspace_mail_identities', function (Blueprint $t): void {
            $t->dropUnique(['shared_local']);
        });
        Schema::dropIfExists('shared_mail_locals');
    }
};
