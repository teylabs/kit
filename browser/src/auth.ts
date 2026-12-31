import { createInertiaApp } from '@inertiajs/vue3';
import { createApp, h } from 'vue';
import './app.css';
import PasskeyOffer from '@/components/Kit/Feedback/PasskeyOffer.vue';
import GuestShell from '@/pages/Workspace/Partials/GuestShell.vue';
import { applyFormDefaults } from '@/components/Kit/Form/formDefaults';
import { auditPasswordManagerFields } from '@/components/Kit/Form/passwordManagers';
import kitLanding from '../../tests/fixtures/settings-landing/kit.json';
import appraisalLanding from '../../tests/fixtures/settings-landing/appraisal.json';

// session-ui's guest pages on the real @inertiajs/vue3 (auth.html?auth=Login and so on; vite.auth.config.js), so <Form>'s props, options and Inertia's own
// error modal behave as in an app. The test answers each request with Playwright's page.route: an Inertia response (X-Inertia, with `errors`), or a plain
// one (Laravel's 429 HTML from `throttle:`). `kitUi.form` is the kit's `ui` lang copy as the server shares it; `status` (?status=) a view model's flashed status.
// Register takes ?flow=: `invited` (the address shown as text and posted through `submit`) or `workspace` (shown, not posted), a host's own sign-up through the
// view model; without it, Fortify's open /register. `?register` gives Login its "Create an account" link. Any other page a response names (the invitation page
// a redirect lands on) is a stand-in that shows its `status`, unless the page under test is that page (`?auth=Auth/Invitation/Show`). `?passkey` gives Login
// Fortify's passkey sign-in endpoints, so Sign in with a passkey shows where the browser can. `?email` gives Login the address just reset (its `email`).
const pages = import.meta.glob(['@/pages/Auth/*/Page.vue', '@/pages/Mcp/Authorize/Page.vue', '@/pages/Workspace/Account/Security/Page.vue', '@/pages/Workspace/Sections/Index/Page.vue', '@/pages/Workspace/Settings/Connections/Page.vue'], { eager: true }) as Record<string, { default: object }>;
// ?auth=PasskeyOffer: the post-sign-up passkey offer (core's PasskeyOffer) on a bare page, with the shared `passkeyOffer` as session-ui shares it: Fortify's
// registration and its password confirmation (`&noconfirm`: the host turned that off, so no confirm_url).
const invitationPage = Object.values(import.meta.glob('@/pages/Auth/Invitation/Show/Page.vue', { eager: true }))[0] as { default: object };
const offerPage = { default: { render: () => h('main', [h(PasskeyOffer)]) } };
const elsewhere = { default: { props: ['status'], render(this: { status: string | null }) { return h('p', { 'data-elsewhere': '' }, this.status ?? ''); } } };
const query = new URLSearchParams(window.location.search);
const name = query.get('auth') ?? 'Login';
// `&dark` paints the dark tokens, on the page too (the guest pages draw no ground of their own here).
if (query.has('dark')) document.documentElement.classList.add('dark', 'bg-background');
const flow = query.get('flow');
const urls: Record<string, string> = { Login: '/login', Register: flow === 'invited' ? '/invitations/token/register' : flow === 'workspace' ? '/invite/token/register' : '/register', ForgotPassword: '/forgot-password', ResetPassword: '/reset-password/token', ConfirmPassword: '/user/confirm-password', VerifyEmail: '/email/verify', PasskeyOffer: '/dashboard', 'Workspace/Account/Security': '/me/security', 'Workspace/Settings/Connections': '/@acme/settings/connections' };
const register = {
    heading: flow ? 'Create your account' : 'Create an account',
    lead: flow === 'invited' ? 'You have been invited to join Northwind Farms.' : flow ? null : 'Enter your details below to create your account',
    action: urls.Register,
    submitLabel: flow === 'workspace' ? 'Create account and workspace' : 'Create account',
    emailHint: flow ? 'The invitation was sent to this address.' : null,
    submit: flow === 'invited' ? { email: 'ada@example.com' } : [],
    throttleMessage: flow ? 'Too many attempts with this invitation. Wait a minute, then try again.' : null,
    login: '/login',
    // `&legal=<n>`: the first n of the terms, the privacy policy and the acceptable use policy, linked under the button.
    // `&legal=missing`: a payload from a host older than the `legal` prop, with no key at all.
    legal: query.get('legal') === 'missing' ? undefined : [{ label: 'terms of service', url: '/terms' }, { label: 'privacy policy', url: '/privacy' }, { label: 'acceptable use policy', url: '/acceptable-use' }].slice(0, Number(query.get('legal') ?? 0)),
};
// ?auth=Mcp/Authorize: mcp's consent page with an invented assistant, two scopes, one workspace (`&two`: a second) and one opt-in grant; `&unchosen`: no
// workspace chosen yet.
const consent = { client: 'Acme Assistant', scopes: [{ key: 'read', label: 'Read your workspace data' }, { key: 'write', label: 'Create and edit records' }], workspaces: [{ id: 1, name: 'Northwind Farms' }, ...(query.has('two') ? [{ id: 2, name: 'Globex Labs' }] : [])], workspace: query.has('unchosen') ? null : 1, approve_url: '/oauth/authorize', deny_url: '/oauth/authorize', auth_token: 't', csrf_token: 'c', redirect_host: 'assistant.example.com', registered: false, grants: [{ scope: 'files', label: 'Files', explains: 'read uploaded files', checked: false }] };
// ?auth=Workspace/Settings/Connections: mcp's AI assistants page with no connection yet, so it offers the address and the "add an assistant" cards, as
// AssistantClients::for('https://northwind.example.com/mcp', 'Northwind Farms') builds them (tests/McpServerConfigCheck.php checks the server's side).
const mcpUrl = 'https://northwind.example.com/mcp';
const steps = (who: string) => [`Sign in when ${who} asks, then come back here to approve it.`];
// `&approve`: an assistant waiting for approval, with a required scope and two to tick.
const approving = query.has('approve');
const connections = {
    pending: approving ? [{ id: 't1', label: 'Acme Assistant' }] : [],
    scopes: approving ? [{ key: 'read', description: 'Read workspace records', required: true }, { key: 'write', description: 'Create and edit records', required: false }, { key: 'files', description: 'Read uploaded files', required: false }] : [],
    table: { rows: [], columns: [], sort: null, search: null, filters: {}, tabs: [], pagination: { page: 1, perPage: 10, total: 0, from: null, to: null, lastPage: 1 }, emptyState: 'first-use' },
    approve: approving ? { label: 'Approve', url: '/@acme/settings/connections/approve', method: 'post', disabled: false, reason: null, confirm: null, key: 'approve', destructive: false, intent: null, group: null, menu: false } : null,
    intent_key: 'k',
    server_url: mcpUrl,
    allowed: true,
    cards: true,
    // `&sections`: the app's Photo reading and Keys sections placed among the kit's, as ConnectionController sends kit.mcp.page.sections (most used first,
    // the switch last); else the kit's four in their default order.
    sections: query.has('sections')
        ? [
              { key: 'PhotoReading', component: 'PhotoReading', props: { plan: 'Pro' } },
              { key: 'connections', component: null, props: {} },
              { key: 'AgentKeys', component: 'AgentKeys', props: { keys: [{ id: 1, name: 'Stock sync', used: 'Last used today' }, { id: 2, name: 'Nightly export', used: 'Never used' }] } },
              { key: 'approve', component: null, props: {} },
              { key: 'add', component: null, props: {} },
              { key: 'access', component: null, props: {} },
          ]
        : ['approve', 'connections', 'add', 'access'].map((key) => ({ key, component: null, props: {} })),
    // `&toggle`: the app supplies kit.mcp.page.toggle, so the page draws the "Let agents connect" switch (`&readonly`: a viewer without the manage ability).
    access: query.has('toggle') ? { on: true, save: query.has('readonly') ? null : { label: 'Save', url: '/@acme/settings/connections/allowed', method: 'put' } } : null,
    assistants: [
        { key: 'claude-ai', label: 'Claude', summary: 'In Claude on the web or the desktop app.', install: null, command: null, steps: ['Open Claude, then Settings → Connectors → Add custom connector.', 'Paste the address above and name it "Northwind Farms".', ...steps('Claude')] },
        { key: 'chatgpt', label: 'ChatGPT', summary: 'In ChatGPT on the web.', install: null, command: null, steps: ['Open ChatGPT, then Settings → Connectors, and turn on developer mode if it asks.', 'Create a connector, paste the address above and name it "Northwind Farms".', ...steps('ChatGPT')] },
        { key: 'claude-code', label: 'Claude Code', summary: 'In your terminal.', install: null, command: `claude mcp add --transport http northwind-farms ${mcpUrl}`, steps: ['Run the command in your terminal.', 'Run /mcp in Claude Code and choose to sign in.', 'Come back here to approve it.'] },
        { key: 'amp', label: 'Amp', summary: 'In your terminal, for every Amp client.', install: null, command: `amp mcp remote --personal add northwind-farms ${mcpUrl}`, steps: ['Run the command in your terminal.', 'Sign in when an Amp thread asks, or run amp mcp remote --personal login northwind-farms.', 'Come back here to approve it.'] },
        { key: 'cursor', label: 'Cursor', summary: 'One click, in the Cursor app.', install: { key: null, label: 'Add to Cursor', url: 'cursor://anysphere.cursor-deeplink/mcp/install?name=northwind-farms&config=e30=', method: 'get' }, command: null, steps: ['Choose Add to Cursor and confirm in the app.', ...steps('Cursor')] },
        { key: 'vscode', label: 'VS Code', summary: 'One click, in VS Code.', install: { key: null, label: 'Add to VS Code', url: 'vscode:mcp/install?%7B%7D', method: 'get' }, command: null, steps: ['Choose Add to VS Code and confirm in the editor.', 'Sign in when it asks, then come back here to approve it.'] },
    ],
};
// ?auth=Auth/Invitation/Show: workspace-ui's invitation page, invented names, in `&state=` (`ready` by default; `&other`: signed in as another account than the
// one invited, so it offers Join as, Switch account and Cancel; `&note`: the inviter's note; `wrong_account`).
const invitation = { title: query.get('title') ?? 'Join Northwind Farms', state: query.get('state') ?? 'ready', message: '', invitation: { workspace: 'Northwind Farms', inviter: 'Grace Hopper', role: 'member', email: 'ada@example.com', message: query.has('note') ? 'Welcome aboard! The spring planting schedule is in Projects.' : null }, signed_in_as: query.has('other') || query.get('state') === 'wrong_account' ? 'ada@work.example.com' : 'ada@example.com', other_email: query.has('other'), accept_url: '/invitations/token/accept', register_url: '/invitations/token/register', login_url: '/login', workspace_url: null, verify_url: null };
// ?auth=Workspace/Account/Security: Settings › Security with two-factor off, one passkey, and Fortify's passkey endpoints with its password confirmation (`&noconfirm`: the host turned
// that confirmation off, so no confirm_url).
// The security log's section, as SecurityViewModel::log() sends it: empty until there are events.
const securityLog = (events: unknown[]) => ({ title: 'Security log', description: 'Your recent sign-ins and security changes. Only you can see this.', state: events.length ? 'ready' : 'empty', empty: { variant: 'first-use', title: 'Nothing yet', description: 'Your sign-ins and security changes show up here.', action: null }, error: null, actions: [], segments: [], sortBy: null, seeAll: null, maxHeight: null });
(window as unknown as { kitSecurityLog: unknown }).kitSecurityLog = securityLog;
const security = {
    two_factor: { state: 'off', qr_svg: null, secret_key: null, codes_left: 0, recovery_codes: [] },
    sessions: { supported: false, items: [] },
    events: [],
    log: securityLog([]),
    two_factor_url: '/me/security/two-factor',
    recovery_codes_url: '/me/security/recovery-codes',
    sessions_url: '/me/security/sessions',
    notice: null,
    passkeys: { options_url: '/user/passkeys/options', store_url: '/user/passkeys', confirm_url: query.has('noconfirm') ? null : '/user/confirm-password', url: '/me/security/passkeys', items: [{ id: 7, name: 'MacBook passkey', created: '2026-10-01T09:00:00+00:00', last_used: null }] },
};
// ?auth=Workspace/Sections/Index: a section landing titled Admin; `&groups=one` one group labelled Admin, `&groups=after` Billing then Admin, else Admin then
// Billing. `&home`: the settings home.
const card = (key: string, label: string, icon: string | null) => ({ key, label, description: `The ${label.toLowerCase()} page.`, url: `/@acme/${key}`, icon, keywords: [], badge: null });
// `&home`: the settings home (kit.settings.home) with six groups of five sections in its sidebar, as long as HC's, and two shortcuts.
const homeGroups = ['Hub', 'Bookings', 'Front desk', 'Building', 'Members', 'Workspace'].map((label, group) => ({ label, sections: [0, 1, 2, 3, 4].map((index) => card(`s${group}${index}`, `${label} ${index + 1}`, 'settings')) }));
const home = name === 'Workspace/Sections/Index' && query.has('home')
    ? { groups: homeGroups, home: true, shortcuts: ['s00', 's10'], navigation: [{ label: null, items: [{ label: 'Admin', url: '/settings', current: true, icon: 'house' }] }, ...homeGroups.map((group) => ({ label: group.label, items: group.sections.map((section) => ({ label: section.label, url: section.url, current: false, icon: section.icon })) }))] }
    : null;
