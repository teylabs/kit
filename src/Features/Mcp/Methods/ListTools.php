<?php

namespace Tey\Kit\Features\Mcp\Methods;

use Illuminate\Support\Facades\Cache;
use Laravel\Mcp\Server\Methods\ListTools as BaseListTools;
use Laravel\Mcp\Server\Pagination\CursorPaginator;
use Laravel\Mcp\Server\ServerContext;
use Laravel\Mcp\Transport\JsonRpcRequest;
use Laravel\Mcp\Transport\JsonRpcResponse;
use Tey\Kit\Features\Core\Principal;
use Tey\Kit\Features\Mcp\Http\AuthorizationView;
use Tey\Kit\Features\Mcp\McpProvider;
use Tey\Kit\Features\Mcp\Operations\WorkspaceConnection;
use Tey\Kit\Features\Workspaces\Workspaces;

/**
 * tools/list, reused per connection for kit.mcp.list_cache_seconds, so an assistant's reconnect storm does not rebuild every tool's schema and gate each time.
 * Keyed by the connection, the workspaces it covers with their scopes, and the page asked for. A call still checks its tool's gate, so a list stale by a permission
 * change only lists.
 *
 * A connection covering one workspace lists as before. One covering several lists the union: each tool usable in at least one of them, gated in each workspace in turn,
 * with an optional `workspace` argument and a note of the workspaces it is usable in (`_meta.workspaces`, and the description, which most assistants read).
 */
final class ListTools extends BaseListTools
{
    public function handle(JsonRpcRequest $request, ServerContext $context): JsonRpcResponse
    {
        $seconds = (int) config('kit.mcp.list_cache_seconds', 60);
        $principal = request()->attributes->get('mcp.principal');
        $bound = $principal instanceof Principal && $principal->connectionId !== null;
        $build = function () use ($request, $context, $principal, $bound): array {
            // Set by BindMcpConnection; without it (no bound request) the list is the current workspace's, as before 0.76.
            $covered = (array) request()->attributes->get('mcp.workspaces', []);

            return count($covered) > 1 ? $this->union($request, $context, $principal, $covered) : (parent::handle($request, $context)->toArray()['result'] ?? []);
        };
        if ($seconds <= 0 || ! $bound) {
            return $bound ? JsonRpcResponse::result($request->id, $build()) : parent::handle($request, $context);
        }
        // A change to the workspaces a connection covers (extend, revoke, a removed grant) moves its version on (forget()), so the next list is rebuilt.
        $version = (int) Cache::get(self::versionKey($principal->connectionId), 0);
        $key = 'kit-mcp-tools|'.$principal->connectionId.($version === 0 ? '' : '|v'.$version).'|'.md5(json_encode([$request->cursor(), $request->get('per_page')]));
        // The covered set, read fresh each request: a workspace deleted (which the workspaces feature does without calling forget()) or added changes the key.
        $covered = (array) request()->attributes->get('mcp.workspaces', []);
        if (count($covered) > 1) {
            $key .= '|'.md5(json_encode($covered));
        }
        // Cached as the JSON the client receives, not the PHP result: a tool's inputSchema holds schema objects, which a store that unserializes without
        // allowed classes (cache.serializable_classes false) would turn into __PHP_Incomplete_Class. Decoded as objects, so an empty `properties` stays {}.
        $json = Cache::remember($key, $seconds, fn (): string => json_encode($build(), JSON_THROW_ON_ERROR));

        return JsonRpcResponse::result($request->id, (array) json_decode($json, false, 512, JSON_THROW_ON_ERROR));
    }

    private static function versionKey(int $connectionId): string
    {
        return 'kit-mcp-tools-version|'.$connectionId;
    }

    /** Drops a connection's cached lists: its workspaces or their scopes changed. */
    public static function forget(int $connectionId): void
    {
        Cache::forever(self::versionKey($connectionId), (int) Cache::get(self::versionKey($connectionId), 0) + 1);
    }

    /** The most workspaces one list gates its tools in (`kit.mcp.max_workspaces`, 25 by default). */
    public static function maxWorkspaces(): int
    {
        return max(1, (int) config('kit.mcp.max_workspaces', 25));
    }

    /**
     * @param  list<int>  $covered
     * @return array<string, mixed>
     */
    private function union(JsonRpcRequest $request, ServerContext $context, Principal $principal, array $covered): array
    {
        $tools = $usable = [];
        foreach (array_slice($covered, 0, self::maxWorkspaces()) as $id) {
            if (! McpProvider::allowed($id) || ! AuthorizationView::allows($principal->actorId, $id)) {
                continue;
            }
            Workspaces::run($id, function () use ($context, &$tools, &$usable): void {
                $slug = (string) Workspaces::current()?->slug;
                foreach ($context->tools() as $tool) {
                    $tools[$tool->name()] ??= $tool->toArray();
                    $usable[$tool->name()][] = $slug;
                }
            });
        }
        $listed = [];
        foreach ($tools as $name => $tool) {
            $tool['description'] = rtrim((string) $tool['description']).' Usable in: '.implode(', ', $usable[$name]).'.';
            $tool['_meta'] = [...(array) ($tool['_meta'] ?? []), 'workspaces' => $usable[$name]];
            $properties = (array) ($tool['inputSchema']['properties'] ?? []);
            $properties['workspace'] = ['type' => 'string', 'description' => 'The workspace (its slug) to run in; workspaces_list lists them. Defaults to the connection\'s first workspace.'];
            $tool['inputSchema']['properties'] = $properties;
            $listed[] = $tool;
        }

        return (new CursorPaginator(collect($listed), $context->perPage($request->get('per_page')), $request->cursor()))->paginate('tools');
    }
}
