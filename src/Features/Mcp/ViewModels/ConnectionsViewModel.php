<?php

namespace Tey\Kit\Features\Mcp\ViewModels;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;
use Tey\Kit\Features\Core\Data\Action;
use Tey\Kit\Features\Core\Data\TableData;
use Tey\Kit\Features\Core\ViewModels\PageViewModel;
use Tey\Kit\Features\Mcp\Data\AssistantClient;

/**
 * Props for pages/Workspace/Settings/Connections/Page.vue: the user's delegated MCP connections to the workspace, and what can be approved.
 *
 * @purpose Members: approve or revoke their AI assistant connections.
 */
#[TypeScript]
final class ConnectionsViewModel extends PageViewModel
{
    /**
     * @param  list<array{id: string, label: string}>  $pending  authorised assistants waiting for this workspace's approval
     * @param  list<array{key: string, description: string, required: bool}>  $scopes
     * @param  list<AssistantClient>  $assistants  the "add an assistant" cards
     * @param  list<array{key: string, component: ?string, props: array<string, mixed>}>  $sections
     * @param  ?array{on: bool, save: ?\Tey\Kit\Features\Core\Data\Action}  $access
     */
    public function __construct(private string $title, private array $pending, private array $scopes, private TableData $table, private ?Action $approve, private string $intent_key, private string $server_url, private array $assistants, private bool $allowed = true, private bool $cards = true, private array $sections = [], private ?array $access = null) {}

    public function title(): string
    {
        return $this->title;
    }

    /** @return list<array{id: string, label: string}> */
    public function pending(): array
    {
        return $this->pending;
    }

    /** @return list<array{key: string, description: string, required: bool}> */
    public function scopes(): array
    {
        return $this->scopes;
    }

    /** The connected assistants: name, who connected it, when, when it expires, and Revoke. */
    public function table(): TableData
    {
        return $this->table;
    }

    /** Approve a waiting assistant for this workspace; absent when none is waiting. */
    public function approve(): ?Action
    {
        return $this->approve;
    }

    public function intent_key(): string
    {
        return $this->intent_key;
    }

    /** The address assistants connect to. */
    public function server_url(): string
    {
        return $this->server_url;
    }

    /** @return list<AssistantClient> */
    public function assistants(): array
    {
        return $this->assistants;
    }

    /** Whether agents may connect to this workspace (kit.mcp.allowed); false hides the address and the cards. */
    public function allowed(): bool
    {
        return $this->allowed;
    }

    /** Whether the page shows the address and the "add an agent" cards (kit.mcp.page.cards); false lists only the connections, for a page placed under the app's own connect page. */
    public function cards(): bool
    {
        return $this->cards;
    }

    /**
     * The page's sections in order (kit.mcp.page.order and .sections): the kit's own by key (`approve`, `connections`, `add`, `access`), `component` null, and the
     * app's, each a component in `resources/js/agent-sections/` given `props`.
     *
     * @return list<array{key: string, component: ?string, props: array<string, mixed>}>
     */
    public function sections(): array
    {
        return $this->sections;
    }

    /**
     * The "Let agents connect" switch, when the app supplies its setter (kit.mcp.page.toggle); null otherwise. `on` is kit.mcp.allowed's answer; `save` sets it
     * (PUT `allowed`), null for a viewer without the manage ability, who sees the state read-only.
     *
     * @return ?array{on: bool, save: ?\Tey\Kit\Features\Core\Data\Action}
     */
    public function access(): ?array
    {
        return $this->access;
    }

    protected function section(): ?string
    {
        return 'workspace';
    }
}
