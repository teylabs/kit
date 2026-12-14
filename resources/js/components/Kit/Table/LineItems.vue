<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { ArrowDown, ArrowUp, ArrowUpDown } from '@lucide/vue';
import { computed, inject, ref, useId } from 'vue';
import { numberDefaults, numberFormat } from '@/components/Kit/Form/number';
import { isNumeric, numericParts } from '@/components/Kit/Text/text';

/*
 * A frozen document's table (docs/line-items.md): an invoice's lines, the same lines on a public share page, a statement with a running balance. Not an
 * index: no sorting, selection or pagination (DataTable does those). Real <table> semantics: a <caption> (visible, or sr-only with `captionHidden`),
 * <th scope=col> headers, and with `rowHeader` that column's cells are <th scope=row>. money and number columns are end-aligned with tabular figures; values
 * render as given (format them on the server, or fill `#cell-<key>="{ row, value }"`). Only the first text column (the one that names the row, sticky on a phone) keeps a minimum width; other text columns shrink to their content. `totals` sit in a <tfoot> (`#total-value="{ total, index }"` renders a value, e.g. through Amount, like the cells above it), each value under the last end-aligned
 * column. On a narrow page the table scrolls sideways inside its own box (a focusable region named by the caption), with the first column kept in view.
 * Inside a PageSection whose title is the caption, that box is a named group instead, so the page has one landmark with that name (axe landmark-unique).
 * Report tables (computed rows, ReportTable on the server): a numeric money cell is formatted in its row's currency (`currencyKey`, else the column's
 * `currency`, else the kit's default) and a numeric `percent` cell in percentage points, both in the kit's locale; any other value renders as given. A null
 * cell is an em dash read as "none". A `sortable` column's header is a button that sorts the rows here (aria-sort on its <th>): number, money and percent
 * numerically, empty cells last either way; the totals stay put. `#empty` replaces the `empty` line.
 * A column with `href` links its cell (the row's name) to that row, as DataTable's does: a real <a> (an Inertia Link) in the ink tone, in that cell only.
 * `href` names the row key holding the URL (what ReportTable's `column(href:)` sends) or is a function of the row; a row with no URL, or an empty cell,
 * keeps its text. The cell slot gets `href` too.
 * `stack` gives it a phone layout: while its own box is under 32rem the table gives way to one block per line, its naming cell first (the row header, else
 * the first column) and every other column as a label and value pair, numbers end-aligned, then the totals as pairs, so no money column scrolls out of view.
 * A line's pair whose value is '' or null is left out (an unpriced line shows no empty "Qty" and "Rate"); the table keeps every cell.
 * The rows keep their order (a sort made on a wider box included) and the cell and total slots render there too.
 * Sections: a row `{ section: 'Labour', rows: [...] }` is a heading over a group of lines (an invoice's labour and parts): its own <tbody> whose first row
 * is a <th scope="rowgroup"> spanning the table; stacked, a labelled list under the heading. A sort orders the lines within each section.
 * A column's `hideBelow` (sm, md, lg: the box under 24, 28 or 32rem, a container query) drops it on a narrow box, a unit price on a phone, so the amount
 * stays in view; never the first column or the totals' column. Each totals row keeps one empty cell per hideable column, so the values stay under theirs.
 * RowActions in a `#cell-<key>` slot sits where the column aligns (centred under `center`), not at the cell's end, with no wrapper.
 */
export type LineItemsColumn = {
    key: string;
    label: string;
    align?: 'start' | 'end' | 'center';
    kind?: 'text' | 'money' | 'number' | 'percent' | 'date';
    /** A short text column (a tax label) that should stay on one line. */
    nowrap?: boolean;
    /** A money column's ISO currency for every row (a row's `currencyKey` field wins; else the kit's default). */
    currency?: string | null;
    /** A money column's row field holding that row's ISO currency. */
    currencyKey?: string | null;
    /** The header sorts the rows in the browser. */
    sortable?: boolean | null;
    /** Links each row's cell: the row key holding its URL, or a function of the row. A row with no URL keeps its text. */
    href?: string | ((row: never) => string | null | undefined) | null;
    /** Hide the column while the table's own box is narrower than sm (24rem), md (28rem) or lg (32rem). Ignored on the first and the totals' column. */
    hideBelow?: 'sm' | 'md' | 'lg' | null;
};
/** A heading over the lines that follow it (an invoice's "Labour" and "Parts"), given in `rows` among plain lines. */
export type LineItemsSection = {
    section: string;
    rows: Record<string, unknown>[];
};
export type LineItemsTotal = {
    label: string;
    value: string | number;
    emphasis?: boolean;
};

