<?php

namespace Tey\Kit\Features\Mcp;

use Illuminate\Support\Facades\Validator;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tool;
use RuntimeException;
use Tey\Kit\Features\Core\Principal;
use Tey\Kit\Features\Core\Registry;
use Tey\Kit\Features\Access\Access;
use Tey\Kit\Features\Core\Users;
use Tey\Kit\Features\Workspaces\Workspaces;
use Tey\Kit\Features\Mcp\Events\ToolCalled;
use Throwable;

/**
 * An MCP tool over one principal-first operation, gated by the capability it names (`#[Capability]`). It admits the call
 * through `ConsentGate`, refuses arguments `rules()` does not name as `unknown_arguments`, validates the rest and returns `call()`'s result as structured content, after
 * * `ConsentGate::confirm()` lets it through; a call carrying `intent_key` (in its rules) is stored, and a retry replays it (`ConsentGate::recall()`/`remember()`); a refusal becomes a code (`ConsentGate::refusal()`), and a call that ran dispatches `Events\ToolCalled`. The tool checks no permission itself: the operation authorizes the principal. Its name defaults to the capability with `.` as `_`.
 */
abstract class CapabilityTool extends Tool
{
    use GatedByCapability;

    /** @return array<string, mixed> the accepted arguments' validation rules; any other argument is refused */
    abstract protected function rules(): array;

    /**
     * @param  array<string, mixed>  $validated
     * @return array<string, mixed>
     */
    abstract protected function call(Principal $principal, int $workspace, array $validated): array;

    /** The intent_key of the call now running, or null: the gate keeps it out of the operation's arguments, so a tool that needs it (as an idempotency key) reads it here. */
    private ?string $runningIntent = null;

    /** How the person confirmed the call now admitted ('elicitation', 'token', or null when none was asked), for ToolCalled; a queued run keeps it with the run. */
    protected ?string $confirmation = null;

    protected function intentKey(): ?string
    {
        return $this->runningIntent;
    }

    /** Whether this MCP call needs the person's confirmation: the tool's destructive flag by default; override to confirm only some calls (keep the tool-level flag for the `destructiveHint`). */
    protected function destructive(array $validated): bool
    {
        return ConsentGate::destructive(static::class);
    }

    /** Whether a host must have the person approve this call before operate() runs it: every call of a tool that is not read only, and any destructive call. */
    final protected function needsApproval(array $operation): bool
    {
        return ! ConsentGate::readOnly(static::class) || $this->destructive($operation);
    }

    /** laravel/mcp's annotations, with `destructiveHint` true for `#[Capability(destructive: true)]`, so the hint a client sees and the kit's confirmation agree. */
    public function annotations(): array
    {
        $hints = parent::annotations();
        if (Capability::of($this)?->destructive()) {
            $hints['destructiveHint'] = true;
        }

        return $hints;
    }

    /** The code a record the operation cannot find is refused with. */
    protected function notFoundCode(): string
    {
        return 'not_found';
    }

    /** What the person is asked to confirm before a destructive call; the description by default. */
    protected function summary(array $validated): string
    {
        return $this->description();
    }

    /**
     * What an admitted call does, inside its intent's transaction: runs `call()` and dispatches `ToolCalled`. A queued tool (QueuedCapabilityTool) stores a run
     * and answers with its token here instead; everything before (consent, arguments, confirmation, replay) is the same for both.
     *
     * @param  array<string, mixed>  $operation  the validated arguments without the gate's control arguments
     * @param  array<string, mixed>  $validated
     * @return array<string, mixed>
     */
    protected function admitted(Principal $principal, int $workspace, array $operation, array $validated): array
    {
        return $this->perform($principal, $workspace, $operation, isset($validated['intent_key']) ? (string) $validated['intent_key'] : null);
    }

