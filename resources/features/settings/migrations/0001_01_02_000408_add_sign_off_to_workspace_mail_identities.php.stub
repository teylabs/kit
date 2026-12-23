<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// A workspace's sign-off, which closes each of its mails, and its mailing address, given with its name at the foot of each. Null leaves both out, as before.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('workspace_mail_identities', function (Blueprint $t): void {
            $t->string('sign_off', 500)->nullable();
            $t->string('mailing_address', 500)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('workspace_mail_identities', function (Blueprint $t): void {
            $t->dropColumn(['sign_off', 'mailing_address']);
        });
    }
};
