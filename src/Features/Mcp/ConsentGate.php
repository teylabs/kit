<?php

namespace Tey\Kit\Features\Mcp;

use Closure;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Laravel\Mcp\Enums\MetaKey;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Tool;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Tey\Kit\Features\Core\Principal;
use Tey\Kit\Features\Core\Registry;
use Tey\Kit\Features\Workspaces\Workspaces;
use Throwable;

/**
 * The one consent gate every MCP tool goes through. `admit` checks the live token and the connection bound to this workspace cover the ability (acts-as-me covers every
 * ability, and Access's role, policy, capability and entitlement checks still decide); `confirm` asks the person before a destructive tool runs; `refusal` maps a failure to a
 * code the assistant can show. Audit entries made during the call are tagged "via assistant" by Audit itself.
 */
final class ConsentGate
{
    public const CONFIRM_TTL = 300;

    /** Where WorkspaceServer puts a `tools/call`'s `inputResponses` and `requestState` (empty when it has neither) while the tool runs: only a call it serves can be asked by elicitation. */
    public const RETRY = 'kit.mcp.retry';

    /** Where `confirm` leaves the `input_required` result's `inputRequests` and `requestState` for WorkspaceServer to send in place of the tool's result. */
    public const INPUT_REQUIRED = 'kit.mcp.input_required';

    /** How the last `confirm` let the call through: 'elicitation', 'token', or null when it asked nothing (or has not let it through). */
    private ?string $confirmed = null;

    /** Codes passed through to the assistant as they are, with the host's `Registry::mcpRefusalCodes()`; anything else becomes `operation_failed`. */
    public const CODES = ['unknown_arguments', 'validation_failed', 'not_found', 'operation_failed', 'connection_denied', 'confirmation_invalid', 'confirmation_declined', 'stale_settings', 'intent_conflict', 'permission_denied',
        'workspace_not_found', 'account_inactive', 'verification_required', 'admission_required', 'workspace_deleting', 'capability_unavailable', 'entitlement_unavailable', 'entitlement_required', 'limit_reached', 'scope_required', 'confirmation_required', 'write_blocked'];

    /** @return array{0: Principal, 1: int} */
    public function admit(string $ability): array
    {
        $principal = Context::principal($ability);
        $workspace = Workspaces::current();
        if ($workspace === null) {
            throw new RuntimeException('connection_denied');
        }

        return [$principal, (int) $workspace->getKey()];
    }

    /**
     * Whether a tool (its class, or its MCP name among the registered tools) is destructive. Fails closed, as MCP's `destructiveHint` defaults to true: a tool is
     * destructive unless it says it changes nothing (`readOnlyHint` true) or that it only adds (`#[IsDestructive(false)]`). `#[Capability(destructive: true)]` or
     * `#[IsDestructive]` always wins. A missing annotation never means safe.
     */
    public static function destructive(string $tool): bool
    {
        $tool = self::resolve($tool);
        if (Capability::of($tool)?->destructive()) {
            return true;
        }
        $hints = app($tool)->annotations();
        if (($hints['destructiveHint'] ?? null) === true) {
            return true;
        }

        return ($hints['readOnlyHint'] ?? null) !== true && ($hints['destructiveHint'] ?? null) !== false;
    }

    /**
     * Whether a tool (its class, or its MCP name among the registered tools) changes nothing: its `readOnlyHint` is true (laravel/mcp's `#[IsReadOnly]`, or a tool's
     * own annotations() as WorkbenchReadTool's), and nothing marks it destructive. Every other tool is a write, and a host's approval asks before each call of it.
     */
    public static function readOnly(string $tool): bool
    {
        $tool = self::resolve($tool);

        return (app($tool)->annotations()['readOnlyHint'] ?? null) === true && ! self::destructive($tool);
    }

