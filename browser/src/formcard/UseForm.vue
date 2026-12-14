<script setup lang="ts">
import { Link, useForm } from '@inertiajs/vue3';
import Field from '@/components/Kit/Form/Field.vue';
import FileInput from '@/components/Kit/Form/FileInput.vue';
import FormCard from '@/components/Kit/Form/FormCard.vue';
import Input from '@/components/Kit/Form/Input.vue';
import PasswordInput from '@/components/Kit/Form/PasswordInput.vue';

// Two FormCards over useForm, each the <form> itself through its `@submit` handler: a document upload whose dropzone's file posts as multipart, and a
// write-only signing secret cleared after every attempt (onFinish), so a refused save never shows the typed value again. Fields read their errors from
// the card's form; no field passes `error`. The link away is for the leave guard.
const upload = useForm<{ title: string; document: File | null }>({ title: '', document: null });
const signing = useForm({ secret: '' });
</script>
<template>
    <div class="grid gap-6" data-page="formcard">
        <h1 class="text-xl font-semibold">Settings</h1>
        <Link href="/elsewhere" class="text-primary text-sm underline underline-offset-4" data-away>Back to the workspace</Link>
        <FormCard :form="upload" title="Document" description="A text file for the workspace." submit-label="Upload" busy-label="Uploading…" :sticky="false" data-upload @submit="upload.post('/documents', { onSuccess: () => upload.reset() })">
            <Field id="title" name="title" label="Title"><Input id="title" v-model="upload.title" name="title" /></Field>
            <Field id="document" name="document" label="Document"><FileInput id="document" v-model="upload.document" name="document" dropzone accept="text/plain" label="Document" /></Field>
        </FormCard>
        <FormCard :form="signing" title="Signing secret" description="Write-only: the saved secret is never shown." :sticky="false" data-secret @submit="signing.put('/secret', { onFinish: () => signing.reset('secret') })">
            <Field id="secret" name="secret" label="Secret"><PasswordInput id="secret" v-model="signing.secret" name="secret" secret /></Field>
        </FormCard>
    </div>
</template>
