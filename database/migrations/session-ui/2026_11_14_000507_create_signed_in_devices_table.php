<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const array COLUMNS = ['id', 'user_id', 'session_hash', 'session_id', 'browser', 'platform', 'ip_prefix', 'country', 'remembered', 'created_at', 'last_seen_at'];

    public function up(): void
    {
        // 0.23: one row per signed-in session, the person's own (never a workspace's), listed on /me/security on every session driver. The session id is
        // encrypted, and found by its HMAC; the user agent is kept only as its browser and platform, the IP only as its /24 or /48 (SignedInDevices).
        // 0.168: Concierge 0.16 creates this same table (concierge.devices), so a table with every one of these columns is kept, with its rows. Any
        // other table of this name (one of the app's own devices, say) is never taken over: the kit refuses, naming it.
        if (Schema::hasTable('signed_in_devices')) {
            if (array_diff(self::COLUMNS, Schema::getColumnListing('signed_in_devices')) === []) {
                return;
            }

            throw new RuntimeException('A signed_in_devices table already exists without the kit\'s columns, so the kit will not create its own: it never takes over an app\'s table. Rename the app\'s table, then migrate again.');
        }
        Schema::create('signed_in_devices', function (Blueprint $t): void {
            $t->id();
            // Null once signed out: the row is retired, keeping only its HMAC until that session would have expired (SignedInDevices::retire).
            $t->unsignedBigInteger('user_id')->nullable();
            $t->char('session_hash', 64)->unique();
            $t->text('session_id')->nullable();
            $t->string('browser', 40)->nullable();
            $t->string('platform', 40)->nullable();
            $t->string('ip_prefix', 45)->nullable();
            $t->char('country', 2)->nullable();
            $t->boolean('remembered')->default(false);
            $t->timestamp('created_at');
            $t->timestamp('last_seen_at');
            $t->index(['user_id', 'last_seen_at']);
            $t->index('last_seen_at');
        });
    }

    public function down(): void
    {
        // While another migration that creates signed_in_devices (Concierge's) is still recorded, the table is that migration's to drop.
        if (array_filter(app('migration.repository')->getRan(), fn (string $migration): bool => str_ends_with($migration, 'create_signed_in_devices_table') && $migration !== '2026_11_14_000507_create_signed_in_devices_table') !== []) {
            return;
        }
        Schema::dropIfExists('signed_in_devices');
    }
};
