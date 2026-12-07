<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// When the kit last heard from or wrote to the person: set when the request comes in and when an operator records contact
// (EarlyAccessRequest::recordContact). The retention prune (kit.early_access.retention_months) counts from it. Existing rows start at created_at.
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('early_access_requests', 'last_contacted_at')) {
            return;
        }
        Schema::table('early_access_requests', fn (Blueprint $t) => $t->timestamp('last_contacted_at')->nullable()->index());
        DB::table('early_access_requests')->whereNull('last_contacted_at')->update(['last_contacted_at' => DB::raw('created_at')]);
    }

    // Not dropped on rollback: an app's own table may have had the column before this ran, and its data is the app's.
    public function down(): void {}
};
