# Calendar

`<Calendar>` (from `@kit/ui`) shows a day, a week or a month of events on the app's own FullCalendar, the Inertia way: the server owns the period. The view, the date, the period's events and a `nav` of real URLs are page props. The kit's buttons above the grid visit those URLs, so Back, a shared link and a reload all land on the same period. It only emits. The page saves, and the server redraws.

```vue
<script setup lang="ts">
import FullCalendar from '@fullcalendar/vue3';
import dayGridPlugin from '@fullcalendar/vue3/daygrid';
import interactionPlugin from '@fullcalendar/vue3/interaction';
import listPlugin from '@fullcalendar/vue3/list';
import timeGridPlugin from '@fullcalendar/vue3/timegrid';
import '@fullcalendar/vue3/skeleton.css';
import { router } from '@inertiajs/vue3';
import { Calendar, type CalendarChange, type CalendarEvent, type CalendarNav, type CalendarView } from '@kit/ui';

defineProps<{ view: CalendarView; date: string; title: string; events: CalendarEvent[]; nav: CalendarNav }>();
const plugins = [timeGridPlugin, dayGridPlugin, listPlugin, interactionPlugin];
const save = (change: CalendarChange) => router.patch(`/bookings/${change.id}`, { start: change.start, end: change.end }, { preserveScroll: true });
</script>

<template>
    <Calendar :full-calendar="FullCalendar" :plugins="plugins" :view="view" :date="date" :title="title" :events="events" :nav="nav" editable
        @select="(slot) => router.visit(`/bookings/create?start=${slot.start}`)"
        @open="(event) => router.visit(`/bookings/${event.id}`)"
        @change="save" />
</template>
```

## FullCalendar is the app's dependency

The kit doesn't install FullCalendar or import it. An app with a calendar adds the free packages, `@fullcalendar/vue3` 7.x (which brings `@fullcalendar/core`) and its peer `temporal-polyfill`, all MIT. It passes the component as `full-calendar` and its plugins as `plugins`, and imports `@fullcalendar/vue3/skeleton.css` once. No premium plugin is needed.

Import no theme or palette stylesheet. The kit's look is Tailwind classes on the kit's tokens, given to FullCalendar as its class-name options, so dark mode and a host's theme follow the tokens. `calendarClasses` exports those options for a page that draws its own FullCalendar view.

## Props

- `view`: `day`, `week` or `month`. Day and week are a time grid (the timegrid plugin), month a grid of days (daygrid).
- `date`: a day in the period, `YYYY-MM-DD`.
- `title`: the period's name as the server says it ("Dec 7 – 13, 2026"), the calendar's heading. `level` sets the heading's level (2 by default).
- `hide-title`: no visible heading, for a page whose own toolbar already names the period. `title` still names the calendar for a screen reader. With no `nav` and no `#actions` either, the toolbar row isn't drawn.
- `events`: `{ id, title, start, end?, allDay?, tone?, variant?, editable?, extendedProps? }`. Times are the location's wall clock (`YYYY-MM-DDTHH:mm:ss`), shown as given, never shifted. `tone` is a kit tone, such as `info`: the tone's pale background, strong text and border. Without one, an event is the primary colour. `variant` is `held` (provisional, such as a booking awaiting payment: hatched in its own text colour, at a share that keeps the text at AA contrast on every stripe) or `noShow` (the guest didn't come: a dashed outline in its tone with the title struck through, its text still at full contrast). A screen reader hears the state after the title ("Pending wedding, Held"), so the pattern never carries the meaning alone. The phone list draws both too.
- `nav`: `{ previous, next, today, day, week, month }`, each a URL. A missing one has no button. The current view's button is `aria-current="page"`.
- `slot-min-time` and `slot-max-time`: the hours shown, such as the location's opening hours (06:00 to 23:00 by default).
- `first-day`: the location's first day of the week, 0 Sunday to 6 Saturday (1 by default).
- `editable`: events may be dragged and resized. An event with `editable: false` stays put.
- The `#actions` slot sits beside the view buttons, for the page's own actions, such as New booking.

The times follow the viewer's clock (`kitClock`: 12h, 24h or the locale's).

