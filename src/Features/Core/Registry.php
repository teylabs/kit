<?php

namespace Tey\Kit\Features\Core;

use InvalidArgumentException;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Laravel\Mcp\Server\Resource;
use RuntimeException;
use Tey\Kit\Features\Core\Data\PageWidth;
use Tey\Kit\Features\Core\Mcp\ServedBeside;

/** What each feature contributes to the shared seams: routes, MCP tools, navigation, token scopes, abilities, capabilities, provisioning steps, connection guards and error codes. */
final class Registry
{
    /**
     * The icon names SectionIcon draws (lucide, kebab case): its explicit allow-list, the same set. A module page's `icon` outside it stops the boot in local
     * and testing; a settings section's warns (checkIcons()).
     */
    public const ICONS = [
        'badge-check',
        'bell',
        'book-user',
        'building',
        'building-2',
        'calendar',
        'calendar-check',
        'calendar-clock',
        'calendar-days',
        'chart-column',
        'chart-pie',
        'clipboard-list',
        'clock',
        'cloud-rain',
        'coffee',
        'contact',
        'credit-card',
        'door-open',
        'file-signature',
        'files',
        'frame',
        'gauge',
        'hand-heart',
        'house',
        'inbox',
        'key-round',
        'landmark',
        'layout-grid',
        'mail',
        'mailbox',
        'map-pin',
        'message-circle-question',
        'message-square',
        'newspaper',
        'package-plus',
        'palette',
        'percent',
        'plug',
        'receipt',
        'repeat',
        'router',
        'settings',
        'shield-check',
        'shopping-cart',
        'sliders-horizontal',
        'sparkles',
        'tablet-smartphone',
        'tags',
        'target',
        'ticket',
        'timer',
        'trending-up',
        'user',
        'user-check',
        'user-plus',
        'users',
        'globe',
        'store',
        'trash-2',
    ];

    /** @var list<array{file: string, group: ?string, options: array{prefix: string, middleware: list<string>, name: string}}> */
    private array $routes = [];

    /** @var list<string> The adopted features, for a route file that links to another feature's page only when it is there. */
    private array $features = [];

    /** @var array<string, string> ability => capability */
    private array $abilities = [];

    /** @var ?callable(Principal, object, string): void */
    private $connectionGuard = null;

    /** @var ?callable(string, int, ?string, Request): mixed */
    private $errorPage = null;

    /** @var ?callable(string, int, ?string, Request): mixed */
    private $defaultErrorPage = null;

    /** @var ?callable(): bool */
    private $defaultErrorPageReady = null;

    /** @var ?callable(Request): ?string */
    private $workspaceOpener = null;

    /** @var list<string> Route-name patterns of the pages that render in the focus shell for a signed-in viewer. */
    private array $focusRoutes = [];

    /** @var ?callable(): array{identity: string, credit: string, links: list<array{label: string, url: string}>} */
    private $webFooter = null;

    /** @var (callable(\Illuminate\Http\Request): bool)|null */
    private $workspaceCreate = null;

    /** @var array{steps: callable, continue: string|callable}|null */
    private ?array $workspaceSetup = null;

    /** @var list<callable> */
    private array $requestHooks = [];

    /** @var list<callable> */
    private array $startHooks = [];

    private ?string $dashboard = null;

    /** @var list<class-string> */
    private array $tools = [];

    /** @var list<string> Domain error codes a host's MCP tools may refuse with, passed through to the assistant as they are. */
    private array $mcpRefusalCodes = [];

    /** @var list<string> Refusal codes whose message the 403 error page shows (CoreProvider). */
    private array $shownDenials = [];

    /** @var list<array{ability: string, label: string, suffix: string, group: string, order: int, active: string|list<string>|null, slot: string}> */
    private array $navigation = [];

    /** @var list<array{module: string, ability: string, label: string, suffix: string, order: int, active: string|list<string>|null}> */
    private array $modulePages = [];

    /** @var array<string, PageWidth> */
    private array $moduleWidths = [];

    /** @var array<string, 'secondary'> */
    private array $moduleVariants = [];

    /** @var list<array{scope: string, key: string, label: string, description: string, ability: ?string, group: string, order: int, icon: ?string, placeholder: bool, link: ?string, keywords: list<string>}> */
    private array $sections = [];

    /** @var array<string, array{label: ?string, description: ?string, group: ?string, order: ?int, icon: ?string, keywords: ?list<string>}> keyed `scope/key` */
    private array $placements = [];

    /** @var array<string, string> */
    private array $scopes = [];

    /** @var list<string> */
    private array $capabilities = [];

    /** @var array<string, array{roles: list<string>, capability: ?string}> */
    private array $permissions = [];

    /** @var array<string, array{limits: list<string>, upgrade: ?array{label: string, suffix: string}}> capability => what its entitlement declares */
    private array $entitlements = [];

    /** @var array<string, string> ability => permission */
    private array $abilityPermissions = [];

    /** @var list<callable(object): void> */
    private array $provisioners = [];

    /** @var array<string, int> */
    private array $statuses = [];

    /** @var array<string, string> */
    private array $messages = [];

    /** @param list<string> $features the adopted features, in canonical order */
    public function adopting(array $features): self
    {
        $this->features = array_values($features);

        return $this;
    }

    public function adopts(string $id): bool
    {
        return in_array($id, $this->features, true);
    }

    /**
     * A library route file, loaded in registration order after the host's own routes. `web` puts it in the web
     * middleware group; a null group loads it bare. The options add a URI prefix, middleware and a route-name prefix,
     * and `enabled: false` leaves the file out.
     *
     * @param  array{enabled?: bool, prefix?: string, middleware?: list<string>, name?: string}  $options
     */
    public function routes(string $file, ?string $group = 'web', array $options = []): self
    {
        if (($options['enabled'] ?? true) === false) {
            return $this;
        }
        $this->routes[] = ['file' => $file, 'group' => $group, 'options' => ['prefix' => (string) ($options['prefix'] ?? ''), 'middleware' => array_values($options['middleware'] ?? []), 'name' => (string) ($options['name'] ?? '')]];

        return $this;
    }

    /** @param array<string, string> $abilities ability => the workspace capability that gates it */
    public function abilities(array $abilities): self
    {
        foreach ($abilities as $ability => $capability) {
            if (isset($this->abilities[$ability]) && $this->abilities[$ability] !== $capability) {
                throw new RuntimeException('Conflicting capability for ability: '.$ability);
            }
            $this->abilities[$ability] = $capability;
        }

        return $this;
    }

    /** Checks a delegated connection's grant for an ability; it throws to refuse. One guard only. */
    public function connectionGuard(callable $guard): self
    {
        if ($this->connectionGuard !== null) {
            throw new RuntimeException('A connection guard is already registered.');
        }
        $this->connectionGuard = $guard;

        return $this;
    }

    /** @var list<class-string<\Laravel\Mcp\Server\Resource>|array{uri: string, name: string, read: callable, mimeType?: string, description?: string, title?: string, capability?: string}> */
    private array $mcpResources = [];

    /** @var (callable(class-string, list<string>): void)|null */
    private $mcpResourceCheck = null;

    /** @var (callable(array<string, mixed>): \Laravel\Mcp\Server\Resource)|null wraps a descriptor as a Resource; the MCP feature's */
    private $mcpResourceWrapper = null;

    /** @param list<class-string> $tools */
    public function tools(array $tools): self
    {
        array_push($this->tools, ...$tools);

        return $this;
    }

    /** @var ?callable(class-string, list<string>, array<string, string>): void */
    private $capabilityToolCheck = null;

    /** Checks a tool passed to capabilityTools() against the declared capabilities; it throws to refuse. The MCP feature's, one only. */
    public function capabilityToolCheck(callable $check): self
    {
        if ($this->capabilityToolCheck !== null) {
            throw new RuntimeException('A capability tool check is already registered.');
        }
        $this->capabilityToolCheck = $check;

        return $this;
    }

