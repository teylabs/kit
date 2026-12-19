<?php

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The user model's table and key: the kit's configured user model, else the `users` auth provider's.
     *
     * @return array{string, string}
     */
    private function user(): array
    {
        /** @var class-string<Model> $class */
        $class = config('kit.models.user') ?? config('auth.providers.users.model');
        $model = new $class;

        return [$model->getTable(), $model->getKeyName()];
    }

    public function up(): void
    {
        [$table, $key] = $this->user();
        // A table Concierge 0.16 created (000507 kept it) has its foreign key already. It is kept when it is this one, to the user's key and
        // cascading; any other key on user_id is refused, before a row is touched.
        $existing = array_filter(Schema::getForeignKeys('signed_in_devices'), fn (array $foreign): bool => $foreign['columns'] === ['user_id']);
        $kept = array_filter($existing, fn (array $foreign): bool => $foreign['foreign_table'] === $table && $foreign['foreign_columns'] === [$key] && strtolower((string) $foreign['on_delete']) === 'cascade') !== [];
        if ($existing !== [] && ! $kept) {
            throw new RuntimeException('signed_in_devices already has a foreign key on user_id that is not to '.$table.'.'.$key.' with on delete cascade, so the kit will not add a second one. Point that key at '.$table.'.'.$key.', cascading on delete, then migrate again.');
        }
        // A person's signed-in devices go with their account, like the security log: a deleted user's rows are deleted. Rows left behind by a user already gone are cleared first.
        DB::table('signed_in_devices')->whereNotIn('user_id', DB::table($table)->select($key))->delete();
        if ($kept) {
            return;
        }
        Schema::table('signed_in_devices', function (Blueprint $t) use ($table, $key): void {
            $t->foreign('user_id')->references($key)->on($table)->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        // While another migration that creates signed_in_devices (Concierge's) is still recorded, the foreign key is that migration's.
        if (array_filter(app('migration.repository')->getRan(), fn (string $migration): bool => str_ends_with($migration, 'create_signed_in_devices_table') && $migration !== '2026_11_14_000507_create_signed_in_devices_table') !== []) {
            return;
        }
        Schema::table('signed_in_devices', function (Blueprint $t): void {
            $t->dropForeign(['user_id']);
        });
    }
};
