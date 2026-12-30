<?php

namespace Tey\Kit\Features\SessionUi;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Tey\Kit\Features\Core\Data\Breadcrumb;
use Tey\Kit\Features\Core\Data\NavGroup;
use Tey\Kit\Features\Core\Data\NavigationHeader;
use Tey\Kit\Features\Core\Data\NavItem;
use Tey\Kit\Features\Core\Data\PageLayout;
use Tey\Kit\Features\Core\Data\PageWidth;
use Tey\Kit\Features\Core\ErrorPage;
use Tey\Kit\Features\Core\ViewModels\PageLayouts;

/**
 * The layout of a page in the shell: the section navigation (from the registered settings sections, or outside them the active module's pages from
 * Registry::modulePage(), which <Page> draws as its tabs), the heading, the full browser title and the
 * breadcrumb trail (gretel's, mapped once here). Everything is decided on the server for the current request, so a visit always carries the
 * right current item, heading, title and trail, and an empty navigation or trail clears what the previous page showed.
 */
final class SessionUiPageLayouts implements PageLayouts
{
    /** @var (Closure(Breadcrumb, int, Request): ?string)|null */
    private static ?Closure $tooltip = null;

    /**
     * @param  (Closure(Breadcrumb, int, Request): ?string)|null  $callback  a crumb's tooltip: given the crumb, its position (0 is the root) and the request,
     *                                                                      the text to show on hover, or null (or blank) for its label. Null clears it.
     */
    public static function crumbTitleUsing(?Closure $callback): void
    {
        self::$tooltip = $callback;
    }

    public function __construct(private readonly Request $request, private readonly SettingsNav $nav, private readonly PageTitle $titles) {}

    public function layout(string $title, ?string $section, ?NavigationHeader $navigationHeader = null): PageLayout
    {
        $crumbs = $this->crumbs();
        $breadcrumbs = $this->breadcrumbs($crumbs);
        // A page with no trail (a guest page, an error, an ad-hoc page) names itself: its title is the document title's page label. The home page has a
        // trail and shows none, so it keeps its crumb's label.
        if ($crumbs === [] && $title !== '' && ! is_string($this->request->attributes->get('kit.page_title'))) {
            PageTitle::name($title, $this->request);
        }

        $module = $section === null ? (new PageShell)->moduleTabs($this->request) : null;

        return new PageLayout(
            $section === null ? $this->moduleTabs($module) : $this->nav->groups($this->request, $section),
            $title,
            $this->titles->forRequest($this->request),
            $breadcrumbs,
            // Every account page (/me/*) is an escape to the workspace the viewer was in; any other page has a strip only when its ViewModel declares one (a deeper nested resource). No derivation from the trail.
            $navigationHeader ?? (PageShell::isAccount($this->request) ? PageShell::backToWorkspace($this->request) : null),
            isset($module['width']) ? PageWidth::from($module['width']) : null,
        );
    }

    /**
     * The active module's pages (Registry::modulePage()), ability-filtered on the server, as one group named for the module, and a nested module's pages as a second, `nested` group while one of
     * them is current; empty unless one of the module's pages is current. A ViewModel that sets its own navigation (a record's sections) replaces it.
     *
     * @return list<NavGroup>
     */
    private function moduleTabs(?array $module): array
    {
        // No module, or one page and no nested module: a lone tab says nothing the heading doesn't, so no row (the module's width still applies).
        if ($module === null || (count($module['items']) === 1 && ! isset($module['child']))) {
            return [];
        }
        $items = fn (array $items): array => array_map(fn (array $item): NavItem => new NavItem($item['label'], $item['url'], $item['current'], $item['icon'] ?? null), $items);

        // A sidebar module (a page with a `group`): one labelled group per sidebar group, in page order, ungrouped pages first, drawn by <Page> as a sidebar.
        if (! isset($module['child']) && array_filter(array_column($module['items'], 'group')) !== []) {
            $groups = [];
            foreach ($module['items'] as $item) {
                $groups[$item['group'] ?? ''][] = $item;
            }
            if (isset($groups[''])) {
                $groups = ['' => $groups['']] + $groups;
            }

            return array_map(fn (string $label, array $group): NavGroup => new NavGroup($label === '' ? null : $label, $items($group), sidebar: true), array_keys($groups), array_values($groups));
        }

        return [new NavGroup($module['label'], $items($module['items']), variant: $module['variant'] ?? null), ...(isset($module['child']) ? [new NavGroup($module['child']['label'], $items($module['child']['items']), true)] : [])];
    }

    /** @return list<array<string, mixed>> gretel's trail for the page; an error page's is empty: its route's models may never have bound (ErrorPage) */
    private function crumbs(): array
    {
        $route = $this->request->route();
        if ($route === null || ErrorPage::is($this->request) || $route->getName() === null || ! Route::hasMacro('breadcrumbs')) {
            return [];
        }

        return array_values($route->breadcrumbs()->jsonSerialize());
    }

    /**
     * The trail as the page shows it. The root shows once: a home root (the icon) already opens the workspace's root, so a later crumb at that same address (the
     * dashboard under it) is left out, and on the root itself (the dashboard, or the home route that serves it) there is no trail at all, since it is top level.
     *
     * @param  list<array<string, mixed>>  $crumbs
     * @return list<Breadcrumb>
     */
    private function breadcrumbs(array $crumbs): array
    {
        if ($crumbs !== [] && self::isHome((string) $crumbs[0]['url'])) {
            $root = self::path((string) $crumbs[0]['url']);
            $again = array_filter(array_slice($crumbs, 1), fn (array $crumb): bool => self::path((string) $crumb['url']) === $root);
            if (array_filter(count($crumbs) === 1 ? $crumbs : $again, fn (array $crumb): bool => (bool) $crumb['is_current_page']) !== []) {
                return [];
            }
            $crumbs = [$crumbs[0], ...array_values(array_diff_key(array_slice($crumbs, 1), $again))];
        }

        return array_values(array_map(function (array $crumb, int $index): Breadcrumb {
            $breadcrumb = new Breadcrumb((string) $crumb['title'], $crumb['url'], (bool) $crumb['is_current_page'], $index === 0 && self::isHome((string) $crumb['url']));
            $title = self::$tooltip === null ? null : (self::$tooltip)($breadcrumb, $index, $this->request);
            if (is_string($title) && trim($title) !== '' && trim($title) !== $breadcrumb->label) {
                $breadcrumb->title = trim($title);
            }

            return $breadcrumb;
        }, $crumbs, array_keys($crumbs)));
    }

    /** Whether a crumb's URL is the app's or a workspace's root (`/`, `/@slug`): by path, since gretel's URLs are absolute (`https://host/@slug`). */
    public static function isHome(string $url): bool
    {
        return preg_match('#^/(@[^/]+)?$#', self::path($url)) === 1;
    }

    /** A crumb URL's path, without a trailing slash ("/" for the app's root). */
    private static function path(string $url): string
    {
        $path = rtrim((string) parse_url($url, PHP_URL_PATH), '/');

        return $path === '' ? '/' : $path;
    }
}