    /**
     * MCP tools that name their workspace capability with `#[Capability]` (the MCP feature's attribute), listed and refused by that capability alone. Fails closed at
     * boot: with no MCP feature adopted, or for a tool the MCP feature's check refuses (no attribute, not gated, a capability not declared before it, or an `ABILITY` another capability gates).
     *
     * @param  list<class-string>  $tools
     */
    public function capabilityTools(array $tools): self
    {
        if ($this->capabilityToolCheck === null) {
            throw new RuntimeException('Capability tools need the mcp feature.');
        }
        foreach ($tools as $tool) {
            ($this->capabilityToolCheck)($tool, $this->capabilities, $this->abilities, array_keys($this->scopes));
        }

        return $this->tools($tools);
    }

    /** @var (callable(class-string): array{scope: string, explains: string}|null)|null reads a tool's explicit grant, if it declares one; the MCP feature's */
    private $explicitGrantReader = null;

    /** @param  callable(class-string): array{scope: string, explains: string}|null  $reader */
    public function explicitGrantsUsing(callable $reader): self
    {
        $this->explicitGrantReader = $reader;

        return $this;
    }

    /**
     * The scopes a connection holds only by explicit consent (an `#[Capability(explicit: true)]` tool's scope): scope => its label (the token scope's description), what
     * ticking it allows (`explains`) and the tool. A blanket acts-as-me grant never covers these. Empty without the mcp feature.
     *
     * @return array<string, array{label: string, explains: string, tool: class-string}>
     */
    public function explicitScopes(): array
    {
        $explicit = [];
        if ($this->explicitGrantReader === null) {
            return $explicit;
        }
        foreach ($this->tools as $class) {
            $grant = ($this->explicitGrantReader)($class);
            if ($grant === null) {
                continue;
            }
            $explicit[$grant['scope']] = ['label' => (string) ($this->scopes[$grant['scope']] ?? $grant['scope']), 'explains' => $grant['explains'], 'tool' => $class];
        }

        return $explicit;
    }

    /**
     * Checks a resource class passed to mcpResources() against the declared capabilities (it throws to refuse), and wraps a descriptor as the Resource the server
     * serves. The MCP feature's, one only.
     *
     * @param  callable(class-string, list<string>): void  $check
     * @param  callable(array<string, mixed>): \Laravel\Mcp\Server\Resource  $wrap
     */
    public function mcpResourceCheck(callable $check, callable $wrap): self
    {
        if ($this->mcpResourceCheck !== null) {
            throw new RuntimeException('The MCP resource check is set once.');
        }
        $this->mcpResourceCheck = $check;
        $this->mcpResourceWrapper = $wrap;

        return $this;
    }

    /**
     * MCP resources the workspace server lists and serves: a laravel/mcp `Resource` class (gated by `#[Capability]` when it has one, in which case it uses
     * `GatedByCapability`), or a descriptor `['uri' => 'app://docs/schema', 'name' => 'schema', 'mimeType' => 'text/markdown', 'description' => '…', 'read' => fn (Request $request,
     * ?Workspace $workspace): string|Response]`, with an optional `capability` that gates it the same way. A resource without a capability (static docs) is always listed.
     * Refused at registration: a class that is not a `Resource`, one with `#[Capability]` that cannot be gated, a descriptor missing its uri, name or read, an undeclared capability,
     * or a URI already registered.
     *
     * @param  list<class-string<\Laravel\Mcp\Server\Resource>|array<string, mixed>>  $resources
     */
    public function mcpResources(array $resources): self
    {
        if ($this->mcpResourceCheck === null) {
            throw new RuntimeException('MCP resources need the mcp feature.');
        }
        foreach ($resources as $resource) {
            if (is_string($resource)) {
                ($this->mcpResourceCheck)($resource, $this->capabilities);
                $this->mcpResources[] = $resource;

                continue;
            }
            if (! is_array($resource)) {
                throw new RuntimeException('An MCP resource is a Resource class name or a descriptor array.');
            }
            foreach (['uri', 'name'] as $field) {
                if (! is_string($resource[$field] ?? null) || trim((string) $resource[$field]) === '') {
                    throw new RuntimeException('An MCP resource descriptor needs a '.$field.'.');
                }
            }
            if (parse_url($resource['uri'], PHP_URL_SCHEME) === null) {
                throw new RuntimeException('An MCP resource uri is absolute, with a scheme: '.$resource['uri']);
            }
            if (! is_callable($resource['read'] ?? null)) {
                throw new RuntimeException('An MCP resource descriptor needs a callable read: '.$resource['uri']);
            }
            if (isset($resource['capability']) && ! in_array($resource['capability'], $this->capabilities, true)) {
                throw new RuntimeException('An MCP resource needs a declared capability: '.$resource['uri'].' names '.$resource['capability']);
            }
            foreach ($this->mcpResources as $registered) {
                if (is_array($registered) && $registered['uri'] === $resource['uri']) {
                    throw new RuntimeException('An MCP resource uri is registered once: '.$resource['uri']);
                }
            }
            $this->mcpResources[] = $resource;
        }

        return $this;
    }

    /** @return list<class-string<\Laravel\Mcp\Server\Resource>|array<string, mixed>> the host's registered MCP resources, in registration order */
    public function registeredMcpResources(): array
    {
        return $this->mcpResources;
    }

    /** @return list<\Laravel\Mcp\Server\Resource> the registered resources as the server serves them: classes resolved, descriptors wrapped */
    public function mcpResourceInstances(): array
    {
        return array_map(fn (string|array $resource): \Laravel\Mcp\Server\Resource => is_string($resource) ? app($resource) : ($this->mcpResourceWrapper)($resource), $this->mcpResources);
    }

    /**
     * Domain codes (`stale_write`, `report_blocked`) a host's MCP tools refuse with by throwing `RuntimeException('<code>')`: the consent gate passes them to the assistant
     * as they are, alongside its own codes. Any other message still becomes `operation_failed`.
     *
     * @param  list<string>  $codes
     */
    public function mcpRefusalCodes(array $codes): self
    {
        foreach ($codes as $code) {
            if (! is_string($code) || preg_match('/^[a-z][a-z0-9_]*$/', $code) !== 1) {
                throw new RuntimeException('An MCP refusal code is a snake_case string: '.json_encode($code));
            }
        }
        $this->mcpRefusalCodes = array_values(array_unique([...$this->mcpRefusalCodes, ...$codes]));

        return $this;
    }

    /** @return list<string> the host's registered MCP refusal codes */
    public function registeredMcpRefusalCodes(): array
    {
        return $this->mcpRefusalCodes;
    }

    /**
     * Refusal codes whose message is written for the person refused, so the 403 error page shows it in place of its generic copy: the code of an
     * AuthorizationException, as `Response::deny('Your plan allows 5 jobs.', 'job_limit')->authorize()` throws it from a policy, a gate or a FormRequest.
     * Core lists Concierge's `not_active`; a host adds its own (`app(Registry::class)->shownDenials(['job_limit'])`). Any other 403 keeps the generic copy,
     * and an exception's own message is never shown. A kit form refused this way shows the message with no Try again.
     *
     * @param  list<string>  $codes
     */
    public function shownDenials(array $codes): self
    {
        foreach ($codes as $code) {
            if (! is_string($code) || preg_match('/^[a-z][a-z0-9_]*$/', $code) !== 1) {
                throw new RuntimeException('A shown denial code is a snake_case string: '.json_encode($code));
            }
        }
        $this->shownDenials = array_values(array_unique([...$this->shownDenials, ...$codes]));

        return $this;
    }

    /** @return list<string> the refusal codes whose message the 403 error page shows */
    public function registeredShownDenials(): array
    {
        return $this->shownDenials;
    }

    /**
     * A workspace navigation link, shown when the principal holds the ability. The `slot` places it in the shell: `primary`
     * (the header's nav) or `user-menu` (the account menu). Settings is not a slot: it is one nav link to a landing page
     * that lists the registered settings sections. `group` and `order` sort links
     * within a slot (lower first, then registration order). `active` marks the link current: a pattern on the path under the workspace
     * (`cases*`), or a list of them for a module that spans several prefixes; an entry `route:<name pattern>` (`route:trips.entries.*`)
     * matches the current route's name instead. It defaults to the suffix and everything below it. `visible` hides the link from some of those who hold
     * the ability: asked per request, inside each workspace the link is drawn for, with the viewer and that workspace (`fn (User $user, Workspace $workspace):
     * bool`, so it can read their role there); anything but true hides it. It decides the menu only, not access: the page still answers whoever holds the ability.
     *
     * @param  string|list<string>|null  $active
     * @param  ?Closure(object, \Tey\Concierge\Contracts\Workspace): bool  $visible
     */
    public function navigation(string $ability, string $label, string $suffix, string $slot = 'primary', string $group = 'workspace', int $order = 0, string|array|null $active = null, ?Closure $visible = null): self
    {
        self::validateActive($active);
        if (! in_array($slot, ['primary', 'user-menu'], true)) {
            throw new RuntimeException('Unknown navigation slot: '.$slot);
        }
        $this->navigation[] = ['ability' => $ability, 'label' => $label, 'suffix' => $suffix, 'group' => $group, 'order' => $order, 'active' => $active, 'slot' => $slot, 'visible' => $visible];

        return $this;
    }

