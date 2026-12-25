# MCP tools

An MCP tool names the workspace capability it belongs to with `#[Tey\Kit\Features\Mcp\Capability]` and is registered with `Registry::capabilityTools()`. The kit's MCP server (`WorkspaceServer`) then lists it only while that capability is on for the person in the workspace and in the workspace's plan. A call made anyway, for example from an assistant holding an older list, is refused with `capability_unavailable` or `entitlement_unavailable`, not reported as an unknown tool. The rules are the same as for every other surface of a capability: off means absent.

The attribute gates presence and refusal only. Authority stays in the operation behind the tool: the operation authorizes the principal with the same role and policy checks the UI uses.

Two things decide whether a tool shows up, and they are kept apart:

- **Capability (the module switch):** the attribute names it. The tool is absent while the capability is off or out of plan.
- **Ability (the permission):** the `ABILITY` constant names it. The tool is also hidden from a person whose role lacks it, with the same rule Access applies: a permission a feature ties to the ability decides, and any other `.write` ability is owner-only. A call to it anyway is refused as `permission_denied`.

The capability is never derived from the tool's name or its ability.

How an assistant gets its connection is in [MCP consent](mcp-consent.md): the consent page, the workspace it's bound to, when consent is skipped, the one server address `/mcp`, and revoking. How it gets its OAuth client, and what the discovery documents advertise, is in [MCP client registration](mcp-registration.md). How one connection works across several workspaces (the `workspace` argument, `workspaces_list`, and `extend()` for a host's own workspace-opening tool) is in [MCP workspaces](mcp-workspaces.md).

## The server's name and instructions

An assistant picks a server by its name and instructions, so they say what the app is for. Unset, the workspace server is named for the app (`app.name`), and its instructions name the app and the areas its enabled tools cover:

```text
Tools for Acme Rota, covering its schedule, time off and settings. Use them for any question about Acme Rota. Writes require the current version and a stable intent key.
```

A tool's area is its `#[Capability]`, else the capability its `ABILITY` is gated by, as the capability's last segment in words (`workspace.time_off` is "time off"). Tools with neither, such as `workspaces_list`, add none. The list follows the tools the app serves: a tool turned off in `kit.mcp.tools` takes its area out. With no `app.name` either, the server is "Workspace operations".

The default is better than a generic one, but only you can say what the app is for. Set your own:

```php
// config/kit.php
'mcp' => ['server' => ['name' => 'Acme Rota', 'instructions' => 'Shifts, schedules and time off for Acme staff. Use it for who is working when. Writes need the current version.']],
```

`KIT_MCP_SERVER_NAME` also sets the name. A null or blank value keeps the default. While the instructions are unset, `php artisan kit:preflight` prints an advisory with the default it is serving; it never fails the run.

`kit.mcp.server.page_size` (default 50) is how many tools, resources or prompts one list answer carries. Some assistants read the first `tools/list` answer only and never follow `nextCursor`, so laravel/mcp's default of 15 would hide every tool past the fifteenth from them; 50 is laravel/mcp's maximum, and a larger value is clamped to it.

## Sessions

Set `SESSION_DRIVER=database` (or `redis`) explicitly in every environment, not the platform default. Passport keeps the pending authorization request in the session during consent, and a cookie session passes the browser's 4 KB limit and is dropped without a word. On `SESSION_DRIVER=cookie` the consent routes (`passport.authorizations.authorize`, `approve` and `deny`) refuse with a 503 page naming the fix and log an error. The mcp feature's `config` host step names it. The tey/standards preflight `install.sessions` also checks it at deploy.

## A tool

```php
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Tey\Kit\Features\Core\Principal;
use Tey\Kit\Features\Mcp\Capability;
use Tey\Kit\Features\Mcp\CapabilityTool;

#[Capability('workspace.reports')]
final class ReadReport extends CapabilityTool
{
    public const ABILITY = 'reports.read';

    protected string $description = 'Read one report by its id.';

    public function schema(JsonSchema $schema): array
    {
        return ['id' => $schema->integer()->required()];
    }

    protected function rules(): array
    {
        return ['id' => ['required', 'integer']];
    }

    protected function call(Principal $principal, int $workspace, array $validated): array
    {
        return app(Reports::class)->read($principal, $workspace, $validated['id']);
    }
}
```

