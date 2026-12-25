import { createInertiaApp } from '@inertiajs/vue3';
import { createApp, h } from 'vue';
import './app.css';
import { applyFormDefaults } from '@/components/Kit/Form/formDefaults';
import ErrorPage from './formcard/ErrorPage.vue';
import Failures from './formcard/Failures.vue';
import UseForm from './formcard/UseForm.vue';

// FormCard over Inertia's useForm (formcard.html, built with the auth pages by vite.auth.config.js) on the real @inertiajs/vue3, so the card's `@submit`
// handler makes a real visit: a file upload and a write-only secret. The test answers POST /documents and PUT /secret with Playwright's page.route.
// `?failures` is the failed-save page (formcard/Failures.vue); its page is user 7's in workspace 3 (the `pageSession` share, its check at `&sessionPath=`
// or /session), as session-ui shares it, or a guest's with `&guest` (`pageSession.user` null: a public form), or none with `&nosession` (a host without session-ui).
// `&routesoff` is session-ui with its routes off (`kit.routes.session-ui` enabled false): the share with `path` null. The entry calls applyFormDefaults() before createInertiaApp(), as every app's does.
// `?dark` paints the dark tokens.
const query = new URLSearchParams(window.location.search);
if (query.has('dark')) document.documentElement.classList.add('dark');
applyFormDefaults();
const pages: Record<string, object> = { 'FormCard/UseForm': UseForm, 'FormCard/Failures': Failures, 'Workspace/Error/Page': ErrorPage };
const component = query.has('failures') ? 'FormCard/Failures' : 'FormCard/UseForm';
(window as unknown as { kitInitialPage: unknown }).kitInitialPage = { component, props: { errors: {}, ...(query.has('nosession') ? {} : { pageSession: { ...(query.has('guest') ? { user: null, workspace: null } : { user: 7, workspace: 3 }), path: query.has('routesoff') ? null : (query.get('sessionPath') ?? '/session') } }) }, url: '/settings', version: null, flash: {}, clearHistory: false, encryptHistory: false };
createInertiaApp({
    page: (window as unknown as { kitInitialPage: never }).kitInitialPage,
    resolve: (name: string) => pages[name],
    setup: ({ el, App, props, plugin }) => createApp({ render: () => h(App, props) }).use(plugin).mount(el),
    progress: false,
});
