<?php

namespace Tey\Kit\Features\Mcp\Methods;

use Generator;
use Laravel\Mcp\Server\Methods\CallTool as BaseCallTool;
use Laravel\Mcp\Server\ServerContext;
use Laravel\Mcp\Transport\JsonRpcRequest;
use Laravel\Mcp\Transport\JsonRpcResponse;
use Tey\Kit\Features\Core\Principal;
use Tey\Kit\Features\Core\Registry;
use Tey\Kit\Features\Mcp\CapabilityTool;
use Tey\Kit\Features\Mcp\ConsentGate;
use Throwable;

/**
 * A call to a tool its capability leaves out of the list is refused as the tool would refuse it (`capability_unavailable` or `entitlement_unavailable`), not
 * reported as an unknown tool, so an assistant holding an old list learns why. Present tools, and names no feature registered, behave as laravel/mcp's.
 * A hand-written tool that is not read only is first put to the host's WriteGuard (`ConsentGate::guardWrite()`); a CapabilityTool asks it itself, on any server.
 */
final class CallTool extends BaseCallTool
{
    public function handle(JsonRpcRequest $request, ServerContext $context): Generator|JsonRpcResponse
    {
        // A workspace BindMcpConnection could not enter for this connection is not_found, before any tool runs (WorkspaceServer has already taken `workspace` out).
        if (request()->attributes->get('mcp.workspace_refused') !== null) {
            return JsonRpcResponse::result($request->id, ['content' => [['type' => 'text', 'text' => 'not_found']], 'isError' => true]);
        }
        $name = $request->params['name'] ?? null;
        if (is_string($name) && ! $context->tools()->contains(fn ($tool): bool => $tool->name() === $name)) {
            foreach (app(Registry::class)->mcpTools() as $class) {
                $tool = app($class);
                if ($tool->name() === $name && method_exists($tool, 'unavailable') && ($reason = $tool->unavailable()) !== null) {
                    return JsonRpcResponse::result($request->id, ['content' => [['type' => 'text', 'text' => $reason]], 'isError' => true]);
                }
            }
        }

        $tool = is_string($name) ? $context->tools()->first(fn ($tool): bool => $tool->name() === $name) : null;
        if ($tool !== null && ! $tool instanceof CapabilityTool) {
            try {
                $principal = request()->attributes->get('mcp.principal');
                ConsentGate::guardWrite($tool, $principal instanceof Principal ? $principal : null);
            } catch (Throwable $e) {
                $refusal = app(ConsentGate::class)->refusal($e);

                return JsonRpcResponse::result($request->id, ['content' => [['type' => 'text', 'text' => $refusal['error']]], 'isError' => true, ...(count($refusal) > 1 ? ['structuredContent' => $refusal] : [])]);
            }
        }

        return parent::handle($request, $context);
    }
}
