<?php

namespace Tey\Kit\Features\SessionUi;

use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use RuntimeException;
use Tey\Concierge\Contracts\Workspace;
use Tey\Kit\Features\Access\Access;
use Tey\Kit\Features\Core\AvatarColor;
use Tey\Kit\Features\Core\Data\Action;
use Tey\Kit\Features\Core\Data\NavigationHeader;
use Tey\Kit\Features\Core\Principal;
use Tey\Kit\Features\Core\Registry;
use Tey\Kit\Features\Core\RequestMemo;
use Tey\Kit\Features\Core\Users;
use Tey\Kit\Features\SessionUi\Data\FocusShellData;
use Tey\Kit\Features\SessionUi\Data\GuestShellData;
use Tey\Kit\Features\SessionUi\Search\Searches;
use Tey\Kit\Features\Shell\Data\ShellData;
use Tey\Kit\Features\Shell\PlainShell;
use Tey\Kit\Features\Shell\ShellSource;
use Tey\Kit\Features\Workspaces\MemberWorkspaces;
use Tey\Kit\Features\Workspaces\Workspaces;
use Tey\Kit\Features\Workspaces\WorkspaceChooser;
use Tey\Kit\Features\Workspaces\WorkspaceUrl;

final class PageShell implements ShellSource
{
    /** The app shell for a signed-in viewer; a guest gets the GuestShell: the product and the footer, nothing about a viewer, a workspace or what they may do. */
    /**
     * The workspaces the viewer can open, in the switcher's shape (empty for a guest): each one's id, name and slug, and whether it is the one being viewed.
     * No url since 0.23: the page each opens on is landings(), by id.
     *
     * @return list<array{id: int, name: string, slug: string, current: bool}>
     */
    public function choices(Request $request): array
    {
        $this->forRequest($request);

        return $request->attributes->get('kit.shell_choices', []);
    }

    /**
     * The page each of the viewer's workspaces opens on, by id: its first page they may open there, or null when there is none (unavailable). What the switcher
     * loads when it opens (SwitcherController), and the workspace list's links. Each is decided inside its own workspace, link by link, as the shell decides the
     * workspace it names; empty for a guest, a focus page or a viewer without a switcher.
     *
     * @return array<int, ?string>
     */
    public function landings(Request $request): array
    {
        $user = $request->user('web');
        if (! Users::is($user) || app(Registry::class)->isFocusRoute($request->route()?->getName()) || ! self::switches($user)) {
            return [];
        }
        $landings = [];
        foreach (MemberWorkspaces::workspaces($user) as $workspace) {
            $landings[(int) $workspace->id] = self::landing($this->allowed($request, $user, $workspace));
        }

        return $landings;
    }

    /** An account page (/me/*): outside any workspace, so the bar shows the account, not a workspace. The server decides; the client renders `shell.mode`. */
    public static function isAccount(Request $request): bool
    {
        $name = (string) $request->route()?->getName();

        return str_starts_with($name, 'me.') || $name === 'workspaces.index';
    }

    /** Up one level from an account page: back to the last-used workspace, named for it. Null without one. */
    public static function backToWorkspace(Request $request): ?NavigationHeader
    {
        if (! app(Registry::class)->adopts('workspaces')) {
            return null;
        }
        $lastId = WorkspaceUrl::currentMemberId($request);
        $shell = app(self::class)->forRequest($request);
        $last = $lastId !== null && $shell instanceof ShellData && ($shell->workspace['id'] ?? null) === $lastId ? $shell->workspace : null;

        return $last === null || $last['url'] === null ? null : new NavigationHeader('Back to '.$last['name'], $last['url']);
    }