    /** @param  string|list<string>|null  $active An empty list, a non-string entry or a bare `route:` refuses at registration, not as a link that never lights. */
    private static function validateActive(string|array|null $active): void
    {
        if (! is_array($active)) {
            return;
        }
        if ($active === [] || ! array_is_list($active)) {
            throw new RuntimeException('Navigation active must be a pattern or a non-empty list of patterns.');
        }
        foreach ($active as $entry) {
            if (! is_string($entry) || $entry === 'route:') {
                throw new RuntimeException('Navigation active entries are path patterns or route:<name pattern>.');
            }
        }
    }

    /**
     * A page of a module, for the shell's SubNav. The module is the primary navigation link whose suffix is `$module`; while it (or
     * one of its pages) is current, the shell lists its pages the principal may open, in `order` and then registration order. The
     * ability, suffix and `active` rules are navigation()'s. A module with no pages gets no tabs; a small app registers none. A page's suffix sits under its
     * module's (`bookings/calendar` for module `bookings`); checkModulePages() warns about one outside it. A page whose suffix is another
     * module's id nests that module: its pages become a second row, of pills, while one of them is current (docs/shell.md). A `group` on any of a module's
     * pages makes it a sidebar module: its pages are drawn as a grouped sidebar (SettingsFrame's) instead of tabs; a nested module's groups are ignored. A sidebar
     * page's `icon` is one of ICONS: drawn in its sidebar item, tab or pill; without one the item draws none.
     *
     * @param  string|list<string>|null  $active
     */
    public function modulePage(string $module, string $ability, string $label, string $suffix, int $order = 0, string|array|null $active = null, ?string $group = null, ?string $icon = null): self
    {
        self::validateActive($active);
        $this->modulePages[] = ['module' => $module, 'ability' => $ability, 'label' => $label, 'suffix' => $suffix, 'order' => $order, 'active' => $active, 'group' => $group, 'icon' => $icon];

        return $this;
    }

    /**
     * A section of the settings landing page. `workspace` sections are pages at `/@{workspace}/settings/{key}` and need the
     * ability to be listed; `personal` ones are at `/me/{key}` and belong to no workspace. The landing page lists them
     * grouped and in order (lower `order` first, then registration order). The feature registers the section's route itself,
     * with a breadcrumb under the landing page's. `icon` is a lucide icon name (kebab case, e.g. `sliders-horizontal`) shown on the landing
     * card and in the sidebar, one of ICONS (a name outside them warns at boot in local and testing). Each section a page lists draws its own icon: one without an icon, with an unknown one or with one an earlier section took is given a free one its label suggests (SettingsSections::distinctIcons()). Group names never repeat a lone item's label.
     * A `link` (a path under the workspace, such as `billing`) lists a page that lives elsewhere, in its own layout, among the workspace's settings: the
     * landing, the sidebar and search open it there, and no settings route is registered for it. A `personal` section's `link` is a path under `/me` in the
 * same way (`notifications/preferences` for `/me/notifications/preferences`). `keywords` are extra words search finds the section by
     * ("mcp" for Agent Integration), beyond its label, description and group; they are lower-cased and de-duplicated, and never shown.
     *
     * @param  list<string>  $keywords
     */
    public function settingsSection(string $scope, string $key, string $label, string $description, ?string $ability = null, string $group = 'General', int $order = 0, ?string $icon = null, bool $placeholder = false, ?string $link = null, array $keywords = []): self
    {
        if (! in_array($scope, ['workspace', 'personal'], true)) {
            throw new RuntimeException('Unknown settings scope: '.$scope);
        }
        if (! preg_match('/\A[a-z0-9]+(?:-[a-z0-9]+)*\z/', $key)) {
            throw new RuntimeException('Invalid settings section key: '.$key);
        }
        foreach ($this->sections as $section) {
            if ($section['scope'] === $scope && $section['key'] === $key) {
                throw new RuntimeException('Settings section registered twice: '.$scope.'/'.$key);
            }
        }
        if ($link !== null && ($placeholder || ! preg_match('#\A[a-z0-9]+(?:[-/][a-z0-9]+)*\z#', $link))) {
            throw new RuntimeException('A settings link is a path under the workspace (or /me for a personal section), and never a placeholder: '.$scope.'/'.$key);
        }
        $this->sections[] = ['scope' => $scope, 'key' => $key, 'label' => $label, 'description' => $description, 'ability' => $ability, 'group' => $group, 'order' => $order, 'icon' => $icon, 'placeholder' => $placeholder, 'link' => $link, 'keywords' => self::keywords($keywords)];
        // A planned section is a placeholder page at the section's own address, in the settings layout (which supplies the width).
        if ($placeholder) {
            if ($scope !== 'workspace') {
                throw new RuntimeException('Only a workspace settings section can be a placeholder: '.$key);
            }
            $this->placeholder('workspaces.settings.'.$key, 'settings/'.$key, $ability, $label, $description, ['Settings', $label], settings: true);
        }

        return $this;
    }

    /**
     * Places a settings section another provider registers, usually one of the kit's own (General, Email sending, People, Setup): a new
     * label, description, group, order or icon, each left as registered when null. Its key, address and ability stay. It applies wherever
     * the section is read (the landing page, the sidebar, the kit page's own title and crumb), so an app may call it before or after that
     * provider registers the section. A placement of a section nothing registers is ignored, and warned about by checkIcons(). `keywords` are added to the
     * section's own search words, not put in their place.
     *
     * @param  ?list<string>  $keywords
     */
    public function placeSettingsSection(string $scope, string $key, ?string $label = null, ?string $description = null, ?string $group = null, ?int $order = null, ?string $icon = null, ?array $keywords = null): self
    {
        if (! in_array($scope, ['workspace', 'personal'], true)) {
            throw new RuntimeException('Unknown settings scope: '.$scope);
        }
        if (isset($this->placements[$scope.'/'.$key])) {
            throw new RuntimeException('Settings section placed twice: '.$scope.'/'.$key);
        }
        $this->placements[$scope.'/'.$key] = ['label' => $label, 'description' => $description, 'group' => $group, 'order' => $order, 'icon' => $icon, 'keywords' => $keywords === null ? null : self::keywords($keywords)];

        return $this;
    }

    /** The section's label as listed (placed, or as registered), or null when nothing registers it. A kit section's page titles itself with it. */
    public function settingsSectionLabel(string $scope, string $key): ?string
    {
        foreach ($this->sections as $section) {
            if ($section['scope'] === $scope && $section['key'] === $key) {
                return $this->placed($section)['label'];
            }
        }

        return null;
    }

    /**
     * @param  array{scope: string, key: string, label: string, description: string, ability: ?string, group: string, order: int, icon: ?string, placeholder: bool, link: ?string, keywords: list<string>}  $section
     * @return array{scope: string, key: string, label: string, description: string, ability: ?string, group: string, order: int, icon: ?string, placeholder: bool, link: ?string, keywords: list<string>}
     */
    private function placed(array $section): array
    {
        $placement = $this->placements[$section['scope'].'/'.$section['key']] ?? [];
        $placed = array_replace($section, array_filter($placement, fn (mixed $value): bool => $value !== null));
        $placed['keywords'] = self::keywords([...$section['keywords'], ...($placement['keywords'] ?? [])]);

        return $placed;
    }

    /**
     * @param  array<string>  $keywords
     * @return list<string>
     */
    private static function keywords(array $keywords): array
    {
        return array_values(array_unique(array_filter(array_map(fn (string $word): string => mb_strtolower(trim($word)), $keywords), fn (string $word): bool => $word !== '')));
    }

