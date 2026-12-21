# DataTable

`<DataTable>` (`Kit/Table/DataTable.vue`) renders a `TableData` the server builds: the rows (already filtered, sorted and paginated), the columns, the URL state and the empty state. A page that owns its query builds it with `TableQuery`; the client decides nothing about permissions.

For a frozen document's lines (an invoice, a statement) rather than an index, use [LineItems](line-items.md). For a page toolbar's filters in one popover, from the same declarations, use [FilterPopover](filter-popover.md).

## The server: TableQuery

```php
TableQuery::for(Member::query(), $request)
    ->column('name', 'Name', 'name')
    ->column('joinedAt', 'Joined', 'created_at')
    ->column('status', 'Status')
    ->search(fn ($query, $value) => $query->where('name', 'like', "%{$value}%"))
    ->defaultSort('joinedAt', descending: true)
    ->build(fn (Member $member) => ['id' => $member->id, 'name' => $member->name, 'joinedAt' => $member->created_at, 'status' => $member->status, 'actions' => [...]]);
```

- **Typed:** TableQuery is generic over its model (`@template TModel`). With `Builder<Member>`, `build(fn (Member $m) => …)` passes PHPStan, and a closure for another model is refused.
- **Sorting:** `defaultSort('joinedAt')` takes a column *key* and sorts by the SQL column the key was declared with (`created_at`). A requested `?sort=` wins.
- **Ties:** rows that tie on the sort column are ordered by the model's key, in the sort's direction (ascending with no sort), so they keep their places after an update and a page never repeats or skips one. Reversing the sort reverses the rows exactly. A sort on the key itself adds nothing.
- **Past the last page:** a request beyond the last page (a bookmark, or rows deleted since) redirects to the last page. It keeps the rest of the query and the session's flashed toast.
- **The generated TypeScript:** a row is `{ id; actions? } & Record<string, unknown>`, and `emptyState` is `'first-use' | 'no-results' | null`.

## Rows the page already holds: useLocalTable

A page that renders an index from browser data (rows it loaded once, a local store, an offline tier) has no server to run the query. `useLocalTable` builds the same `TableData` from those rows, so the page uses the kit `DataTable` rather than its own:

```vue
<script setup lang="ts">
import { DataTable, useLocalTable } from '@kit/ui';

const { table } = useLocalTable(() => invoices.value, {
    columns: [
        { key: 'number', label: 'Number', sortable: true },
        { key: 'client', label: 'Client', value: (invoice) => invoice.client?.name ?? '' },
        { key: 'total', label: 'Total', sortable: true, align: 'end' },
        { key: 'issuedOn', label: 'Issued', sortable: true, date: 'date' },
    ],
    filters: [{ key: 'status', label: 'Status', options: [{ value: 'draft', label: 'Draft' }, { value: 'paid', label: 'Paid' }] }],
    searchIn: ['number', 'client'],
    perPage: 25,
    noun: 'invoice',
});
</script>
<template>
    <DataTable :table="table" row-label="number">
        <template #cell-total="{ row }"><Amount :value="String(row.total)" kind="money" :currency="row.currency" /></template>
    </DataTable>
</template>
```

- **No visits.** The table carries `apply`. DataTable then calls it with what changed (search, a filter, a sort, a page) instead of an Inertia visit, and its page links are buttons. A change other than the page goes back to page 1, as a server visit does. `query` (returned beside `table`) holds `{ search, filters, sort, page }`; pass a third argument to start from a saved view (`{ sort: '-issuedOn' }`). New rows, from an edit or a sync, rebuild the table on the same query.
- **Search** matches a substring of each `searchIn` key (default every column), ignoring case and accents. A column's `value(row)` is what search and sort read when the cell's value isn't `row[key]`, such as a name for a client id.
- **Sort** is by a `sortable` column: `key` ascending, `-key` descending. Text compares numerically (INV-2 before INV-10), numbers by value, ties keep the rows' order, and empty values go last either way.
- **Filters** are single-value selects in the toolbar. A row passes when `String(row[key])` equals the choice, or when `match(row, value)` says so. `default` applies while nothing is chosen. Multi and search filters, FilterPopover and `tabs` need a server, so a local table leaves them out; on a phone its selects stay in the toolbar.
- **Empty states**: no rows at all is `first-use`, and rows with none matching is `no-results`.
- Each row needs an `id`. Row actions and `bulkActions` work as on a server table; set them on the rows or the returned table.
- `localTable(rows, options, query)` is the same build as a plain function, for a page that keeps its own query.