    public function forRequest(Request $request): ShellData|GuestShellData|FocusShellData
    {
        $user = $request->user('web');
        // Home is the kit's home (kit.home) for guests too: a public page's logo must not send a guest through /me/workspaces to /login.
        $home = Landing::to((string) config('kit.home', '/'));
        $links = ['home' => $home, 'switcher' => Landing::to('/me/workspaces'), 'sign_in' => '/login', 'sign_out' => null];
        // The platform's identity: APP_NAME and its logomark. The workspace is separate (`switcher.current`) and never the mark.
        $product = ['name' => (string) config('app.name'), 'url' => $home, 'logomark' => PlainShell::logomark(), 'logomark_dark' => config('kit.brand.logomark_dark') ?: null, 'logomark_bar' => config('kit.brand.logomark_bar') ?: null, 'wordmark' => config('kit.brand.wordmark') ?: null, 'wordmark_dark' => config('kit.brand.wordmark_dark') ?: null, 'lockup' => (bool) config('kit.brand.lockup'), 'lockup_image' => is_string($lockup = config('kit.brand.lockup')) && str_contains($lockup, '/') ? $lockup : null];
        if (! Users::is($user)) {
            return new GuestShellData($product, app(Registry::class)->webFooter());
        }
        // Signed in, home is the kit's home (kit.home): its resolver sends the person to the workspace they last used, else the workspace list.
        $links['home'] = $product['url'] = Landing::to((string) config('kit.home', '/'));
        if (app(Registry::class)->isFocusRoute($request->route()?->getName())) {
            return $this->focus($request, $user, $product);
        }
        $links['sign_out'] = '/logout';
        // The lockup's scope (kit.brand.lockup_scope): `guest` (the default) keeps the signed-in bar to the mark, so a long workspace name always has room.
        $product['lockup'] = (bool) config('kit.brand.lockup') && config('kit.brand.lockup_scope', 'guest') === 'everywhere';
        $choices = [];
        $current = null;
        $slots = ['primary' => [], 'user-menu' => []];
        // Without workspaces (session-ui on a core and shell host) there is no workspace to name, switch or navigate: the bar is the product and the account.
        if (self::switches($user)) {
            // Only the viewer's own active memberships, in one query: never every workspace. The switcher lists them by name; which page each opens on is
            // decided for the workspace the bar names (below), and for the others only when the switcher opens (landings()), so a page costs the same with any number.
            foreach (MemberWorkspaces::workspaces($user) as $workspace) {
                $isCurrent = self::viewedWorkspace($request) === (string) $workspace->id;
                $choices[] = ['id' => (int) $workspace->id, 'name' => $workspace->name, 'slug' => (string) $workspace->slug, 'current' => $isCurrent];
                if ($isCurrent) {
                    $current = ['id' => (int) $workspace->id, 'name' => $workspace->name];
                }
            }
        }
        $request->attributes->set('kit.shell_choices', $choices);
        // The workspace is always named in the bar: the current one, or the only one there is. The switcher exists only with two or more.
        $lastId = $current !== null ? $current['id'] : ($choices === [] ? null : WorkspaceUrl::currentMemberId($request));
        $named = ($lastId !== null ? collect($choices)->firstWhere('id', $lastId) : null) ?? (count($choices) === 1 ? $choices[0] : null);
        $workspace = null;
        if ($named !== null) {
            // Its pages are decided inside it; the current one's are the bar's navigation.
            $allowed = $this->allowed($request, $user, MemberWorkspaces::workspace($named['id'], $user));
            if ($named['current']) {
                $slots = self::placeSettings($allowed, config('kit.shell.settings_link', 'primary'));
            }
            $workspace = ['id' => $named['id'], 'name' => $named['name'], 'url' => self::landing($allowed), 'settings' => $allowed['settings'] === null ? null : new Action('Workspace settings', $allowed['settings'], 'get'), 'all' => new Action('All workspaces', $links['switcher'], 'get'), 'leave' => $this->leave($user, (int) $named['id'], $named['name']), 'create' => WorkspaceChooser::createAction('New workspace')];
        }
        // Without workspaces (a core and shell host, session-ui for sign-in): the app's own pages from Registry::navigation(), at the root, each shown while the
        // viewer passes its ability as a Laravel Gate ability (undefined abilities deny: fail closed). `user-menu` links join the account menu.
        if (! app(Registry::class)->adopts('workspaces')) {
            $slots = $this->rootNavigation($request, $user) + $slots;
        }
        $identity = ['name' => $user->name, 'email' => $user->email, 'initials' => $this->initials((string) $user->name), 'avatar_url' => ($avatar = Avatars::urls((int) $user->getKey()))['url'] ?? null, 'avatar_url_2x' => $avatar['url_2x'] ?? null, 'avatar_color' => AvatarColor::of($user), 'items' => [...(app(Registry::class)->adopts('workspaces') ? ($slots['settings-menu'] ?? []) : $slots['user-menu']), ...$this->accountItems($user, $request)]];

        $account = self::isAccount($request);

        return new ShellData(['label' => 'Your account', 'url' => Landing::to('/me'), 'current' => $account], $product, $workspace, $choices === [] ? null : ['current' => $current, 'choices' => $choices, 'landings' => '/me/switcher'], $slots['primary'], $identity, $links, app(Registry::class)->webFooter(), subNavigation: $slots['module'] ?? null, search: $slots['search'] ?? null);
    }

