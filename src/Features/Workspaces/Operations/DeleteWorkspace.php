<?php

namespace Tey\Kit\Features\Workspaces\Operations;

use Illuminate\Auth\Access\Response;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\Concerns\AsAction;
use RuntimeException;
use Tey\Concierge\Concierge;
use Tey\Concierge\Contracts\Member;
use Tey\Concierge\Enums\MembershipStatus;
use Tey\Concierge\Support\ConciergeModels;
use Tey\Concierge\Support\Locks;
use Tey\Kit\Features\Core\Audit;
use Tey\Kit\Features\Core\Kit;
use Tey\Kit\Features\Core\Users;
use Tey\Kit\Features\Workspaces\Contracts\DefersWorkspacePurge;
use Tey\Kit\Features\Workspaces\Contracts\PurgesWorkspaceData;
use Tey\Kit\Features\Workspaces\Events\WorkspaceDeleted;
use Tey\Kit\Features\Workspaces\Events\WorkspaceDeleting;
use Tey\Kit\Features\Workspaces\Workspaces;

/**
 * Deletes the current workspace and the rows the kit and Concierge keep for it, in one transaction. Concierge has no deletion action, so this is the kit's.
 * Only the workspace's owner may, with the workspace's name typed to confirm (checked here, on the server). WorkspaceDeleting is dispatched inside the
 * transaction before anything is deleted; WorkspaceDeleted after the commit, with the ids a host needs to purge its own data.
 *
 * `audit_events` rows are never deleted: the audit trail outlives the workspace (its foreign key nulls `workspace_id` where the schema allows it).
 * A host's own tables that reference the workspace are the host's to clear, in its PurgesWorkspaceData handler (same transaction, first) or on WorkspaceDeleted.
 *
 * Off unless `kit.lifecycle.workspace_delete` is on AND a PurgesWorkspaceData handler is bound: otherwise this refuses before reading anything, nothing deleted.
 *
 * Deferred, when the bound handler implements DefersWorkspacePurge: nothing is deleted here. The workspace is closed at once (`deleting_at`, `deleting_by`) in a
 * short transaction under the lock, WorkspaceDeleting is dispatched and the audit written there; then, after the commit, the handler's begin() queues the host's
 * job, which ends by calling FinishWorkspaceDeletion. No file or row of the host's is touched inside the kit's transaction.
 */
class DeleteWorkspace
{
    use AsAction;

    /** @return 'deleted'|'deleting' deleted now, or closed for the host's deferred purge */
    public function handle(Model $actor, string $confirmation, ?string $password = null): string
    {
        $purger = self::purger();
        $workspace = Workspaces::required();
        // Not an active member: the workspace is absent (404), as it is to anyone outside it.
        abort_unless(Gate::forUser($actor)->allows('view', $workspace), 404);
        $this->authorizeOwner($actor, (int) $workspace->getKey());
        if (trim($confirmation) !== (string) $workspace->name) {
            throw ValidationException::withMessages(['confirmation' => 'Type the workspace name exactly to confirm.']);
        }
        // The current password too, unless kit.lifecycle.confirm_password is false exactly (fails closed: a missing password is refused).
        if (config('kit.lifecycle.confirm_password', true) !== false && ($password === null || ! Hash::check($password, (string) $actor->getAuthPassword()))) {
            throw ValidationException::withMessages(['password' => 'That password is not right.']);
        }

        return $this->remove($actor, $workspace, $purger);
    }

