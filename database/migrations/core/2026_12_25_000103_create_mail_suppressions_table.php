<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// "Stop these emails" (Tey\Kit\Mail\MailSuppressions): one row per sender and recipient address the reader stopped. A sender is its From address (lowercased)
// and the workspace the mail was sent for ('' for the platform's own), so on the platform's shared From address one workspace's stop never stops another's. The
// From name is not kept: a workspace's rename changes it, and a stop must hold. The mailer skips a guest or commercial send that matches all three. `workspace` is a scope label, not a tenant's row: a row names two email
// addresses and nothing a tenant owns, and only the mailer reads it, by the exact match, so no tenant ever lists another's (no `workspace_id`, no RLS).
return new class extends Migration
{
    private const array COLUMNS = ['id', 'sender', 'workspace', 'address', 'created_at'];

    public function up(): void
    {
        // A table of this name with exactly the kit's columns is the kit's own (kept, with its rows); any other (an app's bounce list, say) is never taken over.
        if (Schema::hasTable('mail_suppressions')) {
            if ($this->isKits()) {
                return;
            }

            throw new RuntimeException('A mail_suppressions table already exists without exactly the kit\'s columns ('.implode(', ', self::COLUMNS).'), so the kit will not create its own: it never takes over an app\'s table. Rename the app\'s table, then migrate again.');
        }
        Schema::create('mail_suppressions', function (Blueprint $t): void {
            $t->id();
            // 254: the longest address SMTP delivers (RFC 5321), which keeps the unique key inside MySQL's index limit.
            $t->string('sender', 254);
            $t->string('workspace', 64)->default('');
            $t->string('address', 254);
            $t->timestamp('created_at')->nullable();
            $t->unique(['sender', 'workspace', 'address']);
        });
    }

    public function down(): void
    {
        // Only the kit's own table goes: one of an app's, which up() refused, stays with its rows.
        if (Schema::hasTable('mail_suppressions') && $this->isKits()) {
            Schema::drop('mail_suppressions');
        }
    }

    private function isKits(): bool
    {
        $columns = Schema::getColumnListing('mail_suppressions');
        sort($columns);
        $kits = self::COLUMNS;
        sort($kits);

        return $columns === $kits;
    }
};
