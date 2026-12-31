<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { Link } from '@inertiajs/vue3';
import { useClock, viewerLocale } from '@/components/Kit/Data/useTimezone';
import Badge from '@/components/Kit/Feedback/Badge.vue';
import { BOOKINGS, counted, heatColour, type HeatNoun } from './heat';
import { cellKey } from './resourceBoard';
import ResourceBoardDay from './ResourceBoardDay.vue';
import {
    barTone,
    clockLabel,
    eventClass,
    freeStretches,
    minutesOf,
    stackLines,
    type TimelineGroup,
    type TimelineResource,
    VARIANT,
    type WeekDay,
    type WeekEvent,
} from './resourceTimeline';

/*
 * A week at one place, read-only (docs/calendar.md › ResourceWeek): ResourceTimeline's rooms down (its groups), ResourceBoard's days across (its day
 * headings), and each booking a bar inside its day at its time between `dayStarts` and `dayEnds`, overlapping bars on lines of their own. A cell whose
 * shortest bar would be narrower than 0.75rem (or that holds a booking outside the hours) shows its count instead; either way a screen reader hears
 * the count and every booking. The server names the days and sends each day's URL; the week only draws and links. Below md, a day-by-day list.
 */
const props = withDefaults(
    defineProps<{
        caption: string;
        groups: TimelineGroup[];
        days: WeekDay[];
        events: WeekEvent[];
        /** The hours each day's cell spans, 'HH:mm' ('24:00' allowed), as for ResourceTimeline. */
        dayStarts: string;
        dayEnds: string;
        resourceLabel?: string;
        noun?: HeatNoun;
    }>(),
    { resourceLabel: 'Room', noun: () => BOOKINGS },
);
defineSlots<{ toolbar?(): unknown }>();

const clock = useClock();
const locale = viewerLocale();
const label = (minutes: number) => clockLabel(minutes, clock.value, locale);
const range = (event: WeekEvent) =>
    `${label(minutesOf(event.start))} – ${label(minutesOf(event.end))}`;

const from = computed(() => minutesOf(props.dayStarts));
const to = computed(() => minutesOf(props.dayEnds));
const span = computed(() => Math.max(to.value - from.value, 1));

/** `start` and `end` are what's drawn, cut to the hours (equal when the booking is wholly outside them); `line` its line in the cell. */
type Bar = { event: WeekEvent; start: number; end: number; line: number };
/** `booked` counts the cell's bookings: a hold (staff time) is drawn and read but is no one's booking. */
type Cell = { bars: Bar[]; lines: number; shortest: number; booked: number };
const cells = computed(() => {
    const map: Record<string, Cell> = {};

    for (const event of [...props.events].sort((a, b) =>
        a.start.localeCompare(b.start),
    )) {
        const start = Math.min(
            Math.max(minutesOf(event.start), from.value),
            to.value,
        );
        const end = Math.max(Math.min(minutesOf(event.end), to.value), start);
        const cell = (map[cellKey(event.resourceId, event.date)] ??= {
            bars: [],
            lines: 1,
            shortest: Infinity,
            booked: 0,
        });
        cell.bars.push({ event, start, end, line: 0 });
        cell.booked += event.variant === 'hold' ? 0 : 1;
        cell.shortest = Math.min(cell.shortest, end - start);
    }

    for (const cell of Object.values(map)) {
        cell.lines = stackLines(cell.bars);
    }

    return map;
});
const cellOf = (resourceId: string, date: string): Cell | undefined =>
    cells.value[cellKey(resourceId, date)];

// A day cell's track width in px, read on mount and on every resize (0 while unknown or hidden, when bars are drawn): every day's column is as wide.
const root = ref<HTMLElement | null>(null);
const track = ref(0);
const rem = ref(16);
let observer: ResizeObserver | undefined;
let measuring = 0;
const measure = () => {
    measuring = 0;
    track.value =
        root.value?.querySelector('[data-week-track]')?.getBoundingClientRect()
            .width ?? 0;
    rem.value =
        parseFloat(getComputedStyle(document.documentElement).fontSize) || 16;
};
onMounted(() => {
    measure();

    if (typeof ResizeObserver !== 'undefined' && root.value) {
        observer = new ResizeObserver(() => {
            measuring ||= requestAnimationFrame(measure);
        });
        observer.observe(root.value);
    }
});
onBeforeUnmount(() => {
    observer?.disconnect();
    cancelAnimationFrame(measuring);
});
/** Whether a cell shows its count: it has a booking and its shortest bar would be under 0.75rem. Holds alone stay bars. */
const counts = (cell: Cell) =>
    cell.booked > 0 &&
    track.value > 0 &&
    (track.value * cell.shortest) / span.value < 0.75 * rem.value;

const at = (minutes: number) =>
    `${((minutes - from.value) / span.value) * 100}%`;
const length = (bar: Bar) => `${((bar.end - bar.start) / span.value) * 100}%`;
const barLabel = (event: WeekEvent, resource: TimelineResource, day: WeekDay) =>
    [
        event.title,
        range(event),
        resource.title,
        `${day.weekday} ${day.label}`,
        state(event),
    ]
        .filter(Boolean)
        .join(', ');
