import { createInertiaApp } from '@inertiajs/vue3';
import { createApp, h } from 'vue';
import './app.css';
import ErrorPage from '@/pages/Workspace/Error/Page.vue';
import Layout from '@/pages/Workspace/Layout.vue';
import GuestShell from '@/pages/Workspace/Partials/GuestShell.vue';
import PublicShell from '@/pages/Workspace/Partials/PublicShell.vue';

// workspace-ui's error page (error.html, built with the auth pages by vite.auth.config.js) on the real @inertiajs/vue3, in each shell a host's layout
// callback may pick: `?shell=public` (a guest's error, the PublicShell), `guest` (the GuestShell with no title), `guest-titled` (the GuestShell given the
// page's title, as a host may pass it) and `app` (the signed-in Workspace Layout, whose <Page> draws the layout's title). `&lockup=<name>` turns the brand
// lockup on with that product name (no wordmark image, so the name is text). The product has a logomark (a data-URI mark) unless `&mark=none`: what the
// server sends while `kit.brand.logomark` is still the kit's placeholder and the app has no such file. `&status=419` is an expired page, with the server's
// message and its Reload action (session-ui's ErrorPages); `&status=403` a refusal, `&status=405` a method the URL doesn't take. `?shell=app-solo` is a
// signed-in person on a host with session-ui and no workspace-ui or workspaces (the app shell with no workspace, switcher or navigation), whose way back is
// `kit.errors.home_url` (`&home=`, else "/") with "Go to the home page". `&unpadded` mounts the PublicShell with `padded` false, the page in the host's
// own `px-6 pb-10` wrapper, and `&align-bars` with `align-bars` on the site measure, as a branded site does. A guest's way home is `home_url`, the server's
// `kit.errors.guest_home_url` (`&guest-home=`, else "/"). A 404's message says the page doesn't exist; any other, the refusal's copy. `&titled` gives the app
// a `title` callback, as Laravel's starter kit has. Invented names only.
const query = new URLSearchParams(window.location.search);
const kind = query.get('shell') ?? 'public';
// `&dark` paints the dark tokens.
if (query.has('dark')) document.documentElement.classList.add('dark');
const status = Number(query.get('status') ?? 404);
const title = { 403: 'Not allowed', 404: 'Page not found', 419: 'Page expired' }[status] ?? 'Something went wrong';
const mark = `data:image/svg+xml,${encodeURIComponent('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 32 32" width="32" height="32"><rect width="32" height="32" rx="8" fill="#52525b"/><circle cx="16" cy="16" r="7" fill="#fff"/></svg>')}`;
const product = { name: query.get('lockup') || 'Example Product', url: '/', logomark: query.get('mark') === 'none' ? null : mark, logomark_dark: null, wordmark: null, wordmark_dark: null, lockup: query.has('lockup') };
const app = {
    kind: 'app',
    account: { label: 'Account', url: '/account', current: false },
    product,
    workspace: { id: 1, name: 'Acme Workshop', url: '/@acme', settings: null, all: null, leave: null },
    switcher: { current: { id: 1, name: 'Acme Workshop' }, choices: [{ id: 1, name: 'Acme Workshop', slug: 'acme', current: true }], landings: '/me/switcher' },
    navigation: [{ label: 'Overview', url: '/@acme', current: false, group: 'main' }],
    user: { name: 'Ada Example', email: 'ada@example.test', initials: 'AE', avatar_url: null, avatar_url_2x: null, items: [] },
    links: { home: '/', switcher: '/workspaces', sign_in: '/login', sign_out: '/logout' },
    footer: { identity: 'Example Product', credit: '', links: [] },
    subNavigation: null,
    search: null,
};
const solo = { ...app, workspace: null, switcher: null, navigation: [] };
const shell = kind === 'app' ? app : kind === 'app-solo' ? solo : { kind: 'guest', product, footer: { identity: 'Example Product', credit: '', links: [] } };
const guestHome = query.get('guest-home') ?? '/';
const home = kind === 'app-solo' ? { recovery_url: query.get('home') ?? '/', recovery_label: 'Go to the home page' } : kind === 'app' ? { recovery_url: '/me/workspaces', recovery_label: 'Return to your workspaces' } : { recovery_url: guestHome, recovery_label: 'Go to the home page' };
const message = status === 404 ? 'This page doesn’t exist. It may have moved, or the link may be wrong.' : 'This request is unavailable. Your access or the resource may have changed.';
const props = { errors: {}, shell, layout: { documentTitle: title, title, breadcrumbs: [] }, title, status, home_url: kind.startsWith('app') ? home.recovery_url : guestHome, ...(status === 419 ? { message: 'This page was open too long, so it expired. Reload it and try again.', recovery_url: '/invoices/42/edit', recovery_label: 'Reload the page' } : { message, ...home }) };
const wrap = (page: object) => (kind === 'app' || kind === 'app-solo' ? h(Layout, { shell }, () => page) : kind === 'public' ? h(PublicShell, { signInUrl: '/login', padded: !query.has('unpadded'), ...(query.has('align-bars') ? { alignBars: true, width: 'site' } : {}) }, () => (query.has('unpadded') ? h('div', { class: 'px-6 pb-10' }, page) : page)) : h(GuestShell, { title: kind === 'guest-titled' ? title : undefined }, () => page));
createInertiaApp({
    page: { component: 'Workspace/Error/Page', props, url: '/invitations/not.a.token', version: null, flash: {}, clearHistory: false, encryptHistory: false } as never,
    resolve: () => ({ ...ErrorPage, layout: (_h: unknown, page: object) => wrap(page) }),
    setup: ({ el, App, props, plugin }) => createApp({ render: () => h(App, props) }).use(plugin).mount(el),
    ...(query.has('titled') ? { title: (title: string) => (title ? `${title} - Example Product` : 'Example Product') } : {}),
    progress: false,
});
