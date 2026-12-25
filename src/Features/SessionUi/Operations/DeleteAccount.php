<?php

namespace Tey\Kit\Features\SessionUi\Operations;

use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\Concerns\AsAction;
use RuntimeException;
use Tey\Concierge\Actions\LeaveWorkspace;
use Tey\Concierge\Concierge;
use Tey\Concierge\Enums\AccountStatus;
use Tey\Concierge\Enums\MembershipStatus;
use Tey\Concierge\Support\ConciergeModels;
use Tey\Concierge\Support\Locks;
use Tey\Concierge\Support\UserSessions;
use Tey\Kit\Features\Core\Data\Action;
use Tey\Kit\Features\Core\Kit;
use Tey\Kit\Features\SessionUi\Account\AnonymiseAccountRow;
use Tey\Kit\Features\SessionUi\Account\SignedInDevices;
use Tey\Kit\Features\SessionUi\Contracts\DefersAccountPurge;
use Tey\Kit\Features\SessionUi\Contracts\DeletesAccountRow;
use Tey\Kit\Features\SessionUi\Contracts\PurgesAccountData;
use Tey\Kit\Features\SessionUi\Deletions;
use Tey\Kit\Features\SessionUi\Events\AccountDeleted;
use Tey\Kit\Features\SessionUi\Events\AccountDeleting;
use Tey\Kit\Features\Workspaces\Contracts\DefersWorkspacePurge;
use Tey\Kit\Features\Workspaces\Contracts\PurgesWorkspaceData;
use Tey\Kit\Features\Workspaces\Operations\DeleteWorkspace;
use Tey\Kit\Features\Workspaces\WorkspaceUrl;
use Tey\Kit\Features\Workspaces\Workspaces;

/**
 * Deletes the signed-in person's account, with their current password. A workspace they own with someone else in it refuses the deletion: Concierge keeps
 * exactly one owner per workspace, so they transfer ownership first (or delete that workspace, where `kit.lifecycle.workspace_delete` offers it). A workspace
 * they own and are the only member of refuses it too, by default (`kit.lifecycle.sole_owner` `refuse`): they make someone else its owner in People, or delete
 * it (or ask support to close it) first. With `sole_owner` `delete` it goes with the account instead, through DeleteWorkspace::remove() inside that workspace
 * (its host purge, rows, events and audit, as Settings › Delete workspace deletes it), whatever `kit.lifecycle.workspace_delete` says; that needs a bound
 * PurgesWorkspaceData, or nothing is deleted.
 * Then each membership still open is ended through Concierge's LeaveWorkspace (its roles cleared, MembershipRemoved dispatched), then the membership rows, the
 * Concierge account row and the kit's per-user rows go with the user row, in one transaction; sessions, the remember-me token and API tokens end with it, and
 * a kept (anonymised) row's Concierge account stays deactivated. AccountDeleting is dispatched inside it, AccountDeleted after the commit. Signing out is the caller's.
 *
 * Off unless `kit.lifecycle.account_delete` is on AND a PurgesAccountData handler is bound: otherwise this refuses before anything, nothing deleted. The handler
 * runs inside the transaction, after the workspaces are deleted and left and before the kit's rows and the user row go.
 *
 * Deferred, when the bound handler implements DefersAccountPurge: the person's own workspaces are deleted (or closed, for a deferred workspace purge), the
 * others left and the account closed at once (its Concierge account deactivated, so sign-in is refused; every signed-in device's session ended, the remember-me
 * token cycled, API tokens revoked; a `account_deletions` row recorded), AccountDeleting dispatched, then after the commit the handler's begin() queues the
 * host's job, which ends by calling FinishAccountDeletion. Nothing else is deleted here.
 */
class DeleteAccount
{
    use AsAction;

    /** @var (Closure(Model, list<string>): list<\Tey\Kit\Features\Core\Data\Action>)|null */
    private static ?Closure $unavailableActions = null;