    /**
     * Refuses a write when the host's WriteGuard gives a reason: WriteBlocked, `write_blocked` with that reason. A write is a call of a tool that is not read only, or
     * any call the caller says writes (`$write`: a CapabilityTool's call that needs approval, as a read-only tool's destructive() call does); nothing else is asked about. Called on every call before a confirmation is asked or spent, and again when an approved call runs or a queued run starts, so no confirm token,
     * elicitation answer, approval or run gets past it. Fails closed: a write with no principal or no current workspace is `connection_denied`.
     */
    public static function guardWrite(Tool $tool, ?Principal $principal, bool $write = false): void
    {
        if (! $write && self::readOnly($tool::class)) {
            return;
        }
        $workspace = Workspaces::current();
        if ($principal === null || $workspace === null) {
            throw new RuntimeException('connection_denied');
        }
        $reason = app(WriteGuard::class)->refuse($workspace, $principal, $tool);
        if ($reason !== null) {
            throw new WriteBlocked($reason);
        }
    }

    /** A tool's class from its class name or its MCP name; an unknown tool fails closed. */
    private static function resolve(string $tool): string
    {
        if (is_subclass_of($tool, Tool::class)) {
            return $tool;
        }
        foreach (app(Registry::class)->mcpTools() as $class) {
            if (app($class)->name() === $tool) {
                return $class;
            }
        }
        throw new RuntimeException('operation_failed');
    }

    /**
     * Null when the call may go ahead. A destructive tool's first call asks the person, then only the same call (person, connection, tool, exact arguments and summary) runs:
     *
     * * a client that declares form elicitation (`elicitation: {}` or `elicitation.form` in the call's `_meta` client capabilities, MCP 2026-07-28) on a call
     *   WorkspaceServer serves gets an `input_required` result asking yes or no with the summary, and a signed `requestState` good for CONFIRM_TTL seconds and one retry.
     *   The retry runs only when its `inputResponses.confirm` accepts with yes; a decline, a cancel, a no, or a missing, expired, reused or tampered state is `confirmation_declined`.
     * * any other client gets `confirmation_required` with a single-use `confirm_token`; only the same call carrying that token runs. A missing, reused, expired or
     *   mismatched token, or a summary that changed in between, is `confirmation_invalid`.
     */
    public function confirm(string $tool, Principal $principal, Request $request, string $summary, ?bool $destructive = null): Response|ResponseFactory|null
    {
        $this->confirmed = null;
        if (! ($destructive ?? self::destructive($tool))) {
            return null;
        }
        $arguments = $request->all();
        $given = $arguments['confirm_token'] ?? null;
        unset($arguments['confirm_token']);
        ksort($arguments);
        // A connection that covers several workspaces names the one the call runs in, so the person sees it; the token is bound to it, so it is never spent in another.
        $workspace = Workspaces::current();
        if ($workspace !== null && $principal->connectionId !== null && count(Operations\WorkspaceConnection::workspaces($principal->connectionId)) > 1) {
            $summary = rtrim($summary).' (in '.$workspace->name.')';
        }
        // Always bound to the workspace, the default too: after a revoke moves the default, a token from the old one is never spent in the new one.
        $binding = hash('sha256', json_encode([$principal->actorId, $principal->connectionId, self::resolve($tool), $arguments, hash('sha256', $summary), $workspace === null ? null : (int) $workspace->getKey()], JSON_THROW_ON_ERROR));
        if ($given !== null) {
            if (! is_string($given) || $given === '' || Cache::pull('kit.mcp.confirm.'.hash('sha256', $given)) !== $binding) {
                return Response::error('confirmation_invalid');
            }
            $this->confirmed = 'token';

            return null;
        }
        $retry = app()->bound(self::RETRY) ? app(self::RETRY) : null;
        if (isset($retry['inputResponses']) || isset($retry['requestState'])) {
            $answer = $retry['inputResponses']['confirm'] ?? null;
            if (! is_array($answer) || ($answer['action'] ?? null) !== 'accept' || ($answer['content']['confirm'] ?? null) !== true || ! self::spend($retry['requestState'] ?? null, $binding)) {
                return Response::error('confirmation_declined');
            }
            $this->confirmed = 'elicitation';

            return null;
        }
        if ($retry !== null && self::elicits($request)) {
            $state = Crypt::encryptString(json_encode(['binding' => $binding, 'nonce' => bin2hex(random_bytes(16)), 'expires' => now()->getTimestamp() + self::CONFIRM_TTL], JSON_THROW_ON_ERROR));
            app()->instance(self::INPUT_REQUIRED, ['inputRequests' => ['confirm' => ['method' => 'elicitation/create', 'params' => ['mode' => 'form', 'message' => $summary,
                'requestedSchema' => ['type' => 'object', 'properties' => ['confirm' => ['type' => 'boolean', 'title' => 'Confirm', 'description' => $summary]], 'required' => ['confirm']]]]],
                'requestState' => $state]);

            return Response::structured(['status' => 'input_required', 'summary' => $summary]);
        }
        $token = bin2hex(random_bytes(24));
        Cache::put('kit.mcp.confirm.'.hash('sha256', $token), $binding, self::CONFIRM_TTL);

        return Response::structured(['status' => 'confirmation_required', 'summary' => $summary, 'confirm_token' => $token, 'expires_in' => self::CONFIRM_TTL,
            'instructions' => 'Show the summary to the person and ask them to confirm. Only if they do, call this tool again with the same arguments and confirm_token.']);
    }

