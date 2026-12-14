<?php

namespace Tey\Kit\Features\Mcp\Http\Middleware;

use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use League\OAuth2\Server\RequestTypes\AuthorizationRequest;
use Tey\Kit\Features\Core\Audit;
use Tey\Kit\Features\Mcp\Http\AuthorizationView;
use Tey\Kit\Features\Mcp\Http\OAuthMetadata;
use Tey\Kit\Features\Mcp\McpProvider;
use Tey\Kit\Features\Mcp\OAuthErrorPage;
use Tey\Kit\Features\Mcp\Operations\WorkspaceConnection;

/**
 * Runs around Passport's approve. Each chosen workspace (`workspaces[]`, or the one `workspace` an older page posts) must be one the person is an active member of and may open a connection in; anything else is refused with 403
 * before Passport issues a code. Requested narrow scopes the person may not hold there, or whose tools are all off, are dropped from the grant and the code; when none
 * can be granted, the person gets the kit's page (403) instead of a code. When Passport answers with a code, a pending connection is made in that workspace for this person and client, with no token yet: the
 * first access token the client gets for the person (the code exchange) takes it (`RebindConnection`). An unused pending connection lapses with the code.
 */
class BindConsentWorkspace
{
    /** How long a pending connection waits for its code to be exchanged: Passport's authorization codes live ten minutes. */
    public const PENDING_TTL = 600;

