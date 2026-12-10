<script setup lang="ts">
import DataTable from '@/components/Kit/Table/DataTable.vue';
import { useLocalTable } from '@/components/Kit/Table/useLocalTable';

// A column's cell links the row's name (?row-link, &dark under .dark). A server-shaped table whose Client column sends `href: 'url'` (Birch Lane's row has
// no URL, so its name stays text), with a row action on each row; a `cell-owner` slot that links with the slot's `href`; and a useLocalTable whose Number
// column links through a function of the row.
const query = new URLSearchParams(window.location.search);
if (query.has('dark')) document.documentElement.classList.add('dark');
const edit = (id: number) => ({ key: 'edit', label: 'Edit', url: `/clients/${id}/edit`, method: 'get', destructive: false, confirm: null });
const clients = {
    rows: [
        { id: 1, name: 'Ana Lopez', owner: 'Émile Roy', since: '2026-03-02', url: '/clients/1', owner_url: '/people/7', actions: [edit(1)] },
        { id: 2, name: 'Northwind Farms Cooperative of the Upper Valley', owner: 'Zed Co', since: '2026-05-19', url: '/clients/2', owner_url: '/people/8', actions: [edit(2)] },
        { id: 3, name: 'Birch Lane', owner: 'Ana Lopez', since: '2026-07-30', url: null, owner_url: null, actions: [edit(3)] },
    ],
    columns: [
        { key: 'name', label: 'Client', sortable: false, hideable: false, hiddenByDefault: false, align: null, srOnlyLabel: false, sortBy: null, date: null, href: 'url' },
        { key: 'owner', label: 'Owner', sortable: false, hideable: false, hiddenByDefault: false, align: null, srOnlyLabel: false, sortBy: null, date: null, href: 'owner_url' },
        { key: 'since', label: 'Client since', sortable: false, hideable: false, hiddenByDefault: false, align: null, srOnlyLabel: false, sortBy: null, date: 'date' as const, href: null },
        { key: 'actions', label: 'Actions', sortable: false, hideable: false, hiddenByDefault: false, align: 'end', srOnlyLabel: true, sortBy: null, date: null, href: null },
    ],
    sort: null,
    search: null,
    filters: {},
    tabs: [],
    pagination: { page: 1, perPage: 10, total: 3, from: 1, to: 3, lastPage: 1 },
    emptyState: null,
    noun: 'client',
};
const { table: invoices } = useLocalTable(
    () => [
        { id: 41, number: 'INV-41', total: '$120.00' },
        { id: 42, number: 'INV-42', total: '$80.50' },
    ],
    {
        columns: [
            { key: 'number', label: 'Number', sortable: true, href: (row) => `/invoices/${row.id}` },
            { key: 'total', label: 'Total', align: 'end' },
        ],
    },
);
</script>
<template>
    <main class="bg-background text-foreground grid min-h-screen content-start gap-6 p-4 sm:p-8">
        <h1 class="text-xl font-semibold">Clients</h1>
        <div data-test-table="clients">
            <DataTable :table="clients" row-label="name" :toolbar="false">
                <template #cell-owner="{ value, href }">
                    <a v-if="href" :href="href" class="text-link underline" data-owner-link>{{ value }}</a>
                    <span v-else>{{ value }}</span>
                </template>
            </DataTable>
        </div>
        <div data-test-table="invoices">
            <DataTable :table="invoices" row-label="number" :toolbar="false" />
        </div>
    </main>
</template>