    /** How the last `confirm` let the call through: 'elicitation', 'token', or null when it asked nothing. */
    public function confirmation(): ?string
    {
        return $this->confirmed;
    }

    /** Whether the call's client declared form elicitation: `elicitation: {}` (form only) or `elicitation.form`. A legacy call carries no capabilities. */
    private static function elicits(Request $request): bool
    {
        $elicitation = ($request->meta() ?? [])[MetaKey::CLIENT_CAPABILITIES->value]['elicitation'] ?? null;

        return is_array($elicitation) && ($elicitation === [] || is_array($elicitation['form'] ?? null));
    }

    /** Whether a `requestState` is one this app signed, for this binding, unexpired and not yet spent; spends it. */
    private static function spend(mixed $state, string $binding): bool
    {
        if (! is_string($state) || $state === '') {
            return false;
        }
        try {
            $decoded = json_decode(Crypt::decryptString($state), true, 4, JSON_THROW_ON_ERROR);
        } catch (DecryptException|\JsonException) {
            return false;
        }

        return is_array($decoded) && is_string($decoded['binding'] ?? null) && hash_equals($decoded['binding'], $binding) && is_int($decoded['expires'] ?? null)
            && $decoded['expires'] > now()->getTimestamp() && is_string($decoded['nonce'] ?? null) && Cache::add('kit.mcp.elicit.'.$decoded['nonce'], true, self::CONFIRM_TTL);
    }

    /**
     * The stored result of an earlier call with the same intent: the same person and connection, `intent_key`, tool and arguments, within `kit.mcp.intent_ttl`. Null when there
     * is none, it has expired, or the call carries no `intent_key`; `intent_conflict` when the key was used for a different tool or different arguments.
     */
    public function recall(string $tool, Principal $principal, array $arguments): ?array
    {
        if (! is_string($arguments['intent_key'] ?? null) || $principal->connectionId === null) {
            return null;
        }
        $stored = self::intents($principal)->where('intent_key', $arguments['intent_key'])->where('expires_at', '>', now())->first();
        if ($stored === null) {
            return null;
        }
        if (! hash_equals($stored->fingerprint, self::fingerprint($tool, $arguments))) {
            throw new RuntimeException('intent_conflict');
        }

        return json_decode($stored->result, true, 512, JSON_THROW_ON_ERROR);
    }

