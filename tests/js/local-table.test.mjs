import assert from 'node:assert/strict';
import test from 'node:test';

// localTable.ts has no imports, so Node loads it as it is (type stripping).
const { localTable, patchLocalQuery, emptyLocalQuery } = await import(new URL('../../resources/js/components/Kit/Table/localTable.ts', import.meta.url).href);

const rows = [
    { id: 1, number: 'INV-10', client: 'Émile Roy', status: 'paid', total: 900, due: '2026-03-01' },
    { id: 2, number: 'INV-9', client: 'Ana Lopez', status: 'draft', total: 12000, due: null },
    { id: 3, number: 'INV-2', client: 'Zed Co', status: 'paid', total: 100, due: '2026-01-15' },
    { id: 4, number: 'INV-11', client: 'ana lopez', status: 'sent', total: 900, due: '2026-02-01' },
];
const options = {
    columns: [
        { key: 'number', label: 'Number', sortable: true },
        { key: 'client', label: 'Client', sortable: true },
        { key: 'total', label: 'Total', sortable: true, align: 'end' },
        { key: 'due', label: 'Due', sortable: true, date: 'date', hideable: true },
        { key: 'status', label: 'Status' },
    ],
    filters: [{ key: 'status', label: 'Status', options: [{ value: 'paid', label: 'Paid' }, { value: 'draft', label: 'Draft' }, { value: 'sent', label: 'Sent' }] }],
    perPage: 2,
};
const q = (patch) => ({ ...emptyLocalQuery(), ...patch });
const ids = (table) => table.rows.map((row) => row.id);

test('the table has the server shape: columns filled in, no sort, page 1 of 2, the filters as select choices', () => {
    const table = localTable(rows, options);
    assert.deepEqual(ids(table), [1, 2], 'the rows\' own order, first page');
    assert.deepEqual(table.pagination, { page: 1, perPage: 2, total: 4, from: 1, to: 2, lastPage: 2 });
    assert.deepEqual(table.columns[2], { key: 'total', label: 'Total', sortable: true, hideable: false, hiddenByDefault: false, align: 'end', srOnlyLabel: false, sortBy: null, date: null, href: null });
    assert.equal(table.columns[3].date, 'date');
    assert.deepEqual(table.choices, [{ key: 'status', label: 'Status', options: options.filters[0].options, kind: 'select', default: null, narrows: null }]);
    assert.deepEqual([table.sort, table.search, table.filters, table.tabs, table.emptyState], [null, null, {}, [], null]);
});

test('sort: numeric-aware text (INV-2 < INV-9 < INV-10), numbers by value, descending with "-key", ties in row order, empty values last both ways', () => {
    const all = { ...options, perPage: 10 };
    assert.deepEqual(ids(localTable(rows, all, q({ sort: 'number' }))), [3, 2, 1, 4]);
    assert.deepEqual(ids(localTable(rows, all, q({ sort: '-number' }))), [4, 1, 2, 3]);
    assert.deepEqual(ids(localTable(rows, all, q({ sort: 'total' }))), [3, 1, 4, 2], '100 < 900 = 900 < 12000, the tie kept in row order');
    assert.deepEqual(ids(localTable(rows, all, q({ sort: '-total' }))), [2, 1, 4, 3], 'descending keeps the tie in row order too');
    assert.deepEqual(ids(localTable(rows, all, q({ sort: 'due' }))), [3, 4, 1, 2], 'null last ascending');
    assert.deepEqual(ids(localTable(rows, all, q({ sort: '-due' }))), [1, 4, 3, 2], 'null last descending');
    assert.deepEqual(localTable(rows, all, q({ sort: '-due' })).sort, { column: 'due', direction: 'desc' });
    const unsortable = localTable(rows, all, q({ sort: 'status' }));
    assert.deepEqual([ids(unsortable), unsortable.sort], [[1, 2, 3, 4], null], 'a column that is not sortable is ignored');
});

test('search folds case and accents over every column, or only searchIn; a column\'s value() is what it reads', () => {
    const all = { ...options, perPage: 10 };
    assert.deepEqual(ids(localTable(rows, all, q({ search: '  ANA ' }))), [2, 4]);
    assert.deepEqual(ids(localTable(rows, all, q({ search: 'emile' }))), [1], 'É matches e');
    assert.deepEqual(ids(localTable(rows, { ...all, searchIn: ['client'] }, q({ search: 'paid' }))), [], 'status is not searched');
    assert.deepEqual(ids(localTable(rows, all, q({ search: 'paid' }))), [1, 3]);
    const cents = { ...all, columns: all.columns.map((c) => (c.key === 'total' ? { ...c, value: (row) => row.total / 100 } : c)) };
    assert.deepEqual(ids(localTable(rows, cents, q({ search: '120' }))), [2], 'value() is searched: 12000 cents reads 120');
    assert.deepEqual(ids(localTable(rows, { ...cents, searchIn: ['total'] }, q({ sort: '-total', search: '9' }))), [1, 4], 'and sorted');
});

test('filters match row[key], or match(row, value); an unset filter takes its default; no match is no-results, no rows first-use', () => {
    const all = { ...options, perPage: 10 };
    assert.deepEqual(ids(localTable(rows, all, q({ filters: { status: 'paid' } }))), [1, 3]);
    const overdue = { ...all, filters: [{ key: 'when', label: 'When', options: [{ value: 'dated', label: 'Dated' }], default: 'dated', match: (row, value) => value === 'dated' && row.due !== null }] };
    assert.deepEqual(ids(localTable(rows, overdue)), [1, 3, 4], 'the default applies with nothing chosen');
    assert.equal(localTable(rows, all, q({ filters: { status: 'void' } })).emptyState, 'no-results');
    assert.equal(localTable(rows, all, q({ search: 'nobody' })).pagination.from, null);
    assert.equal(localTable([], all).emptyState, 'first-use');
});

test('pages: the last page holds the rest, a page past the end is the last, from and to count from 1', () => {
    const three = { ...options, perPage: 3 };
    assert.deepEqual(localTable(rows, three, q({ page: 2 })).pagination, { page: 2, perPage: 3, total: 4, from: 4, to: 4, lastPage: 2 });
    assert.deepEqual(ids(localTable(rows, three, q({ page: 9 }))), [4]);
    assert.equal(localTable(rows, three, q({ page: 0 })).pagination.page, 1);
});

test('a patch changes only what it names and goes back to page 1 unless it is a page', () => {
    const start = q({ search: 'ana', filters: { status: 'paid' }, sort: '-total', page: 3 });
    assert.deepEqual(patchLocalQuery(start, { page: 2 }), { ...start, page: 2 });
    assert.deepEqual(patchLocalQuery(start, { sort: 'client' }), { ...start, sort: 'client', page: 1 });
    assert.deepEqual(patchLocalQuery(start, { search: null }), { ...start, search: null, page: 1 });
    assert.deepEqual(patchLocalQuery(start, { filters: { status: null, kind: 'a' } }), { ...start, filters: { kind: 'a' }, page: 1 });
});
