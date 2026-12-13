<script setup lang="ts">
import Field from '@/components/Kit/Form/Field.vue';
import FormActions from '@/components/Kit/Form/FormActions.vue';
import FormCard from '@/components/Kit/Form/FormCard.vue';
import FormError from '@/components/Kit/Form/FormError.vue';
import Input from '@/components/Kit/Form/Input.vue';
import { useSubmitForm } from '@/components/Kit/Form/submitForm';
import { ref } from 'vue';

// The form error line (?form-error, &dark): a FormCard over useSubmitForm with a plain and a bracket-named Field (`items[0][name]`, whose error Laravel
// keys `items.0.name`), and a bare FormActions in a <form> with `form-error-keys` ['stale'] and its own `form-error` slot. window.kitFormError.set(card,
// errors) replaces a form's errors. A FormError on its own: a refund error that window.kitFormError.refund(message) sets (null clears it), an empty one, and
// a row action's error in the default slot.
const card = useSubmitForm({ title: '', items: [{ name: '' }] }, async () => {});
const bare = useSubmitForm({ note: '' }, async () => {});
const forms = { card, bare } as const;
const refund = ref<string | null>(null);
(window as unknown as { kitFormError: unknown }).kitFormError = {
    set(which: keyof typeof forms, errors: Record<string, string>) {
        forms[which].clearErrors();
        forms[which].setError(errors as never);
    },
    refund(message: string | null) {
        refund.value = message;
    },
};
</script>
<template>
    <main class="bg-background text-foreground mx-auto grid min-h-screen max-w-2xl content-start gap-6 p-4 sm:p-8">
        <h1 class="text-xl font-semibold">Form error line</h1>
        <FormCard :form="card" title="Event" :sticky="false" data-test-form="card">
            <Field id="title" name="title" label="Title" :span="3" :error="card.errors.title"><Input id="title" v-model="card.data.title" name="title" /></Field>
            <Field id="item-name" name="items[0][name]" label="First item" :span="3" :error="(card.errors as Record<string, string>)['items.0.name']"><Input id="item-name" v-model="card.data.items[0].name" name="items[0][name]" /></Field>
        </FormCard>
        <form class="bg-card rounded-xl border" data-test-form="bare" novalidate @submit.prevent>
            <div class="grid gap-4 p-6">
                <Field id="note" name="note" label="Note" :error="bare.errors.note"><Input id="note" v-model="bare.data.note" name="note" /></Field>
            </div>
            <FormActions :form="bare" :form-error-keys="['stale']" :sticky="false" :cancel="false">
                <template #form-error="{ message, key }">
                    <p role="alert" class="text-destructive-text basis-full text-sm font-medium" data-custom-error :data-key="key">Not saved: {{ message }}</p>
                </template>
            </FormActions>
        </form>
        <section class="bg-card grid gap-2 rounded-xl border p-6" data-test-form="standalone">
            <h2 class="font-semibold">Refund $40.00</h2>
            <FormError :message="refund" data-refund-error />
            <FormError :message="null" data-empty-error />
            <FormError data-row-error>Couldn't archive <strong>Beta Bot</strong>: it has open bookings.</FormError>
        </section>
    </main>
</template>
