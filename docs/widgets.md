# Widgets and segment links

## Widget

A dashboard widget frame: a `<section>` on its own card, named by its heading, with the body under a header row.

Widget, WidgetHeader, WidgetRow, StatusBar, StatPair, SegmentLinks and the see-all (`SeeAll` on the server, `SeeAllLink` and CollectionCard in the browser) are core: they ship in the package's component library, so a single-tenant app builds a dashboard, or a dashboard aside on any page, without workspace-ui. Only the workspace dashboard page itself (its widget registry, saved order and greeting) comes with session-ui and workspace-ui.

```vue
<Widget :widget="{ key: 'notes', title: 'Notes', meta: 'Last 7 days', count: notes.length, state: notes.length ? 'ready' : 'empty', empty: { title: 'No notes yet', icon: 'inbox' } }" :loading="!notes">
    <template #actions><Button variant="secondary" @click="add">Add note</Button></template>
    <NoteList :notes="notes" />
</Widget>
```

- `widget`: `{ key?, title, meta?, state?, empty?, count?, status?, headerVisible? }` (`WidgetDescriptor`). `state` is `ready` (default), `empty` (draws `empty` with the kit's EmptyState, compact and start-aligned) or `planned` (a dashed frame for a widget that is coming). `count` draws a badge beside the title; `status` (`{ label, tone }`) a ToneLabel at the header's end when there are no actions.
- `loading`: a pulsing skeleton (still under reduced motion) and `aria-busy` on the section.
- `action-placement`: `header` (default) or `footer` for the `actions` slot.
- `bare`: no card and no header, for a widget inside something that frames it already; the section is labelled by the title. Its actions go in the footer.
- `level`: the heading level (2). EmptyState's title is one level below.
- Slots: `title`, `avatar`, `meta`, `badge`, `actions`, default.
- On a tinted page ground it draws its own card, like DataTable and EmptyState.
- The card clips its rounded corners with `overflow: clip`, not `hidden`, so it never becomes a scroll container: a sticky child (ResourceTimeline's hour header, a table's head) sticks to the page under the shell rather than to the card.

`WidgetHeader` is its header row, exported for a frame of your own: `heading-id`, `meta`, `fill`, `level`, with slots `avatar`, default (the heading), `meta`, `badge` and `actions`.

## Dashboard rules

Settled on a dashboard in daily use. They keep a widget scannable at a glance.

- **One filled button per dashboard**: the page header's primary. Row actions are `ghost`; widget actions are links.
- **A list shows its first page and never scrolls inside the card.** Cap it at about 8 rows and put the see-all (`SeeAll`, "All cases →") in the footer. Label it "All <noun>", not "View all".
- **A queue with no index page has no see-all.** When nothing lists the whole of it (a short review queue, say), the widget leaves `SeeAll` out and shows its rows within the same cap of about 8. Never link a see-all to a page that doesn't list them.
- **Tabs and sort**: a list's views are the CollectionCard's `segments` (pills), its order is `sortBy` (an InlineDropdown, never a typeable field). Keep the tab in the URL.
- **A state the viewer can fix** (a feature off) is an inline `Alert` in the `#filters` row with its action at the right, not a card of its own.
- **Empty**: the descriptor's `empty` (a title and a line). In a small aside card, a plain action button is enough; skip the centred icon.
- **Main and aside**: work lists go in `main`; counts and summaries go in `aside` as small cards.

## WidgetRow

A row of a widget's list, two lines at most.

```vue
<ul class="grid divide-y divide-border">
    <li v-for="job in jobs" :key="job.id">
        <WidgetRow :title="job.name" :url="job.url" :meta="`${job.customer} · ${job.when}`" :badges="[job.stage, ...job.flags]" :action="job.next" :menu="job.more" @action="run" />
    </li>
    <li v-for="invoice in invoices" :key="invoice.id">
        <WidgetRow :title="invoice.number" :url="invoice.url" :badges="[invoice.status]">
            <template #meta>{{ invoice.client }} · due <DateTime :value="invoice.dueOn" format="date" /></template>
            <template #value><Amount :value="invoice.total" kind="money" :currency="invoice.currency" /></template>
        </WidgetRow>
    </li>
</ul>
```

- `title` and `url`: the record, in ink at medium weight, linked.
- `badges`: `{ label, tone }[]`, status first. `max-badges` (2) caps them; the rest fold into "+N" with their names for screen readers and on hover.
- `meta`: one muted line after the badges, truncated, never wrapped. Put the second fact here ("Ada Lee · Tue 9am"), not on a third line. The `#meta` slot takes markup in the same place: a `DateTime`, a `TextLink`.
- `value` (or the `#value` slot): one figure at the row's end, before the actions, in ink with tabular figures, so a column of amounts lines up ("$1,840.50"). Format it on the server or render it with `Amount`.
- `action`: one action on the ghost tier; a GET is a link. `menu`: the rest under ⋯. Both emit `action`.

## Summary cards

The aside's small cards hold one figure set each.

- `StatusBar` (`segments`: `{ key, label, count, tone?, url? }[]`): a stacked bar and a linked legend, the counts in ink. Every item counts in exactly one segment; put "All" last.
- `StatPair` (`stats`: `{ key, label, value, compare? }[]`): up to two figures, each with a comparison line ("3 by now last week"). Pass a formatted amount as is ("$2,450.00 CAD") and never size it: a value stays on one line, StatPair steps it down from text-2xl by its own width (text-xl below 24rem, text-lg below 20rem), and when the two values can't sit side by side it stacks them into one column.

## SegmentLinks

Filter segments that are links: each filters the list by URL, with an optional count and tone dot.

```vue
<SegmentLinks :segments="stages" :current="filters.stage" label="Filter by stage" @navigate="(event, href) => { event.preventDefault(); router.visit(href, { only: ['assignments'], preserveState: true, preserveScroll: true }); }" />
```

- `segments`: `{ key, label, href, count?, tone? }[]` (`SegmentLink`). A segment without a `tone` has no dot.
- `current`: the key of the segment shown, marked `aria-current="page"`.
- `label`: the `<nav>` landmark's name ("Filter").
- `appearance`: `link` (small link text) or `neutral` (quiet 40px chips).
- `navigate(event, href)` fires before the Link visits; call `event.preventDefault()` to make the visit yourself (a partial reload with `only`). Otherwise each segment is an Inertia Link that keeps state and scroll.

Pick SegmentedToggle for a form value or a view switch (a radiogroup), PaneTabs for panes inside one page, and PageTabs for a record's or module's pages.
