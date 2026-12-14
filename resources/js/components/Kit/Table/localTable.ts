// DataTable's `table` built from rows the page already holds (an app that renders an index from browser data), the shape a server's TableQuery sends:
// search, filters, sort and pages applied here instead of by the server. `useLocalTable` (useLocalTable.ts) keeps the query and hands DataTable `apply`, so its
// search, filters, sort headers and pages change the query in place of an Inertia visit.

export type LocalTableColumn<R> = {
    key: string;
    label: string;
    sortable?: boolean;
    hideable?: boolean;
    hiddenByDefault?: boolean;
    align?: 'start' | 'end' | null;
    srOnlyLabel?: boolean;
    date?: 'relative' | 'local' | 'datetime' | 'date' | 'time' | 'ymd' | null;
    // The value it sorts and searches by, when that isn't `row[key]` (a name for a client id, cents for a formatted amount).
    value?: (row: R) => unknown;
    // The URL the cell links to (the row's name, as a real <a>): a row key holding it, or a function of the row.
    href?: string | ((row: R) => string | null | undefined);
};
export type LocalTableFilter<R> = {
    key: string;
    label: string;
    options: { value: string; label: string; group?: string | null }[];
    default?: string | null;
    // Whether a row passes the chosen value; without it, `String(row[key]) === value`. Filters are single-value selects, the ones DataTable's toolbar shows.
    match?: (row: R, value: string) => boolean;
};
export type LocalTableOptions<R> = {
    columns: LocalTableColumn<R>[];
    filters?: LocalTableFilter<R>[];
    // The keys search reads (each through its column's `value`); default every column.
    searchIn?: string[];
    perPage?: number;
    noun?: string | null;
};
export type LocalTableQuery = {
    search: string | null;
    filters: Record<string, string>;
    // A column key ascending, `-key` descending, or null for the rows' own order.
    sort: string | null;
    page: number;
};
// What DataTable asks for: only the parts that change. A change other than `page` goes back to page 1, as a server visit does.
export type LocalTablePatch = {
    search?: string | null;
    filters?: Record<string, string | null>;
    sort?: string | null;
    page?: number;
};

export const emptyLocalQuery = (): LocalTableQuery => ({
    search: null,
    filters: {},
    sort: null,
    page: 1,
});

export function patchLocalQuery(
    query: LocalTableQuery,
    patch: LocalTablePatch,
): LocalTableQuery {
    const filters = { ...query.filters };
    for (const [name, value] of Object.entries(patch.filters ?? {}))
        if (value) filters[name] = value;
        else delete filters[name];
    return {
        search:
            patch.search !== undefined ? patch.search || null : query.search,
        filters,
        sort: patch.sort !== undefined ? patch.sort : query.sort,
        page: patch.page ?? 1,
    };
}

const fold = (value: unknown) =>
    String(value ?? '')
        .normalize('NFD')
        .replace(/\p{M}/gu, '')
        .toLocaleLowerCase();
const blank = (value: unknown) =>
    value === null || value === undefined || value === '';
const collator = new Intl.Collator(undefined, {
    numeric: true,
    sensitivity: 'base',
});
function compare(a: unknown, b: unknown): number {
    if (typeof a === 'number' && typeof b === 'number') return a - b;
    if (typeof a === 'boolean' && typeof b === 'boolean')
        return Number(a) - Number(b);
    return collator.compare(String(a), String(b));
}

export function localTable<R extends { id: string | number }>(
    rows: readonly R[],
    options: LocalTableOptions<R>,
    query: LocalTableQuery = emptyLocalQuery(),
) {
    const columns = new Map(options.columns.map((c) => [c.key, c]));
    const read = (row: R, key: string) => {
        const column = columns.get(key);
        return column?.value
            ? column.value(row)
            : (row as Record<string, unknown>)[key];
    };
    let shown = [...rows];
    const needle = fold(query.search).trim();
    if (needle) {
        const keys = options.searchIn ?? options.columns.map((c) => c.key);
        shown = shown.filter((row) =>
            keys.some((key) => fold(read(row, key)).includes(needle)),
        );
    }
    for (const filter of options.filters ?? []) {
        const value = query.filters[filter.key] || filter.default || '';
        if (!value) continue;
        const passes =
            filter.match ??
            ((row: R, want: string) =>
                String((row as Record<string, unknown>)[filter.key]) === want);
        shown = shown.filter((row) => passes(row, value));
    }
    const descending = query.sort?.startsWith('-') ?? false;
    const sortKey = query.sort?.replace(/^-/, '') ?? null;
    const sortable =
        sortKey !== null && columns.get(sortKey)?.sortable ? sortKey : null;
    if (sortable) {
        // Stable, with empty values last whichever way it runs.
        shown = shown
            .map((row, index) => ({ row, index, value: read(row, sortable) }))
            .sort((a, b) => {
                if (blank(a.value) !== blank(b.value))
                    return blank(a.value) ? 1 : -1;
                const order = blank(a.value) ? 0 : compare(a.value, b.value);
                return (descending ? -order : order) || a.index - b.index;
            })
            .map((entry) => entry.row);
    }
    const perPage = Math.max(1, options.perPage ?? 25);
    const total = shown.length;
    const lastPage = Math.max(1, Math.ceil(total / perPage));
    const page = Math.min(Math.max(1, Math.floor(query.page) || 1), lastPage);
    const start = (page - 1) * perPage;
    const pageRows = shown.slice(start, start + perPage);
    return {
        rows: pageRows,
        columns: options.columns.map((c) => ({
            key: c.key,
            label: c.label,
            sortable: c.sortable ?? false,
            hideable: c.hideable ?? false,
            hiddenByDefault: c.hiddenByDefault ?? false,
            align: c.align ?? null,
            srOnlyLabel: c.srOnlyLabel ?? false,
            sortBy: null,
            date: c.date ?? null,
            href: c.href ?? null,
        })),
        sort: sortable
            ? { column: sortable, direction: descending ? 'desc' : 'asc' }
            : null,
        search: query.search || null,
        filters: { ...query.filters },
        tabs: [] as {
            key: string;
            label: string;
            url: string;
            count: number;
            current: boolean;
        }[],
        pagination: {
            page,
            perPage,
            total,
            from: total ? start + 1 : null,
            to: total ? start + pageRows.length : null,
            lastPage,
        },
        emptyState: (!rows.length
            ? 'first-use'
            : !total
              ? 'no-results'
              : null) as 'first-use' | 'no-results' | null,
        choices: (options.filters ?? []).map((f) => ({
            key: f.key,
            label: f.label,
            options: f.options,
            kind: 'select' as const,
            default: f.default ?? null,
            narrows: null,
        })),
        noun: options.noun ?? null,
    };
}
