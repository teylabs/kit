import { createInertiaApp } from '@inertiajs/vue3';
import { ModalRoot } from '@inertiaui/modal-vue';
import { createApp, h } from 'vue';
import './app.css';
import { applyFormDefaults } from '@/components/Kit/Form/formDefaults';
import HistoryRecord from './HistoryRecord.vue';
import HistoryRecordEdit from './HistoryRecordEdit.vue';

// Back out of a server-driven modal with unsaved edits, after a save (history-modal.html, built with People by vite.people.config.js), on the real
// @inertiajs/vue3 and @inertiaui/modal-vue, mounted as an app mounts them. The entry calls applyFormDefaults() before createInertiaApp(), as every app's does
// (bridgeInertiaUIToasts calls it), so keepHistoryFresh() is installed before the package's own history handling. A record's show page opens its Edit modal
// (the kit Modal with `submit`); run.mjs is the server: it keeps the title a save posts and answers every visit from it.
applyFormDefaults();
const pages: Record<string, object> = { 'Record/Show': HistoryRecord, 'Record/Edit': HistoryRecordEdit };
const response = await fetch(window.location.href, { headers: { 'X-Inertia': 'true', Accept: 'text/html, application/xhtml+xml' } });
createInertiaApp({
    page: await response.json(),
    resolve: (component: string) => pages[component],
    setup: ({ el, App, props, plugin }) => {
        const app = createApp({ render: () => h(ModalRoot, null, { default: () => h(App, props) }) });
        app.use(plugin).mount(el);
    },
});
