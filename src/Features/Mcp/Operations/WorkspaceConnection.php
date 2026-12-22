<?php

namespace Tey\Kit\Features\Mcp\Operations;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Laravel\Passport\Token;
use Lorisleiva\Actions\Concerns\AsAction;
use RuntimeException;
use Tey\Kit\Features\Access\Access;
use Tey\Kit\Features\Core\Audit;
use Tey\Kit\Features\Core\Principal;
use Tey\Kit\Features\Core\Registry;
use Tey\Kit\Features\Mcp\McpProvider;
use Tey\Kit\Features\Workspaces\Workspaces;

class WorkspaceConnection
{
    use AsAction;

    /** The default broad grant: the connection acts as the person, and Access's role, policy, capability and entitlement checks decide each call. */
    public const ACTS_AS_ME = 'mcp:act';

    /** The ability (and, through `workspace.connections.manage`, the permission owners and admins hold) to see and revoke other members' connections. */
    public const MANAGE = 'connections.manage';

    public function approve(Principal $principal, array $input): array
    {
        if ($principal->connectionId !== null || array_diff(array_keys($input), ['token_id', 'scopes', 'intent_key'])) {
            throw new RuntimeException('unknown_arguments');
        }
        $grantable = self::grantableScopes();
        $data = Validator::make($input, ['token_id' => ['required', 'string', 'max:100'], 'scopes' => ['required', 'array', 'min:1', 'max:'.max(1, count($grantable))], 'scopes.*' => ['required', 'string', 'distinct', Rule::in($grantable)], 'intent_key' => ['required', 'string', 'max:120']])->validate();
        // Belt and braces: grantableScopes() already leaves explicit scopes out; one posted anyway (a token that asked for it) is refused, never bound.
        if (array_intersect($data['scopes'], array_keys(app(Registry::class)->explicitScopes())) !== []) {
            throw ValidationException::withMessages(['scopes' => 'An explicit grant is given on the consent page only.']);
        }
        sort($data['scopes']);
        if (! in_array(self::baseAbility(), $data['scopes'], true) && ! in_array(self::ACTS_AS_ME, $data['scopes'], true)) {
            throw new RuntimeException('connection_denied');
        }

        return DB::transaction(function () use ($principal, $data): array {
            foreach ($data['scopes'] as $scope) {
                $workspace = app(Access::class)->authorize($principal, $scope === self::ACTS_AS_ME ? self::baseAbility() : $scope);
            }
            Workspaces::query()->whereKey($workspace->id)->lockForUpdate()->firstOrFail();
            $token = Token::query()->whereKey($data['token_id'])->where('user_id', $principal->actorId)->where('revoked', false)->where('expires_at', '>', now())->first();
            if (! $token || ! $token->client || $token->client->revoked || ! $token->client->hasGrantType('authorization_code') || ! $token->can('mcp:use') || array_filter($data['scopes'], fn (string $scope): bool => ! self::tokenCovers($token->scopes, $scope))) {
                throw new RuntimeException('connection_denied');
            }
            $fingerprint = hash('sha256', json_encode([$workspace->id, $data['token_id'], $data['scopes']], JSON_THROW_ON_ERROR));
            $previous = DB::table('mcp_connections')->where('actor_id', $principal->actorId)->where('intent_key', $data['intent_key'])->first();
            if ($previous) {
                if ($previous->fingerprint !== $fingerprint) {
                    throw new RuntimeException('connection_intent_conflict');
                }
                if ($previous->revoked_at !== null) {
                    throw new RuntimeException('connection_revoked');
                }

                return ['id' => $previous->id, 'created' => false];
            }
            if (DB::table('mcp_connections')->where('workspace_id', $workspace->id)->where('actor_id', $principal->actorId)->where('oauth_token_id', $token->id)->whereNull('revoked_at')->where('expires_at', '>', now())->exists()) {
                throw new RuntimeException('connection_active');
            }
            $id = DB::table('mcp_connections')->insertGetId(['workspace_id' => $workspace->id, 'actor_id' => $principal->actorId, 'oauth_token_id' => $token->id, 'scopes' => json_encode($data['scopes'], JSON_THROW_ON_ERROR), 'intent_key' => $data['intent_key'], 'fingerprint' => $fingerprint, 'expires_at' => $token->expires_at, 'created_at' => now(), 'updated_at' => now()]);
            self::cover($id, (int) $workspace->id, $data['scopes'], 'consent');

            app(Audit::class)->write($principal->actorId, $workspace->id, 'workspace.connection.approved', ['connection_id' => $id, 'client_id' => $token->client_id, 'scopes' => $data['scopes']]);

            return ['id' => $id, 'created' => true];
        });
    }

