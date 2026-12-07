<?php

namespace Tey\Kit\Features\Settings\Integrations\SessionUi;

use RuntimeException;
use Tey\Kit\Features\Access\Access;
use Tey\Kit\Features\Core\Data\Action;
use Tey\Kit\Features\Core\Principal;
use Tey\Kit\Features\Core\Registry;
use Tey\Kit\Features\Settings\Setup\SettingFix;
use Tey\Kit\Features\Settings\Setup\Setup;
use Tey\Kit\Features\SessionUi\UserState;
use Tey\Kit\Features\Workspaces\Workspaces;
use Tey\Kit\Features\Workspaces\WorkspaceUrl;

/** What Blockers and Suggestions share: the named rows with a fix at one level that are not ok now, each as a SettingFix for this principal. */
final class SettingFixes
{
    public const DISMISSED = 'settings.suggestion.dismissed.';

    /**
     * @param  list<string>  $keys
     * @return array<string, SettingFix>
     */
    public static function at(string $level, array $keys, Principal $principal): array
    {
        $registry = app(Registry::class);
        $keys = array_values(array_filter($keys, fn (string $key): bool => ($registry->setupFix($key)['level'] ?? null) === $level));
        if ($level === 'suggestion') {
            $workspace = (int) Workspaces::required()->getKey();
            $keys = array_values(array_filter($keys, fn (string $key): bool => ! UserState::has($principal->actorId, self::DISMISSED.$key, $workspace)));
        }
        $items = [];
        foreach (app(Setup::class)->only($keys) as $key => $row) {
            // ok and na are never shown; info never stops work, so it is a suggestion's state but never a blocker's.
            if (in_array($row->state, $level === 'blocker' ? ['ok', 'info', 'na'] : ['ok', 'na'], true)) {
                continue;
            }
            $items[$key] = self::item($registry->setupFix($key), $row, $principal);
        }

        return $items;
    }

    /** Whether the principal may use the fix: its ability in this workspace, on the principal's own grant. Only the kit's refusals are a no. */
    public static function allowed(Principal $principal, string $ability): bool
    {
        try {
            app(Access::class)->authorize($principal, $ability);

            return true;
        } catch (RuntimeException $refused) {
            if (! in_array($refused->getMessage(), ['permission_denied', 'connection_denied', 'capability_unavailable', 'entitlement_unavailable', 'entitlement_required'], true)) {
                throw $refused;
            }

            return false;
        }
    }

    /** The fix's button: the modal route for a form fix, else the row's link; null when the row has neither. */
    public static function action(array $fix, ?array $link): ?Action
    {
        if ($fix['form'] !== null) {
            return new Action($fix['label'], WorkspaceUrl::to((int) Workspaces::required()->getKey(), 'settings/fix/'.$fix['key'], 'settings'), 'get', key: 'fix', intent: 'dialog');
        }

        return $link === null ? null : new Action($fix['label'], $link['url'], 'get', key: 'fix');
    }

    private static function item(array $fix, object $row, Principal $principal): SettingFix
    {
        $may = self::allowed($principal, $fix['ability']);
        $suggestion = $fix['level'] === 'suggestion';
        $workspace = (int) Workspaces::required()->getKey();

        return new SettingFix(
            $fix['key'],
            $row->fix ?? $row->detail,
            $row->state,
            $fix['level'],
            $suggestion,
            $may ? self::action($fix, $row->link) : null,
            // A link-only fix already is the link; a second button to the same page would repeat it.
            $may && $row->link !== null && $fix['form'] !== null ? new Action('Open settings', $row->link['url'], 'get', key: 'link') : null,
            $may ? null : 'An owner or admin can set this up in Settings → '.$row->group.'.',
            $suggestion ? new Action('Dismiss', WorkspaceUrl::to($workspace, 'settings/suggestions/'.$fix['key'], 'settings'), 'delete', key: 'dismiss') : null,
        );
    }
}
