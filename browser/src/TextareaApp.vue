<script setup lang="ts">
import { ref } from 'vue';
import Textarea from '@/components/Kit/Form/Textarea.vue';

// Textarea's own props, for run.mjs (?textarea): an uncontrolled one with defaultValue and hasFocus, an autosize one, a v-model one (defaultValue ignored), a plain one,
// and two bound one way (`:model-value` saved on `@change`, to a string and to null) whose change flags them invalid, so they re-render with the old model.
const bound = ref('From the model');
const saved = ref('Saved on the server');
const changes = ref<string[]>([]);
const save = (event: Event) => changes.value.push((event.target as HTMLTextAreaElement).value);
</script>
<template>
    <main class="bg-background text-foreground min-h-screen p-4">
        <h1>Notes</h1>
        <label>Uncontrolled <Textarea data-uncontrolled name="first" default-value="Starting text" has-focus /></label>
        <label>Autosize <Textarea data-autosize-box autosize /></label>
        <label>Bound <Textarea data-bound v-model="bound" default-value="Ignored" /></label>
        <label>Plain <Textarea data-plain /></label>
        <p data-bound-value>{{ bound }}</p>
        <label>One way <Textarea data-one-way :model-value="saved" :invalid="changes.length > 0" @change="save" /></label>
        <label>One way, null <Textarea data-one-way-null :model-value="null" default-value="Not for a null model" :invalid="changes.length > 0" @change="save" /></label>
        <p data-changes>{{ changes.join('|') }}</p>
    </main>
</template>
