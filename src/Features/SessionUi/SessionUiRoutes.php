<?php

namespace Tey\Kit\Features\SessionUi;

use InvalidArgumentException;
use LogicException;
use Tey\Kit\Features\Core\Registry;

/**
 * Per-group switches over session-ui's routes (and workspace-ui's, which keep session-ui's options): `kit.routes.session-ui.<group> => false` leaves that group's
 * routes and names out, every group but `tenant-invitations` and `account` on by default (those are `=> true` to turn on). Transitional: a host with its own invitation flow turns `invitations` off until it moves onto the kit's.
 * Fail closed: an unknown key or a non-boolean value is refused at boot, and the kit's own links to a group that is off are guarded with on().
 */
final class SessionUiRoutes
{
    /**
     * The groups: the invitation link (show, accept, the account it creates), the welcome steps (/welcome and its checklist), the passkey offer, the first-run demo's sign-in,
     * the tenant invitation link (`/invite/{token}`, a new owner's own workspace), and the account pages on a host without workspace-ui (`/me`, Profile and Password,
     * with Security under them: AccountRoutes), the two groups off by default.
     */
    public const array GROUPS = ['invitations', 'welcome', 'passkey-offer', 'demo-login', 'tenant-invitations', 'account'];

    /** Groups a host turns on (`=> true`): they add routes most hosts don't use, or pages the host scaffolds itself (`account`). */
    private const array OFF_BY_DEFAULT = ['tenant-invitations', 'account'];

    /** The feature-wide options every `kit.routes.<feature>` takes (FeaturesServiceProvider::routeOptions). */
    private const array OPTIONS = ['enabled', 'prefix', 'middleware', 'name'];

    /** Refuses an unknown key or a non-boolean group switch under `kit.routes.session-ui`, naming the groups and options it accepts. */
    public static function validate(): void
    {
        foreach ((array) config('kit.routes.session-ui', []) as $key => $value) {
            if (in_array($key, self::OPTIONS, true)) {
                continue;
            }
            if (! in_array($key, self::GROUPS, true)) {
                throw new InvalidArgumentException('Unknown key kit.routes.session-ui.'.$key.': the route groups are '.implode(', ', self::GROUPS).' and the options are '.implode(', ', self::OPTIONS).'.');
            }
            if (! is_bool($value)) {
                throw new InvalidArgumentException('kit.routes.session-ui.'.$key.' must be true or false, '.get_debug_type($value).' given.');
            }
        }
    }

    /** Whether `$group`'s routes are registered: the routes as a whole are on and the group is not switched off. */
    public static function on(string $group): bool
    {
        if (! in_array($group, self::GROUPS, true)) {
            throw new LogicException('Unknown session-ui route group: '.$group);
        }
        self::validate();

        return config('kit.routes.session-ui.enabled', true) !== false && config('kit.routes.session-ui.'.$group, ! in_array($group, self::OFF_BY_DEFAULT, true)) === true;
    }

    /**
     * Whether the kit serves the account pages (`/me`, Profile, Password, with Security under Account): always with workspace-ui, which owns them, and on a
     * host without it (session-ui alone) only once `kit.routes.session-ui.account` is true.
     */
    public static function accountPages(): bool
    {
        $registry = app(Registry::class);

        return $registry->adopts('workspace-ui') || ($registry->adopts('session-ui') && self::on('account'));
    }
}
