<script setup lang="ts">
import { provide } from 'vue';
import Button from '@/components/Kit/Form/Button.vue';
import Page from '@/components/Kit/Layout/Page.vue';

provide('kit.shell', true);
// A long page title beside header actions (?page-title): from sm up the title wraps in its own column and the actions stay on its row; below sm the row may wrap. A record's meta line sits in the head under the title (#meta).
// With `&four`, four buttons in the `actions` slot instead, which below sm wrap onto more lines rather than run off the screen.
const four = new URLSearchParams(location.search).has('four');
const actions = [
    { key: 'edit', label: 'Edit', url: '/cases/1/edit', method: 'get' as const },
    { key: 'report', label: 'Preview report', url: '/cases/1/report', method: 'get' as const },
];
</script>
<template>
    <main>
        <Page v-if="four" title="Invoice INV-2041">
            <template #actions>
                <Button variant="outline">Download PDF</Button>
                <Button variant="outline">Duplicate</Button>
                <Button variant="outline">Record payment</Button>
                <Button>Send invoice</Button>
            </template>
            <p data-page-content>Content</p>
        </Page>
        <Page v-else title="2006 VINTAGE Trailer 844GNLQ12-D Outlaw Enclosed Camper / Hauler, Goose neck Outlaw" :actions="actions">
            <template #meta><span data-page-meta>Dana Reed · 555-0142 · 12 Elm St</span></template>
            <p data-page-content>Content</p>
        </Page>
    </main>
</template>
