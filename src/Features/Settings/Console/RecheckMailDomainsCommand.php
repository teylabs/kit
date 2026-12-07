<?php

namespace Tey\Kit\Features\Settings\Console;

use Illuminate\Console\Command;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tey\Kit\Features\Settings\Mail\WorkspaceMailIdentity;
use Tey\Kit\Features\Workspaces\Workspaces;

/**
 * Re-checks custom sending domains that are not verified yet, so their status moves without a visit: every 10 minutes for 72 hours after the
 * domain was saved, then daily. Mail keeps the platform address until the provider says verified, as with Check now. Scheduled by the kit.
 */
final class RecheckMailDomainsCommand extends Command
{
    public const FAST_MINUTES = 10;

    public const FAST_HOURS = 72;

    protected $signature = 'kit:mail-domains:recheck';

    protected $description = 'Re-check custom sending domains that are waiting for DNS';

    public static function schedule(Schedule $schedule): void
    {
        $schedule->command('kit:mail-domains:recheck')->everyTenMinutes()->withoutOverlapping()->onOneServer();
    }

    public function handle(): int
    {
        if (! Schema::hasTable('workspace_mail_identities')) {
            return self::SUCCESS;
        }
        $counts = ['checked' => 0, 'verified' => 0, 'unreachable' => 0];
        foreach (self::due() as $row) {
            try {
                $status = Workspaces::run((int) $row->workspace_id, function () use ($row): string {
                    return WorkspaceMailIdentity::recheck($row);
                });
            } catch (RuntimeException) {
                $counts['unreachable']++;

                continue;
            }
            $counts['checked']++;
            $counts['verified'] += $status === 'verified' ? 1 : 0;
        }
        $this->line("Checked {$counts['checked']}, verified {$counts['verified']}, unreachable {$counts['unreachable']}.");

        return self::SUCCESS;
    }

    /** Rows waiting for DNS whose next check is due: 10 minutes after the last one within 72 hours of the save, a day after it later. */
    public static function due(): array
    {
        $now = now();

        return DB::table('workspace_mail_identities')
            ->where('from_mode', 'domain')->whereNotNull('domain')->whereIn('domain_status', ['pending', 'failed'])
            ->where(fn ($q) => $q->whereNull('checked_at')
                ->orWhere(fn ($q) => $q->where('domain_added_at', '>=', $now->copy()->subHours(self::FAST_HOURS))->where('checked_at', '<=', $now->copy()->subMinutes(self::FAST_MINUTES)))
                ->orWhere('checked_at', '<=', $now->copy()->subDay()))
            ->orderBy('id')->get()->all();
    }
}
