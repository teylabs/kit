import { createInertiaApp } from '@inertiajs/vue3';
import { createApp, h } from 'vue';
import './app.css';
import UseForm from './formcard/UseForm.vue';

// FormCard over Inertia's useForm (formcard.html, built with the auth pages by vite.auth.config.js) on the real @inertiajs/vue3, so the card's `@submit`
// handler makes a real visit: a file upload and a write-only secret. The test answers POST /documents and PUT /secret with Playwright's page.route.
// `?dark` paints the dark tokens.
if (new URLSearchParams(window.location.search).has('dark')) document.documentElement.classList.add('dark');
(window as unknown as { kitInitialPage: unknown }).kitInitialPage = { component: 'FormCard/UseForm', props: { errors: {} }, url: '/settings', version: null, flash: {}, clearHistory: false, encryptHistory: false };
createInertiaApp({
    page: (window as unknown as { kitInitialPage: never }).kitInitialPage,
    resolve: () => UseForm,
    setup: ({ el, App, props, plugin }) => createApp({ render: () => h(App, props) }).use(plugin).mount(el),
    progress: false,
});