    /** @return list<int> the workspaces the user left */
    public function handle(Model $user, ?string $password): array
    {
        /** @var PurgesAccountData $purger */
        $purger = Deletions::handler(Deletions::ACCOUNT);
        // Unless kit.lifecycle.confirm_password is false exactly (fails closed: a missing password is refused).
        if (Deletions::confirmsPassword() && ($password === null || ! Hash::check($password, (string) $user->getAuthPassword()))) {
            throw ValidationException::withMessages(['password' => 'That password is not right.']);
        }
        if (($shared = self::sharedWorkspaces($user)) !== []) {
            throw ValidationException::withMessages(['account' => self::transferFirst($shared)]);
        }
        // Checked before anything: a workspace only they belong to refuses (sole_owner refuse), or needs the host's workspace purge to go with the account.
        $workspaces = ($sole = self::soleWorkspaces($user)) === [] ? null : self::workspacePurger($sole);

        if ($purger instanceof DefersAccountPurge) {
            return $this->close($user, $purger, $workspaces);
        }

        return DB::transaction(function () use ($user, $purger, $workspaces): array {
            $id = (int) $user->getKey();
            $this->deleteOwn($user, $workspaces);
            $memberships = ConciergeModels::membership()::query()->where('user_id', $id)->get();
            $left = [];
            foreach ($memberships as $membership) {
                if ($membership->status === MembershipStatus::Removed) {
                    continue;
                }
                LeaveWorkspace::run($user, Workspaces::query()->findOrFail($membership->workspace_id));
                $left[] = (int) $membership->workspace_id;
            }
            sort($left);

            AccountDeleting::dispatch($id, $left);
            // The host's own data first, while the rows it may reference still exist; a throw rolls everything back.
            $purger->purge($user);

            self::endAccess($user);
            self::deleteRows($user, $memberships->modelKeys());
            if (ConciergeModels::user()::query()->whereKey($id)->exists()) {
                // The row was kept (anonymised): it stays closed, so nothing can sign in as it.
                ConciergeModels::account()::query()->updateOrCreate(['user_id' => $id], ['status' => AccountStatus::Deactivated, 'deactivated_at' => now(), 'deactivated_by_id' => $id, 'deactivation_reason' => 'Account deleted.']);
            }

            AccountDeleted::dispatch($id, $left);

            return $left;
        });
    }

    /** The deferred mode: leaves the workspaces and closes the account now; the host's job purges, then calls FinishAccountDeletion. */
    private function close(Model $user, DefersAccountPurge $purger, ?PurgesWorkspaceData $workspaces): array
    {
        if (! Schema::hasTable('account_deletions')) {
            throw new RuntimeException('Deferred account deletion needs the account_deletions table: run `php artisan migrate`. Nothing was deleted.');
        }
        $left = DB::transaction(function () use ($user, $workspaces): array {
            $id = (int) $user->getKey();
            if (DB::table('account_deletions')->where('user_id', $id)->exists()) {
                return json_decode((string) DB::table('account_deletions')->where('user_id', $id)->value('workspace_ids'), true, 512, JSON_THROW_ON_ERROR);
            }
            $this->deleteOwn($user, $workspaces);
            $left = $this->leave($user);
            AccountDeleting::dispatch($id, $left);
            ConciergeModels::account()::query()->updateOrCreate(['user_id' => $id], ['status' => AccountStatus::Deactivated, 'deactivated_at' => now(), 'deactivated_by_id' => $id, 'deactivation_reason' => 'Account deletion in progress.']);
            DB::table('account_deletions')->insert(['user_id' => $id, 'workspace_ids' => json_encode($left, JSON_THROW_ON_ERROR), 'started_at' => now()]);
            // Closed at once: no session or token outlives the request.
            self::endAccess($user);

            return $left;
        });
        // After the commit and outside the kit's transaction. A throw here leaves the account closed, never reopened.
        $purger->begin($user);

        return $left;
    }

