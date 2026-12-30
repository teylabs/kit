import { createInertiaApp } from '@inertiajs/vue3';
import { createApp, defineComponent, h, reactive, ref } from 'vue';
import { Settings, Sparkles } from '@lucide/vue';
import './shell.css';
import AppearanceToggle from '@/components/Kit/Appearance/AppearanceToggle.vue';
import Page from '@/components/Kit/Layout/Page.vue';
import PageTabs from '@/components/Kit/Layout/PageTabs.vue';
import DataTable from '@/components/Kit/Table/DataTable.vue';
import StickyBar from '@/components/Kit/Layout/StickyBar.vue';
import Workbench from '@/components/Kit/Workbench/Workbench.vue';
import ShellNotice from '@/components/Kit/Layout/ShellNotice.vue';
import { useStickyBars } from '@/components/Kit/Layout/stickyBars';
import { focusFirstInvalid } from '@/components/Kit/Form/formFrame';
import Layout from '@/pages/Workspace/Layout.vue';
import { NotificationCenter, NotificationList, initNotifications } from '@inertiaui/notifications-vue';
import NotificationsPage from '@/pages/Workspace/Notifications/Page.vue';
import { bridgeNotificationCentre } from '@/components/Kit/Feedback/inertiaui';
import inter400 from '../../resources/fonts/files/inter-latin-400-normal.woff2?url';
import inter500 from '../../resources/fonts/files/inter-latin-500-normal.woff2?url';
import inter600 from '../../resources/fonts/files/inter-latin-600-normal.woff2?url';

// The signed-in shell's bar (shell.html, built with the auth pages by vite.auth.config.js) on the real @inertiajs/vue3: the Workspace Layout with ten
// top-level pages, global search, the appearance toggle in `actions` and the account menu, so run.mjs checks that the pages give way before the controls do.
// `?current=N` marks page N current (default the first); `?pages=four` gives the bar four pages instead, which fit at 1024 beside search. Invented names only.
// `?module=N`: a module's page N (0 is its top page) in a <Page>, with the trail and `layout.navigation` the server would send (the module's sibling pages);
// `&no-heading`: the page hides its heading (`:heading="false"`) and has a header action, which joins the tab row; `&with-actions`: the same with its heading.
// `&record`: a record page whose frame draws its own PageTabs from `layout.navigation`; `&strip`: the Layout's `subNav="strip"`; `&module-pills`: the module
// opts into pills (Registry::moduleVariant(), `variant: 'secondary'` on its group).
// window.kitRecordTabs(false) unmounts the record's PageTabs (a `v-if` turned off) and (true) brings it back.
const query = new URLSearchParams(window.location.search);
// `&animate`: play tw-animate-css's enter and leave animations (shell.css), as the reduced-motion checks need.
if (query.has('animate')) document.documentElement.dataset.animate = '';
// `?dark` paints the dark tokens.
if (query.has('dark')) document.documentElement.classList.add('dark');
// `?blur=<length>` and `&subblur=<length>` set the host's `--shell-bar-blur` and `--shell-subbar-blur` on the root before the shell mounts.
// `?bar=<colour>` sets the host's --shell-bar (a dark bar).
if (query.has('bar')) document.documentElement.style.setProperty('--shell-bar', query.get('bar') ?? '');
if (query.has('blur')) document.documentElement.style.setProperty('--shell-bar-blur', query.get('blur') ?? '');
if (query.has('subblur')) document.documentElement.style.setProperty('--shell-subbar-blur', query.get('subblur') ?? '');
// `&switcher-max=<length>` sets the host's `--shell-switcher-max-width`, the workspace name's cap from lg.
if (query.has('switcher-max')) document.documentElement.style.setProperty('--shell-switcher-max-width', query.get('switcher-max') ?? '');
const ten = ['Overview', 'Projects', 'Schedules', 'Contacts', 'Invoices', 'Documents', 'Inventory', 'Reports', 'Automations', 'Integrations'];
const labels = query.get('pages') === 'four' ? ['Dashboard', 'Assignments', 'Notes', 'Settings'] : query.get('pages') === 'six' ? ['Dashboard', 'Jobs', 'Quotes', 'Customers', 'Invoices', 'Schedule'] : ten;
const module = query.get('module');
// `?switch`: two more workspaces in the switcher, whose pages it loads from `landings` (the test answers /me/switcher) when it opens, or on hover or focus.
const switching = query.has('switch');
// A long workspace name (?name=…) for the bar's give-way check.
const workspaceName = query.get('name') ?? 'Acme Workshop';
// `&breakout` (with `module`): Billing, a module with no primary link, reached from a landing (Admin): its own row, the banded "Back to Admin" strip and,
// as kit.breakout 'with-trail', the app's whole trail too. No primary link is current.
const breakout = query.has('breakout');
const current = breakout ? -1 : query.has('linked') ? 1 : module !== null ? 1 : Number(query.get('current') ?? 0);
const navigation = labels.map((label, index) => ({ label, url: `/@acme/${label.toLowerCase()}`, current: index === current, group: 'main' }));
// `&billing`: the module's seven pages are billing ones instead, the row that showed a vertical scrollbar on a wide window.
const moduleLabels = query.has('billing')
    ? ['Invoices', 'Subscriptions', 'Allowances', 'Plans', 'Add-ons', 'Passes', 'Billing entities']
    : ['All projects', 'Timelines', 'Budgets', 'Milestones', 'Templates', 'Archived projects', 'Project settings'];
