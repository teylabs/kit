<script setup lang="ts">
import { ref } from 'vue';
import DataTable from '@/components/Kit/Table/DataTable.vue';
import { useLocalTable } from '@/components/Kit/Table/useLocalTable';

// A DataTable over rows the page holds (?local-table, &dark under .dark): twelve invoices, five a page, sortable by number and total (cents read through
// value()), filtered by status and searched by client. Nothing may visit: the stub router logs any GET to window.kitGets. `window.addInvoice()` stands in
// for a sync that brings a new row, and `window.localQuery()` reads the query.
const query = new URLSearchParams(window.location.search);
if (query.has('dark')) document.documentElement.classList.add('dark');
const clients = ['Ana Lopez', 'Émile Roy', 'Zed Co', 'Birch Lane'];
const statuses = ['paid', 'sent', 'draft'];
const invoices = ref(
    Array.from({ length: 12 }, (_, i) => ({
        id: i + 1,
        number: `INV-${i + 1}`,
        client: clients[i % 4],
        status: statuses[i % 3],
        total: ((i * 7919) % 50000) + 100,
    })),
);
const { table, query: state } = useLocalTable(() => invoices.value, {
    columns: [
        { key: 'number', label: 'Number', sortable: true },
        { key: 'client', label: 'Client' },
        { key: 'status', label: 'Status' },
        { key: 'total', label: 'Total', sortable: true, align: 'end' },
    ],
    filters: [{ key: 'status', label: 'Status', options: statuses.map((value) => ({ value, label: value[0].toUpperCase() + value.slice(1) })) }],
    searchIn: ['client', 'number'],
    perPage: 5,
    noun: 'invoice',
});
const w = window as unknown as { addInvoice: () => void; localQuery: () => string };
w.addInvoice = () => invoices.value.push({ id: 13, number: 'INV-13', client: 'Ana Lopez', status: 'paid', total: 99 });
w.localQuery = () => JSON.stringify(state.value);
const money = (cents: number) => `$${(cents / 100).toFixed(2)}`;
</script>
<template>
    <main class="bg-background text-foreground min-h-screen p-4">
        <h1 class="mb-4 text-lg font-semibold">Invoices</h1>
        <DataTable :table="table" row-label="number" search-label="Search invoices">
            <template #cell-total="{ value }">{{ money(value as number) }}</template>
        </DataTable>
    </main>
</template>
