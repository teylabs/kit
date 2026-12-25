<?php

// The shell feature: its core-only boundary, the ShellData contract and its aliases, the SubNav's server selection, and the stub contracts of the bar slot, SubNav and GuestShell.
use Tey\Kit\Blueprint;
use Tey\Kit\Features\Core\Registry;
use Tey\Kit\Features\SessionUi\PageShell;
use Tey\Kit\Features\Shell\Data\ShellData;
use Tey\Kit\Features\Shell\Data\ShellKind;

$loader = require $argv[1];
$loader->addPsr4('Tey\\Kit\\', dirname(__DIR__).'/src', true);

const STUBS = __DIR__.'/../resources/features/shell/pages/Workspace';

function shellCheck(bool $ok, string $message): void
{
    if (! $ok) {
        throw new RuntimeException($message);
    }
    echo 'PASS '.$message."\n";
}
function stub(string $path): string
{
    return file_get_contents(STUBS.'/'.$path.'.vue.stub');
}
/** A stub's code with its comments removed, for checks about what the code uses rather than what its comments say. */
function code(string $source): string
{
    return preg_replace(['#/\*.*?\*/#s', '#^\s*//.*$#m', '#<!--.*?-->#s'], '', $source);
}

try {
    // The boundary: shell needs core only, and a core+shell host gets the shell and core's files and nothing of the session.
    $manifest = json_decode(file_get_contents(__DIR__.'/../resources/features/shell/feature.json'), true, flags: JSON_THROW_ON_ERROR);
    shellCheck($manifest['requires']['features'] === ['core'] && array_keys($manifest['requires']['packages']) === ['inertiajs/inertia-laravel', 'spatie/laravel-data'], 'shell requires core and no session, workspace or access package');
    $core = Blueprint::features(['core'])->snapshot();
    $shell = Blueprint::features(['core', 'shell'])->snapshot();
    $added = array_keys(array_diff_key($shell['files'], $core['files']));
    shellCheck($added !== [] && array_filter($added, fn (string $path): bool => ! str_starts_with($path, 'resources/js/pages/Workspace/Layout.vue') && ! str_starts_with($path, 'resources/js/pages/Workspace/Partials/') && $path !== 'resources/js/pages/Public/Markdown/Page.vue' && $path !== 'resources/js/pages/Workspace/Notifications/Page.vue' && $path !== 'resources/js/types/kit-shell.d.ts') === [], 'core+shell adds only the shell\'s layout, partials (PublicShell and PublicMeta among them), the public Markdown page, the notifications page and type aliases ('.count($added).' files)');
    $requirements = implode(' ', array_keys($shell['manifest']['requirements']));
    shellCheck(! preg_match('/concierge|pennant|fortify|multitenancy|permission/', $requirements), 'core+shell needs no Concierge, Pennant, Fortify, multitenancy or permission package');
    $session = json_decode(file_get_contents(__DIR__.'/../resources/features/session-ui/feature.json'), true, flags: JSON_THROW_ON_ERROR);
    shellCheck(in_array('shell', $session['requires']['features'], true) && array_filter($session['owns'], fn (string $owned): bool => str_starts_with($owned, 'resources/js/pages/Workspace/Layout.vue') || str_starts_with($owned, 'resources/js/pages/Workspace/Partials')) === [], 'session-ui requires shell and owns none of its files');
    shellCheck(Blueprint::features(['core', 'workspaces', 'access', 'shell', 'session-ui'])->selection() === ['core', 'workspaces', 'access', 'shell', 'session-ui'], 'session-ui composes with shell');
    foreach ($shell['files'] as $path => $bytes) {
        if (str_starts_with($path, 'resources/js/pages/Workspace/')) {
            shellCheck(! str_contains($bytes, 'SessionUi') && ! preg_match('/[\'"]\/(login|logout|me)\b|route\(/', $bytes), $path.' names no session-ui type and no auth route');
        }
    }

    // ShellData: the shell's contract, the SubNav descriptor optional, the old names aliases.
    $data = new ShellData(['label' => 'Your account', 'url' => '/me', 'current' => false], ['name' => 'P', 'url' => '/', 'logomark' => null], null, null, [], null, ['home' => '/', 'switcher' => '/', 'sign_in' => '/login', 'sign_out' => null], ['identity' => 'P', 'credit' => '', 'links' => []]);
    $last = array_slice((new ReflectionMethod(ShellData::class, '__construct'))->getParameters(), -1)[0];
    shellCheck($data->subNavigation === null && $data->search === null && $data->kind === ShellKind::App && $last->getName() === 'search' && $last->allowsNull() && $last->getDefaultValue() === null && $last->isPromoted(), 'ShellData ends with promoted, nullable subNavigation and search that default to null, so existing callers are unchanged');
    shellCheck(Tey\Kit\Features\SessionUi\Data\ShellData::class !== ShellData::class && (new ReflectionClass(Tey\Kit\Features\SessionUi\Data\ShellData::class))->getName() === ShellData::class && Tey\Kit\Features\SessionUi\Data\ShellKind::App === ShellKind::App, 'the session-ui names alias the shell\'s ShellData and ShellKind');
    $aliases = file_get_contents(__DIR__.'/../resources/features/shell/types/kit-shell.d.ts.stub');
    shellCheck(str_contains($aliases, 'declare namespace Tey.Kit.Features.SessionUi.Data') && str_contains($aliases, 'export type ShellData = Tey.Kit.Features.Shell.Data.ShellData;') && str_contains($aliases, 'export type ShellKind = Tey.Kit.Features.Shell.Data.ShellKind;') && ! preg_match('/^\s*(import|export)\s/m', str_replace(['    export type'], '', $aliases)), 'the type aliases are a global declaration a host\'s generated types merge with');

    // The SubNav's server selection: the active module, its allowed pages in order, one current or none.
    $registry = (new Registry)
        ->modulePage('orders', 'orders.read', 'Invoices', 'orders/invoices', order: 5)
        ->modulePage('orders', 'orders.read', 'Overview', 'orders', order: 0, active: 'orders')
        ->modulePage('orders', 'orders.write', 'Open orders', 'orders/open', order: 1)
        ->modulePage('orders', 'orders.read', 'Returns', 'orders/returns', order: 1)
        ->modulePage('customers', 'customers.read', 'All customers', 'customers');
    $primary = [['label' => 'Dashboard', 'suffix' => '', 'current' => false], ['label' => 'Orders', 'suffix' => 'orders', 'current' => true], ['label' => 'Customers', 'suffix' => 'customers', 'current' => false]];
    $may = fn (string $ability): bool => $ability !== 'orders.write';
    $url = fn (array $page): string => '/@acme/'.$page['suffix'];
    $at = fn (string $path): Closure => fn (array $page): bool => PageShell::matches($page, $path);
    $nav = PageShell::moduleNavigation($registry, $primary, $may, $url, $at('orders/invoices'));
    shellCheck($nav !== null && $nav['label'] === 'Orders' && array_column($nav['items'], 'label') === ['Overview', 'Returns', 'Invoices'], 'the active module\'s pages, in order then registration, without the forbidden one or another module\'s');
    shellCheck(array_column($nav['items'], 'current') === [false, false, true] && $nav['items'][2]['url'] === '/@acme/orders/invoices', 'the page the path is on is the one current page, with its server URL');
    $nested = (new Registry)->modulePage('orders', 'orders.read', 'Overview', 'orders')->modulePage('orders', 'orders.read', 'Invoices', 'orders/invoices');
    shellCheck(array_column(PageShell::moduleNavigation($nested, $primary, $may, $url, $at('orders/invoices/7'))['items'], 'current') === [false, true], 'when several pages match the path, only the most specific is current');
    shellCheck(array_column(PageShell::moduleNavigation($registry, $primary, $may, $url, $at('orders-report'))['items'], 'current') === [false, false, false], 'a current module with no matching page marks none current, never the first');
    $offModule = [['label' => 'Orders', 'suffix' => 'orders', 'current' => false], ['label' => 'Customers', 'suffix' => 'customers', 'current' => false]];
    shellCheck(PageShell::moduleNavigation($registry, $offModule, $may, $url, $at('orders/returns'))['label'] === 'Orders', 'a current module page makes its module active even when the module link is not current');
    shellCheck(PageShell::moduleNavigation($registry, $offModule, $may, $url, $at('reports')) === null, 'no active module, no SubNav');
    shellCheck(PageShell::moduleNavigation($registry, $primary, fn (): bool => false, $url, $at('orders')) === null, 'a module whose pages are all forbidden has no SubNav');
    shellCheck(PageShell::moduleNavigation(new Registry, $primary, $may, $url, $at('orders')) === null, 'a small app with no module pages has no SubNav');

    // `active` as a list of path patterns and `route:<name pattern>` entries; one string stays valid.
    $link = fn (string|array|null $active, string $suffix = 'trips'): array => ['suffix' => $suffix, 'active' => $active];
    shellCheck(PageShell::matches($link('trips*'), 'trips/4') && ! PageShell::matches($link('trips*'), 'places'), 'a single string pattern still matches the path');
    shellCheck(PageShell::matches($link(['trips*', 'places/*']), 'places/9') && PageShell::matches($link(['trips*', 'places/*']), 'trips') && ! PageShell::matches($link(['trips*', 'places/*']), 'reports'), 'a list is current when any path pattern matches');
    shellCheck(PageShell::matches($link(['route:trips.entries.*']), 'x/y', 'trips.entries.show') && ! PageShell::matches($link(['route:trips.entries.*']), 'trips', 'trips.index'), 'a route: entry matches the route name, not the path');
    shellCheck(! PageShell::matches($link(['route:trips.*']), 'trips', null), 'a route: entry never matches a request with no named route');
    shellCheck(PageShell::matches($link(['', 'route:home']), '') && PageShell::matches($link(''), '') && ! PageShell::matches($link(''), 'trips'), 'an empty entry is the workspace root only');
    shellCheck(PageShell::matches($link(null), 'trips/2') && PageShell::matches($link(null), 'trips') && ! PageShell::matches($link(null), 'tripsy') && PageShell::matches($link(null, ''), '') && ! PageShell::matches($link(null, ''), 'trips'), 'with no active it is the suffix and below, and the root link is the root only');
    $mixed = (new Registry)->modulePage('trips', 'trips.read', 'Entries', 'trips/entries', active: ['trips/entries*', 'route:trips.entries.*'])->modulePage('trips', 'trips.read', 'Overview', 'trips');
    $byRoute = fn (string $path, ?string $route): Closure => fn (array $page): bool => PageShell::matches($page, $path, $route);
    shellCheck(array_column(PageShell::moduleNavigation($mixed, [['label' => 'Trips', 'suffix' => 'trips', 'current' => false]], fn (): bool => true, $url, $byRoute('elsewhere/1', 'trips.entries.show'))['items'], 'current') === [true, false], 'a module page lists its route-named page as current and the module as active');

    shellCheck(! array_key_exists('child', PageShell::moduleNavigation($registry, $primary, $may, $url, $at('orders/invoices'))), 'a one-level module has no second row');

    // Two levels: a section's page whose suffix is a module id nests that module; its pages are a second row while one of them is current.
    $sections = (new Registry)
        ->modulePage('admin', 'admin.read', 'Overview', 'admin')
        ->modulePage('admin', 'admin.read', 'Billing', 'billing')
        ->modulePage('admin', 'admin.read', 'Users', 'admin/users', icon: 'users')
        ->modulePage('admin', 'admin.read', 'Settings', 'settings', active: ['settings', 'settings/*'])
        ->modulePage('billing', 'billing.read', 'Summary', 'billing')
        ->modulePage('billing', 'billing.read', 'Invoices', 'billing/invoices', icon: 'receipt')
        ->modulePage('billing', 'billing.payouts', 'Payouts', 'billing/payouts')
        ->modulePage('frontdesk', 'frontdesk.read', 'Today', 'frontdesk')
        ->modulePage('frontdesk', 'frontdesk.read', 'Sales', 'sales')
        ->modulePage('frontdesk', 'frontdesk.read', 'Check-in', 'frontdesk/checkin')
        ->modulePage('frontdesk', 'frontdesk.read', 'Till', 'frontdesk/till', active: ['frontdesk/till*', 'sales/till*'])
        ->modulePage('sales', 'sales.read', 'Orders', 'sales')
        ->modulePage('sales', 'sales.read', 'Refunds', 'sales/refunds');
    $sectionLinks = [['label' => 'Admin', 'suffix' => 'admin', 'current' => false], ['label' => 'Front desk', 'suffix' => 'frontdesk', 'current' => false]];
    $all = fn (): bool => true;
    $two = PageShell::moduleNavigation($sections, $sectionLinks, $all, $url, $at('billing/invoices/3'));
    shellCheck($two['label'] === 'Admin' && array_column($two['items'], 'label') === ['Overview', 'Billing', 'Users', 'Settings'] && array_column($two['items'], 'current') === [false, true, false, false] && $two['items'][1]['url'] === '/@acme/billing', 'a nested module\'s page makes its section active and its own tab the one current tab, URLs unchanged');
    shellCheck($two['child']['label'] === 'Billing' && array_column($two['child']['items'], 'label') === ['Summary', 'Invoices', 'Payouts'] && array_column($two['child']['items'], 'current') === [false, true, false], 'the nested module\'s pages are the second row, its most specific page current');
    $settings = PageShell::moduleNavigation($sections, $sectionLinks, $all, $url, $at('settings/team'));
    shellCheck(array_column($settings['items'], 'current') === [false, false, false, true] && ! isset($settings['child']), 'a page outside the prefix with its own `active` is current on each page it names, with no second row');
    $desk = fn (string $path): array => PageShell::moduleNavigation($sections, $sectionLinks, $all, $url, $at($path));
    shellCheck(array_column($desk('frontdesk/checkin')['items'], 'label') === ['Today', 'Sales', 'Check-in', 'Till'] && array_column($desk('frontdesk/checkin')['items'], 'current') === [false, false, true, false] && ! isset($desk('frontdesk/checkin')['child']), 'a mixed section: plain pages and a nested tab in modulePage order, a plain page current with no second row');
    shellCheck(array_column($desk('frontdesk')['items'], 'current') === [true, false, false, false], 'a mixed section\'s landing marks only its own page current');
    shellCheck(array_column($desk('sales/refunds')['items'], 'current') === [false, true, false, false] && array_column($desk('sales/refunds')['child']['items'], 'current') === [false, true], 'a mixed section: the nested tab current, with its row, when one of its pages matched');
    shellCheck(array_column($desk('sales/till/2')['items'], 'current') === [false, false, false, true] && ! isset($desk('sales/till/2')['child']), 'the most specific match wins: a plain page naming sales/till* beats the nested Sales, whose page matched less');
    $iconRows = PageShell::moduleNavigation($sections, $sectionLinks, $all ?? fn (): bool => true, $url, $at('billing/invoices'));
    shellCheck(array_map(fn (array $item) => $item['icon'] ?? null, $iconRows['items']) === [null, null, 'users', null] && array_map(fn (array $item) => $item['icon'] ?? null, $iconRows['child']['items']) === [null, 'receipt', null], 'a modulePage `icon` reaches its tab and its pill alike; a page without one carries none');
    $noAdmin = fn (string $ability): bool => $ability !== 'admin.read';
    shellCheck(PageShell::moduleNavigation($sections, $sectionLinks, $noAdmin, $url, $at('billing/invoices')) === null, 'abilities are inherited: billing.read without the section\'s ability shows no Billing through Admin');
    $noPayouts = PageShell::moduleNavigation($sections, $sectionLinks, fn (string $ability): bool => $ability !== 'billing.payouts', $url, $at('billing'));
    shellCheck(array_column($noPayouts['child']['items'], 'label') === ['Summary', 'Invoices'] && $noPayouts['items'][1]['current'], 'a nested module\'s own abilities still filter its row');
    shellCheck(array_column(PageShell::moduleNavigation($sections, $sectionLinks, fn (string $ability): bool => ! str_starts_with($ability, 'billing.'), $url, $at('admin'))['items'], 'label') === ['Overview', 'Users', 'Settings'], 'a nested module whose pages are all forbidden has no tab');

    // Registry::checkModulePages(): the shape, at boot in development.
    $warnings = function (Registry $registry): array {
        $logged = [];
        $registry->checkModulePages(function (string $message) use (&$logged): void {
            $logged[] = $message;
        });

        return $logged;
    };
    $sectionWarnings = $warnings($sections);
    shellCheck(count($sectionWarnings) === 2 && str_contains($sectionWarnings[0], "module 'admin' nests module 'billing'") && str_contains($sectionWarnings[1], "module 'frontdesk' nests module 'sales'"), 'each nesting is a warning naming both modules; a nested page and a page with `active` give no prefix warning');
    $outside = $warnings((new Registry)->modulePage('admin', 'admin.read', 'Settings', 'settings'));
    shellCheck(count($outside) === 1 && str_contains($outside[0], "the page 'settings' of module 'admin' is outside the module's prefix"), 'the same page without `active` warns that it is outside the prefix');
    $collision = $warnings((new Registry)->modulePage('orders', 'orders.read', 'Overview', 'orders')->modulePage('orders', 'orders.read', 'Customers', 'customers')->modulePage('customers', 'customers.read', 'All customers', 'customers'));
    shellCheck(count($collision) === 1 && str_contains($collision[0], "module 'orders' nests module 'customers' through its page 'customers'"), 'a one-level app whose page suffix matches an unrelated module id gets a warning naming both');
    shellCheck($warnings($registry) === [], 'a one-level app with every page under its prefix logs nothing');
    $throws = function (Registry $registry): bool {
        try {
            $registry->checkModulePages(fn () => null);
        } catch (RuntimeException) {
            return true;
        }

        return false;
    };
    shellCheck($throws((new Registry)->modulePage('a', 'x', 'B', 'b')->modulePage('b', 'x', 'C', 'c')->modulePage('c', 'x', 'C', 'c/one')), 'a third level throws');
    shellCheck($throws((new Registry)->modulePage('a', 'x', 'B', 'b')->modulePage('b', 'x', 'A', 'a')), 'a cycle throws');

    // The bar slot: once, in the bar, never in the drawer; no Teleport.
    $layout = stub('Layout');
    shellCheck(substr_count($layout, '<slot name="bar" />') === 1 && ! str_contains(stub('Partials/ShellDrawer'), 'name="bar"') && ! str_contains($layout, 'Teleport'), 'the bar slot renders once, never in the drawer, with no Teleport');
    shellCheck(strpos($layout, '<slot name="bar" />') > strpos($layout, '<header') && strpos($layout, '<slot name="bar" />') < strpos($layout, '</header>') && ! preg_match('/lg:hidden[^>]*>\s*<slot name="bar"|hidden[^>]*lg:flex[^>]*>\s*<slot name="bar"/', $layout), 'the bar slot sits in the header at every width');
    // The nav slot: an app's own module switcher in place of PrimaryNav, at every width, once; with it the drawer lists no pages.
    $navSlot = '<slot name="nav" :navigation="app.navigation" :label="app.workspace?.name ?? app.product.name" />';
    shellCheck(substr_count($layout, $navSlot) === 1 && preg_match('/<div v-if="\$slots\.nav" class="[^"]*"/', $layout, $navWrap) === 1 && ! str_contains($navWrap[0], 'hidden') && ! str_contains($navWrap[0], 'lg:'), 'the nav slot renders once, visible at every width');
    shellCheck(strpos($layout, '<div v-else class="ml-3 hidden') === strpos($layout, $navSlot) + strlen($navSlot) + strlen("\n                    </div>\n                    ") && str_contains($layout, '<PrimaryNav'), 'without the nav slot, PrimaryNav stays as it was');
    $drawer = stub('Partials/ShellDrawer');
    shellCheck(str_contains($layout, '<ShellDrawer :shell="app" :pages="!$slots.nav">') && str_contains($drawer, '<nav v-else-if="pages && shell.navigation.length"') && str_contains($drawer, '{ pages: true }'), 'with the nav slot the drawer lists no pages; without it, it does');
    // drawer-nav: the app's own page list in the drawer, in place of the kit's pages, with nav or without it.
    $drawerNav = '<template v-if="$slots[\'drawer-nav\']" #nav><slot name="drawer-nav" :navigation="app.navigation" :label="app.workspace?.name ?? app.product.name" /></template>';
    shellCheck(substr_count($layout, '<slot name="drawer-nav"') === 1 && str_contains($layout, $drawerNav) && strpos($layout, $drawerNav) > strpos($layout, '<ShellDrawer ') && strpos($layout, $drawerNav) < strpos($layout, '</ShellDrawer>'), 'the drawer-nav slot renders once, inside the drawer, with the nav slot\'s props');
    shellCheck(preg_match('/<div v-if="\$slots\.nav"[^>]*data-shell-drawer-nav><slot name="nav" \/><\/div>\s*<nav v-else-if="pages && shell\.navigation\.length"/', $drawer) === 1, 'given, the drawer shows it in place of the kit pages; absent, the kit pages (or none with nav) as before');
    shellCheck(substr_count($layout, '<slot name="actions" />') === 2 && substr_count($layout, '<slot name="extra" place="menu" />') === 1 && substr_count($layout, '<slot v-else name="extra" place="drawer" />') === 1, 'actions and extra keep their header and drawer places');

    // SubNav: ordinary links, the server's current state, no tab semantics; NavigationHeader is untouched beside it.
    $subnav = stub('Partials/SubNav');
    shellCheck(str_contains($subnav, '<nav v-if="props.items.length" :aria-label="props.label"') && str_contains($subnav, ':aria-current="item.current ? \'page\' : undefined"') && ! preg_match('/role="tab|aria-selected|aria-pressed|@keydown/', $subnav), 'SubNav is a labelled nav of links with aria-current, no tab roles or arrow keys');
    shellCheck(str_contains($subnav, 'border-b-2') && str_contains($subnav, 'min-h-11') && str_contains($subnav, 'overflow-x-auto') && str_contains($subnav, 'prefers-reduced-motion: reduce'), 'SubNav marks the current page with a border, keeps 44px targets, scrolls sideways and honours reduced motion');
    shellCheck(str_contains($subnav, 'list.scrollTo(') && ! str_contains($subnav, 'scrollIntoView') && ! preg_match('/\.focus\(/', $subnav), 'revealing a link scrolls the strip only, never the page, and never moves focus');
    shellCheck(substr_count($layout, '<SubNav ') === 2 && str_contains($layout, '<SubNav v-if="app.subNavigation.child"') && str_contains($layout, 'app.subNavigation?.items.length') && str_contains($layout, 'data-navigation-header'), 'the Layout renders SubNav from ShellData only (a second strip for a nested module), beside the NavigationHeader');

    // The replaceable parts: the Layout takes UserMenu and WorkspaceSwitcher only through `@kit/shell`, whose default barrel exports the kit's own.
    shellCheck(str_contains($layout, "import { UserMenu, WorkspaceSwitcher } from '@kit/shell';") && ! preg_match("#from '\./Partials/(UserMenu|WorkspaceSwitcher)(\.vue)?'#", $layout), 'the Layout imports UserMenu and WorkspaceSwitcher through @kit/shell, never by relative path');
    // #59: the `user-menu` and `workspace-switcher` slots default to the kit partials, with the same props as slot props.
    shellCheck(preg_match('#<slot name="workspace-switcher" :workspace="app.workspace" :switcher="app.switcher" :account="app.account"[^>]*>\s*<WorkspaceSwitcher :workspace="app.workspace" :switcher="app.switcher" :account="app.account"#', $layout) === 1 && preg_match('#<slot name="user-menu" :user="app.user" :sign-out-url="app.links.sign_out">\s*<UserMenu :user="app.user" :sign-out-url="app.links.sign_out">#', $layout) === 1, 'the user-menu and workspace-switcher slots default to the kit partials with the same props');
    $barrel = file_get_contents(STUBS.'/Partials/index.ts.stub');
    shellCheck(str_contains($barrel, "export { default as UserMenu } from './UserMenu.vue';") && str_contains($barrel, "export { default as WorkspaceSwitcher } from './WorkspaceSwitcher.vue';") && isset(Blueprint::lineage('shell')['files']['resources/js/pages/Workspace/Partials/index.ts']), 'shell generates the @kit/shell barrel with the kit defaults');

    // Opt-ins, every default unchanged: the wordmark's label, the page ground token, a guest header, and no drawer with no pages to list.
    $wordmark = stub('Partials/Wordmark');
    shellCheck(str_contains($wordmark, "<img v-if=\"props.tone === 'bar' && props.product.logomark_bar\" :src=\"props.product.logomark_bar\" alt=\"\" class=\"h-full w-auto max-w-full object-contain\" data-shell-mark-bar /><template v-else-if=\"props.product.logomark\">") && substr_count($wordmark, 'brightness-(--shell-mark-brightness) invert-(--shell-mark-invert)') === 2, 'logomark_bar, when set, is the bar\'s mark, unfiltered; unset, the bar paints the logomark with the same filters as before, and page tone never uses it');
    shellCheck(str_contains($layout, '<Wordmark :product="app.product" :label="props.wordmarkLabel">') && str_contains($wordmark, ':aria-label="props.label || props.product.name"') && str_contains($layout, 'wordmarkLabel: undefined'), 'wordmarkLabel names the wordmark link; without it the product name does, as before');
    shellCheck(str_contains($layout, '<span v-if="!app.workspace && !app.switcher" :class="app.product.lockup || (!app.product.logomark && !app.product.logomark_bar && !$slots.mark) ? \'sr-only\' : ') && str_contains($layout, 'data-shell-product-name>') && str_contains($wordmark, "lockup && props.tone === 'page' ? (props.everyWidth ? 'max-w-[calc(100vw-11rem)] sm:max-w-full' : 'max-w-none') : lockup ? 'max-w-[min(16rem,45vw)]'"), 'with the lockup on, the bar keeps [data-shell-product-name] (visually hidden) and caps the lockup; only the guest page lets it run wide');
    shellCheck(str_contains($wordmark, "props.everyWidth || named ? 'flex' : 'hidden sm:flex'") && str_contains($wordmark, "everyWidth: false") && ! str_contains($layout, 'every-width') && str_contains(stub('Partials/PublicShell'), ':product="product" every-width') && str_contains(stub('Partials/GuestShell'), ':product="product" every-width'), 'the lockup\'s wordmark shows on a phone in the PublicShell and the GuestShell (every-width); the signed-in bar keeps it from sm up');
    shellCheck(str_contains($layout, 'ref="top" data-shell-top') && str_contains($layout, "setProperty('--shell-top', value)") && str_contains($layout, "removeProperty('--shell-top')") && substr_count($layout, 'new ResizeObserver(') === 1, 'the shell measures its pinned stack with one ResizeObserver and publishes --shell-top on the root, removed on unmount');
    shellCheck(str_contains($layout, 'bg-[var(--shell-ground,var(--color-background))]') && ! str_contains($layout, 'flex-col bg-background'), 'the page ground is --shell-ground, falling back to the theme background');
    shellCheck(str_contains($layout, '<div v-if="app.user || props.guestHeader" class="sticky top-0') && str_contains($layout, 'guestHeader: false') && str_contains($layout, '<template v-if="app.user && app.links.sign_out">'), 'the header draws for a guest only with guestHeader, and never shows a guest a user menu');
    shellCheck(str_contains($layout, "!focus.value && Boolean(app.value.user) && (Boolean(slots.nav) || Boolean(slots['drawer-nav']) || (app.value.navigation?.length ?? 0) > 0)") && str_contains($layout, '<div v-if="drawer" class="lg:hidden">') && str_contains($layout, "drawer ? 'hidden lg:flex' : 'flex'"), 'with no pages (and no nav slots) there is no drawer, and the account menu stays in the bar at every width');

    // A host using the Layout whole: toaster, documentTitle and fill, each defaulting to today's behaviour.
    shellCheck(str_contains($layout, 'toaster: true, documentTitle: true, fill: false') && str_contains($layout, '<Toaster v-if="props.toaster" />'), 'toaster defaults on; false leaves the host\'s own Toaster the only one');
    shellCheck(str_contains($layout, '<Head v-if="(ssr || !props.documentTitle) && page.props.layout?.documentTitle" :title="page.props.layout.documentTitle" />') && str_contains($layout, 'useDocumentTitle(() => (props.documentTitle ? page.props.layout?.documentTitle : undefined));'), 'documentTitle false leaves the <title> to the page\'s own <Head>, with the layout\'s title in <Head> beneath it for a page with none; on, the shell writes it on the client and <Head> carries it only on the server');
    $title = file_get_contents(dirname(__DIR__).'/resources/features/shell/pages/Workspace/Partials/documentTitle.ts.stub');
    shellCheck(str_contains($title, "title[data-kit-title]") && str_contains($title, "typeof document === 'undefined'") && str_contains($title, "{ flush: 'post', immediate: true }"), 'the shell\'s title is its own <title data-kit-title>, written in the page\'s flush from the first render, never on the server');
    shellCheck(str_contains($layout, "props.fill ? 'h-svh overflow-hidden print:h-auto print:overflow-visible' : 'min-h-svh print:min-h-0'") && str_contains($layout, "props.fill ? 'flex min-h-0 flex-1 flex-col overflow-hidden print:overflow-visible' : 'flex-1'") && str_contains($layout, "props.fill ? ['mx-auto flex min-h-0 w-full flex-1 flex-col gap-6 print:max-w-none', props.widthClass] : ['mx-auto flex w-full flex-col gap-6 px-4 pt-4 pb-8"), 'fill: the viewport\'s height, no page scroll, an unpadded content area that fills what the header leaves and keeps the host\'s widthClass measure; off by default');

    // A focus shell (FocusShellData: no navigation, workspace or footer) renders as FocusShell inside the same Layout, never reading the app shell's fields.
    $focus = stub('Partials/FocusShell');
    shellCheck(str_contains($layout, '<FocusShell v-if="focus" :shell="focus" :toaster="props.toaster"><slot /></FocusShell>') && str_contains($layout, "props.shell.kind === 'focus'") && str_contains($layout, '<div v-else :class="[\'flex flex-col'), 'the Layout renders FocusShell for a focus shell, and the app shell only otherwise (no crash on FocusShellData)');
    shellCheck(str_contains($focus, 'data-focus-switch') && str_contains($focus, 'data-focus-sign-out') && str_contains($focus, 'data-focus-step') && ! preg_match('/navigation|switcher|breadcrumb/i', code($focus)), 'FocusShell is the product, an optional step and the account cluster: no navigation, switcher or breadcrumbs');
    shellCheck(str_contains((string) file_get_contents(STUBS.'/Partials/index.ts.stub'), "export { default as FocusShell } from './FocusShell.vue';"), 'FocusShell is exported from @kit/shell');

    // `extra` renders in the dropdown and the drawer: each copy says its place, and the drawer takes `drawer-extra` instead when the app gives one.
    shellCheck(str_contains($layout, '<template #extra><slot name="extra" place="menu" /></template>') && str_contains($layout, '<template #extra><slot v-if="$slots[\'drawer-extra\']" name="drawer-extra" /><slot v-else name="extra" place="drawer" /></template>'), 'the extra slot gets place="menu" in the dropdown and place="drawer" in the drawer, where drawer-extra replaces it');

    // The current page in PrimaryNav is distinct without the brand colour: a tinted pill and a 3px marker, beside full-strength text.
    shellCheck(str_contains(stub('Partials/PrimaryNav'), "item.current ? 'text-shell-bar-foreground after:absolute after:inset-x-3 after:-bottom-2.5 after:h-[3px]"), 'the current nav item has one marker: full-strength text and a 3px underline, no pill');

    // The move: session-ui lists every path it gave shell, so an installed session-ui hands them over on update.
    $moved = array_filter(array_column(Blueprint::lineage('session-ui')['feature']['moved'] ?? [], 'to', 'path'), fn (string $to): bool => $to === 'shell');
    shellCheck(count($moved) === 7 && array_diff_key($moved, Blueprint::lineage('shell')['files']) === [] && array_intersect_key($moved, Blueprint::lineage('session-ui')['files']) === [], 'session-ui moves its old shell files to shell, which generates each of them ('.count($moved).')');

    // GuestShell: core-only, the lockup shared with the bar, a labelled way back, the appearance switch.
    $guest = stub('Partials/GuestShell');
    shellCheck(! str_contains(code($guest), 'ShellData') && ! preg_match('/\\buser\\b/', code($guest)) && str_contains($guest, "import Wordmark from './Wordmark.vue';") && str_contains($layout, "import Wordmark from './Partials/Wordmark.vue';"), 'GuestShell needs no ShellData or user and shares the bar\'s Wordmark');
    shellCheck(str_contains($guest, "title?: string; description?: string; width?: 'narrow' | 'wide'; backUrl?: string | null; backLabel?: string;") && str_contains($guest, '<slot />') && str_contains($guest, '<slot name="footer" />') && str_contains($guest, '<slot name="mark" />'), 'GuestShell takes title, description, width, backUrl and backLabel, with default, footer and mark slots');
    shellCheck(str_contains($guest, 'data-guest-back') && str_contains($guest, '{{ props.backLabel }}') && str_contains($guest, '<AppearanceToggle') && str_contains($guest, 'href="#main"') && ! preg_match('/tabindex="[1-9]/', $guest), 'GuestShell has a labelled way back, the appearance switch, a skip link and no positive tabindex');
    echo "Shell checks only: the core+shell host build, render and keyboard behaviour run in a throwaway headless harness (see the PR), not in CI; no consumer acceptance.\n";
} catch (Throwable $error) {
    fwrite(STDERR, (string) $error."\n");
    exit(1);
}
