<?php

namespace Tey\Kit\Features\SessionUi\Dashboard;

use RuntimeException;
use Tey\Kit\Features\Access\Access;
use Tey\Kit\Features\Core\Principal;
use Tey\Kit\Features\Core\Registry;
use Tey\Kit\Features\SessionUi\SessionUiRoutes;
use Tey\Kit\Features\SessionUi\UserState;
use Tey\Kit\Features\SessionUi\Welcome\Onboarding;
use Tey\Kit\Features\Workspaces\WorkspaceUrl;

/**
 * The dashboard's one setup banner (SetupWidget, drawn above the grid): how far the viewer is through the workspace's onboarding steps (for those who manage
 * its settings) plus their own (photo, timezone), the next one, and Continue setup. Dismiss hides it for this person in this workspace (`user_state`,
 * `setup.banner.dismissed`, holding the keys of the Settings → Setup rows failing then); afterwards it comes back only as an alert, for a manager, when a
 * workspace row starts failing that was not failing when they dismissed it. Setup stays in Settings and the welcome flow either way.
 */
final class SetupBanner
{
    public const DISMISSED = 'setup.banner.dismissed';

    /** @return array{mode: 'progress'|'alert', done: int, total: int, next: string|null, continue_url: string, alert: array{label: string, detail: string|null, url: string}|null}|null */
    public static function for(Principal $principal, int $workspace): ?array
    {
        // With the welcome flow off there is nowhere to continue: no banner, not even an alert (checked before anything else is read).
        if (! SessionUiRoutes::on('welcome')) {
            return null;
        }
        $manager = self::manager($principal);
        $state = UserState::get($principal->actorId, self::DISMISSED, $workspace);
        // The rows are run only after a dismiss, when only they can bring the banner back: each check runs in its own transaction, which empties the
        // request's memo (RequestMemo), so running them on every dashboard would repeat the page's other lookups.
        $failing = $manager && $state !== null ? self::failing($principal) : [];
        $seen = $state === null ? [] : (array) json_decode($state, true);
        $alert = array_values(array_filter($failing, fn (object $row): bool => ! in_array($row->key, $seen, true)))[0] ?? null;
        if ($alert !== null) {
            return ['mode' => 'alert', 'done' => 0, 'total' => 0, 'next' => null, 'continue_url' => '/welcome',
                'alert' => ['label' => $alert->label, 'detail' => $alert->fix ?? $alert->detail, 'url' => $alert->link['url'] ?? WorkspaceUrl::to($workspace, 'settings/setup', 'settings')]];
        }
        if ($state !== null) {
            return null;
        }
        $steps = $manager ? Onboarding::checklist($principal->actorId, $workspace, 'workspace') : [];
        $mine = Onboarding::checklist($principal->actorId, $workspace, 'person');
        $url = fn ($item): string => $item->action?->url ?? '/welcome';
        // Open workspace steps first, then the person's own (open or skipped), then the workspace steps they skipped.
        $left = [...array_map(fn ($item): array => [$item->label, $url($item)], array_filter($steps, fn ($item): bool => $item->state === 'pending')),
            ...array_map(fn ($item): array => [$item->label, $url($item)], array_filter($mine, fn ($item): bool => $item->state !== 'done')),
            ...array_map(fn ($item): array => [$item->label, $url($item)], array_filter($steps, fn ($item): bool => $item->state === 'skipped'))];
        if ($left === []) {
            return null;
        }
        $total = count($steps) + count($mine);

        // A manager continues in the welcome flow, which walks every open step; anyone else at their own first open step.
        return ['mode' => 'progress', 'done' => $total - count($left), 'total' => $total, 'next' => $left[0][0], 'continue_url' => $manager ? '/welcome' : $left[0][1], 'alert' => null];
    }

    /** Dismiss: remember the rows failing now, so only a new failure brings the banner back. Authorises as the dashboard does (dashboard.read). */
    public static function dismiss(Principal $principal, int $workspace): void
    {
        app(Access::class)->authorize($principal, 'dashboard.read');
        $failing = self::manager($principal) ? self::failing($principal) : [];
        UserState::set($principal->actorId, self::DISMISSED, (string) json_encode(array_map(fn (object $row): string => $row->key, $failing)), $workspace);
    }

    /**
     * Whether the workspace's steps and failing rows count: the workspace settings ability (settings.write with the settings feature, else members.manage) on
     * this principal's own grant, so a viewer, or an MCP connection granted dashboard.read alone, sees only the person's own steps. Only the kit's refusals
     * are a no (the person lacks it, the connection's grant doesn't cover it, or workspace.settings is off here); anything else (a database outage, say) is
     * thrown, and the widget shows its error card.
     */
    private static function manager(Principal $principal): bool
    {
        try {
            app(Access::class)->authorize($principal, app(Registry::class)->adopts('settings') ? 'settings.write' : 'members.manage');

            return true;
        } catch (RuntimeException $refused) {
            if (! in_array($refused->getMessage(), ['permission_denied', 'connection_denied', 'capability_unavailable', 'entitlement_unavailable', 'entitlement_required'], true)) {
                throw $refused;
            }

            return false;
        }
    }

    /** @return list<object> the SetupRow objects of the workspace's own Settings → Setup rows failing now; none without the settings feature, whose class is named only once it is adopted */
    private static function failing(Principal $principal): array
    {
        if (! app(Registry::class)->adopts('settings')) {
            return [];
        }

        return array_values(array_filter(app('Tey\\Kit\\Features\\Settings\\Setup\\Setup')->read($principal, appRows: false)['rows'], fn (object $row): bool => $row->state === 'failing'));
    }
}