    /**
     * @internal Deletes the workspace, or closes it for a deferred handler, once the caller has checked who may: handle() after the typed name and password,
     * and DeleteAccount for a workspace whose only member is the person deleting their account. Run it inside the workspace (the current tenant, and with RLS
     * the transaction's workspace id), as a request under ResolveWorkspace is, so the deletes reach its protected rows.
     *
     * @return 'deleted'|'deleting'
     */
    public function remove(Model $actor, Model $workspace, PurgesWorkspaceData $purger): string
    {
        // Before WorkspaceDeleting and the host's purge, or the deferred job: a refusal leaves the host's data, and everything outside the database, alone.
        $this->assertDeletable();
        if ($purger instanceof DefersWorkspacePurge) {
            return $this->close($actor, $workspace, $purger);
        }

        DB::transaction(function () use ($actor, $workspace, $purger): void {
            $id = (int) $workspace->getKey();
            Locks::workspace($id);
            // Checked again under the lock: ownership may have moved since the request was read.
            $this->authorizeOwner($actor, $id);
            $memberships = ConciergeModels::membership()::query()->where('workspace_id', $id);
            $memberUserIds = array_values(array_map('intval', $memberships->clone()->orderBy('user_id')->pluck('user_id')->all()));
            $slug = (string) ($workspace->slug ?? '');

            WorkspaceDeleting::dispatch($id, $slug, $memberUserIds, (int) $actor->getKey());
            // The host's own data first, while the kit's rows it may reference still exist; a throw rolls everything back.
            $purger->purge($workspace);

            $this->deleteRows($id);
            $workspace->delete();

            // ShouldDispatchAfterCommit: held until the outermost transaction commits, and dropped on a rollback.
            WorkspaceDeleted::dispatch($id, $slug, $memberUserIds, (int) $actor->getKey());
        });

        return 'deleted';
    }

    /** The deferred mode: closes the workspace now and hands the purge to the host's job. A workspace already closed is not closed again, nor begun twice. */
    private function close(Model $actor, Model $workspace, DefersWorkspacePurge $purger): string
    {
        if (! Schema::hasColumn($workspace->getTable(), 'deleting_at') || ! Schema::hasColumn($workspace->getTable(), 'deleting_by')) {
            throw new RuntimeException('Deferred workspace deletion needs the workspaces table\'s deleting_at and deleting_by columns: run `php artisan migrate`. Nothing was deleted.');
        }
        $closed = DB::transaction(function () use ($actor, $workspace): bool {
            $id = (int) $workspace->getKey();
            $locked = Locks::workspace($id);
            $this->authorizeOwner($actor, $id);
            if ($locked->isDeleting()) {
                return false;
            }
            $memberUserIds = array_values(array_map('intval', ConciergeModels::membership()::query()->where('workspace_id', $id)->orderBy('user_id')->pluck('user_id')->all()));
            Workspaces::query()->whereKey($id)->update(['deleting_at' => now(), 'deleting_by' => (int) $actor->getKey()]);
            WorkspaceDeleting::dispatch($id, (string) ($locked->slug ?? ''), $memberUserIds, (int) $actor->getKey());
            app(Audit::class)->write((int) $actor->getKey(), $id, 'workspace.deletion_started', ['members' => count($memberUserIds)]);

            return true;
        });
        if ($closed) {
            // After the commit and outside the kit's transaction: the host's job sees the workspace closed. A throw here leaves it closed, never reopened.
            $begin = fn () => $purger->begin($workspace->refresh());
            if (DB::transactionLevel() === 0) {
                $begin();
            } else {
                // Inside an outer transaction (an account deletion's, or a request-wide one): after its commit, and reported rather than thrown, so a
                // failing begin() never skips what the outer commit still owes (AccountDeleted, the account's own deferred begin()).
                DB::afterCommit(fn () => rescue($begin));
            }
        }

        return 'deleting';
    }

    /** The bound purge handler; refuses (a configuration error) when deletion is off or on without one. */
    public static function purger(): PurgesWorkspaceData
    {
        if (! filter_var(config('kit.lifecycle.workspace_delete', false), FILTER_VALIDATE_BOOL)) {
            throw new RuntimeException('Workspace deletion is off: set kit.lifecycle.workspace_delete and bind '.PurgesWorkspaceData::class.' to turn it on.');
        }
        if (! app()->bound(PurgesWorkspaceData::class)) {
            throw new RuntimeException('kit.lifecycle.workspace_delete is on but no '.PurgesWorkspaceData::class.' is bound. Bind the purge handler for your own data (one that does nothing, explicitly, if you have none). Nothing was deleted.');
        }

        return app(PurgesWorkspaceData::class);
    }