    /**
     * The SubNav of the active module: the allowed primary link that is current, or whose own page is current (Registry::modulePage()).
     * Its pages the viewer may open, in order; when several match the path, only the most specific (longest suffix) is current, and none
     * is made current when none matches. Null without an active module, or when the viewer may open none of its pages.
     *
     * @param  list<array{label: string, suffix: string, current: bool}>  $primary  the allowed primary links, in order
     * @param  Closure(string): bool  $may  whether the viewer holds an ability
     * @param  Closure(array): string  $url  a page's URL
     * @param  Closure(array): bool  $current  whether a page's `active` pattern matches the path
     * @return ?array{label: string, items: list<array{label: string, url: string, current: bool}>, child?: array{label: string, items: list<array{label: string, url: string, current: bool}>}}
     */
    public static function moduleNavigation(Registry $registry, array $primary, Closure $may, Closure $url, Closure $current): ?array
    {
        foreach ($primary as $link) {
            $row = self::moduleRow($registry, $link['suffix'], $may, $url, $current, true);
            if (! $link['current'] && $row['match'] === null) {
                continue;
            }
            if ($row['items'] === []) {
                // A current primary link with no module pages at all (an `active` that covers another module's pages, Admin over billing/*): the module
                // those pages belong to may still draw its own row, below. One whose pages the viewer may not open draws none (abilities are inherited).
                if ($registry->modulePages($link['suffix']) === []) {
                    break;
                }

                return null;
            }

            return self::withWidth($registry, $link['suffix'], ['label' => $link['label'], 'items' => $row['items']] + ($row['child'] === null ? [] : ['child' => $row['child']]));
        }

        // No primary link is current: a module with no primary link of its own (reached from a landing or a breakout page) is current when one of its pages
        // matches, through its prefix or its own `active`. The most specific match wins; a module nested in a section with a primary link was handled above.
        // Every primary link counts, allowed or not: a module behind a primary link the viewer may not open stays hidden, as before.
        $linked = [...array_column($primary, 'suffix'), ...array_column(array_filter($registry->navigationLinks(), fn (array $link): bool => $link['slot'] === 'primary'), 'suffix')];
        $best = null;
        foreach ($registry->modules() as $module) {
            if (in_array($module, $linked, true)) {
                continue;
            }
            $row = self::moduleRow($registry, $module, $may, $url, $current, true);
            if ($row['match'] !== null && $row['items'] !== [] && ($best === null || $row['match'] > $best['row']['match'])) {
                $best = ['module' => $module, 'row' => $row];
            }
        }
        if ($best === null) {
            return null;
        }
        $own = array_values(array_filter($registry->modulePages($best['module']), fn (array $page): bool => $page['suffix'] === $best['module']));
        $label = $own[0]['label'] ?? Str::headline($best['module']);

        return self::withWidth($registry, $best['module'], ['label' => $label, 'items' => $best['row']['items']] + ($best['row']['child'] === null ? [] : ['child' => $best['row']['child']]));
    }