## Events

- `select` `{ start, allDay }`: an empty slot was clicked, where a new booking would start.
- `open` `{ id, extendedProps, jsEvent }`: an event was clicked, or middle-clicked. `jsEvent` is that click, so the page can open the event in a new tab on ctrl, cmd or the middle button (`jsEvent.ctrlKey || jsEvent.metaKey || jsEvent.button === 1`) and visit it otherwise. A right click opens nothing.
- `change` `{ id, start, end, allDay, extendedProps }`: an event was dragged or resized. The calendar has already put it back where it was. The page saves the change and the server redraws the events, so a refused change never lingers.

## On a phone

Below `md`, a week or a month is a list of its days, with each event's time, tone dot and title (when the page passes the list plugin). A long time, such as "9:00AM – 12:00PM", wraps rather than being cut off. A day stays a time grid. The period's name takes its own row above the buttons.

Hooks: `data-calendar` (with `data-view`), `data-calendar-toolbar`, `data-calendar-title`, `data-calendar-variant` (on a `held` or `noShow` event), `data-calendar-nav="previous|next|today|day|week|month"`, `data-calendar-grid`.

# ResourceBoard

`<ResourceBoard>` (from `@kit/ui`) puts resources down and days across, with each event as a card in its resource's day: crews by day, rooms by day, machines by day. It is a custom view on the app's own FullCalendar, which only names the period. The board draws the grid itself, so it follows the page's props. It moves nothing itself: a move asks the page first, then emits `move`, and the page saves.

```vue
<script setup lang="ts">
import FullCalendar from '@fullcalendar/vue3';
import '@fullcalendar/vue3/skeleton.css';
import { router } from '@inertiajs/vue3';
import { ResourceBoard, type BoardDay, type BoardEvent, type BoardMove, type BoardMoveCheck, type BoardResource } from '@kit/ui';

defineProps<{ resources: BoardResource[]; days: BoardDay[]; events: BoardEvent[] }>();
const beforeMove = async (move: BoardMove): Promise<BoardMoveCheck> =>
    move.to.date === '2026-12-12' ? { refuse: 'Saturday is a day off.' } : undefined;
const save = (move: BoardMove) => router.patch(`/jobs/${move.eventId}`, move.to, { preserveScroll: true });
</script>

<template>
    <ResourceBoard :full-calendar="FullCalendar" caption="Crews by day" resource-label="Crew" :resources="resources" :days="days" :events="events" :before-move="beforeMove" @move="save">
        <template #event="{ event }"><div class="p-2 pr-9 text-sm">{{ event.title }}</div></template>
    </ResourceBoard>
</template>
```

FullCalendar is the app's dependency, as for [Calendar](#calendar): pass the component as `full-calendar` and import `skeleton.css` once. No plugin is needed beyond the board's own view, and no theme stylesheet.

## Props

- `resources`: the rows, `{ id, title, colour?, tone?, quiet? }`. `colour` is a stored `#rrggbb`, read through the kit's `avatarColor()` (a resource without one gets a colour from its id). `quiet` mutes a catch-all row such as "No crew", which still takes drops.
- `days`: the columns as the server names them, `{ date, weekday, label, today, off? }`. The board does no date math. `today` marks the column `aria-current="date"`. `off` is why no work is planned that day: the column reads Day off (with the reason for a screen reader) and its cells are muted.
- `events`: the cards, `{ id, title, start, resourceId, extendedProps }`, where `start` is the day, `YYYY-MM-DD`.
- `caption`: the table's caption and the phone list's name.
- `resource-label`: the rows' heading, such as Crew or Room ("Resource" by default). "Move to…" uses it too.
- `before-move(move)`: asked before every move. Return nothing to go ahead, `{ warn }` (one message or several) to ask in a Dialog ("Move it anyway?"), or `{ refuse }` to put the card back and show the reason in an alert above the grid.
- `slot-badge(resourceId, date, moving)`: a small note in a cell, such as the weather, and beside the day in "Move to…". `moving` is the card being dragged, so the note can say how that card would fit there.
- `read-only`: no drag and no "Move to…".
- Slots: `#event` `{ event, resource }` draws a card's body (leave room on the right for the "Move to…" button), and `#empty` `{ resource, day }` an empty cell.
- `#toolbar`: the page's own controls, such as week links, in a row beside FullCalendar's title. On a narrow screen it wraps under the title.