    /**
     * The bound purge handler whatever `kit.lifecycle.workspace_delete` says, for an account deletion that takes the workspaces its person is the only member
     * of with it: the flag turns on the Delete workspace page, not this. Refuses (a configuration error) when none is bound.
     */
    public static function accountPurger(): PurgesWorkspaceData
    {
        if (! app()->bound(PurgesWorkspaceData::class)) {
            throw new RuntimeException('Deleting this account also deletes a workspace that has no other members, and no '.PurgesWorkspaceData::class.' is bound. Bind the purge handler for your own workspace data (one that does nothing, explicitly, if you have none). Nothing was deleted.');
        }

        return app(PurgesWorkspaceData::class);
    }

    private function authorizeOwner(Model $actor, int $workspaceId): void
    {
        $membership = $actor instanceof Member ? ConciergeModels::membership()::query()->where('workspace_id', $workspaceId)->where('user_id', $actor->getKey())->first() : null;
        if ($membership === null || $membership->status !== MembershipStatus::Active || ! app(Concierge::class)->isOwner($membership)) {
            Response::deny('Only the workspace owner can delete it.', 'not_owner')->authorize();
        }
    }

    /** @return list<string> the tables keyed by `workspace_id` of the features that are on, children first (the notes tables are the app's once it adopted notes) */
    protected function featureTables(): array
    {
        return array_keys(self::owners());
    }

    /** The workspaces feature's flag and tag tables: the app's own instead when `kit.workspaces.tags` is false, and skipped when the app has none. */
    private const TAGS = ['taggables', 'flag_dismissals', 'tags'];

    /**
     * Each table keyed by `workspace_id` of a feature that is on, children first => the feature that owns it. A domain table (Kit::table()) is named
     * only for a feature that is on: the feature registers it. The tag tables are named unless `kit.workspaces.tags` is false exactly (fails closed:
     * any other value keeps them the kit's, refused when they have no workspace_id).
     *
     * @return array<string, string>
     */
    private static function owners(): array
    {
        $tags = config('kit.workspaces.tags', true) !== false;
        $tables = [];
        foreach ([['workspaces', 'taggables', false], ['workspaces', 'flag_dismissals', false], ['workspaces', 'tags', false], ['notes', 'note_intent', true], ['notes', 'note', true], ['mcp', 'mcp_runs', false], ['mcp', 'mcp_connections', false], ['settings', 'settings_intents', false], ['settings', 'workspace_mail_identities', false], ['settings', 'workspace_secrets', false], ['finalize', 'finalization_confirmation', true], ['finalize', 'finalization', true], ['deliver', 'delivery_event', true], ['deliver', 'delivery_recipient', true], ['deliver', 'delivery', true], ['access', 'complimentary_grant', true], ['access', 'entitlement', true], ['access', 'plan_entitlements', false], ['access', 'capability_overrides', false], ['session-ui', 'user_state', false]] as [$feature, $table, $domain]) {
            if (Kit::enabled($feature) && ($tags || ! in_array($table, self::TAGS, true))) {
                $tables[$domain ? Kit::table($table) : $table] = $feature;
            }
        }

        return $tables;
    }