/** The words after the rest: the event's own reason, else its variant's word. */
const state = (event: WeekEvent) =>
    event.reason || (event.variant ? VARIANT[event.variant] : null);

const resources = computed(() => props.groups.flatMap((g) => g.resources));
// A day's summary on the phone: its bookings counted (holds left out), else Unavailable when holds cover every room's hours, Day off, or Nothing booked.
const daySummary = (day: WeekDay, booked: number) => {
    if (booked) {
        return counted(booked, props.noun, locale);
    }

    const held = resources.value.every(
        (resource) =>
            freeStretches(
                (cellOf(resource.id, day.date)?.bars ?? [])
                    .filter((bar) => bar.event.variant === 'hold')
                    .map((bar): [number, number] => [bar.start, bar.end]),
                from.value,
                to.value,
            ).length === 0,
    );

    return held && resources.value.length
        ? 'Unavailable'
        : day.off
          ? 'Day off'
          : 'Nothing booked';
};
const agenda = computed(() =>
    props.days.map((day) => ({
        ...day,
        items: resources.value
            .flatMap((resource) =>
                (cellOf(resource.id, day.date)?.bars ?? []).map(
                    ({ event }) => ({ event, resource }),
                ),
            )
            .sort((a, b) => a.event.start.localeCompare(b.event.start)),
    })),
);
</script>

