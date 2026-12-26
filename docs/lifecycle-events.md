# Ownership transfer, deletion and lifecycle events

workspace-ui adds three owner and account actions: transferring a workspace's ownership, deleting a workspace, and deleting your own account. Each deletion dispatches a pair of events so a host can clear its own data.

## Deletion is off until you turn it on

Both deletions are **off by default**. While off, their routes return 404, and the settings pages don't list them. Turning one on takes two things:

1. The flag: `kit.lifecycle.workspace_delete` (`KIT_WORKSPACE_DELETE=true`) or `kit.lifecycle.account_delete` (`KIT_ACCOUNT_DELETE=true`).
2. A bound purge handler for your own data: `Tey\Kit\Features\Workspaces\Contracts\PurgesWorkspaceData::purge(Workspace $workspace)` or `Tey\Kit\Features\SessionUi\Contracts\PurgesAccountData::purge(Model $user)`.

```php
// AppServiceProvider::register()
$this->app->bind(PurgesWorkspaceData::class, PurgeWorkspace::class);
$this->app->bind(PurgesAccountData::class, PurgeAccount::class);
```

The handler runs inside the deletion's transaction, before the kit's own rows go, so it can still read them. If it throws, the whole deletion rolls back. If you have nothing of your own to purge, bind a handler that does nothing, explicitly: the kit never assumes it.

With the flag on and no handler bound, the deletion refuses with a configuration error and deletes nothing.

## Transfer ownership

