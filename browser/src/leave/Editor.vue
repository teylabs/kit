<script setup lang="ts">
import { Link, router, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import { Button, Dialog, Input, useLeaveGuard } from '@kit/ui';

// An invoice editor's shape (Leave/Editor on leave.html): the client is a useForm field, the lines a reactive array outside it, and Cancel and Save sit in the header,
// so no form frame sees the page's unsaved state. useLeaveGuard, from the public barrel, guards it with the page's own dirty check: the form or a line changed.
// Save puts the client and the lines to /editor, which answers with the page as saved; `processing` tells the guard a save is in flight.
const props = defineProps<{ client: string; lines: { item: string; amount: string }[] }>();
const form = useForm({ client: props.client });
const lines = ref(props.lines.map((line) => ({ ...line })));
const unsaved = computed(() => form.isDirty || JSON.stringify(lines.value) !== JSON.stringify(props.lines));
const { askLeave, leave, confirmLeave } = useLeaveGuard(() => unsaved.value, undefined, undefined, () => form.processing);
const save = () => form.transform((data) => ({ ...data, lines: lines.value })).put('/editor');
const cancel = () => confirmLeave(() => router.visit('/other'));
// A Cancel that stays: the lines go back to the saved ones, on the same page.
const discard = () => confirmLeave(() => { lines.value = props.lines.map((line) => ({ ...line })); form.reset(); });
</script>
<template>
    <div data-page="editor" class="flex flex-col gap-6">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h1 class="text-2xl font-semibold tracking-tight">Invoice INV-0042</h1>
            <div class="flex gap-2">
                <Button variant="secondary" data-editor-discard @click="discard">Discard</Button>
                <Button variant="secondary" data-editor-cancel @click="cancel">Cancel</Button>
                <Button data-editor-save :disabled="form.processing" @click="save">Save</Button>
            </div>
        </div>
        <Input id="client" v-model="form.client" aria-label="Client" />
        <ul class="flex flex-col gap-2">
            <li v-for="(line, index) in lines" :key="index" class="flex gap-2">
                <Input :id="`item-${index}`" v-model="line.item" :aria-label="`Line ${index + 1} item`" />
                <Input :id="`amount-${index}`" v-model="line.amount" :aria-label="`Line ${index + 1} amount`" class="w-32" />
            </li>
        </ul>
        <p class="text-muted-foreground text-sm" data-editor-state>{{ form.processing ? 'Saving…' : unsaved ? 'Unsaved changes' : 'Saved' }}</p>
        <Link href="/other" data-to-other>Other</Link>
    </div>
    <Dialog v-model:open="askLeave" title="Leave this page?" description="You have unsaved changes. If you leave, they are lost." confirm-label="Leave" cancel-label="Stay" @confirm="leave" />
</template>
