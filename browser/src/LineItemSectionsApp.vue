<script setup lang="ts">
import LineItems from '@/components/Kit/Table/LineItems.vue';

if (new URLSearchParams(window.location.search).get('line-item-sections') === 'dark') document.documentElement.classList.add('dark');

// LineItems sections and `hideBelow` for run.mjs (?line-item-sections, `=dark` for the dark tokens): an estimate with a plain line, then Labour and Parts
// sections, its Unit price hidden below sm and its Amount sortable; the same estimate stacked; and the estimate in a 22rem aside, narrow even at 1280px.
const columns = [
    { key: 'item', label: 'Item' },
    { key: 'description', label: 'Description' },
    { key: 'quantity', label: 'Qty', kind: 'number' as const },
    { key: 'price', label: 'Unit price', kind: 'money' as const, hideBelow: 'sm' as const },
    { key: 'amount', label: 'Amount', kind: 'money' as const, sortable: true },
];
const rows = [
    { item: 'Site visit', description: 'Measure and quote', quantity: 1, price: '$0.00', amount: '$0.00' },
    {
        section: 'Labour',
        rows: [
            { item: 'Demolition', description: 'Remove old cabinets', quantity: 6, price: '$85.00', amount: '$510.00' },
            { item: 'Install', description: 'Hang and level new cabinets', quantity: 10, price: '$85.00', amount: '$850.00' },
        ],
    },
    {
        section: 'Parts',
        rows: [
            { item: 'Cabinets', description: 'Shaker, white, 8 units', quantity: 8, price: '$310.00', amount: '$2,480.00' },
            { item: 'Hinges', description: 'Soft-close, pair', quantity: 16, price: '$12.50', amount: '$200.00' },
        ],
    },
];
const totals = [
    { label: 'Subtotal', value: '$4,040.00' },
    { label: 'Tax (13%)', value: '$525.20' },
    { label: 'Total', value: '$4,565.20', emphasis: true },
];
</script>
<template>
    <main class="bg-background text-foreground grid max-w-3xl gap-10 p-4">
        <h1 class="text-xl font-semibold">Estimate 88</h1>
        <LineItems :columns="columns" :rows="rows" caption="Estimate 88 lines" row-header="item" :totals="totals" data-test-estimate />
        <LineItems :columns="columns" :rows="rows" caption="Estimate 88, stacked" row-header="item" :totals="totals" stack data-test-estimate-stacked />
        <aside class="w-[22rem] max-w-full" data-test-aside>
            <LineItems :columns="columns" :rows="rows" caption="Estimate 88 in an aside" caption-hidden :totals="totals" />
        </aside>
    </main>
</template>
