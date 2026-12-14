<script setup lang="ts">
import { useId } from 'vue';

/*
 * A public form's bot trap (docs/honeypot.md). `field` is the server's Honeypot::field(): a text field named `field.name` (`website`) that people never
 * see or reach (visually hidden, aria-hidden, out of the tab order, autocomplete off), and a hidden `field.startedName` carrying the page's start time,
 * encrypted. Both post by name, so it works inside Inertia's <Form> as it is; with useForm(), put both in the form's data and bind the trap with v-model.
 * The server's Honeypot::caught($request) spots a bot (a filled trap, a missing start time, a form sent faster than `kit.honeypot.min_seconds`),
 * answered as a success; the `new Honeypot` rule asks a person whose form was open longer than `kit.honeypot.max_seconds` to send it again.
 */
defineProps<{
    field: { name: string; startedName: string; started: string };
}>();
const trap = defineModel<string>({ default: '' });
const id = useId();
</script>
<template>
    <div class="sr-only" aria-hidden="true" data-honeypot>
        <label :for="id">Leave this field empty</label>
        <input
            :id="id"
            v-model="trap"
            type="text"
            :name="field.name"
            tabindex="-1"
            autocomplete="off"
            data-1p-ignore
            data-lpignore="true"
            data-bwignore
        />
        <input type="hidden" :name="field.startedName" :value="field.started" />
    </div>
</template>
