<script setup lang="ts">
import { ref } from 'vue';
import InputRichText from '@/components/Kit/Form/InputRichText.vue';
import { emptyDocument, type RichDocument } from '@/components/Kit/Form/richText';

// InputRichText's fuller notes, for run.mjs (?rich-text-full): one field with every opt-in allow value, whose emitted document is shown, and one with none.
const full = ref<RichDocument | null>(emptyDocument());
const plain = ref<RichDocument | null>(emptyDocument());
</script>
<template>
    <main class="min-h-screen bg-background p-4 text-foreground">
        <section data-full><InputRichText id="full" v-model="full" label="Context" :allow="['headings', 'underline', 'codeBlock', 'horizontalRule', 'table', 'highlight', 'subscript', 'superscript']" /></section>
        <pre data-full-json>{{ JSON.stringify(full) }}</pre>
        <section data-plain><InputRichText id="plain" v-model="plain" label="Plain" /></section>
    </main>
</template>