const props = withDefaults(
    defineProps<{
        columns: LineItemsColumn[];
        rows: (Record<string, unknown> | LineItemsSection)[];
        caption: string;
        captionHidden?: boolean;
        rowHeader?: string;
        totals?: LineItemsTotal[];
        empty?: string;
        stack?: boolean;
    }>(),
    {
        captionHidden: false,
        stack: false,
        rowHeader: undefined,
        totals: () => [],
        empty: 'Nothing here.',
    },
);

const captionId = useId();
// Inside a PageSection titled as the caption, the section already is a landmark with that name: the scroll box stays focusable and named, as a group.
const sectionTitle = inject<() => string | undefined>(
    'kit.section-title',
    () => undefined,
);
const landmarkName = (name: string | undefined) =>
    (name ?? '').trim().replace(/\s+/g, ' ').toLowerCase();
const scrollRole = computed(() =>
    sectionTitle() &&
    landmarkName(sectionTitle()) === landmarkName(props.caption)
        ? 'group'
        : 'region',
);

const NUMERIC_KINDS = ['money', 'number', 'percent'];
const alignOf = (column: LineItemsColumn) =>
    column.align ??
    (NUMERIC_KINDS.includes(column.kind ?? '') ? 'end' : 'start');
const ALIGN = {
    start: 'text-start',
    end: 'text-end',
    center: 'text-center',
} as const;
// The same alignment for RowActions (a justify-end flex row) placed in the cell, as whole class strings.
const JUSTIFY = {
    start: '*:data-row-actions:justify-start',
    end: '*:data-row-actions:justify-end',
    center: '*:data-row-actions:justify-center',
} as const;
const cellClass = (column: LineItemsColumn, index: number) => [
    'border-b border-border px-3 py-2 align-top',
    ALIGN[alignOf(column)],
    JUSTIFY[alignOf(column)],
    NUMERIC_KINDS.includes(column.kind ?? '') || column.kind === 'date'
        ? 'tabular-nums whitespace-nowrap'
        : index === 0
          ? 'min-w-28'
          : column.nowrap
            ? 'whitespace-nowrap'
            : '',
    // The sticky first column is painted in its surface's colour: --avatar-ring is the colour each surface (a card, a popover, a dialog) sets for what sits on it.
    index === 0 ? 'sticky start-0 bg-(--avatar-ring,var(--background))' : '',
    hideOf(column, index),
];

// The totals' value column: the last end-aligned one (the amount), else the last column. The label spans the columns before it.
const totalsIndex = computed(() => {
    const ends = props.columns
        .map((column, index) => (alignOf(column) === 'end' ? index : -1))
        .filter((index) => index >= 0);
    return ends.length ? ends[ends.length - 1] : props.columns.length - 1;
});
// `hideBelow`, as whole class strings (Tailwind scans the source): the region is a container, so the box's width decides, not the window's.
const HIDE = {
    sm: '@max-sm:hidden',
    md: '@max-md:hidden',
    lg: '@max-lg:hidden',
} as const;
const hideOf = (column: LineItemsColumn, index: number) =>
    index > 0 && index !== totalsIndex.value && column.hideBelow
        ? (HIDE[column.hideBelow] ?? '')
        : '';
// A totals row spans the columns before the value with one label, and those after it with one empty cell; a hideable column gets its own empty cell instead
// (hidden with it), so the label and value keep their columns at every width.
const spanOf = (from: number, to: number) =>
    props.columns
        .slice(from, to)
        .filter((column, offset) => !hideOf(column, from + offset)).length;
const hideableBetween = (from: number, to: number) =>
    props.columns
        .map((column, index) => ({ column, index }))
        .slice(from, to)
        .filter(({ column, index }) => hideOf(column, index));