    /**
     * One module's tab row. A page whose suffix is another module's id (at the first level only) is that module's tab: it matches through its own pages,
     * so it beats a plain page only when one of them matched, and the viewer sees it only with its ability (the section's, gating everything under it)
     * and at least one of its pages they may open. The most specific match (longest suffix) is the one current tab; the current nested module is `child`.
     *
     * @return array{items: list<array{label: string, url: string, current: bool}>, match: ?int, child: ?array{label: string, items: list<array{label: string, url: string, current: bool}>}}
     */
    /**
     * The current module's declared width (Registry::moduleWidth()), the nested module's when one of its pages is current, else the section's; with none
     * declared the module is returned as it was, and the child's module id, which only picks the width, is dropped.
     */
    private static function withWidth(Registry $registry, string $module, array $navigation): array
    {
        $width = isset($navigation['child']) ? ($registry->widthOf($navigation['child']['module']) ?? $registry->widthOf($module)) : $registry->widthOf($module);
        if (isset($navigation['child'])) {
            unset($navigation['child']['module']);
        }

        // A top-level module that opts into pills (Registry::moduleVariant()) carries it for its own row.
        $navigation += $registry->variantOf($module) === null ? [] : ['variant' => $registry->variantOf($module)];

        return $width === null ? $navigation : $navigation + ['width' => $width->value];
    }

    private static function moduleRow(Registry $registry, string $module, Closure $may, Closure $url, Closure $current, bool $nest): array
    {
        $pages = $registry->modulePages($module);
        $rows = [];
        $best = null;
        $length = null;
        foreach ($pages as $index => $page) {
            $matched = null;
            if ($nest && $page['suffix'] !== $module && $registry->modulePages($page['suffix']) !== []) {
                $rows[$index] = self::moduleRow($registry, $page['suffix'], $may, $url, $current, false);
                $matched = $rows[$index]['match'];
            } elseif ($current($page)) {
                $matched = strlen($page['suffix']);
            }
            if ($matched !== null && ($length === null || $matched > $length)) {
                [$best, $length] = [$index, $matched];
            }
        }
        $items = [];
        $child = null;
        foreach ($pages as $index => $page) {
            if (! $may($page['ability']) || (isset($rows[$index]) && $rows[$index]['items'] === [])) {
                continue;
            }
            $items[] = ['label' => $page['label'], 'url' => $url($page), 'current' => $index === $best] + ($nest && $page['group'] !== null ? ['group' => $page['group']] : []) + ($page['icon'] !== null ? ['icon' => $page['icon']] : []);
            if ($index === $best && isset($rows[$index])) {
                $child = ['label' => $page['label'], 'items' => $rows[$index]['items'], 'module' => $page['suffix']];
            }
        }

        return ['items' => $items, 'match' => $length, 'child' => $child];
    }

    /**
     * The active module's pages as the page's own tabs (`layout.navigation`, filled by SessionUiPageLayouts), for the workspace being viewed only: the pages
     * the viewer may open (an ability they lack leaves its page out of the props entirely), in order, one marked current. Null unless one of the module's
     * pages is current, so a record page under a module (no page of it current) gets none and keeps its own tabs; null outside a workspace.
     *
     * @return ?array{label: string, items: list<array{label: string, url: string, current: bool}>}
     */
    public function moduleTabs(Request $request): ?array
    {
        $user = $request->user('web');
        $id = self::viewedWorkspace($request);
        if (! Users::is($user) || $id === '' || ! app(Registry::class)->adopts('workspaces') || app(Registry::class)->isFocusRoute($request->route()?->getName()) || ! RequestMemo::account($user)->isActive() || ! $user->conciergeHasVerifiedEmail()) {
            return null;
        }
        foreach (MemberWorkspaces::workspaces($user) as $workspace) {
            if ((string) $workspace->id !== $id) {
                continue;
            }

            $module = Workspaces::run($workspace, function () use ($workspace, $user, $request): ?array {
                $primary = [];
                foreach (app(Registry::class)->navigationLinks() as $link) {
                    if ($link['slot'] === 'primary' && $this->shows($user, $workspace, $link)) {
                        $primary[] = ['label' => $link['label'], 'suffix' => $link['suffix'], 'current' => $this->active($request, $workspace, $link)];
                    }
                }

                return self::moduleNavigation(app(Registry::class), $primary, fn (string $ability): bool => $this->may($user, $ability), fn (array $page): string => WorkspaceUrl::to($workspace, $page['suffix'], null, $request), fn (array $page): bool => $this->active($request, $workspace, $page));
            });

            return $module !== null && in_array(true, array_column($module['items'], 'current'), true) ? $module : null;
        }

        return null;
    }

