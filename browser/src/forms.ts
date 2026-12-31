import { createInertiaApp, router } from '@inertiajs/vue3';
import { type SetupContext, Suspense, createApp, h, ref } from 'vue';
import './app.css';
import Toaster from '@/components/Kit/Feedback/Toaster.vue';
import { auditPasswordManagerFields } from '@/components/Kit/Form/passwordManagers';
import General from '@/pages/Workspace/Settings/General/Page.vue';
import Email from '@/pages/Workspace/Settings/Email/Page.vue';
import PlatformMail from '@/pages/Workspace/Settings/PlatformMail/Page.vue';
import Setup from '@/pages/Workspace/Settings/Setup/Page.vue';
import Profile from '@/pages/Workspace/Account/Profile/Page.vue';
import Password from '@/pages/Workspace/Account/Password/Page.vue';
import Security from '@/pages/Workspace/Account/Security/Page.vue';
import DeleteAccount from '@/pages/Workspace/Account/Delete/Page.vue';
import NotificationsAccount from '@/pages/Workspace/Account/Notifications/Page.vue';
import { NotificationCenter, NotificationPreferences } from '@inertiaui/notifications-vue';
import { bridgeNotificationCentre } from '@/components/Kit/Feedback/inertiaui';
import WelcomeTimezone from '@/pages/Welcome/Timezone/Page.vue';
import WelcomePhoto from '@/pages/Welcome/Photo/Page.vue';
import Notes from '@/pages/Workspace/Notes/Index/Page.vue';
import WorkspaceLayout from '@/pages/Workspace/Layout.vue';
import AccountLayout from '@/pages/Workspace/Account/Layout.vue';

// The settings forms (forms.html, built with the auth pages by vite.auth.config.js) on the real @inertiajs/vue3, with the shell's Toaster, so run.mjs fills
// each form as a person would, presses Save and reads what comes back. The page object is the server's: the first load asks for it with X-Inertia, as a
// reload would, and run.mjs answers that and every visit from its own store, so a saved value shows only if it was posted and kept.
const pages: Record<string, object> = { 'Workspace/Settings/General/Page': General, 'Workspace/Settings/Email/Page': Email, 'Workspace/Settings/PlatformMail/Page': PlatformMail, 'Workspace/Settings/Setup/Page': Setup };
// The account and session forms (batch 3c): Account › Profile (with the photo), Password, Security (two-factor, recovery codes, passkeys, other sessions) and
// Delete account, the welcome flow's timezone and photo steps, and the notes wall.
Object.assign(pages, {
    'Workspace/Account/Profile/Page': Profile,
    'Workspace/Account/Password/Page': Password,
    'Workspace/Account/Security/Page': Security,
    'Workspace/Account/Delete/Page': DeleteAccount,
    'Workspace/Account/Notifications/Page': NotificationsAccount,
    'Welcome/Timezone/Page': WelcomeTimezone,
    'Welcome/Photo/Page': WelcomePhoto,
    'Workspace/Notes/Index/Page': Notes,
});
// `&shell`: the Account pages sit in the app's persistent layouts, as a host's resolver nests them: the Workspace Layout (which owns the document title,
// from the page's `layout.documentTitle`) around the Account folder's Layout.vue (the SettingsFrame sidebar), so moving between sections keeps both mounted.
const shell = {
    kind: 'app',
    account: { label: 'Account', url: '/account', current: true },
    product: { name: 'Example Product', url: '/', logomark: null, logomark_dark: null, wordmark: null, wordmark_dark: null, lockup: false },
    workspace: null,
    switcher: null,
    navigation: [],
    user: { name: 'Robin Vale', email: 'robin@example.test', initials: 'RV', avatar_url: null, avatar_url_2x: null, items: [] },
    links: { home: '/', switcher: '/workspaces', sign_in: '/login', sign_out: '/logout' },
    footer: { identity: 'Example Product', credit: '', links: [] },
    subNavigation: null,
    search: null,
};
// window.kitShellTitle(false) turns the Layout's `documentTitle` off, handing the title back to the pages.
const shellTitle = ref(true);
(window as unknown as { kitShellTitle: (on: boolean) => void }).kitShellTitle = (on) => { shellTitle.value = on; };
const Shell = { render() { return h(WorkspaceLayout, { shell, documentTitle: shellTitle.value }, this.$slots); } };
// window.kitVisit(url): an Inertia visit, for a page that has no link to where the test goes.
(window as unknown as { kitVisit: (url: string) => void }).kitVisit = (url) => router.visit(url);
// `&overlap`: a host whose outermost persistent layout is a <Suspense> boundary, and whose pages outside Account sit in another wrapper around the same
// Workspace Layout. A visit between the two swaps Suspense's child, so Suspense mounts the new Workspace Layout (which writes the title) before it unmounts
// the old one: for a moment both are mounted.
const overlap = new URLSearchParams(window.location.search).has('overlap');
const OtherShell = { render() { return h(WorkspaceLayout, { shell, documentTitle: shellTitle.value }, this.$slots); } };
const Boundary = { setup: (_: unknown, { slots }: SetupContext) => () => h(Suspense, null, { default: () => slots.default?.() }) };
// `&async` adds an async component inside each Workspace Layout: Suspense then keeps the old one mounted across a flush, so its watcher sees the new page.
const slow = new URLSearchParams(window.location.search).has('async') ? [{ async setup(_: unknown, { slots }: SetupContext) { await new Promise((done) => setTimeout(done, 50)); return () => slots.default?.(); } }] : [];
const layout = new URLSearchParams(window.location.search).has('shell')
    ? (name: string) => (overlap ? (name.startsWith('Workspace/Account/') ? [Boundary, Shell, AccountLayout, ...slow] : [Boundary, OtherShell, ...slow]) : name.startsWith('Workspace/Account/') ? [Shell, AccountLayout] : Shell)
    : undefined;
const lazy = new URLSearchParams(window.location.search).has('lazy');
// Account › Notifications (kit.notification_centre.preferences): the app hands over inertiaui/notifications' NotificationCenter and NotificationPreferences, as
// its app.ts does; `&unbridged` leaves the preferences out. `&dark` paints the dark tokens.
const search = new URLSearchParams(window.location.search);
bridgeNotificationCentre(search.has('unbridged') ? { NotificationCenter } : { NotificationCenter, NotificationPreferences });
if (search.has('dark')) document.documentElement.classList.add('dark');
const response = await fetch(window.location.href, { headers: { 'X-Inertia': 'true', Accept: 'text/html, application/xhtml+xml' } });
const initial = await response.json();
// `&titled`: a host's own title callback, as Laravel's starter kit has. Inertia's head manager then always holds a title of its own, and each head update
// removes every <title> it doesn't manage.
const titled = new URLSearchParams(window.location.search).has('titled');
// window.kitAuditPasswordManagers: the kit's password-manager audit (docs/password-managers.md), for run.mjs to run over the rendered page.
(window as unknown as { kitAuditPasswordManagers: typeof auditPasswordManagerFields }).kitAuditPasswordManagers = auditPasswordManagerFields;
createInertiaApp({
    page: initial,
    ...(titled ? { title: (title: string) => (title ? `${title} - Example Product` : 'Example Product') } : {}),
    // `&lazy`: each page resolves a task later, as a host's code-split import() does.
    resolve: (component: string) => (lazy ? new Promise((done) => setTimeout(() => done(pages[component]))) : pages[component]),
    ...(layout ? { layout } : {}),
    setup: ({ el, App, props, plugin }) => createApp({ render: () => [h(App, props), h(Toaster)] }).use(plugin).provide('kit.shell', true).mount(el),
    progress: false,
});
