<script setup lang="ts">
import { ref } from 'vue';
import Field from '@/components/Kit/Form/Field.vue';
import ImageChoice from '@/components/Kit/Form/ImageChoice.vue';

// ImageChoice (?image-choice, &dark under .dark): a slide editor's uploads, four synthetic squares. The cover is a Field with a description, a "No cover"
// tile and 56px thumbnails, posted as `cover`; the poster is a Field with an error, 64px, image 2 chosen.
const query = new URLSearchParams(window.location.search);
if (query.has('dark')) document.documentElement.classList.add('dark');
const square = (fill: string) =>
    `data:image/svg+xml,${encodeURIComponent(`<svg xmlns="http://www.w3.org/2000/svg" width="96" height="96"><rect width="96" height="96" fill="${fill}"/><circle cx="64" cy="32" r="14" fill="#fff" fill-opacity=".7"/></svg>`)}`;
const uploads = ['#0E7490', '#B45309', '#4D7C0F', '#7C3AED'].map((fill, index) => ({ id: `asset-${index + 1}`, url: square(fill) }));
const cover = ref<string | number | null>(null);
const poster = ref<string | number | null>('asset-2');
</script>
<template>
    <div class="bg-background text-foreground min-h-screen">
        <main class="mx-auto grid max-w-2xl content-start gap-6 p-4 sm:p-8">
            <h1 class="text-xl font-semibold">Edit slide</h1>
            <form class="grid gap-6" data-form @submit.prevent>
                <Field id="cover" label="Cover image" description="A photo beside the slide's content.">
                    <ImageChoice id="cover" v-model="cover" name="cover" size="small" none-label="No cover" :images="uploads.map((upload, index) => ({ value: upload.id, url: upload.url, label: `Use image ${index + 1} as the cover` }))" />
                </Field>
                <Field id="poster" label="Poster image" error="Choose a poster that is not the cover.">
                    <ImageChoice id="poster" v-model="poster" :images="uploads.map((upload, index) => ({ value: upload.id, url: upload.url, label: `Use image ${index + 1} as the poster` }))" />
                </Field>
            </form>
            <p data-chosen>{{ cover ?? 'none' }}</p>
            <button type="button" data-after>After</button>
        </main>
    </div>
</template>
