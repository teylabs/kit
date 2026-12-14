import { computed, ref, toValue, type MaybeRefOrGetter } from 'vue';
import {
    emptyLocalQuery,
    localTable,
    patchLocalQuery,
    type LocalTableOptions,
    type LocalTablePatch,
    type LocalTableQuery,
} from './localTable';

// A DataTable over rows the page holds: `const { table, query } = useLocalTable(() => invoices.value, { columns, filters, perPage })`, then
// `<DataTable :table="table" />`. The table carries `apply`, so its search, filters, sort and pages change `query` here rather than visiting the server;
// new rows (an edit, a sync) rebuild it on the same query. `initial` starts the query (a saved view).
export function useLocalTable<R extends { id: string | number }>(
    rows: MaybeRefOrGetter<readonly R[]>,
    options: MaybeRefOrGetter<LocalTableOptions<R>>,
    initial: Partial<LocalTableQuery> = {},
) {
    const query = ref<LocalTableQuery>({ ...emptyLocalQuery(), ...initial });
    const apply = (patch: LocalTablePatch) => {
        query.value = patchLocalQuery(query.value, patch);
    };
    const table = computed(() => ({
        ...localTable(toValue(rows), toValue(options), query.value),
        apply,
    }));
    return { table, query };
}