    /**
     * Runs `call()` with its intent key readable (`intentKey()`), then dispatches `ToolCalled`: only when it ran.
     *
     * @param  array<string, mixed>  $operation
     * @return array<string, mixed>
     */
    final protected function perform(Principal $principal, int $workspace, array $operation, ?string $intent): array
    {
        $this->runningIntent = $intent;
        try {
            $result = $this->call($principal, $workspace, $operation);
        } finally {
            $this->runningIntent = null;
        }
        event(new ToolCalled($this->name(), static::class, $principal, $workspace, $operation, $result, $this->confirmation));

        return $result;
    }

    public function name(): string
    {
        if ($this->name !== '' || $this->resolveAttribute(Name::class) !== null) {
            return parent::name();
        }
        $capability = Capability::of($this)?->capability;

        return $capability === null ? parent::name() : str_replace('.', '_', $capability);
    }

    /** Mixed-case brand words a default title keeps whole; an app adds its own in `kit.mcp.title_words`. */
    public const TITLE_WORDS = ['QuickBooks', 'OAuth', 'GitHub', 'PayPal', 'HubSpot', 'LinkedIn'];

    /**
     * The class name in words, less a trailing "Tool" (`ReadQBOCustomersTool` is "Read QBO Customers"): an acronym stays one word and a brand word in TITLE_WORDS or
     * `kit.mcp.title_words` stays whole. An explicit `$title` property or laravel/mcp's `#[Title]` always wins.
     */
    public function title(): string
    {
        if ($this->title !== '' || $this->resolveAttribute(Title::class) !== null) {
            return parent::title();
        }
        $words = fn (string $text): string => preg_match_all('/[A-Z]+(?![a-z])|[A-Z]?[a-z]+|\d+/', $text, $match) ? implode(' ', $match[0]) : $text;
        $title = $words(preg_replace('/(?<=.)Tool\z/', '', class_basename($this)));
        foreach ([...self::TITLE_WORDS, ...(array) config('kit.mcp.title_words', [])] as $word) {
            $title = preg_replace('/\b'.preg_quote($words($word), '/').'\b/i', $word, $title);
        }

        return $title;
    }

    /**
     * What the person is asked to approve before `operate()` runs these arguments, for a host's own consent UI (an Approve card). Null only for a read-only tool
     * (`readOnlyHint` true): every write asks, destructive or not, and a tool without annotations is a write.
     *
     * Pass the principal and workspace `operate()` will get, and `destructive()` and `summary()` run inside that workspace, for that person, after the same
     * admission and `unavailable()` as `operate()`: a summary that reads its record ("Move <job> to <day>") works wherever the host asks, as an agent framework
     * asks outside any workspace. It fails closed: a refusal throws its code (`workspace_not_found`, `permission_denied`, `connection_denied`, ...) and never returns
     * null, and passing one of the two without the other throws. A write the host's WriteGuard refuses throws WriteBlocked (`write_blocked`, its `reason`), so no Approve
     * card is made for it; an exception the guard itself throws reaches the host as it is. Without them both run where the host calls it, and a record read outside any workspace
     * throws `workspace_required`.
     *
     * @param  array<string, mixed>  $arguments
     */
    public function confirmation(array $arguments, ?Principal $principal = null, ?int $workspace = null): ?string
    {
        $operation = array_diff_key($arguments, ['intent_key' => true, 'confirm_token' => true]);
        $ask = fn (): ?string => $this->needsApproval($operation) ? $this->summary($operation) : null;
        if ($principal === null && $workspace === null) {
            return $ask();
        }
        if ($principal === null || $workspace === null) {
            throw new RuntimeException('workspace_required');
        }
        $user = self::operator($principal, $workspace);

        return Workspaces::run($workspace, function () use ($principal, $user, $ask, $operation): ?string {
            $this->operatingUser = $user;
            try {
                $this->admitOutside($principal);
                $unavailable = $this->unavailable();
                if ($unavailable !== null) {
                    throw new RuntimeException($unavailable);
                }
                ConsentGate::guardWrite($this, $principal, $this->needsApproval($operation));

                return $ask();
            } finally {
                $this->operatingUser = null;
            }
        });
    }