    /**
     * What the viewer may open in one of their workspaces, decided inside it (Workspaces::run: its tenant, Concierge context and permission team), link by
     * link through Access::authorize(): the primary and user-menu links, Settings (one link, when they can open any section), and, for the workspace being
     * viewed only, the active module's SubNav and global search.
     *
     * @return array{primary: list<array{label: string, url: string, current: bool, group: string}>, user-menu: list<array{label: string, url: string, current: bool, group: string}>, settings: ?string, module: ?array, search: ?array}
     */
    private function allowed(Request $request, object $user, Workspace $workspace): array
    {
        return Workspaces::run($workspace, function () use ($workspace, $user, $request): array {
            $allowed = ['primary' => [], 'user-menu' => [], 'settings' => null, 'module' => null, 'search' => null];
            $primary = [];
            foreach (app(Registry::class)->navigationLinks() as $link) {
                if ($this->shows($user, $workspace, $link)) {
                    $url = WorkspaceUrl::to($workspace, $link['suffix'], null, $request);
                    $allowed[$link['slot']][] = ['label' => $link['label'], 'url' => $url, 'current' => $this->active($request, $workspace, $link), 'group' => $link['group']];
                    if ($link['slot'] === 'primary') {
                        $primary[] = ['label' => $link['label'], 'suffix' => $link['suffix'], 'current' => end($allowed['primary'])['current']];
                    }
                }
            }
            // The SubNav, for the workspace being viewed only: the active module's pages the viewer may open.
            if (self::viewedWorkspace($request) === (string) $workspace->id) {
                $allowed['module'] = self::moduleNavigation(app(Registry::class), $primary, fn (string $ability): bool => $this->may($user, $ability), fn (array $page): string => WorkspaceUrl::to($workspace, $page['suffix'], null, $request), fn (array $page): bool => $this->active($request, $workspace, $page));
                // A section is current whenever one of its pages is, including a page matched only through its own `active` (Admin › Settings on settings/*).
                // A module with no primary link of its own whose row holds a primary link's page as a sibling pill (the dashboard among HC's Home pills,
                // #1878) makes that link current, unless another one already is.
                if ($allowed['module'] !== null && in_array(true, array_column($allowed['module']['items'], 'current'), true)) {
                    $sibling = in_array(true, array_column($allowed['primary'], 'current'), true) ? [] : array_column($allowed['module']['items'], 'url');
                    foreach ($allowed['primary'] as $index => $link) {
                        if ($link['label'] === $allowed['module']['label'] || in_array($link['url'], $sibling, true)) {
                            $allowed['primary'][$index]['current'] = true;
                            break;
                        }
                    }
                }
            }

            // Global search, for the workspace being viewed only, while the viewer may search it (workspace.search on).
            if (self::viewedWorkspace($request) === (string) $workspace->id && $this->may($user, Searches::ABILITY)) {
                $allowed['search'] = ['url' => WorkspaceUrl::to($workspace, 'search', 'session-ui', $request), 'label' => 'Search', 'placeholder' => 'Search '.$workspace->name];
            }

            // Settings is one link, to the landing page, when the user can open any of its sections.
            if (SettingsSections::visible('workspace', $workspace, new Principal((int) $user->id), $request) !== []) {
                $allowed['settings'] = WorkspaceUrl::to($workspace, 'settings', null, $request);
                $allowed['primary'][] = ['label' => 'Settings', 'url' => WorkspaceUrl::to($workspace, 'settings', null, $request), 'current' => $this->active($request, $workspace, ['suffix' => 'settings', 'active' => null]), 'group' => 'workspace'];
            }

            return $allowed;
        });
    }

