<script setup lang="ts">
// The bare `@/components/Kit` barrel, as docs/kit-components.md maps it to the package's index.ts. Compiled by bin/typecheck-components.sh; never rendered.
import { computed, ref, type Ref } from 'vue';
import { Dialog, Field, SegmentedToggle, useLeaveGuard } from '@/components/Kit';

const view = ref('list');
// The leave guard on its own (docs/submit-form.md): only the dirty check is required; confirmLeave runs the caller's way out.
const lines = ref([{ item: 'Sourdough', amount: '120.00' }]);
const unsaved = computed(() => lines.value.length > 1);
const { askLeave, leave, confirmLeave } = useLeaveGuard(() => unsaved.value);
const open: Ref<boolean> = askLeave;
const cancel = (): void => confirmLeave(() => window.history.back());
useLeaveGuard(() => unsaved.value, () => true, () => document.querySelector('form'), () => false);
// @ts-expect-error confirmLeave takes the way out to run
confirmLeave();
</script>
<template>
    <Field id="view" label="View">
        <SegmentedToggle v-model="view" label="View" :options="[{ value: 'list', label: 'List' }, { value: 'grid', label: 'Grid' }]" />
    </Field>
    <button type="button" @click="cancel">Cancel</button>
    <Dialog v-model:open="open" title="Leave this page?" confirm-label="Leave" cancel-label="Stay" @confirm="leave" />
</template>