    /** Records that a connection covers a workspace, with that workspace's scopes. */
    public static function cover(int $connectionId, int $workspaceId, array $scopes, string $via): void
    {
        DB::table('mcp_connection_workspaces')->insert(['connection_id' => $connectionId, 'workspace_id' => $workspaceId, 'scopes' => json_encode(array_values($scopes), JSON_THROW_ON_ERROR), 'added_via' => $via, 'created_at' => now()]);
    }

    /**
     * The scopes a live connection of the person holds in a workspace, or null when it does not cover it. The connection's own workspace (mcp_connections.workspace_id,
     * its default) is the connection row, as before 0.76; any other is its live mcp_connection_workspaces row. Revoking the default moves the default (revoke()), so
     * the default is never a revoked row while the connection lives.
     *
     * Read once per request (RequestMemo): the binding, the tool gates and each operation's connection guard share it, and any write in the request (a revoke, a
     * removed grant, extend()) empties the memo, so a later check reads afresh. `$fresh` always reads the database: Context::principal's check just before a call runs.
     *
     * @return list<string>|null
     */
    public static function coverage(int $connectionId, int $actorId, int $workspaceId, bool $fresh = false): ?array
    {
        if (! $fresh) {
            return \Tey\Kit\Features\Core\RequestMemo::instance()->get('mcp-coverage:'.$connectionId.':'.$actorId.':'.$workspaceId, fn (): ?array => self::coverage($connectionId, $actorId, $workspaceId, true));
        }
        $connection = DB::table('mcp_connections')->where('id', $connectionId)->where('actor_id', $actorId)->whereNull('revoked_at')->first();
        if ($connection === null) {
            return null;
        }
        if ((int) $connection->workspace_id === $workspaceId) {
            // Fail closed: a default whose own row is revoked covers nothing.
            $revoked = DB::table('mcp_connection_workspaces')->where('connection_id', $connectionId)->where('workspace_id', $workspaceId)->whereNotNull('revoked_at')->exists();

            return $revoked ? null : (array) json_decode((string) $connection->scopes, true);
        }
        $row = DB::table('mcp_connection_workspaces')->where('connection_id', $connectionId)->where('workspace_id', $workspaceId)->first();
        if ($row !== null) {
            return $row->revoked_at === null ? (array) json_decode((string) $row->scopes, true) : null;
        }

        // "Every workspace, including new ones": a workspace with no row is covered while the person is an active member there.
        return $connection->all_workspaces !== null && self::member($actorId, $workspaceId) ? (array) json_decode((string) $connection->all_workspaces, true) : null;
    }

    /**
     * Limits a query on mcp_connections to those that work in the workspace: its default, a live row there, or "every workspace" with its person an active member
     * and no row (a revoked row keeps it out). For the AI assistants page and the skipped-consent reuse, which must find what an owner can revoke there.
     */
    public static function coveringWorkspace(\Illuminate\Database\Query\Builder $query, int $workspaceId): \Illuminate\Database\Query\Builder
    {
        $rows = fn ($rows) => $rows->from('mcp_connection_workspaces')->whereColumn('mcp_connection_workspaces.connection_id', 'mcp_connections.id')->where('mcp_connection_workspaces.workspace_id', $workspaceId);

        return $query->where(fn ($query) => $query->where('mcp_connections.workspace_id', $workspaceId)
            ->orWhereExists(fn ($live) => $rows($live)->whereNull('mcp_connection_workspaces.revoked_at'))
            ->orWhere(fn ($every) => $every->whereNotNull('mcp_connections.all_workspaces')->whereNotExists($rows)
                ->whereIn('mcp_connections.actor_id', \Tey\Concierge\Support\ConciergeModels::membership()::query()->where('workspace_id', $workspaceId)->where('status', \Tey\Concierge\Enums\MembershipStatus::Active)->select('user_id'))));
    }

