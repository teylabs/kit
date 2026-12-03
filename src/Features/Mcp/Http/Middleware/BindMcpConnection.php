<?php

namespace Tey\Kit\Features\Mcp\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Laravel\Passport\AccessToken;
use Laravel\Passport\Token;
use Tey\Kit\Features\Access\Access;
use Tey\Kit\Features\Core\Principal;
use Tey\Kit\Features\Core\Users;
use Tey\Kit\Features\Mcp\McpProvider;
use Tey\Kit\Features\Mcp\Operations\WorkspaceConnection;
use Tey\Kit\Features\Workspaces\Workspaces;

class BindMcpConnection
{
    public function handle(Request $request, Closure $next): mixed
    {
        $user = $request->user();
        $token = Users::is($user) ? $user->currentAccessToken() : null;
        abort_unless($request->bearerToken() !== null && $token instanceof AccessToken, 401);
        $fresh = Token::query()->whereKey($token->oauth_access_token_id)->where('user_id', $user->id)->where('revoked', false)->where('expires_at', '>', now())->first();
        // No live token row (revoked, expired, another person's): a 401 on the one address, so the assistant authorizes again; a connection's own address keeps its 403.
        abort_unless($fresh, $request->route('connection') === null ? 401 : 403);
        abort_unless($token->can('mcp:use') && $fresh->client_id === $token->oauth_client_id && $fresh->can('mcp:use') && $fresh->client && ! $fresh->client->revoked && $fresh->client->hasGrantType('authorization_code'), 403);
        $origin = $request->header('Origin');
        abort_if($origin !== null && $origin !== rtrim(config('app.url'), '/'), 403);
        $live = DB::table('mcp_connections')->where('actor_id', $user->id)->where('oauth_token_id', $fresh->id)->whereNull('revoked_at')->where('expires_at', '>', now());
        if ($request->route('connection') === null) {
            // The one address (/mcp): the token's own connection. None (unbound, revoked, expired) or more than one is a 401, so the assistant authorizes again.
            $matches = $live->limit(2)->get();
            abort_unless($matches->count() === 1, 401);
            $connection = $matches->first();
        } else {
            // A connection's own address must name the token's connection.
            $connection = $live->where('id', $request->route('connection'))->first();
            abort_unless($connection, 403);
        }
        $principal = new Principal((int) $user->id, (int) $connection->id);
        $request->attributes->set('mcp.principal', $principal);
        $request->attributes->set('mcp.client', $fresh->client->name);
        $target = (int) $connection->workspace_id;
        // The workspaces the connection covers, default first, for tools/list (ListTools) to gate its tools in each.
        $request->attributes->set('mcp.workspaces', WorkspaceConnection::workspaces((int) $connection->id));
        // A tools/call naming a workspace (its slug) runs there: only one this connection covers (a live row), where the person is an active member allowed the
        // connection ability and kit.mcp.allowed lets agents in. Anything else is not_found (CallTool answers it), and no other workspace is entered.
        $named = self::named($request);
        if ($named !== null) {
            $id = Workspaces::query()->where('slug', $named)->value('id');
            $id = $id === null ? null : (int) $id;
            if ($id !== null && WorkspaceConnection::coverage((int) $connection->id, (int) $user->id, $id) !== null && McpProvider::allowed($id) && \Tey\Kit\Features\Mcp\Http\AuthorizationView::allows((int) $user->id, $id)) {
                $target = $id;
            } else {
                // Refused: no workspace is entered, and CallTool answers not_found before any tool runs.
                $request->attributes->set('mcp.workspace_refused', 'not_found');

                return $next($request);
            }
        }

        // A workspace the app no longer lets agents into (kit.mcp.allowed): refused before the call runs, the connection kept so it can still be revoked. A call naming
        // another covered workspace that is allowed runs there.
        abort_unless($target !== (int) $connection->workspace_id || McpProvider::allowed($target), 403, 'connection_denied');

        return Workspaces::run($target, function () use ($principal, $request, $next) {
            app(Access::class)->authorize($principal, WorkspaceConnection::baseAbility());

            return $next($request);
        });
    }

    /** The `workspace` a tools/call names in its arguments, or null when it names none. A non-string value names a workspace no connection covers. */
    public static function named(Request $request): ?string
    {
        $body = json_decode((string) $request->getContent(), true);
        if (! is_array($body) || ($body['method'] ?? null) !== 'tools/call' || ! is_array($body['params']['arguments'] ?? null) || ! array_key_exists('workspace', $body['params']['arguments'])) {
            return null;
        }
        $named = $body['params']['arguments']['workspace'];

        return is_string($named) ? $named : '';
    }
}
