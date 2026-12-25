<script setup lang="ts">
import { ref } from 'vue';
import CheckboxCardGroup from '@/components/Kit/Form/CheckboxCardGroup.vue';
import Field from '@/components/Kit/Form/Field.vue';
import Input from '@/components/Kit/Form/Input.vue';
import InputCheckbox from '@/components/Kit/Form/InputCheckbox.vue';
import LockedForm from '@/components/Kit/Form/LockedForm.vue';
import Repeater from '@/components/Kit/Form/Repeater.vue';
import DataTable from '@/components/Kit/Table/DataTable.vue';

// The kit's checkboxes for run.mjs (?checkbox-targets, =dark under .dark), invented copy: a Repeater's "Optional" and "Untaxed" in the input grid and in
// cards, a stacked list, one with a description, locked and disabled, a CheckboxCardGroup, and a selectable DataTable with a hideable column. Each is read
// for axe's target-size and a 24×24 hit area around its box at 1280 and 390px.
if (new URLSearchParams(window.location.search).get('checkbox-targets') === 'dark') document.documentElement.classList.add('dark');
const lines = [
    { id: 'l1', item: 'Labour', amount: '120', optional: false, untaxed: true },
    { id: 'l2', item: 'Parts', amount: '45', optional: true, untaxed: false },
];
const template = { item: '', amount: '', optional: false, untaxed: false };
const extras = ref<string[]>(['wrap']);
const column = (key: string, label: string, hideable = false) => ({ key, label, sortable: false, hideable, hiddenByDefault: false, align: null, srOnlyLabel: false, sortBy: null });
const table = {
    rows: [
        { id: 1, name: 'Maple Street', city: 'Halifax' },
        { id: 2, name: 'Birch Lane', city: 'Moncton' },
        { id: 3, name: 'Cedar Road', city: 'Truro' },
    ],
    columns: [column('name', 'Name'), column('city', 'City', true)],
    sort: null, search: null, filters: [], tabs: [],
    bulkActions: [{ key: 'archive', label: 'Archive', url: '/sites/archive', method: 'post', destructive: false, confirm: null }],
    pagination: { page: 1, perPage: 3, total: 3, from: 1, to: 3, lastPage: 1 },
    emptyState: null,
};
</script>
<template>
    <main class="bg-background text-foreground grid min-h-screen max-w-3xl content-start gap-8 p-4 sm:p-8">
        <h1 class="text-lg font-medium">Checkbox targets</h1>
        <section class="grid gap-4" data-case="repeater-grid">
            <h2 class="font-medium">Quote lines</h2>
            <Repeater name="lines" :rows="lines" :template="template" :columns="['Item', 'Amount', 'Optional', 'Untaxed']" grid-class="@lg:grid-cols-[1fr_6rem_auto_auto]" item-label="Line" add-label="Add line" label="Quote lines">
                <template #row="{ row, name }">
                    <Field :id="`grid-item-${row.id}`" :name="name('item')" label="Item"><Input :id="`grid-item-${row.id}`" :name="name('item')" :model-value="row.item" /></Field>
                    <Field :id="`grid-amount-${row.id}`" :name="name('amount')" label="Amount"><Input :id="`grid-amount-${row.id}`" :name="name('amount')" :model-value="row.amount" /></Field>
                    <InputCheckbox :id="`grid-optional-${row.id}`" :name="name('optional')" value="1" :model-value="row.optional">Optional</InputCheckbox>
                    <InputCheckbox :id="`grid-untaxed-${row.id}`" :name="name('untaxed')" value="1" :model-value="row.untaxed">Untaxed</InputCheckbox>
                </template>
            </Repeater>
        </section>
        <section class="grid gap-4" data-case="repeater-cards">
            <h2 class="font-medium">Extras</h2>
            <Repeater name="extras" :rows="lines" :template="template" item-label="Extra" add-label="Add extra" label="Extras">
                <template #row="{ row, name }">
                    <Field :id="`card-item-${row.id}`" :name="name('item')" label="Item"><Input :id="`card-item-${row.id}`" :name="name('item')" :model-value="row.item" /></Field>
                    <div class="flex flex-wrap gap-x-4 gap-y-2">
                        <InputCheckbox :id="`card-optional-${row.id}`" :name="name('optional')" value="1" :model-value="row.optional">Optional</InputCheckbox>
                        <InputCheckbox :id="`card-untaxed-${row.id}`" :name="name('untaxed')" value="1" :model-value="row.untaxed">Untaxed</InputCheckbox>
                    </div>
                </template>
            </Repeater>
        </section>
        <section class="grid gap-2" data-case="stack">
            <h2 class="font-medium">Notify</h2>
            <InputCheckbox id="notify-owner">The owner</InputCheckbox>
            <InputCheckbox id="notify-tenant" :model-value="true">The tenant</InputCheckbox>
            <InputCheckbox id="notify-all" description="Includes people added later.">Everyone on the file</InputCheckbox>
            <InputCheckbox id="notify-off" disabled>The insurer</InputCheckbox>
        </section>
        <LockedForm :save="null" data-case="locked">
            <InputCheckbox id="locked-terms" :model-value="true">Terms accepted</InputCheckbox>
        </LockedForm>
        <section data-case="cards">
            <CheckboxCardGroup id="extras-cards" v-model="extras" name="extras" label="Finishes" :options="[{ value: 'wrap', label: 'Gift wrap' }, { value: 'card', label: 'Card', description: 'A handwritten note.' }]" />
        </section>
        <section data-case="datatable">
            <DataTable :table="table as never" row-label="name" />
        </section>
    </main>
</template>
