<?php

namespace Tey\Kit\Features\SessionUi;

use RuntimeException;
use Tey\Kit\Features\SessionUi\Contracts\PurgesAccountData;
use Tey\Kit\Features\Workspaces\Contracts\PurgesWorkspaceData;
use Tey\Kit\Features\Workspaces\Operations\DeleteWorkspace;

/**
 * Workspace and account deletion are off unless the host turns them on (`kit.lifecycle.workspace_delete`, `kit.lifecycle.account_delete`) AND binds the
 * purge handler for its own data. Off: the routes are 404 and the settings sections hidden. On without a handler: the deletion refuses, nothing deleted.
 */
final class Deletions
{
    public const WORKSPACE = 'workspace_delete';

    public const ACCOUNT = 'account_delete';

    private const CONTRACTS = [self::WORKSPACE => PurgesWorkspaceData::class, self::ACCOUNT => PurgesAccountData::class];

    public static function enabled(string $kind): bool
    {
        return filter_var(config('kit.lifecycle.'.$kind, false), FILTER_VALIDATE_BOOL);
    }

    /** Whether a deletion asks for the current password: on unless `kit.lifecycle.confirm_password` is false exactly (fails closed). */
    public static function confirmsPassword(): bool
    {
        return config('kit.lifecycle.confirm_password', true) !== false;
    }

    /**
     * How the user row ends: `delete` or `anonymise` (`kit.lifecycle.account_user_row`). Any other value is a configuration error, raised inside the
     * deletion's transaction, so nothing is deleted.
     *
     * @return 'delete'|'anonymise'
     */
    public static function userRow(): string
    {
        $mode = config('kit.lifecycle.account_user_row', 'delete');
        if (! in_array($mode, ['delete', 'anonymise'], true)) {
            throw new RuntimeException('kit.lifecycle.account_user_row must be "delete" or "anonymise", not '.json_encode($mode).'.');
        }

        return $mode;
    }

    /**
     * What an account deletion does with a workspace whose only member is the person deleting their account (`kit.lifecycle.sole_owner`): `refuse` (the
     * default) refuses the account deletion and points them to handing the workspace over or closing it; `delete` deletes the workspace with the account.
     * Any value but `delete` refuses (fails closed).
     *
     * @return 'refuse'|'delete'
     */
    public static function soleOwner(): string
    {
        return config('kit.lifecycle.sole_owner', 'refuse') === 'delete' ? 'delete' : 'refuse';
    }

    /** @return 'off'|'unbound'|'on' */
    public static function state(string $kind): string
    {
        return ! self::enabled($kind) ? 'off' : (app()->bound(self::CONTRACTS[$kind]) ? 'on' : 'unbound');
    }

    /** The bound handler, or a configuration error when the flag is on without one (checked before anything is deleted). */
    public static function handler(string $kind): PurgesWorkspaceData|PurgesAccountData
    {
        if ($kind === self::WORKSPACE) {
            return DeleteWorkspace::purger();
        }
        if (! self::enabled($kind)) {
            throw new RuntimeException('Account deletion is off: set kit.lifecycle.account_delete and bind '.PurgesAccountData::class.' to turn it on.');
        }
        if (! app()->bound(PurgesAccountData::class)) {
            throw new RuntimeException('kit.lifecycle.account_delete is on but no '.PurgesAccountData::class.' is bound. Bind the purge handler for your own data (one that does nothing, explicitly, if you have none). Nothing was deleted.');
        }

        return app(PurgesAccountData::class);
    }
}
