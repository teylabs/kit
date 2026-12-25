<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import Page from '@/components/Kit/Layout/Page.vue';
import MarkdownPage from '@/pages/Public/Markdown/Page.vue';
import PublicShell from '@/pages/Workspace/Partials/PublicShell.vue';

// The shell's public pages, for run.mjs (?public): PublicShell around the Markdown page, given server HTML (the server sanitizes; the page renders it as is).
const html = '<h2>Terms</h2><p>Plain <a href="/privacy">privacy</a> text.</p>';
// ?public&split: the split footer layout, and a full-bleed band as wide as w-screen is with a classic scrollbar (16px past the viewport; headless Chromium's
// scrollbars overlay), which the shell must clip, not scroll sideways.
const split = new URLSearchParams(location.search).has('split');
// ?public&page: a host's own public page, a kit <Page> whose title is its view model's `title` prop ("Pricing"), as a guest sees it in the PublicShell.
const hostPage = new URLSearchParams(location.search).has('page');
if (hostPage) usePage().props.title = 'Pricing';
</script>
<template>
    <PublicShell sign-in-url="/login" :footer-links="[{ label: 'Privacy', url: '/privacy' }, { label: 'Terms', url: '/terms' }]" footer-note="Northwind Farms Ltd" :footer-layout="split ? 'split' : 'row'">
        <template #nav><a href="/pricing">Pricing</a></template>
        <Page v-if="hostPage" md>
            <p class="text-muted-foreground">Every plan includes unlimited members and a 30-day trial.</p>
        </Page>
        <MarkdownPage v-else title="Terms of service" description="The rules." :html="html" />
        <div v-if="split" class="relative left-1/2 h-24 w-[calc(100vw+16px)] -translate-x-1/2 bg-muted" data-full-bleed />
    </PublicShell>
</template>