    /**
     * Where the bar shows the workspace's Settings link (`kit.shell.settings_link`): `primary` (the default) among the pages, `menu` in the account menu, or
     * false nowhere, for an app that places Settings itself (a module tab, say). Only the link moves: the landing, the switcher's "Workspace settings" and the
     * settings routes are unchanged.
     *
     * @param  array{primary: list<array{label: string, url: string, current: bool, group: string}>, settings: ?string}  $allowed
     */
    public static function placeSettings(array $allowed, mixed $placement): array
    {
        if ($placement === 'primary' || $allowed['settings'] === null) {
            return $allowed;
        }
        if (! in_array($placement, ['menu', false], true)) {
            throw new RuntimeException("kit.shell.settings_link must be 'primary', 'menu' or false.");
        }
        $settings = array_values(array_filter($allowed['primary'], fn (array $link): bool => $link['group'] === 'workspace' && $link['url'] === $allowed['settings']));
        $allowed['primary'] = array_values(array_filter($allowed['primary'], fn (array $link): bool => ! ($link['group'] === 'workspace' && $link['url'] === $allowed['settings'])));
        if ($placement === 'menu') {
            $allowed['settings-menu'] = $settings;
        }

        return $allowed;
    }

    /** Landing in a workspace means its first primary page (else its first user-menu page); null when the viewer may open none. */
    private static function landing(array $allowed): ?string
    {
        return ($allowed['primary'][0] ?? $allowed['user-menu'][0] ?? null)['url'] ?? null;
    }

    /** Whether the bar names, switches and navigates the viewer's workspaces: with workspaces, for an active account with a verified email. */
    private static function switches(object $user): bool
    {
        return app(Registry::class)->adopts('workspaces') && RequestMemo::account($user)->isActive() && $user->conciergeHasVerifiedEmail();
    }

    /**
     * Whether a navigation link is in the viewer's menu here: they hold its ability, and its `visible` callback, if any, returns true for them and this workspace.
     *
     * @param  array{ability: string, visible: ?Closure}  $link
     */
    private function shows(object $user, Workspace $workspace, array $link): bool
    {
        return $this->may($user, $link['ability']) && ($link['visible'] === null || ($link['visible'])($user, $workspace) === true);
    }

    /** Whether the viewer holds the ability here; the refusals a navigation link can meet hide it, anything else is an error. */
    private function may(object $user, string $ability): bool
    {
        try {
            app(Access::class)->authorize(new Principal((int) $user->id), $ability);

            return true;
        } catch (RuntimeException $exception) {
            if (! in_array($exception->getMessage(), ['workspace_not_found', 'account_inactive', 'verification_required', 'admission_required', 'workspace_deleting', 'permission_denied', 'capability_unavailable', 'entitlement_unavailable', 'entitlement_required'], true)) {
                throw $exception;
            }

            return false;
        }
    }

    /** The shell of a flow outside a workspace: the product, the account cluster and the page's step. No switcher, navigation, breadcrumbs or footer. */
    private function focus(Request $request, object $user, array $product): FocusShellData
    {
        $avatar = Avatars::urls((int) $user->getKey());

        return new FocusShellData($product, ['name' => (string) $user->name, 'email' => (string) $user->email, 'initials' => $this->initials((string) $user->name), 'avatar_url' => $avatar['url'] ?? null, 'avatar_url_2x' => $avatar['url_2x'] ?? null, 'avatar_color' => AvatarColor::of($user)], ['sign_out' => '/logout', 'switch_account' => '/switch-account'], FocusStep::of($request));
    }

    /**
     * The registered navigation for a host without workspaces: root-relative URLs (`/<suffix>`), current by the same `active` rules as in a workspace, each
     * allowed by the Gate.
     *
     * @return array{primary: list<array{label: string, url: string, current: bool, group: string}>, user-menu: list<array{label: string, url: string, current: bool, group: string}>}
     */
    private function rootNavigation(Request $request, object $user): array
    {
        $slots = ['primary' => [], 'user-menu' => []];
        $path = trim($request->decodedPath(), '/');
        foreach (app(Registry::class)->navigationLinks() as $link) {
            // A `visible` callback is asked with a workspace, and there is none here: the link is hidden (fail closed).
            if ($link['visible'] !== null || ! Gate::forUser($user)->allows($link['ability'])) {
                continue;
            }
            $slots[$link['slot']][] = ['label' => $link['label'], 'url' => '/'.ltrim($link['suffix'], '/'), 'current' => self::matches($link, $path, $request->route()?->getName()), 'group' => $link['group']];
        }

        return $slots;
    }