    /**
     * Limits a query on mcp_connections to live ones: not revoked, and bound to an access token that is unrevoked and unexpired, or whose refresh token is
     * (the assistant can still refresh). A connection whose tokens have all lapsed, or still waiting for its token, is left out. Says nothing about
     * workspaces: combine it with coveringWorkspace() for one workspace.
     */
    public static function live(\Illuminate\Database\Query\Builder $query): \Illuminate\Database\Query\Builder
    {
        return $query->whereNull('mcp_connections.revoked_at')->whereNotNull('mcp_connections.oauth_token_id')->where(fn ($tokens) => $tokens
            ->whereExists(fn ($access) => $access->from('oauth_access_tokens')->whereColumn('oauth_access_tokens.id', 'mcp_connections.oauth_token_id')->where('oauth_access_tokens.revoked', false)->where('oauth_access_tokens.expires_at', '>', now()))
            ->orWhereExists(fn ($refresh) => $refresh->from('oauth_refresh_tokens')->whereColumn('oauth_refresh_tokens.access_token_id', 'mcp_connections.oauth_token_id')->where('oauth_refresh_tokens.revoked', false)->where('oauth_refresh_tokens.expires_at', '>', now())));
    }

    /** Whether the person is an active member of the workspace, and it is not closing. */
    private static function member(int $actorId, int $workspaceId): bool
    {
        $user = \Tey\Kit\Features\Core\Users::model()::query()->find($actorId);

        return $user !== null && Workspaces::query()->memberOf($user)->whereKey($workspaceId)->exists();
    }

    /** @return list<int> The workspaces a live connection covers: its default first, then the others in the order they were added. Read once per request (RequestMemo), as coverage(). */
    public static function workspaces(int $connectionId): array
    {
        return \Tey\Kit\Features\Core\RequestMemo::instance()->get('mcp-workspaces:'.$connectionId, fn (): array => self::readWorkspaces($connectionId));
    }

    /** @return list<int> */
    private static function readWorkspaces(int $connectionId): array
    {
        $default = DB::table('mcp_connections')->where('id', $connectionId)->whereNull('revoked_at')->value('workspace_id');
        if ($default === null) {
            return [];
        }
        $others = DB::table('mcp_connection_workspaces')->where('connection_id', $connectionId)->where('workspace_id', '!=', $default)->whereNull('revoked_at')->orderBy('id')->pluck('workspace_id')->all();
        $covered = [(int) $default, ...array_map('intval', $others)];
        // "Every workspace, including new ones": each of the person's workspaces with no row, live or revoked, after the rest.
        $connection = DB::table('mcp_connections')->where('id', $connectionId)->first(['actor_id', 'all_workspaces']);
        $user = $connection->all_workspaces === null ? null : \Tey\Kit\Features\Core\Users::model()::query()->find($connection->actor_id);
        if ($user !== null) {
            $rows = DB::table('mcp_connection_workspaces')->where('connection_id', $connectionId)->pluck('workspace_id')->map('intval')->all();
            foreach (Workspaces::query()->memberOf($user)->orderBy('id')->pluck('id') as $id) {
                if (! in_array((int) $id, [...$covered, ...$rows], true)) {
                    $covered[] = (int) $id;
                }
            }
        }

        return $covered;
    }

