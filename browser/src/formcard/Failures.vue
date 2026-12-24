<script setup lang="ts">
import { Form, router, useForm, useHttp } from '@inertiajs/vue3';
import Field from '@/components/Kit/Form/Field.vue';
import FormCard from '@/components/Kit/Form/FormCard.vue';
import Input from '@/components/Kit/Form/Input.vue';
import { httpSubmit, useSubmitForm } from '@/components/Kit/Form/submitForm';

// Saves that fail (formcard.html?failures): a FormCard inside Inertia's <Form> (uncontrolled, as the settings pages are), a FormCard inside <Form> whose `#submit` slot is the app's own button, a FormCard
// over useForm with a `@submit` handler, a FormCard over useSubmitForm (no visit), and a host's own form with no kit frame and an async reload, the controls that keep Inertia's default. The test answers PUT /notes, PUT /hours, PUT /profile and
// POST /own, PUT /tags (useHttp) and the reload's GET /settings with page.route: a success, a 500's HTML, an Inertia error page (403, 419) or a network failure.
const profile = useForm({ name: 'Fern' });
const own = useForm({ title: '' });
// A useSubmitForm save the test finishes itself (window.kitFinishSocket()), as a socket's would: it never makes an Inertia visit.
const socket = useSubmitForm({ topic: 'Hours' }, () => new Promise<void>((resolve) => ((window as unknown as { kitFinishSocket: () => void }).kitFinishSocket = resolve)));
// A useSubmitForm over useHttp (httpSubmit), as docs/submit-form.md shows: its PUT /tags goes through Inertia's HTTP client, not a visit.
const http = useHttp({});
const tags = useSubmitForm({ tag: 'Fresh' }, httpSubmit((data, hooks) => http.transform(() => data).put('/tags', hooks)));
</script>
<template>
    <div class="grid gap-6" data-page="failures">
        <h1 class="text-xl font-semibold">Settings</h1>
        <Form action="/notes" method="put" data-inertia-form>
            <FormCard title="Notes" description="What the team sees on the front desk." :sticky="false" data-notes>
                <Field id="note" name="note" label="Note"><Input id="note" name="note" model-value="Open at nine" required /></Field>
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
        <FormCard :form="socket" title="Socket" :sticky="false" data-socket>
            <Field id="topic" name="topic" label="Topic"><Input id="topic" v-model="socket.data.topic" name="topic" /></Field>
        </FormCard>
        <FormCard :form="tags" title="Tags" :sticky="false" data-tags>
            <Field id="tag" name="tag" label="Tag"><Input id="tag" v-model="tags.data.tag" name="tag" /></Field>
        </FormCard>
        <form class="grid gap-2" data-own @submit.prevent="own.post('/own')">
            <label for="own-title" class="text-sm font-medium">Host form</label>
            <input id="own-title" v-model="own.title" name="title" class="rounded-md border px-3 py-2" />
            <button type="submit" class="justify-self-start rounded-md border px-3 py-2">Send</button>
        </form>
        <button type="button" class="justify-self-start rounded-md border px-3 py-2" data-reload @click="router.reload({ async: true })">Refresh in the background</button>
    </div>
</template>
