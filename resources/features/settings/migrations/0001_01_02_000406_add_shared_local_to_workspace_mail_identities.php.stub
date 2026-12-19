<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// The local part a workspace's first mail from the shared sending domain went from (`<local>@<shared domain>`), kept so a later slug change never moves
// the address its recipients already know. Null until that first mail.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('workspace_mail_identities', function (Blueprint $t): void {
            $t->string('shared_local')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('workspace_mail_identities', function (Blueprint $t): void {
            $t->dropColumn('shared_local');
        });
    }
};