    /**
     * Adds a workspace to the calling connection, for a host tool that opens a workspace for the person (a `workspace_open`). Call it from the tool only, after the
     * host's own open succeeded: the tool's confirmation is the person's consent, so this asks nothing again. The person must be an active member allowed the
     * connection ability there, and kit.mcp.allowed must let agents in; a workspace an owner revoked the connection from is refused, never revived. The new workspace
     * gets the connection's non-explicit scopes the person may hold there (an explicit grant comes only from the consent checkbox). Audited in the added workspace.
     *
     * @return array{workspace_id: int, added: bool}
     */
    public function extend(Principal $principal, int $workspaceId): array
    {
        if ($principal->connectionId === null) {
            throw new RuntimeException('connection_denied');
        }

        return DB::transaction(function () use ($principal, $workspaceId): array {
            Workspaces::query()->whereKey($workspaceId)->lockForUpdate()->firstOrFail();
            $connection = DB::table('mcp_connections')->where('id', $principal->connectionId)->where('actor_id', $principal->actorId)->whereNull('revoked_at')->lockForUpdate()->first();
            if ($connection === null) {
                throw new RuntimeException('connection_denied');
            }
            if (self::coverage((int) $connection->id, $principal->actorId, $workspaceId) !== null) {
                return ['workspace_id' => $workspaceId, 'added' => false];
            }
            // An owner's revoke is final for that workspace.
            if (DB::table('mcp_connection_workspaces')->where('connection_id', $connection->id)->where('workspace_id', $workspaceId)->exists()) {
                throw new RuntimeException('connection_denied');
            }
            if (! \Tey\Kit\Features\Mcp\McpProvider::allowed($workspaceId) || ! \Tey\Kit\Features\Mcp\Http\AuthorizationView::allows($principal->actorId, $workspaceId)) {
                throw new RuntimeException('connection_denied');
            }
            $scopes = array_values(array_filter((array) json_decode((string) $connection->scopes, true), fn (string $scope): bool => ! self::explicit($scope)
                && ($scope === self::ACTS_AS_ME || \Tey\Kit\Features\Mcp\Http\AuthorizationView::allows($principal->actorId, $workspaceId, $scope))));
            sort($scopes);
            if (! in_array(self::ACTS_AS_ME, $scopes, true) && ! in_array(self::baseAbility(), $scopes, true)) {
                throw new RuntimeException('connection_denied');
            }
            self::cover((int) $connection->id, $workspaceId, $scopes, 'open');
            DB::table('mcp_connections')->where('id', $connection->id)->update(['updated_at' => now()]);
            \Tey\Kit\Features\Mcp\Methods\ListTools::forget((int) $connection->id);
            app(Audit::class)->write($principal->actorId, $workspaceId, 'workspace.connection.extended', ['connection_id' => (int) $connection->id, 'scopes' => $scopes]);

            return ['workspace_id' => $workspaceId, 'added' => true];
        });
    }

    /** The connection in this workspace: one whose default it is, or that covers it through a row (live or revoked). Null otherwise. */
    private static function inWorkspace(int $connectionId, int $workspaceId): ?object
    {
        return DB::table('mcp_connections')->where('id', $connectionId)->where(fn ($query) => $query->where('workspace_id', $workspaceId)
            ->orWhereExists(fn ($rows) => $rows->from('mcp_connection_workspaces')->whereColumn('mcp_connection_workspaces.connection_id', 'mcp_connections.id')->where('mcp_connection_workspaces.workspace_id', $workspaceId)))->first()
            // A connection covering every workspace is here too while its person is a member, so this workspace's owner can revoke it.
            ?? (($all = DB::table('mcp_connections')->where('id', $connectionId)->whereNotNull('all_workspaces')->first()) !== null && self::member((int) $all->actor_id, $workspaceId) ? $all : null);
    }

    /** The ability every connection must hold, and that opening or managing a connection checks. */
    public static function baseAbility(): string
    {
        return (string) config('kit.mcp.connection_ability', 'settings.read');
    }

    /** @return list<string> What a connection can be granted: acts-as-me first, then the optional narrow grants (the adopted features' ability scopes). */
    public static function grantableScopes(): array
    {
        $abilities = app(Registry::class)->abilityMap();

        // An explicit scope is never grantable here: it comes only from the consent page's ticked box, with its disclosure.
        $explicit = app(Registry::class)->explicitScopes();
        $narrow = array_values(array_filter(array_keys(app(Registry::class)->tokenScopes()), fn (string $scope): bool => isset($abilities[$scope]) && ! isset($explicit[$scope])));

        // With no adopted ability there is nothing to act on, so nothing is grantable.
        return $narrow === [] ? [] : [self::ACTS_AS_ME, ...$narrow];
    }

    /**
     * Whether a connection's or token's scopes cover an ability: acts-as-me covers every ability (Access still checks the role), a narrow grant only its own. An explicit
     * scope (an `#[Capability(explicit: true)]` tool's) is covered only when named: acts-as-me never covers it, so a connection gains it only through the consent checkbox.
     */
    public static function covers(array $scopes, string $ability): bool
    {
        if (self::explicit($ability)) {
            return in_array($ability, $scopes, true);
        }

        return in_array(self::ACTS_AS_ME, $scopes, true) || in_array($ability, $scopes, true);
    }

    /** Whether the ability is an explicit scope: one a connection holds only by explicit consent. */
    public static function explicit(string $ability): bool
    {
        return array_key_exists($ability, app(Registry::class)->explicitScopes());
    }