    /**
     * Runs the tool outside MCP for a person the host has signed in, in a workspace: the same arguments, rules, unavailable() and call() as an MCP call, and ToolCalled
     * with confirmation 'approval' when the host approved the call. The host does the consent: any call that is not read only (`confirmation()` not null) runs only with
     * `$approved`, else `confirmation_required`; a write the host's WriteGuard refuses is `write_blocked`, approved or not. Fails closed: a principal with a
     * connection (use MCP), a tool that is not registered and on or names no ability, the person Access would not admit (as BindMcpConnection: membership,
     * account, verification, admission, deletion), an explicit-scope tool (`scope_required`) and a queued tool (`connection_denied`) are refused. intent_key
     * reaches `intentKey()` but is not replayed (that needs a connection). A refusal is ConsentGate::refusal()'s array (`error`, and `errors` for validation or
     * `message` for `write_blocked`); anything else is the tool's result.
     *
     * @param  array<string, mixed>  $arguments
     * @return array<string, mixed>
     */
    final public function operate(Principal $principal, int $workspace, array $arguments, bool $approved = false): array
    {
        $gate = app(ConsentGate::class);
        $this->confirmation = null;
        try {
            $user = self::operator($principal, $workspace);

            return Workspaces::run($workspace, function () use ($principal, $workspace, $arguments, $approved, $user): array {
                $this->operatingUser = $user;
                try {
                    $this->admitOutside($principal);
                    $unavailable = $this->unavailable();
                    if ($unavailable !== null) {
                        throw new RuntimeException($unavailable);
                    }
                    $rules = $this->rules();
                    if (array_diff(array_keys($arguments), array_keys($rules)) !== []) {
                        throw new RuntimeException('unknown_arguments');
                    }
                    $validated = Validator::make($arguments, $rules)->validate();
                    $operation = array_diff_key($validated, ['intent_key' => true, 'confirm_token' => true]);
                    // Asked whether or not the call was approved, so an approval given before the host's WriteGuard refused never runs it.
                    ConsentGate::guardWrite($this, $principal, $this->needsApproval($operation));
                    if ($this->needsApproval($operation)) {
                        if (! $approved) {
                            throw new RuntimeException('confirmation_required');
                        }
                        $this->confirmation = 'approval';
                    }

                    return $this->admitted($principal, $workspace, $operation, $validated);
                } finally {
                    $this->operatingUser = null;
                }
            });
        } catch (Throwable $e) {
            return $gate->refusal($e, $this->notFoundCode());
        }
    }

    /**
     * The registered capability tools a person may `operate()` in a workspace: the ones the MCP server would list for them (role, capability, plan), less explicit-scope
     * and queued tools, which need a connection. Empty for a principal with a connection, an unknown person or workspace, or someone not an active member.
     *
     * @return list<CapabilityTool>
     */
    public static function availableTo(Principal $principal, int $workspace): array
    {
        try {
            $user = self::operator($principal, $workspace);
        } catch (RuntimeException) {
            return [];
        }

        return Workspaces::run($workspace, function () use ($principal, $user): array {
            try {
                app(Access::class)->authorize($principal, Operations\WorkspaceConnection::baseAbility());
            } catch (RuntimeException) {
                return [];
            }
            $tools = [];
            foreach (app(Registry::class)->mcpTools() as $class) {
                if (! is_subclass_of($class, self::class) || is_subclass_of($class, Runs\QueuedCapabilityTool::class)) {
                    continue;
                }
                $tool = app($class);
                $tool->operatingUser = $user;
                try {
                    if ($tool->admittedAbility() !== null && $tool->unavailable() === null) {
                        $tools[] = $tool;
                    }
                } finally {
                    $tool->operatingUser = null;
                }
            }

            return $tools;
        });
    }

