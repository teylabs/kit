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
// message and its Reload action (WorkspaceUiProvider's renderer); `&status=403` a refusal. Invented names only.
const query = new URLSearchParams(window.location.search);
const kind = query.get('shell') ?? 'public';
// `&dark` paints the dark tokens.
if (query.has('dark')) document.documentElement.classList.add('dark');
const status = Number(query.get('status') ?? 404);
const title = { 403: 'Not allowed', 419: 'Page expired' }[status] ?? 'Page not found';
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
const shell = kind === 'app' ? app : { kind: 'guest', product, footer: { identity: 'Example Product', credit: '', links: [] } };
const props = { errors: {}, shell, layout: { documentTitle: title, title, breadcrumbs: [] }, title, status, ...(status === 419 ? { message: 'This page was open too long, so it expired. Reload it and try again.', recovery_url: '/invoices/42/edit', recovery_label: 'Reload the page' } : { message: 'This request is unavailable. Your access or the resource may have changed.', recovery_url: '/me/workspaces', recovery_label: 'Return to your workspaces' }) };
const wrap = (page: object) => (kind === 'app' ? h(Layout, { shell: app }, () => page) : kind === 'public' ? h(PublicShell, { signInUrl: '/login' }, () => page) : h(GuestShell, { title: kind === 'guest-titled' ? title : undefined }, () => page));
createInertiaApp({
    page: { component: 'Workspace/Error/Page', props, url: '/invitations/not.a.token', version: null, flash: {}, clearHistory: false, encryptHistory: false } as never,
    resolve: () => ({ ...ErrorPage, layout: (_h: unknown, page: object) => wrap(page) }),
    setup: ({ el, App, props, plugin }) => createApp({ render: () => h(App, props) }).use(plugin).mount(el),
    progress: false,
});