    /**
     * Whether an access token covers an ability. Assistants request the one scope laravel/mcp advertises, `mcp:use`, so a token with no narrow scope acts as the person; a
     * token that asked for `mcp:act` does too, and one that asked for narrow scopes is held to them.
     */
    public static function tokenCovers(array $scopes, string $ability): bool
    {
        $narrow = array_diff($scopes, ['mcp:use', self::ACTS_AS_ME]);

        // An explicit scope is the connection's grant (the consent checkbox), not the token's: a token acting as the person reaches it only through the connection, and a
        // narrow token must still name it.
        return in_array('mcp:use', $scopes, true) && ($narrow === [] ? true : self::covers($scopes, $ability));
    }

    /**
     * Removes one explicit grant from a connection in this workspace, leaving the connection and its token in place: your own with the connection ability, another member's
     * only with the manage ability. A scope the connection does not hold here, or one that is not an explicit scope, is not found. Only this workspace's scopes change: a
     * connection that covers other workspaces keeps its grants there. Audited as `workspace.connection.grant_removed`.
     */
    public function removeGrant(Principal $principal, int $connectionId, string $scope): array
    {
        return DB::transaction(function () use ($principal, $connectionId, $scope): array {
            $workspace = app(Access::class)->authorize($principal, self::baseAbility());
            Workspaces::query()->whereKey($workspace->id)->lockForUpdate()->firstOrFail();
            // The connection row too: a revoke in another workspace may move its default at the same time.
            DB::table('mcp_connections')->where('id', $connectionId)->lockForUpdate()->first();
            $connection = self::inWorkspace($connectionId, (int) $workspace->id);
            $scopes = $connection === null ? null : self::coverage($connectionId, (int) $connection->actor_id, (int) $workspace->id);
            abort_unless($scopes !== null && self::explicit($scope) && in_array($scope, $scopes, true), 404);
            if ((int) $connection->actor_id !== $principal->actorId) {
                app(Access::class)->authorize($principal, self::manageAbility());
            }
            $kept = array_values(array_filter($scopes, fn (string $held): bool => $held !== $scope));
            sort($kept);
            $json = json_encode($kept, JSON_THROW_ON_ERROR);
            // The connection changed wherever the grant was removed; its own scopes only when this is its default.
            DB::table('mcp_connections')->where('id', $connectionId)->update((int) $connection->workspace_id === (int) $workspace->id ? ['scopes' => $json, 'updated_at' => now()] : ['updated_at' => now()]);
            DB::table('mcp_connection_workspaces')->where('connection_id', $connectionId)->where('workspace_id', $workspace->id)->update(['scopes' => $json]);
            \Tey\Kit\Features\Mcp\Methods\ListTools::forget((int) $connectionId);
            app(Audit::class)->write($principal->actorId, $workspace->id, 'workspace.connection.grant_removed', ['connection_id' => $connectionId, 'scope' => $scope, 'scopes' => $kept]);

            return ['connection_id' => $connectionId, 'scopes' => $kept];
        });
    }

    /** The connection guard Access calls for a delegated principal: the connection must be live, cover this workspace, and cover the ability there. */
    public static function guard(Principal $principal, object $workspace, string $ability): void
    {
        $scopes = $principal->connectionId === null ? null : self::coverage($principal->connectionId, $principal->actorId, (int) $workspace->id);
        if ($scopes === null || ! self::covers($scopes, $ability)) {
            throw new RuntimeException('connection_denied');
        }
    }

    /** The ability that lets a person revoke another member's connection in the workspace: `connections.manage` (owners and admins) by default. */
    /**
     * Turns agents on or off for this workspace through the app's own switch (`kit.mcp.page.toggle`), with the manage ability (`permission_denied` otherwise). With no
     * switch configured there is nothing to set (404). Audited as `workspace.connections.allowed` with the new state; kit.mcp.allowed reads it from the next request.
     *
     * @return array{allowed: bool}
     */
    public function setAllowed(Principal $principal, bool $allowed): array
    {
        $toggle = McpProvider::toggle();
        abort_unless($toggle !== null, 404);
        $workspace = app(Access::class)->authorize($principal, self::manageAbility());
        $toggle((int) $workspace->id, $allowed);
        app(Audit::class)->write($principal->actorId, (int) $workspace->id, 'workspace.connections.allowed', ['allowed' => $allowed]);

        return ['allowed' => McpProvider::allowed((int) $workspace->id)];
    }

    public static function manageAbility(): string
    {
        return (string) config('kit.mcp.manage_ability', self::MANAGE);
    }