const moduleSuffixes = ['', '/timelines', '/budgets', '/milestones', '/templates', '/archived', '/settings'];
const modulePage = Number(module ?? 0);
const record = query.has('record');
const items = record
    ? ['Summary', 'Files', 'History'].map((label, index) => ({ label, url: `/@acme/projects/p-17${index ? `/${label.toLowerCase()}` : ''}`, current: index === 0 }))
    : moduleLabels.map((label, index) => ({ label, url: `/@acme/projects${moduleSuffixes[index]}`, current: index === modulePage }));
// `&nested` (with `module`): a section (Admin) whose current tab is a nested module (Billing), so its pages are a second row; `&mixed`: a section (Front desk)
// of plain pages and a nested module (Sales) with a plain page current, one row. Both mark the section's primary link current.
// `&pills`: Front desk with its nested Sales module current: Sales' own pages (Sales, Café menu) as the pill row under the tabs.
const twoLevel = query.has('nested') ? 'nested' : query.has('mixed') ? 'mixed' : query.has('pills') ? 'pills' : null;
if (twoLevel) {
    const tabs = twoLevel === 'nested' ? [['Overview', 'admin'], ['Billing', 'billing'], ['Users', 'admin/users'], ['Settings', 'settings']] : [['Today', 'frontdesk'], ['Sales', 'sales'], ['Check-in', 'frontdesk/checkin'], ['Till', 'frontdesk/till']];
    const at = twoLevel === 'nested' || twoLevel === 'pills' ? 1 : 2;
    // `&pills` carries module-page icons on some tabs and pills (Today, Check-in; Café menu) and none on the rest, as the server sends them.
    const tabIcons: Record<string, string> = twoLevel === 'pills' ? { frontdesk: 'user-check', 'frontdesk/checkin': 'badge-check' } : {};
    items.splice(0, items.length, ...tabs.map(([label, suffix], index) => ({ label, url: `/@acme/${suffix}`, current: index === at, ...(tabIcons[suffix] ? { icon: tabIcons[suffix] } : {}) })));
    navigation[1].label = twoLevel === 'nested' ? 'Admin' : 'Front desk';
}
// `&home` (with `module=N`): Hubcommons's Home row, five pages each with an icon (Hub, Front desk, Guests, Mail, Sales), page N current; with `&module-pills`
// it is a pill row wider than a phone.
if (query.has('home')) {
    const home: [string, string, string][] = [['Hub', '', 'home'], ['Front desk', 'frontdesk', 'user-check'], ['Guests', 'guests', 'users'], ['Mail', 'mail', 'mail'], ['Sales', 'sales', 'receipt']];
    items.splice(0, items.length, ...home.map(([label, suffix, icon], index) => ({ label, url: `/@acme/${suffix}`, current: index === modulePage, icon })));
}
if (breakout) items.splice(0, items.length, ...[['Summary', 'billing'], ['Invoices', 'billing/invoices'], ['Payouts', 'billing/payouts'], ['Plans', 'billing/plans']].map(([label, suffix], index) => ({ label, url: `/@acme/${suffix}`, current: index === 1 })));
const child = twoLevel === 'pills' ? { label: 'Sales', items: [['Sales', 'sales'], ['Café menu', 'sales/cafe-menu']].map(([label, suffix], index) => ({ label, url: `/@acme/${suffix}`, current: index === 1, ...(suffix === 'sales/cafe-menu' ? { icon: 'coffee' } : {}) })) } : twoLevel === 'nested' ? { label: 'Billing', items: [['Summary', 'billing'], ['Invoices', 'billing/invoices'], ['Payouts', 'billing/payouts'], ['Plans', 'billing/plans']].map(([label, suffix], index) => ({ label, url: `/@acme/${suffix}`, current: index === 1 })) } : null;
// `&sidebar`: Billing as HC has it, a sidebar module (nine pages in three groups) with no primary link, as a with-trail breakout (with `&breakout`); with
// `&linked` instead, Billing is the current primary link, for the drawer's grouped list. `&width=<size>`: the module's declared width (layout.width) on a
// page that sets none; `&own=<size>`: the page's own width prop, which wins.
const sidebar = query.has('sidebar');
const sectionLabel = sidebar ? 'Billing' : breakout ? 'Summary' : twoLevel === 'nested' ? 'Admin' : twoLevel === 'mixed' || twoLevel === 'pills' ? 'Front desk' : 'Projects';
const billingGroups: [string, [string, string][]][] = [
    ['Invoicing', [['Invoices', 'billing/invoices'], ['Credit notes', 'billing/credit-notes'], ['Payments', 'billing/payments']]],
    ['Catalogue', [['Plans', 'billing/plans'], ['Add-ons', 'billing/add-ons'], ['Passes', 'billing/passes']]],
    ['Setup', [['Billing entities', 'billing/entities'], ['Tax rates', 'billing/tax'], ['Payment methods', 'billing/methods']]],
];
// Billing's sidebar items carry a SectionIcon name or null (no icon, as the server sends it): Invoices and Plans have one, the rest none.
const billingIcons: Record<string, string> = { 'billing/invoices': 'receipt', 'billing/plans': 'calendar' };
if (sidebar) items.splice(0, items.length, ...billingGroups.flatMap(([group, pages]) => pages.map(([label, suffix]) => ({ label, url: `/@acme/${suffix}`, current: suffix === 'billing/invoices', group, icon: billingIcons[suffix] ?? null }))));
if (sidebar && query.has('linked')) navigation[1].label = 'Billing';
const shell = {
    kind: 'app',
    account: { label: 'Account', url: '/account', current: false },
    // `&mark`: a square logomark, as an app with its own sends; without it the product has none and the bar names it.
    product: { name: 'Example Product', url: '/', logomark: query.has('mark') ? `data:image/svg+xml,${encodeURIComponent('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24"><rect width="24" height="24" rx="6"/></svg>')}` : null, logomark_dark: null, wordmark: null, wordmark_dark: null, lockup: false },
    workspace: { id: 1, name: workspaceName, url: '/@acme', settings: null, all: null, leave: null },
    switcher: { current: { id: 1, name: workspaceName }, choices: [{ id: 1, name: workspaceName, slug: 'acme', current: true }, ...(switching ? [{ id: 2, name: 'Northwind Farms', slug: 'northwind', current: false }, { id: 3, name: 'Globex Labs', slug: 'globex', current: false }] : [])], landings: '/me/switcher' },
    navigation,
    user: { name: 'Ada Example', email: 'ada@example.test', initials: 'AE', avatar_url: null, avatar_url_2x: null, avatar_color: query.get('avatar-color') ?? null, items: [] },
    links: { home: '/', switcher: '/workspaces', sign_in: '/login', sign_out: '/logout' },
    footer: { identity: 'Example Product', credit: '', links: [] },
    subNavigation: module !== null && !record ? { label: sectionLabel, items, ...(child ? { child } : {}) } : null,
    // The placeholder session-ui sends (PageShell): "Search " and the workspace's name.
    search: { url: '/@acme/search', label: 'Search', placeholder: `Search ${workspaceName}` } as { url: string; label: string; placeholder: string } | null,
};
const title = breakout || sidebar ? 'Invoices' : twoLevel === 'pills' ? 'Café menu' : record ? 'Harbour refit' : twoLevel === 'nested' ? 'Invoices' : twoLevel === 'mixed' ? 'Check-in' : moduleLabels[modulePage];
// `&home-trail` (with `module=N`): a trail that is only the home crumb, as on a module's home page; the shell then draws no trail bar.
const breadcrumbs = query.has('home-trail')
    ? [{ label: 'Acme Workshop', url: '/@acme', home: true, current: true }]
    : breakout
    ? [['Acme Workshop', '/@acme'], ['Admin', '/@acme/admin'], ['Billing', '/@acme/billing'], ['Invoices', '/@acme/billing/invoices']].map(([label, url], index) => ({ label, url, home: index === 0, current: index === 3 }))
    : [
    { label: 'Acme Workshop', url: '/@acme', home: true, current: false },
    ...(record || modulePage > 0 ? [{ label: sectionLabel, url: '/@acme/projects', home: false, current: false }] : []),
    { label: record ? title : modulePage === 0 ? sectionLabel : title, url: record ? items[0].url : items[modulePage].url, home: false, current: true },
];
const recordTabs = ref(true);
(window as unknown as { kitRecordTabs: (shown: boolean) => void }).kitRecordTabs = (shown) => { recordTabs.value = shown; };
// `&top` (with `module`): a long page under the shell's `--shell-top`: a `sticky top-(--shell-top)` row, a #hash target far down (`#far`) and a tall invalid
// field (`#notes`) that window.kitValidate() focuses and scrolls to as a form's 422 does. window.kitTrail(false) draws the trail on the page instead of the bar.
const trail = ref<'bar' | 'page'>('bar');
(window as unknown as { kitTrail: (shown: boolean) => void }).kitTrail = (shown) => { trail.value = shown ? 'bar' : 'page'; };
(window as unknown as { kitValidate: () => Promise<unknown> }).kitValidate = () => focusFirstInvalid(() => [document], { notes: 'Add a note.' });
// `&table` (with `module`): a 60-row DataTable on the page, whose header sticks under the bar as the window scrolls; `&wide` gives it 14 wide columns.
const col = (key: string, label: string) => ({ key, label, sortable: false, hideable: false, hiddenByDefault: false, align: null, srOnlyLabel: false, sortBy: null });
const wideTable = query.has('wide');
const extra = wideTable ? Array.from({ length: 12 }, (_, i) => col(`c${i}`, `Long column heading ${i + 1}`)) : [];
const tableData = {
    rows: Array.from({ length: 60 }, (_, i) => ({ id: i + 1, name: `Member ${i + 1}`, email: `member${i + 1}@example.com`, ...Object.fromEntries(extra.map((c) => [c.key, 'Unbroken-long-cell-value-0001'])), actions: [] })),
    columns: [col('name', 'Name'), { ...col('email', 'Email'), hideable: query.has('filters') }, ...extra],
    sort: null, search: null, filters: [], tabs: [], bulkActions: [],
    // `&filters`: two filter selects (Role, Status). On a phone they sit behind one Filters button.
    ...(query.has('filters') ? { choices: [
        { key: 'role', label: 'Role', options: [{ value: 'admin', label: 'Admin' }, { value: 'member', label: 'Member' }] },
        { key: 'status', label: 'Status', options: [{ value: 'active', label: 'Active' }, { value: 'suspended', label: 'Suspended' }] },
    ] } : {}),
    pagination: { page: 1, perPage: 60, total: 60, from: 1, to: 60, lastPage: 1 },
    emptyState: null,
};
// `&toasts` (with `module`): the page's title, a first card and a long page under the shell's Toaster; `?toast-position=…` is the app's kitToasts.position
// (none shared by default). `&sticky-top`: a page toolbar stuck under the shell, registered with useStickyBars' top edge; `&sticky-bottom`: a StickyBar the
// layout holds at the viewport's foot. window.kitToastShow(detail) raises a toast as a kit component does (`kit:toast:show`). `&header-actions`: the Page
// header has four action descriptors (HeaderActions: a primary, two secondaries, More) in an `md` column; `&editor-bar`: a page with no heading whose
// first row is a hand-built editor bar, its
// Publish and More buttons in a row marked `data-header-controls`. `&no-tabs`: the page draws no module tabs, so its header sits right under the trail (a
// record's show page, an editor). `&workbench`: a deck editor, a Page header with three actions over a Workbench, whose phone tabs (PaneTabs: Slides, Slide,
// Settings) are the row right under the actions below `lg`.
const StickyTop = defineComponent({
    setup() {
        const el = ref<HTMLElement>();
        useStickyBars().track(el, () => true, 'top');
        return () => h('div', { ref: el, class: 'sticky top-(--shell-top) z-10 flex h-12 items-center border-b bg-background px-4 text-sm', 'data-sticky-top': '' }, 'Filters: All bookings');
    },
});
(window as unknown as { kitToastShow: (detail: unknown) => void }).kitToastShow = (detail) => window.dispatchEvent(new CustomEvent('kit:toast:show', { detail }));
const content = query.has('toasts')
    ? () => [
          query.has('editor-bar') &&
              h('header', { class: 'flex items-center gap-2 text-sm', 'data-editor-bar': '' }, [
                  h('span', { class: 'min-w-0 flex-1 truncate font-semibold' }, 'Opening slide'),
                  h('div', { class: 'flex shrink-0 gap-2', 'data-header-controls': '' }, [
                      h('button', { type: 'button', class: 'rounded-md bg-primary px-3 py-1.5 text-primary-foreground' }, 'Publish'),
                      h('button', { type: 'button', class: 'rounded-md border px-3 py-1.5' }, 'More'),
                  ]),
              ]),
          query.has('sticky-top') && h(StickyTop),
          h('section', { class: 'rounded-xl border p-6', 'data-first-card': '' }, [h('h2', { class: 'font-semibold' }, 'General'), h('p', { class: 'text-sm' }, 'The first card on the page.')]),
          h('div', { style: 'height: 1500px' }),
          query.has('sticky-bottom') && h(StickyBar, { pinned: true, class: 'fixed inset-x-0 bottom-0', 'data-sticky-bottom': '' }, () => h('button', { type: 'button', class: 'rounded-md border px-3 py-1.5 text-sm' }, 'Save')),
      ]
    : query.has('table')
    ? () => [h(DataTable, { table: tableData as never, toolbar: query.has('filters'), rowLabel: 'name', searchLabel: query.has('filters') ? 'Search by name or email' : 'Search' }), h('div', { style: 'height: 1500px' })]
    : query.has('top')
    ? () => [
          h('div', { class: 'sticky top-(--shell-top) z-10 h-10 border-b bg-background text-sm', 'data-under-bar': '' }, 'Pinned under the bar'),
          h('div', { style: 'height: 1500px' }),
          h('textarea', { id: 'notes', name: 'notes', 'aria-invalid': 'true', 'aria-label': 'Notes', rows: 4, class: 'h-32 w-full rounded-md border' }),
          h('div', { style: 'height: 1500px' }),
          h('h2', { id: 'far', class: 'text-lg font-semibold' }, 'Far section'),
          h('div', { style: 'height: 1500px' }),
      ]
    : () => h('p', { class: 'text-sm' }, 'Content');
