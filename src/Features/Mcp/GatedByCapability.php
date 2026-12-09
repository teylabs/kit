<?php

namespace Tey\Kit\Features\Mcp;

use Tey\Kit\Features\Access\Access;
use Tey\Kit\Features\Access\Capabilities;
use Tey\Kit\Features\Access\Entitlements;
use Tey\Kit\Features\Core\Registry;
use Tey\Kit\Features\Core\RequestMemo;
use Tey\Kit\Features\Core\Users;
use Tey\Kit\Features\Workspaces\Workspaces;

/**
 * A tool (or resource) that is absent from the list when the capability behind its ability is off for this person in this workspace, or its plan leaves it out, so an assistant never sees what the workspace does
 * not have. Name the capability with `#[Capability]` (see `Registry::capabilityTools()`), a `capabilityGate()` method (a descriptor resource), or declare an ability in `ABILITY`; a tool called anyway is still refused.
 */
trait GatedByCapability
{
    /** The person a call outside MCP runs for (CapabilityTool::operate()), in place of the request's user; null on the MCP path. */
    private ?\Illuminate\Database\Eloquent\Model $operatingUser = null;

    public function shouldRegister(): bool
    {
        return $this->unavailable() === null;
    }

    /**
     * Why the tool is absent here, or null while it is present: `capability_unavailable` or `entitlement_unavailable` for its capability (the module switch), `connection_denied`
     * when the calling connection does not cover its ability (a narrow connection), `scope_required` for an explicit tool whose scope the consent did not name, then
     * `permission_denied` when the person's roles do not allow its `ABILITY` (the permission). A person who is not an active member is left to the operation to refuse.
     */
    public function unavailable(): ?string
    {
        // First, before any early return (defence in depth, for a host's own servers too). Off means absent: the tool is present only when the calling connection covers the ability it is admitted under, the same rule the call path applies, so a
        // narrow connection never sees a tool it could not call. An explicit tool's scope must be named (acts-as-me never covers it): `scope_required`; any other
        // ability the connection does not cover: `connection_denied`. No connection at all (not an MCP request) covers nothing.
        $attribute = Capability::of($this);
        $ability = $attribute?->scope ?? (defined(static::class.'::ABILITY') ? static::ABILITY : null);
        if ($ability !== null) {
            $principal = request()->attributes->get('mcp.principal');
            $bound = $this->operatingUser === null && $principal instanceof \Tey\Kit\Features\Core\Principal && $principal->connectionId !== null;
            // Read once per request (RequestMemo), not once per tool: a list or call weighs every registered tool. A revoke is a write, which empties the memo.
            // Per workspace: a connection's scopes may differ in each workspace it covers (0.76).
            $current = (int) Workspaces::current()?->getKey();
            $held = $bound ? RequestMemo::instance()->get('connection-scopes:'.$principal->connectionId.':'.$current, fn (): array => \Tey\Kit\Features\Mcp\Operations\WorkspaceConnection::coverage($principal->connectionId, $principal->actorId, $current) ?? []) : [];
            $explicit = $attribute !== null && $attribute->explicit();
            // Outside a bound connection (the binding runs before any MCP list or call) there is nothing to be narrower than; an explicit tool still needs its grant named.
            if (($bound || $explicit) && ! \Tey\Kit\Features\Mcp\Operations\WorkspaceConnection::covers($held, $ability)) {
                return $explicit ? 'scope_required' : 'connection_denied';
            }
        }
        $capability = Capability::of($this)?->capability ?? (method_exists($this, 'capabilityGate') ? $this->capabilityGate() : null) ?? (defined(static::class.'::ABILITY') ? app(Registry::class)->capabilityFor(static::ABILITY) : null);
        $workspace = Workspaces::current();
        if ($capability === null || $workspace === null) {
            return null;
        }
        $user = $this->operatingUser ?? request()->user();
        if (! app(Capabilities::class)->active($capability, $workspace, Users::is($user) ? $user : null)) {
            return 'capability_unavailable';
        }
        if (! app(Entitlements::class)->included($capability, $workspace)) {
            return 'entitlement_unavailable';
        }
        $member = Users::is($user) ? RequestMemo::membership($user, $workspace) : null;
        if (defined(static::class.'::ABILITY') && $member?->isActive() && ! app(Access::class)->permits($user, $member, static::ABILITY, $workspace)) {
            return 'permission_denied';
        }

        return null;
    }
}