`CapabilityTool` extends laravel/mcp's `Tool` and uses `GatedByCapability`. Its `handle()` does the following, in order:

1. Admits the call through `ConsentGate::admit()`. This yields the connection's principal, acting as its person, and the current workspace's id. Otherwise the call is refused as `connection_denied`.
2. Refuses any argument that `rules()` does not name, as `unknown_arguments`.
3. Validates the rest against `rules()`.
4. Asks `ConsentGate::confirm()` whether the call needs the person's confirmation in the chat. If it returns a response, that response is the tool's answer.
5. Refuses the call if the tool is absent here (capability, entitlement or ability, as above), before the operation runs.
6. Returns `call()`'s array as structured content. `call()` receives the validated arguments without `intent_key` and `confirm_token`, which stay with the gate.

Any exception becomes a code through `ConsentGate::refusal()`.

The tool's name defaults to its capability with `.` replaced by `_` (`workspace_reports` above). An explicit `$name` property or laravel/mcp's `#[Name]` always wins. Give each tool its own name when one capability has several tools.

The tool's title, which assistants show people, defaults to its class name in words without a trailing "Tool": `ReadQBOCustomersTool` is "Read QBO Customers". A run of capitals stays one word, and a mixed-case brand word stays whole: QuickBooks, OAuth, GitHub, PayPal, HubSpot and LinkedIn, plus any your app lists in `kit.mcp.title_words`. An explicit `$title` property or laravel/mcp's `#[Title]` always wins. Mark a tool that changes nothing with laravel/mcp's `#[IsReadOnly]`: assistants such as Slack's treat a tool without `readOnlyHint` as a write and ask before every call, and so does the kit.

**Annotations fail closed** (since v0.171.6). A tool is read only only when it says so: `readOnlyHint` true (`#[IsReadOnly]`, or `annotations()` as `WorkbenchReadTool` returns it) and nothing marks it destructive. Every other tool is a write. A write is destructive unless it says it only adds, with `#[IsDestructive(false)]`, as MCP's `destructiveHint` defaults to true. `ConsentGate::readOnly($tool)` and `ConsentGate::destructive($tool)` read exactly that, from a class or an MCP name. So a tool with no annotations asks first everywhere: the MCP call returns `confirmation_required` (or asks by elicitation), and a host's Approve card asks before `operate()` runs it. Give every tool explicit annotations:

| The tool | Annotations | Over MCP | On a host's Approve card |
| --- | --- | --- | --- |
| reads only | `#[IsReadOnly]` | runs | runs |
| writes, only adds or makes a reversible change | `#[IsReadOnly(false)]` `#[IsDestructive(false)]` | runs (the client asks, as for any write) | asks |
| writes, can't be undone or reaches someone | `#[IsReadOnly(false)]` and `#[Capability(destructive: true)]` or `#[IsDestructive]` | asks | asks |
| says nothing | none | asks | asks |

Add `#[IsIdempotent]` when a retry with the same arguments changes nothing more (a required `intent_key` does that). `composer test:capability-tool` checks that every kit tool declares `readOnlyHint`, and every kit write `destructiveHint`.

`summary(array $validated)` is what the person is asked to confirm, and defaults to the description.

A tool with a permission, its own name, and the web form's rules:

```php
#[Capability('workspace.projects')]
final class CreateProject extends CapabilityTool
{
    public const ABILITY = 'projects.write';

    protected string $name = 'projects_create';

    protected function rules(): array
    {
        return (new StoreProjectRequest)->rules();
    }

    protected function call(Principal $principal, int $workspace, array $validated): array
    {
        return CreateProjectOperation::run($principal, $validated)->toArray();
    }
}
```

`call()` always receives the workspace id. An operation that scopes ids itself can ignore it.

## The attribute

```php
#[Capability('workspace.payments', destructive: true, scope: 'money.write')]
```

- `capability`: a capability the Registry declares (`Registry::capabilities()`), declared before the tool is registered.
- `destructive`: the call asks for confirmation in the chat before it runs. laravel/mcp's own `#[IsDestructive]` on the tool counts too, and tools/list shows either as `destructiveHint: true`, so the hint a client sees and the kit's confirmation never disagree. Leaving it false does not make a tool safe: without `#[IsReadOnly]` or `#[IsDestructive(false)]` it is still destructive (see the annotations above).
- `scope`: an optional narrow token scope (for example `money.read`) that the call is admitted under. Without it the call is admitted under `ABILITY`. A tool with neither is never admitted: it would pass on the bare MCP grant and leave the operation's own checks as its only gate.