const body = module === null
    ? () => h('h1', { class: 'p-8 text-xl font-semibold' }, 'Overview')
    : record
      ? () => h(Page, { full: true, title }, { default: () => [recordTabs.value && h(PageTabs, { tabs: items.map((item) => ({ href: item.url, label: item.label, current: item.current })), label: 'Project sections', 'data-record-tabs': '' }), content()] })
      : query.has('workbench')
        ? () =>
              h(Page, { full: true, title: 'Opening deck', actions: ['Save slide', 'Present', 'Duplicate'].map((label, index) => ({ label, url: `/decks/1/${label.toLowerCase().replace(' ', '-')}`, method: 'post', key: label.toLowerCase().replace(' ', '-'), priority: index ? 'secondary' : 'primary' })) }, {
                  default: () => [
                      h(Workbench, { workbenchKey: 'toast-deck', label: 'Deck', labels: { navigator: 'Slides', stage: 'Slide', inspector: 'Settings' }, items: ['Welcome', 'Agenda', 'Results'].map((label, index) => ({ id: `s${index + 1}`, label })), current: 's1' }),
                      content(),
                  ],
              })
      : query.has('header-actions')
        ? () =>
              h(Page, { md: true, title, actions: ['Retry PDF', 'Email invoice', 'Duplicate', 'Void'].map((label) => ({ label, url: `/invoices/7/${label.toLowerCase().replace(' ', '-')}`, method: 'post', key: label.toLowerCase().replace(' ', '-') })) }, { default: content })
      : query.has('editor-bar')
        ? () => h(Page, { full: true, title, heading: false }, { default: content })
      : query.has('no-heading') || query.has('with-actions')
        ? () =>
              h(Page, { full: true, title, heading: !query.has('no-heading') }, {
                  default: content,
                  actions: () => h('button', { type: 'button', class: 'rounded-md border px-3 py-1.5 text-sm', 'data-new-booking': '' }, 'New booking'),
              })
        : () => h(Page, { ...(query.get('own') ? { [query.get('own') as string]: true } : query.get('width') ? {} : { full: true }), title }, { default: content });