    /**
     * Ends every way back in: the remember-me token cycled, every signed-in device's session ended on any driver (and, on the database driver, the sessions
     * table swept), Passport tokens (and their refresh tokens) revoked, Sanctum's deleted.
     */
    private static function endAccess(Model $user): void
    {
        $id = (int) $user->getKey();
        if (($remember = $user->getRememberTokenName()) && Schema::hasColumn($user->getTable(), $remember)) {
            UserSessions::cycleRememberToken($user);
            $user->save();
        }
        SignedInDevices::endAll($user);
        // API tokens, by table: Passport's are revoked (with their refresh tokens and any unexchanged codes), Sanctum's deleted.
        if (Schema::hasTable('oauth_access_tokens')) {
            $tokens = DB::table('oauth_access_tokens')->where('user_id', $id);
            if (Schema::hasTable('oauth_refresh_tokens')) {
                DB::table('oauth_refresh_tokens')->whereIn('access_token_id', $tokens->clone()->select('id'))->update(['revoked' => true]);
            }
            $tokens->update(['revoked' => true]);
        }
        // Codes not yet exchanged for a token would still exchange within their lifetime: an authorization code, and a device code the person approved.
        foreach (['oauth_auth_codes', 'oauth_device_codes'] as $codes) {
            if (Schema::hasTable($codes)) {
                DB::table($codes)->where('user_id', $id)->update(['revoked' => true]);
            }
        }
        if (Schema::hasTable('personal_access_tokens')) {
            DB::table('personal_access_tokens')->where('tokenable_type', $user->getMorphClass())->where('tokenable_id', $id)->delete();
        }
    }

    /** Whether the bound account purge handler defers (DefersAccountPurge). */
    public static function deferred(): bool
    {
        return Deletions::handler(Deletions::ACCOUNT) instanceof DefersAccountPurge;
    }

    /**
     * Inside the deletion's transaction: refuses while the person owns a workspace with someone else in it (an ownership handed to them, or a member who
     * joined, since the checks before it), and, with `sole_owner` refuse, one they are the only member of (the last other member left since). Otherwise
     * deletes each workspace they are the only member of, locked and checked again, inside that workspace so the RLS setting carries its deletes. A deferred
     * workspace purge only closes it; the person's own membership and the ownership pointing at it go now, so the user row can go before the host's job
     * finishes the workspace. A workspace already closed that way refuses nothing, under either sole_owner value: only those two rows go.
     */
    private function deleteOwn(Model $user, ?PurgesWorkspaceData $purger): void
    {
        foreach (self::owned($user) as $workspaceId => $sole) {
            $workspace = Locks::workspace($workspaceId);
            // Read again under the lock, sharing the rows it reads, so a member who joined while it waited is seen (MySQL's REPEATABLE READ included).
            if (! $sole || ! (self::owned($user, locking: true)[$workspaceId] ?? false)) {
                throw ValidationException::withMessages(['account' => self::transferFirst([(string) $workspace->name])]);
            }
            // Already closed for a deferred purge: the host's job finishes it whatever sole_owner says, so only the person's own rows go now.
            if ($workspace->isDeleting()) {
                self::dropOwn($user, $workspaceId);

                continue;
            }
            if (Deletions::soleOwner() === 'refuse') {
                throw ValidationException::withMessages(['account' => self::onlyMember([(string) $workspace->name])]);
            }
            $purger ??= self::workspacePurger([(string) $workspace->name]);
            $outcome = app(Concierge::class)->inWorkspace($workspace, fn (): string => app(DeleteWorkspace::class)->remove($user, $workspace, $purger));
            if ($outcome === 'deleting' && $purger instanceof DefersWorkspacePurge) {
                self::dropOwn($user, $workspaceId);
            }
        }
    }

