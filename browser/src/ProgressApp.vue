<script setup lang="ts">
import { ref } from 'vue';
import Meter from '@/components/Kit/Feedback/Meter.vue';
import ProgressBar from '@/components/Kit/Feedback/ProgressBar.vue';

// ProgressBar (?progress, &dark under .dark): an upload that starts indeterminate and moves by window.kitProgress(n) (null for indeterminate), one with
// its own value text, one done, one that stays indeterminate, and a Meter beside them for contrast.
const query = new URLSearchParams(window.location.search);
if (query.has('dark')) document.documentElement.classList.add('dark');
const loaded = ref<number | null>(null);
(window as unknown as { kitProgress: (value: number | null) => void }).kitProgress = (value) => (loaded.value = value);
</script>
<template>
    <div class="bg-background text-foreground min-h-screen">
        <main class="mx-auto grid max-w-xl content-start gap-6 p-4 sm:p-8">
            <h1 class="text-xl font-semibold">Mail photos</h1>
            <section class="bg-card grid gap-5 rounded-xl border p-6">
                <ProgressBar label="Uploading 3 photos" :value="loaded" :max="2048" data-test="upload" />
                <ProgressBar label="Importing members" :value="2" :max="3" value-text="2 of 3 files" data-test="import" />
                <ProgressBar label="Export ready" :value="10" :max="10" data-test="done" />
                <ProgressBar label="Preparing invoices" :value="null" data-test="starting" />
                <Meter label="Storage" :value="12" :max="50" />
            </section>
        </main>
    </div>
</template>
