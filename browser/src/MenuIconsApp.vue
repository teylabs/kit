<script setup lang="ts">
import ActionBar from '@/components/Kit/Action/ActionBar.vue';
import ButtonGroup from '@/components/Kit/Action/ButtonGroup.vue';
import InertiaAction from '@/components/Kit/Action/InertiaAction.vue';
import DropdownAction from '@/components/Kit/Menu/DropdownAction.vue';

// Menu row icons from the kit's verb map, for run.mjs (?menu-icons, `&dark` for the dark tokens), invented labels: a split button whose menu mixed icon and
// no-icon rows before the map knew Replace and Disconnect, and a menu of every verb the map names. Keys name no verb, so each icon comes from the label.
const post = (key: string, label: string, extra = {}) => ({ key, label, url: `/connections/3/${key}`, method: 'post', destructive: false, confirm: null, group: 'square', ...extra });
const split = [
    post('square-reconnect', 'Reconnect with Square'),
    post('square-replace', 'Replace', { menu: true }),
    post('square-add', 'Add connection', { menu: true }),
    post('square-disconnect', 'Disconnect', { menu: true, destructive: true }),
];
const verbs = [
    'Connect Square', 'Pair device', 'Link account', 'Unlink account', 'Check connection', 'Test webhook', 'Approve request', 'Make active', 'Resume sync',
    'Pause sync', 'Send invoice', 'Publish page', 'Archive project', 'Restore project', 'Revoke access', 'Void invoice',
].map((label, index) => post(`verb-${index}`, label, { group: 'verbs', menu: true, destructive: /^(Revoke|Void)/.test(label) }));
// A ButtonGroup placed by hand, its menu of DropdownActions: one row of each kind DropdownAction draws (disabled with a reason, confirmed, a download, a new
// tab and a plain Inertia visit). Icons come from the label (Edit, Make owner, Make active, Revoke), the key (Suspend), `download`, or a named `icon`
// (Open receipt). Revoke access is destructive without a confirm, Remove with one. A last group keeps the older CSS-class `icon`.
const at = (path: string) => `/people/2/${path}`;
const view = { label: 'View profile', url: at(''), method: 'get' };
const hand = [
    { label: 'Edit details', url: at('edit'), method: 'get' },
    { key: 'suspend', label: 'Suspend Ana', url: at('suspend'), method: 'post', confirm: { title: 'Suspend Ana Lopez?', description: 'They lose access until reinstated.', label: 'Suspend member' } },
    { label: 'Make owner', url: at('owner'), method: 'post' },
    { label: 'Make active', url: at('active'), method: 'post' },
    { label: 'Download PDF', url: at('pdf'), method: 'get', download: true },
    { label: 'Open receipt', url: at('receipt'), method: 'get', newTab: true, icon: 'file-text' },
    { label: 'Archive project', url: at('archive'), method: 'post', disabled: true, reason: 'Already archived.' },
    { label: 'Revoke access', url: at('access'), method: 'delete', destructive: true },
    { label: 'Remove', url: at(''), method: 'delete', destructive: true, confirm: { title: 'Remove Ana Lopez?', description: 'They lose access straight away.', label: 'Remove member' } },
];
const legacy = { label: 'Star', url: at('star'), method: 'post', icon: 'legacy-glyph' };
</script>
<template>
    <main class="flex min-h-screen flex-col items-start gap-6 bg-background p-4 text-foreground">
        <h1 class="text-lg font-semibold">Square connection</h1>
        <span data-destructive-probe class="sr-only text-destructive-text" aria-hidden="true"></span>
        <section data-split><ActionBar :actions="split" /></section>
        <section data-verbs><ActionBar :actions="verbs" /></section>
        <section data-hand>
            <ButtonGroup menu-label="More actions for Ana Lopez">
                <InertiaAction :action="view" />
                <template #menu><DropdownAction v-for="action in hand" :key="action.label" :action="action" /></template>
            </ButtonGroup>
        </section>
        <section data-legacy>
            <ButtonGroup menu-label="Older menu">
                <InertiaAction :action="view" />
                <template #menu><DropdownAction :action="legacy" /></template>
            </ButtonGroup>
        </section>
    </main>
</template>
