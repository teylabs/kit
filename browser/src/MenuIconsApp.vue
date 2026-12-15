<script setup lang="ts">
import ActionBar from '@/components/Kit/Action/ActionBar.vue';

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
</script>
<template>
    <main class="flex min-h-screen flex-col items-start gap-6 bg-background p-4 text-foreground">
        <h1 class="text-lg font-semibold">Square connection</h1>
        <span data-destructive-probe class="sr-only text-destructive-text" aria-hidden="true"></span>
        <section data-split><ActionBar :actions="split" /></section>
        <section data-verbs><ActionBar :actions="verbs" /></section>
    </main>
</template>
