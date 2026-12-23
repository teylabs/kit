<?php

namespace Tey\Kit\Features\Mcp\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;
use RuntimeException;
use Tey\Kit\Features\Core\Mcp\ServedBeside;
use Tey\Kit\Features\Core\Principal;
use Tey\Kit\Features\Core\RequestMemo;
use Tey\Kit\Features\Mcp\ConsentGate;
use Tey\Kit\Features\Mcp\Http\AuthorizationView;
use Tey\Kit\Features\Mcp\McpProvider;
use Tey\Kit\Features\Mcp\Operations\WorkspaceConnection;
use Tey\Kit\Features\Workspaces\Workspaces;
use Throwable;

/**
 * `workspaces_list`: the workspaces this connection works in, each with its slug (what a tool's `workspace` argument takes), name, the person's role there, and
 * whether it is the default (the one a call naming no workspace runs in). Only covered workspaces where the person is an active member allowed the connection ability
 * and kit.mcp.allowed lets agents in. Listed, and callable, while the connection covers more than one workspace, so a one-workspace connection's list is unchanged.
 */
#[IsReadOnly]
final class ListWorkspaces extends Tool implements ServedBeside
{
    /** Served beside a workspace tool: with none there is nothing to run in another workspace. */
    public static function served(array $tools): bool
    {
        return array_filter($tools, fn (string $tool): bool => ! is_subclass_of($tool, ServedBeside::class)) !== [];
    }

    protected string $name = 'workspaces_list';

    protected string $description = 'List the workspaces this connection can work in: slug, name, your role there, and which is the default. Pass a slug as `workspace` to another tool to run it there.';

    public function shouldRegister(): bool
    {
        $principal = request()->attributes->get('mcp.principal');

        return in_array(self::class, app(\Tey\Kit\Features\Core\Registry::class)->mcpTools(), true) && $principal instanceof Principal && $principal->connectionId !== null && count(WorkspaceConnection::workspaces($principal->connectionId)) > 1;
    }

    public function schema(JsonSchema $schema): array
    {
        return [];
    }

    public function handle(Request $request): mixed
    {
        $gate = app(ConsentGate::class);
        try {
            if ($request->all() !== []) {
                throw new RuntimeException('unknown_arguments');
            }
            [$principal] = $gate->admit(WorkspaceConnection::baseAbility());
            // Read fresh, not from the request's memo: the answer names each workspace.
            $covered = WorkspaceConnection::workspaces((int) $principal->connectionId, fresh: true);
            $user = RequestMemo::user($principal->actorId) ?? throw new RuntimeException('connection_denied');
            $listed = [];
            foreach ($covered as $index => $id) {
                if (! McpProvider::allowed($id) || ! AuthorizationView::allows($principal->actorId, $id)) {
                    continue;
                }
                $listed[] = Workspaces::run($id, function () use ($user, $index): array {
                    $workspace = Workspaces::current();
                    // Roles are read in the workspace's own team context, never carried from another workspace.
                    $user->unsetRelation('roles');
                    $role = method_exists($user, 'getRoleNames') ? $user->getRoleNames()->first() : null;
                    $user->unsetRelation('roles');

                    return ['slug' => (string) $workspace->slug, 'name' => (string) $workspace->name, 'role' => $role === null ? null : (string) $role, 'default' => $index === 0];
                });
            }

            return Response::structured(['workspaces' => $listed]);
        } catch (Throwable $e) {
            return Response::error($gate->refusal($e)['error']);
        }
    }
}