    /**
     * Revokes a connection in this workspace: your own with the connection ability, another member's only with the manage ability (`permission_denied` otherwise).
     * A connection that still covers another workspace keeps working there: only this workspace is revoked (its default moves to the oldest other one when it was this),
     * and its token stays. Revoking its last workspace revokes the connection, and its access token and that token's refresh tokens too, unless another live connection
     * still runs on the token. A workspace revoked here stays revoked: extend() never adds it back.
     */
    public function revoke(Principal $principal, int $connectionId): array
    {
        return DB::transaction(function () use ($principal, $connectionId): array {
            $workspace = app(Access::class)->authorize($principal, self::baseAbility());
            Workspaces::query()->whereKey($workspace->id)->lockForUpdate()->firstOrFail();
            // The connection row too: a revoke in another workspace may move its default at the same time.
            DB::table('mcp_connections')->where('id', $connectionId)->lockForUpdate()->first();
            $connection = self::inWorkspace($connectionId, (int) $workspace->id);
            abort_unless($connection, 404);
            if ((int) $connection->actor_id !== $principal->actorId) {
                app(Access::class)->authorize($principal, self::manageAbility());
            }
            $here = (int) $workspace->id;
            if ($connection->revoked_at === null && self::coverage($connectionId, (int) $connection->actor_id, $here) !== null) {
                $row = DB::table('mcp_connection_workspaces')->where('connection_id', $connectionId)->where('workspace_id', $here);
                if ($row->exists()) {
                    $row->update(['revoked_at' => now(), 'revoked_by' => $principal->actorId]);
                } else {
                    DB::table('mcp_connection_workspaces')->insert(['connection_id' => $connectionId, 'workspace_id' => $here, 'scopes' => $connection->scopes, 'added_via' => 'consent', 'created_at' => now(), 'revoked_at' => now(), 'revoked_by' => $principal->actorId]);
                }
                // Another workspace is the default: only this one goes. This one is: the oldest other live workspace becomes the default, or with none the connection goes.
                if ((int) $connection->workspace_id === $here) {
                    // The next covered workspace (workspaces() already leaves this one out: its row is revoked now), "every workspace" ones included.
                    $id = self::workspaces($connectionId)[0] ?? null;
                    $id = $id === $here ? (self::workspaces($connectionId)[1] ?? null) : $id;
                    $next = $id === null ? null : (object) ['workspace_id' => $id, 'scopes' => json_encode(self::coverage($connectionId, (int) $connection->actor_id, $id) ?? [], JSON_THROW_ON_ERROR)];
                    if ($next !== null) {
                        self::moveDefault($connection, $next);
                    } else {
                        self::revokeConnection($connection);
                    }
                }
                DB::table('mcp_connections')->where('id', $connectionId)->update(['updated_at' => now()]);
                \Tey\Kit\Features\Mcp\Methods\ListTools::forget((int) $connectionId);
                app(Audit::class)->write($principal->actorId, $here, 'workspace.connection.revoked', ['connection_id' => $connectionId, 'actor_id' => (int) $connection->actor_id]);
            }

            return ['id' => $connectionId, 'revoked' => true];
        });
    }

    /** Makes another covered workspace the connection's default. Intents stored without a workspace (before 0.76) were the old default's, and are pinned to it first. */
    private static function moveDefault(object $connection, object $next): void
    {
        DB::table('mcp_intents')->where('connection_id', $connection->id)->whereNull('workspace_id')->update(['workspace_id' => $connection->workspace_id]);
        DB::table('mcp_connections')->where('id', $connection->id)->update(['workspace_id' => $next->workspace_id, 'scopes' => $next->scopes, 'updated_at' => now()]);
    }

    /** Revokes the whole connection, and its token and the token's refresh tokens unless another live connection still runs on the token. */
    private static function revokeConnection(object $connection): void
    {
        DB::table('mcp_connections')->where('id', $connection->id)->update(['revoked_at' => now(), 'updated_at' => now()]);
        DB::table('mcp_connection_workspaces')->where('connection_id', $connection->id)->whereNull('revoked_at')->update(['revoked_at' => now()]);
        if ($connection->oauth_token_id !== null && ! DB::table('mcp_connections')->where('oauth_token_id', $connection->oauth_token_id)->whereNull('revoked_at')->exists()) {
            $token = Token::query()->find($connection->oauth_token_id);
            $token?->revoke();
            $token?->refreshToken?->revoke();
        }
    }
}
