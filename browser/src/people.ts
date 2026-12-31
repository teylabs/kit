import { createInertiaApp } from '@inertiajs/vue3';
import { ModalRoot } from '@inertiaui/modal-vue';
import { createApp, h } from 'vue';
import './app.css';
import Toaster from '@/components/Kit/Feedback/Toaster.vue';
import { auditPasswordManagerFields } from '@/components/Kit/Form/passwordManagers';
import People from '@/pages/Workspace/Settings/People/Page.vue';
import ChangeRole from '@/pages/Workspace/Settings/People/ChangeRole/Page.vue';
import Invite from '@/pages/Workspace/Settings/People/Invite/Page.vue';
import Transfer from '@/pages/Workspace/Settings/People/Transfer/Page.vue';
import Delete from '@/pages/Workspace/Settings/Delete/Page.vue';
import EmailReplyTo from '@/pages/Workspace/Settings/Email/ReplyTo/Page.vue';
import Index from '@/pages/Workspace/Index/Page.vue';
import Security from '@/pages/Workspace/Account/Security/Page.vue';
import Connections from '@/pages/Workspace/Settings/Connections/Page.vue';

// People's forms (people.html, vite.people.config.js) on the real @inertiajs/vue3 and the real @inertiaui/modal-vue, mounted as an app mounts them
// (its own setup, so the app is wrapped in ModalRoot, as v4's Custom App Mounting has it), with the shell's Toaster. Change role, Invite member and Transfer ownership open over People as server-driven modals; Delete workspace is a
// page, and the workspace list is where its redirect lands. Account › Security's row modals (local, `v-model:open`) open here on the real package too. As in forms.ts, the first load asks for the page object with X-Inertia and run.mjs answers it, every
// modal visit and every write from its own store, so a saved value shows only if it was posted and kept.
const pages: Record<string, object> = {
    'Workspace/Settings/People/Page': People,
    'Workspace/Settings/People/ChangeRole/Page': ChangeRole,
    'Workspace/Settings/People/Invite/Page': Invite,
    'Workspace/Settings/People/Transfer/Page': Transfer,
    'Workspace/Settings/Delete/Page': Delete,
    'Workspace/Settings/Email/ReplyTo/Page': EmailReplyTo,
    'Workspace/Index/Page': Index,
    'Workspace/Account/Security/Page': Security,
    // Agent Integration with the kit's AI keys section, whose Add key and Edit are local kit Modals on the real package.
    'Workspace/Settings/Connections/Page': Connections,
};
const response = await fetch(window.location.href, { headers: { 'X-Inertia': 'true', Accept: 'text/html, application/xhtml+xml' } });
const initial = await response.json();
// window.kitAuditPasswordManagers: the kit's password-manager audit (docs/password-managers.md), for run.mjs to run over the rendered page.
(window as unknown as { kitAuditPasswordManagers: typeof auditPasswordManagerFields }).kitAuditPasswordManagers = auditPasswordManagerFields;
createInertiaApp({
    page: initial,
    resolve: (component: string) => pages[component],
    setup: ({ el, App, props, plugin }) => {
        const app = createApp({ render: () => [h(ModalRoot, null, { default: () => h(App, props) }), h(Toaster)] });
        app.use(plugin).provide('kit.shell', true).mount(el);
    },
    // Inertia's progress bar as a host has it (on by default): @inertiaui/modal-vue starts it on every modal visit.
});
