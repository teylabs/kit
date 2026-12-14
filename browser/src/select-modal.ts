import { createInertiaApp } from '@inertiajs/vue3';
import { ModalRoot, putConfig } from '@inertiaui/modal-vue';
import { createApp, h } from 'vue';
import './app.css';
import SelectModalBase from './SelectModalBase.vue';
import SelectModalPage from './SelectModalPage.vue';
import ReturnFocusPage from './ReturnFocusPage.vue';
import RichTextModalPage from './RichTextModalPage.vue';

// InputSelect beside an Input and in a server-driven modal (select-modal.html, built with People by vite.people.config.js), on the real @inertiajs/vue3 and
// the real @inertiaui/modal-vue, mounted as an app mounts them (its own setup, so the app is wrapped in ModalRoot, as v4's Custom App Mounting has it). run.mjs answers the first load, the ModalLink's visit, the remote search and
// the modal's submit with page.route. `?panel=div` turns the package's native <dialog> off (useNativeDialog: false): its panel is then a role=dialog element
// with the package's own focus trap.
if (new URLSearchParams(location.search).get('panel') === 'div') putConfig({ useNativeDialog: false });
const pages: Record<string, object> = { 'Select/Base': SelectModalBase, 'Select/Modal': SelectModalPage, 'Note/Modal': RichTextModalPage, 'Return/Base': ReturnFocusPage };
const response = await fetch(window.location.href, { headers: { 'X-Inertia': 'true', Accept: 'text/html, application/xhtml+xml' } });
createInertiaApp({
    page: await response.json(),
    resolve: (component: string) => pages[component],
    setup: ({ el, App, props, plugin }) => {
        const app = createApp({ render: () => h(ModalRoot, null, { default: () => h(App, props) }) });
        app.use(plugin).mount(el);
    },
});