    /** A workspace closed for its deferred purge: the person's own membership and the ownership pointing at it go now, so the user row can go before the host's job finishes. */
    private static function dropOwn(Model $user, int $workspaceId): void
    {
        $membership = ConciergeModels::membership()::query()->where('workspace_id', $workspaceId)->where('user_id', $user->getKey())->value('id');
        ConciergeModels::ownership()::query()->where('workspace_id', $workspaceId)->delete();
        // Set null by hand as well as by the foreign key, for a connection that does not enforce it (as deleteRows() does).
        DB::table((new (ConciergeModels::invitation()))->getTable())->where('accepted_membership_id', $membership)->update(['accepted_membership_id' => null]);
        ConciergeModels::membership()::query()->whereKey($membership)->delete();
    }

    /**
     * The host's workspace purge, for the workspaces only this person belongs to, which go with the account. Refused as a 422 naming them (the page shows
     * it in place of the form), never a 500, with nothing deleted: with `sole_owner` refuse, and with `delete` when no PurgesWorkspaceData is bound.
     *
     * @param  list<string>  $names
     */
    private static function workspacePurger(array $names): PurgesWorkspaceData
    {
        if (($refused = self::unavailable($names)) !== null) {
            throw ValidationException::withMessages(['account' => $refused]);
        }

        return DeleteWorkspace::accountPurger();
    }

    /**
     * Why the account can't be deleted yet, or null when it can: it would take a workspace only this person belongs to, and `sole_owner` refuses that,
     * or it is `delete` and the app binds no PurgesWorkspaceData to purge its own data for that workspace.
     *
     * @param  list<string>  $names  the workspaces the person is the only member of
     */
    public static function unavailable(array $names): ?string
    {
        if ($names === [] || (Deletions::soleOwner() === 'delete' && app()->bound(PurgesWorkspaceData::class))) {
            return null;
        }

        return self::onlyMember($names);
    }

    /**
     * The refusal for a workspace only this person belongs to, in plain words: make someone else its owner in People (where Make owner lives), or delete
     * the workspace first where `kit.lifecycle.workspace_delete` offers it, else ask support to close it. The page draws it with unavailableActions() under it.
     *
     * @param  list<string>  $names
     */
    private static function onlyMember(array $names): string
    {
        $one = count($names) === 1;
        $list = $one ? $names[0] : implode(', ', array_slice($names, 0, -1)).' and '.$names[count($names) - 1];
        $close = Deletions::enabled(Deletions::WORKSPACE) ? ($one ? 'delete the workspace first' : 'delete those workspaces first') : ($one ? 'ask support to close it' : 'ask support to close them');

        return 'You\'re the only member of '.$list.'. Make someone else '.($one ? 'its owner' : 'the owner of each').' in People, or '.$close.'.';
    }

    /** Whether account deletion is on and deletes a sole owner's workspace (`sole_owner` delete) with no PurgesWorkspaceData bound, so that is refused (kit:preflight warns). */
    public static function workspacePurgeMissing(): bool
    {
        return Deletions::enabled(Deletions::ACCOUNT) && Deletions::soleOwner() === 'delete' && ! app()->bound(PurgesWorkspaceData::class);
    }

    /** @param  list<string>  $names  the workspaces the person owns with someone else in them */
    private static function transferFirst(array $names): string
    {
        $those = count($names) === 1 ? 'that workspace' : 'those workspaces';
        $what = Deletions::enabled(Deletions::WORKSPACE) ? 'Transfer ownership or delete '.$those : 'Transfer ownership of '.$those;

        $list = count($names) < 2 ? implode('', $names) : implode(', ', array_slice($names, 0, -1)).' and '.$names[count($names) - 1];

        return 'You own '.$list.', where other people are members. '.$what.' before you delete your account.';
    }

    /** @return list<int> each membership still open, ended through Concierge's LeaveWorkspace, by workspace id */
    private function leave(Model $user): array
    {
        $left = [];
        foreach (ConciergeModels::membership()::query()->where('user_id', $user->getKey())->get() as $membership) {
            if ($membership->status === MembershipStatus::Removed) {
                continue;
            }
            LeaveWorkspace::run($user, Workspaces::query()->findOrFail($membership->workspace_id));
            $left[] = (int) $membership->workspace_id;
        }
        sort($left);

        return $left;
    }

