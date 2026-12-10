<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { ref } from 'vue';
import type { LocalTablePatch } from '@/components/Kit/Table/localTable';
import DataTable from '@/components/Kit/Table/DataTable.vue';
import { useLocalTable } from '@/components/Kit/Table/useLocalTable';

// A DataTable over rows the page holds (?local-table, &dark under .dark): twelve invoices, five a page, sortable by number and total (cents read through
// value()), filtered by status and searched by client; the Status column starts hidden and the Columns menu shows it. Nothing may visit: the stub router
// logs any GET to window.kitGets. `window.addInvoice()` stands in for a sync that brings a new row, and `window.localQuery()` reads the query.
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
        { key: 'status', label: 'Status', hideable: true, hiddenByDefault: true },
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

// &bridge: an app's own query keys through `apply`, as an app whose server reads `?filter[q]=…&page=2` bridges a server-filtered page onto DataTable (the
// server answers 400 to the kit's `filter[search]`). The table is the server's shape; `apply` sends the app's own GET, and the stub router logs it.
const values: Record<string, string | null> = { q: 'ink', status: 'sent' };
function bridge(patch: LocalTablePatch) {
    const filter = { ...values };
    if (patch.search !== undefined) filter.q = patch.search || null;
    for (const [key, value] of Object.entries(patch.filters ?? {})) filter[key] = value || null;
    router.get('/invoices', { filter: Object.fromEntries(Object.entries(filter).filter(([, value]) => value)), ...(patch.sort ? { sort: patch.sort } : {}), ...(patch.page && patch.page > 1 ? { page: patch.page } : {}) }, { preserveState: true, preserveScroll: true, replace: patch.search !== undefined });
}
const bridged = query.has('bridge')
    ? {
          rows: invoices.value.slice(0, 5),
          columns: [
              { key: 'number', label: 'Number', sortable: true, hideable: false, hiddenByDefault: false, align: null, srOnlyLabel: false, sortBy: null },
              { key: 'client', label: 'Client', sortable: false, hideable: false, hiddenByDefault: false, align: null, srOnlyLabel: false, sortBy: null },
          ],
          sort: null,
          search: values.q,
          filters: { status: 'sent' },
          tabs: [],
          pagination: { page: 1, perPage: 5, total: 12, from: 1, to: 5, lastPage: 3 },
          emptyState: null,
          choices: [{ key: 'status', label: 'Status', kind: 'select' as const, options: statuses.map((value) => ({ value, label: value })) }],
          apply: bridge,
      }
    : null;
</script>
<template>
    <main class="bg-background text-foreground min-h-screen p-4">
        <h1 class="mb-4 text-lg font-semibold">Invoices</h1>
        <DataTable v-if="bridged" :table="bridged" row-label="number" search-label="Search invoices" />
        <DataTable v-else :table="table" row-label="number" search-label="Search invoices">
            <template #cell-total="{ value }">{{ money(value as number) }}</template>
        </DataTable>
    </main>
</template>
