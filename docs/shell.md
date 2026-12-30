# The app shell's top stack

The Workspace Layout (`pages/Workspace/Layout.vue`, the shell feature) pins its top stack: the environment edge outside production, the bar, any [notices](#notices) under it, and the trail bar when `breadcrumbs` is `bar`. The SubNav strip and a "Back to …" strip scroll with the page and are not part of it.

## `--shell-top`

The shell publishes the stack's height on the root element as `--shell-top`, in whole pixels. One ResizeObserver, owned by the shell, keeps it current: the trail bar coming and going, a host's bar growing at a narrow width, a theme changing the mark. It is written only when the height changes, is `0px` while nothing is pinned (a guest without `guestHeader`), and is removed when the shell unmounts. Pages read the variable instead of measuring `[data-shell-top]` themselves.

A row that should stay pinned just under the bar:

```vue
<div class="sticky top-(--shell-top) z-10 border-b bg-background">…</div>
```

In your own CSS, give it a fallback for pages outside the shell: `top: var(--shell-top, 0px)`.

## Notices

`<ShellNotice>` is a thin status strip in the pinned stack, for state that holds on every page: test mode, a support session, a demo copy. Mount it anywhere, on a page, in a layout slot or in a module mount that is its own Vue app beside the shell; it draws nothing where it sits, and the Layout draws every mounted notice under its bar and above the trail, in mount order, so several stack. It replaces teleporting a banner into `[data-shell-top]`.

```vue
<ShellNotice v-if="testMode" tone="warning" text="Test mode: messages only go to your team's own phones and inboxes." :action="{ label: 'Messaging settings', href: '/settings/messaging' }" />
<ShellNotice tone="info" :text="`You're signed in as ${support.name} to help ${support.workspace}.`" :action="{ label: 'End session' }" @action="endSession" />
```

| Prop | |
| --- | --- |
| `tone` | `neutral`, `info` (the default), `success`, `warning` or `danger`: the kit's tone colours, light and dark. |
| `text` | The line. Required. It wraps on a phone. |
| `action` | `{ label, href? }`: with `href` an Inertia link after the text, without it a button that emits `action`. |

Each strip is a `role="status"` region. The notices are inside `--shell-top`, so a page's sticky row sits under them and scroll targets clear them.

**Toasts start below them.** Top toasts start under the pinned stack down to the trail bar, which they may cover. Notices sit above the trail, so they count: a toast never hides "Test mode" while it says a message went out, and the trail, which only repeats where you are, is still the part a toast may cover. A notice that comes or goes while a toast shows moves it. A page's header controls below them never move it ([toasts.md](toasts.md#header-controls)). Keep notices few: like any top bar, the stack only counts while it ends in the top third of the screen.

Browser checks: `browser/run.mjs` (`shell.html?module=1&toasts&notices`, light and dark, 1280 and 390px): a page's notice and a separate mount's, in order, between the bar and the trail; `--shell-top`; pinned on scroll; a toast under the last notice, moving up when one unmounts; the link and button actions; a toast below a Page header's actions under two notices on a 390×667 phone; axe with contrast.

## Scroll targets

`kit.css` gives `:target`, any `[id]:focus-visible` element and a focused `input`, `select` or `textarea` a `scroll-margin-top` of `calc(var(--shell-top, 0px) + 0.5rem)`. A skip link, a `#hash` link, keyboard focus and the scroll to the first invalid field after a failed save (`focusFirstInvalid`) all land below the bar rather than under it. Outside the shell the margin is the 0.5rem alone.

## Module navigation

`Registry::modulePage($module, $ability, $label, $suffix, …)` registers a module's pages; while one of them is current, `<Page>` draws them as tabs (or the Layout's `subNav="strip"` as the SubNav strip). A primary link is a module when its suffix is the module id.

