<script setup lang="ts">
import WorkingTree from '@/components/Kit/Explanation/WorkingTree.vue';
import type { ExplanationNode } from '@/components/Kit/Explanation/explanation.generated';
import fixture from '../../tests/fixtures/explanation.json';

// ComputedValue's working ledger (?working-tree): WorkingTree over the synthetic explanation fixture's two roots (an invoice total with a manual line, an
// exclusion and notes, and a mean), each a definition list of label and value with its notes under them.
const roots = fixture.roots as unknown as ExplanationNode[];
</script>
<template>
    <main class="grid max-w-xl gap-8 p-4">
        <h1 class="text-lg font-semibold">Working</h1>
        <section v-for="root in roots" :key="root.id" :aria-label="root.label" class="rounded-lg border p-4" :data-test-working="root.id">
            <WorkingTree :node="root" />
        </section>
    </main>
</template>