`Capability::of($tool)` reads the attribute from a class name or an instance, and returns null for a tool that declares none. The consent gate reads `ConsentGate::destructive()`, which takes the attribute and the tool's annotations together.

To confirm only some calls over MCP, override `protected function destructive(array $validated): bool` (it defaults to the tool-level flag), for example to confirm a `mode: delete` call and run the others straight away. A host's Approve card still asks before every call of a tool that is not read only. Keep the tool-level flag when any call can be destructive, so the MCP `destructiveHint` still warns the client.

To refuse a missing record with another code, override `protected function notFoundCode(): string` (default `not_found`), for example `workspace_not_found`.

## Confirmation

A destructive call runs only once the person has said yes to its `summary()`. `ConsentGate::confirm()` asks in one of two ways, and a tool never refuses because the client can't show a form:

- **Elicitation, when the client can.** The client declares form elicitation in the call's own `_meta` client capabilities (`elicitation: {}`, which means form, or `elicitation.form`). The first call answers with MCP's multi round-trip result, `resultType: "input_required"`, carrying `inputRequests.confirm`: an `elicitation/create` form (`mode: "form"`, `message` the summary, one required boolean `confirm`). It also carries a `requestState`, encrypted with the app key, good for one retry within `ConsentGate::CONFIRM_TTL` (300) seconds. The client shows the form and retries the same call with `inputResponses.confirm` and the `requestState`. The call runs only when the answer is `accept` with `confirm: true`. A decline, a cancel, a no, no answer, or a state that has expired (a timeout), was already used, was tampered with, or was issued for another person, connection, tool, arguments or summary is `confirmation_declined`.
- **The confirm token otherwise.** The first call answers `confirmation_required` with the summary and a single-use `confirm_token`, and the assistant asks in the chat. Only the same call carrying the token runs. A missing, reused, expired or mismatched token is `confirmation_invalid`, and so is a summary that changed between the two calls.

Which clients get elicitation: only clients speaking MCP 2026-07-28 (the revision laravel/mcp serves by default), on a call `WorkspaceServer` serves, that declare form elicitation on that call. A legacy call (no `_meta` protocol version or capabilities, as from a client that still sends `initialize`), a client declaring no elicitation or only URL mode, and a tool served by another server class all get the confirm token. A token in the call (`confirm_token`) is always checked as a token. The kit sends no server-to-client request in the middle of a call: laravel/mcp's HTTP transport answers each POST on its own, with no session, so the question travels in the result and the answer in the retry.

A tool that accepts `confirm_token` should keep it in `rules()` for clients on the token path; `inputResponses` and `requestState` are request parameters, not arguments, so `rules()` never sees them.

## Holding a workspace read only: `WriteGuard`

A host that locks a workspace read only (after an unpaid trial, say) usually does it in route middleware. MCP calls and a chat agent's `operate()` don't pass through those routes, and a read is a POST there too, so middleware can't tell it from a write. Bind a `WriteGuard` instead, and the kit asks it before any write runs: a call of a tool that is not read only (`ConsentGate::readOnly()`), and a read-only tool's call whose `destructive()` says yes:

```php
use Tey\Kit\Features\Mcp\WriteGuard;

// In a service provider's register().
$this->app->bind(WriteGuard::class, LockedWorkspaceGuard::class);

final class LockedWorkspaceGuard implements WriteGuard
{
    public function refuse(Model $workspace, Principal $principal, Tool $tool): ?string
    {
        return $workspace->locked_at === null ? null : 'This workspace is read only until its billing is updated.';
    }
}
```

`refuse()` gets the workspace the call runs in, the person (`$principal->connectionId` is set over MCP and null in chat) and the tool. Null lets the call go ahead. A string refuses it as `write_blocked`, with the string as the message, so write it for the person. The kit binds `AllowWrites`, which allows everything. A read-only tool's other calls are never put to the guard.

The refusal comes back the way `confirmation_required` does on each path. Over MCP it is a tool error whose text is `write_blocked`, with `{"error": "write_blocked", "message": "…"}` as structured content. From `operate()` it is `['error' => 'write_blocked', 'message' => '…']`. `confirmation()`, called with the principal and workspace, throws `WriteBlocked`: its message is `write_blocked` and its `reason` is the host's string. A failed queued run keeps the reason, and `runs_read` returns it: `{"status": "failed", "error": "write_blocked", "message": "…"}`.

