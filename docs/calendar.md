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
- `events`: `{ id, title, start, end?, allDay?, tone?, editable?, extendedProps? }`. Times are the location's wall clock (`YYYY-MM-DDTHH:mm:ss`), shown as given, never shifted. `tone` is a kit tone, such as `info`: the tone's pale background, strong text and border. Without one, an event is the primary colour.
- `nav`: `{ previous, next, today, day, week, month }`, each a URL. A missing one has no button. The current view's button is `aria-current="page"`.
- `slot-min-time` and `slot-max-time`: the hours shown, such as the location's opening hours (06:00 to 23:00 by default).
- `first-day`: the location's first day of the week, 0 Sunday to 6 Saturday (1 by default).
- `editable`: events may be dragged and resized. An event with `editable: false` stays put.
- The `#actions` slot sits beside the view buttons, for the page's own actions, such as New booking.

The times follow the viewer's clock (`kitClock`: 12h, 24h or the locale's).

## Events

- `select` `{ start, allDay }`: an empty slot was clicked, where a new booking would start.
- `open` `{ id, extendedProps }`: an event was clicked.
- `change` `{ id, start, end, allDay, extendedProps }`: an event was dragged or resized. The calendar has already put it back where it was. The page saves the change and the server redraws the events, so a refused change never lingers.

## On a phone

Below `md`, a week or a month is a list of its days, with each event's time, tone dot and title (when the page passes the list plugin). A day stays a time grid. The period's name takes its own row above the buttons.

Hooks: `data-calendar` (with `data-view`), `data-calendar-title`, `data-calendar-nav="previous|next|today|day|week|month"`, `data-calendar-grid`.