A card's left edge takes its resource's colour only when there is more than one resource. With one, there is nothing to tell apart, so no edge. Today wears a "Today" badge.

## Moving a card

A card moves by drag, or by its "Move to…" menu: the same resource on another day, or another resource on the same day, so two steps reach any cell. The menu is the keyboard and touch path (drag alone fails WCAG 2.5.7). Either way the board asks `before-move` first, then emits `move` `{ eventId, from: { resourceId, date }, to: { resourceId, date } }`. The card stays where the server put it until the page saves and the server redraws.

Every cell is labelled with its resource and day ("North crew, Tue Dec 8").

## On a phone

Below `md`, the same period is a day-by-day list. A card has the same colour edge as on the grid. An empty day is one line, with "Nothing booked" or "Day off" on the right.

Hooks: `data-resource-board`, `data-board-row`, `data-board-cell` (`resourceId|date`), `data-board-event` (the event's id), `data-board-move`, `data-board-slot-badge`, `data-board-day-off`, `data-board-day`, `data-board-today`, `data-resource-board-refusal`.

# ResourceTimeline

`<ResourceTimeline>` (from `@kit/ui`) shows one day at one place: rooms down, grouped under headings such as floors that the person can collapse, and hours across. Each booking is a bar from its start to its end. Like ResourceBoard, it draws its own grid under the app's FullCalendar, which only names the day (FullCalendar's own resource timeline is premium). It changes nothing itself. A move asks the page first, then emits `move`, and the page saves and redraws.

```vue
<script setup lang="ts">
import FullCalendar from '@fullcalendar/vue3';
import '@fullcalendar/vue3/skeleton.css';
import { router } from '@inertiajs/vue3';
import { ResourceTimeline, type TimelineBlock, type TimelineEvent, type TimelineGroup, type TimelineMove, type TimelineMoveCheck } from '@kit/ui';

defineProps<{ date: string; opens: string; closes: string; timezone: string; floors: TimelineGroup[]; bookings: TimelineEvent[]; blocked: TimelineBlock[] }>();
const beforeMove = async (move: TimelineMove): Promise<TimelineMoveCheck> =>
    move.to.end > '17:00' ? { warn: 'That runs past the front desk closing.' } : undefined;
</script>

<template>
    <ResourceTimeline :full-calendar="FullCalendar" :date="date" :day-starts="opens" :day-ends="closes" :step-minutes="15" :groups="floors" :events="bookings" :blocked="blocked" :time-zone="timezone" caption="Rooms today" can-create :before-move="beforeMove"
        @move="(move) => router.patch(`/bookings/${move.eventId}`, move.to, { preserveScroll: true })"
        @create="(slot) => router.get('/bookings/create', slot)"
        @open="(open) => router.get(`/bookings/${open.id}`)" />
</template>
```

Every time is the location's wall clock as `'HH:mm'` on the shown day, and is shown as given, never shifted. Labels follow the viewer's 12- or 24-hour clock.

## Props

