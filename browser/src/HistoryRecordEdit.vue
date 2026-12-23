<script setup lang="ts">
import { ref } from 'vue';
import Field from '@/components/Kit/Form/Field.vue';
import Input from '@/components/Kit/Form/Input.vue';
import Modal from '@/components/Kit/Overlay/Modal.vue';

// The record's Edit modal (history-modal.html): a server-driven kit Modal with `submit`, so it is an Inertia <Form> and its edits are unsaved until saved.
const props = defineProps<{ title: string; submit: { label: string; url: string; method: string } }>();
const value = ref(props.title);
</script>
<template>
    <Modal title="Edit record" size="sm" :submit="submit">
        <Field id="record-title" name="title" label="Title"><Input id="record-title" name="title" v-model="value" /></Field>
    </Modal>
</template>
