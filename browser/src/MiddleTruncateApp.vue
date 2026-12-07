<script setup lang="ts">
import { ref } from 'vue';
import MiddleTruncate from '@/components/Kit/Data/MiddleTruncate.vue';
import Breadcrumbs from '@/components/Kit/Layout/Breadcrumbs.vue';

// MiddleTruncate in boxes run.mjs resizes (?middle-truncate): a file name as a link, a URL, a path, a short name, an RTL name, an emoji name and a
// minTail, each in a [data-box] whose width the test sets, and a row whose value [data-swap] replaces. ?middle-truncate=dark under .dark.
if (new URLSearchParams(window.location.search).get('middle-truncate') === 'dark') document.documentElement.classList.add('dark');
const swapped = ref(false);
const rows = [
    { key: 'file', value: 'paraframe-brand-guidelines-2026-client-review-final.pdf', kind: 'file' as const },
    { key: 'url', value: 'https://cdn.paraframe.studio/clients/acme/2026/brand/guidelines/final-v3.pdf?download=1', kind: 'auto' as const },
    { key: 'path', value: '/srv/clients/acme/2026/brand/guidelines/final-v3.pdf', kind: 'path' as const },
    { key: 'short', value: 'logo.svg', kind: 'auto' as const },
    { key: 'rtl', value: 'دليل-العلامة-التجارية-النهائي-للعميل.pdf', kind: 'file' as const },
    { key: 'emoji', value: '👨‍👩‍👧‍👦🇨🇦-family-reunion-photos-summer.jpeg', kind: 'file' as const },
];
</script>
<template>
    <main class="min-h-screen bg-background p-4 text-sm text-foreground">
        <h1>Attachments</h1>
        <div data-crumb-test data-crumb-short><Breadcrumbs :crumbs="[{ label: 'Settings', url: '/s' }, { label: 'Public site', url: '/p' }, { label: '#441 Rose Apothecary bathroom renovation, phase two', url: '/jobs/441' }, { label: 'Add a project', url: '/a', current: true }]" bar /></div>
        <ul class="space-y-2">
            <li v-for="row in rows" :key="row.key" :data-row="row.key" data-box class="w-80 rounded-md border border-border p-2">
                <a v-if="row.key === 'file'" href="#file" class="block underline"><MiddleTruncate :value="row.value" :kind="row.kind" /></a>
                <MiddleTruncate v-else :value="row.value" :kind="row.kind" />
            </li>
            <li data-row="tail" data-box class="w-80 rounded-md border border-border p-2">
                <MiddleTruncate value="quarterly-board-report-appendix-b.xlsx" :min-tail="16" />
            </li>
            <li data-row="swap" data-box class="w-80 rounded-md border border-border p-2">
                <MiddleTruncate :value="swapped ? 'quarterly-board-report-2026-final.pdf' : 'Ω-annual-client-report-with-every-appendix-and-the-board-minutes.pdf'" kind="file" />
            </li>
        </ul>
        <button type="button" data-swap @click="swapped = true">Swap</button>
    </main>
</template>