    /** @var array<string, array{key: string, scope: string, type: string, default: mixed, encrypted: bool, env: ?string, check: ?callable}> */
    private array $settingDefinitions = [];

    /** @var list<array{group: string, key: string, check: callable, scope: string, order: int}> */
    private array $setupRows = [];

    /**
     * A setting the app reads through SettingValues: `app` (one value) or `workspace` (one per workspace, kept encrypted in `workspace_secrets`).
     * It resolves as the `env` variable when set, then the stored value, then `default`, so an app that only ever set the variable keeps working.
     * `type` is `string`, `bool`, `int` or `json`. `encrypted` stores an app value encrypted and never shows a value on the setup page or over MCP.
     * `check` takes the resolved value and returns why it is wrong, or null when it is fine; the setup page shows it on the setting's row.
     *
     * @param  ?callable(mixed): ?string  $check
     */
    public function setting(string $key, string $scope, string $type = 'string', mixed $default = null, bool $encrypted = false, ?string $env = null, ?callable $check = null): self
    {
        if (! preg_match('/\A[a-z0-9_]+(?:\.[a-z0-9_]+)*\z/', $key)) {
            throw new RuntimeException('Invalid setting key: '.$key);
        }
        if (! in_array($scope, ['app', 'workspace'], true)) {
            throw new RuntimeException('Unknown setting scope: '.$scope);
        }
        if (! in_array($type, ['string', 'bool', 'int', 'json'], true)) {
            throw new RuntimeException('Unknown setting type: '.$type);
        }
        if (isset($this->settingDefinitions[$key])) {
            throw new RuntimeException('Setting registered twice: '.$key);
        }
        $this->settingDefinitions[$key] = ['key' => $key, 'scope' => $scope, 'type' => $type, 'default' => $default, 'encrypted' => $encrypted, 'env' => $env, 'check' => $check];

        return $this;
    }

    /** @return array<string, array{key: string, scope: string, type: string, default: mixed, encrypted: bool, env: ?string, check: ?callable}> the registered settings, by key, in registration order */
    public function settings(): array
    {
        return $this->settingDefinitions;
    }

    /**
     * A row of Settings → Setup (and `workspace_setup_read`). `check` returns a SetupRow, or null to leave the row out (a package that isn't installed).
     * `app` rows report on the whole app and are shown only to operators; `workspace` rows to the workspace's owners and admins too. Groups keep the
     * order of their first row; rows within a group go lower `order` first, then registration order.
     *
     * @param  callable(): ?\Tey\Kit\Features\Settings\Setup\SetupRow  $check
     */
    public function setupRow(string $group, string $key, callable $check, string $scope = 'app', int $order = 0): self
    {
        if (! preg_match('/\A[a-z0-9]+(?:[.-][a-z0-9]+)*\z/', $key)) {
            throw new RuntimeException('Invalid setup row key: '.$key);
        }
        if (! in_array($scope, ['app', 'workspace'], true)) {
            throw new RuntimeException('Unknown setup row scope: '.$scope);
        }
        foreach ($this->setupRows as $row) {
            if ($row['key'] === $key) {
                throw new RuntimeException('Setup row registered twice: '.$key);
            }
        }
        $this->setupRows[] = ['group' => $group, 'key' => $key, 'check' => $check, 'scope' => $scope, 'order' => $order];

        return $this;
    }

    /** @var array<string, array{key: string, label: string, form: ?string, props: ?callable, ability: string, level: string}> */
    private array $setupFixes = [];

    /**
     * The inline fix of a registered setup row (docs/settings-blockers.md). `label` is the verb on its button ("Add a key"); `form` an Inertia partial that
     * renders the section's own form without a card around it, opened in a modal at `settings/fix/<key>` (null: the fix is the row's link); `props` builds
     * that form's props per request inside the workspace (`fn (Workspace $w): array`, with an `action` the section's save URL, or a SettingFixViewModel the
     * form page can name, whose `title` and `return` the kit sets); `ability` who may fix it.
     * `level` is `blocker` (work stops: an alert, and it may bring the dashboard's setup banner back) or `suggestion` (work goes on, less well: a quiet line).
     *
     * @param  ?callable(\Tey\Concierge\Contracts\Workspace): (array<string, mixed>|\Tey\Kit\Features\Settings\ViewModels\SettingFixViewModel)  $props
     */
    public function fix(string $key, string $label, ?string $form, ?callable $props, string $ability, string $level = 'blocker'): self
    {
        if (! in_array($key, array_column($this->setupRows, 'key'), true)) {
            throw new RuntimeException('A fix needs a registered setup row: '.$key);
        }
        if (! in_array($level, ['blocker', 'suggestion'], true)) {
            throw new RuntimeException('Unknown fix level: '.$level);
        }
        if (trim($label) === '' || ($form === null && $props !== null)) {
            throw new RuntimeException('Invalid fix for setup row: '.$key);
        }
        if (isset($this->setupFixes[$key])) {
            throw new RuntimeException('Fix registered twice: '.$key);
        }
        $this->setupFixes[$key] = ['key' => $key, 'label' => $label, 'form' => $form, 'props' => $props, 'ability' => $ability, 'level' => $level];

        return $this;
    }

    /** @return ?array{key: string, label: string, form: ?string, props: ?callable, ability: string, level: string} */
    public function setupFix(string $key): ?array
    {
        return $this->setupFixes[$key] ?? null;
    }

    /** @return ?array{group: string, key: string, check: callable, scope: string, order: int} */
    public function setupRowFor(string $key): ?array
    {
        foreach ($this->setupRows as $row) {
            if ($row['key'] === $key) {
                return $row;
            }
        }

        return null;
    }

    /** @return list<array{group: string, key: string, check: callable, scope: string, order: int}> the setup rows, grouped (groups in first-registration order) and ordered */
    public function setupRows(): array
    {
        $groups = array_values(array_unique(array_column($this->setupRows, 'group')));
        $rows = $this->setupRows;
        usort($rows, fn (array $a, array $b): int => [array_search($a['group'], $groups, true), $a['order']] <=> [array_search($b['group'], $groups, true), $b['order']]);

        return $rows;
    }

    /** @param array<string, string> $scopes */
    public function scopes(array $scopes): self
    {
        $this->scopes = [...$this->scopes, ...$scopes];

        return $this;
    }

    /** @param list<string> $capabilities */
    public function capabilities(array $capabilities): self
    {
        // Every feature that gates an ability on a capability declares it, so more than one feature may declare the same one: it is kept once.
        foreach ($capabilities as $capability) {
            if (! in_array($capability, $this->capabilities, true)) {
                $this->capabilities[] = $capability;
            }
        }

        return $this;
    }

    /**
     * An entitlement: the capability is part of a plan, so a workspace has it only when its plan includes it (`Entitlements`). `limits` names the counts the
     * plan caps (`seats`). Not included is absent by default, like a capability that is off; `upgrade` opts into a 403 and an upgrade action at the workspace
     * path `suffix` instead. Declared once, for a declared capability.
     *
     * @param  list<string>  $limits
     * @param  ?array{label: string, suffix: string}  $upgrade
     */
    public function entitlement(string $capability, array $limits = [], ?array $upgrade = null): self
    {
        if (! in_array($capability, $this->capabilities, true)) {
            throw new RuntimeException('An entitlement needs a declared capability: '.$capability);
        }
        foreach ($limits as $limit) {
            if (! preg_match('/\A[a-z0-9]+(?:[-_][a-z0-9]+)*\z/', $limit)) {
                throw new RuntimeException('Invalid entitlement limit: '.$limit);
            }
        }
        $declared = ['limits' => array_values(array_unique($limits)), 'upgrade' => $upgrade === null ? null : ['label' => (string) $upgrade['label'], 'suffix' => (string) $upgrade['suffix']]];
        if (isset($this->entitlements[$capability]) && $this->entitlements[$capability] !== $declared) {
            throw new RuntimeException('Conflicting declaration for entitlement: '.$capability);
        }
        $this->entitlements[$capability] = $declared;

        return $this;
    }

    /** @return ?array{limits: list<string>, upgrade: ?array{label: string, suffix: string}} what the capability's entitlement declares, or null for a capability no plan gates */
    public function entitlementFor(string $capability): ?array
    {
        return $this->entitlements[$capability] ?? null;
    }

