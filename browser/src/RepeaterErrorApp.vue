<script setup lang="ts">
import { provide, reactive } from 'vue';
import Field from '@/components/Kit/Form/Field.vue';
import FormActions from '@/components/Kit/Form/FormActions.vue';
import FormFieldset from '@/components/Kit/Form/FormFieldset.vue';
import Input from '@/components/Kit/Form/Input.vue';
import Repeater from '@/components/Kit/Form/Repeater.vue';

// A list's own error (?repeater-error, `&dark`; docs/form-fields.md), invented copy. Inertia's <Form> context is stood in for by the Symbol Inertia provides
// ("InertiaFormContext"), carrying Laravel's errors: one on the list itself (`fee_instalments`) and one on its second row. A Repeater reads its list error from
// the form under the rows, with a FormActions whose form has the same errors; a table-layout Repeater takes `error`; one without an error stays valid; and a
// FormFieldset with a description takes `error`.
const errors = reactive<Record<string, string>>({
    fee_instalments: 'The shares must add up to 100%.',
    'fee_instalments.1.share': 'Enter a share of at least 1%.',
});
provide(Symbol('InertiaFormContext'), reactive({ errors }));
const form = reactive({ processing: false, isDirty: true, hasErrors: true, recentlySuccessful: false, progress: null, errors, reset() {} });
const instalments = [
    { id: 'i1', share: '50' },
    { id: 'i2', share: '0' },
    { id: 'i3', share: '30' },
];
const tiers = [
    { id: 't1', name: 'Friend', amount: '100' },
    { id: 't2', name: 'Patron', amount: '250' },
];
const contacts = [{ id: 'c1', email: 'ada@example.test' }];
</script>
<template>
    <main class="bg-background text-foreground grid min-h-screen max-w-2xl content-start gap-10 p-4 sm:p-8">
        <h1 class="text-lg font-medium">Fees and sponsorship</h1>
        <form aria-label="Fee instalments" class="grid gap-4 rounded-lg border" data-case="context" @submit.prevent>
            <div class="grid gap-4 p-4">
                <h2 class="font-medium">Fee instalments</h2>
                <Repeater name="fee_instalments" :rows="instalments" :template="{ share: '' }" item-label="Instalment" add-label="Add instalment" label="Instalments">
                    <template #row="{ row, name }">
                        <Field :id="`share-${row.id}`" :name="name('share')" label="Share (%)"><Input :id="`share-${row.id}`" :name="name('share')" :model-value="row.share" /></Field>
                    </template>
                </Repeater>
            </div>
            <FormActions :form="form" :sticky="false" :warn-on-leave="false" />
        </form>
        <section class="grid gap-4" data-case="prop">
            <h2 class="font-medium">Sponsorship tiers</h2>
            <Repeater name="sponsorship_tiers" :rows="tiers" :template="{ name: '', amount: '' }" :columns="['Name', 'Amount']" grid-class="@lg:grid-cols-[1fr_8rem_auto]" item-label="Tier" add-label="Add tier" label="Sponsorship tiers" error="Add at least one tier above $500.">
                <template #row="{ row, name }">
                    <Field :id="`tier-name-${row.id}`" :name="name('name')" label="Name"><Input :id="`tier-name-${row.id}`" :name="name('name')" :model-value="row.name" /></Field>
                    <Field :id="`tier-amount-${row.id}`" :name="name('amount')" label="Amount"><Input :id="`tier-amount-${row.id}`" :name="name('amount')" :model-value="row.amount" /></Field>
                </template>
            </Repeater>
        </section>
        <section class="grid gap-4" data-case="valid">
            <h2 class="font-medium">Contacts</h2>
            <Repeater name="contacts" :rows="contacts" :template="{ email: '' }" item-label="Contact" add-label="Add contact">
                <template #row="{ row, name }">
                    <Field :id="`contact-${row.id}`" :name="name('email')" label="Email"><Input :id="`contact-${row.id}`" :name="name('email')" :model-value="row.email" /></Field>
                </template>
            </Repeater>
        </section>
        <FormFieldset title="Reminders" description="We send them before each instalment is due." :level="2" error="Choose at least one way to remind payers." data-case="fieldset">
            <Field id="reminder-days" label="Days before"><Input id="reminder-days" model-value="7" /></Field>
        </FormFieldset>
    </main>
</template>
