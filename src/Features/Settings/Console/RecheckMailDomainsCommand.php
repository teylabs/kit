<?php

namespace Tey\Kit\Features\Settings\Console;

use Illuminate\Console\Command;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tey\Kit\Features\Core\SchedulePace;
use Tey\Kit\Features\Settings\Mail\MailDomainUnavailable;
use Tey\Kit\Features\Settings\Mail\WorkspaceMailIdentity;
use Tey\Kit\Features\Workspaces\Workspaces;

/**
 * Re-checks custom sending domains that are not verified yet, so their status moves without a visit: on each run for 72 hours after the domain
 * was saved, then daily. Mail keeps the platform address until the provider says verified, as with Check now. The kit schedules it only when
 * the app opts in with `kit.mail_identity.recheck` ('hourly' or 'daily'; null, the default, is off): saving a domain and Check now still check at once.
 *
 * Also reads the shared sending domain (`kit.mail_identity.shared_domain`) on the same runs, and daily once verified, so one that stops verifying
 * stops being sent from. It prints the shared domain's status, with its DNS records while it is not verified, and exits nonzero when the provider
 * could not read it.
 */
final class RecheckMailDomainsCommand extends Command
{
    public const FAST_MINUTES = 10;

    public const FAST_HOURS = 72;

    protected $signature = 'kit:mail-domains:recheck';

    protected $description = 'Re-check custom sending domains that are waiting for DNS';

    public static function schedule(Schedule $schedule): void
    {
        if (($pace = SchedulePace::of('kit.mail_identity.recheck')) !== null) {
            SchedulePace::apply($schedule->command('kit:mail-domains:recheck'), $pace)->withoutOverlapping()->onOneServer();
        }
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
        // A shared domain the provider could not read fails the run (its last state stands), so the scheduler's monitoring sees it.
        if (self::sharedDue() && ! $this->shared()) {
            return self::FAILURE;
        }

        return self::SUCCESS;
    }

    /** Whether the shared domain's next read is due: never read, else as a custom domain's, and daily once verified. */
    public static function sharedDue(): bool
    {
        if (trim((string) config('kit.mail_identity.shared_domain', '')) === '') {
            return false;
        }
        $state = WorkspaceMailIdentity::sharedState();
        if ($state === null || $state['checked_at'] === null) {
            return true;
        }
        $now = now();
        $checked = Date::parse($state['checked_at']);

        return $checked->lte(self::dayAgo($now))
            || ($state['status'] !== 'verified' && Date::parse($state['added_at'])->gte($now->copy()->subHours(self::FAST_HOURS)) && $checked->lte($now->copy()->subMinutes(self::FAST_MINUTES)));
    }

    /** Reads the shared domain and prints it; false when the provider could not be read. */
    private function shared(): bool
    {
        $domain = strtolower(trim((string) config('kit.mail_identity.shared_domain')));
        try {
            $state = WorkspaceMailIdentity::recheckShared();
        } catch (RuntimeException $error) {
            $reason = $error instanceof MailDomainUnavailable && $error->reason !== null ? ' The provider said: '.$error->reason : '';
            $this->error("Shared domain {$domain}: unreachable.{$reason}");

            return false;
        }
        $this->line("Shared domain {$domain}: {$state['status']}.");
        if ($state['status'] !== 'verified' && $state['records'] !== []) {
            $this->table(['Type', 'Name', 'Value', 'Priority', 'Status'], array_map(fn (array $r): array => [$r['type'] ?? '', $r['name'] ?? '', $r['value'] ?? '', $r['priority'] ?? '', $r['status'] ?? ''], $state['records']));
        }

        return true;
    }

    /** A day before `$now`, less 10 minutes: a daily run that starts a moment earlier than the last one still finds its row due, never skipping a day. */
    private static function dayAgo(\Carbon\CarbonInterface $now): \Carbon\CarbonInterface
    {
        return $now->copy()->subDay()->addMinutes(self::FAST_MINUTES);
    }

    /** Rows waiting for DNS whose next check is due: 10 minutes or more after the last one within 72 hours of the save, about a day after it later. */
    public static function due(): array
    {
        $now = now();

        return DB::table('workspace_mail_identities')
            ->where('from_mode', 'domain')->whereNotNull('domain')->whereIn('domain_status', ['pending', 'failed'])
            ->where(fn ($q) => $q->whereNull('checked_at')
                ->orWhere(fn ($q) => $q->where('domain_added_at', '>=', $now->copy()->subHours(self::FAST_HOURS))->where('checked_at', '<=', $now->copy()->subMinutes(self::FAST_MINUTES)))
                ->orWhere('checked_at', '<=', self::dayAgo($now)))
            ->orderBy('id')->get()->all();
    }
}
