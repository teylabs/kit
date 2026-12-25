<script setup lang="ts">
import { ref } from 'vue';
import Collapsible from '@/components/Kit/Layout/Collapsible.vue';

// Collapsible for run.mjs (?collapsible): one with `default-open` and no v-model (it must start open), one bound with `v-model:open` that a button outside also
// sets (it follows both ways; [data-bound-value] shows the parent's value), and one with neither (it must start closed).
const bound = ref(false);
</script>
<template>
    <main class="grid min-h-screen content-start gap-6 bg-background p-8 text-foreground [&>*]:max-w-2xl">
        <h1 class="text-lg font-medium">Inspector</h1>
        <div data-case="default-open"><Collapsible title="Position" default-open>Starts open</Collapsible></div>
        <div data-case="bound">
            <Collapsible v-model:open="bound" title="Effects">Bound by the parent</Collapsible>
            <button type="button" data-parent-toggle @click="bound = !bound">Toggle from the parent</button>
            <output data-bound-value>{{ bound }}</output>
        </div>
        <div data-case="closed"><Collapsible title="Layout">Starts closed</Collapsible></div>
    </main>
</template>