## Row labels: `row-label`

Each row's controls are named after it. Pass a column key, or a function of the row:

```vue
<DataTable :table="members" row-label="name" />
```

- The actions trigger reads "Actions for Ana Lopez" and the select checkbox "Select Ana Lopez".
- Without `row-label`, or when the row's value is empty, it's the row's number ("Actions for row 3").

## Link the row's name: a column's `href`

A row's name usually opens the row. Give that column `href` and each cell links there, a real `<a>` (an Inertia Link) in that cell only. It takes the ink tone: the text's own colour, told apart by its underline, never `text-primary` (standards' `ui.quiet-links`). The row itself is never a link: rows already carry selection and row actions, and a clickable row hides both.

On the server, `href` names the row key that holds the URL:

```php
TableQuery::for(Client::query(), $request)
    ->column('name', 'Client', 'name', href: 'url')
    ->column('owner', 'Owner')
    ->build(fn (Client $client) => ['id' => $client->id, 'name' => $client->name, 'url' => route('clients.show', $client), 'owner' => $client->owner->name]);
```

In `useLocalTable`, or on columns the page builds itself, `href` is a row key or a function of the row:

```ts
{ key: 'number', label: 'Number', sortable: true, href: (invoice) => `/invoices/${invoice.id}` }
```

- A row whose URL is empty or null keeps its name as text, so a row the viewer can't open isn't a link.
- A `cell-<key>` slot replaces the link, as it replaces the text, and gets the URL as `href` beside `row` and `value`.
- On a phone the name is the row's card title, linked the same way.

## Row actions: links and buttons

A `get` action descriptor without a `confirm` renders as a **link**, so it can be opened in a new tab, copied, and is announced as a link:

- Inline, it's a kit Button with `href`: an Inertia Link, or an `<a target="_blank" rel="noopener noreferrer">` with `newTab`.
- In the ⌄ menu, the item itself is the link (`role="menuitem"` on the `<a>`).
- The same holds in ActionBar and its menu rows.
- Anything else stays a button: a non-GET, a `confirm`, a dialog intent, or an action the page intercepts.

## Row actions: split or overflow

Each row's actions take one of two layouts:

- **`split`**: the industry-standard split button. The primary action (the row's first non-destructive one) is joined in a ButtonGroup to a chevron menu holding every other action.
- **`overflow`**: quiet inline actions plus a "…" menu (one or two plain actions inline; three or more become the first inline plus the menu).

Without a choice, a row with exactly one primary action plus menu items is `split`, and any other row `overflow`. An explicit variant always wins:

```php
TableQuery::for(Member::query(), $request)->rowActions(variant: 'overflow')->...->build(...);
```

```vue
<DataTable :table="members" row-label="name" :row-actions="{ variant: 'split' }" />
```

The page's `:row-actions` wins over the server's `TableData` `rowActions`. `<RowActions variant="split">` takes the same prop. A row with no plain action (only a destructive one) keeps its lone quiet button in either variant.

Both variants keep the same contract: the menu trigger is named "Actions for <row>", an action in flight makes the row wait (`aria-busy` on the running control), a disabled action's `reason` is its tooltip and description, and red is only the confirm button and the text of a destructive menu item.

## Row action labels are verbs

- Keep `label` a short verb: "Remove", "Revoke", "Resend". The record goes in the accessible name and the confirmation, not the visible label.
- `Action`'s `ariaLabel` is the accessible name when the verb alone is not enough (`ariaLabel: 'Remove Billing'`). RowActions, ActionBar and BulkBar render it as `aria-label`.
- Without `ariaLabel`, RowActions names each action "<Label> <row>" ("Revoke Acme Assistant"), from the same row label as the trigger.
- Confirm titles are short: "<Label> <noun>?" ("Remove permission?"). The record's name goes in the confirm body, where it wraps; it never goes in the bold title. A `confirm` without a `title` asks "<Label> this <noun>?" with the table's `TableQuery::noun()` ("Remove this member?"), else "<Label> this item?", and RowActions puts the record in the Dialog's body, in full.
- `Action`'s `description` is a line under the label in a row action's menu: muted, one line, truncated with an ellipsis, and the item's accessible description (`aria-describedby`). Use it when several items share a label: grant removals that all read "Remove", each described by its grant.
- A visible label over 24 characters or 3 words is clamped with an ellipsis, with its full text in `title`. In development each such label warns once: "row action labels are verbs; put the record in the confirm". tey/standards' `ui.row-action-label` flags them in source.

## Status cells: Badge

```vue
<Badge :tone="member.status === 'active' ? 'success' : 'neutral'">{{ member.statusLabel }}</Badge>
```

- `tone` is neutral, info, success, warning or danger, on the kit's tone tokens (the toasts' tokens), which meet AA in light and dark. `size` is sm or md.
- The text carries the meaning; never rely on the colour alone.

## Several lists on one page means tabs

One page shows one DataTable. When a page has several lists (members and invitations, open and closed), make each list a **tab** (`TableData` `tabs`, or separate routes behind PaneTabs), not several tables stacked on one page. Each tab keeps its own URL state, search, sort and pagination, and the page keeps one toolbar and one bulk bar.

## The first-use empty state: `empty`

`emptyState: 'first-use'` (nothing exists yet) shows a compact EmptyState in the table's place. Word it with `empty`, the same fields as a `ListEmptyData` (`title`, `description`, `action`) plus an `icon` name, instead of filling the `empty-first-use` slot with your own EmptyState:

```vue
<DataTable :table="table" :empty="{ title: 'No invitations yet', description: 'Invite someone and they show up here until they join.', icon: 'mail' }" />
```

- Pass the server's `ListEmptyData` straight through (`:empty="invitations_empty"`); its `variant` is ignored, since the table's own `emptyState` says which state shows.
- `action` is a descriptor drawn under the text, as EmptyState's `actions` are (a dialog intent opens its modal).
- Without `empty` the state reads "Nothing here yet", as before. The `empty-first-use` slot still wins over both. The `no-results` state (a search or filter matched nothing) keeps its own wording and Clear search.

## Coverage

- `composer test:tables`: TableQuery (sorting, the key-to-column default sort, ties broken by the key, the past-the-last-page redirect and its toast, filters, selection, and the generic docblocks).
- `composer test:typescript`: TableData's generated type.
- `composer test:js` (`table-2604.test.mjs`): the row label, links versus buttons, and Badge.
- `composer test:js` (`row-action-layout.test.mjs`): the split and overflow layouts, the default between them, the clamp, the accessible name and the confirmation title.
- `composer test:js` (`local-table.test.mjs`): useLocalTable's build: the table's shape, numeric-aware and stable sorting with empty values last, accent-folding search and `searchIn`, `value()`, filters with `match` and `default`, both empty states, page clamping, and patches returning to page 1.
- `browser/run.mjs` (`?local-table`): DataTable over local rows in Chromium. Sort headers with `aria-sort`, search, the status filter, page buttons, a new row on the same query, the toolbar's select at 390px and axe in light and dark, all with no Inertia visit. `typecheck/fixtures/LocalTable.vue` passes the table straight to DataTable.
- `browser/run.mjs` (`?row-link`, light and dark, 1280 and 390px): a server column's `href: 'url'` and a local table's `href` function link each name with an Inertia `<a>` in that cell only; a row with no URL keeps its text; a `cell-owner` slot gets `href`; no row is a link; the link takes the ink tone, underlined and not `text-primary`; the link takes focus; axe with contrast. `composer test:tables` checks TableQuery's `column(href:)`. Both fail without the change.
- `browser/run.mjs` (`?row-variants`, `?datatable`): both variants, the default rule, accessible names, the clamp and a confirmation carrying a long record name, in Chromium with axe.
