<?php

namespace Tey\Kit\Features\Mcp\Methods;

use Illuminate\Support\Facades\Cache;
use Laravel\Mcp\Server\Methods\ListTools as BaseListTools;
use Laravel\Mcp\Server\ServerContext;
use Laravel\Mcp\Transport\JsonRpcRequest;
use Laravel\Mcp\Transport\JsonRpcResponse;
use Tey\Kit\Features\Core\Principal;

/**
 * tools/list, reused per connection for kit.mcp.list_cache_seconds, so an assistant's reconnect storm does not rebuild every tool's schema and gate each time.
 * Keyed by the connection (which names one workspace) and the page asked for. A call still checks its tool's gate, so a list stale by a permission change only lists.
 */
final class ListTools extends BaseListTools
{
    public function handle(JsonRpcRequest $request, ServerContext $context): JsonRpcResponse
    {
        $seconds = (int) config('kit.mcp.list_cache_seconds', 60);
        $principal = request()->attributes->get('mcp.principal');
        if ($seconds <= 0 || ! $principal instanceof Principal || $principal->connectionId === null) {
            return parent::handle($request, $context);
        }
        $key = 'kit-mcp-tools|'.$principal->connectionId.'|'.md5(json_encode([$request->cursor(), $request->get('per_page')]));
        // Cached as the JSON the client receives, not the PHP result: a tool's inputSchema holds schema objects, which a store that unserializes without
        // allowed classes (cache.serializable_classes false) would turn into __PHP_Incomplete_Class. Decoded as objects, so an empty `properties` stays {}.
        $json = Cache::remember($key, $seconds, fn (): string => json_encode(parent::handle($request, $context)->toArray()['result'] ?? [], JSON_THROW_ON_ERROR));

        return JsonRpcResponse::result($request->id, (array) json_decode($json, false, 512, JSON_THROW_ON_ERROR));
    }
}
