<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import {
    type ColumnDef,
    columnVisibilityFeature,
    tableFeatures,
    useTable,
} from '@tanstack/vue-table';
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import {
    DropdownMenu,
    DropdownMenuCheckboxItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import DropdownMenuContent from '@/components/Kit/Menu/MenuContent.vue';
import type { ActionDescriptor } from '@/components/Kit/Action/actionPlacement';
import DateTime from '@/components/Kit/Data/DateTime.vue';
import type { DateTimeFormat } from '@/components/Kit/Data/dateTime';
import Button from '@/components/Kit/Form/Button.vue';
import EmptyState from '@/components/Kit/Feedback/EmptyState.vue';
import {
    groundCard,
    tintedGround,
    useGroundSurface,
    useInCard,
} from '@/components/Kit/Surface/surface';
import BulkBar from './BulkBar.vue';
import FilterPopover from './FilterPopover.vue';
import IndexToolbar from './IndexToolbar.vue';
import RowActions from './RowActions.vue';
import { rowName, type RowLabel } from './rowLabel';
import { filterKind, type FilterDescriptor } from './filters';
import type { LocalTablePatch } from './localTable';
import type { RowActionVariant } from './rowActionLayout';
import {
    emptySelection,
    isSelected,
    pageState,
    toggle as toggleRow,
    togglePage,
    type Selection,
} from './selection';

/*
 * A server-driven index table. The server owns the query (search, filters, sort, pages and tabs, in the URL) and decides each row's actions; TanStack Table runs
 * headless for the columns, their visibility and the rows, and everything is Tailwind utilities on the markup. Every state change is an Inertia visit that keeps
 * the old rows, dimmed (`aria-busy`), until the new ones arrive; back, forward and reload restore the view from the URL. Below `sm` each row is a stacked card.
 * A column with `date` (a DateTime format) shows its value, a calendar date or an RFC 3339 instant, through DateTime: the viewer's zone, the full value in `title`.
 * The toolbar is IndexToolbar (search and the server's filter `choices`). With `bulkActions` the rows are selectable: a checkbox column, a page checkbox, and BulkBar
 * at the viewport's foot while anything is selected (the selection survives pages, sorts and filters until cleared or acted on).
 * A column with `href` links each row's cell (the row's name) to that row: a real <a> (an Inertia Link) in that cell only, never a clickable row, since rows
 * already carry selection and RowActions. `href` names the row key holding the URL (what a server's TableColumn sends) or is a function of the row.
 * Slots: `cell-<key>` ({ row, value, href }), `row-actions` ({ row }), `toolbar`, `toolbar-end`, `empty-first-use`, `empty-no-results`. `empty` words the first-use state
 * (a ListEmptyData's `title`, `description` and `action`, and an `icon` name) without a slot; the `empty-first-use` slot still wins. `intercept` names row and bulk actions the page performs
 * itself (it listens to `act` and `bulk`), such as one that opens a dialog. Nothing here checks a permission: an action that is not in the row or the table is not shown.
 * On a tinted page ground (README, "Tinted page grounds") the whole table, its tabs, toolbar, filters, rows and pages, is one card, unless it already sits on
 * one. Its rows and empty states are then flat, and flat too in a card it sits in there (a PageSection's), so no card is nested. On a white ground nothing
 * changes: the rows sit on their own card.
 * A table built in the browser (`useLocalTable`, localTable.ts) carries `apply`: its search, filters, sort and pages call it with what changed instead of
 * visiting, its page links are buttons, and the phone's Filters popover (which visits) is left out, so the toolbar's selects show at every width.
 */
type Action = {
    key: string | null;
    label: string;
    url: string;
    method: string;
    destructive: boolean;
    confirm: {
        title?: string | null;
        description: string;
        label: string;
    } | null;
};
type Row = Record<string, any> & { id: string | number; actions?: Action[] };
type Column = {
    key: string;
    label: string;
    sortable: boolean;
    hideable: boolean;
    hiddenByDefault: boolean;
    align: string | null;
    srOnlyLabel: boolean;
    sortBy: string | null;
    date?: DateTimeFormat | null;
    // The URL the cell links to (the row's name, as a real <a>): the row key holding it (what a server column sends), or a function of the row. An
    // empty URL leaves that row's cell as text.
    // Any row type's function (a typed useLocalTable's), so `never`: DataTable calls it only with rows of the same table.
    href?: string | ((row: never) => string | null | undefined) | null;
};
type Table = {
    rows: Row[];
    columns: Column[];
    sort: { column: string; direction: string } | null;
    search: string | null;
    filters: Record<string, string>;
    tabs: {
        key: string;
        label: string;
        url: string;
        count: number;
        current: boolean;
    }[];
    pagination: {
        page: number;
        perPage: number;
        total: number;
        from: number | null;
        to: number | null;
        lastPage: number;
    };
    emptyState: 'first-use' | 'no-results' | null;
    // The server's filter declarations (TableFilter); FilterPopover reads the same list. The toolbar shows the single-value ones.
    choices?: FilterDescriptor[];
    bulkActions?: ActionDescriptor[];
    rowActions?: {
        variant?: RowActionVariant | null;
        primary?: string | null;
        trigger?: 'horizontal' | 'vertical' | null;
    } | null;
    noun?: string | null;
    apply?: (patch: LocalTablePatch) => void;
};
// `rowActions` picks the row actions' layout (`{ variant: 'split' | 'overflow' | 'menu', primary: '<action key>', trigger: 'horizontal' | 'vertical' }`, RowActions); it wins over the server's `table.rowActions`, and without either
// each row takes RowActions' default. The server's `table.noun` (TableQuery::noun()) names the record in an untitled confirmation ("Remove this member?"). `rowLabel` names each row for its controls ("Actions for Ana Lopez", "Select Ana Lopez"): a column key or a function of the row; without it, the row's number.
const props = withDefaults(
    defineProps<{
        table: Table;
        itemKey?: string;
        stickyHeader?: boolean;
        searchLabel?: string;
        intercept?: string[];
        toolbar?: boolean;
        rowLabel?: RowLabel<Row>;
        rowActions?: {
            variant?: RowActionVariant | null;
            primary?: string | null;
            trigger?: 'horizontal' | 'vertical' | null;
        } | null;
        rowSubject?:
            | boolean
            | ((
                  row: Row,
              ) =>
                  | import('@/components/Kit/Menu/menuSubject').MenuSubject
                  | null)
            | null;
        empty?: {
            title: string;
            description?: string | null;
            action?: ActionDescriptor | null;
            icon?: string | null;
        } | null;
    }>(),
    {
        itemKey: 'id',
        stickyHeader: true,
        searchLabel: 'Search',
        intercept: () => [],
        toolbar: true,
        rowLabel: null,
        rowActions: null,
        rowSubject: null,
        empty: null,
    },
);
// `rowSubject` heads each row's action menu with the row (README, "Menu subject"): `true` uses its name (`rowLabel`), a function returns a title and caption.
const subjectFor = (row: Row) =>
    typeof props.rowSubject === 'function'
        ? props.rowSubject(row)
        : props.rowSubject
          ? true
          : null;
const rowActionVariant = computed(
    () => props.rowActions?.variant ?? props.table.rowActions?.variant ?? null,
);
// The row's declared primary action key (`rowActions.primary`) and the menu trigger (`rowActions.trigger`, ⋯ or ⋮); the page's wins over the server's.
const rowPrimary = computed(
    () => props.rowActions?.primary ?? props.table.rowActions?.primary ?? null,
);
const rowTrigger = computed(
    () => props.rowActions?.trigger ?? props.table.rowActions?.trigger ?? null,
);
const emit = defineEmits<{
    act: [row: Row, action: Action];
    bulk: [action: ActionDescriptor, ids: (string | number)[]];
}>();

// ---- visits: the URL is the state ------------------------------------------------------------------------------------------------------------------
const busy = ref(false);
const onCard = tintedGround() && useInCard().value;
const surface = useGroundSurface();
const stops = [
    router.on('start', () => (busy.value = true)),
    router.on('finish', () => (busy.value = false)),
];
onBeforeUnmount(() => stops.forEach((stop) => stop()));
// `wide`: the table is wider than its column, so the box scrolls sideways (sm and up) rather than clipping columns away.
const scroller = ref<HTMLElement | null>(null);
const wide = ref(false);
// Watched rather than read on mount: the box comes and goes with the empty states.
watch(scroller, (box, _, onCleanup) => {
    if (!box || typeof ResizeObserver === 'undefined') return;
    const table = box.firstElementChild as HTMLElement;
    const measure = () =>
        (wide.value = table.scrollWidth > box.clientWidth + 1);
    // Measured in the next frame, never inside the observer's callback: `wide` changes the box it observes, and a resize in the same frame is a
    // "ResizeObserver loop" error.
    let frame = 0;
    const later = () => {
        if (!frame)
            frame = requestAnimationFrame(() => {
                frame = 0;
                measure();
            });
    };
    const observer = new ResizeObserver(later);
    observer.observe(box);
    observer.observe(table);
    measure();
    onCleanup(() => {
        observer.disconnect();
        if (frame) cancelAnimationFrame(frame);
    });
});
const current = () => new URLSearchParams(window.location.search);
const tabKey = computed(
    () => props.table.tabs.find((tab) => tab.current)?.key ?? null,
);
const local = computed(() => Boolean(props.table.apply));
function visit(patch: LocalTablePatch, replace = false) {
    if (props.table.apply) return props.table.apply(patch);
    const query: Record<string, unknown> = {};
    const filter: Record<string, string> = { ...props.table.filters };
    if (patch.search !== undefined)
        patch.search ? (filter.search = patch.search) : delete filter.search;
    for (const [name, value] of Object.entries(patch.filters ?? {}))
        value ? (filter[name] = value) : delete filter[name];
    if (Object.keys(filter).length) query.filter = filter;
    const sort = patch.sort !== undefined ? patch.sort : current().get('sort');
    if (sort) query.sort = sort;
    if (tabKey.value && tabKey.value !== props.table.tabs[0]?.key)
        query.tab = tabKey.value;
    if (current().get('per_page')) query.per_page = current().get('per_page');
    if (patch.page && patch.page > 1) query.page = patch.page;
    router.get(window.location.pathname, query as never, {
        preserveState: true,
        preserveScroll: true,
        replace,
    });
}
const clear = () =>
    visit({
        search: null,
        filters: Object.fromEntries(
            Object.keys(props.table.filters).map((name) => [name, null]),
        ),
    });
const ariaSort = (column: Column) =>
    !column.sortable || props.table.sort?.column !== column.key
        ? 'none'
        : props.table.sort.direction === 'desc'
          ? 'descending'
          : 'ascending';
function sortBy(column: Column) {
    const active = props.table.sort?.column === column.key;
    // The `?sort=` value is the column's own `sortBy` (what the server allows), not necessarily its key.
    const param = column.sortBy ?? column.key;
    visit({
        sort: !active
            ? param
            : props.table.sort?.direction === 'asc'
              ? `-${param}`
              : null,
    });
}

// ---- selection: only with bulk actions ---------------------------------------------------------------------------------------------------------------
const selectable = computed(() => (props.table.bulkActions?.length ?? 0) > 0);
const selection = ref<Selection>(emptySelection());
const pageIds = computed(() =>
    props.table.rows.map((row) => row[props.itemKey] as string | number),
);
const page = computed(() => pageState(selection.value, pageIds.value));
// Each select box is 16px inside a 24×24 label (WCAG 2.2 target size); the -4px margin keeps the cell's layout as it was.
const selectTarget = '-m-1 inline-flex size-6 items-center justify-center';

// ---- columns: TanStack, headless ----------------------------------------------------------------------------------------------------------------------
const storageKey = computed(
    () => `kit.table.${window.location.pathname}.${tabKey.value ?? ''}`,
);
const shown = ref<Record<string, boolean>>({});
watch(
    storageKey,
    () => {
        const defaults = Object.fromEntries(
            props.table.columns
                .filter((column) => column.hideable && column.hiddenByDefault)
                .map((column) => [column.key, false]),
        );
        try {
            shown.value = {
                ...defaults,
                ...JSON.parse(localStorage.getItem(storageKey.value) ?? '{}'),
            };
        } catch {
            shown.value = defaults;
        }
    },
    { immediate: true },
);
function toggle(column: Column, visible: boolean) {
    shown.value = { ...shown.value, [column.key]: visible };
    try {
        localStorage.setItem(storageKey.value, JSON.stringify(shown.value));
    } catch {
        // a per-viewer convenience: without storage the server's defaults apply
    }
}
// TanStack 9 gives a table only the features it registers: column visibility, for hideable columns. Search, sort,
// filters and pages come already applied, from the server or useLocalTable, so the core row model shows rows as given.
const features = tableFeatures({ columnVisibilityFeature });
const definitions = computed<ColumnDef<typeof features, Row>[]>(() =>
    props.table.columns.map((column) => ({
        id: column.key,
        accessorFn: (row) => row[column.key],
        header: column.label,
        meta: column,
    })),
);
const visibility = computed(() =>
    Object.fromEntries(
        props.table.columns.map((column) => [
            column.key,
            column.hideable ? shown.value[column.key] !== false : true,
        ]),
    ),
);
const tanstack = useTable({
    features,
    get data() {
        return props.table.rows;
    },
    get columns() {
        return definitions.value;
    },
    state: {
        get columnVisibility() {
            return visibility.value;
        },
    },
    getRowId: (row: Row) => String(row[props.itemKey]),
});
const meta = (column: unknown) =>
    (column as { columnDef: { meta: Column } }).columnDef.meta;
const singleChoices = computed(() =>
    (props.table.choices ?? []).filter(
        (choice) => filterKind(choice) === 'select',
    ),
);
const hideable = computed(() =>
    props.table.columns.filter((column) => column.hideable),
);
const align = (column: Column) =>
    column.align === 'end' ? 'text-right' : 'text-left';
const text = (value: unknown) =>
    value === null || value === undefined ? '' : String(value);
const cellHref = (column: Column, row: Row) => {
    const href =
        typeof column.href === 'function'
            ? (column.href as (row: Row) => string | null | undefined)(row)
            : column.href
              ? row[column.href]
              : null;
    return typeof href === 'string' && href !== '' ? href : undefined;
};
const pages = computed(() => {
    const { page, lastPage } = props.table.pagination;
    return Array.from({ length: lastPage }, (_, index) => index + 1).filter(
        (number) =>
            number === 1 || number === lastPage || Math.abs(number - page) <= 1,
    );
});
const pageUrl = (page: number) => {
    const query = new URLSearchParams(window.location.search);
    page > 1 ? query.set('page', String(page)) : query.delete('page');
    return `${window.location.pathname}${query.size ? `?${query}` : ''}`;
};
// A page link: an Inertia Link to the page's URL, or for a local table a button that asks for the page.
const pageLink = (page: number) =>
    local.value
        ? { type: 'button', onClick: () => visit({ page }) }
        : {
              href: pageUrl(page),
              preserveScroll: true,
              preserveState: true,
          };
const showToolbar = computed(
    () => props.toolbar && props.table.emptyState !== 'first-use',
);
</script>
<template>
    <section
        :class="['grid gap-4', surface && `${groundCard} p-4`]"
        data-data-table
        :data-ground-surface="surface || undefined"
    >
        <nav
            v-if="table.tabs.length"
            aria-label="Views"
            class="border-border flex gap-1 border-b"
            data-table-tabs
        >
            <Link
                v-for="tab in table.tabs"
                :key="tab.key"
                :href="tab.url"
                :aria-current="tab.current ? 'page' : undefined"
                preserve-scroll
                class="-mb-px inline-flex items-center gap-2 border-b-2 px-3 py-2 text-sm font-medium"
                :class="
                    tab.current
                        ? 'border-primary text-foreground'
                        : 'text-muted-foreground hover:text-foreground border-transparent'
                "
                :data-tab="tab.key"
            >
                {{ tab.label
                }}<span
                    class="bg-muted text-muted-foreground rounded-full px-2 py-0.5 text-xs"
                    data-tab-count
                    >{{ tab.count }}</span
                >
            </Link>
        </nav>
        <div v-if="showToolbar" class="flex flex-wrap items-center gap-2">
            <IndexToolbar
                :search="table.search"
                :filters="table.filters"
                :choices="singleChoices"
                :search-label="searchLabel"
                :phone-filters="singleChoices.length > 0 && !local"
                class="flex-1 max-sm:basis-full"
                @search="(value) => visit({ search: value }, true)"
                @filter="(name, value) => visit({ filters: { [name]: value } })"
            >
                <slot name="toolbar" />
                <template #end><slot name="toolbar-end" /></template>
            </IndexToolbar>
            <!-- On a phone the filter selects sit behind one Filters button (a count of those set), which writes the same `filter[key]` params. -->
            <div
                v-if="singleChoices.length && !local"
                class="sm:hidden"
                data-table-phone-filters
            >
                <FilterPopover :filters="singleChoices" scope="filter" />
            </div>
            <DropdownMenu v-if="hideable.length">
                <DropdownMenuTrigger as-child
                    ><Button variant="secondary" type="button" data-columns-menu
                        >Columns</Button
                    ></DropdownMenuTrigger
                >
                <DropdownMenuContent align="end">
                    <DropdownMenuCheckboxItem
                        v-for="column in hideable"
                        :key="column.key"
                        :model-value="shown[column.key] !== false"
                        @select.prevent
                        @update:model-value="toggle(column, Boolean($event))"
                        >{{ column.label }}</DropdownMenuCheckboxItem
                    >
                </DropdownMenuContent>
            </DropdownMenu>
        </div>
        <div
            v-if="table.emptyState === 'first-use'"
            :class="
                surface || onCard
                    ? 'grid justify-items-start gap-2 p-2'
                    : 'bg-card text-card-foreground ring-border grid justify-items-start gap-2 rounded-lg p-6 ring-1 [--avatar-ring:var(--card)]'
            "
            data-empty="first-use"
        >
            <slot name="empty-first-use"
                ><EmptyState
                    compact
                    align="start"
                    :icon="empty?.icon ?? 'list'"
                    :title="empty?.title ?? 'Nothing here yet'"
                    :body="empty?.description ?? null"
                    :actions="empty?.action ? [empty.action] : []"
                    class="p-0"
            /></slot>
        </div>
        <div
            v-else-if="table.emptyState === 'no-results'"
            :class="
                surface || onCard
                    ? 'grid justify-items-start gap-2 p-2'
                    : 'bg-card text-card-foreground ring-border grid justify-items-start gap-2 rounded-lg p-6 ring-1 [--avatar-ring:var(--card)]'
            "
            data-empty="no-results"
        >
            <slot name="empty-no-results"
                ><EmptyState
                    compact
                    align="start"
                    icon="search"
                    :title="
                        table.search
                            ? `No results for “${table.search}”`
                            : 'No results'
                    "
                    body="Try a different search or fewer filters."
                    class="p-0"
            /></slot>
            <Button
                variant="secondary"
                type="button"
                data-clear-search
                @click="clear"
                >Clear search</Button
            >
        </div>
        <div
            v-else
            :class="[
                // relative: the card and its scroll box clip what they hold, so the row actions' absolutely positioned sr-only text
                // (a disabled action's reason, the menu label) stays inside them instead of adding blank scroll past the page on a phone.
                // min-w-0: clip, unlike hidden, leaves a grid or flex item's automatic minimum width at its content, so a wide table would stretch the card.
                'relative min-w-0',
                // overflow-clip, not hidden: clip makes no scroll container, so the sticky header pins under the shell's bar as the page scrolls.
                surface
                    ? '-mx-4 -mb-4 overflow-clip border-t first:-mt-4 first:border-t-0'
                    : onCard
                      ? 'overflow-clip'
                      : 'bg-card text-card-foreground ring-border overflow-clip rounded-lg ring-1 [--avatar-ring:var(--card)]',
                busy && !local ? 'opacity-60' : '',
            ]"
            data-table-card
        >
            <!-- One page scroll: from sm up the box clips rather than scrolls, so the header sticks under the bar. Only a table wider than its
                 column (`wide`) scrolls sideways here, and then its header stays at the top of the table instead. Phones stack rows. -->
            <div
                ref="scroller"
                class="relative max-sm:overflow-x-auto"
                :class="wide ? 'sm:overflow-x-auto' : 'sm:overflow-clip'"
                :data-table-scroll="wide ? 'x' : null"
            >
                <table
                    class="w-full border-collapse text-sm max-sm:block"
                    :aria-busy="busy && !local"
                    data-table
                >
                    <thead
                        class="bg-muted/60 text-muted-foreground text-xs max-sm:sr-only"
                        :class="
                            stickyHeader
                                ? 'sticky top-[var(--kit-sticky-top,var(--shell-top,0px))] z-10'
                                : ''
                        "
                    >
                        <tr
                            v-for="group in tanstack.getHeaderGroups()"
                            :key="group.id"
                        >
                            <th
                                v-if="selectable"
                                scope="col"
                                class="w-10 px-4 py-2"
                                data-select-column
                            >
                                <label :class="selectTarget">
                                    <input
                                        type="checkbox"
                                        class="accent-primary size-4"
                                        aria-label="Select the rows on this page"
                                        :checked="page === 'all'"
                                        :indeterminate="page === 'some'"
                                        data-select-page
                                        @change="
                                            selection = togglePage(
                                                selection,
                                                pageIds,
                                            )
                                        "
                                    />
                                </label>
                            </th>
                            <th
                                v-for="header in group.headers"
                                :key="header.id"
                                scope="col"
                                :aria-sort="ariaSort(meta(header.column))"
                                class="px-4 py-2 font-medium whitespace-nowrap first:sticky first:left-0 first:bg-[color-mix(in_oklab,var(--color-muted)_60%,var(--color-card))]"
                                :class="align(meta(header.column))"
                                :data-column="header.id"
                            >
                                <span
                                    v-if="meta(header.column).srOnlyLabel"
                                    class="sr-only"
                                    >{{ meta(header.column).label }}</span
                                >
                                <Button
                                    v-else-if="meta(header.column).sortable"
                                    variant="secondary"
                                    type="button"
                                    class="-mx-2 h-7 border-0 bg-transparent px-2 text-xs shadow-none"
                                    :data-sort="header.id"
                                    @click="sortBy(meta(header.column))"
                                >
                                    {{ meta(header.column).label
                                    }}<span aria-hidden="true">{{
                                        ariaSort(meta(header.column)) ===
                                        'ascending'
                                            ? ' ↑'
                                            : ariaSort(meta(header.column)) ===
                                                'descending'
                                              ? ' ↓'
                                              : ''
                                    }}</span>
                                </Button>
                                <template v-else>{{
                                    meta(header.column).label
                                }}</template>
                            </th>
                        </tr>
                    </thead>
                    <tbody
                        class="max-sm:grid max-sm:grid-cols-[minmax(0,1fr)] max-sm:gap-3 max-sm:p-3"
                    >
                        <tr
                            v-for="row in tanstack.getRowModel().rows"
                            :key="row.id"
                            class="border-border border-b last:border-b-0 max-sm:grid max-sm:grid-cols-[minmax(0,1fr)] max-sm:gap-1 max-sm:rounded-lg max-sm:border max-sm:p-3 max-sm:last:border-b"
                            data-row
                            :data-selected="
                                selectable &&
                                isSelected(selection, row.original[itemKey])
                                    ? ''
                                    : undefined
                            "
                        >
                            <td
                                v-if="selectable"
                                class="w-10 px-4 py-3 align-middle max-sm:px-0 max-sm:py-1"
                                data-cell="select"
                            >
                                <label :class="selectTarget">
                                    <input
                                        type="checkbox"
                                        class="accent-primary size-4"
                                        :aria-label="`Select ${rowName(row.original, row.index, rowLabel)}`"
                                        :checked="
                                            isSelected(
                                                selection,
                                                row.original[itemKey],
                                            )
                                        "
                                        data-select-row
                                        @change="
                                            selection = toggleRow(
                                                selection,
                                                row.original[itemKey],
                                            )
                                        "
                                    />
                                </label>
                            </td>
                            <td
                                v-for="(cell, index) in row.getVisibleCells()"
                                :key="cell.id"
                                class="first:bg-card px-4 py-3 align-middle first:sticky first:left-0 max-sm:flex max-sm:min-w-0 max-sm:items-center max-sm:justify-between max-sm:gap-3 max-sm:px-0 max-sm:py-1 max-sm:first:static"
                                :class="align(meta(cell.column))"
                                :data-cell="cell.column.id"
                            >
                                <!-- The phone card's field label: shown for every visible column after the first (the card's title) unless the column hides its label (actions). -->
                                <span
                                    class="text-muted-foreground hidden text-xs"
                                    :class="
                                        index > 0 &&
                                        !meta(cell.column).srOnlyLabel
                                            ? 'max-sm:inline'
                                            : ''
                                    "
                                    data-cell-label
                                    >{{ meta(cell.column).label }}</span
                                >
                                <template v-if="meta(cell.column).srOnlyLabel">
                                    <slot name="row-actions" :row="row.original"
                                        ><RowActions
                                            :subject="subjectFor(row.original)"
                                            :actions="
                                                row.original.actions ?? []
                                            "
                                            :label="`Actions for ${rowName(row.original, row.index, rowLabel)}`"
                                            :record="
                                                rowName(
                                                    row.original,
                                                    row.index,
                                                    rowLabel,
                                                )
                                            "
                                            :variant="rowActionVariant"
                                            :primary-key="rowPrimary"
                                            :trigger="rowTrigger"
                                            :noun="table.noun ?? null"
                                            :intercept="intercept"
                                            @act="
                                                (action) =>
                                                    emit(
                                                        'act',
                                                        row.original,
                                                        action,
                                                    )
                                            "
                                    /></slot>
                                </template>
                                <slot
                                    v-else
                                    :name="`cell-${cell.column.id}`"
                                    :row="row.original"
                                    :value="cell.getValue()"
                                    :href="
                                        cellHref(
                                            meta(cell.column),
                                            row.original,
                                        )
                                    "
                                    ><Link
                                        v-if="
                                            cellHref(
                                                meta(cell.column),
                                                row.original,
                                            )
                                        "
                                        :href="
                                            cellHref(
                                                meta(cell.column),
                                                row.original,
                                            )!
                                        "
                                        class="text-foreground decoration-foreground/40 hover:decoration-foreground focus-visible:outline-ring min-w-0 rounded-sm font-medium underline underline-offset-4 focus-visible:outline-2 focus-visible:outline-offset-2"
                                        data-row-link
                                        ><DateTime
                                            v-if="
                                                meta(cell.column).date &&
                                                typeof cell.getValue() ===
                                                    'string' &&
                                                cell.getValue()
                                            "
                                            :value="cell.getValue() as string"
                                            :format="
                                                meta(cell.column)
                                                    .date as DateTimeFormat
                                            "
                                            class="whitespace-nowrap"
                                        /><template v-else>{{
                                            text(cell.getValue())
                                        }}</template></Link
                                    ><DateTime
                                        v-else-if="
                                            meta(cell.column).date &&
                                            typeof cell.getValue() ===
                                                'string' &&
                                            cell.getValue()
                                        "
                                        :value="cell.getValue() as string"
                                        :format="
                                            meta(cell.column)
                                                .date as DateTimeFormat
                                        "
                                        class="whitespace-nowrap"
                                    /><template v-else>{{
                                        text(cell.getValue())
                                    }}</template></slot
                                >
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <div
                v-if="table.pagination.total > 0"
                class="border-border text-muted-foreground flex flex-wrap items-center justify-between gap-2 border-t px-4 py-3 text-sm"
                data-table-pagination
            >
                <span
                    >{{ table.pagination.from }}–{{ table.pagination.to }} of
                    {{ table.pagination.total }}</span
                >
                <nav
                    v-if="table.pagination.lastPage > 1"
                    aria-label="Pages"
                    class="flex items-center gap-1"
                >
                    <component
                        :is="local ? 'button' : Link"
                        v-if="table.pagination.page > 1"
                        v-bind="pageLink(table.pagination.page - 1)"
                        class="hover:bg-muted rounded-md px-2 py-1"
                        rel="prev"
                        >Previous</component
                    >
                    <component
                        :is="local ? 'button' : Link"
                        v-for="number in pages"
                        :key="number"
                        v-bind="pageLink(number)"
                        class="hover:bg-muted hidden rounded-md px-2 py-1 sm:inline"
                        :class="
                            number === table.pagination.page
                                ? 'text-foreground font-semibold'
                                : ''
                        "
                        :aria-current="
                            number === table.pagination.page
                                ? 'page'
                                : undefined
                        "
                        >{{ number }}</component
                    >
                    <component
                        :is="local ? 'button' : Link"
                        v-if="table.pagination.page < table.pagination.lastPage"
                        v-bind="pageLink(table.pagination.page + 1)"
                        class="hover:bg-muted rounded-md px-2 py-1"
                        rel="next"
                        >Next</component
                    >
                </nav>
            </div>
        </div>
        <BulkBar
            v-if="selectable"
            :ids="selection.ids"
            :actions="table.bulkActions ?? []"
            :intercept="intercept"
            @clear="selection = emptySelection()"
            @act="(action, ids) => emit('bulk', action, ids)"
        />
    </section>
</template>