// `?bar`: the app's own search in the `bar` slot (a 13rem field) and a second icon button among the actions, in place of the kit's search.
// `?app` (with `pages=four`): an app's real bar, rebuilt: a square tile in the `mark` slot, the field three boxes deep in the slot (a min-w-0 wrapper, the
// 13rem box, a min-w-0 box, the input), the appearance toggle and a bell among the actions, all in Inter (the kit's own font files, so every runner measures
// the same text). Its pages need a few pixels more than the bar leaves them at 1024 unless the search gives way.
const appBar = query.has('app');
const ownBar = query.has('bar') || appBar;
if (appBar) shell.workspace.name = shell.switcher.current.name = shell.switcher.choices[0].name = 'Harbour workspace';
// `&no-search`: the viewer may not search this workspace, so the server sends no `shell.search`.
if (ownBar || query.has('no-search')) shell.search = null;
const slots = {
    // `&ask`: an app's Ask button and a settings gear as the actions, in place of the appearance toggle.
    actions: () => (ownBar ? [h(AppearanceToggle), h('button', { type: 'button', class: 'size-10 rounded-md', 'aria-label': 'Notifications' })] : query.has('ask') ? [h('button', { type: 'button', class: 'flex h-9 items-center gap-1.5 rounded-md border border-current/20 px-3 text-sm font-medium', 'data-shell-ask': '' }, [h(Sparkles, { class: 'size-4', 'aria-hidden': 'true' }), 'Ask']), h('a', { href: '/@acme/settings', class: 'flex size-10 items-center justify-center rounded-md', 'aria-label': 'Settings' }, h(Settings, { class: 'size-5', 'aria-hidden': 'true' }))] : h(AppearanceToggle)),
    ...(appBar
        ? {
              mark: () => h('img', { src: tile, alt: '', class: 'h-full w-auto' }),
              bar: () => h('div', { class: 'min-w-0', 'data-global-search': '' }, h('div', { class: 'relative w-52 xl:w-64' }, h('div', { class: 'relative min-w-0', 'data-global-search-box': '' }, h('input', { type: 'search', 'aria-label': 'Search', placeholder: 'Search reference, contact…', class: 'h-9 w-full rounded-md border border-current/20 bg-background px-3 py-0 pr-10 text-sm text-foreground', 'data-global-search-input': '' })))),
          }
        : ownBar
          ? { bar: () => h('div', { class: 'min-w-0', 'data-global-search': '' }, h('div', { class: 'relative w-52' }, h('input', { type: 'search', 'aria-label': 'Search', placeholder: 'Search…', class: 'h-9 w-full rounded-md border px-3 text-sm' }))) }
          : {}),
    default: query.has('notices') ? () => [h(ShellNotice, { tone: 'warning', text: "Test mode: messages only go to your team's own phones and inboxes.", action: { label: 'Messaging settings', href: '/@acme/settings/messaging' } }), body()] : body,
};
// `&notices`: two ShellNotices in the shell's pinned stack. The page mounts a warning with a link; a module mount (its own Vue app beside the shell, as an
// app's mounts are) adds a support session with a button. window.kitNoticeActions counts that button's `action`; window.kitDropNotice() unmounts the mount.
if (query.has('notices')) {
    const holder = document.body.appendChild(document.createElement('div'));
    const w = window as unknown as { kitNoticeActions: number; kitDropNotice: () => void };
    w.kitNoticeActions = 0;
    const mount = createApp({ render: () => h(ShellNotice, { tone: 'info', text: "You're signed in as Ada Example to help Harbour Dental.", action: { label: 'End session' }, onAction: () => { w.kitNoticeActions++; } }) });
    // Mounted before the shell is: the outlet draws what was registered before it existed.
    mount.mount(holder);
    w.kitDropNotice = () => mount.unmount();
}
// `?late`: the bar mounts with no navigation and window.kitShowNavigation() hands it the pages afterwards.
const state = reactive(query.has('late') ? { ...shell, navigation: [] as typeof navigation } : shell);
(window as unknown as { kitShowNavigation: () => void }).kitShowNavigation = () => { state.navigation = navigation; };
const tile = `data:image/svg+xml,${encodeURIComponent('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 32 32" width="32" height="32"><rect width="32" height="32" rx="6" fill="#e0a800"/></svg>')}`;
// The app bar mounts once its font has loaded, so the first measure is of the real text.
const fonts = appBar
    ? Promise.all(([[400, inter400], [500, inter500], [600, inter600]] as const).map(([weight, url]) => { const face = new FontFace('Inter', `url(${url})`, { weight: String(weight) }); document.fonts.add(face); return face.load(); })).then(() => { document.documentElement.style.fontFamily = 'Inter, sans-serif'; })
    : Promise.resolve();