The guard is asked on every call and never runs the tool when it refuses:

- **Over MCP**, a `CapabilityTool` asks it after admission and validation and before `ConsentGate::confirm()`, on any server. A refused destructive call gets no `confirmation_required` or `input_required`, so no token or elicitation state is made. A confirm token or elicitation answer given before the lock is refused on its retry, because the retry asks again. An intent replay still answers, since it repeats a write that already ran. On `WorkspaceServer`, a hand-written tool that is not read only is asked about before its `handle()` runs.
- **In chat**, `operate()` asks it whether or not the call was approved, so an Approve the person clicked before the lock runs nothing. `confirmation()` asks it too, so the host makes no Approve card for a blocked write.
- **A queued run** asks it again when the job starts. A workspace locked after the call was queued fails the run with `write_blocked`. A read-only tool's run counts as a write when it was confirmed, or when its stored arguments need approval as the job starts, so a confirmation lost from the cache still counts. Such a run skips the guard only if its confirmation was evicted from the cache and its `destructive()` answers differently when the job starts, so store any state `destructive()` depends on with the arguments. For a read-only tool's unconfirmed runs the job calls `destructive()` itself, with no request and no operating user, so `destructive()` must not read request or auth state.

It fails closed: a write with no principal or no current workspace is `connection_denied`. A guard that throws is `operation_failed` over MCP, from `operate()` and in a queued run, and is reported. `confirmation()` doesn't wrap it: the guard's own exception reaches the host as it is, as an exception from `summary()` does, so the host's Approve flow must treat any exception as a refusal. A hand-written tool served by another server class is not covered. Call `ConsentGate::guardWrite($this, $principal)` from its `handle()`, as the kit's tools call `admit()`.

## Registration

```php
app(Registry::class)->capabilityTools([ReadReport::class, PayInvoice::class]);
```

`capabilityTools()` fails closed at boot. It refuses each of these:

- a tool with no attribute;
- a tool that does not use `GatedByCapability`;
- a tool naming a capability that is not declared;
- a tool with no `ABILITY` and no `scope` to be admitted under;
- a tool whose `ABILITY` a feature gates by a different capability;
- any tool at all when the `mcp` feature is not adopted.

Tools are listed in registration order. Discovery by directory is not part of the kit yet.

`composer test:capability-guard` covers attribute-registered tools along with every other surface, with no MCP transport. It checks that each tool is listed while its capability is on and absent while it is off, and that a call to it while off is refused as `capability_unavailable`. `composer test:capability-tool` checks the main path through the gate:

- an admitted call returns structured content;
- unknown arguments, invalid arguments, a missing record, no live connection, an off capability and a lacking ability are each refused with their code;
- an explicit name wins;
- FormRequest rules validate the call.

`composer test:entitlements` checks that a tool whose capability is out of the plan is absent and refused as `entitlement_unavailable`.

## Resources

The workspace server also lists and serves MCP resources a host registers: documentation an assistant should read before writing (a schema, a payload format), or workspace-scoped content. Two forms:

```php
app(Registry::class)->mcpResources([
    // A laravel/mcp Resource class, as the attributes describe it. No #[Capability]: static, always listed.
    SlideSchemaResource::class,
    // A class gated by a capability: absent while it is off here or out of plan, like a tool. It uses GatedByCapability.
    LatestReportResource::class,
    // A descriptor: uri, name, read (a string or a laravel/mcp Response), and optionally mimeType, description, title and capability.
    ['uri' => 'acme://docs/readme', 'name' => 'readme', 'mimeType' => 'text/markdown', 'description' => 'How to use the server.', 'read' => fn () => file_get_contents(resource_path('mcp/readme.md'))],
    ['uri' => 'acme://reports/summary', 'name' => 'reports-summary', 'capability' => 'workspace.reports', 'read' => fn (Request $request, ?Workspace $workspace) => Reports::summary($workspace)],
]);
```