    /** @return array<string, array{limits: list<string>, upgrade: ?array{label: string, suffix: string}}> */
    public function entitlements(): array
    {
        return $this->entitlements;
    }

    /**
     * A permission a feature declares, with the Concierge roles it is granted to by default (`kit:permissions:sync`
     * creates it and grants those; custom grants are kept). `capability` is the Pennant gate that must also be active
     * in the workspace, and `abilities` the legacy abilities whose role check this permission replaces. Declared once.
     *
     * @param  list<string>  $roles
     * @param  list<string>  $abilities
     */
    public function permission(string $name, array $roles, ?string $capability = null, array $abilities = []): self
    {
        if (! preg_match('/\A[a-z0-9]+(?:[.-][a-z0-9]+)+\z/', $name)) {
            throw new RuntimeException('Invalid permission name: '.$name);
        }
        $declared = ['roles' => array_values(array_unique($roles)), 'capability' => $capability];
        if (isset($this->permissions[$name]) && $this->permissions[$name] !== $declared) {
            throw new RuntimeException('Conflicting declaration for permission: '.$name);
        }
        $this->permissions[$name] = $declared;
        foreach ($abilities as $ability) {
            if (isset($this->abilityPermissions[$ability]) && $this->abilityPermissions[$ability] !== $name) {
                throw new RuntimeException('Conflicting permission for ability: '.$ability);
            }
            $this->abilityPermissions[$ability] = $name;
        }

        return $this;
    }

    /** @return array<string, array{roles: list<string>, capability: ?string}> */
    public function permissionCatalog(): array
    {
        return $this->permissions;
    }

    /** The permission that gates an ability, or null for an ability checked some other way. */
    public function permissionFor(string $ability): ?string
    {
        return $this->abilityPermissions[$ability] ?? null;
    }

    /** @var array<string, array{route: string, uri: string, ability: ?string, title: string, description: string, breadcrumbs: list<string>, width: ?PageWidth, milestone: ?string, links: list<array{label: string, route: string, ability: ?string}>, settings: bool}> */
    private array $placeholders = [];

    /**
     * A page that is not built yet, registered under the real page's route name, address, ability, trail and width, so the shell, the navigation and the document title are
     * what the real page will have. Making it real is a controller for the same route name and deleting this line. It is a GET-only page behind the same sign-in as any
     * workspace page, shows the honest "Not built yet" (what the page will do, an optional "Planned for {milestone}", up to three links) and answers 404, not 403, to
     * anyone without the ability.
     *
     * @param  ?string  $ability  the real page's ability; with none the page is open to any member
     * @param  list<string>  $breadcrumbs  the trail's titles, the last being this page's
     * @param  list<array{label: string, route: string, ability?: ?string}>  $links  at most three: a label and a workspace route name; left out for a person who may not open it
     */
    public function placeholder(string $route, string $uri, ?string $ability, string $title, string $description, array $breadcrumbs = [], PageWidth|string|null $width = null, ?string $milestone = null, array $links = [], bool $settings = false): self
    {
        if (isset($this->placeholders[$route])) {
            throw new RuntimeException('Placeholder registered twice: '.$route);
        }
        if (! preg_match('#\A[a-z0-9]+(?:[-/][a-z0-9]+)*\z#', $uri)) {
            throw new RuntimeException('Invalid placeholder address: '.$uri);
        }
        if (count($links) > 3) {
            throw new RuntimeException('A placeholder has at most three links: '.$route);
        }
        if ($milestone !== null && preg_match('/\d+\.\d+|\b20\d\d\b/', $milestone)) {
            throw new RuntimeException('A placeholder\'s milestone is words only, with no version or date: '.$route);
        }
        $this->placeholders[$route] = ['route' => $route, 'uri' => $uri, 'ability' => $ability, 'title' => $title, 'description' => $description, 'breadcrumbs' => $breadcrumbs === [] ? [$title] : array_values($breadcrumbs), 'width' => is_string($width) ? PageWidth::from($width) : $width, 'milestone' => $milestone, 'links' => array_map(fn (array $link): array => ['label' => (string) $link['label'], 'route' => (string) $link['route'], 'ability' => $link['ability'] ?? null], array_values($links)), 'settings' => $settings];

        return $this;
    }

    /** @return array<string, array{route: string, uri: string, ability: ?string, title: string, description: string, breadcrumbs: list<string>, width: ?PageWidth, milestone: ?string, links: list<array{label: string, route: string, ability: ?string}>, settings: bool}> */
    public function placeholders(): array
    {
        return $this->placeholders;
    }

    /** @var array{get: callable, set: callable}|null */
    private ?array $workspaceTimezone = null;

    /** How the workspace's timezone is read and written (inside its tenant context), so the welcome flow can confirm it without depending on the settings feature. One only. */
    public function workspaceTimezoneUsing(callable $get, callable $set): self
    {
        $this->workspaceTimezone = ['get' => $get, 'set' => $set];

        return $this;
    }

    /** @return array{get: callable, set: callable}|null */
    public function workspaceTimezone(): ?array
    {
        return $this->workspaceTimezone;
    }

    /** @var array{get: callable, set: callable}|null */
    private ?array $workspaceClock = null;

    /** @var ?callable(int): ?string */
    private $userClock = null;

    /**
     * How the workspace's clock (`12h`, `24h`, or null for none) is read and written, inside its tenant context, like workspaceTimezoneUsing: the app's own
     * setting, which the kit falls back to under a person's own choice (Clock). Clock::for() reads a given workspace's through inWorkspace(). One only.
     */
    public function workspaceClockUsing(callable $get, callable $set): self
    {
        // A change is seen by the next read in the same request: the setter forgets the preferences Clock resolved.
        $this->workspaceClock = ['get' => $get, 'set' => static function (mixed ...$arguments) use ($set): mixed {
            try {
                return $set(...$arguments);
            } finally {
                Clock::forget();
            }
        }];

        return $this;
    }

    /** @return array{get: callable, set: callable}|null */
    public function workspaceClock(): ?array
    {
        return $this->workspaceClock;
    }

    /** How a person's own clock is read by their id (session-ui's user_state), so core's Clock resolves it without depending on session-ui. One only. */
    public function userClockUsing(callable $get): self
    {
        $this->userClock = $get;

        return $this;
    }

    /** @return ?callable(int): ?string */
    public function userClock(): ?callable
    {
        return $this->userClock;
    }

    /** @var ?callable(object|int, \Closure): mixed */
    private $workspaceRunner = null;

    /** How code runs inside a given workspace (the workspaces feature's Workspaces::run), so core can read a workspace's settings with no request. One only. */
    public function workspaceRunnerUsing(callable $run): self
    {
        $this->workspaceRunner = $run;

        return $this;
    }

    /**
     * Runs `$fn` inside a workspace (a model or its id) and returns its result. Without the workspaces feature there is no workspace to enter, so it
     * runs as it is.
     *
     * @template T
     *
     * @param  \Closure(): T  $fn
     * @return T
     */
    public function inWorkspace(object|int $workspace, \Closure $fn): mixed
    {
        return $this->workspaceRunner === null ? $fn() : ($this->workspaceRunner)($workspace, $fn);
    }

    /** A step run inside a newly provisioned workspace's tenant context, in registration order. */
    public function provisioning(callable $provision): self
    {
        $this->provisioners[] = $provision;

        return $this;
    }

    /**
     * @param  array<string, int>  $statuses  error code => HTTP status
     * @param  array<string, string>  $messages  error code => page message
     */
    public function errors(array $statuses, array $messages = []): self
    {
        foreach ($statuses as $code => $status) {
            if (isset($this->statuses[$code]) && $this->statuses[$code] !== $status) {
                throw new RuntimeException('Conflicting status for error code: '.$code);
            }
            $this->statuses[$code] = $status;
        }
        $this->messages = [...$this->messages, ...$messages];

        return $this;
    }

    /** Renders a registered error code as a page for a browser request. One renderer only. */
    public function errorPages(callable $render): self
    {
        if ($this->errorPage !== null) {
            throw new RuntimeException('An error page renderer is already registered.');
        }
        $this->errorPage = $render;

        return $this;
    }