    /**
     * A workspace is being deleted: each connection whose default it is moves to its oldest other live workspace, or is deleted when it has none. Its rows for the
     * workspace and the intents stored there go too; a connection that covers other workspaces keeps working in them.
     *
     * DB only: the workspaces feature does not depend on mcp. The 0.76 logic of WorkspaceConnection's per-workspace revoke, for a deleted workspace.
     */
    private static function forgetConnections(int $workspaceId): void
    {
        foreach (DB::table('mcp_connections')->where('workspace_id', $workspaceId)->get() as $connection) {
            $next = DB::table('mcp_connection_workspaces')->where('connection_id', $connection->id)->where('workspace_id', '!=', $workspaceId)->whereNull('revoked_at')->orderBy('id')->first();
            // "Every workspace" covers a workspace its person is an active member of without a row there: the oldest such one, not revoked, takes over the default.
            if ($next === null && ($connection->all_workspaces ?? null) !== null) {
                $next = self::coveredByMembership($connection, $workspaceId);
            }
            if ($next !== null && $connection->revoked_at === null) {
                DB::table('mcp_intents')->where('connection_id', $connection->id)->whereNull('workspace_id')->update(['workspace_id' => $workspaceId]);
                DB::table('mcp_connections')->where('id', $connection->id)->update(['workspace_id' => $next->workspace_id, 'scopes' => $next->scopes, 'updated_at' => now()]);
            } else {
                DB::table('mcp_intents')->where('connection_id', $connection->id)->delete();
                DB::table('mcp_connection_workspaces')->where('connection_id', $connection->id)->delete();
                DB::table('mcp_connections')->where('id', $connection->id)->delete();
            }
        }
        DB::table('mcp_intents')->where('workspace_id', $workspaceId)->delete();
        DB::table('mcp_connection_workspaces')->where('workspace_id', $workspaceId)->delete();
    }

    /**
     * The oldest other workspace an "every workspace" connection covers by membership, as its new default: each candidate's row is locked, then the connection's
     * (the order a revoke takes), and the candidate is checked again under those locks, so a deletion or revoke that ran meanwhile is seen, not overwritten.
     */
    private static function coveredByMembership(object $connection, int $workspaceId): ?object
    {
        $user = Users::model()::query()->find($connection->actor_id);
        $revoked = fn () => DB::table('mcp_connection_workspaces')->where('connection_id', $connection->id)->whereNotNull('revoked_at')->select('workspace_id');
        $candidates = $user === null ? [] : Workspaces::query()->memberOf($user)->whereKeyNot($workspaceId)->whereNotIn('id', $revoked())->orderBy('id')->pluck('id')->all();
        foreach ($candidates as $id) {
            if (Workspaces::query()->whereKey($id)->lockForUpdate()->first() === null) {
                continue;
            }
            $locked = DB::table('mcp_connections')->where('id', $connection->id)->lockForUpdate()->first();
            if ($locked === null || $locked->revoked_at !== null || (int) $locked->workspace_id !== $workspaceId || $locked->all_workspaces === null) {
                return null;
            }
            if (Workspaces::query()->memberOf($user)->whereKey($id)->whereNotIn('id', $revoked())->exists()) {
                return (object) ['workspace_id' => (int) $id, 'scopes' => $locked->all_workspaces];
            }
        }

        return null;
    }

    /**
     * Refuses, before anything is deleted, a deletion that deleteRows() would refuse: a claimed table without the column it is deleted by. Schema
     * only, so remove() and close() run it ahead of WorkspaceDeleting, the host's purge and its deferred job (#967).
     */
    public function assertDeletable(): void
    {
        foreach ([...$this->targets(), ...self::memberTargets()] as [$table, $column, $required]) {
            $this->deletesBy($table, $column, $required);
        }
    }

