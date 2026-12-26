<script setup lang="ts">
import { ref } from 'vue';
import Field from '@/components/Kit/Form/Field.vue';
// The barrel's InputRichText: the async one, as a page that imports it from @kit/ui gets it.
import { InputRichText } from '@kit/ui';
import Modal from '@/components/Kit/Overlay/Modal.vue';
import type { RichDocument } from '@/components/Kit/Form/richText';

// A server-driven modal (select-modal.html, #1442) whose body holds an InputRichText with the default tools: below 640px its link tool's Popover is a local
// Modal sheet nested in this one, which must stay closed until the link button is pressed. The model shows in [data-test-model].
defineProps<{ title: string }>();
const note = ref<RichDocument | null>(null);
</script>
<template>
    <Modal :title="title" size="sm">
        <Field id="note-body" label="Note"><InputRichText id="note-body" v-model="note" label="Note" /></Field>
        <output data-test-model>{{ JSON.stringify(note) }}</output>
    </Modal>
</template>