    /**
     * The kit's own error page (session-ui's), used while no renderer is registered with errorPages() and `$ready()` holds: a host's own wins. Not ready (its
     * page missing from the app's build) means no error page at all, so an error keeps its status as Laravel's own response. One default only.
     *
     * @param  ?callable(): bool  $ready
     */
    public function defaultErrorPages(callable $render, ?callable $ready = null): self
    {
        if ($this->defaultErrorPage !== null) {
            throw new RuntimeException('A default error page renderer is already registered.');
        }
        $this->defaultErrorPage = $render;
        $this->defaultErrorPageReady = $ready;

        return $this;
    }

    /** Routes (by name, `*` allowed) that render in the FocusShell for a signed-in viewer: the flows outside a workspace. A guest on them still gets the guest shell. */
    public function focusRoutes(string ...$patterns): self
    {
        $this->focusRoutes = array_values(array_unique([...$this->focusRoutes, ...$patterns]));

        return $this;
    }

    public function isFocusRoute(?string $name): bool
    {
        return $name !== null && Str::is($this->focusRoutes, $name);
    }

    /** Where the workspace list sends a request that has nothing to choose, or null to show the list. One opener only. */
    public function workspaceOpener(callable $opener): self
    {
        if ($this->workspaceOpener !== null) {
            throw new RuntimeException('A workspace opener is already registered.');
        }
        $this->workspaceOpener = $opener;

        return $this;
    }

    public function opensWorkspace(Request $request): ?string
    {
        return $this->workspaceOpener === null ? null : ($this->workspaceOpener)($request);
    }

    /**
     * A hook run first in each web request (core's StartKitRequest, with or without session-ui), before the session, the signed-in person or any of the
     * host's middleware: beginning the request's memos, so the host's own middleware (a tenant resolver) reads through them too. It must need nothing the
     * rest of `web` sets up.
     */
    public function startRequestUsing(callable $hook): self
    {
        $this->startHooks[] = $hook;

        return $this;
    }

    public function startRequest(Request $request): void
    {
        foreach ($this->startHooks as $hook) {
            $hook($request);
        }
    }

    /** A hook run late in each web request (PrepareKitRequest), once the session has started (the brand's local-only `?brand=` switch, from the composition root). */
    public function beforeRequestUsing(callable $hook): self
    {
        $this->requestHooks[] = $hook;

        return $this;
    }

    public function prepareRequest(Request $request): void
    {
        foreach ($this->requestHooks as $hook) {
            $hook($request);
        }
    }

    /**
     * Who may start a workspace, decided at runtime (`fn (Request $request): bool`), on top of `kit.workspaces.provisioning` = `self_serve` and the host's
     * `/me/workspaces/create` route. Without it, the config rule alone decides. A throwing rule is a no (fail closed).
     */
    public function workspaceCreateUsing(callable $rule): self
    {
        $this->workspaceCreate = $rule;

        return $this;
    }

    /**
     * The app's own workspace setup steps for the dashboard's setup banner (docs/dashboard.md), in place of the welcome flow's workspace steps: `$steps`
     * is `fn (Principal $principal, int $workspaceId): list<ChecklistItem>` (each with its state and an action linking to the app's step), and `$continueUrl`
     * (a string, or `fn (int $workspaceId): string`) is where a manager's Continue setup goes. The person's own steps still come from the welcome flow.
     */
    public function workspaceSetupUsing(callable $steps, string|callable $continueUrl): self
    {
        $this->workspaceSetup = ['steps' => $steps, 'continue' => $continueUrl];

        return $this;
    }

    /** @return array{steps: callable, continue: string|callable}|null the app's workspace setup (workspaceSetupUsing), or null for the welcome flow's */
    public function workspaceSetup(): ?array
    {
        return $this->workspaceSetup;
    }

    /** Whether the host's rule (workspaceCreateUsing) lets this request start a workspace; true without a rule. */
    public function mayCreateWorkspace(\Illuminate\Http\Request $request): bool
    {
        if ($this->workspaceCreate === null) {
            return true;
        }
        try {
            return ($this->workspaceCreate)($request) === true;
        } catch (\Throwable) {
            return false;
        }
    }

    /** The brand's web footer, from the composition root (`Tey\Kit\Brand`), so no feature depends on it. */
    public function webFooterUsing(callable $footer): self
    {
        $this->webFooter = $footer;

        return $this;
    }

    /** @return array{identity: string, credit: string, links: list<array{label: string, url: string}>} */
    public function webFooter(): array
    {
        return $this->webFooter !== null ? ($this->webFooter)() : ['identity' => (string) config('app.name'), 'credit' => '', 'links' => []];
    }

    /** The Inertia component an app renders for its dashboard in place of the kit's empty state. One only. */
    public function dashboardComponent(?string $component = null): self|string|null
    {
        if ($component === null) {
            return $this->dashboard;
        }
        if ($this->dashboard !== null) {
            throw new RuntimeException('A dashboard component is already registered.');
        }
        $this->dashboard = $component;

        return $this;
    }

    private ?Closure $dashboardActions = null;

    /**
     * The kit dashboard's header actions: `fn (Request $request): list<Action>`, called on each dashboard request inside the workspace. They are drawn as any
     * page header's (Page `actions`, headerSplit): one primary, up to two secondaries and the rest under More, in order. One only.
     */
    public function dashboardActions(?Closure $actions = null): self|Closure|null
    {
        if ($actions === null) {
            return $this->dashboardActions;
        }
        if ($this->dashboardActions !== null) {
            throw new RuntimeException('Dashboard actions are already registered.');
        }
        $this->dashboardActions = $actions;

        return $this;
    }

    /** @var list<array{key: string, widget: class-string, order: int, ability: string}> */
    private array $widgets = [];

    /**
     * A dashboard widget: a session-ui `Dashboard\Widget` subclass, shown to a viewer who holds `ability` (and so its capability) in the workspace. Widgets
     * sort by `order` (lower first), then registration. The key is unique and dotted lower case (`kit.activity`, `queue.mine`). An app adds widgets here
     * and never forks the dashboard page.
     *
     * @param  class-string  $widget
     */
    public function widget(string $key, string $widget, int $order = 0, string $ability = 'dashboard.read'): self
    {
        if (! preg_match('/\A[a-z0-9]+(?:[.-][a-z0-9]+)*\z/', $key)) {
            throw new RuntimeException('Invalid widget key: '.$key);
        }
        foreach ($this->widgets as $entry) {
            if ($entry['key'] === $key) {
                throw new RuntimeException('Widget registered twice: '.$key);
            }
        }
        if (! is_subclass_of($widget, 'Tey\Kit\Features\SessionUi\Dashboard\Widget')) {
            throw new RuntimeException('A widget extends Tey\Kit\Features\SessionUi\Dashboard\Widget: '.$widget);
        }
        $this->widgets[] = ['key' => $key, 'widget' => $widget, 'order' => $order, 'ability' => $ability];

        return $this;
    }

    /** @var array<string, array{widget: class-string, order: ?int, ability: ?string}|null> key => its replacement, or null to suppress it */
    private array $widgetOverrides = [];

    /**
     * Put another widget in a registered widget's slot, such as the kit's `kit.activity`: the key stays, `widget` is built in its place, and `order` and
     * `ability` keep the original's unless given. It works whichever registers first; a key no one registers fails when the widgets are read. One
     * replacement per key, and never for a key also suppressed.
     *
     * @param  class-string  $widget
     */
    public function replaceWidget(string $key, string $widget, ?int $order = null, ?string $ability = null): self
    {
        if (array_key_exists($key, $this->widgetOverrides)) {
            throw new RuntimeException('Widget replaced or suppressed twice: '.$key);
        }
        if (! is_subclass_of($widget, 'Tey\Kit\Features\SessionUi\Dashboard\Widget')) {
            throw new RuntimeException('A widget extends Tey\Kit\Features\SessionUi\Dashboard\Widget: '.$widget);
        }
        $this->widgetOverrides[$key] = ['widget' => $widget, 'order' => $order, 'ability' => $ability];

        return $this;
    }

    /** Leave a registered widget off the dashboard, such as the kit's `kit.activity`. A key no one registers is ignored. Never with a replacement. */
    public function withoutWidget(string $key): self
    {
        if (array_key_exists($key, $this->widgetOverrides)) {
            throw new RuntimeException('Widget replaced or suppressed twice: '.$key);
        }
        $this->widgetOverrides[$key] = null;

        return $this;
    }