// `&cards=N`: one group of N cards, each its own icon, for the grid's rows. `&landing=kit` or `=appraisal`: a landing as the server lists it, from the committed
// fixtures composer test:mail-identity (the real route, an operator's kit sections) and test:library (SettingsSections::distinctIcons over an app's sections) check.
const fixtures: Record<string, object[]> = { kit: kitLanding, appraisal: appraisalLanding };
// Both draw the landing at an app's width, the shell's whole width that <Page md> caps, not in the guest card's.
if (query.has('cards') || query.has('landing')) document.querySelector('main')?.classList.replace('max-w-sm', 'max-w-none');
const cardIcons = ['users', 'receipt', 'palette', 'plug', 'bell', 'map-pin', 'tags'];
const landing = home ?? (name === 'Workspace/Sections/Index'
    ? query.has('cards')
        ? { groups: [{ label: 'Admin', sections: cardIcons.slice(0, Number(query.get('cards'))).map((icon, index) => card(`c${index + 1}`, `Card ${index + 1}`, icon)) }], home: false, shortcuts: [] }
        : query.has('landing')
          ? { groups: fixtures[query.get('landing') ?? ''], home: false, shortcuts: [] }
          : { groups: ((admin, billing) => (query.get('groups') === 'one' ? [admin] : query.get('groups') === 'after' ? [billing, admin] : [admin, billing]))({ label: 'Admin', sections: [card('users', 'Users', 'users'), card('settings', 'Settings', 'settings')] }, { label: 'Billing', sections: [card('invoices', 'Invoices', 'receipt')] }), home: false, shortcuts: [] }
    : null);
