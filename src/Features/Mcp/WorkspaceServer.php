<?php

namespace Tey\Kit\Features\Mcp;

use Illuminate\Container\Container;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Laravel\Mcp\Server;
use Laravel\Mcp\Server\ServerContext;
use Laravel\Mcp\Transport\JsonRpcRequest;
use Laravel\Mcp\Transport\JsonRpcResponse;
use Tey\Kit\Features\Core\Registry;
use Tey\Kit\Features\Mcp\Methods\CallTool;
use Tey\Kit\Features\Mcp\Methods\ListTools;
use Tey\Kit\Features\Mcp\Methods\ReadResource;

/**
 * The workspace MCP server. A host names it for its own assistants with `kit.mcp.server.name` and `kit.mcp.server.instructions`; unset, it is named for the app
 * (`app.name`) and its instructions name the app and the areas its enabled tools cover (defaultInstructions()).
 * It carries MCP's multi round-trip requests for ConsentGate: a call's `inputResponses` and `requestState` reach the gate, and the gate's `input_required` is sent in place of the tool's result.
 */
final class WorkspaceServer extends Server
{
    protected string $name = 'Workspace operations';

    protected string $version = '0.1.0';

    protected function boot(): void
    {
        // Unset, the server is the app (`app.name`), and its instructions say what the app's enabled tools cover, so an agent picks it for questions about the app.
        $name = config('kit.mcp.server.name');
        $instructions = config('kit.mcp.server.instructions');
        $this->name = self::filled($name) ? $name : (self::filled(config('app.name')) ? (string) config('app.name') : $this->name);
        $this->instructions = self::filled($instructions) ? $instructions : self::defaultInstructions();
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

    /** Whether the app set `kit.mcp.server.instructions` itself; kit:preflight advises it while not. */
    public static function hasOwnInstructions(): bool
    {
        return self::filled(config('kit.mcp.server.instructions'));
    }

    /**
     * The instructions an app that sets none gets: its name and the areas its enabled tools cover ("Tools for Acme, covering its schedule, notes and settings. ...").
     * A tool's area is its `#[Capability]`, else the capability its `ABILITY` is gated by, as the capability's last segment in words (`workspace.time_off` is "time off").
     */
    public static function defaultInstructions(): string
    {
        $registry = app(Registry::class);
        $areas = [];
        foreach ($registry->mcpTools() as $tool) {
            $capability = Capability::of($tool)?->capability ?? (defined($tool.'::ABILITY') ? $registry->capabilityFor((string) $tool::ABILITY) : null);
            $area = $capability === null ? '' : trim(str_replace(['_', '-'], ' ', Str::afterLast($capability, '.')));
            if ($area !== '' && ! in_array($area, $areas, true)) {
                $areas[] = $area;
            }
        }
        $app = self::filled(config('app.name')) ? (string) config('app.name') : 'this app';

        return 'Tools for '.$app.($areas === [] ? '' : ', covering its '.Arr::join($areas, ', ', ' and ')).'. Use them for any question about '.$app.'. Writes require the current version and a stable intent key.';
    }

    private static function filled(mixed $value): bool
    {
        return is_string($value) && trim($value) !== '';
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