<template>
    <div ref="root" class="flex min-w-0 flex-col gap-3" data-resource-week>
        <div
            v-if="$slots.toolbar"
            class="flex min-w-0 flex-wrap items-center gap-2"
            data-week-toolbar
        >
            <slot name="toolbar" />
        </div>
        <div
            class="bg-card border-border overflow-x-auto rounded-xl border shadow-xs [--avatar-ring:var(--card)] max-md:hidden"
        >
            <table
                class="w-full min-w-[36rem] table-fixed border-collapse text-sm"
            >
                <caption class="sr-only">
                    {{
                        caption
                    }}
                </caption>
                <colgroup>
                    <col class="w-40" />
                    <col v-for="day in days" :key="day.date" />
                </colgroup>
                <thead>
                    <tr class="border-border border-b">
                        <th
                            scope="col"
                            class="bg-card text-muted-foreground sticky left-0 z-10 px-4 py-3 text-left align-top font-medium"
                        >
                            {{ resourceLabel }}
                        </th>
                        <th
                            v-for="day in days"
                            :key="day.date"
                            scope="col"
                            :class="[
                                'border-border border-l px-3 py-3 text-left align-top font-medium',
                                day.today
                                    ? 'bg-primary/5 text-foreground'
                                    : day.off
                                      ? 'bg-muted/60 text-muted-foreground'
                                      : 'text-muted-foreground',
                            ]"
                            :title="day.off ?? undefined"
                            :aria-current="day.today ? 'date' : undefined"
                        >
                            <ResourceBoardDay :day="day" :href="day.href" />
                        </th>
                    </tr>
                </thead>
                <tbody
                    v-for="group in groups"
                    :key="group.id"
                    class="[&:last-child>tr:last-child]:border-b-0"
                    data-week-group
                >
                    <tr class="border-border border-b">
                        <th
                            scope="colgroup"
                            :colspan="days.length + 1"
                            class="bg-muted/60 text-foreground px-4 py-1.5 text-left text-xs font-semibold"
                        >
                            {{ group.title }}
                            <span class="text-muted-foreground font-normal"
                                >· {{ group.resources.length }}</span
                            >
                        </th>
                    </tr>
                    <tr
                        v-for="resource in group.resources"
                        :key="resource.id"
                        class="border-border border-b"
                        :data-week-row="resource.id"
                    >
                        <th
                            scope="row"
                            class="bg-card text-foreground sticky left-0 z-10 px-4 py-2 text-left align-top font-medium"
                        >
                            <span class="block truncate">{{
                                resource.title
                            }}</span>
                            <span
                                v-if="resource.detail"
                                class="text-muted-foreground block truncate text-xs font-normal"
                                >{{ resource.detail }}</span
                            >
                        </th>
                        <td
                            v-for="day in days"
                            :key="day.date"
                            :class="[
                                'border-border border-l p-1.5 align-top',
                                day.today
                                    ? 'bg-primary/5'
                                    : day.off
                                      ? 'bg-muted/60'
                                      : '',
                            ]"
                            :data-week-cell="cellKey(resource.id, day.date)"
                            :data-week-counted="
                                (cellOf(resource.id, day.date) &&
                                    counts(cellOf(resource.id, day.date)!)) ||
                                undefined
                            "
                        >
                            <div
                                class="relative h-(--height) min-h-8"
                                :style="{
                                    '--height': `calc(${cellOf(resource.id, day.date)?.lines ?? 1} * 0.875rem + 0.25rem)`,
                                }"
                                data-week-track
                            >
                                <template
                                    v-for="cell in [
                                        cellOf(resource.id, day.date),
                                    ]"
                                    :key="day.date"
                                >
                                    <template v-if="cell">
                                        <span
                                            v-if="counts(cell)"
                                            class="bg-muted text-foreground inline-flex h-6 min-w-6 items-center justify-center rounded-md px-1.5 text-xs font-semibold tabular-nums"
                                            :title="
                                                counted(
                                                    cell.booked,
                                                    noun,
                                                    locale,
                                                )
                                            "
                                            aria-hidden="true"
                                            data-week-count
                                            >{{ cell.booked }}</span
                                        >
                                        <span v-if="cell.booked" class="sr-only"
                                            >{{
                                                counted(
                                                    cell.booked,
                                                    noun,
                                                    locale,
                                                )
                                            }}:</span
                                        >
                                        <ul
                                            role="list"
                                            :class="counts(cell) && 'sr-only'"
                                        >
                                            <li
                                                v-for="bar in cell.bars"
                                                :key="bar.event.id"
                                                :class="[
                                                    'absolute top-(--top) left-(--left) h-2.5 w-(--width) min-w-px rounded-xs border border-(--tone)',
                                                    bar.event.variant ===
                                                    'noShow'
                                                        ? 'border-dashed'
                                                        : bar.event.variant ===
                                                            'held'
                                                          ? 'bg-[repeating-linear-gradient(135deg,var(--tone)_0_3px,transparent_3px_6px)]'
                                                          : bar.event
                                                                  .variant ===
                                                              'hold'
                                                            ? 'bg-[repeating-linear-gradient(45deg,var(--tone)_0_2px,transparent_2px_4px)]'
                                                            : 'bg-(--tone)',
                                                ]"
                                                :style="{
                                                    '--tone': heatColour(
                                                        barTone(bar.event),
                                                    ),
                                                    '--top': `calc(${bar.line} * 0.875rem + 0.25rem)`,
                                                    '--left': at(bar.start),
                                                    '--width': length(bar),
                                                }"
                                                :title="
                                                    barLabel(
                                                        bar.event,
                                                        resource,
                                                        day,
                                                    )
                                                "
                                                :data-week-event="bar.event.id"
                                                :data-calendar-variant="
                                                    bar.event.variant ??
                                                    undefined
                                                "
                                            >
                                                <span class="sr-only">{{
                                                    barLabel(
                                                        bar.event,
                                                        resource,
                                                        day,
                                                    )
                                                }}</span>
                                            </li>
                                        </ul>
                                    </template>
                                </template>
                            </div>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
        <ol class="flex flex-col md:hidden" :aria-label="caption">
            <li
                v-for="day in agenda"
                :key="day.date"
                :class="[
                    'border-border border-b last:border-b-0',
                    day.items.length ? 'py-3' : 'py-2',
                ]"
                data-week-day
            >
                <h3
                    class="flex items-center gap-2 text-sm"
                    :aria-current="day.today ? 'date' : undefined"
                >
                    <Link
                        v-if="day.href"
                        :href="day.href"
                        class="text-link focus-visible:outline-ring rounded-sm font-semibold underline-offset-2 hover:underline focus-visible:outline-2 focus-visible:outline-offset-2"
                        >{{ day.weekday }}, {{ day.label }}</Link
                    >
                    <span
                        v-else
                        :class="[
                            'font-semibold',
                            day.today || day.items.length
                                ? 'text-foreground'
                                : 'text-muted-foreground',
                        ]"
                        >{{ day.weekday }}, {{ day.label }}</span
                    >
                    <Badge v-if="day.today" tone="info" data-board-today
                        >Today</Badge
                    >
                    <span
                        class="text-muted-foreground ml-auto text-xs"
                        data-week-summary
                        >{{
                            daySummary(
                                day,
                                day.items.filter(
                                    ({ event }) => event.variant !== 'hold',
                                ).length,
                            )
                        }}</span
                    >
                </h3>
                <ul
                    v-if="day.items.length"
                    role="list"
                    class="mt-2 flex flex-col gap-1.5"
                >
                    <li
                        v-for="{ event, resource } in day.items"
                        :key="event.id"
                        class="flex items-center gap-3 text-sm"
                        :data-week-item="event.id"
                    >
                        <span
                            class="text-muted-foreground w-32 shrink-0 text-xs tabular-nums"
                            >{{ range(event) }}</span
                        >
                        <span
                            :class="[
                                'min-w-0 flex-1 truncate rounded-sm border px-2 py-1 font-medium',
                                eventClass(event),
                            ]"
                            :data-calendar-variant="event.variant ?? undefined"
                            >{{ event.title
                            }}<span class="sr-only"
                                >, {{ resource.title
                                }}{{
                                    state(event) ? `, ${state(event)}` : ''
                                }}</span
                            ></span
                        >
                        <span
                            class="text-muted-foreground max-w-[35%] shrink-0 truncate text-xs"
                            aria-hidden="true"
                            >{{ resource.title }}</span
                        >
                    </li>
                </ul>
            </li>
        </ol>
    </div>
</template>