const props = {
    title: landing ? 'Admin' : name,
    layout: { title: landing ? 'Admin' : name, ...(home ? { navigation: home.navigation } : {}) },
    ...(landing ?? {}),
    status: query.get('status'),
    ...(name === 'Register' ? register : {}),
    ...(name === 'Mcp/Authorize' ? consent : {}),
    ...(name === 'Auth/Invitation/Show' ? invitation : {}),
    ...(name === 'Workspace/Account/Security' ? security : {}),
    ...(name === 'Workspace/Settings/Connections' ? connections : {}),
    ...(name === 'PasskeyOffer' ? { passkeyOffer: { options_url: '/user/passkeys/options', store_url: '/user/passkeys', confirm_url: query.has('noconfirm') ? null : '/user/confirm-password', dismiss_url: '/me/passkey-offer' } } : {}),
    email: name === 'ResetPassword' || (name === 'Register' && flow) || (name === 'Login' && query.has('email')) ? 'ada@example.com' : null,
    register: query.has('register') ? '/register' : null,
    token: 'token',
    // `&local-login`: Login's local sign-in, as session-ui offers it in a local environment.
    localLogin: query.has('local-login') ? { url: '/local-login', email: 'local@example.test' } : null,
    passkey: query.has('passkey') ? { options_url: '/passkeys/login-options', login_url: '/passkeys/login' } : null,
    cancel: '/',
    errors: {},
    kitUi: { form: { throttled: 'Too many requests. Try again in a moment.', throttled_retry: 'Too many requests. Try again in :seconds seconds.' } },
};
// The AI assistants page is a settings page, not a guest card: give it a settings column's width.
if (name === 'Workspace/Settings/Connections') document.querySelector('main')?.setAttribute('class', 'mx-auto max-w-3xl p-4 sm:p-8');
(window as unknown as { kitInitialPage: unknown }).kitInitialPage = { component: name.includes('/') ? `${name}/Page` : `Auth/${name}/Page`, props, url: urls[name] ?? '/', version: null, flash: {}, clearHistory: false, encryptHistory: false };
// `&form-defaults`: the app's entry calls applyFormDefaults(), as bridgeInertiaUIToasts() does.
if (query.has('form-defaults')) applyFormDefaults();
// `?layout`: the host's layout callback for the auth pages as docs/public-shell.md and docs/public-site.md write it (run.mjs checks they still do). Inertia v3 gives
// the layout the page's props, the view model's title among them, so the callback clears the GuestShell's own title and the page's h1 is the only one.
const layout = query.has('layout') ? (name: string) => (name.startsWith('Auth/') ? [GuestShell, { title: undefined, description: undefined }] : undefined) : undefined;
// window.kitAuditPasswordManagers: the kit's password-manager audit (docs/password-managers.md), for run.mjs to run over the rendered page.
(window as unknown as { kitAuditPasswordManagers: typeof auditPasswordManagerFields }).kitAuditPasswordManagers = auditPasswordManagerFields;
createInertiaApp({
    page: (window as unknown as { kitInitialPage: never }).kitInitialPage,
    layout: layout as never,
    resolve: (component: string) => component === 'Auth/PasskeyOffer/Page' ? offerPage : component === 'Auth/Invitation/Show/Page' && name === 'Auth/Invitation/Show' ? invitationPage : pages[Object.keys(pages).find((path) => path.endsWith(`/${component}.vue`)) as string] ?? elsewhere,
    setup: ({ el, App, props: appProps, plugin }) => createApp({ render: () => h(App, appProps) }).use(plugin).mount(el),
    progress: false,
});