**Two levels.** A page whose suffix is another module's id nests that module: `modulePage('admin', 'admin.read', 'Billing', 'billing')` beside `modulePage('billing', …)` makes Billing a tab in Admin's row, and Billing's own pages a second row under it while one of them is current. URLs do not change. The rules:

- A section's row keeps `modulePage` order and may mix plain pages and nested modules. Exactly one tab is current: the most specific match (longest suffix) wins, and a nested module matches only through its own pages, so it beats a plain page only when one of them matched.
- Abilities are inherited: the nested tab's own ability (the section's) gates everything under it, so a viewer with `billing.read` but not `admin.read` sees no Billing tab through Admin. The nested module's page abilities still filter its row, and a nested module with no page the viewer may open has no tab.
- Below `lg` the drawer lists the section's tabs under its link, with the nested module's pages expanded under its tab.
- Two levels at most: a nested module that nests another, or a cycle, throws at boot in local and testing.
- One-level apps see no change.

**The rule that switches it on is implicit.** Any module page whose suffix equals another module's id nests it. So that a suffix that only happens to match a module id is noticed, each nesting logs a warning at boot in local and testing, naming both modules (`module 'orders' nests module 'customers' through its page 'customers'`). If it is not intended, give the page a suffix that is not a module id.

**Pages outside the prefix.** A page sits under its module's suffix (`bookings/calendar` for `bookings`); one outside it logs a warning in local and testing, unless it nests a module or gives its own `active` (`modulePage('admin', …, 'Settings', 'settings', active: ['settings', 'settings/*'])`, current on every `settings/*` page).

**A module with no primary link.** A module reached from a landing page rather than the bar (Billing, linked from Admin's landing) still gets its row. When no primary link is current, the shell picks the module whose page matches the route, through its prefix or its own `active`, and draws that module's row with the most specific page current. Abilities still filter the row; the row is labelled with the module's own landing page (the page whose suffix is the module id), else its id. A module under a primary link, and nested modules, behave as above.

**Levels: tabs, pills, sidebar.** The nested-navigation rule is tabs, then pills (2 to 5 sub-pages), then a sidebar (about 8 or more pages, or any grouping), then a hub landing (about 15 or more), then a breakout. On phones, each level becomes a select, the settings sidebar included (settings-section.md).

- **Counts.** A tab may carry a `count` (`{ href, label, count: 12 }`), drawn small and muted after its label ("Photos 12"), 0 included; null or no count draws none. The phone select shows it too. Hook: `data-page-tab-count`.
- **Pills.** A nested module's row (Front desk › Sales: Sales, Café menu) is drawn as a pill row under the tabs (`PageTabs variant="secondary"`). This is never a third row and never a filter. Every nested module is drawn this way; the data is the same `nested` group as before.
- **Pills by choice.** Pills mean a nested level, or a top-level module that opts in. `Registry::moduleVariant('home', 'secondary')` draws that module's own row as pills on every one of its pages, the dashboard included (`layout.navigation`'s group carries `variant: 'secondary'`). Without it a top-level module's row is underline tabs, and a nested module's row is pills either way. `secondary` is the only value.
- **Sidebar.** A module whose pages carry a `group` (`modulePage('billing', …, 'Invoices', 'billing/invoices', group: 'Invoicing')`) is a sidebar module. `<Page>` frames its content with SettingsFrame's sidebar: one labelled group per `group`, in page order, with ungrouped pages first. It draws no tab row. Abilities and "most specific page current" work as for tabs. Nothing switches automatically: an ungrouped module with many pages stays tabs, and grouping is how a module opts in. On phones the sidebar is one select, with the groups as option groups. Below `lg`, the drawer lists the pages under the module's current primary link, under their group headings. A module page takes an optional `icon` (`modulePage(…, icon: 'receipt')`), a name from SectionIcon's allow-list (settings-section.md), drawn in its sidebar item, its tab or its pill; a page without one draws no icon, not the gear, and a name outside the list stops the boot in local and testing. A nested module is never a sidebar, because that would make a third tier. Its `group`s are ignored, and the boot check in local and testing warns, naming both modules.
- A sidebar module can be a with-trail breakout (HC's Billing): the trail, then the banded strip, then the sidebar frame.

**Module width.** `Registry::moduleWidth('billing', 'lg')` declares a module's page width once. Each of its tab pages' `<Page>` takes it (from `layout.width`) unless the page sets a width prop, which wins. Sibling tabs therefore line up without each repeating the width. A nested module's width applies on its pages; otherwise the section's applies. With none declared, nothing changes.

## Navigation links

`Registry::navigation($ability, $label, $suffix, …)` adds a link to the bar (`slot: 'primary'`) or the account menu (`'user-menu'`), shown to whoever holds the ability in the workspace being drawn. Capabilities and abilities are per workspace, so they cannot hide a link from owners while crew keep it. `visible` can:

```php
$registry->navigation('shifts.read', 'My shifts', 'shifts', visible: fn (User $user, Workspace $workspace): bool => ! $user->hasRole('owner'));
```

The callback runs on every request, inside each workspace the link is drawn for (its tenant and permission team, so a role check reads that workspace's role), and only after the ability passes: a viewer without the ability is never asked. Anything but `true` hides the link, and without a callback the link shows, as before. Where landing in a workspace goes when the dashboard is off (its first navigation page) and the switcher's links skip a link it hides, so all three agree. On a host without workspaces there is no workspace to ask it with, so a link with a callback is hidden there (fail closed). It decides the menu only: the page still answers anyone who holds its ability. A callback that throws breaks the shell's render for that request (the page errors, it isn't hidden), so keep it to a role or flag check. `composer test:module-tabs`, `test:workspace-root` and `test:session-ui-core` cover it.

## The trail's root

Every trail starts at the home icon, which opens the workspace's dashboard. The root shows once: the dashboard itself has no trail (it is top level), nor has a host's own page at `/` that is its trail's only crumb, and a page parented on the dashboard reads home icon › the page, with no "Dashboard" crumb after the icon. A crumb that points at the same address as the icon is left out of `layout.breadcrumbs`; with `breadcrumbs="bar"` the dashboard has no bar trail. Document titles and the "Back to …" strip are unchanged ("Billing · Dashboard · Acme"). `composer test:module-tabs` covers it.

## Breakout pages

A breakout page (a route's `->defaults('kit.breakout', true)`, or a ViewModel's `breaksOut()`) shows a banded "Back to <parent>" strip, derived from its breadcrumb parent, in place of the trail. With `'with-trail'` instead of `true` (from the route default or `breaksOut()`), it keeps the whole trail as well, with the strip under it, so a deep page can still go straight to any ancestor.

On a module's own tab page, the strip skips every ancestor crumb that is a page of that same module, because the tab row already says where you are. With a trail of Home › Admin › Billing › Invoices, both `/billing` and `/billing/invoices` read "Back to Admin", never "Back to Billing" or a link to the page itself. A deeper page that is not a tab (an invoice, `/billing/invoices/10C-0001`) keeps its parent: "Back to Invoices". The trail itself stays the app's own; the kit registers no crumbs.

## The Settings link

The bar shows the workspace's Settings link (to the settings landing, when the viewer can open any section) where `kit.shell.settings_link` says: `'primary'` among the pages (the default), `'menu'` in the account menu, or `false` nowhere, for an app that places Settings itself, such as a module tab (`modulePage('admin', …, 'Settings', 'settings', active: ['settings', 'settings/*'])`). Only the link moves: the settings pages, the workspace landing and the switcher's "Workspace settings" stay.

## The notification centre

With `kit.notification_centre.enabled` on, the bar shows a bell before the account menu, at every width, with the signed-in person's notifications from inertiaui/notifications' `inbox` channel. Off (the default), there is none. Setup, sending and scoping are in [notification-centre.md](notification-centre.md).
