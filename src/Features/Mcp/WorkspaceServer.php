<?php

namespace Tey\Kit\Features\Mcp;

use Illuminate\Container\Container;
use Laravel\Mcp\Server;
use Laravel\Mcp\Server\ServerContext;
use Laravel\Mcp\Transport\JsonRpcRequest;
use Laravel\Mcp\Transport\JsonRpcResponse;
use Tey\Kit\Features\Core\Registry;
use Tey\Kit\Features\Mcp\Methods\CallTool;
use Tey\Kit\Features\Mcp\Methods\ListTools;
use Tey\Kit\Features\Mcp\Methods\ReadResource;

/**
 * The workspace MCP server. A host names it for its own assistants with `kit.mcp.server.name` and `kit.mcp.server.instructions`; unset, the kit's defaults stand.
 * It carries MCP's multi round-trip requests for ConsentGate: a call's `inputResponses` and `requestState` reach the gate, and the gate's `input_required` is sent in place of the tool's result.
 */
final class WorkspaceServer extends Server
{
    protected string $name = 'Workspace operations';

    protected string $version = '0.1.0';

    protected string $instructions = 'Read and update the approved workspace settings. Writes require the current version and a stable intent key.';

    protected function boot(): void
    {
        $name = config('kit.mcp.server.name');
        $instructions = config('kit.mcp.server.instructions');
        if (is_string($name) && trim($name) !== '') {
            $this->name = $name;
        }
        if (is_string($instructions) && trim($instructions) !== '') {
            $this->instructions = $instructions;
        }
        // One page holds every tool by default: some assistants read the first list answer only, so laravel/mcp's 15 would hide the rest. Never above its maximum.
        $size = filter_var(config('kit.mcp.server.page_size', 50), FILTER_VALIDATE_INT);
        $this->defaultPaginationLength = max(1, min($size === false ? 50 : $size, $this->maxPaginationLength));
        $this->tools = app(Registry::class)->mcpTools();
        // The host's resources (docs, workspace-scoped content), gated like the tools; listed and read under the same admission.
        $this->resources = app(Registry::class)->mcpResourceInstances();
        $this->addMethod('tools/call', CallTool::class);
        $this->addMethod('tools/list', ListTools::class);
        $this->addMethod('resources/read', ReadResource::class);
    }

    /** A call's `inputResponses` and `requestState`, which laravel/mcp's Request leaves out, are the gate's while the method runs. */
    protected function runMethodHandle(JsonRpcRequest $request, ServerContext $context): iterable|JsonRpcResponse
    {
        // `workspace` picked the workspace the call runs in (BindMcpConnection): it is taken out here, before laravel/mcp binds the tool's arguments, so a tool never
        // sees it and still refuses any argument it does not name.
        if ($request->method === 'tools/call' && is_array($request->params['arguments'] ?? null)) {
            unset($request->params['arguments']['workspace']);
        }
        $container = Container::getInstance();
        $container->instance(ConsentGate::RETRY, array_intersect_key($request->params, ['inputResponses' => true, 'requestState' => true]));
        try {
            return parent::runMethodHandle($request, $context);
        } finally {
            $container->forgetInstance(ConsentGate::RETRY);
        }
    }

    /** laravel/mcp marks every result `complete`; a tools/call the gate asked about is sent as `input_required` instead, its result's fields overriding the default. */
    protected function send(JsonRpcResponse $response, ServerContext $context, ?JsonRpcRequest $request = null): void
    {
        $container = Container::getInstance();
        if ($container->bound(ConsentGate::INPUT_REQUIRED)) {
            $input = $container->make(ConsentGate::INPUT_REQUIRED);
            $container->forgetInstance(ConsentGate::INPUT_REQUIRED);
            if ($request?->method === 'tools/call' && ! $request->isLegacy() && array_key_exists('result', $response->content)) {
                $response->content['result'] = ['resultType' => 'input_required', ...$input];
            }
        }
        parent::send($response, $context, $request);
    }
}
