<?php

namespace Tey\Kit\Features\Workspaces\Contracts;

use Tey\Concierge\Contracts\Workspace;

/**
 * Opts a host's purge handler into deferred deletion. Bound as PurgesWorkspaceData, a handler that also implements this is never run in the request: the kit
 * closes the workspace at once (`deleting_at`: no one admitted, no new members, listed nowhere), writes the audit, and then calls begin(), outside any
 * transaction of the kit's, for the host to queue its own job. That job purges the host's data in its own chunks and, last, calls
 * `app(FinishWorkspaceDeletion::class)($workspaceId)`, which deletes the kit's and Concierge's rows in one short transaction. purge() is not called by the kit
 * in this mode. A closed workspace is never reopened: a begin() that throws leaves it closed, for the host to dispatch again. See docs/lifecycle-events.md.
 *
 * begin() runs after the outermost transaction commits, so with RLS on no workspace id is set for it (read the workspace by its key, not through RLS).
 * Inside an outer transaction (an account deletion that takes a workspace its person is the only member of, or a request-wide transaction) a throw from it
 * is reported, not rethrown. From an account deletion no tenant is current either: dispatch a job that works from the workspace's id, not a TenantAware one.
 */
interface DefersWorkspacePurge extends PurgesWorkspaceData
{
    public function begin(Workspace $workspace): void;
}