    /** @var list<array{key: string, provider: class-string, ability: string, label: string, order: int}> */
    private array $searchProviders = [];

    /**
     * A global search provider: a session-ui `Search\SearchProvider` that answers the viewer's query in the current workspace, asked only for a viewer
     * who holds `ability` there (checked by `Access`, so its capability, entitlement and permission apply). `label` heads its group of results. Providers
     * sort by `order`, then registration. The key is unique and dotted lower case (`kit.people`, `app.orders`). The search page, the header palette and
     * the MCP `workspace_search` tool all read the same providers.
     *
     * @param  class-string  $provider
     */
    public function searchProvider(string $key, string $provider, string $ability, string $label, int $order = 0): self
    {
        if (! preg_match('/\A[a-z0-9]+(?:[.-][a-z0-9]+)*\z/', $key)) {
            throw new RuntimeException('Invalid search provider key: '.$key);
        }
        foreach ($this->searchProviders as $entry) {
            if ($entry['key'] === $key) {
                throw new RuntimeException('Search provider registered twice: '.$key);
            }
        }
        if (! is_subclass_of($provider, 'Tey\Kit\Features\SessionUi\Search\SearchProvider')) {
            throw new RuntimeException('A search provider implements Tey\Kit\Features\SessionUi\Search\SearchProvider: '.$provider);
        }
        $this->searchProviders[] = ['key' => $key, 'provider' => $provider, 'ability' => $ability, 'label' => $label, 'order' => $order];

        return $this;
    }

    /** @return list<array{key: string, provider: class-string, ability: string, label: string, order: int}> Sorted by order, then registration. */
    public function searchProviders(): array
    {
        $indexed = array_map(null, array_keys($this->searchProviders), $this->searchProviders);
        usort($indexed, fn (array $a, array $b) => [$a[1]['order'], $a[0]] <=> [$b[1]['order'], $b[0]]);

        return array_column($indexed, 1);
    }

    /** @return list<array{key: string, widget: class-string, order: int, ability: string}> Sorted by order, then registration. */
    public function widgets(): array
    {
        $registered = array_column($this->widgets, 'key');
        foreach ($this->widgetOverrides as $key => $override) {
            if ($override !== null && ! in_array($key, $registered, true)) {
                throw new RuntimeException('Widget replaced but never registered: '.$key);
            }
        }
        $widgets = [];
        foreach ($this->widgets as $entry) {
            if (! array_key_exists($entry['key'], $this->widgetOverrides)) {
                $widgets[] = $entry;
            } elseif (($override = $this->widgetOverrides[$entry['key']]) !== null) {
                $widgets[] = ['key' => $entry['key'], 'widget' => $override['widget'], 'order' => $override['order'] ?? $entry['order'], 'ability' => $override['ability'] ?? $entry['ability']];
            }
        }
        $indexed = array_map(null, array_keys($widgets), $widgets);
        usort($indexed, fn (array $a, array $b) => [$a[1]['order'], $a[0]] <=> [$b[1]['order'], $b[0]]);

        return array_column($indexed, 1);
    }

    /** @var array<string, array{model: class-string, view: callable, label: callable, url: ?callable}> */
    private array $noteSubjects = [];

    /** @var list<callable> */
    private array $noteComposers = [];

    /**
     * A record a note can be about (the notes feature): `alias` is what `kit_notes.subject_type` stores, never a class name. `view(Principal, Model): bool`
     * decides whether the viewer may see the record, and so its notes; `label(Model): string` and `url(Model): ?string` show it on the card. An
     * alias no app registered is refused, so a note on it is never shown.
     *
     * @param  class-string  $model
     */
    public function noteSubject(string $alias, string $model, callable $view, callable $label, ?callable $url = null): self
    {
        if (! preg_match('/\A[a-z0-9]+(?:[-_][a-z0-9]+)*\z/', $alias)) {
            throw new RuntimeException('Invalid note subject alias: '.$alias);
        }
        if (isset($this->noteSubjects[$alias])) {
            throw new RuntimeException('Note subject registered twice: '.$alias);
        }
        $this->noteSubjects[$alias] = ['model' => $model, 'view' => $view, 'label' => $label, 'url' => $url];

        return $this;
    }

    /** @return ?array{model: class-string, view: callable, label: callable, url: ?callable} */
    public function noteSubjectFor(string $alias): ?array
    {
        return $this->noteSubjects[$alias] ?? null;
    }

    /**
     * Adds to the notes composer for the request: `fn (Request): array` returns `options` (extra buttons, `list<array{key, label, icon, url}>`) and an
     * optional `subject_search` URL for a "link to record" picker. Hooks run in registration order; a later key replaces an earlier one.
     */
    public function noteComposer(callable $hook): self
    {
        $this->noteComposers[] = $hook;

        return $this;
    }

    /** @return list<callable> */
    public function noteComposers(): array
    {
        return $this->noteComposers;
    }

    /** Whether the host registered its own renderer with errorPages(). */
    public function hasOwnErrorPage(): bool
    {
        return $this->errorPage !== null;
    }

    public function errorPage(): ?callable
    {
        if ($this->errorPage !== null || $this->defaultErrorPage === null) {
            return $this->errorPage;
        }

        return $this->defaultErrorPageReady === null || ($this->defaultErrorPageReady)() === true ? $this->defaultErrorPage : null;
    }

    public function loadRoutes(): void
    {
        foreach ($this->routes as ['file' => $file, 'group' => $group, 'options' => $options]) {
            $middleware = $group === null ? $options['middleware'] : [$group, ...$options['middleware']];
            if ($middleware === [] && $options['prefix'] === '' && $options['name'] === '') {
                require $file;

                continue;
            }
            Route::middleware($middleware)->prefix($options['prefix'])->name($options['name'])->group($file);
        }
    }

    /** @return list<array{file: string, group: ?string, options: array{prefix: string, middleware: list<string>, name: string}}> */
    public function routeFiles(): array
    {
        return $this->routes;
    }

    /** The capability that gates an ability, or null for an ability no adopted feature declares. */
    public function capabilityFor(string $ability): ?string
    {
        return $this->abilities[$ability] ?? null;
    }

    /**
     * Fails closed at boot: an ability gated on a capability no adopted feature declares would never be defined in Pennant, so it reads false and every
     * route it gates is a 404 for everyone. The same for a permission's capability. Throws naming the ability (or permission), the capability and the feature.
     *
     * @param  array<string, string>  $origins  ability => the feature that mapped it
     */
    public function assertCapabilitiesDeclared(array $origins = []): void
    {
        foreach ($this->abilities as $ability => $capability) {
            if (! in_array($capability, $this->capabilities, true)) {
                throw new RuntimeException('The ability '.$ability.' (from the '.($origins[$ability] ?? 'unknown').' feature) is gated on the capability '.$capability.', which no adopted feature declares. The feature that maps an ability must declare its capability (Registry::capabilities()).');
            }
        }
        foreach ($this->permissions as $name => $declared) {
            if ($declared['capability'] !== null && ! in_array($declared['capability'], $this->capabilities, true)) {
                throw new RuntimeException('The permission '.$name.' is gated on the capability '.$declared['capability'].', which no adopted feature declares. The feature that declares the permission must declare its capability (Registry::capabilities()).');
            }
        }
    }

    /** @return array<string, string> */
    public function abilityMap(): array
    {
        return $this->abilities;
    }

    public function guardConnection(Principal $principal, object $workspace, string $ability): void
    {
        // Fail closed: a delegated principal with no adopted connection feature is refused.
        if ($this->connectionGuard === null) {
            throw new RuntimeException('connection_denied');
        }
        ($this->connectionGuard)($principal, $workspace, $ability);
    }

    /**
     * The MCP tools the app serves: every registered tool `kit.mcp.tools` leaves on, less a ServedBeside tool whose served() says no (one that only
     * makes sense beside another, such as reading queued runs). The server's list, its calls, consent and an app's own index (`/llms.txt`) all read
     * this, so a tool is served exactly when it is listed.
     *
     * @return list<class-string>
     */
    public function mcpTools(): array
    {
        $configured = $this->configuredMcpTools();

        return array_values(array_filter($configured, fn (string $class): bool => ! is_subclass_of($class, ServedBeside::class) || $class::served(array_values(array_diff($configured, [$class])))));
    }

