<script setup lang="ts">
import { Form, useForm } from '@inertiajs/vue3';
import Field from '@/components/Kit/Form/Field.vue';
import FormCard from '@/components/Kit/Form/FormCard.vue';
import Input from '@/components/Kit/Form/Input.vue';

// Saves that fail (formcard.html?failures): a FormCard inside Inertia's <Form> (uncontrolled, as the settings pages are), a FormCard inside <Form> whose `#submit` slot is the app's own button, a FormCard
// over useForm with a `@submit` handler, and a host's own form with no kit frame, the control that keeps Inertia's default. The test answers PUT /notes, PUT /hours, PUT /profile and
// POST /own with page.route: a success, a 500's HTML, an Inertia error page (403, 419) or a network failure.
const profile = useForm({ name: 'Fern' });
const own = useForm({ title: '' });
</script>
<template>
    <div class="grid gap-6" data-page="failures">
        <h1 class="text-xl font-semibold">Settings</h1>
        <Form action="/notes" method="put" data-inertia-form>
            <FormCard title="Notes" description="What the team sees on the front desk." :sticky="false" data-notes>
                <Field id="note" name="note" label="Note"><Input id="note" name="note" model-value="Open at nine" /></Field>
            </FormCard>
        </Form>
        <Form action="/hours" method="put" data-inertia-form>
            <FormCard title="Hours" description="An app's own Save button in the submit slot." :sticky="false" data-hours>
                <Field id="hours" name="hours" label="Hours"><Input id="hours" name="hours" model-value="9 to 5" /></Field>
                <template #submit><button type="submit" class="bg-primary text-primary-foreground rounded-md px-4 py-2 text-sm font-medium" data-own-save>Save hours</button></template>
            </FormCard>
        </Form>
        <FormCard :form="profile" title="Profile" :sticky="false" data-profile @submit="profile.put('/profile')">
            <Field id="name" name="name" label="Name"><Input id="name" v-model="profile.name" name="name" /></Field>
        </FormCard>
        <form class="grid gap-2" data-own @submit.prevent="own.post('/own')">
            <label for="own-title" class="text-sm font-medium">Host form</label>
            <input id="own-title" v-model="own.title" name="title" class="rounded-md border px-3 py-2" />
            <button type="submit" class="justify-self-start rounded-md border px-3 py-2">Send</button>
        </form>
    </div>
</template>
