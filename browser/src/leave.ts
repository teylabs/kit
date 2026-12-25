import { createInertiaApp } from '@inertiajs/vue3';
import { createApp, h } from 'vue';
import './app.css';
import { applyFormDefaults } from '@/components/Kit/Form/formDefaults';
import Cancel from './leave/Cancel.vue';
import Edit from './leave/Edit.vue';
import Editor from './leave/Editor.vue';
import Other from './leave/Other.vue';

// The leave-page guard on the real @inertiajs/vue3 (leave.html, built with the auth pages by vite.auth.config.js), so Back and Forward run through Inertia's
// own history entries and popstate, and a save's redirect and its onSuccess visit are real visits. The app starts on Leave/Other (/other); the test answers
// every other request with Playwright's page.route: GET /edit and /other with an Inertia page, PUT /edit as Laravel's redirect back renders it, and the
// BulkDrop's request and confirm routes. With `?cancel` it starts on Leave/Cancel (/cancel), Cancel on kit forms that a host closes. With `?saved=<title>` it
// starts on a long Leave/Other that shows the record's saved title, for Back and Forward after a save. The entry calls applyFormDefaults(), as every app's does
// (bridgeInertiaUIToasts calls it), which also keeps Back and Forward fresh after a save. Leave/Editor (/editor), an invoice editor guarded by
// useLeaveGuard from @kit/ui, is reached by its link on /other.
applyFormDefaults();
const pages: Record<string, object> = { 'Leave/Cancel': Cancel, 'Leave/Edit': Edit, 'Leave/Editor': Editor, 'Leave/Other': Other };
const query = new URLSearchParams(location.search);
const cancel = query.has('cancel');
const saved = query.has('saved') ? { saved: query.get('saved'), tall: true } : {};
(window as unknown as { kitInitialPage: unknown }).kitInitialPage = { component: cancel ? 'Leave/Cancel' : 'Leave/Other', props: { errors: {}, ...saved }, url: cancel ? '/cancel' : '/other', version: null, flash: {}, clearHistory: false, encryptHistory: false };
createInertiaApp({
    page: (window as unknown as { kitInitialPage: never }).kitInitialPage,
    resolve: (component: string) => pages[component],
    setup: ({ el, App, props, plugin }) => createApp({ render: () => h(App, props) }).use(plugin).mount(el),
    progress: false,
});
