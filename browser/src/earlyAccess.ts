import { createInertiaApp } from '@inertiajs/vue3';
import { createApp, h } from 'vue';
import './app.css';
import EarlyAccessForm from '@/components/Kit/EarlyAccess/EarlyAccessForm.vue';
import PublicShell from '@/pages/Workspace/Partials/PublicShell.vue';

// The early-access form (early-access.html, built with the auth pages) on the real @inertiajs/vue3 in the PublicShell, with fields as
// EarlyAccessForm::props() sends them. Turnstile is a stand-in (window.turnstile) that hands over a token at once, so nothing reaches the network.
// The test answers the POST with page.route. `?dark` draws it under .dark; `?sent` starts in the thanks state. Invented names only.
const query = new URLSearchParams(window.location.search);
if (query.has('dark')) document.documentElement.classList.add('dark');
(window as unknown as { turnstile: unknown }).turnstile = {
    render: (_el: HTMLElement, options: { callback: (token: string) => void; action: string }) => {
        (window as unknown as { kitTurnstileAction: string }).kitTurnstileAction = options.action;
        options.callback('test-token');
        return 'w1';
    },
    reset: () => {},
    remove: () => {},
};
const field = (key: string, label: string, type: string, required: boolean, extra: Record<string, unknown> = {}) => ({ key, label, type, required, options: [], max: 160, placeholder: null, autocomplete: null, ...extra });
const form = {
    action: '/early-access',
    fields: [
        field('name', 'Your name', 'text', true, { max: 120, autocomplete: 'name' }),
        field('email', 'Email', 'email', true, { max: 255, autocomplete: 'email' }),
        field('company', 'Company', 'text', true),
        field('team_size', 'Team size', 'select', true, { options: ['Just me', '2 to 5', 'More than 5'].map((v) => ({ value: v, label: v })) }),
        field('phone', 'Phone (optional)', 'phone', false, { max: 40, autocomplete: 'tel' }),
        field('notes', 'Anything we should know? (optional)', 'textarea', false, { max: 2000 }),
    ],
    siteKey: '0xTEST',
    turnstileAction: 'notify-subscribe',
    updates: { label: 'Send me occasional updates about Example Product by email.', description: 'We\u2019ll ask you to confirm by email first, and you can unsubscribe at any time.' },
    submit: 'Request early access',
    thanks: { heading: 'Thanks, you\u2019re on the list.', body: 'We\u2019ll be in touch personally to show you around.' },
    sent: query.has('sent'),
};
const Page = { props: ['form'], render(this: { form: never }) { return h('section', { class: 'mx-auto max-w-2xl px-4 py-10', id: 'early-access' }, [h('h2', { class: 'mb-6 text-2xl font-semibold' }, 'Get early access'), h(EarlyAccessForm, { form: this.form })]); } };
const page = { component: 'Public/EarlyAccess/Page', props: { errors: {}, form }, url: '/', version: null, flash: {}, clearHistory: false, encryptHistory: false };
(window as unknown as { kitInitialPage: unknown }).kitInitialPage = page;
// One component object for every visit, as an app's page module is: a new one would remount the form and lose its errors.
const resolved = { ...Page, layout: (_h: unknown, child: object) => h(PublicShell, { signInUrl: '/login' }, () => child) };
createInertiaApp({
    page: page as never,
    resolve: () => resolved,
    setup: ({ el, App, props, plugin }) => createApp({ render: () => h(App, props) }).use(plugin).mount(el),
    progress: false,
});