// The stacked layout's title: the row header's column, else the first; the other columns are its label and value pairs.
const nameColumn = computed(
    () =>
        props.columns.find((column) => column.key === props.rowHeader) ??
        props.columns[0],
);
const pairColumns = computed(() =>
    props.columns.filter((column) => column !== nameColumn.value),
);
// A line's pairs: an empty value ('' or null) has nothing to label.
const pairsOf = (row: Record<string, unknown>) =>
    pairColumns.value.filter(
        (column) => row[column.key] !== '' && row[column.key] !== null,
    );
const display = (value: unknown) =>
    value === null || value === undefined ? '' : String(value);
const isNone = (value: unknown) => value === null || value === undefined;
const cellHref = (column: LineItemsColumn, row: Record<string, unknown>) => {
    const href =
        typeof column.href === 'function'
            ? (
                  column.href as (
                      row: Record<string, unknown>,
                  ) => string | null | undefined
              )(row)
            : column.href
              ? row[column.href]
              : null;
    return typeof href === 'string' && href !== '' ? href : undefined;
};

// Money and percent in the kit's locale and currency (kitNumber, then the browser, then en-CA), as Amount shows them; money in major units ("1840.50").
const page = usePage();
const defaults = computed(() =>
    numberDefaults(
        page.props?.kitNumber as
            { locale?: string; currency?: string } | undefined,
        typeof navigator === 'undefined' ? null : navigator.language,
    ),
);
const currencyOf = (column: LineItemsColumn, row: Record<string, unknown>) => {
    const own = column.currencyKey ? row[column.currencyKey] : null;
    return (
        (typeof own === 'string' && own ? own : null) ??
        column.currency ??
        defaults.value.currency
    );
};
function formatted(column: LineItemsColumn, row: Record<string, unknown>) {
    const value = row[column.key];
    if (
        (column.kind !== 'money' && column.kind !== 'percent') ||
        !isNumeric(value)
    )
        return display(value);
    const locale = defaults.value.locale;
    try {
        const codec = numberFormat({
            kind: column.kind,
            locale,
            currency:
                column.kind === 'money'
                    ? (currencyOf(column, row) ?? undefined)
                    : undefined,
        });
        const parts = numericParts(value, {
            locale,
            decimals: column.kind === 'money' ? codec.scale : undefined,
        });
        if (!parts) return display(value);
        const { prefix, suffix } = codec.affix;
        return `${parts.negative ? parts.minus : ''}${prefix}${parts.text}${suffix}`;
    } catch {
        // An unknown currency code: the value as given rather than nothing.
        return display(value);
    }
}

// Sorting in the browser, by one sortable column. Empty cells (null, undefined, '') go last in either direction; ties keep the server's order.
const sortKey = ref<string | null>(null);
const descending = ref(false);
const sortOf = (column: LineItemsColumn) =>
    sortKey.value === column.key
        ? descending.value
            ? 'descending'
            : 'ascending'
        : undefined;
function sortBy(column: LineItemsColumn) {
    descending.value = sortKey.value === column.key ? !descending.value : false;
    sortKey.value = column.key;
}
const sortValue = (column: LineItemsColumn, value: unknown) => {
    if (value === null || value === undefined || value === '') return null;
    if (!NUMERIC_KINDS.includes(column.kind ?? '')) return String(value);
    const number = isNumeric(value)
        ? Number(value)
        : Number(String(value).replace(/[^\d.-]/g, ''));
    return Number.isFinite(number) ? number : null;
};
type Line = Record<string, unknown>;
const isSection = (row: Line | LineItemsSection): row is LineItemsSection =>
    typeof row.section === 'string' && Array.isArray(row.rows);