// `?notifications` (`=empty` for none): the notification centre on (`kitNotificationCentre`), inertiaui/notifications' real NotificationCenter handed over as
// an app's app.ts does, and the inbox the server shares (`inertiauiInbox`). run.mjs answers its JSON endpoints under /_inertia-notifications from its own store.
// `&live=echo`: broadcasting on (`kitNotificationCentreLive`), with a stand-in for the app's Laravel Echo handed over beside initNotifications; the inbox names
// the private channel App.Models.User.7, and window.kitEcho.emit(channel, event, payload) delivers what Reverb would. `&live=poll`: polling every second.
// `&page`: the notifications page on (`kitNotificationCentrePage`, the panel's View all link). `&preferences`: preferences on (`kitNotificationPreferences`, the page's link to them). `&notifications-page`: that page itself, the shell's real
// Workspace/Notifications/Page.vue in the Layout at /me/notifications, its first page of the `notifications` scroll prop from window.kitNotificationsFirst
// (run.mjs sets it as the server's Inbox::page() would, and answers the page's own visits).
const notifications = query.get('notifications');
const live = query.get('live');
const listPage = query.has('notifications-page');
type Listener = (payload: unknown) => void;
const echoChannels = new Map<string, Map<string, Listener>>();
const echo = {
    private(name: string) {
        const listeners = echoChannels.get(name) ?? new Map<string, Listener>();
        echoChannels.set(name, listeners);
        const channel = { listen: (event: string, callback: Listener) => { listeners.set(event, callback); return channel; }, stopListening: (event: string) => { listeners.delete(event); return channel; } };
        return channel;
    },
    socketId: () => 'synthetic.socket',
};
(window as unknown as { kitEcho: unknown }).kitEcho = { listening: () => [...echoChannels].flatMap(([name, listeners]) => [...listeners.keys()].map((event) => `${name} ${event}`)), emit: (name: string, event: string, payload: unknown) => echoChannels.get(name)?.get(event)?.(payload) };
if (notifications !== null) bridgeNotificationCentre({ NotificationCenter, NotificationList, initNotifications, ...(live === 'echo' ? { echo } : {}) });
const unread = notifications === 'empty' ? 0 : listPage ? 25 : 2;
const inbox = notifications === null ? {} : { kitNotificationCentre: true, ...(live ? { kitNotificationCentreLive: { broadcast: live === 'echo', poll: live === 'poll' ? 1000 : null } } : {}), ...(query.has('page') || listPage ? { kitNotificationCentrePage: '/me/notifications' } : {}), ...(query.has('preferences') ? { kitNotificationPreferences: '/me/notifications/preferences' } : {}), inertiauiInbox: { url: '/_inertia-notifications', channel: live === 'echo' ? 'App.Models.User.7' : null, announcementsChannel: null, user: 'synthetic-ada', allowedActions: ['snooze', 'archive', 'mute'], selectable: true, categoryFilter: [], tabs: [], pause: null, push: null, unread, unseen: unread, categories: [], latest: null, latestIds: [], revision: 1, context: 'acme' } };
const first = listPage ? (window as unknown as { kitNotificationsFirst: { props: Record<string, unknown>; scrollProps: unknown; mergeProps: string[] } }).kitNotificationsFirst : null;
if (first) slots.default = () => h(NotificationsPage);
// `?focus`: the Layout with a focus shell (session-ui's FocusShellData for the welcome steps), whose account cluster has Switch account and Sign out; a visit
// that lands on `Auth/Login` draws a stand-in sign-in page, so run.mjs can follow Switch account to sign in.
const focusShell = query.has('focus') ? { kind: 'focus', product: shell.product, user: shell.user, links: { sign_out: '/logout', switch_account: '/switch-account' }, step: { current: 1, total: 3, label: 'Your timezone' } } : null;
const SignIn = { render: () => h('h1', { class: 'p-8 text-xl font-semibold', 'data-sign-in': '' }, 'Sign in') };
const Shown = { render: () => h(Layout, { shell: focusShell ?? state, subNav: query.has('strip') ? 'strip' : undefined, breadcrumbs: trail.value }, slots) };
const layout = listPage ? { documentTitle: 'Notifications', title: 'Notifications', breadcrumbs: [], navigation: [] } : module === null ? { documentTitle: 'Shell' } : { documentTitle: title, title, breadcrumbs, navigation: query.has('no-tabs') ? [] : sidebar ? billingGroups.map(([group]) => ({ label: group, items: items.filter((item) => (item as { group?: string }).group === group), nested: false, sidebar: true })) : [{ label: record ? null : sectionLabel, items, ...(query.has('module-pills') ? { variant: 'secondary' } : {}) }, ...(child ? [{ label: child.label, items: child.items, nested: true }] : [])], width: query.get('width'), navigationHeader: breakout ? { label: 'Back to Admin', url: '/@acme/admin', trail: true } : null };
// `&environment`: outside production, the `environment` share the server sends (EnvironmentIndicator): the shell draws its 2px edge, named for a screen reader.
const environment = query.has('environment') ? { environment: { label: 'Staging', colour: '#d97706' } } : {};
(window as unknown as { kitInitialPage: unknown }).kitInitialPage = { component: 'Shell', props: { errors: {}, layout, ...inbox, ...environment, ...(first?.props ?? {}), ...(query.has('toast-position') ? { kitToasts: { position: query.get('toast-position') } } : {}) }, ...(first ? { scrollProps: first.scrollProps, mergeProps: first.mergeProps } : {}), url: first ? '/me/notifications' : module === null ? navigation[current].url : (child?.items.find((item) => item.current) ?? items.find((item) => item.current)!).url, version: null, flash: {}, clearHistory: false, encryptHistory: false };
void fonts.then(() => createInertiaApp({
    page: (window as unknown as { kitInitialPage: never }).kitInitialPage,
    resolve: (name: string) => (name === 'Auth/Login' ? SignIn : Shown),
    setup: ({ el, App, props, plugin }) => createApp({ render: () => h(App, props) }).use(plugin).mount(el),
    progress: false,
}));