    /** The account menu's one link, from the server: Account settings (the profile; the other personal sections are in the /me sidebar). */
    private function accountItems(object $user, Request $request): array
    {
        $path = '/'.trim($request->path(), '/');

        // Without workspace-ui (auth-only) there are no account pages to link to, unless the host turned session-ui's account home on.
        return SessionUiRoutes::accountPages() ? [['label' => 'Account settings', 'url' => '/me/profile', 'current' => $path === '/me/profile', 'group' => 'account']] : [];
    }

    /** Leave the named workspace, with a confirmation: only for a member who is not its owner (the owner transfers first), so it is absent, never greyed out. */
    private function leave(object $user, int $workspaceId, string $name): ?Action
    {
        $workspace = MemberWorkspaces::workspace($workspaceId, $user);
        $membership = $workspace === null ? null : RequestMemo::membership($user, $workspace);
        if ($membership === null || RequestMemo::owns($membership)) {
            return null;
        }

        return new Action('Leave workspace', '/me/workspaces/'.$workspace->slug.'/membership', 'delete', confirm: ['title' => 'Leave '.$name.'?', 'description' => 'You lose access straight away. An admin can invite you again.', 'label' => 'Leave workspace']);
    }

    /**
     * The id of the workspace the page is in, '' outside one. ResolveWorkspace sets the route's `workspace` to the id; a host that binds the Workspace model
     * (Route::model, SubstituteBindings after it) makes it the model, whose string is its JSON, so the model gives its key.
     */
    private static function viewedWorkspace(Request $request): string
    {
        $workspace = $request->route('workspace');

        return (string) ($workspace instanceof Model ? $workspace->getKey() : $workspace);
    }

    /** @param array{suffix: string, active: string|list<string>|null} $link */
    private function active(Request $request, Workspace $workspace, array $link): bool
    {
        if (self::viewedWorkspace($request) !== (string) $workspace->id) {
            return false;
        }
        // The page's path under the workspace: past the `@slug` segment in the full form, as is in the short form.
        $path = $request->decodedPath();
        $path = str_starts_with($path, '@') ? (str_contains($path, '/') ? Str::after($path, '/') : '') : ($path === '/' ? '' : $path);

        return self::matches($link, $path, $request->route()?->getName());
    }

    /**
     * Whether a link is current on a path under the workspace and a route name. `active` is one pattern, or a list of them (current when any matches); an entry
     * `route:<pattern>` matches the route's name, any other entry the path (`''` the workspace root only). With no `active` it is the suffix and everything below it.
     *
     * @param  array{suffix: string, active: string|list<string>|null}  $link
     */
    public static function matches(array $link, string $path, ?string $routeName = null): bool
    {
        if ($link['active'] === null && $link['suffix'] === '') {
            return $path === '';
        }
        $entries = $link['active'] === null ? [$link['suffix'], $link['suffix'].'/*'] : (array) $link['active'];
        foreach ($entries as $entry) {
            if (str_starts_with($entry, 'route:')) {
                if ($routeName !== null && Str::is(substr($entry, 6), $routeName)) {
                    return true;
                }
            } elseif ($entry === '' ? $path === '' : Str::is($entry, $path)) {
                return true;
            }
        }

        return false;
    }

    public function initials(string $name): string
    {
        $parts = preg_split('/\s+/', trim($name), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return mb_strtoupper(count($parts) > 1 ? mb_substr($parts[0], 0, 1).mb_substr($parts[count($parts) - 1], 0, 1) : mb_substr($parts[0] ?? '?', 0, 2));
    }
}