    /** The person a call outside MCP runs for; refuses a principal with a connection, an unknown person and an unknown workspace. */
    private static function operator(Principal $principal, int $workspace): \Illuminate\Database\Eloquent\Model
    {
        if ($principal->connectionId !== null) {
            throw new RuntimeException('connection_denied');
        }
        if (Workspaces::find($workspace) === null) {
            throw new RuntimeException('workspace_not_found');
        }

        return Users::find($principal->actorId) ?? throw new RuntimeException('account_inactive');
    }

    /**
     * The admission an MCP call gets before the tool, for a call outside MCP: the tool is registered and on (`kit.mcp.tools`), it names an ability or scope, and
     * Access admits the person in the current workspace as BindMcpConnection does (an active member, account and verification, an admitted workspace not being deleted).
     */
    private function admitOutside(Principal $principal): void
    {
        if (! in_array(static::class, app(Registry::class)->mcpTools(), true) || $this->admittedAbility() === null) {
            throw new RuntimeException('connection_denied');
        }
        app(Access::class)->authorize($principal, Operations\WorkspaceConnection::baseAbility());
    }

    /** The ability the tool is admitted under: its scope, else its ABILITY; null when it has neither (never admitted). */
    private function admittedAbility(): ?string
    {
        return Capability::of($this)?->scope ?? (defined(static::class.'::ABILITY') ? static::ABILITY : null);
    }

    public function handle(Request $request): mixed
    {
        $gate = app(ConsentGate::class);
        $this->confirmation = null;
        try {
            $arguments = $request->all();
            // Fail closed: a tool with neither a scope nor an ability is never admitted (capabilityTools() refuses it at boot).
            $ability = Capability::of($this)?->scope ?? (defined(static::class.'::ABILITY') ? static::ABILITY : null);
            if ($ability === null) {
                throw new RuntimeException('connection_denied');
            }
            [$principal, $workspace] = $gate->admit($ability);
            // Fail closed: a call that reaches an absent tool is refused for the same reason it is absent, whatever the operation checks.
            $unavailable = $this->unavailable();
            if ($unavailable !== null) {
                throw new RuntimeException($unavailable);
            }
            $rules = $this->rules();
            if (array_diff(array_keys($arguments), array_keys($rules)) !== []) {
                throw new RuntimeException('unknown_arguments');
            }
            $validated = Validator::make($arguments, $rules)->validate();
            // A retry of a call that already ran (same intent_key and arguments) replays its result, without asking again; the key reused for other arguments is intent_conflict.
            $replayed = $gate->recall($this->name(), $principal, $validated);
            if ($replayed !== null) {
                return Response::structured($replayed);
            }
            // A write the host's WriteGuard refuses stops here, on the first call and on its confirmed retry alike: no token or elicitation is asked, and none is spent.
            // The control arguments stay with the gate; the operation never sees them.
            $operation = array_diff_key($validated, ['intent_key' => true, 'confirm_token' => true]);
            ConsentGate::guardWrite($this, $principal, $this->needsApproval($operation));
            $confirmation = $gate->confirm($this->name(), $principal, $request, $this->summary($operation), $this->destructive($operation));
            if ($confirmation !== null) {
                return $confirmation;
            }
            $this->confirmation = $gate->confirmation();

            // ToolCalled fires only when call() ran, inside the intent's transaction: never on a refusal, a confirmation prompt or a replay.
            return Response::structured($gate->remember($this->name(), $principal, $validated, fn (): array => $this->admitted($principal, $workspace, $operation, $validated)));
        } catch (Throwable $e) {
            $refusal = $gate->refusal($e, $this->notFoundCode());

            // The code stays the error text; detail (validation's field errors) rides along as structured content.
            return count($refusal) === 1 ? Response::error($refusal['error']) : Response::make([Response::error($refusal['error'])])->withStructuredContent($refusal);
        }
    }
}
