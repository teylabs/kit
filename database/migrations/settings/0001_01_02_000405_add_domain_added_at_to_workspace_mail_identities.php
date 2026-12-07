<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// When the workspace's current custom domain was saved: the background re-check checks a pending domain every 10 minutes for 72 hours after it, then daily.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('workspace_mail_identities', function (Blueprint $t): void {
            $t->timestamp('domain_added_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('workspace_mail_identities', function (Blueprint $t): void {
            $t->dropColumn('domain_added_at');
        });
    }
};