function sorted(lines: Line[]): Line[] {
    const column = props.columns.find(
        (item) => item.key === sortKey.value && item.sortable,
    );
    if (!column) return lines;
    const direction = descending.value ? -1 : 1;
    return lines
        .map((row, index) => ({
            row,
            index,
            key: sortValue(column, row[column.key]),
        }))
        .sort((a, b) => {
            if (a.key === null || b.key === null)
                return a.key === b.key
                    ? a.index - b.index
                    : a.key === null
                      ? 1
                      : -1;
            const order =
                typeof a.key === 'number' && typeof b.key === 'number'
                    ? a.key - b.key
                    : String(a.key).localeCompare(String(b.key), undefined, {
                          numeric: true,
                      });
            return order * direction || a.index - b.index;
        })
        .map((item) => item.row);
}
// The lines in groups: each section with its lines, and the plain lines before or between sections as a group with no heading. A sort orders each group.
const shownGroups = computed(() => {
    const groups: { section: string | null; rows: Line[] }[] = [];
    for (const row of props.rows) {
        if (isSection(row))
            groups.push({ section: row.section, rows: [...row.rows] });
        else if (groups.length && groups[groups.length - 1].section === null)
            groups[groups.length - 1].rows.push(row);
        else groups.push({ section: null, rows: [row] });
    }
    return groups.map((group) => ({ ...group, rows: sorted(group.rows) }));
});
</script>
<template>
    <!-- relative: an empty cell's sr-only "none" (absolutely positioned) stays inside the scroll box, never widening the page. -->
    <div
        :role="scrollRole"
        :aria-labelledby="captionId"
        tabindex="0"
        :class="[
            // A container, so `stack` and a column's `hideBelow` follow the table's own box (an aside on a wide screen too).
            'focus-visible:outline-ring @container relative w-0 min-w-full overflow-x-auto rounded-sm text-sm focus-visible:outline-2 focus-visible:outline-offset-2',
        ]"
        data-slot="line-items"
        :data-stack="stack || undefined"
    >
        <table :class="['w-full border-collapse', stack && '@max-lg:hidden']">
            <caption
                :id="captionId"
                :class="
                    captionHidden
                        ? 'sr-only'
                        : 'text-foreground px-3 pb-2 text-start font-medium'
                "
            >
                {{
                    caption
                }}
            </caption>
            <thead>
                <tr>
                    <th
                        v-for="(column, index) in columns"
                        :key="column.key"
                        scope="col"
                        :class="[
                            cellClass(column, index),
                            'text-muted-foreground font-medium whitespace-nowrap',
                        ]"
                        :data-column="column.key"
                        :aria-sort="
                            column.sortable ? sortOf(column) : undefined
                        "
                    >
                        <button
                            v-if="column.sortable"
                            type="button"
                            class="hover:text-foreground focus-visible:outline-ring inline-flex items-center gap-1 rounded-sm font-medium focus-visible:outline-2 focus-visible:outline-offset-2"
                            data-line-items-sort
                            @click="sortBy(column)"
                        >
                            {{ column.label
                            }}<component
                                :is="
                                    sortOf(column) === 'ascending'
                                        ? ArrowUp
                                        : sortOf(column) === 'descending'
                                          ? ArrowDown
                                          : ArrowUpDown
                                "
                                class="size-3.5 shrink-0"
                                :class="sortOf(column) ? '' : 'opacity-50'"
                                aria-hidden="true"
                            />
                        </button>
                        <template v-else>{{ column.label }}</template>
                    </th>
                </tr>
            </thead>
            <tbody v-if="!rows.length">
                <tr>
                    <td
                        :colspan="columns.length"
                        class="text-muted-foreground px-3 py-6 text-center"
                        data-line-items-empty
                    >
                        <slot name="empty">{{ empty }}</slot>
                    </td>
                </tr>
            </tbody>
            <!-- One <tbody> per group: a section's heading is a <th scope="rowgroup"> over its lines; plain lines have none. -->
            <tbody
                v-for="(group, groupIndex) in shownGroups"
                :key="groupIndex"
                :data-line-items-group="group.section ?? undefined"
            >
                <tr v-if="group.section !== null" data-line-items-section>
                    <th
                        scope="rowgroup"
                        :colspan="columns.length"
                        class="border-border bg-muted/60 text-foreground border-b px-3 py-1.5 text-start font-semibold"
                    >
                        <!-- Sticky inside the full-width cell, so the heading stays in view while the lines scroll sideways. -->
                        <span class="sticky start-3">{{ group.section }}</span>
                    </th>
                </tr>
                <tr v-for="(row, rowIndex) in group.rows" :key="rowIndex">
                    <component
                        :is="column.key === rowHeader ? 'th' : 'td'"
                        v-for="(column, index) in columns"
                        :key="column.key"
                        :scope="column.key === rowHeader ? 'row' : undefined"
                        :class="[
                            cellClass(column, index),
                            'text-foreground font-normal',
                        ]"
                        :data-column="column.key"
                    >
                        <slot
                            :name="`cell-${column.key}`"
                            :row="row"
                            :value="row[column.key]"
                            :href="cellHref(column, row)"
                            ><template v-if="isNone(row[column.key])"
                                ><span aria-hidden="true" data-line-items-none
                                    >—</span
                                ><span class="sr-only">none</span></template
                            ><Link
                                v-else-if="cellHref(column, row)"
                                :href="cellHref(column, row)!"
                                class="text-foreground decoration-foreground/40 hover:decoration-foreground focus-visible:outline-ring rounded-sm font-medium underline underline-offset-4 focus-visible:outline-2 focus-visible:outline-offset-2"
                                data-row-link
                                >{{ formatted(column, row) }}</Link
                            ><template v-else>{{
                                formatted(column, row)
                            }}</template></slot
                        >
                    </component>
                </tr>
            </tbody>
            <tfoot v-if="totals.length || $slots.footer">
                <tr
                    v-for="(total, index) in totals"
                    :key="total.label"
                    :data-total="total.label"
                    :class="
                        total.emphasis
                            ? 'text-foreground font-semibold'
                            : 'text-muted-foreground font-normal'
                    "
                >
                    <td
                        v-for="{ column, index: at } in hideableBetween(
                            0,
                            totalsIndex,
                        )"
                        :key="column.key"
                        :class="hideOf(column, at)"
                    />
                    <th
                        scope="row"
                        :colspan="Math.max(spanOf(0, totalsIndex), 1)"
                        class="px-3 py-1.5 text-end"
                        :class="
                            total.emphasis ? 'font-semibold' : 'font-normal'
                        "
                    >
                        {{ total.label }}
                    </th>
                    <td
                        class="px-3 py-1.5 text-end whitespace-nowrap tabular-nums"
                        :class="total.emphasis ? 'border-border border-t' : ''"
                        data-total-value
                    >
                        <slot
                            name="total-value"
                            :total="total"
                            :index="index"
                            >{{ display(total.value) }}</slot
                        >
                    </td>
                    <td
                        v-if="spanOf(totalsIndex + 1, columns.length)"
                        :colspan="spanOf(totalsIndex + 1, columns.length)"
                    />
                    <td
                        v-for="{ column, index: at } in hideableBetween(
                            totalsIndex + 1,
                            columns.length,
                        )"
                        :key="column.key"
                        :class="hideOf(column, at)"
                    />
                </tr>
                <tr v-if="$slots.footer">
                    <td :colspan="columns.length" class="px-3 py-2">
                        <slot name="footer" />
                    </td>
                </tr>
            </tfoot>
        </table>
        <!-- The stacked layout (`stack`, a box under 32rem): the caption above is the region's name, so this copy of it is hidden from screen readers. -->
        <div v-if="stack" class="hidden @max-lg:block" data-line-items-stacked>
            <p
                v-if="!captionHidden"
                aria-hidden="true"
                class="text-foreground px-3 pb-2 font-medium"
            >
                {{ caption }}
            </p>
            <p
                v-if="!rows.length"
                class="text-muted-foreground border-border border-y px-3 py-6 text-center"
            >
                <slot name="empty">{{ empty }}</slot>
            </p>
            <!-- Each group a list; a section's heading names its list. -->
            <div v-else class="divide-border border-border divide-y border-y">
                <div
                    v-for="(group, groupIndex) in shownGroups"
                    :key="groupIndex"
                    :data-line-items-group="group.section ?? undefined"
                >
                    <p
                        v-if="group.section !== null"
                        :id="`${captionId}-section-${groupIndex}`"
                        class="border-border bg-muted/60 text-foreground border-b px-3 py-1.5 font-semibold"
                        data-line-items-section
                    >
                        {{ group.section }}
                    </p>
                    <ul
                        class="divide-border divide-y"
                        :aria-labelledby="
                            group.section !== null
                                ? `${captionId}-section-${groupIndex}`
                                : undefined
                        "
                    >
                        <li
                            v-for="(row, rowIndex) in group.rows"
                            :key="rowIndex"
                            class="grid gap-1 px-3 py-2"
                            data-line-items-line
                        >
                            <p
                                class="text-foreground font-medium break-words"
                                data-line-items-name
                            >
                                <slot
                                    :name="`cell-${nameColumn.key}`"
                                    :row="row"
                                    :value="row[nameColumn.key]"
                                    :href="cellHref(nameColumn, row)"
                                    ><template
                                        v-if="isNone(row[nameColumn.key])"
                                        ><span aria-hidden="true">—</span
                                        ><span class="sr-only"
                                            >none</span
                                        ></template
                                    ><Link
                                        v-else-if="cellHref(nameColumn, row)"
                                        :href="cellHref(nameColumn, row)!"
                                        class="text-foreground decoration-foreground/40 hover:decoration-foreground focus-visible:outline-ring rounded-sm font-medium underline underline-offset-4 focus-visible:outline-2 focus-visible:outline-offset-2"
                                        data-row-link
                                        >{{ formatted(nameColumn, row) }}</Link
                                    ><template v-else>{{
                                        formatted(nameColumn, row)
                                    }}</template></slot
                                >
                            </p>
                            <dl
                                class="grid grid-cols-[auto_minmax(0,1fr)] gap-x-3 gap-y-0.5"
                            >
                                <template
                                    v-for="column in pairsOf(row)"
                                    :key="column.key"
                                >
                                    <dt
                                        :class="[
                                            'text-muted-foreground',
                                            hideOf(
                                                column,
                                                columns.indexOf(column),
                                            ),
                                        ]"
                                    >
                                        {{ column.label }}
                                    </dt>
                                    <dd
                                        :class="[
                                            'text-foreground min-w-0 text-end break-words',
                                            (NUMERIC_KINDS.includes(
                                                column.kind ?? '',
                                            ) ||
                                                column.kind === 'date') &&
                                                'tabular-nums',
                                            hideOf(
                                                column,
                                                columns.indexOf(column),
                                            ),
                                        ]"
                                        :data-stacked-column="column.key"
                                    >
                                        <slot
                                            :name="`cell-${column.key}`"
                                            :row="row"
                                            :value="row[column.key]"
                                            :href="cellHref(column, row)"
                                            ><template
                                                v-if="isNone(row[column.key])"
                                                ><span aria-hidden="true"
                                                    >—</span
                                                ><span class="sr-only"
                                                    >none</span
                                                ></template
                                            ><Link
                                                v-else-if="
                                                    cellHref(column, row)
                                                "
                                                :href="cellHref(column, row)!"
                                                class="text-foreground decoration-foreground/40 hover:decoration-foreground focus-visible:outline-ring rounded-sm font-medium underline underline-offset-4 focus-visible:outline-2 focus-visible:outline-offset-2"
                                                data-row-link
                                                >{{
                                                    formatted(column, row)
                                                }}</Link
                                            ><template v-else>{{
                                                formatted(column, row)
                                            }}</template></slot
                                        >
                                    </dd>
                                </template>
                            </dl>
                        </li>
                    </ul>
                </div>
            </div>
            <dl
                v-if="totals.length"
                class="grid grid-cols-[minmax(0,1fr)_auto] gap-x-3 gap-y-0.5 px-3 py-2"
                data-line-items-totals
            >
                <template v-for="(total, index) in totals" :key="total.label">
                    <dt
                        :class="[
                            'text-end',
                            total.emphasis
                                ? 'text-foreground font-semibold'
                                : 'text-muted-foreground',
                        ]"
                    >
                        {{ total.label }}
                    </dt>
                    <dd
                        :class="[
                            'text-end whitespace-nowrap tabular-nums',
                            total.emphasis
                                ? 'text-foreground font-semibold'
                                : 'text-muted-foreground',
                        ]"
                        :data-stacked-total="total.label"
                    >
                        <slot
                            name="total-value"
                            :total="total"
                            :index="index"
                            >{{ display(total.value) }}</slot
                        >
                    </dd>
                </template>
            </dl>
            <div v-if="$slots.footer" class="px-3 py-2">
                <slot name="footer" />
            </div>
        </div>
    </div>
</template>