- `date`: the shown day, `YYYY-MM-DD`. `day-starts` and `day-ends` (`'HH:mm'`, `'24:00'` allowed) are the location's hours, the span of the axis.
- `step-minutes` (15 by default): every drag, resize, step key and click snaps to it.
- `groups`: `{ id, title, resources: [{ id, title, detail? }] }`. `detail` is a muted second line under the room's name, such as "8 people · combined".
- `events`: `{ id, title, start, end, resourceId, tone?, variant?, reason?, editable?, extendedProps }`. `tone` is a kit tone or `primary`, the theme's primary colour filled with its foreground (info without one). `variant` is `held` (a provisional booking: hatched, read "Held"), `hold` (staff time that blocks the room: see [Holds and the legend](#holds-and-the-legend)) or `noShow` (a dashed outline, struck through, read "No-show"). A no-show doesn't take the room. `reason` is read in place of the variant's word (below). `editable: false` keeps a bar still, such as a lease.
- `blocked`: `{ resourceId, start, end, label }`, time a room can't be booked though nothing of its own is there, such as a combined space's booking on its parts. It is hatched, and a screen reader reads its label and time. The page works out which rooms a booking blocks.
- `time-zone`: the location's IANA zone. While it is the shown day there, one now-line marks the time from the hour axis to the bottom of the grid, through the floor headings, and at least 6rem tall when one room shows. A red pill on the hour axis reads the time, in place of the hour label it would cover, and a screen reader hears "Now, 2:30 PM" with the grid's name.
- `default-minutes` (60): how long the slot a click asks for is.
- `create-label` (`'Book'`): the word on the phone list's button for a free stretch, such as `'Reserve'`. Its name adds the room and time ("Reserve Nook at 9:30 AM").
- `can-create`: a click on a free stretch emits `create` `{ resourceId, start, end }`. A ghost shows the slot under the cursor first, cut short by the next booking, and nothing is offered over taken time. From the keyboard, each room's lane is a stop ("Book Studio"): focus shows its first free slot as the ghost, ← and → move it a step and skip taken time, and Enter (or Space) books it. A screen reader hears the slot's time.
- `read-only`: no drag, no resize, no step keys and no "Move to…".
- `before-move(move)`, `caption` and `resource-label` ("Room" by default) work as for ResourceBoard. The `#toolbar` slot sits beside the title; its controls wrap onto more lines on a narrow screen.
- `fit`: the hours share the width down to 2.5rem each before the grid scrolls sideways, instead of 4.5rem. A 7 am to 11 pm day then fits a `Modal size="full"` (80rem). When an hour is under 4rem, the header labels every second hour (every third under 2.75rem); every hour keeps its grid line.
- `resource-width` (`12rem` by default): the room column's width, any CSS length, such as `9rem` for a read-only view.
- `compact`: 2rem rows, the room's name without its `detail`, and one line per bar (its title), for a read-only miniature beside other content. Pair it with `read-only` and a narrower `resource-width`.
- `list-below`: the box width under which the grid gives way to the room picker and list: `'45rem'` (the default), `'36rem'`, `'30rem'` (the default with `compact`), or `'never'` to keep the grid at any width. Where the hours don't fit, the grid scrolls sideways in its own box. A compact, fitted timeline with a `9rem` room column keeps its grid in a dashboard's main column beside a wide aside (about 42rem at 1280px).
- `hide-title`: no visible day name, for a page whose own toolbar already names the day. `caption` still names the grid for a screen reader, and the floor headings become `h2`. With no `#toolbar` either, the row isn't drawn.

Bookings that overlap in one room, such as two desk holds at once, each take their own line in its row, and the row grows a line for each, so no bar covers another. The now-line runs under the bars, so it never crosses a bar's text.

A bar that starts before `day-starts` or ends after `day-ends` is cut at the edge of the day. That edge is square with a chevron, and its text (when it has room for the time), tooltip, accessible name and the phone list give its real times. A drag or a step key keeps the part outside the day; its right edge can't be resized past `day-ends`.

## Holds and the legend

A staff hold, such as cleaning, prep, tear-down or a closure, blocks a whole room but is no one's booking. Send it as an event with `variant: 'hold'`:

```ts
{ id: 'hold-41', title: 'Cleaning', start: '06:00', end: '07:30', resourceId: 'kitchen', variant: 'hold', reason: 'Closed for cleaning', editable: false, extendedProps: {} }
```

- It is hatched in its own text colour, as `held` is, but leaning the other way at half the period (3px stripes, 45°, against held's 6px at 135°), so it never reads as a pending booking. Both hatch at 18%, the strongest share that keeps the bar's text at 4.5:1 on a stripe in every tone, light and dark; a stripe stands off its fill by at least 1.31:1 (`composer test:token-contrast`), and the browser check counts the stripes on a 1x screenshot.
- Without a `tone` it is slate (a booking without one is info). Slate's stripes stand off its fill better than neutral's. A hold in a booking's tone, such as `warning`, shares that booking's fill; only the hatch tells it apart.
- It takes the room: no ghost, click or keyboard slot offers to book under it, and "Move to…" marks the room taken.
- It opens on a click and moves like any bar unless `editable: false`.
- A screen reader and the tooltip read it like any bar, title, time and room, then "Unavailable": "Cleaning, 6:00 AM – 7:30 AM, Nourish Kitchen, Unavailable". An event's `reason` (on any bar, not only a hold) is read instead of the variant's word: "Cleaning, 6:00 AM – 7:30 AM, Nourish Kitchen, Closed for cleaning". The kit composes the rest so the name keeps the bar's visible text, its title then its time, in order (WCAG 2.5.3): a name of the app's own, such as "Cleaning, Nourish Kitchen, 6:00 AM to 7:30 AM", would fail axe's `label-content-name-mismatch` on the bar. The phone list reads "Cleaning, Closed for cleaning", its time and room shown beside it.

`TimelineSwatch` is a legend's key: a 24×16px box drawn with a bar's own classes, so it carries the same tone, fill, border and hatch. It is decorative (`aria-hidden`); the legend's text names it.

```vue
<ul aria-label="Key" class="flex flex-wrap gap-x-5 gap-y-2 text-sm">
    <li class="flex items-center gap-2"><TimelineSwatch />Booking</li>
    <li class="flex items-center gap-2"><TimelineSwatch tone="warning" variant="held" />Held, awaiting payment</li>
    <li class="flex items-center gap-2"><TimelineSwatch variant="hold" />Room unavailable</li>
    <li class="flex items-center gap-2"><TimelineSwatch variant="noShow" />No-show</li>
</ul>
```

`blocked` stays for time a room can't be booked that isn't an event of its own, such as a combined space's booking on its parts: it has no tone, doesn't open and can't move.

`minutesOf('HH:mm')` and `timeOf(minutes)` are exported for a page's own time arithmetic, such as checking a move in `before-move`.

## Moving a bar

Drag a bar to another time or another room, or drag its right edge to change its length. Held near the lanes' left or right edge, the lanes scroll toward the hours out of view; near the window's top or bottom, the page scrolls toward the rooms out of view. A drag that changes nothing doesn't open the bar, and the click after a drop always lands. From the keyboard, a focused bar moves a step earlier or later with ← and →, and a step shorter or longer with Shift+← and Shift+→. Its "Move to…" menu lists every other room, with taken ones marked. Every move asks `before-move` first, then emits `move` `{ eventId, from: { resourceId, start, end }, to: { resourceId, start, end } }`. The bar stays where the server put it until the page saves.

A bar narrower than its title or its time shows only its title (for a booking, usually the holder), on up to two lines, and drops the time. Those lines break only at a space or after a hyphen, never inside a word. A bar narrower than the title's longest word shows no text and carries `data-timeline-tiny`: a cut word ("Boo…") would read as a fragment. The text widths are measured again on a resize and when a web font loads or fails to load. Every bar's tooltip and accessible name give its whole title, room, time and state, so a short one loses nothing. A click (or a ctrl, cmd or middle click) on a bar emits `open` `{ id, extendedProps, jsEvent }`, as Calendar's does.

The room column stays put and the hour header follows while the rows scroll sideways. The header also sticks under the app's shell as the page scrolls (`--shell-top`). It sticks to the nearest scroll container, so a card around the timeline should clip its corners with `overflow: clip`, as the kit's Widget does, not `overflow: hidden`, which makes the card a scroller and drops the header over the first floor. It is built for a box 45rem wide and up. Sized for about 40 rooms on several floors and 200 bookings in a day.

## On a phone or in a narrow box

When the timeline's own box is under 45rem wide (30rem with `compact`, or the `list-below` width), it shows a room picker and that room's day as a list: bookings and holds (each drawn as its bar), blocked time, and each free stretch with a Book button (with `can-create`; `create-label` renames it). There is no drag in the list. The switch follows the box, not the screen (a container query), so a slide-over or a side column gets the list on a wide screen too. On a full-width page in the kit's shell (24px each side from `sm`) the box is 45rem at a 768px screen, so the list gives way to the grid at `md`, as before. The timeline is a size container: give it its width from its parent (a block, a grid cell or a `flex-1` item), not from its content.

Hooks: `data-resource-timeline`, `data-timeline-head`, `data-timeline-body`, `data-timeline-group`, `data-timeline-group-toggle`, `data-timeline-row` (the room's id), `data-timeline-lane`, `data-timeline-event` (the event's id), `data-timeline-narrow` (on a bar showing its title alone), `data-timeline-resize`, `data-timeline-move`, `data-timeline-blocked`, `data-timeline-ghost`, `data-timeline-drop`, `data-timeline-now` (the line), `data-timeline-now-label` (the pill), `data-timeline-continues` (`start` or `end`), `data-timeline-toolbar`, `data-timeline-picker`, `data-timeline-item` (`event`, `blocked` or `free`), `data-timeline-book`, `data-resource-timeline-refusal`, `data-calendar-variant` (`held`, `hold` or `noShow`, on a bar and its list button), `data-timeline-swatch` (TimelineSwatch).

# Zoom views: Week, Month and Year

A staff dashboard often shows today's rooms in a ResourceTimeline and wants to zoom out to the week, the month or the year, keeping the period in the URL. Three read-only components cover the other zooms: `<ResourceWeek>`, `<MonthHeat>` and `<YearHeat>` (from `@kit/ui`). They change nothing and never do date sums. The server works out the days, which day a week starts on, where each month begins, how full each day is and each day's URL; the components draw what it sends and link to it. FullCalendar stays the fleet's interactive calendar ([Calendar](#calendar)); these are summaries beside it, and none of them needs it.

The period switch is a [SegmentLinks](segment-links.md) row, each segment the same page with another period, so the zoom is in the URL and Back works:

```vue
<script setup lang="ts">
import FullCalendar from '@fullcalendar/vue3';
import '@fullcalendar/vue3/skeleton.css';
import { MonthHeat, ResourceTimeline, ResourceWeek, SegmentLinks, YearHeat, type HeatMonth, type HeatWeek, type SegmentLink, type TimelineEvent, type TimelineGroup, type WeekDay, type WeekEvent } from '@kit/ui';

defineProps<{
    period: 'day' | 'week' | 'month' | 'year';
    periods: SegmentLink[]; // [{ key: 'day', label: 'Day', href: '/calendar?period=day&date=2026-12-17' }, …]
    date: string; opens: string; closes: string; floors: TimelineGroup[]; bookings: TimelineEvent[];
    days: WeekDay[]; week: WeekEvent[];
    weekdays: string[]; weeks: HeatWeek[]; months: HeatMonth[];
}>();
</script>

<template>
    <SegmentLinks :segments="periods" :current="period" label="Period" appearance="neutral" />
    <ResourceTimeline v-if="period === 'day'" :full-calendar="FullCalendar" :date="date" :day-starts="opens" :day-ends="closes" :groups="floors" :events="bookings" caption="Rooms today" read-only />
    <ResourceWeek v-else-if="period === 'week'" caption="Rooms this week" :groups="floors" :days="days" :events="week" :day-starts="opens" :day-ends="closes" />
    <MonthHeat v-else-if="period === 'month'" caption="Bookings by day, December 2026" :weekdays="weekdays" :weeks="weeks" />
    <YearHeat v-else caption="Bookings by day, 2026" :weekdays="weekdays" :weeks="weeks" :months="months" />
</template>
```

The kit has no separate period switch component: SegmentLinks already marks the current period `aria-current="page"` and keeps scroll and state on each visit.

## ResourceWeek

Rooms down, seven days across. It takes ResourceTimeline's `groups` (floors of `{ id, title, detail? }` rooms, each floor a heading row) and ResourceBoard's day headings, so the three views read alike. Each booking is a bar inside its day's cell, placed at its time between `day-starts` and `day-ends`. Bookings that overlap in one cell each take their own line, as on ResourceTimeline.

- `groups`: as for ResourceTimeline.
- `days`: ResourceBoard's `{ date, weekday, label, today, off? }`, plus an optional `href` to that day's own view (the Day zoom). With `href`, the date in the heading is a link named in full ("Thu Dec 17"). `today` is `aria-current="date"` with a Today badge; in a heading under 3.5rem wide, such as the week in a dashboard's 42rem column, the badge would be cut to "Tod…", so the heading shows the badge's blue dot instead, still named Today (`data-board-today-dot`). `off` reads Day off and mutes the column.
- `events`: `{ id, title, date, start, end, resourceId, tone?, variant?, reason? }`: ResourceTimeline's event with its `date` (`YYYY-MM-DD`) and without `editable` or `extendedProps`. `tone` and `variant` (`held` hatched at 135°, `hold` hatched more finely at 45° and slate without a tone, `noShow` dashed) colour the bar in the tone's strong colour. `reason` is read after the day in place of the variant's word, as on ResourceTimeline; the list draws a hold with the timeline's hatch, so a TimelineSwatch legend fits both.
- `day-starts`, `day-ends` (`'HH:mm'`): the hours a cell spans.
- `caption`: the table's caption and the phone list's name. `resource-label` ("Room") heads the room column. `noun` (`{ one: 'booking', other: 'bookings' }`) is what a count counts.
- `#toolbar`: the page's own controls above the grid.

Its table is at least 36rem wide, so the week keeps its grid in a dashboard's main column beside a wide aside; in a narrower box it scrolls sideways.

**A count where bars get too narrow.** A cell whose shortest bar would be under 0.75rem wide shows its count ("3") instead of bars and carries `data-week-counted`. The cell's width is measured on mount and on every resize, so the same week shows bars at 1280px and counts at 800px. A booking wholly outside the hours always makes its cell a count. A screen reader hears the same thing either way: the count ("3 bookings:"), then every booking's title, time, room, day and state.

**A hold isn't a booking.** Counts leave holds out: a cell's count and its "3 bookings:" count only bookings, a cell with nothing but holds draws its bars and reads no count, and a hold never makes a cell a count. In the phone list a day with a booking and a cleaning reads "1 booking". A day with holds alone reads Nothing booked (or Day off), and Unavailable when holds cover every room's hours.

Below `md`, the week is ResourceBoard's day-by-day list: each day with its count (or Day off, or Nothing booked), and its bookings by time with their rooms. There is no drag and no Move to…; to change a booking, open its day.

Hooks: `data-resource-week`, `data-week-group`, `data-week-row` (the room's id), `data-week-cell` (`resourceId|date`), `data-week-counted`, `data-week-count`, `data-week-event` (the event's id), `data-week-day`, `data-week-item`, `data-week-toolbar`, `data-board-day-link`, `data-board-today`, `data-board-day-off`.

## MonthHeat

A month of days as a grid, each day a card that links to its URL (an Inertia Link) with its date, its count ("6 bookings"), how full it is ("40%") and a meter of that fill in its tone.

- `weekdays`: the column headings from the week's first day, such as `['Mon', 'Tue', …]` or `['Sun', 'Mon', …]`. The grid takes the server's order, so a location whose week starts on Sunday gets Sunday first.
- `weeks`: rows of seven, each a day or `null` for the padding before the 1st and after the last day (drawn blank, not linked).
- A day is `{ date, day, label, count, fill, href, tone?, today?, off? }`. `day` is what the card shows ("17"), `label` the full name ("Thu Dec 17"). `fill` is 0 to 1. `tone` is a kit tone or `primary` for the meter (the theme's primary without one), such as `warning` from 70% and `danger` from 90%. `off` is why nothing is planned; an empty day off reads Day off.
- `caption`, `noun`: as for ResourceWeek.

An empty day reads Nothing booked, on two lines in a narrow card (about 5.5rem in a dashboard's 42rem column), never cut. Each card's link is named by the number it shows, then in full: "17, Thu Dec 17: 6 bookings, 40% full" ("8, Tue Dec 8: Nothing booked", "19, Sat Dec 19: Day off"). The name starts with the visible label and its visible words come in that order, so speech input finds it by what it shows (WCAG 2.5.3). The phone list shows the full date, so its rows keep "Thu Dec 17: 6 bookings, 40% full". Today is `aria-current="date"`, ringed, with its date filled. Below `md`, the month is a list: one linked row a day with its date, meter and summary, whose focus outline runs along the row, clear of its text.

Hooks: `data-month-heat`, `data-month-day` (the date), `data-month-empty`, `data-month-summary`, `data-month-fill`, `data-month-item`.

## YearHeat

A year as a GitHub-style heat map: weeks as columns, the days of the week down, each day a square shaded by how full it is, and each month's name over the column its 1st falls in. A legend under the grid shows the five shades from Less to More.

- `weekdays` and `weeks`: as for MonthHeat, but each week is a column (the first and last weeks padded with `null`). Every second weekday is labelled.
- `months`: `{ label, week }`, the column (0-based) each month's label sits over.
- `tone`: the scale's colour, a kit tone or the theme's primary (the default). `caption` names the grid; `noun` as above.

The shades are fixed: nothing booked, then under 25%, 25 to 49%, 50 to 74%, and 75% full and up. `heatLevel(day)` returns that level (0 to 4) for a page's own legend or tests. A screen reader hears the legend's ranges.

**Every square is a link with a full name**, "Thu Dec 17: 6 bookings, 40% full", also its tooltip. Today is `aria-current="date"` and outlined.

**One tab stop, not 365.** The grid uses a roving tabindex: only one square is in the tab order, today (else the first day), and then the last one visited. The arrow keys move between squares, ↑ and ↓ a day, ← and → a week, Home and End to the year's first and last day. Enter follows the link. A key that would leave the year stays put. The grid is a named group whose description says how the keys work. A roving tabindex rather than a `grid` role: each square is a plain link, so a screen reader's link list and Enter work as anywhere else, and a keyboard user crosses the year in one Tab instead of 365. MonthHeat keeps every day in the tab order, since a month is at most 31 stops and its cards are large targets.

From `md` up the weeks share the box's width, each square at least 0.5rem, so a whole year of 53 weeks fits a 38rem box (a dashboard's 42rem column with room to spare) without scrolling, every month label whole. Below `md` the squares are at least 0.75rem and the grid scrolls sideways in its own box, with today scrolled into view when it mounts, so the page never scrolls sideways. The weekday labels scroll with the weeks: kept in place, they would cover squares.

Hooks: `data-year-heat`, `data-year-grid`, `data-year-day` (the date), `data-level` (0 to 4), `data-year-month`, `data-year-legend`, `data-legend-level`.

`heatName(day, noun?)` gives a day's accessible name and `BOOKINGS` the default noun, for a page's own tooltips or tests.
