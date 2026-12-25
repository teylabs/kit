import { createInertiaApp, usePage } from '@inertiajs/vue3';
import { createApp, h, provide } from 'vue';
import './app.css';
import DashboardPage from '@/pages/Workspace/Dashboard/Page.vue';
import WidgetGrid from '@/pages/Workspace/Dashboard/Partials/WidgetGrid.vue';

// The dashboard's widget grid with every kit widget on (dashboard.html, built with the auth pages by vite.auth.config.js), on the real @inertiajs/vue3, so the
// People widget's ScrollList reads its list prop as in an app. `?dark` paints the dark tokens; `?setup` renders the whole dashboard Page with the setup banner
// (`kit.setup`, "1 of 4 set up · next: Workspace branding") above the grid; `&alert` makes it the alert a newly failing setup row brings back; `?solo` sends the setup frame alone; `?wide` sets the wide aside; `&done` (with `?setup`) marks every personal step done; `?sorted` adds an
// "Ongoing items" card first in main with a Sort by control ("Last touched" by default), whose rows `window.kitOngoing(order)` builds (`kitOngoing(order, key, title, set)` for
// another such card; with `&two`, a "Follow-ups" one follows it; with `&see-all`, the "Open cases" list card follows them; each card's Sort by token names it and
// the widgets the page was drawn with, `set=drawn`); `window.kitPage` is the live Inertia page, so a check can see which props a visit kept; `?tall` gives Recent activity a `loadingHeight` of 18rem; `?lead` makes Recent activity (main) a `lead` card, `?lead=aside` the You card; `?see-all` adds an
// "Open cases" list card first in main, 30 linked rows in a ScrollList with its see-all ("All cases") in the footer and its title linking there too (and, as
// the server sends it, also a header action the card must not draw twice), and a "Cases this week" stat card last in the aside with its see-all in the header,
// a count of 42 and `linkTitle: false` (a plain title). `?seamless` adds an app's "Post an update" widget first in main: a `headless` frame whose body is
// the kit Composer alone (resources/js/widgets/Post.vue), so the card has no title bar or heading. `&shell` (with `?setup` or `?actions`) draws the Page as in the
// shell (`kit.shell`), so its head shows the eyebrow and the greeting as the h1, in place of this harness's own heading. Invented people only.
const query = new URLSearchParams(window.location.search);
if (query.has('shell')) document.querySelector('main > h1')?.remove();
if (query.has('dark')) document.documentElement.classList.add('dark');
const frame = (key: string, title: string, component: string, region: 'main' | 'aside') => ({ key, title, component, kind: region === 'main' ? 'feed' : 'status', region, span: { md: 6, lg: 6 }, state: 'ready', empty: null, error: null, actions: [] as object[] });
const person = (id: string, title: string, description: string) => ({ id, title, url: null, description, meta: [], badges: [], variant: null, group: null, actions: [] });
const step = (key: string, label: string, state: string, detail: string, required = false) => ({ key, label, state, detail, reason: null, required, action: state === 'done' ? null : { label: 'Set up', url: `/welcome/${key}`, name: key } });
const banner = query.has('alert')
    ? { mode: 'alert', done: 0, total: 0, next: null, continue_url: '/welcome', alert: { label: 'Sending domain', detail: 'Check its DNS records, then Check now.', url: '/@acme/settings/mail' }, dismiss_url: '/@acme/setup/banner' }
    : { mode: 'progress', done: 1, total: 4, next: 'Workspace branding', continue_url: '/welcome', alert: null, dismiss_url: '/@acme/setup/banner' };
// `&failed` sends kit.setup as the error frame a throwing widget becomes (FailedWidget): no banner, so the page leaves it in the grid as an error card.
const setup = query.has('failed')
    ? { ...frame('kit.setup', 'Set up this workspace', 'setup', 'aside'), kind: 'setup', state: 'error', error: { message: "This couldn't load.", retry: { label: 'Retry', url: '/@acme', method: 'get', key: 'kit.setup' } } }
    : { ...frame('kit.setup', 'Set up this workspace', 'setup', 'aside'), kind: 'setup', headless: true, banner };
