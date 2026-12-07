<?php

namespace Tey\Kit\Features\EarlyAccess\Console;

use Illuminate\Console\Command;
use Illuminate\Console\Scheduling\Schedule;
use Tey\Kit\Features\Core\Users;
use Tey\Kit\Features\EarlyAccess\Models\EarlyAccessRequest;

/**
 * Deletes early-access requests from people who never signed up, `kit.early_access.retention_months` after the last contact with them
 * (docs/early-access.md). An email's requests go together, counted from its latest last_contacted_at (created_at when unset); an email with a user account is never
 * pruned. Off until the setting is a positive number; then scheduled daily at 03:30. `--dry-run` only counts.
 */
class PruneCommand extends Command
{
    protected $signature = 'kit:early-access:prune {--dry-run : Count what would be deleted, delete nothing}';

    protected $description = 'Delete early-access requests past kit.early_access.retention_months from people who never signed up.';

    public static function months(): ?int
    {
        $months = config('kit.early_access.retention_months');

        return is_numeric($months) && (int) $months > 0 ? (int) $months : null;
    }

    public static function schedule(Schedule $schedule): void
    {
        if (self::months() !== null) {
            $schedule->command('kit:early-access:prune')->dailyAt('03:30')->withoutOverlapping()->onOneServer();
        }
    }

    /**
     * The ids the prune would delete now, or null when retention is off. Grouped by lowercased email; a group with no known date (no
     * last_contacted_at or created_at on any row) or a null email is kept. Accounts are read through the user model, on its own connection.
     * Built in steps, never one self-referencing DELETE, so MySQL takes it too.
     *
     * @return list<int>|null
     */
    public static function due(): ?array
    {
        $months = self::months();
        if ($months === null) {
            return null;
        }
        $cutoff = now()->subMonths($months);
        $stale = EarlyAccessRequest::query()->whereNotNull('email')
            ->selectRaw('lower(email) as e, max(coalesce(last_contacted_at, created_at)) as last')
            ->groupByRaw('lower(email)')->get()
            ->filter(fn ($g): bool => $g->last !== null && \Illuminate\Support\Carbon::parse($g->last)->lt($cutoff))
            ->pluck('e')->all();
        $user = Users::model();
        $ids = [];
        foreach (array_chunk($stale, 500) as $chunk) {
            $marks = implode(',', array_fill(0, count($chunk), '?'));
            $accounts = $user::query()->whereRaw("lower(email) in ({$marks})", $chunk)->pluck('email')->map(fn ($e) => mb_strtolower((string) $e))->all();
            $gone = array_values(array_diff($chunk, $accounts));
            if ($gone === []) {
                continue;
            }
            $marks = implode(',', array_fill(0, count($gone), '?'));
            array_push($ids, ...EarlyAccessRequest::query()->whereRaw("lower(email) in ({$marks})", $gone)->pluck('id')->map(fn ($id) => (int) $id)->all());
        }

        return $ids;
    }

    public function handle(): int
    {
        $due = self::due();
        if ($due === null) {
            $this->info('Retention is off (kit.early_access.retention_months is not set). Nothing deleted.');

            return self::SUCCESS;
        }
        $count = count($due);
        if ($this->option('dry-run')) {
            $this->info("{$count} early-access request(s) are past ".self::months().' months since the last contact and would be deleted.');

            return self::SUCCESS;
        }
        $deleted = 0;
        foreach (array_chunk($due, 500) as $chunk) {
            $deleted += EarlyAccessRequest::query()->whereKey($chunk)->delete();
        }
        $this->info("Deleted {$deleted} early-access request(s) past ".self::months().' months since the last contact.');

        return self::SUCCESS;
    }
}