    /**
     * @internal The kit's and Concierge's rows for the person, then the user row (FinishAccountDeletion's too). A table of a feature that is off is
     * skipped; a missing table of a feature that is on throws, so the deletion rolls back rather than leave that feature's rows behind (#967).
     *
     * @param  list<int|string>  $membershipIds
     */
    public static function deleteRows(Model $user, array $membershipIds): void
    {
        $id = (int) $user->getKey();
        if ($membershipIds !== []) {
            // Set null by hand as well as by the foreign keys, for a connection that does not enforce them.
            DB::table((new (ConciergeModels::ownership()))->getTable())->whereIn('previous_membership_id', $membershipIds)->update(['previous_membership_id' => null]);
            DB::table((new (ConciergeModels::invitation()))->getTable())->whereIn('accepted_membership_id', $membershipIds)->update(['accepted_membership_id' => null]);
            // Concierge's membership scopes reference the memberships (RESTRICT): they go first, where installed.
            if (Schema::hasTable($scopes = (new (ConciergeModels::membershipScope()))->getTable())) {
                DB::table($scopes)->whereIn('membership_id', $membershipIds)->delete();
            }
            ConciergeModels::membership()::query()->whereKey($membershipIds)->delete();
        }
        ConciergeModels::account()::query()->where('user_id', $id)->delete();
        $tables = [['access', 'capability_overrides'], ['session-ui', 'user_state'], ['session-ui', SignedInDevices::TABLE]];
        // Named only when session-ui is on: an app without it never registers the security log's model.
        if (Kit::enabled('session-ui')) {
            $tables[] = ['session-ui', Kit::table('security_event')];
        }
        foreach ($tables as [$feature, $table]) {
            if (Kit::present($feature, $table)) {
                DB::table($table)->where('user_id', $id)->delete();
            }
        }
        if (Kit::present('mcp', 'mcp_connections') && Kit::present('mcp', 'mcp_intents')) {
            DB::table('mcp_intents')->whereIn('connection_id', DB::table('mcp_connections')->where('actor_id', $id)->select('id'))->delete();
            DB::table('mcp_connection_workspaces')->whereIn('connection_id', DB::table('mcp_connections')->where('actor_id', $id)->select('id'))->delete();
            DB::table('mcp_connections')->where('actor_id', $id)->delete();
        }
        foreach (['model_has_roles', 'model_has_permissions'] as $key) {
            $table = (string) config('permission.table_names.'.$key, $key);
            if (Kit::present('workspaces', $table)) {
                DB::table($table)->where(config('permission.column_names.model_morph_key', 'model_id'), $id)->where('model_type', $user->getMorphClass())->delete();
            }
        }
        self::deleteUserRow($user);
        // A kept (anonymised) row: its user_state went above, so its legacy sessions are closed again, and a session left over is never given a row.
        if (Kit::enabled('session-ui') && ConciergeModels::user()::query()->whereKey($id)->exists()) {
            SignedInDevices::closeLegacy($id);
        }
    }

    /**
     * The user row itself: through the host's DeletesAccountRow when bound (it may anonymise instead); else the kit's AnonymiseAccountRow when
     * `kit.lifecycle.account_user_row` is `anonymise`; else a hard delete.
     */
    public static function deleteUserRow(Model $user): void
    {
        if (app()->bound(DeletesAccountRow::class)) {
            app(DeletesAccountRow::class)->delete($user);

            return;
        }
        if (Deletions::userRow() === 'anonymise') {
            app(AnonymiseAccountRow::class)->delete($user);

            return;
        }
        $user->delete();
    }

    /** @return list<string> the names of the workspaces the person owns with someone else in them (they transfer ownership first), by name */
    public static function sharedWorkspaces(Model $user): array
    {
        return self::names(array_keys(array_filter(self::owned($user), fn (bool $sole): bool => ! $sole)));
    }