    /**
     * Runs a call and stores its result under its `intent_key`, in one transaction, so a retry replays it (`recall`) instead of running twice. Without an `intent_key` it just
     * runs. Two racing calls with one key: the unique index refuses the second's row, its work rolls back, and it returns the first's result, or `intent_conflict`.
     *
     * @param  Closure(): array  $run
     */
    public function remember(string $tool, Principal $principal, array $arguments, Closure $run): array
    {
        if (! is_string($arguments['intent_key'] ?? null) || $principal->connectionId === null) {
            return $run();
        }
        try {
            return DB::transaction(function () use ($tool, $principal, $arguments, $run): array {
                $result = $run();
                // A live intent stored meanwhile (one written without its workspace, before 0.76, too): this call's work rolls back and the stored one answers.
                if (self::intents($principal)->where('intent_key', $arguments['intent_key'])->where('expires_at', '>', now())->exists()) {
                    throw new UniqueConstraintViolationException('', '', [], new RuntimeException('intent_exists'));
                }
                // An expired intent counts as gone: its key starts over.
                self::intents($principal)->where('intent_key', $arguments['intent_key'])->where('expires_at', '<=', now())->delete();
                DB::table('mcp_intents')->insert(['actor_id' => $principal->actorId, 'connection_id' => $principal->connectionId, 'workspace_id' => self::intentWorkspace(), 'intent_key' => $arguments['intent_key'],
                    'fingerprint' => self::fingerprint($tool, $arguments), 'result' => json_encode($result, JSON_THROW_ON_ERROR), 'created_at' => now(), 'expires_at' => now()->addSeconds(self::intentTtl())]);

                return $result;
            });
        } catch (UniqueConstraintViolationException) {
            return $this->recall($tool, $principal, $arguments) ?? throw new RuntimeException('intent_conflict');
        }
    }

    /** The person's intents on this connection in the workspace the call runs in; in the connection's default workspace, those stored before 0.76 without one too. */
    private static function intents(Principal $principal): \Illuminate\Database\Query\Builder
    {
        $workspace = self::intentWorkspace();
        $default = (int) DB::table('mcp_connections')->where('id', $principal->connectionId)->value('workspace_id');

        return DB::table('mcp_intents')->where('actor_id', $principal->actorId)->where('connection_id', $principal->connectionId)
            ->where(fn ($query) => $query->where('workspace_id', $workspace)->when($workspace === $default, fn ($query) => $query->orWhereNull('workspace_id')));
    }

    /** The workspace an intent is stored under: the one the call runs in, so one intent_key is its own in each workspace a connection covers. */
    private static function intentWorkspace(): ?int
    {
        $workspace = Workspaces::current();

        return $workspace === null ? null : (int) $workspace->getKey();
    }

    /** How long a call's result is replayed for a retry with its intent_key, in seconds: `kit.mcp.intent_ttl` (24 hours by default), at least one. */
    public static function intentTtl(): int
    {
        return max(1, (int) config('kit.mcp.intent_ttl', 86400));
    }

    /** The tool and its arguments, without the per-attempt `confirm_token`, in a stable order. */
    private static function fingerprint(string $tool, array $arguments): string
    {
        unset($arguments['confirm_token']);
        ksort($arguments);

        return hash('sha256', json_encode([self::resolve($tool), $arguments], JSON_THROW_ON_ERROR));
    }

    /**
     * A failure as the code the assistant sees. A RuntimeException whose message is a kit or registered host code passes through first, whatever its subclass; a
     * validation failure also carries its field errors (`errors`: field => messages), and a WriteGuard refusal its reason (`message`). Additive: `error` is always there.
     *
     * An uncoded failure that is not validation or not-found is `operation_failed` and is `report()`ed, so the host's exception handler logs it.
     *
     * @return array{error: string, errors?: array<string, list<string>>, message?: string}
     */
    public function refusal(Throwable $error, string $notFound = 'not_found'): array
    {
        if ($error instanceof WriteBlocked) {
            return ['error' => 'write_blocked', 'message' => $error->reason];
        }
        if ($error instanceof RuntimeException && in_array($error->getMessage(), [...self::CODES, ...app(Registry::class)->registeredMcpRefusalCodes()], true)) {
            return ['error' => $error->getMessage()];
        }

        if ($error instanceof ValidationException) {
            return ['error' => 'validation_failed', 'errors' => $error->errors()];
        }
        // A missing record, as Eloquent throws it or as an action's abort(404) does (another workspace's record).
        if ($error instanceof ModelNotFoundException || ($error instanceof HttpExceptionInterface && $error->getStatusCode() === 404)) {
            return ['error' => $notFound];
        }
        report($error);

        return ['error' => 'operation_failed'];
    }
}
