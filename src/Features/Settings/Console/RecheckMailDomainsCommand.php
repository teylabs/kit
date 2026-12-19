<?php

namespace Tey\Kit\Features\Settings\Console;

use Illuminate\Console\Command;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tey\Kit\Features\Settings\Mail\MailDomainUnavailable;
use Tey\Kit\Features\Settings\Mail\WorkspaceMailIdentity;
use Tey\Kit\Features\Workspaces\Workspaces;

/**
 * Re-checks custom sending domains that are not verified yet, so their status moves without a visit: every 10 minutes for 72 hours after the
 * domain was saved, then daily. Mail keeps the platform address until the provider says verified, as with Check now. Scheduled by the kit.
 *
 * Also reads the shared sending domain (`kit.mail_identity.shared_domain`) on the same pace, and daily once verified, so one that stops verifying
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

        return $checked->lte($now->copy()->subDay())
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