    public function handle(Request $request, Closure $next): mixed
    {
        $user = $request->user();
        abort_unless($user !== null, 403);
        $userId = (int) $user->getAuthIdentifier();
        // The workspaces approved: the ticked `workspaces[]` (0.77), or the one `workspace` an older page posts. Every id must be one the person may connect an agent to,
        // and that kit.mcp.allowed lets agents into; one that is not (a forged id) refuses the whole approval before Passport issues a code.
        $posted = $request->has('workspaces') ? $request->input('workspaces') : [$request->input('workspace')];
        abort_unless(is_array($posted) && array_is_list($posted) && $posted !== [] && count($posted) <= 100, 403);
        $chosen = [];
        foreach ($posted as $id) {
            $id = filter_var($id, FILTER_VALIDATE_INT);
            abort_unless($id !== false && AuthorizationView::allows($userId, $id), 403);
            abort_unless(McpProvider::allowed($id), 403, 'connection_denied');
            $chosen[$id] = $id;
        }
        // "Every workspace, including new ones": each workspace the page could offer is approved too, and the connection covers ones the person joins later.
        $every = $request->boolean('all_workspaces');
        if ($every) {
            foreach (AuthorizationView::workspaces($user) as $offered) {
                $chosen[$offered['id']] ??= $offered['id'];
            }
        }
        // The default (a call naming no workspace runs there): the posted `workspace` when it is approved, else the first ticked.
        $default = filter_var($request->input('workspace'), FILTER_VALIDATE_INT);
        $workspace = $default !== false && isset($chosen[$default]) ? $default : array_key_first($chosen);
        $pending = $request->session()->get('authRequest');
        $authRequest = is_string($pending) ? unserialize($pending, ['allowed_classes' => [AuthorizationRequest::class, \Laravel\Passport\Bridge\Client::class, \Laravel\Passport\Bridge\Scope::class, \Laravel\Passport\Bridge\User::class]]) : null;
        if (! $authRequest instanceof AuthorizationRequest) {
            // No request to approve: Passport refuses it itself.
            return $next($request);
        }
        $requested = array_map(fn ($scope): string => $scope->getIdentifier(), $authRequest->getScopes());
        // An explicit scope in the OAuth request is not a grant: it is dropped here and comes back only as a ticked box below.
        $explicit = app(\Tey\Kit\Features\Core\Registry::class)->explicitScopes();
        $narrow = array_values(array_diff($requested, ['mcp:use', WorkspaceConnection::ACTS_AS_ME, ...array_keys($explicit)]));
        // OAuth lets the server grant fewer scopes than asked for (RFC 6749 §3.3): a narrow scope is granted when it can be (grantable, with a tool served) and the
        // person may hold it in every approved workspace; the rest are dropped. A narrow grant must keep the connection ability, as one on the AI assistants page must.
        $offered = array_intersect(WorkspaceConnection::grantableScopes(), OAuthMetadata::scopes());
        $kept = array_values(array_filter($narrow, fn (string $scope): bool => in_array($scope, $offered, true) && array_filter($chosen, fn (int $id): bool => ! AuthorizationView::allows($userId, $id, $scope)) === []));
        if ($narrow !== [] && ! in_array(WorkspaceConnection::baseAbility(), $kept, true)) {
            return OAuthErrorPage::render($request, 'access_denied', 'Your role in the workspaces you chose allows none of the access this app asked for.', 403);
        }
        $scopes = $narrow === [] ? [WorkspaceConnection::ACTS_AS_ME] : $kept;
        sort($scopes);
        // Explicit grants come only from the ticked boxes, never from the OAuth scope parameter: each must be an explicit scope the person may hold in the chosen workspace.
        $granted = $request->input('grants', []);
        abort_unless(is_array($granted) && array_is_list($granted), 403);
        // Each grant goes to every approved workspace where the person may hold it, and must be one they may hold in the default, with its tool on (the page offers no other).
        $unserved = OAuthMetadata::unserved();
        foreach ($granted as $scope) {
            abort_unless(is_string($scope) && isset($explicit[$scope]) && ! in_array($scope, $unserved, true) && AuthorizationView::allows($userId, $workspace, $scope), 403);
        }
        $base = array_values(array_diff($scopes, array_keys($explicit)));
        $each = [];
        foreach ($chosen as $id) {
            $held = array_values(array_unique([...$base, ...array_filter($granted, fn (string $scope): bool => $id === $workspace || AuthorizationView::allows($userId, $id, $scope))]));
            sort($held);
            $each[$id] = $held;
        }
        $scopes = $each[$workspace];
        // The code, and so the token, carries only what was granted: mcp:use, the default workspace's scopes and the ticked grants, of those asked for.
        $authRequest->setScopes(array_values(array_filter($authRequest->getScopes(), fn ($scope): bool => in_array($scope->getIdentifier(), ['mcp:use', ...$scopes, ...$granted], true))));
        $request->session()->put('authRequest', serialize($authRequest));

        $response = $next($request);
        $location = $response instanceof RedirectResponse || $response->isRedirect() ? (string) $response->headers->get('Location') : '';
        parse_str((string) parse_url($location, PHP_URL_QUERY), $query);
        if (! in_array('mcp:use', $requested, true) || ! is_string($query['code'] ?? null)) {
            return $response;
        }
        // One unit: the connection, its workspaces and their approval audit entries (the entry is the connection's recorded creation for 0.82's backfill).
        DB::transaction(function () use ($workspace, $user, $authRequest, $scopes, $every, $base, $chosen, $each, $userId, $granted): void {
            $id = DB::table('mcp_connections')->insertGetId(['workspace_id' => $workspace, 'actor_id' => (int) $user->getAuthIdentifier(), 'oauth_token_id' => null, 'oauth_client_id' => (string) $authRequest->getClient()->getIdentifier(),
                'scopes' => json_encode($scopes, JSON_THROW_ON_ERROR), 'expires_at' => now()->addSeconds(self::PENDING_TTL), 'all_workspaces' => $every ? json_encode($base, JSON_THROW_ON_ERROR) : null, 'created_at' => now(), 'updated_at' => now()]);
            // One row per approved workspace with its scopes, the default first; each is audited in its own workspace, so its owners see it.
            foreach ([$workspace, ...array_values(array_diff($chosen, [$workspace]))] as $covered) {
                WorkspaceConnection::cover($id, $covered, $each[$covered], 'consent');
                app(Audit::class)->write($userId, $covered, 'workspace.connection.approved', ['connection_id' => $id, 'client_id' => $authRequest->getClient()->getIdentifier(), 'scopes' => $each[$covered], 'grants' => array_values(array_intersect($granted, $each[$covered])), 'all_workspaces' => $every]);
            }
        });

        return $response;
    }
}
