# One MCP connection, several workspaces

Since 0.76 an MCP connection can work in more than one workspace. Since 0.77 the consent page lets the person choose them (see [Choosing workspaces at consent](#choosing-workspaces-at-consent)); the first chosen, the current one when ticked, is the connection's **default**. A host tool can then add more (see [Adding a workspace from a host tool](#adding-a-workspace-from-a-host-tool)). A connection that covers only its default behaves exactly as before 0.76: same tools/list, same calls, same confirmation summaries.

## The data

`mcp_connection_workspaces` holds one row per workspace a connection covers, with that workspace's scopes, how it was added (`consent`, `open` or `backfill`) and its own `revoked_at` / `revoked_by`. `mcp_connections.workspace_id` stays the default workspace. The 0.76 migration gives every existing connection one row, copied from its own workspace, scopes and revocation, so existing connections keep working with no client change. `mcp_intents` gains `workspace_id`, so one `intent_key` is its own in each workspace.

The table is read before any workspace is entered, as `mcp_connections` and Concierge's memberships are, so it is listed in `kit.tenancy.rls.except` ([RLS](rls.md#shared-tables-except)). An app that overrides `except` must list it too, or the preflight names it.

## The `workspace` argument

Every tool call may name a workspace by its slug: `{"name": "notes_create", "arguments": {"workspace": "acme", "title": "…"}}`. `BindMcpConnection` resolves it and enters that workspace for the call: `Workspaces::run()`, so the tenant context and, with RLS on, the workspace's transaction setting are that workspace's, and Access checks the person under their role there. Calls that name no workspace run in the default.

A named workspace is entered only when all of these hold:

- the connection covers it: it is the default, or a live `mcp_connection_workspaces` row;
- the person is an active member there, allowed the connection ability (`kit.mcp.connection_ability`);
- `kit.mcp.allowed` lets agents into it.

Anything else (an unknown slug, a workspace the connection never covered or that was revoked there, another person's, a deleted one, one agents are kept out of) is answered `not_found` before any tool runs. Nothing is entered. The refusal does not say which rule failed, so it cannot be used to probe for workspaces. A call naming no workspace keeps the pre-0.76 answer when agents are kept out of the default: 403 `connection_denied`.

`WorkspaceServer` takes `workspace` out of the arguments before laravel/mcp hands them to the tool, so a tool never sees it and still refuses any argument it does not name (`unknown_arguments`). Tools need no change.

Queued runs (`runs_read`, `RunQueuedTool`) run in the workspace they were queued in, and fail with `connection_denied` once the connection no longer covers it.

## tools/list

A connection covering one workspace lists as before. One covering several lists the **union**: every tool usable in at least one of its workspaces, gated in each workspace in turn (capability, plan, role, the connection's scopes there). Each listed tool carries:

- `_meta.workspaces`: the slugs it is usable in;
- `Usable in: acme, beta.` appended to its description, since most assistants read only the description;
- an optional `workspace` string property in its `inputSchema`.

A call still checks its tool's gate in the workspace it runs in, so a tool usable in Beta only is `permission_denied` when called in Acme. At most `kit.mcp.max_workspaces` workspaces (25 by default) are gated for one list. The cached list (`kit.mcp.list_cache_seconds`) is dropped when the connection gains, loses or narrows a workspace; a role change is only as stale as the cache, as before.

## `workspaces_list`

A read-only kit tool, listed, and callable, while the connection covers more than one workspace. It returns each workspace the connection can work in right now, with the slug to pass as `workspace`:

```json
{"workspaces": [{"slug": "acme", "name": "Acme", "role": "member", "default": true}, {"slug": "beta", "name": "Beta", "role": "owner", "default": false}]}
```

The role is read in that workspace's own team context. A workspace agents are kept out of, or where the person's membership lapsed, is left out.

## Confirmation and intents

A destructive call's summary ends with ` (in Beta)` when the connection covers more than one workspace, so the person sees where it runs. Its `confirm_token` and elicitation state are bound to that workspace: a token from Beta is `confirmation_invalid` in Cedar. Intents are stored per workspace: the same `intent_key` runs once in each, and a retry replays that workspace's own result. Audit entries are written in the workspace the call ran in, as before.

## Revoking

The AI assistants page lists every live connection that works in the workspace, with this workspace's grants only. Other workspaces are not named. Revoke (`WorkspaceConnection::revoke()`, run in the workspace) revokes the connection **in this workspace only**. The usual rules apply: your own needs the connection ability; another member's needs `kit.mcp.manage_ability`.

- When another workspace stays live, the connection and its token keep working there. If this workspace was the default, the oldest other live workspace becomes the default.
- Revoking its last workspace revokes the connection, its access token and that token's refresh tokens, as before 0.76.
- A workspace revoked here stays revoked: `extend()` never adds it back.

Removing an explicit grant (`removeGrant()`) changes this workspace's scopes only.

Deleting a workspace removes its rows and the intents stored there. A connection whose default it was moves to its oldest other live workspace and keeps working; one with no other workspace is deleted as before.

## Adding a workspace from a host tool

`WorkspaceConnection::extend(Principal $principal, int $workspaceId)` adds a workspace to the calling connection. It is for a host tool that opens a workspace for the person over MCP, say `workspace_open`, so the assistant can work there next.

```php
#[Capability('workspace.open', destructive: true)]
final class OpenWorkspaceTool extends CapabilityTool
{
    protected function summary(array $validated): string
    {
        return 'Open '.$validated['name'].' and add it to this assistant\'s connection, so it can work there too.';
    }

    protected function call(Principal $principal, int $workspace, array $validated): array
    {
        $opened = app(OpenWorkspace::class)->handle($principal, $validated);   // the host's own action, shared with its page
        app(WorkspaceConnection::class)->extend($principal, $opened->id);

        return ['workspace' => $opened->slug];
    }
}
```

- Call it **from the tool only**, after the host's own action succeeded, never from the page.
- Make the tool confirmed (`destructive: true`), and have its summary say the workspace will be added to the assistant's connection. That confirmation is the person's consent: `extend()` asks nothing again and works inside the already-confirmed call.
- It refuses with `connection_denied` when:
  - the connection is not live;
  - the person is not an active member of the workspace allowed the connection ability there;
  - `kit.mcp.allowed` keeps agents out;
  - an owner revoked the connection there.
- The added workspace gets the connection's non-explicit scopes the person may hold there. An explicit grant is never carried over: it comes only from the consent checkbox.
- It is idempotent: a workspace already covered returns `['added' => false]`.
- It is audited in the added workspace as `workspace.connection.extended`.

## Choosing workspaces at consent

The consent page offers each workspace where the person is an active member allowed the connection ability and `kit.mcp.allowed` lets agents in. With one, the page is as before (a single workspace field). With several, each is a checkbox, the current workspace ticked, plus **Every workspace, including new ones**.

- Approve posts `workspaces[]` and `workspace` (the default). Every id is checked again; one the person cannot use (a forged id) refuses the whole approval with 403 before Passport issues a code. A page posting only `workspace` still approves that one.
- Each chosen workspace gets a row with the consented scopes, audited in that workspace. An explicit grant goes to each chosen workspace where the person may hold it.
- "Every workspace" ticks all offered workspaces and stores the consented non-explicit scopes in `mcp_connections.all_workspaces`. A workspace the person joins later is covered with no row while they are an active member there, and every call there still checks membership, the connection ability, their role and `kit.mcp.allowed`. Explicit grants never reach a workspace this way.
- An owner revokes it per workspace like any other: the revoke writes a revoked row, which keeps that workspace out even though the person is a member.

`composer test:mcp-workspaces` covers this through `BindMcpConnection`, laravel/mcp's dispatch, `ListTools` and the real `ConsentGate`, on SQLite memory. It has no HTTP transport and no PostgreSQL RLS; `test:rls` covers `Rls::within`. It also covers the migration's backfill, and `test:migrations` covers it on an upgraded app.