// `&avatar=photo` gives the You card a photo; `&avatar=broken` a photo URL that fails to load (the initials must show instead).
const youAvatar = query.get('avatar') === 'photo' ? { url: '/kit-avatar.png', url_2x: '/kit-avatar.png' } : query.get('avatar') === 'broken' ? { url: '/missing-avatar.png', url_2x: '/missing-avatar.png' } : null;
const all = [
    { ...frame('kit.you', 'You', 'you', 'aside'), actions: [{ label: 'Edit', url: '/me/profile', method: 'get', key: 'profile' }], person: { name: 'Ada Example', email: 'ada@example.test', initials: 'AE', avatar: youAvatar, role: 'Owner', workspace: 'Acme', timezone: 'America/New_York' }, ...(query.get('lead') === 'aside' ? { lead: true } : {}), checklist: query.has('setup') ? [step('timezone', 'Your timezone', 'done', 'Confirm the timezone your dates and times show in', true), step('photo', 'Your photo', query.has('done') ? 'done' : 'pending', 'Add a photo so teammates know who you are')] : [] },
    { ...frame('kit.activity', 'Recent activity', 'activity', 'main'), ...(query.has('tall') ? { loadingHeight: '18rem' } : {}), ...(query.get('lead') === '' ? { lead: true } : {}), items: [{ id: 'a1', kind: 'activity', headline: { html: '<strong>Ada Example</strong> · Settings updated' }, occurredAt: '2026-11-06T10:00:00Z', timestamp: null, timestampTitle: null, intent: null, meta: [], count: null, truncated: false, children: [], day: null }] },
    { ...frame('kit.people', 'People', 'people', 'aside'), list: 'people', actions: [{ label: 'Manage people', url: '/settings/people', method: 'get', key: 'manage' }] },
    ...(query.has('setup') ? [setup] : []),
];
const ongoingRows: Record<string, string[]> = { touched: ['Roof survey', 'Lease renewal', 'Boiler check'], opened: ['Boiler check', 'Roof survey', 'Lease renewal'], due: ['Lease renewal', 'Boiler check', 'Roof survey'] };
const ongoing = (order: string, key = 'app.ongoing', title = 'Ongoing items', set = 'drawn') => ({
    ...frame(key, title, 'activity', 'main'), kind: 'task',
    items: ongoingRows[order].map((title, i) => ({ id: `${order}-${i}`, kind: 'activity', headline: { text: title }, occurredAt: '2026-11-06T10:00:00Z', timestamp: null, timestampTitle: null, intent: null, meta: [], count: null, truncated: false, children: [], day: null })),
    sortBy: { label: 'Sort by', options: [{ key: 'touched', label: 'Last touched' }, { key: 'opened', label: 'Newest' }, { key: 'due', label: 'Due soonest' }], current: order, url: `/@acme/widgets/${key}/sort`, method: 'put', reload: ['widgets'], token: `widget=${key}&set=${set}` },
});
(window as unknown as { kitOngoing: unknown }).kitOngoing = ongoing;
const seeAll = { label: 'All cases', url: '/@acme/cases', count: null, placement: 'footer' };
const alias = { label: 'All cases', url: '/@acme/cases', method: 'get', key: 'see-all' };
const cases = { key: 'cases', title: 'Open cases', state: 'ready', data: Array.from({ length: 30 }, (_, i) => ({ ...person(`c${i + 1}`, `Case ${101 + i}`, i % 2 ? 'Waiting on a reply' : 'Open'), url: `/@acme/cases/${101 + i}` })), empty: null, error: null };
const casesCard = { ...frame('app.cases', 'Open cases', 'people', 'main'), kind: 'task', list: 'cases', seeAll, actions: [alias] };
const statCard = { ...frame('app.case-stats', 'Cases this week', 'stat', 'aside'), seeAll: { ...seeAll, count: 42, placement: 'header', linkTitle: false }, actions: [alias] };
const post = { ...frame('app.post', 'Post an update', 'post', 'main'), kind: 'task', headless: true };
const widgets = query.has('seamless') ? [post, ...all] : query.has('solo') ? [setup] : query.has('sorted') ? [ongoing('touched'), ...(query.has('two') ? [ongoing('touched', 'app.followups', 'Follow-ups')] : []), ...(query.has('see-all') ? [casesCard] : []), ...all] : query.has('see-all') ? [casesCard, ...all, statCard] : all;
const people = { key: 'people', title: 'People', state: 'ready', data: [person('1', 'Ada Example', 'Owner'), person('2', 'Ben Sample', 'Member')], empty: null, error: null };
// `?legacy`: the whole dashboard Page with a `welcome` prop, as an app on the pre-0.15.41 WelcomeCardData still sends it; since 0.17 the Page renders no card for it.
const welcome = { title: 'Welcome to Acme, Ada.', body: 'Your workspace is ready.', dismiss: { label: 'Dismiss welcome', url: '/me/welcome/1', method: 'delete' }, checklist: [{ id: 'timezone', label: 'Your timezone', hint: 'Confirm your timezone', url: '/welcome/timezone', state: 'done' }, { id: 'photo', label: 'Your photo', hint: 'Add a photo', url: '/welcome/photo', state: 'skipped' }], done: 1, total: 2 };
// `?actions`: the whole dashboard Page with header actions as `Registry::dashboardActions()` sends them: New booking (primary), Log mail, New sale and two more.
const act = (key: string, label: string, priority: string | null = null) => ({ key, label, url: `/@acme/${key}`, method: 'get', priority, disabled: false, reason: null, confirm: null, destructive: false });
const headerActions = [act('booking', 'New booking', 'primary'), act('mail', 'Log mail'), act('sale', 'New sale'), act('guest', 'Add guest'), act('export', 'Export day')];
const Page = query.has('actions') || query.has('setup')
    ? { props: ['widgets'], setup() { if (query.has('shell')) provide('kit.shell', true); (window as unknown as { kitPage: unknown }).kitPage = usePage(); }, render(this: { widgets: object[] }) { return h(DashboardPage as never, { title: 'Dashboard', workspace: 'Acme', next_label: 'Open settings', next_url: '/settings', greeting: 'Good morning, Ada', widgets: this.widgets, aside: query.has('wide') ? 'wide' : 'narrow', actions: query.has('actions') ? headerActions : [] }); } }
    : query.has('legacy')
    ? { props: ['widgets'], render(this: { widgets: object[] }) { return h(DashboardPage as never, { title: 'Dashboard', workspace: 'Acme', next_label: 'Open settings', next_url: '/settings', greeting: 'Good morning, Ada', welcome, widgets: this.widgets, aside: 'narrow' }); } }
    : { props: ['widgets'], setup() { (window as unknown as { kitPage: unknown }).kitPage = usePage(); }, render(this: { widgets: object[] }) { return h(WidgetGrid, { widgets: this.widgets, aside: query.has('wide') ? 'wide' : 'narrow' }); } };
(window as unknown as { kitInitialPage: unknown }).kitInitialPage = { component: 'Dashboard', props: { errors: {}, widgets, people, cases }, url: '/@acme', scrollProps: { people: { pageName: 'people', previousPage: null, nextPage: null, currentPage: 1, reset: false }, cases: { pageName: 'cases', previousPage: null, nextPage: null, currentPage: 1, reset: false } }, version: null, flash: {}, clearHistory: false, encryptHistory: false };
createInertiaApp({
    page: (window as unknown as { kitInitialPage: never }).kitInitialPage,
    resolve: () => Page,
    setup: ({ el, App, props, plugin }) => createApp({ render: () => h(App, props) }).use(plugin).mount(el),
    progress: false,
});
