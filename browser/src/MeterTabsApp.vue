<script setup lang="ts">
import Meter from '@/components/Kit/Feedback/Meter.vue';
import PageTabs from '@/components/Kit/Layout/PageTabs.vue';

// Meter and PageTabs counts (?meter-tabs): a plan's usage at three levels, a value past its cap, and a tab row with counts (one of them 0, one without).
const tabs = [
    { href: '/jobs/7', label: 'Details', current: true },
    { href: '/jobs/7/visits', label: 'Visits', count: 3 },
    { href: '/jobs/7/photos', label: 'Photos', count: 12 },
    { href: '/jobs/7/notes', label: 'Notes', count: 0 },
];
</script>
<template>
    <main class="bg-background text-foreground grid min-h-svh max-w-xl content-start gap-6 p-4">
        <h1 class="text-lg font-semibold">Plan</h1>
        <section aria-label="Usage" class="grid gap-4" data-meters>
            <Meter label="Jobs this month" :value="12" :max="50" />
            <Meter label="Team members" :value="9" :max="10" tone="warning" value-text="9 of 10 seats" />
            <Meter label="Storage" :value="130" :max="100" tone="danger" value-text="1.3 GB of 1 GB" />
        </section>
        <PageTabs :tabs="tabs" label="Job sections" />
    </main>
</template>