A read runs inside the connection's workspace, so `Workspaces::current()` (and the descriptor closure's second argument) is the workspace the assistant was connected to, and the content is that workspace's. The admission is the tools': `resources/list` leaves out a gated resource whose capability is off for the person in the workspace or out of its plan; a `resources/read` of it anyway is refused with that reason (`capability_unavailable`, `entitlement_unavailable`) rather than reported as unknown, and a URI nothing registered is refused as not found. A resource with `#[Capability]` must use `GatedByCapability` and name a declared capability, a descriptor needs its uri (absolute), name and read, a URI registers once, and all of it needs the `mcp` feature: each is refused at registration. Resource templates (`HasUriTemplate`) are passed through to laravel/mcp as they are.

`composer test:mcp-resources` checks the list with the capability on and off, reads of static and gated resources (class and descriptor) with the workspace's content, the refusal of a gated read and of an unknown URI, the server's boot, and every registration refusal.

## Error codes

A refused call returns a tool error whose text is one of these codes:

| Code | Meaning |
| --- | --- |
| `connection_denied` | No live, unrevoked connection acting for this person, or no current workspace. |
| `capability_unavailable` | The tool's capability is off for this person in this workspace. |
| `entitlement_unavailable` | The workspace's plan does not include the tool's capability. |
| `permission_denied` | The person's role does not allow the tool's `ABILITY` (or the operation's own check refused it). |
| `unknown_arguments` | An argument `rules()` does not name. |
| `validation_failed` | An argument failed `rules()`. The response also carries the field errors as structured content: `{"error": "validation_failed", "errors": {"title": ["…"]}}`. |
| `not_found` | The operation found no such record (`ModelNotFoundException`); a tool can override the code with `notFoundCode()`. Also a `workspace` argument the connection cannot run in ([MCP workspaces](mcp-workspaces.md)). |
| `write_blocked` | The host's `WriteGuard` holds the workspace read only ([Holding a workspace read only](#holding-a-workspace-read-only-writeguard)). The structured content carries its reason as `message`. |
| `operation_failed` | Anything else. Details are never passed to the assistant; the exception is `report()`ed, so the host's exception handler logs it. Coded refusals, validation and not-found are not reported. |

Codes the operation throws as a `RuntimeException` message pass through as they are when they are in `ConsentGate::CODES`: `workspace_not_found`, `account_inactive`, `verification_required`, `admission_required`, `stale_settings`, `intent_conflict`, `entitlement_required` and `limit_reached`. The confirmation codes (`confirmation_invalid`, `confirmation_declined`) are the consent gate's ([Confirmation](#confirmation)). A coded `RuntimeException` always wins, whatever its subclass: a `ModelNotFoundException('workspace_not_found')` is `workspace_not_found`, not `not_found`.

A host's own domain codes pass through once registered, from a service provider:

```php
app(Registry::class)->mcpRefusalCodes(['stale_write', 'report_blocked']);
```

The operation then throws `new RuntimeException('stale_write')` and the assistant sees `stale_write`. An unregistered code is still `operation_failed`.

The error text is always the bare code. Structured content is added only when a refusal has detail (today, `validation_failed` and `write_blocked`), so clients reading the text keep working.

## After a call: `ToolCalled`

When `call()` has run and returned, the tool dispatches `Tey\Kit\Features\Mcp\Events\ToolCalled` with `tool` (the MCP name), `class`, `principal`, `workspaceId`, `arguments` (the validated arguments), `result` and `confirmation`: `'elicitation'` or `'token'` for how the person confirmed a destructive call, null when none was asked. A queued tool's `ToolCalled` carries the confirmation given when it was queued. A host listener can write its own per-write audit from it:

```php
Event::listen(ToolCalled::class, fn (ToolCalled $call) => AssistantWrite::record($call->principal, $call->workspaceId, $call->tool, $call->arguments));
```

For a call carrying `intent_key` it fires inside the transaction that stores the intent, so a listener's writes commit or roll back with the call (including a racing retry that loses the unique index). Without `intent_key` there is no kit transaction and it fires right after `call()` returns.

It is not dispatched for a refusal, a `confirmation_required` or `input_required` prompt, or an intent replay: a replay is not a new action, and the original call already dispatched it. A hand-written tool that does not extend `CapabilityTool` dispatches nothing.

## Intent replay

A create or copy tool can make retries safe by accepting `intent_key` in `rules()`, e.g. `'intent_key' => ['sometimes', 'string', 'max:120']`. Its result is then stored. A retry with the same person, connection, `intent_key`, tool and arguments returns the stored result without running the operation again. That includes a destructive call that was already confirmed: the person isn't asked again. The same key with other arguments, or on another tool, is `intent_conflict`. A call without `intent_key` runs every time, and a call that fails stores nothing.

A stored result lasts `kit.mcp.intent_ttl` seconds (86400, 24 hours, by default). After that, its key is treated as new. Expired rows are removed by Laravel's model pruning, so schedule it in `routes/console.php`:

```php
use Illuminate\Support\Facades\Schedule;
use Tey\Kit\Features\Mcp\Models\McpIntent;

Schedule::command('model:prune', ['--model' => [McpIntent::class]])->daily();
```

Without the schedule, replay still honours the expiry, but expired rows stay in `mcp_intents` until their key is reused or their connection is deleted. A hand-written tool gets the same behaviour from `ConsentGate::recall()` (before `confirm()`) and `ConsentGate::remember()` (around the operation).

## Slow tools: queued runs

A tool whose operation takes longer than a call should (a report, an import, a preview that renders a PDF) extends `Tey\Kit\Features\Mcp\Runs\QueuedCapabilityTool` instead of `CapabilityTool`. Everything up to the operation is the same: the `#[Capability]`, `rules()`, consent, confirmation and `intent_key` replay. Then, instead of running `call()`, the tool stores a run and answers at once:

```json
{"status": "queued", "run": "run_01jc…", "poll_after_seconds": 5, "expires_at": "2026-11-07T17:00:00+00:00"}
```

`call()` keeps its signature and runs on the queue (`RunQueuedTool`), in the run's workspace. It can say where it is:

```php
protected function call(Principal $principal, int $workspace, array $validated): array
{
    $this->progress('Freezing report', 1, 3);
    // …
    $this->progress('Rendering PDF', 2, 3);
    // …
    return ['report' => $id, 'url' => $url];
}
```

The assistant reads the run back with **`runs_read`** (`{run}`). The kit serves it whenever a queued tool is registered; it is neither listed nor callable otherwise.

| `status` | Also returns |
|---|---|
| `queued` | `poll_after_seconds` |
| `running` | `step`, `done`, `total` (null until the tool reports), `poll_after_seconds` |
| `done` | `result`: what `call()` returned |
| `failed` | `error`: a refusal code, as a call would return it (`operation_failed` for an uncoded failure, which is reported, never shown) |
| `expired` | nothing: the run is older than `kit.mcp.run_ttl` |

**Rules**

- **Only the run's owner can read it.** A run is read only by the person, on the connection and in the workspace it was queued from. Any other run, or a made-up token, is `not_found`, so a token says nothing about anyone else's runs.
- **The read is re-admitted.** `runs_read` is admitted under the run's own ability, so a connection revoked or narrowed since the run was queued is refused (`connection_denied`).
- **The job re-checks before it runs.** It runs only a registered queued tool, only a run still queued and unexpired, and only while the connection is live and still covers the ability. Otherwise the run fails with `connection_denied` or `capability_unavailable`. The operation authorizes the principal as it does in a call. The job has no request, so the connection check stands in for the tool's `unavailable()`.
- **Workspace context.** The job enters the run's workspace itself (`Workspaces::run`, restored when it returns or throws). It never runs in the context of whatever request dispatched it.
- **One run per intent.** A retry with the same `intent_key` and arguments gets the same run token; nothing new is queued. The job is not retried (`tries = 1`), and a second worker finds the run already claimed.
- **Events.** `ToolCalled` fires when the job runs `call()`, not at queue time. `Events\ToolRunFinished` then fires with `done`, or with `failed` and the code.
- **Progress text is yours.** `progress()` text is shown as is, so pass your own step names, never an exception message. It is ignored outside a running run.
- **Expiry.** Runs can be read for `kit.mcp.run_ttl` seconds (24 hours). `kit.mcp.run_poll_after` (5) is the wait the assistant is told. An expired run's row is deleted the next time the same connection queues a run.

**Setup.** Run a queue worker. With the `sync` queue the run completes inside the call: the call still answers `queued`, and the first read is `done`. The `mcp_runs` migration loads from the package with the rest of the mcp feature's: run `php artisan migrate`.

**Not covered:** protocol-level MCP tasks (`tasks/get`, `tasks/result`), which wait for `laravel/mcp` support; streaming progress notifications; cancelling a run.

## Running a tool outside MCP

A host's own agent (a chat bot on laravel/ai) can run the same tools for a person it has signed in, without re-wrapping each operation:

```php
$tools = CapabilityTool::availableTo(new Principal($user->id), $workspaceId); // what this person may run here
$summary = $tool->confirmation($arguments, new Principal($user->id), $workspaceId); // null for a read-only tool, else what to put on the Approve card
$result = $tool->operate(new Principal($user->id), $workspaceId, $arguments, approved: $summary !== null && $personApproved);
```

Pass `confirmation()` the principal and workspace `operate()` will get. An agent framework asks for approval outside any workspace, so a `summary()` that reads its record ("Move <job> to <day> with <crew>") needs them: with them, `destructive()` and `summary()` run in that workspace, for that person, after the same admission and `unavailable()` check as `operate()`. A refusal throws its code (`workspace_not_found`, `permission_denied`, `connection_denied`, ...) rather than return null, so the card never treats a refused call as a read. Called without them, it runs where you call it, and a record read outside any workspace throws `workspace_required`.

`operate()` runs the call the way an MCP call runs: unknown arguments are refused, `rules()` validates, `unavailable()` decides (capability, plan and role), and `call()` runs through the same path, so `ToolCalled` fires, with confirmation `'approval'` for an approved call. The host does the consent, and it asks before every write: any tool that is not read only (`ConsentGate::readOnly()`), destructive or not and annotated or not, has a `confirmation()` and is refused as `confirmation_required` without `approved`, running nothing. A per-call `destructive()` saying no doesn't skip it. Only a read-only tool runs unasked. Write a `summary()` a person can read on the card for each write tool; it defaults to the description, which is written for agents. A write the host's `WriteGuard` refuses is `write_blocked`, approved or not ([Holding a workspace read only](#holding-a-workspace-read-only-writeguard)). A refusal is `ConsentGate::refusal()`'s array (`['error' => code]`, plus `errors` for validation and `message` for `write_blocked`), with the codes above.

It fails closed, with the same admission as an MCP call. The principal carries no connection (one with a connection belongs on the MCP server: `connection_denied`); the tool must be registered, on in `kit.mcp.tools`, and name an ability or scope (`connection_denied`); Access admits the person as it does a connection (an active member, an active and verified account, an admitted workspace not being deleted: `workspace_not_found`, `account_inactive`, `verification_required`, `admission_required`, `workspace_deleting`); an explicit-scope tool needs its grant named, which only a connection carries (`scope_required`); and a queued tool needs a connection for its run (`connection_denied`). `availableTo()` leaves those out, so it lists what `operate()` would run. `intent_key` still reaches `intentKey()`, but a retry is not replayed: replay is stored per connection.

## Moving a hand-written tool onto the attribute

A tool that already extends a base with a `CAPABILITY` constant and the same template (`rules()`, plus `call(Principal, int $workspace, array $validated)`) moves over mechanically:

1. Extend `Tey\Kit\Features\Mcp\CapabilityTool` instead of the app's base. Its `handle()` is the template, so the tool keeps only its name, description, schema, `rules()` and `call()`. A tool whose handler validated a FormRequest returns that request's `rules()` from `rules()`, and moves its body into `call()`.
2. Add the attribute with the module's capability. Keep `ABILITY`, or add one if the tool has none: it stays the permission, and a tool needs it (or a `scope`) to be admitted. Replace `public const CAPABILITY = 'x.y';` with `#[Capability('x.y')]`. The kit never reads a `CAPABILITY` constant: a tool without the attribute stays gated by its `ABILITY` alone, as before 0.4, so a constant used for the app's own tool id is harmless.
3. Register the list with `capabilityTools([...])` in place of `tools([...])`.
4. Delete the app's own gate and any listing filter by role, which the kit now applies. The kit's `ConsentGate` admits, confirms and maps refusals in one place.

The tool's name is unchanged when it was already the capability with `.` replaced by `_`; otherwise keep it with `$name`. A plain laravel/mcp `Tool` that keeps its own `handle()` can also be registered: add the attribute and `use GatedByCapability;`. It is then listed and refused by capability like any other, and by its `ABILITY` (`permission_denied`) before its `handle()` runs. Its `handle()` stays responsible for admitting the call (`Context::principal()`) and for its other error codes.