    /**
     * Every registered MCP tool, on or off.
     *
     * @return list<class-string>
     */
    public function registeredTools(): array
    {
        return $this->tools;
    }

    /**
     * Every registered tool `kit.mcp.tools` leaves on, before ServedBeside: what a ServedBeside tool looks at.
     *
     * @return list<class-string>
     */
    public function configuredMcpTools(): array
    {
        // `kit.mcp.tools` turns a tool off by its MCP name (`['workspace_dashboard' => false]`), for an app that serves its own: it is neither listed nor callable.
        $off = array_keys(array_filter((array) config('kit.mcp.tools', []), fn (mixed $on): bool => $on === false));
        if ($off === []) {
            return $this->tools;
        }

        return array_values(array_filter($this->tools, fn (string $class): bool => ! in_array(app($class)->name(), $off, true)));
    }

    /**
     * Every registered module page's and settings section's `icon` is one SectionIcon draws (ICONS), or none. A module page's name outside the list throws,
     * so a typo stops the boot in local and testing. A settings section's only warns (`$warn`) and still draws the generic gear, as before v0.46.1.
     */
    public function checkIcons(?Closure $warn = null): void
    {
        $registered = array_map(fn (array $entry): string => $entry['scope'].'/'.$entry['key'], $this->sections);
        foreach (array_diff(array_keys($this->placements), $registered) as $placed) {
            if ($warn !== null) {
                $warn("Registry::placeSettingsSection() '{$placed}': no settings section registers it, so the placement is ignored.");
            }
        }
        foreach (array_map($this->placed(...), $this->sections) as $entry) {
            if ($entry['icon'] !== null && ! in_array($entry['icon'], self::ICONS, true) && $warn !== null) {
                $warn("Registry::settingsSection() '{$entry['scope']}/{$entry['key']}': unknown icon '{$entry['icon']}', so the landing gives it one its label suggests. SectionIcon draws only Registry::ICONS (docs/settings-section.md).");
            }
        }
        foreach ($this->modulePages as $entry) {
            if ($entry['icon'] !== null && ! in_array($entry['icon'], self::ICONS, true)) {
                throw new RuntimeException("Registry::modulePage() '{$entry['suffix']}': unknown icon '{$entry['icon']}'. SectionIcon draws only Registry::ICONS (docs/shell.md); add it there and in SectionIcon.vue, or pick one of them.");
            }
        }
    }

    /**
     * The module pages' shape, checked once the app has booted (local and testing only). A page nests a module when its suffix is another module's id
     * (one with pages of its own); that module may not nest a third, and a module may not nest itself back (both throw). Each nesting logs a warning naming
     * both modules, so a suffix that only happens to match a module id is seen. A page outside its module's prefix logs a warning unless it nests a
     * module or gives its own `active`.
     */
    public function checkModulePages(Closure $warn): void
    {
        $modules = array_unique(array_column($this->modulePages, 'module'));
        $nested = [];
        foreach ($this->modulePages as $page) {
            if ($page['suffix'] !== $page['module'] && in_array($page['suffix'], $modules, true)) {
                $nested[$page['module']][] = $page['suffix'];
            }
        }
        foreach ($nested as $section => $children) {
            foreach (array_unique($children) as $child) {
                if (isset($nested[$child])) {
                    throw new RuntimeException("Registry::modulePage(): module '{$section}' nests '{$child}', which nests '".implode("', '", $nested[$child])."'; module navigation has two levels at most.");
                }
                $warn("Registry::modulePage(): module '{$section}' nests module '{$child}' through its page '{$child}', so '{$child}''s pages show as a second row of pills. If that is not intended, give the page a suffix that is not a module id.");
                if (in_array(true, array_map(fn (array $page): bool => $page['group'] !== null, $this->modulePages($child)), true)) {
                    $warn("Registry::modulePage(): module '{$child}' is nested in '{$section}', so its pages stay a row of pills: a nested module gets no sidebar, and its `group`s are ignored.");
                }
            }
        }
        foreach ($this->modulePages as $page) {
            ['module' => $module, 'suffix' => $suffix] = $page;
            if ($module !== '' && $page['active'] === null && $suffix !== $module && ! str_starts_with($suffix, $module.'/') && ! in_array($suffix, $nested[$module] ?? [], true)) {
                $warn("Registry::modulePage(): the page '{$suffix}' of module '{$module}' is outside the module's prefix; nest it, e.g. '{$module}/".ltrim($suffix, '/')."', or give it an `active`.");
            }
        }
    }

    /**
     * A module's page width, declared once: its pages' <Page> takes it (through `layout.width`) unless the page sets a width of its own. Without one, a
     * page's width is its own, as before.
     */
    public function moduleWidth(string $module, PageWidth|string $width): self
    {
        $this->moduleWidths[$module] = is_string($width) ? PageWidth::from($width) : $width;

        return $this;
    }

    public function widthOf(string $module): ?PageWidth
    {
        return $this->moduleWidths[$module] ?? null;
    }

    /**
     * A top-level module's own row drawn as pills (`secondary`, PageTabs's variant) on every one of its pages, the dashboard included, instead of
     * underline tabs (the default). A nested module's row is pills regardless. Only `secondary` is accepted.
     */
    public function moduleVariant(string $module, string $variant): self
    {
        if ($variant !== 'secondary') {
            throw new InvalidArgumentException("Registry::moduleVariant(): '{$variant}' is not a row variant; the one choice is 'secondary' (pills). Leave it out for underline tabs.");
        }
        $this->moduleVariants[$module] = 'secondary';

        return $this;
    }

    /** @return ?'secondary' */
    public function variantOf(string $module): ?string
    {
        return $this->moduleVariants[$module] ?? null;
    }

    /** @return list<string> Every module with pages, in registration order. */
    public function modules(): array
    {
        return array_values(array_unique(array_column($this->modulePages, 'module')));
    }

    /** @return list<array{module: string, ability: string, label: string, suffix: string, order: int, active: string|list<string>|null, group: ?string, icon: ?string}> One module's pages, sorted by order, then registration. */
    public function modulePages(string $module): array
    {
        $indexed = array_filter(array_map(null, array_keys($this->modulePages), $this->modulePages), fn (array $entry): bool => $entry[1]['module'] === $module);
        usort($indexed, fn (array $a, array $b) => [$a[1]['order'], $a[0]] <=> [$b[1]['order'], $b[0]]);

        return array_column($indexed, 1);
    }

    /** @return list<array{ability: string, label: string, suffix: string, group: string, order: int, active: string|list<string>|null, slot: string, visible: ?Closure}> Sorted by order, then registration. */
    public function navigationLinks(): array
    {
        $indexed = array_map(null, array_keys($this->navigation), $this->navigation);
        usort($indexed, fn (array $a, array $b) => [$a[1]['order'], $a[0]] <=> [$b[1]['order'], $b[0]]);

        return array_column($indexed, 1);
    }

    /**
     * The scope's settings sections, as placed (placeSettingsSection()), in landing order: by `order`, then registration.
     *
     * @return list<array{scope: string, key: string, label: string, description: string, ability: ?string, group: string, order: int, icon: ?string, placeholder: bool, link: ?string, keywords: list<string>}>
     */
    public function settingsSections(string $scope): array
    {
        $indexed = array_filter(array_map(null, array_keys($this->sections), array_map($this->placed(...), $this->sections)), fn (array $entry): bool => $entry[1]['scope'] === $scope);
        usort($indexed, fn (array $a, array $b) => [$a[1]['order'], $a[0]] <=> [$b[1]['order'], $b[0]]);

        return array_column($indexed, 1);
    }

    /** @return array<string, string> */
    public function tokenScopes(): array
    {
        return $this->scopes;
    }

    /** @return list<string> */
    public function workspaceCapabilities(): array
    {
        return $this->capabilities;
    }

    /** @return list<callable(object): void> */
    public function provisioners(): array
    {
        return $this->provisioners;
    }

    public function status(string $code): ?int
    {
        return $this->statuses[$code] ?? null;
    }

    public function message(string $code): ?string
    {
        return $this->messages[$code] ?? null;
    }
}
