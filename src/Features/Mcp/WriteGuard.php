<?php

namespace Tey\Kit\Features\Mcp;

use Illuminate\Database\Eloquent\Model;
use Laravel\Mcp\Server\Tool;
use Tey\Kit\Features\Core\Principal;

/**
 * Whether a workspace may write through its assistants right now, for a host that locks a workspace (read only after an unpaid trial) outside the routes MCP and chat
 * never pass through. `ConsentGate::guardWrite()` asks it before every call of a tool that is not read only (`ConsentGate::readOnly()`), on the MCP server and in
 * `CapabilityTool::operate()`, and again when an approved or confirmed call runs. The kit binds AllowWrites; a host binds its own in a service provider's register().
 */
interface WriteGuard
{
    /** Null lets the call go ahead; a string refuses it as `write_blocked`, with the string as the message the person sees. */
    public function refuse(Model $workspace, Principal $principal, Tool $tool): ?string;
}
