<script setup lang="ts">
import { ref } from 'vue';
import InputRichText from '@/components/Kit/Form/InputRichText.vue';
import { emptyDocument, type RichDocument } from '@/components/Kit/Form/richText';

// InputRichText's fuller notes, for run.mjs (?rich-text-full): one field with every opt-in allow value, whose emitted document is shown, and one with none.
// The full field's images upload to a stand-in that answers with a media: reference after a moment, shown as a 320×180 picture.
const full = ref<RichDocument | null>(emptyDocument());
const uploads = ref<string[]>([]);
const uploadImage = async (file: File) => {
    uploads.value.push(file.name);
    await new Promise((resolve) => setTimeout(resolve, 100));
    return { src: `media:00000000-0000-4000-8000-00000000000${uploads.value.length}`, alt: file.name };
};
const picture = `data:image/svg+xml,${encodeURIComponent('<svg xmlns="http://www.w3.org/2000/svg" width="320" height="180"><rect width="320" height="180" fill="#5b7c99"/><circle cx="250" cy="50" r="24" fill="#f4d35e"/><path d="M0 180 L110 80 L190 150 L240 110 L320 180 Z" fill="#2e4a62"/></svg>')}`;
const plain = ref<RichDocument | null>(emptyDocument());
</script>
<template>
    <main class="min-h-screen bg-background p-4 text-foreground">
        <section data-full><InputRichText id="full" v-model="full" label="Context" :allow="['headings', 'underline', 'codeBlock', 'horizontalRule', 'table', 'highlight', 'subscript', 'superscript', 'image']" :image-sources="/^media:[0-9a-f-]{36}$/" :upload-image="uploadImage" :image-url="() => picture" /></section>
        <pre data-full-json>{{ JSON.stringify(full) }}</pre>
        <p data-full-uploads>{{ uploads.join(',') }}</p>
        <section data-plain><InputRichText id="plain" v-model="plain" label="Plain" /></section>
    </main>
</template>