    /**
     * @return list<string> the names of the workspaces the person owns and is the only member of (refused, or deleted with the account), by name; one already
     * closed for a deferred purge is not among them: it is being deleted, and the account deletion only drops the person's own rows there
     */
    public static function soleWorkspaces(Model $user): array
    {
        return self::names(self::soleIds($user));
    }

    /** @return list<int> the ids behind soleWorkspaces() */
    private static function soleIds(Model $user): array
    {
        $ids = array_keys(array_filter(self::owned($user)));

        return $ids === [] ? [] : Workspaces::query()->whereKey($ids)->orderBy('id')->get()->reject(fn ($workspace): bool => $workspace->isDeleting())->map(fn ($workspace): int => (int) $workspace->getKey())->values()->all();
    }

    /**
     * The links under a refusal for the workspaces only this person belongs to: Make owner in People for each (where Make owner lives; the workspace's name
     * follows when there are several), then the app's own (unavailableActionsUsing()), such as a page to close the company.
     *
     * @param  list<string>  $names  the workspaces the person is the only member of
     * @return list<\Tey\Kit\Features\Core\Data\Action>
     */
    public static function unavailableActions(Model $user, array $names): array
    {
        $ids = self::soleIds($user);
        $workspaces = $ids === [] ? collect() : Workspaces::query()->whereKey($ids)->orderBy('name')->get();
        $kit = $workspaces->map(fn ($workspace): Action => new Action($workspaces->count() === 1 ? 'Make owner in People' : 'Make owner in People ('.$workspace->name.')', WorkspaceUrl::to($workspace, 'settings/people', 'session-ui'), 'get'))->all();
        $own = self::$unavailableActions === null ? [] : (self::$unavailableActions)($user, $names);

        return array_values([...$kit, ...array_filter($own, fn ($action): bool => $action instanceof Action && $action->method === 'get')]);
    }

    /**
     * The app's own links under the refusal, after the kit's, such as a page to close the company. The callback is given the person and the names of the
     * workspaces they are the only member of; null for none. The page opens each as an Inertia link: a GET Action to a page of the app's own (any other
     * method is left out).
     *
     * @param  (Closure(Model, list<string>): list<\Tey\Kit\Features\Core\Data\Action>)|null  $callback
     */
    public static function unavailableActionsUsing(?Closure $callback): void
    {
        self::$unavailableActions = $callback;
    }

    /**
     * Each workspace the person owns, by id, => whether they are its only member: no one else holds a membership there that is not removed (an active or
     * suspended member, or a scoped guest, makes it shared). Ascending ids, the order they are locked in. `locking`, under Locks::workspace(): the
     * memberships are read with a shared lock, so a join committed while the lock was awaited is seen.
     *
     * @return array<int, bool>
     */
    private static function owned(Model $user, bool $locking = false): array
    {
        $memberships = (new (ConciergeModels::membership()))->getTable();
        $ownerships = (new (ConciergeModels::ownership()))->getTable();
        $ids = array_map('intval', DB::table($ownerships)->join($memberships, $memberships.'.id', '=', $ownerships.'.membership_id')->where($memberships.'.user_id', $user->getKey())->orderBy($ownerships.'.workspace_id')->pluck($ownerships.'.workspace_id')->all());
        if ($ids === []) {
            return [];
        }
        // No DISTINCT: PostgreSQL refuses it with a locking read.
        $shared = array_values(array_unique(array_map('intval', DB::table($memberships)->whereIn('workspace_id', $ids)->where('user_id', '!=', $user->getKey())->where('status', '!=', MembershipStatus::Removed->value)->when($locking, fn ($query) => $query->sharedLock())->pluck('workspace_id')->all())));

        return array_combine($ids, array_map(fn (int $id): bool => ! in_array($id, $shared, true), $ids));
    }

    /**
     * @param  list<int>  $ids
     * @return list<string>
     */
    private static function names(array $ids): array
    {
        return $ids === [] ? [] : Workspaces::query()->whereKey($ids)->orderBy('name')->pluck('name')->map(fn ($name): string => (string) $name)->all();
    }
}
