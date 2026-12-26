<script setup lang="ts">
import { ref } from 'vue';
import FormActions from '@/components/Kit/Form/FormActions.vue';

// FormActions with `layout-only` on a form that isn't Inertia's (a stand-in passkey ceremony), for run.mjs (?layout-only): every submit reaches the form's own
// handler, nothing guards leaving, and no "needs a form" warning is logged. A second bar without `layout-only` (and no form), with `&control`, warns and disables Save for a moment after each press, as it does for a save in flight.
const submits = ref(0);
const controlSubmits = ref(0);
const control = new URLSearchParams(window.location.search).has('control');
</script>
<template>
    <main class="grid min-h-screen content-start gap-6 bg-background p-6 text-foreground">
        <form class="grid max-w-xl gap-4 rounded-xl border p-4" data-ceremony @submit.prevent="submits++">
            <p class="text-sm">Add a passkey to this account.</p>
            <input name="nickname" aria-label="Passkey name" class="rounded-md border px-2 py-1 text-sm" data-nickname />
            <FormActions layout-only :cancel="false" :sticky="false" submit-label="Add passkey" />
        </form>
        <output data-submits>{{ submits }}</output>
        <form v-if="control" class="grid max-w-xl gap-4 rounded-xl border p-4" data-control @submit.prevent="controlSubmits++"><FormActions :cancel="false" :sticky="false" /></form>
        <output v-if="control" data-control-submits>{{ controlSubmits }}</output>
    </main>
</template>
