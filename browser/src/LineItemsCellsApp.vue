<script setup lang="ts">
import LineItems from '@/components/Kit/Table/LineItems.vue';
import RowActions from '@/components/Kit/Table/RowActions.vue';

// LineItems cells (?line-items-cells, `&dark`; docs/line-items.md), invented copy: a stacked quote with an unpriced line ('' quantity, null rate) whose empty
// pairs are left out, and a table whose RowActions sit in a centred column and in an end column, each following its cell, and RowActions outside a table, still at its box's end.
const quoteColumns = [
    { key: 'item', label: 'Item' },
    { key: 'quantity', label: 'Qty', kind: 'number' as const },
    { key: 'rate', label: 'Rate', kind: 'money' as const },
    { key: 'amount', label: 'Amount', kind: 'money' as const },
];
const quoteRows = [
    { item: 'Site visit', quantity: 2, rate: '$85.00', amount: '$170.00' },
    { item: 'Materials to be confirmed', quantity: '', rate: null, amount: 'To be quoted' },
    { item: 'Disposal fee', quantity: 1, rate: '$40.00', amount: '$40.00' },
];
const action = (key: string, label: string) => ({ key, label, url: `/lines/${key}`, method: 'get', destructive: false, confirm: null });
const lineColumns = [
    { key: 'item', label: 'Item' },
    { key: 'edit', label: 'Edit', align: 'center' as const },
    { key: 'amount', label: 'Amount', kind: 'money' as const },
    { key: 'more', label: 'More', align: 'end' as const },
];
const lineRows = [
    { item: 'Site visit', amount: '$170.00' },
    { item: 'Disposal fee', amount: '$40.00' },
];
</script>
<template>
    <main class="bg-background text-foreground grid min-h-screen content-start gap-8 p-4 sm:p-8">
        <h1 class="text-lg font-medium">Quote 2207</h1>
        <div data-case="stacked">
            <LineItems caption="Quote 2207 lines" :columns="quoteColumns" :rows="quoteRows" row-header="item" :totals="[{ label: 'Total', value: '$210.00', emphasis: true }]" stack />
        </div>
        <div data-case="actions">
            <LineItems caption="Quote 2207 edits" :columns="lineColumns" :rows="lineRows" row-header="item">
                <template #cell-edit="{ row }"><RowActions :actions="[action('edit', 'Edit')]" :label="`Actions for ${row.item}`" /></template>
                <template #cell-more="{ row }"><RowActions :actions="[action('split', 'Split'), action('copy', 'Copy'), action('note', 'Add note')]" :label="`More for ${row.item}`" variant="menu" /></template>
            </LineItems>
        </div>
        <div class="w-80 max-w-full" data-case="plain">
            <RowActions :actions="[action('open', 'Open')]" label="Actions for Quote 2207" />
        </div>
    </main>
</template>
