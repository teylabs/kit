<?php

namespace Tey\Kit\Features\Mcp\Http;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Tey\Kit\Features\Core\Principal;
use Tey\Kit\Features\Core\Routing\AuthorizedBy;
use Tey\Kit\Features\Mcp\Operations\WorkspaceConnection;
use Tey\Kit\Features\Workspaces\WorkspaceUrl;

/** The "Let agents connect" switch on the Agent Integration page (kit.mcp.page.toggle): sets it through the app's toggle and lands back on the page. */
#[AuthorizedBy(WorkspaceConnection::class)]
final class ConnectionAccessController
{
    public function __invoke(Request $request, int $workspace): mixed
    {
        $allowed = Validator::make($request->all(), ['allowed' => ['required', 'boolean']])->validate()['allowed'];
        $result = app(WorkspaceConnection::class)->setAllowed(new Principal((int) $request->user()->getKey()), filter_var($allowed, FILTER_VALIDATE_BOOL));

        return $request->expectsJson() && ! $request->header('X-Inertia') ? response()->json($result) : redirect(WorkspaceUrl::to($workspace, 'settings/connections', 'mcp'));
    }
}
