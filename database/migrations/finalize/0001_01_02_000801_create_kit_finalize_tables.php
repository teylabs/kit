<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// The finalize gate's records. A subject is named by its flow's alias and its key as a string, so a composite key (a tenant and a local number, say) fits;
// every row also carries the workspace, and every read is scoped to it.
return new class extends Migration
{
    private const COLUMNS = ['id', 'workspace_id', 'flow', 'subject_key', 'step', 'fingerprint', 'confirmed_by', 'channel', 'confirmed_at'];

    private const INDEX_COLUMNS = ['workspace_id', 'flow', 'subject_key', 'step', 'id'];

    public function up(): void
    {
        // Who confirmed a step, when, and the fingerprint of what they confirmed. A row is never updated: confirming again adds one, and a confirmation counts
        // only while its fingerprint equals the step's current one.
        if (Schema::hasTable('kit_finalize_confirmations')) {
            $this->finishConfirmations();
        } else {
            Schema::create('kit_finalize_confirmations', function (Blueprint $t): void {
                $t->id();
                $t->foreignId('workspace_id')->constrained();
                $t->string('flow', 64);
                $t->string('subject_key', 191);
                $t->string('step', 64);
                $t->string('fingerprint', 64);
                $t->unsignedBigInteger('confirmed_by');
                $t->string('channel', 16);
                $t->timestamp('confirmed_at');
                // Named, since the generated name (70 characters) is past MySQL's and MariaDB's limit of 64.
                $t->index(self::INDEX_COLUMNS, 'kit_finalize_confirmations_subject_step_index');
            });
        }
        // One row per finalization: who certified what (statement version and text hash, the gate's revision and a hash of the certified state) through which
        // channel, and, when it was undone, who undid it, when and why. A row is never deleted, so the history reads finalized, un-finalized, finalized.
        Schema::create('kit_finalizations', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('workspace_id')->constrained();
            $t->string('flow', 64);
            $t->string('subject_key', 191);
            $t->unsignedBigInteger('finalized_by');
            $t->timestamp('finalized_at');
            $t->string('channel', 16);
            $t->string('statement_version', 64);
            $t->string('statement_hash', 64);
            $t->string('revision', 64);
            $t->string('snapshot_hash', 64);
            $t->unsignedBigInteger('unfinalized_by')->nullable();
            $t->timestamp('unfinalized_at')->nullable();
            $t->string('unfinalized_channel', 16)->nullable();
            $t->text('unfinalize_reason')->nullable();
            $t->index(['workspace_id', 'flow', 'subject_key', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('kit_finalizations');
        Schema::dropIfExists('kit_finalize_confirmations');
    }

    /**
     * Before the index was named, MySQL and MariaDB refused its generated name (error 1059) after creating kit_finalize_confirmations and its foreign key,
     * and their DDL is not transactional: the table stayed, and the migration was not recorded. A rerun adds what that run did not. A table by this name
     * with other columns is not that one, and stops the migration.
     */
    private function finishConfirmations(): void
    {
        $columns = Schema::getColumnListing('kit_finalize_confirmations');
        if ($columns !== self::COLUMNS) {
            throw new RuntimeException('kit_finalize_confirmations already exists with the columns '.implode(', ', $columns).', not the ones this migration creates ('.implode(', ', self::COLUMNS).'). Drop or rename it, then migrate again.');
        }
        $foreign = collect(Schema::getForeignKeys('kit_finalize_confirmations'))->contains(fn (array $key): bool => $key['columns'] === ['workspace_id']);
        $index = collect(Schema::getIndexes('kit_finalize_confirmations'))->contains(fn (array $index): bool => $index['columns'] === self::INDEX_COLUMNS);
        Schema::table('kit_finalize_confirmations', function (Blueprint $t) use ($foreign, $index): void {
            if (! $foreign) {
                $t->foreign('workspace_id')->references('id')->on('workspaces');
            }
            if (! $index) {
                $t->index(self::INDEX_COLUMNS, 'kit_finalize_confirmations_subject_step_index');
            }
        });
    }
};