    /**
     * @internal The kit's and Concierge's rows for the workspace, children first (FinishWorkspaceDeletion's too). A table of a feature that is off is
     * skipped; a missing table of a feature that is on throws, so the deletion rolls back rather than leave that feature's rows behind (#967). The tag
     * tables are the exception: an app that never had one (no flag_dismissals) has no rows there to leave, so a missing one is skipped. One that is
     * there without workspace_id still throws while the kit claims it.
     */
    public function deleteRows(int $id): void
    {
        $this->assertDeletable();
        if (Kit::present('mcp', 'mcp_connections') && Kit::present('mcp', 'mcp_intents')) {
            // A connection that also covers another workspace moves its default there and keeps working; one that covers only this workspace goes with its intents.
            self::forgetConnections($id);
        }
        // Every installed feature's rows go here, explicitly, before the workspace row: each kit table with a foreign key to the workspace or a workspace_id
        // column (LifecyclePagesCheck fails when a migration adds one that is not here). On RESTRICT or NO ACTION keys: notes (`kit_note_intents`, `kit_notes`),
        // mcp (`mcp_connections`, whose `mcp_intents` cascade and were cleared above), settings (`settings_intents`, `workspace_mail_identities`), finalize,
        // deliver and access's commercial records (`complimentary_grants`, `workspace_entitlements`). `mcp_runs` has no key: a connection that moved to another
        // workspace keeps its runs, so this workspace's go here. `workspace_secrets`, `plan_entitlements` and `capability_overrides` cascade, and are cleared too
        // for a connection that does not enforce foreign keys. Each table is guarded by its feature: a feature that is off is skipped, one that is on must have
        // its table.
        foreach ($this->targets() as [$table, $column, $required]) {
            if ($this->deletesBy($table, $column, $required)) {
                DB::table($table)->where($column, $id)->delete();
            }
        }
        $settings = (string) (config('settings.repositories.database.table') ?? 'settings');
        if (Kit::present('settings', $settings)) {
            DB::table($settings)->where('group', 'workspace.'.$id)->delete();
        }
        // The rows that reference the workspace's memberships, before them: Concierge's membership scopes (RESTRICT), where installed.
        $scopes = (new (ConciergeModels::membershipScope()))->getTable();
        if (Schema::hasTable($scopes)) {
            DB::table($scopes)->whereIn('membership_id', ConciergeModels::membership()::query()->where('workspace_id', $id)->select('id'))->delete();
        }
        foreach (self::memberTargets() as [$table, $column, $required]) {
            if ($this->deletesBy($table, $column, $required)) {
                DB::table($table)->where($column, $id)->delete();
            }
        }
    }

    /**
     * The tables deleted by the workspace before its memberships go, children first, as [table, column, required]: each installed feature's own (a
     * feature's table must have its column), the permission tables by their team column (required with teams on), and Concierge's support access
     * (sessions first), where installed.
     *
     * @return list<array{string, string, bool}>
     */
    private function targets(): array
    {
        $team = (string) config('permission.column_names.team_foreign_key', 'workspace_id');
        $targets = array_map(fn (string $table) => [$table, 'workspace_id', false], $this->featureTables());
        foreach (['model_has_roles', 'model_has_permissions', 'roles'] as $key) {
            $targets[] = [(string) config('permission.table_names.'.$key, $key), $team, (bool) config('permission.teams')];
        }
        foreach (['support_sessions', 'support_grants'] as $table) {
            if (Schema::hasTable($table)) {
                $targets[] = [$table, 'workspace_id', false];
            }
        }

        return $targets;
    }

    /** @return list<array{string, string, bool}> Concierge's invitations, ownership and memberships, last. */
    private static function memberTargets(): array
    {
        return array_map(fn (string $model) => [(new $model)->getTable(), 'workspace_id', false], [ConciergeModels::invitation(), ConciergeModels::tenantInvitation(), ConciergeModels::ownership(), ConciergeModels::membership()]);
    }

    /**
     * Whether $table's rows are deleted by $column: false for a feature that is off, or a missing tag table. A feature's own table must have the column,
     * and so must a $required one (the permission tables' team column, with teams on), or this throws: its rows would stay behind. Only another table,
     * such as the permission tables with teams off, may lack it.
     */
    private function deletesBy(string $table, string $column, bool $required): bool
    {
        $owners = self::owners();
        if (in_array($table, self::TAGS, true) && ! Schema::hasTable($table)) {
            return false;
        }
        if (! Kit::present($owners[$table] ?? 'workspaces', $table)) {
            return false;
        }
        if (! Schema::hasColumn($table, $column)) {
            if (isset($owners[$table]) || $required) {
                throw new RuntimeException('The '.($owners[$table] ?? 'workspaces').' feature is on but its table '.$table.' has no '.$column.' column, so nothing was deleted. Restore the column, then delete the workspace again.');
            }

            return false;
        }

        return true;
    }
}
