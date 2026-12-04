<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Early-access requests from a public page: who asked, their answers to the app's own fields, whether they want updates, the page and whether the
// Turnstile check vouched for them. Platform data (no workspace_id, listed in kit.tenancy.rls.except); only operators read it. Expand-only. An app that
// already keeps the table (company, trade, crew_size, phone and notes columns) gets the missing columns, and those values copied into `answers`;
// nothing is dropped, except a `notify_id` column that is present and null on every row, which holds nothing.
return new class extends Migration
{
    private const LEGACY = ['company', 'trade', 'crew_size', 'phone', 'notes'];

    public function up(): void
    {
        if (! Schema::hasTable('early_access_requests')) {
            Schema::create('early_access_requests', function (Blueprint $t): void {
                $t->id();
                $t->string('name', 120);
                $t->string('email', 255)->nullable();
                $t->json('answers')->nullable();
                $t->boolean('wants_updates')->default(false);
                $t->string('source', 255)->nullable();
                $t->boolean('verified')->default(false);
                $t->timestamps();
                $t->index('created_at');
            });

            return;
        }
        $missing = fn (string $column): bool => ! Schema::hasColumn('early_access_requests', $column);
        Schema::table('early_access_requests', function (Blueprint $t) use ($missing): void {
            if ($missing('answers')) {
                $t->json('answers')->nullable();
            }
            if ($missing('wants_updates')) {
                $t->boolean('wants_updates')->default(false);
            }
            if ($missing('source')) {
                $t->string('source', 255)->nullable();
            }
            if ($missing('verified')) {
                $t->boolean('verified')->default(false);
            }
        });
        // The legacy columns stay; each is made nullable in its own type and length (read from the database, never narrowed) so new rows, which fill
        // answers instead, can be written.
        $legacy = array_values(array_filter(self::LEGACY, fn (string $column): bool => Schema::hasColumn('early_access_requests', $column)));
        foreach ([...$legacy, 'email'] as $column) {
            $this->nullable($column);
        }
        if ($legacy !== []) {
            DB::table('early_access_requests')->orderBy('id')->chunkById(200, function ($rows) use ($legacy): void {
                foreach ($rows as $row) {
                    $answers = json_decode((string) ($row->answers ?? ''), true);
                    $answers = is_array($answers) ? $answers : [];
                    foreach ($legacy as $column) {
                        $value = trim((string) ($row->{$column} ?? ''));
                        if ($value !== '' && ! isset($answers[$column])) {
                            $answers[$column] = $value;
                        }
                    }
                    DB::table('early_access_requests')->where('id', $row->id)->update(['answers' => json_encode($answers, JSON_THROW_ON_ERROR)]);
                }
            });
        }
        if (Schema::hasColumn('early_access_requests', 'notify_id') && ! DB::table('early_access_requests')->whereNotNull('notify_id')->exists()) {
            Schema::table('early_access_requests', function (Blueprint $t): void {
                $t->dropUnique(['notify_id']);
            });
            Schema::table('early_access_requests', function (Blueprint $t): void {
                $t->dropColumn('notify_id');
            });
        }
    }

    /** Drops NOT NULL from one column, keeping its type: ALTER on PostgreSQL and MySQL; on SQLite through the schema builder with the column's own type. */
    private function nullable(string $column): void
    {
        $info = collect(Schema::getColumns('early_access_requests'))->firstWhere('name', $column);
        if ($info === null || $info['nullable']) {
            return;
        }
        $driver = DB::connection()->getDriverName();
        if ($driver === 'pgsql') {
            DB::statement('ALTER TABLE early_access_requests ALTER COLUMN '.$column.' DROP NOT NULL');
        } elseif (in_array($driver, ['mysql', 'mariadb'], true)) {
            DB::statement('ALTER TABLE early_access_requests MODIFY '.$column.' '.$info['type'].' NULL');
        } else {
            // SQLite stores any length in any text column, so a text column narrows nothing.
            Schema::table('early_access_requests', fn (Blueprint $t) => $t->text($column)->nullable()->change());
        }
    }

    public function down(): void
    {
        // A table this migration found already there is the app's: down leaves it.
    }
};
