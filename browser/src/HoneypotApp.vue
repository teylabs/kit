<script setup lang="ts">
import { ref } from 'vue';
import Field from '@/components/Kit/Form/Field.vue';
import Honeypot from '@/components/Kit/Form/Honeypot.vue';
import Input from '@/components/Kit/Form/Input.vue';

// A public contact form with the kit's bot trap (?honeypot, &dark under .dark): the server's Honeypot::field() stood in for, a Name field and Send. Submit
// shows the form's FormData in window.kitPosted. A second trap bound with v-model (as with useForm()) mirrors its value into window.kitTrap.
const query = new URLSearchParams(window.location.search);
if (query.has('dark')) document.documentElement.classList.add('dark');
const field = { name: 'website', startedName: 'form_started', started: 'eyJpdiI6InNpZ25lZCJ9' };
const bound = ref('');
const w = window as unknown as { kitPosted: unknown; kitTrap: () => string };
w.kitTrap = () => bound.value;
function send(event: SubmitEvent) {
    w.kitPosted = Object.fromEntries(new FormData(event.target as HTMLFormElement));
}
</script>
<template>
    <div class="bg-background text-foreground min-h-screen">
    <main class="mx-auto grid max-w-xl content-start gap-6 p-4 sm:p-8">
        <h1 class="text-xl font-semibold">Get in touch</h1>
        <form class="bg-card grid gap-4 rounded-xl border p-6" data-test-form @submit.prevent="send">
            <Field id="name" name="name" label="Your name"><Input id="name" name="name" /></Field>
            <Honeypot :field="field" />
            <button type="submit" class="bg-primary text-primary-foreground h-9 w-fit rounded-md px-4 text-sm font-medium" data-send>Send</button>
        </form>
        <form class="sr-only" data-test-bound @submit.prevent>
            <Honeypot v-model="bound" :field="{ ...field, name: 'company' }" />
        </form>
    </main>
    </div>
</template>
