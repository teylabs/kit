<script setup lang="ts">
import { ref } from 'vue';
import Field from '@/components/Kit/Form/Field.vue';
import InputSelect from '@/components/Kit/Form/InputSelect.vue';

// InputSelect's own state for run.mjs (?select-state): `One way` is bound with :model-value only (no listener), so a choice must still show and post, and a new
// value from the parent must still replace it. `Blank` is clearable on a '' model (no Clear). `With empty` lists an option whose value is '' (left out, warned in dev).
const rooms = ['North', 'South', 'East', 'West'].map((label) => ({ value: label.toLowerCase(), label }));
const start = ref('north');
const blank = ref('');
const withEmpty = ref<string | null>(null);
const posted = ref('');
const read = (event: Event) => (posted.value = JSON.stringify(Object.fromEntries(new FormData(event.target as HTMLFormElement))));
</script>
<template>
    <main class="max-w-md p-4">
        <form class="grid gap-4" @submit.prevent="read">
            <Field id="oneway" label="One way">
                <InputSelect id="oneway" :model-value="start" name="oneway" :options="rooms" />
            </Field>
            <Field id="blank" label="Blank">
                <InputSelect id="blank" v-model="blank" name="blank" :options="rooms" placeholder="Any room" clearable />
            </Field>
            <Field id="with-empty" label="With empty">
                <InputSelect id="with-empty" v-model="withEmpty" name="with_empty" :options="[{ value: '', label: 'Any room' }, ...rooms]" />
            </Field>
            <button type="submit" data-read>Read</button>
            <button type="reset" data-reset>Reset</button>
            <button type="button" data-parent @click="start = 'west'">Parent sets West</button>
        </form>
        <output data-posted>{{ posted }}</output>
    </main>
</template>
