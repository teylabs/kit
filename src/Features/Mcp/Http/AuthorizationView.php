<?php

namespace Tey\Kit\Features\Mcp\Http;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Laravel\Passport\Client;
use Laravel\Passport\Passport;
use Symfony\Component\HttpFoundation\Response;
use Throwable;
use Tey\Kit\Features\Access\Access;
use Tey\Kit\Features\Core\Principal;
use Tey\Kit\Features\Core\Registry;
use Tey\Kit\Features\Mcp\McpProvider;
use Tey\Kit\Features\Mcp\Operations\WorkspaceConnection;
use Tey\Kit\Features\Mcp\Registration\Registrations;
use Tey\Kit\Features\Mcp\ViewModels\AuthorizeViewModel;
use Tey\Kit\Features\Workspaces\WorkspaceUrl;
use Tey\Kit\Features\Workspaces\Workspaces;

/** Passport's authorization view: the consent page, as an Inertia page. Passport has already refused an unknown client or an unregistered redirect_uri before it gets here. */
final class AuthorizationView
{
    /** @param  array{client: Client, user: Authenticatable, scopes: list<\Laravel\Passport\Scope>, request: Request, authToken: string}  $parameters */
    public function __invoke(array $parameters): Response
    {
        $request = $parameters['request'];
        $user = $parameters['user'];
        $workspaces = self::workspaces($user);
        $current = WorkspaceUrl::currentMemberId($request);
        $ids = array_column($workspaces, 'id');
        $labels = Passport::$scopes;
        // A scope whose tools are all off is not offered (consent drops it), and mcp:use already says "Act as you", so mcp:act beside it is not listed twice.
        $requested = array_map(fn ($scope): string => (string) $scope->id, $parameters['scopes']);
        $hidden = [...OAuthMetadata::unserved(), ...(in_array('mcp:use', $requested, true) ? [WorkspaceConnection::ACTS_AS_ME] : [])];
        $scopes = array_values(array_map(fn (string $id): array => ['key' => $id, 'label' => (string) ($labels[$id] ?? $id)], array_diff($requested, $hidden)));

        $client = $parameters['client'];
        // The redirect host Passport verified for this request, else the client's first; a self-registered client (or one shaped like it, before the record existed) is an unverified app.
        $redirect = $request->query('redirect_uri');
        $host = (string) (parse_url(is_string($redirect) && $redirect !== '' ? $redirect : (string) ($client->redirect_uris[0] ?? ''), PHP_URL_HOST) ?: '');
        $registered = Registrations::registered((string) $client->getKey()) || ($client->owner_id === null && $client->secret === null && $client->provider === null && ! $client->confidential());
        $chosen = in_array($current, $ids, true) ? $current : ($ids[0] ?? null);
        $model = new AuthorizeViewModel('Connect '.$client->name, (string) $client->name, $scopes, $workspaces, $chosen,
            route('passport.authorizations.approve'), route('passport.authorizations.deny'), $parameters['authToken'], (string) $request->session()->token(), $host, $registered, $chosen === null ? [] : self::grants((int) $user->getAuthIdentifier(), $chosen));

        return Inertia::render('Mcp/Authorize/Page', $model)->toResponse($request);
    }

    /**
     * The explicit grants the person may add in the workspace, unticked: each explicit scope whose ability Access allows them there. Approve checks the chosen workspace again.
     *
     * @return list<array{scope: string, label: string, explains: string, checked: bool}>
     */
    public static function grants(int $userId, int $workspaceId): array
    {
        $grants = [];
        $unserved = OAuthMetadata::unserved();
        foreach (app(Registry::class)->explicitScopes() as $scope => $grant) {
            if (! in_array($scope, $unserved, true) && self::allows($userId, $workspaceId, $scope)) {
                $grants[] = ['scope' => $scope, 'label' => $grant['label'], 'explains' => $grant['explains'], 'checked' => false];
            }
        }

        return $grants;
    }

    /** @return list<array{id: int, name: string}> The workspaces the person is an active member of, may open a connection in (the connection ability), and kit.mcp.allowed lets agents into. */
    public static function workspaces(Authenticatable $user): array
    {
        $allowed = [];
        foreach (Workspaces::query()->memberOf($user)->orderBy('name')->get() as $workspace) {
            if (McpProvider::allowed((int) $workspace->getKey()) && self::allows((int) $user->getAuthIdentifier(), (int) $workspace->getKey())) {
                $allowed[] = ['id' => (int) $workspace->getKey(), 'name' => (string) $workspace->name];
            }
        }

        return $allowed;
    }

    /** Whether the person may bind a connection to the workspace: Access's full check of the ability (the connection ability by default), run inside it. Any refusal is no. */
    public static function allows(int $userId, int $workspaceId, ?string $ability = null): bool
    {
        try {
            Workspaces::run($workspaceId, function () use ($userId, $ability) {
                return app(Access::class)->authorize(new Principal($userId), $ability ?? WorkspaceConnection::baseAbility());
            });

            return true;
        } catch (Throwable) {
            return false;
        }
    }
}
