<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { Field, FileInput, FormCard, ImageChoice } from '@/components/Kit';
const props = defineProps<{ uploads: { id: string; url: string }[]; cover: string | null }>();
const form = useForm({ cover: props.cover, photo: null as File | null });
</script>
<template>
    <FormCard title="Cover" @submit="form.post('/slides/1')">
        <Field id="cover" label="Cover image" name="cover">
            <ImageChoice id="cover" v-model="form.cover" name="cover" size="small" none-label="No cover" :images="uploads.map((upload, index) => ({ value: upload.id, url: upload.url, label: `Use image ${index + 1} as the cover` }))" />
        </Field>
        <Field id="photo" label="Upload a cover image"><FileInput id="photo" v-model="form.photo" /></Field>
    </FormCard>
</template>
