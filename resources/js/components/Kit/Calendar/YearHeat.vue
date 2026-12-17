<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { computed, nextTick, onMounted, ref, useId, watch } from 'vue';
import { viewerLocale } from '@/components/Kit/Data/useTimezone';
import type { Tone } from '@/components/Kit/Feedback/tones';
import {
    BOOKINGS,
    heatColour,
    heatLevel,
    heatName,
    type HeatDay,
    type HeatMonth,
    type HeatNoun,
    type HeatWeek,
} from './heat';

/*
 * A year of days as a heat map, read-only (docs/calendar.md › YearHeat): the server's weeks as columns, each day a square shaded by how full it is (five
 * shades, a legend under the grid), months labelled over the column they start in. Every square links to its day's URL, named in full ("Thu Dec 17:
 * 6 bookings, 40% full"). One tab stop: a roving tabindex on today (else the first day), the arrow keys move a day (↑ ↓) or a week (← →), Home and End
 * go to the first and last day, Enter follows the link. From md a square may shrink to 0.5rem, so a whole year (53 weeks) fits a ~38rem box, a dashboard's
 * 42rem column with room to spare; below md it keeps 0.75rem and the grid scrolls sideways in its own box, today scrolled into view.
 */
const props = withDefaults(
    defineProps<{
        caption: string;
        /** The row labels, from the week's first day; every second one is shown, as on GitHub. */
        weekdays: string[];
        weeks: HeatWeek[];
        months: HeatMonth[];
        noun?: HeatNoun;
        /** The scale's colour: a kit tone, or the theme's primary (the default). */
        tone?: Tone | 'primary' | null;
    }>(),
    { noun: () => BOOKINGS, tone: null },
);
const locale = viewerLocale();
const hint = useId();

/** Each day with its column and row. */
const cells = computed(() =>
    props.weeks.flatMap((week, w) =>
        week.flatMap((day, d) => (day ? [{ day, w, d }] : [])),
    ),
);
const active = ref('');
const reset = () => {
    const list = cells.value;

    if (!list.some((c) => c.day.date === active.value)) {
        active.value =
            (list.find((c) => c.day.today) ?? list[0])?.day.date ?? '';
    }
};
watch(cells, reset, { immediate: true });

const SHARE = [0, 30, 55, 80, 100];
const shade = (level: number) =>
    level
        ? `color-mix(in oklab, ${heatColour(props.tone)} ${SHARE[level]}%, var(--card))`
        : 'var(--muted)';
const LEGEND = [
    'Nothing booked',
    'Under 25% full',
    '25 to 49% full',
    '50 to 74% full',
    '75% full and up',
];

const box = ref<HTMLElement | null>(null);
const squareOf = (date: string) =>
    box.value?.querySelector<HTMLElement>(`[data-year-day="${date}"]`) ?? null;
const go = async (date: string | undefined) => {
    if (!date) {
        return;
    }

    active.value = date;
    await nextTick();
    squareOf(date)?.focus();
};
const key = (event: KeyboardEvent, at: number) => {
    const list = cells.value;
    const { w, d } = list[at];
    const sameRow = (dw: number) => props.weeks[w + dw]?.[d]?.date;
    const moves: Record<string, string | undefined> = {
        ArrowUp: list[at - 1]?.day.date,
        ArrowDown: list[at + 1]?.day.date,
        ArrowLeft: sameRow(-1),
        ArrowRight: sameRow(1),
        Home: list[0]?.day.date,
        End: list[list.length - 1]?.day.date,
    };

    // A move off the year's edge (or onto a padded square) stays put, and still keeps the key from scrolling the page.
    if (Object.hasOwn(moves, event.key)) {
        event.preventDefault();
        void go(moves[event.key]);
    }
};

// Today (else the active day) in view when the grid scrolls sideways.
onMounted(() => {
    const square = squareOf(active.value);

    if (box.value && square && box.value.scrollWidth > box.value.clientWidth) {
        box.value.scrollLeft = square.offsetLeft - box.value.clientWidth / 2;
    }
});

const label = (day: HeatDay) => heatName(day, props.noun, locale);
</script>

<template>
    <div class="flex min-w-0 flex-col gap-2" data-year-heat>
        <div
            ref="box"
            class="overflow-x-auto pb-1"
            role="group"
            :aria-label="caption"
            :aria-describedby="hint"
        >
            <p :id="hint" class="sr-only">
                Arrow keys move a day or a week; Home and End go to the first
                and last day.
            </p>
            <div
                class="relative grid min-w-max grid-cols-[auto_repeat(var(--weeks),minmax(0.75rem,1fr))] gap-0.75 md:min-w-0 md:grid-cols-[auto_repeat(var(--weeks),minmax(0.5rem,1fr))]"
                :style="{ '--weeks': weeks.length }"
                data-year-grid
            >
                <span
                    v-for="month in months"
                    :key="month.week"
                    class="text-muted-foreground col-start-(--col) row-start-1 pb-1 text-xs whitespace-nowrap"
                    :style="{ '--col': month.week + 2 }"
                    aria-hidden="true"
                    data-year-month
                    >{{ month.label }}</span
                >
                <span
                    v-for="(weekday, d) in weekdays"
                    :key="weekday"
                    class="text-muted-foreground col-start-1 row-start-(--row) self-center pr-2 text-xs leading-none"
                    :style="{ '--row': d + 2 }"
                    aria-hidden="true"
                    >{{ d % 2 === 1 ? weekday : '' }}</span
                >
                <Link
                    v-for="({ day, w, d }, at) in cells"
                    :key="day.date"
                    :href="day.href"
                    :tabindex="day.date === active ? 0 : -1"
                    :aria-label="label(day)"
                    :aria-current="day.today ? 'date' : undefined"
                    :title="label(day)"
                    :class="[
                        'focus-visible:outline-ring col-start-(--col) row-start-(--row) block aspect-square rounded-xs border border-black/10 bg-(--shade) focus-visible:outline-2 focus-visible:outline-offset-1 dark:border-white/10',
                        day.today && 'outline-foreground outline-1',
                    ]"
                    :style="{
                        '--col': w + 2,
                        '--row': d + 2,
                        '--shade': shade(heatLevel(day)),
                    }"
                    :data-year-day="day.date"
                    :data-level="heatLevel(day)"
                    @keydown="key($event, at)"
                    @focus="active = day.date"
                />
            </div>
        </div>
        <div
            class="text-muted-foreground flex items-center justify-end gap-1 text-xs"
            data-year-legend
        >
            <p class="sr-only">
                Shades, from lightest: {{ LEGEND.join('; ').toLowerCase() }}.
            </p>
            <span aria-hidden="true">Less</span>
            <span
                v-for="(name, level) in LEGEND"
                :key="level"
                class="size-3 rounded-xs border border-black/10 bg-(--shade) dark:border-white/10"
                :style="{ '--shade': shade(level) }"
                :title="name"
                aria-hidden="true"
                :data-legend-level="level"
            />
            <span aria-hidden="true">More</span>
        </div>
    </div>
</template>
