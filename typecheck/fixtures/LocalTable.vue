<script setup lang="ts">
// useLocalTable's table passed straight to DataTable, from a ref of typed rows, with a column value() and a filter match(). Compiled by bin/typecheck-components.sh; never rendered.
import { ref } from 'vue';
import { DataTable, localTable, useLocalTable, type LocalTableOptions } from '@/components/Kit';

type Invoice = { id: number; number: string; clientName: string | null; totalCents: number; paid: boolean };
const invoices = ref<Invoice[]>([]);
const options: LocalTableOptions<Invoice> = {
    columns: [
        { key: 'number', label: 'Number', sortable: true, href: (row) => `/invoices/${row.id}` },
        { key: 'client', label: 'Client', value: (row) => row.clientName ?? '' },
        { key: 'totalCents', label: 'Total', sortable: true, align: 'end' },
    ],
    filters: [{ key: 'paid', label: 'Paid', options: [{ value: 'yes', label: 'Paid' }], match: (row, value) => row.paid === (value === 'yes') }],
    perPage: 20,
};
const { table, query } = useLocalTable(invoices, options, { sort: '-totalCents' });
const snapshot = localTable(invoices.value, options, { ...query.value, page: 2 });
const first: number | null = snapshot.pagination.from;
</script>
<template>
    <DataTable :table="table" row-label="number" />
    <p>{{ first }}</p>
</template>
