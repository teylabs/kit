<script setup lang="ts">
import { reactive } from 'vue';
import Input from '@/components/Kit/Form/Input.vue';
import InputCalendarDate from '@/components/Kit/Form/InputCalendarDate.vue';
import InputDate from '@/components/Kit/Form/InputDate.vue';
import InputDateRange from '@/components/Kit/Form/InputDateRange.vue';
import Textarea from '@/components/Kit/Form/Textarea.vue';

// A record's nullable columns bound with plain v-model, for run.mjs (?nullable-models): each model starts null and must stay null until the person edits.
// `window.models()` reads them (null kept apart from ''), `window.setModels(next)` stands in for the server sending new values, and `window.modelEvents`
// lists every update:modelValue in order.
document.documentElement.lang = 'en-US';
const models = reactive<Record<string, unknown>>({ reference: null, terms: null, notes: null, issued: null, due: null, period: null, stay: { start: null, end: null } });
const events: string[] = [];
const w = window as unknown as { models: () => string; setModels: (next: Record<string, unknown>) => void; modelEvents: string[] };
w.models = () => JSON.stringify(models);
w.setModels = (next) => Object.assign(models, next);
w.modelEvents = events;
const set = (key: string) => (value: unknown) => {
    events.push(key);
    models[key] = value;
};
</script>
<template>
    <main class="bg-background text-foreground grid max-w-md gap-4 p-4">
        <h1>Nullable models</h1>
        <form id="nullable" class="grid gap-4" @submit.prevent>
            <label class="grid gap-1">Reference <Input data-model="reference" :model-value="models.reference as string | null" @update:model-value="set('reference')($event)" /></label>
            <label class="grid gap-1">Terms (days) <Input data-model="terms" type="number" :model-value="models.terms as number | null" @update:model-value="set('terms')($event)" /></label>
            <label class="grid gap-1">Notes <Textarea data-model="notes" default-value="Not for a null model" :model-value="models.notes as string | null" @update:model-value="set('notes')($event)" /></label>
            <InputDate name="issued" label="Issued" data-model="issued" :model-value="models.issued as string | null" @update:model-value="set('issued')($event)" />
            <InputCalendarDate id="due" label="Due" data-model="due" :model-value="models.due as string | null" @update:model-value="set('due')($event)" />
            <InputDateRange name="period" label="Period" data-model="period" :model-value="models.period as null" @update:model-value="set('period')($event)" />
            <InputDateRange name="stay" label="Stay" data-model="stay" :model-value="models.stay as { start: null; end: null }" @update:model-value="set('stay')($event)" />
            <button type="reset">Reset</button>
        </form>
    </main>
</template>
