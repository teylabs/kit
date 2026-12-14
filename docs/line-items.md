# LineItems

`<LineItems>` (`Kit/Table/LineItems.vue`) is the table of a frozen document: an invoice's lines, the same lines on a public share page, a member statement with a running balance. It is presentational: no selection, search or pagination, and only an optional client-side sort for a report (an index is a [DataTable](data-table.md)), and for a table written by hand in prose, use TextTable (docs/text.md).

```vue
<LineItems
    caption="Invoice 1042 lines"
    :columns="[
        { key: 'item', label: 'Item' },
        { key: 'description', label: 'Description' },
        { key: 'quantity', label: 'Qty', kind: 'number' },
        { key: 'price', label: 'Unit price', kind: 'money' },
        { key: 'amount', label: 'Amount', kind: 'money' },
    ]"
    :rows="invoice.lines"
    :totals="[
        { label: 'Subtotal', value: invoice.subtotal },
        { label: 'Tax (13%)', value: invoice.tax },
        { label: 'Total', value: invoice.total, emphasis: true },
    ]"
>
    <template #cell-amount="{ row, value }"><ComputedValue :value="value" /></template>
    <template #footer>Due on receipt.</template>
</LineItems>
```

| Prop | |
| --- | --- |
| `columns` | `{ key, label, align?, kind?, nowrap?, currency?, currencyKey?, sortable?, href?, hideBelow? }[]`. `kind` is `text` (the default), `money`, `number`, `percent` or `date`. money, number and percent are end-aligned; they and date use tabular figures and do not wrap. `align` (`start`, `end`, `center`) overrides. `currency` and `currencyKey` format a money column (below); `sortable` sorts by it (below). |
| `rows` | `Record<string, unknown>[]`, with any [section](#sections) as `{ section, rows }` among them. A value renders as given (format dates on the server, or fill the column's slot), except a numeric money or percent value, which is formatted (below). A `null` or missing value shows an em dash, read as "none"; an empty string stays empty. |
| `caption` | The table's `<caption>`, which also names its scroll region. Required. |
| `captionHidden` | Keeps the caption for assistive technology only (`sr-only`), when a heading above already says it. |
| `rowHeader` | A column key whose cells are `<th scope="row">` (a statement's date, an invoice's item). |
| `totals` | `{ label, value, emphasis? }[]`, drawn in a `<tfoot>`: each value under the last end-aligned column (the amount or the balance), its label a `<th scope="row">` spanning the columns before it. `emphasis` sets the row in bold with a rule above the value. |
| `empty` | The text of the one row shown when `rows` is empty. Default "Nothing here." |
| `stack` | A phone layout: while its box is under 32rem, one block per line instead of the table (below). Off by default. |

Slots: `#cell-<key>="{ row, value, href }"` for any column (`href` is the cell's link, if any), `#empty` in place of the `empty` text, and `#footer`, a full-width row at the end of the `<tfoot>`. RowActions in a cell slot follows the column's `align` (centred under `center`), with no wrapper.

## Link the row's name: a column's `href`

As on DataTable, a column's `href` links each cell to its row: a real `<a>` (an Inertia Link) in that cell only, in the ink tone (the text's own colour with an underline, never `text-primary`, so standards' `ui.quiet-links` passes). `href` is the row key holding the URL, or a function of the row. A row with no URL, and an empty cell, keep their text.

```vue
<LineItems caption="Bookings" :columns="[{ key: 'room', label: 'Room', href: 'url' }, { key: 'guest', label: 'Guest', href: (row) => row.guestUrl }]" :rows="rows" />
```

From the server, `ReportTable`'s `->column('room', 'Room', href: 'url')` sends the column and keeps each row's `url`. A cell slot gets `href` and replaces the link, so it draws its own.

Browser checks: `browser/run.mjs` (`?line-items`, light and dark, 1280 and 390px): a row key and a function link their cells, a row with no URL and an empty cell stay text, the slot gets `href`, the ink tone, focus, and axe with contrast. `composer test:report-table` checks `column(href:)` and that rows keep the URL field.

## Semantics and the phone

It is a real `<table>`: `<caption>`, `<th scope="col">` headers, row headers with `rowHeader`, totals in `<tfoot>`. On a page narrower than the table it scrolls sideways inside its own box, a focusable region named by the caption so a keyboard can scroll it, and the page itself never scrolls sideways. Inside a `PageSection` whose `title` is the caption (a report page's usual shape), the section is already a region with that name, so the scroll box is a group instead: still focusable and named by the caption, but not a second landmark with the same name (axe `landmark-unique`). Give the section and the table different names to keep both landmarks. The first column is sticky, so a line stays identifiable while the amounts scroll into view; its cells paint their surface's colour (the `--avatar-ring` each kit surface sets: a card, a popover, a dialog; the page background elsewhere), so no wrapper class is needed. Only that first text column keeps a minimum width (rather than wrapping a word per line); other text columns, such as a short tax label, shrink to their content; give a short one `nowrap: true` to keep it on one line. Colours are the theme's tokens, so light and dark follow the app.

Browser checks: `browser/run.mjs` (`?line-items`), including a LineItems in a PageSection titled as its caption (one landmark with that name, and the scroll box reached and scrolled by keyboard at 390px).

### Stacked on a phone: `stack`

With `stack`, a LineItems whose own box is under 32rem (a container query, so a narrow aside on a wide screen stacks too) shows each line as a block instead of the table: the line's name first (the `rowHeader` column, else the first column), then every other column as its label and value (a pair whose value is `''` or `null` is left out, so an unpriced line shows no empty "Qty" and "Rate"; the table keeps every cell), the values end-aligned with tabular figures, then the totals as label and value pairs. Nothing scrolls sideways, so an invoice's amounts stay on screen at 390px. The region (a group in a PageSection titled as the caption) keeps the caption as its name; the cell and `total-value` slots render there too, and the lines keep the order of the last sort. Use it for a document a client reads on a phone (an invoice, a statement); leave it off for a wide report a reader compares across columns.

```vue
<LineItems caption="Invoice 1042 lines" :columns="columns" :rows="invoice.lines" :totals="totals" row-header="item" stack />
```

Browser checks: `browser/run.mjs` (`?line-items`; `&stack` at 1280 and 390px; `?line-items-cells` for empty pairs and RowActions alignment, light and dark).

## Sections

A row `{ section: 'Labour', rows: [...] }` is a heading over a group of lines, for an invoice's or estimate's labour and parts. Plain lines and sections mix in `rows`, in order:

```vue
<LineItems caption="Estimate 88 lines" :columns="columns" row-header="item" :totals="totals" :rows="[
    { item: 'Site visit', amount: '$0.00' },
    { section: 'Labour', rows: estimate.labour },
    { section: 'Parts', rows: estimate.parts },
]" />
```

Each group is its own `<tbody>`; a section's first row is a `<th scope="rowgroup">` spanning the table, so a screen reader announces it with each of its lines. The heading stays at the box's start while the lines scroll sideways. A sort orders the lines within each section; the sections keep their order. With `stack`, each group is a list and a section's heading names its list. Totals stay one block for the whole document.

## Drop a column on a phone: `hideBelow`

A column's `hideBelow` (`sm`, `md` or `lg`) hides it while the table's own box is under 24, 28 or 32rem. It is a container query, so a LineItems in a narrow aside drops it on a wide screen too. Give it to a column the reader can do without, such as Unit price, so the amount stays in view on a 390px phone without scrolling:

```vue
{ key: 'price', label: 'Unit price', kind: 'money', hideBelow: 'sm' }
```

It never hides the first column (the line's name) or the totals' column, and the totals stay under the amount at every width. Stacked, the column's label and value drop the same way.

Browser checks: `browser/run.mjs` (`?line-item-sections`, light and dark, 1280 and 390px): a plain line then two sections, each a `<tbody>` headed by a `rowgroup` header, sorting within sections, Unit price dropping at 390px and in a 22rem aside at 1280px with each total under Amount and Amount in view, the stacked lists named by their sections, no page overflow, and axe with contrast.

## Formatting totals

`totals` values show as given. To format them like the cells (e.g. money through `Amount`, in the viewer's locale), fill `#total-value="{ total, index }"`:

```vue
<LineItems :columns="columns" :rows="rows" :totals="totals">
    <template #cell-amount="{ value }"><Amount :value="String(value)" kind="money" currency="CAD" /></template>
    <template #total-value="{ total }"><Amount :value="String(total.value)" kind="money" currency="CAD" /></template>
</LineItems>
```

## Report tables

A report page's rows are computed (sums, counts, rates), not models. Declare them in the controller with `ReportTable` and pass the result as one prop:

```php
use Tey\Kit\Features\Core\Tables\ReportTable;

return Inertia::render('Reports/Rooms', [
    'report' => ReportTable::make()
        ->column('room', 'Room')
        ->column('nights', 'Nights', kind: 'number', sortable: true)
        ->column('revenue', 'Revenue', kind: 'money', currencyKey: 'currency', sortable: true)
        ->column('occupancy', 'Occupancy', kind: 'percent', sortable: true)
        ->rowHeader('room')
        ->caption('Revenue by room')
        ->empty('No stays in this period.')
        ->rows($rows)
        ->totals([['label' => 'Total', 'value' => '$2,225.00', 'emphasis' => true]]),
]);
```

```vue
<LineItems v-bind="report" />
```

It serialises to `{ columns, rows, totals, caption?, empty?, rowHeader? }`. Each row keeps only the declared columns and their `currencyKey` fields, so nothing else on a computed row reaches the page. A duplicate key, an unknown `kind` or `align`, a currency on a non-money column and a `rowHeader` that is not a column are refused with an `InvalidArgumentException`.

- **Money**: a numeric value (`1840.5`, `"1840.50"`, in major units) is formatted in the row's currency (the field `currencyKey` names), else the column's `currency`, else the kit's default (`kitNumber`), in the kit's locale, as Amount shows it. A string that is not a number (`"$240.00"`) renders as given, so an invoice formatted on the server is unchanged.
- **Percent**: a numeric value is percentage points (`81.25` shows `81.25%`), as InputNumber's percent is.
- **Empty cells**: `null` or missing shows `—`, hidden from assistive technology, with a visually hidden "none".
- **Sorting**: a `sortable` column's header is a button. The first press sorts ascending, the next descending; the `<th>` carries `aria-sort`. number, money and percent sort numerically, other kinds as text (numeric-aware); empty cells (`null`, missing, `""`) go last in either direction, and ties keep the server's order. It sorts the rows in the browser only, and the totals stay where they are. For a large or paginated set, use a [DataTable](data-table.md) and TableQuery.

Browser checks: `browser/run.mjs` (`?line-items`, the "LineItems as a report" tests).
