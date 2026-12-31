<script setup lang="ts" generic="Extra extends Record<string, unknown>">
import { type Component, computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { ChevronLeft, ChevronRight } from '@lucide/vue';
import Button from '@/components/Kit/Form/Button.vue';
import { hourCycle } from '@/components/Kit/Data/dateTime';
import { useClock } from '@/components/Kit/Data/useTimezone';
import {
    CALENDAR_VARIANT_LABEL,
    calendarClasses,
    fullCalendarEvent,
    fullCalendarView,
    wallClock,
    type CalendarChange,
    type CalendarEvent,
    type CalendarNav,
    type CalendarOpen,
    type CalendarSlot,
    type CalendarView,
} from './calendar';

// A route-driven calendar on free FullCalendar (docs/calendar.md): the server owns the period. The view, the date, the period's events and a `nav` of real
// URLs are page props; the kit's buttons above the grid visit those URLs, so Back, a shared link and a reload land on the same period. FullCalendar's own
// toolbar is off. The page passes FullCalendar in (`:full-calendar` and `:plugins`), with `@fullcalendar/vue3/skeleton.css` imported once; the look is the
// kit's Tailwind classes on its tokens (calendar.ts), with no theme stylesheet.
//
// It only emits: `select` for an empty slot (where a new booking would start), `open` for an event, and with `editable`, `change` for an event dragged or
// resized, already put back where it was: the page saves it and the server redraws it, so a refused change never lingers. Times are the location's wall
// clock, shown as given. Below md a week or a month is a list of its days (when the page passes FullCalendar's list plugin).
const props = withDefaults(
    defineProps<{
        /** FullCalendar's Vue component (`import FullCalendar from '@fullcalendar/vue3'`). */
        fullCalendar: Component;
        /** FullCalendar's plugins: timegrid for day and week, daygrid for month, interaction for clicks and moves, list for the phone list. */
        plugins: unknown[];
        view: CalendarView;
        /** A day in the period, `YYYY-MM-DD`. */
        date: string;
        /** The period's name as the server says it ("Dec 7 – 13, 2026"): the calendar's heading. */
        title: string;
        events: CalendarEvent<Extra>[];
        nav?: CalendarNav;
        slotMinTime?: string;
        slotMaxTime?: string;
        /** The location's first day of the week: 0 Sunday … 6 Saturday. */
        firstDay?: number;
        /** Events may be dragged and resized (each can still opt out with `editable: false`). */
        editable?: boolean;
        /** The heading's level, one below the heading the calendar sits under. */
        level?: 2 | 3 | 4;
        /** No visible heading, for a page whose own toolbar already names the period; `title` still names the calendar for a screen reader. */
        hideTitle?: boolean;
    }>(),
    {
        nav: () => ({}),
        slotMinTime: '06:00:00',
        slotMaxTime: '23:00:00',
        firstDay: 1,
        editable: false,
        level: 2,
        hideTitle: false,
    },
);
const emit = defineEmits<{
    select: [slot: CalendarSlot];
    open: [event: CalendarOpen<Extra>];
    change: [change: CalendarChange<Extra>];
}>();
const slots = defineSlots<{
    /** Beside the view buttons: the page's own actions, such as New booking. */
    actions?(): unknown;
}>();

// Below md the time grid has no room for seven columns: a week or a month is a list, if the page gave the list plugin.
const narrow = ref(false);
let media: MediaQueryList | undefined;
const onMedia = () => (narrow.value = media?.matches ?? false);
onMounted(() => {
    media = window.matchMedia?.('(max-width: 47.99rem)');
    onMedia();
    media?.addEventListener('change', onMedia);
});
onBeforeUnmount(() => media?.removeEventListener('change', onMedia));
const hasList = computed(() =>
    props.plugins.some(
        (plugin) => (plugin as { name?: string })?.name === 'list',
    ),
);
const fcView = computed(() =>
    fullCalendarView(props.view, narrow.value && hasList.value),
);

// The viewer's clock (kitClock): FullCalendar takes Intl's hour12, so 12h and 24h are explicit and auto leaves the locale to decide.
const clock = useClock();
const hour12 = computed<boolean | undefined>(() => {
    const cycle = hourCycle(clock.value).hourCycle;

    return cycle === undefined ? undefined : cycle === 'h12';
});

type Moved = {
    event: {
        id: string;
        start: Date | null;
        end: Date | null;
        allDay: boolean;
        extendedProps: Record<string, unknown>;
    };
    revert: () => void;
};
function changed(info: Moved) {
    const { event } = info;
    const change: CalendarChange<Extra> = {
        id: String(event.id),
        start: event.start ? wallClock(event.start, event.allDay) : '',
        end: event.end ? wallClock(event.end, event.allDay) : '',
        allDay: event.allDay,
        extendedProps: { ...event.extendedProps } as Extra,
    };
    info.revert();
    emit('change', change);
}

function open(
    event: { id: string; extendedProps: Record<string, unknown> },
    jsEvent: MouseEvent,
) {
    emit('open', {
        id: String(event.id),
        extendedProps: { ...event.extendedProps } as Extra,
        jsEvent,
    });
}
const variants = computed(
    () =>
        new Map(
            props.events
                .filter((event) => event.variant)
                .map((event) => [event.id, event.variant!]),
        ),
);

const options = computed(() => ({
    ...calendarClasses,
    plugins: props.plugins,
    initialView: fcView.value,
    initialDate: props.date,
    timeZone: 'local',
    headerToolbar: false,
    firstDay: props.firstDay,
    slotMinTime: props.slotMinTime,
    slotMaxTime: props.slotMaxTime,
    allDaySlot: props.events.some((event) => event.allDay),
    slotLabelFormat: {
        hour: 'numeric',
        minute: '2-digit',
        hour12: hour12.value,
    },
    eventTimeFormat: {
        hour: 'numeric',
        minute: '2-digit',
        hour12: hour12.value,
    },
    nowIndicator: true,
    height: 'auto',
    expandRows: true,
    events: props.events.map(fullCalendarEvent),
    editable: props.editable,
    eventDurationEditable: props.editable,
    eventDrop: changed,
    eventResize: changed,
    eventClick(info: {
        event: { id: string; extendedProps: Record<string, unknown> };
        jsEvent: MouseEvent;
    }) {
        info.jsEvent.preventDefault();
        open(info.event, info.jsEvent);
    },
    // A middle click fires auxclick, never click: hand it back as an open too, so the page can open a new tab. A variant reads its state after the title.
    eventDidMount(info: {
        el: HTMLElement;
        event: { id: string; extendedProps: Record<string, unknown> };
    }) {
        info.el.addEventListener('auxclick', (jsEvent: MouseEvent) => {
            if (jsEvent.button !== 1) return;
            jsEvent.preventDefault();
            open(info.event, jsEvent);
        });
        const variant = variants.value.get(String(info.event.id));
        if (variant) {
            info.el.dataset.calendarVariant = variant;
            info.el.append(
                Object.assign(document.createElement('span'), {
                    className: 'sr-only',
                    textContent: `, ${CALENDAR_VARIANT_LABEL[variant]}`,
                }),
            );
        }
    },
    dateClick(info: { date: Date; allDay: boolean }) {
        emit('select', {
            start: wallClock(info.date, info.allDay),
            allDay: info.allDay,
        });
    },
}));
// FullCalendar keeps its own date and view: a new period or view (an Inertia visit) remounts it.
const calendarKey = computed(() => `${fcView.value}-${props.date}`);
const views = computed(() =>
    (['day', 'week', 'month'] as const)
        .filter((view) => props.nav[view])
        .map((view) => ({
            view,
            href: props.nav[view] as string,
            label: { day: 'Day', week: 'Week', month: 'Month' }[view],
        })),
);
const heading = computed(() => `h${props.level}`);
// With the title hidden and no nav or actions, the toolbar row isn't drawn at all.
const hasToolbar = computed(
    () => Object.values(props.nav).some(Boolean) || !!slots.actions,
);
</script>

<template>
    <section
        class="grid gap-3"
        :aria-label="title"
        data-calendar
        :data-view="view"
    >
        <div
            v-if="!hideTitle || hasToolbar"
            class="flex flex-wrap items-center gap-2"
            data-calendar-toolbar
        >
            <div class="flex items-center gap-1">
                <Button
                    v-if="nav.previous"
                    variant="ghost"
                    size="icon"
                    :href="nav.previous"
                    preserve-scroll
                    aria-label="Previous"
                    data-calendar-nav="previous"
                    ><ChevronLeft class="size-4" aria-hidden="true"
                /></Button>
                <Button
                    v-if="nav.next"
                    variant="ghost"
                    size="icon"
                    :href="nav.next"
                    preserve-scroll
                    aria-label="Next"
                    data-calendar-nav="next"
                    ><ChevronRight class="size-4" aria-hidden="true"
                /></Button>
                <Button
                    v-if="nav.today"
                    variant="secondary"
                    size="sm"
                    :href="nav.today"
                    preserve-scroll
                    data-calendar-nav="today"
                    >Today</Button
                >
            </div>
            <component
                :is="heading"
                v-if="!hideTitle"
                class="min-w-0 flex-1 truncate text-base font-semibold max-sm:order-first max-sm:basis-full"
                data-calendar-title
                >{{ title }}</component
            >
            <span v-else class="flex-1" aria-hidden="true" />
            <nav
                v-if="views.length > 1"
                aria-label="Calendar view"
                class="bg-muted flex rounded-md p-0.5"
            >
                <Button
                    v-for="item in views"
                    :key="item.view"
                    :variant="item.view === view ? 'secondary' : 'ghost'"
                    size="sm"
                    :href="item.href"
                    preserve-scroll
                    :aria-current="item.view === view ? 'page' : undefined"
                    :data-calendar-nav="item.view"
                    >{{ item.label }}</Button
                >
            </nav>
            <slot name="actions" />
        </div>
        <div
            class="bg-card text-card-foreground border-border overflow-hidden rounded-xl border text-sm [--avatar-ring:var(--card)]"
            data-calendar-grid
        >
            <component
                :is="fullCalendar"
                :key="calendarKey"
                :options="options"
            />
        </div>
    </section>
</template>