Settings › People offers **Make owner** on a member's row to the workspace's owner. It opens the Transfer ownership modal (`Workspace/Settings/People/Transfer/Page`, at `GET /@{workspace}/settings/people/members/{membership}/transfer`), which sends `PUT /@{workspace}/settings/ownership` with `membership`, `password` and `confirmation` (the workspace's name, typed). Concierge's `TransferOwnership` makes the transfer: the recipient becomes the owner and the old owner is demoted to `concierge.transfer_demotes_to` (`admin` by default).

- Only the owner may. An admin or a member gets 403, and someone who isn't an active member of the workspace gets 404.
- The recipient must be an active, verified member other than the owner. A scoped guest (Concierge 0.9's guest-only membership) is never offered and is refused on the server too, whenever the installed Concierge has `isScopedGuest()`. On Concierge 0.8 there are no scoped guests.
- The server checks the typed name and the password. A mismatch gets a 422 with the field's error, and nothing changes.

## Delete a workspace

Settings › Delete workspace (`Workspace/Settings/Delete/Page`, at `GET /@{workspace}/settings/delete`, listed in a "Danger zone" group) sends `DELETE /@{workspace}/settings/delete` with `confirmation`, the workspace's name typed. Only the owner may: an admin or a member gets 403, a non-member 404. The owner's current `password` is required too (`kit.lifecycle.confirm_password`, on by default; only `false` exactly turns it off for both deletions). A missing or wrong one is a 422. Concierge has no deletion action, so `Tey\Kit\Features\Workspaces\Operations\DeleteWorkspace` deletes the workspace in one transaction, with:

- its Concierge rows (memberships and their scopes, the ownership, invitations, tenant invitations, and support grants and sessions)
- spatie's team-scoped role and permission rows
- its settings group (`workspace.{id}`), settings intents, mail identity and secrets
- the access rows (entitlements, complimentary grants, capability overrides). `workspace_entitlements` and `complimentary_grants` are commercial records on RESTRICT foreign keys, so they're deleted explicitly before the workspace row.
- per-workspace user state
- MCP connections, their intents and runs (a connection that also covers another workspace moves there, and its runs for this one go)
- notes and note intents
- flags and tags (`tags`, `taggables`, `flag_dismissals`, unless `kit.workspaces.tags` is false; see [flags](flags.md#tables))
- finalize's finalizations and confirmations, and deliver's deliveries, recipients and events.

Each feature's rows are deleted explicitly, children first, before the workspace row, because most of these tables are on RESTRICT or NO ACTION foreign keys to the workspace or its memberships. Every kit table with such a key, or with a `workspace_id` column, is in the list: `composer test:lifecycle-pages` reads them from the migrated schema and fails on one it doesn't seed and see emptied. A table of a feature that is off is skipped. `audit_events` rows are never deleted: the audit trail outlives the workspace, and the table's foreign key decides what happens to `workspace_id`. The workspace's own `delete()` runs last, so a host model with soft deletes keeps its row.

Your own tables that reference the workspace are yours to clear, in your `PurgesWorkspaceData` handler (inside the same transaction, first). `WorkspaceDeleting` listeners and `WorkspaceDeleted` stay available for anything else.

## Delete your account

`/me/delete` (`Workspace/Account/Delete/Page`, under Account in the "Danger zone" group) sends `DELETE /me/delete` with your current `password`. The form is a danger card (`FormCard tone="danger"`) whose Delete account button is the destructive one, as the server's `submit` says.

- **A workspace with other members.** While you own a workspace where anyone else holds a membership (active or suspended, a scoped guest included), the deletion is refused with a 422 that names those workspaces, and the page lists them instead of the form. Transfer ownership first. The page and the refusal also offer deleting the workspace, but only while `kit.lifecycle.workspace_delete` is on. Concierge keeps exactly one owner per workspace, so its owner is always its sole owner.
- **A workspace only you belong to refuses the deletion, by default.** Every new person owns a one-person workspace, so this is the common case. With `kit.lifecycle.sole_owner` `refuse` (the default, `KIT_SOLE_OWNER`; any value but `delete` counts as `refuse`), the deletion is refused with a 422 in plain words, and the page shows the same words in place of the form: "You're the only member of Solo Studio. Make someone else its owner in People, or delete the workspace first." The last part says "or ask support to close it" while `kit.lifecycle.workspace_delete` is off. Under the words, the page links Make owner in People for each such workspace (its People page, where Make owner lives; the workspace's name follows when there are several), then any links of the app's own: `DeleteAccount::unavailableActionsUsing(fn (Model $user, array $names): array => [new Action('Close the company', route('company.close'), 'get')])`, given the person and the workspaces' names. They are the view model's `unavailable_actions` (label and URL), opened as Inertia links: give GET Actions to the app's own pages (one with another method is left out). Nothing is deleted, whether or not `PurgesWorkspaceData` is bound. A removed former member doesn't count. Settings › Delete workspace works as before either way. With a published `config/kit.php`, add `'sole_owner' => env('KIT_SOLE_OWNER', 'refuse')` to its `lifecycle` block: the kit merges its config only one level deep, so without the key `KIT_SOLE_OWNER` is never read and `refuse` applies (`kit:preflight` warns). A workspace already closed for a deferred purge (`deleting_at`) refuses nothing, under either value: the account deletion drops only your membership and its ownership row there, and the host's job finishes the workspace.
- **With `sole_owner` `delete`, it goes with your account** (v0.187.0's behaviour). The page names each such workspace in the danger card, above the password field ("Solo Studio will be deleted too, with everything in it. You're its only member."). A removed former member doesn't count. The deletion takes it through the workspace deletion, inside that workspace (so with RLS on, its protected rows are deleted, not hidden): your `PurgesWorkspaceData` handler, the same rows, `WorkspaceDeleting` and `WorkspaceDeleted`, and, for a deferred handler, the same close and `workspace.deletion_started` audit row as Settings › Delete workspace. This happens **whether `kit.lifecycle.workspace_delete` is on or off**: the flag turns on the Delete workspace page, and an account must stay deletable without it. It does need a bound `PurgesWorkspaceData`, like every kit deletion. Without one the deletion is refused as under `refuse`, with the same words (a 422, never a 500), nothing is deleted, and `kit:preflight` warns while `account_delete` is on with `sole_owner` `delete` and no workspace purge bound. A person who owns no workspace alone isn't affected. So an app that sets `delete` binds both handlers. Each workspace is locked and checked again inside the transaction: a member who joined meanwhile refuses the deletion, with the transfer message.
  With a deferred workspace handler (`DefersWorkspacePurge`), the workspace is closed rather than deleted, and its `begin()` runs after the account's commit, with no tenant current and no RLS id set; a throw from it is reported, not rethrown, so `AccountDeleted` (or, in the deferred account mode, the account's own `begin()`) still follows. Your own membership and its ownership row go at once so your user row can. Your job's `FinishWorkspaceDeletion` then deletes the rest, and its `WorkspaceDeleted` lists no member ids. `AccountDeleting` and `AccountDeleted` list only the workspaces you left, never one deleted with you.
- **What it does otherwise.** After those workspaces are deleted, each membership that is still open (active or suspended) is ended through Concierge's `LeaveWorkspace`, which clears your roles there and dispatches `MembershipRemoved`. Then these rows are deleted with the user row, in one transaction:
  - your membership rows, including removed ones
  - your Concierge account row
  - your role rows
  - your capability overrides, user state and security events
  - your MCP connections.

  Your `PurgesAccountData` handler runs in the same transaction, after the workspaces are left and before these rows go.
- **Afterwards** you're signed out, the session is invalidated and its CSRF token regenerated.

## Deferred deletion

The default deletion runs your purge handler inside one transaction, under the workspace lock, in the request. For a large workspace that holds a long lock, and a stored file you delete mid-transaction can't come back if a later row delete rolls the deletion back. Deferred deletion fixes both. It's opt-in: a handler that doesn't opt in keeps the synchronous behaviour above, unchanged.

**Opt in** by having your bound handler also implement the deferral contract. `begin()` queues your job. It runs after the kit's transaction has committed, outside it. The kit never calls `purge()` in this mode.

```php
use Tey\Concierge\Contracts\Workspace;
use Tey\Kit\Features\Workspaces\Contracts\DefersWorkspacePurge;

final class PurgeWorkspace implements DefersWorkspacePurge
{
    public function purge(Workspace $workspace): void {} // not called when deferring

    public function begin(Workspace $workspace): void
    {
        PurgeWorkspaceJob::dispatch((int) $workspace->getKey());
    }
}
```

**Closed at once.** In a short transaction under the lock, the kit sets `deleting_at` and `deleting_by` on the workspace, dispatches `WorkspaceDeleting` and writes a `workspace.deletion_started` audit row. Nothing is deleted. From then on the workspace is closed:

- Every member's admission is refused with `workspace_deleting` (403), the owner's included. A non-member still gets `workspace_not_found`.
- It takes no new members: `conciergeAcceptsMembers()` is false, so Concierge refuses its invitations as `workspace_unavailable`, and the kit's people operations (invite, change role, remove, transfer) refuse with `workspace_deleting`.
- It's hidden from the switcher, the workspace list and the kit's home, because `memberOf()` leaves it out.
- A member who opens any of its pages is sent to the workspace list with an info toast, "{name} is being deleted", described "Deletion is in progress. Its pages are closed." A JSON request gets 403 `workspace_deleting`.
- It's never reopened. A `begin()` that throws leaves it closed, so you can dispatch your job again. The kit has no reversal API.

The owner who deleted it lands on the workspace list with the same notice. A JSON client gets `{"deleted": false, "deleting": true, "workspace_id": …}`.

**Finish.** Your job purges your data in whatever chunks and retries it needs, deletes your stored files, and then calls the kit's hook:

```php
use Tey\Kit\Features\Workspaces\Operations\FinishWorkspaceDeletion;

final class PurgeWorkspaceJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    public function __construct(public int $workspaceId) {}

    public function handle(): void
    {
        Invoice::query()->where('workspace_id', $this->workspaceId)->chunkById(500, fn ($invoices) => $invoices->each->delete());
        Storage::disk('s3')->deleteDirectory('workspaces/'.$this->workspaceId);

        app(FinishWorkspaceDeletion::class)($this->workspaceId);
    }
}
```

`FinishWorkspaceDeletion` deletes the kit's and Concierge's rows, the same set as the synchronous mode, and then the workspace row, in one short transaction. `WorkspaceDeleted` is dispatched after its commit, with the `actorId` of the owner who closed it. The hook is idempotent: once the workspace is gone it returns `false` and does nothing, so a retried job finishes cleanly. It fails closed: a workspace that isn't being deleted is refused with `RuntimeException('workspace_not_deleting')`, and nothing is deleted. Make the job a plain queued job (or `NotTenantAware`), not `TenantAware`: the closed workspace refuses admission.

**Accounts** work the same way, with `Tey\Kit\Features\SessionUi\Contracts\DefersAccountPurge::begin(Model $user)`. The deletion's checks are unchanged (password, a workspace with other members). Then, in one transaction, the workspaces only they belong to are deleted as above, the person leaves each other workspace through `LeaveWorkspace`, `AccountDeleting` is dispatched, and the account is closed:

- Their Concierge account is deactivated, so sign-in is refused ("This account is deactivated.", Concierge's message) and `concierge.active` signs out any other session.
- Database sessions are ended and the remember-me token cycled.
- Passport access and refresh tokens are revoked, with any unexchanged authorization or device codes, and Sanctum tokens deleted.
- A `account_deletions` row records the workspaces they left.

The request signs them out. Your job ends with `app(FinishAccountDeletion::class)($userId)` (`Tey\Kit\Features\SessionUi\Operations\FinishAccountDeletion`), which deletes the kit's and Concierge's rows and the user row, then dispatches `AccountDeleted` after the commit. It's idempotent, and it refuses a user whose account isn't being deleted (`account_not_deleting`).

Deferred mode needs the `0001_01_02_000210` (workspaces) and `0001_01_02_000504` (session-ui) migrations. Without them a deferred deletion refuses with a configuration error and deletes nothing.

### Keeping the user row

The kit can anonymise the row for you. Set `KIT_ACCOUNT_USER_ROW=anonymise` (`kit.lifecycle.account_user_row`), and a deleted account leaves a "Deleted user" tombstone, so history that points at `users` survives while everything personal is erased for good:

- The name becomes "Deleted user" and the email `deleted-{id}@deleted.invalid` (unique, never deliverable). The email is marked unverified.
- The password becomes a random hash nobody holds. The remember-me token and the two-factor columns are cleared, where the table has them.
- Passkeys (a `passkeys()` relation on the user), every signed-in device's session (on any session driver, and the `sessions` rows on the database driver), the avatar and any other media on the user are deleted, files included.
- The Concierge account stays deactivated, so the tombstone never signs in.

Both deletion modes close the account the same way. The immediate mode, like the deferred one, also revokes Passport tokens (and their refresh tokens), deletes Sanctum tokens, ends every signed-in device's session on any session driver ([docs/signed-in-devices.md](signed-in-devices.md)) and cycles the remember-me token, all in the request. Deletion is still refused while the person owns a workspace with other members, until they transfer it. The default is `delete` in 0.7 and becomes `anonymise` in 0.8. Any other value is a configuration error, and nothing is deleted.

To scrub your own personal columns on `users` too, extend `Tey\Kit\Features\SessionUi\Account\AnonymiseAccountRow`, override `attributes()`, and bind your class to `DeletesAccountRow`.

Or write your own from scratch:

If your own tables keep history on RESTRICT foreign keys to `users`, a hard delete fails, and so does every retry. Bind `Tey\Kit\Features\SessionUi\Contracts\DeletesAccountRow` to anonymise the row instead:

```php
$this->app->bind(DeletesAccountRow::class, AnonymiseUser::class); // delete(Model $user): void, e.g. name "Deleted person", a placeholder email
```

Both modes call it, inside the transaction, after the kit's and Concierge's rows for the person are gone. Unbound, the kit hard-deletes the row as before. A row that survives stays closed: its Concierge account is deactivated, so it never signs in. Its `account_deletions` record is kept with `finished_at`, so `FinishAccountDeletion` returns `false` on a retry.

### Moving over from your own deletion page

If you kept your own deletion page and job, for example one that sets a closing flag and purges in a queued job:

1. Run `php artisan migrate`.
2. Bind your purge handler as `PurgesWorkspaceData` and have it implement `DefersWorkspacePurge`. Its `begin()` dispatches your existing job.
3. In your job, drop your own deletion of the kit's and Concierge's rows (memberships, ownership, invitations, roles, settings and the workspace row), and end with `app(FinishWorkspaceDeletion::class)($workspaceId)` instead.
4. Retire your own closing flag in favour of `deleting_at`. If your workspace model sets `admitted`/`accepts_members` to false to close a workspace, you no longer need to: the kit's `conciergeAcceptsMembers()` is already false while `deleting_at` is set. Copy any in-flight closures across (`update workspaces set deleting_at = <your flag's timestamp> where …`) before you remove your column, so a job still running finds them closed.
5. Remove your page and route, and turn on `kit.lifecycle.workspace_delete`. Settings › Delete workspace is then the kit's.

Account deletion moves over the same way, with `DefersAccountPurge` and `FinishAccountDeletion`.

## Lifecycle events

| Event | When | Payload |
| --- | --- | --- |
| `Tey\Kit\Features\Workspaces\Events\WorkspaceDeleting` | Inside the transaction, before any row is deleted. The workspace is still current. Deferred: inside the closing transaction. | `workspaceId`, `slug`, `memberUserIds` (every user with a membership row, in any status), `actorId` |
| `Tey\Kit\Features\Workspaces\Events\WorkspaceDeleted` | After the transaction commits. Deferred: after the finish hook's commit. | the same |
| `Tey\Kit\Features\SessionUi\Events\AccountDeleting` | Inside the transaction, after the memberships are ended and before the user row is deleted | `userId`, `workspaceIds` (the workspaces the user left) |
| `Tey\Kit\Features\SessionUi\Events\AccountDeleted` | After the transaction commits | the same |

Naming follows Eloquent's `deleting`/`deleted` pair. `…Deleting` is informational: it has no veto, and it's dispatched synchronously while the transaction is open, so a listener can still read the rows. Its listeners must not queue work, because the transaction can still roll back. If a listener throws, the deletion fails and rolls back, like any other error inside it.

`…Deleted` implements `ShouldDispatchAfterCommit`. Laravel holds it until the outermost transaction commits and drops it if that transaction rolls back. So a listener never sees an uncommitted deletion and never runs for one that didn't happen, even when the deletion itself runs inside a transaction of yours. This is the event to purge on.

### A queued purge listener

By the time `WorkspaceDeleted` is handled, the workspace no longer exists. A `TenantAware` queued listener or job would try to make it current and fail to find it. Make the purge a plain queued listener (or mark it `NotTenantAware`), and work from the ids in the event:

```php
use Illuminate\Contracts\Queue\ShouldQueue;
use Tey\Kit\Features\Workspaces\Events\WorkspaceDeleted;

class PurgeWorkspaceData implements ShouldQueue
{
    public function handle(WorkspaceDeleted $event): void
    {
        Invoice::query()->where('workspace_id', $event->workspaceId)->delete();
        Storage::disk('s3')->deleteDirectory('workspaces/'.$event->workspaceId);
    }
}
```

Register it with `Event::listen(WorkspaceDeleted::class, PurgeWorkspaceData::class)`, or let event discovery find it. Use a listener class rather than a closure: a queued closure listener (`Event::listen(queueable(...))`) has to serialise the closure, and a class keeps the job inspectable and retryable.

`AccountDeleted` works the same way: the user can no longer be loaded, so a purge works from `userId` and `workspaceIds`.

`composer test:lifecycle-pages` covers all of this over HTTP with foreign keys enforced: on SQLite memory by default, and on PostgreSQL with `DB_CONNECTION=pgsql` and the `DB_*` variables, in a schema it creates and drops itself (CI runs both). It checks who may, the typed confirmations, the scoped-guest refusal through a stand-in on Concierge 0.8, each feature's rows going with the workspace, and after-commit dispatch: a queued listener is pushed with the ids, and nothing is dispatched when the transaction rolls back. A negative case skips one RESTRICT table's cleanup and checks that the deletion fails, rolls back entirely and announces nothing.
