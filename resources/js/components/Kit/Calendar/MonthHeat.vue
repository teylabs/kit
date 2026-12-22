<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { viewerLocale } from '@/components/Kit/Data/useTimezone';
import {
    BOOKINGS,
    counted,
    heatColour,
    heatName,
    heatSummary,
    percent,
    type HeatNoun,
    type HeatWeek,
} from './heat';

/*
 * A month of days, read-only (docs/calendar.md › MonthHeat): the server's weeks as rows, in the order of its `weekdays` (so the week starts where the
 * location's does), each day a link to its URL with its count and a meter of how full it is. An empty day reads Nothing booked (Day off when off), on two
 * lines in a narrow card (a dashboard column's ~5.5rem), never cut.
 * Below md, the same days as a list.
 */
withDefaults(
    defineProps<{
        caption: string;
        /** The column headings, from the week's first day: ['Mon', 'Tue', …] or ['Sun', 'Mon', …]. */
        weekdays: string[];
        weeks: HeatWeek[];
        noun?: HeatNoun;
    }>(),
    { noun: () => BOOKINGS },
);
const locale = viewerLocale();
</script>

<template>
    <div class="flex min-w-0 flex-col" data-month-heat>
        <table class="w-full table-fixed border-collapse text-sm max-md:hidden">
            <caption class="sr-only">
                {{
                    caption
                }}
            </caption>
            <thead>
                <tr>
                    <th
                        v-for="weekday in weekdays"
                        :key="weekday"
                        scope="col"
                        class="text-muted-foreground px-2 pb-2 text-left text-xs font-medium"
                    >
                        {{ weekday }}
                    </th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="(week, w) in weeks" :key="w">
                    <td
                        v-for="(day, d) in week"
                        :key="day?.date ?? `pad-${w}-${d}`"
                        class="p-0.5 align-top"
                    >
                        <Link
                            v-if="day"
                            :href="day.href"
                            :aria-current="day.today ? 'date' : undefined"
                            :class="[
                                'border-border hover:border-ring focus-visible:outline-ring relative flex min-h-24 flex-col gap-1 rounded-lg border p-2 focus-visible:outline-2 focus-visible:outline-offset-2',
                                day.off && !day.count
                                    ? 'bg-muted/60'
                                    : 'bg-card',
                                day.today && 'ring-primary ring-1',
                            ]"
                            :aria-label="`${day.day}, ${heatName(day, noun, locale)}`"
                            :data-month-day="day.date"
                            :data-month-empty="!day.count || undefined"
                        >
                            <!-- Named by what it shows first, then in full ("17, Thu Dec 17: 6 bookings, 40% full"), so the name starts with the visible label. The percent comes after the count in the DOM (drawn top right), so the visible words, spaced, read in the name's order (WCAG 2.5.3). -->
                            <span
                                :class="[
                                    'grid size-6 place-items-center rounded-full text-sm tabular-nums',
                                    day.today
                                        ? 'bg-primary text-primary-foreground font-semibold'
                                        : 'text-foreground font-medium',
                                ]"
                                >{{ day.day }}</span
                            >
                            {{ ' ' }}
                            <span
                                :class="[
                                    'mt-auto text-xs leading-tight',
                                    day.count
                                        ? 'text-foreground font-medium'
                                        : 'text-muted-foreground',
                                ]"
                                data-month-summary
                                >{{
                                    day.count
                                        ? counted(day.count, noun, locale)
                                        : heatSummary(day, noun, locale)
                                }}</span
                            >
                            {{ ' ' }}
                            <span
                                v-if="day.count"
                                class="text-muted-foreground absolute top-3 right-2 text-xs tabular-nums"
                                >{{ percent(day.fill) }}%</span
                            >
                            <span
                                class="bg-muted block h-1.5 overflow-hidden rounded-full"
                                aria-hidden="true"
                            >
                                <span
                                    class="block h-full w-(--fill) rounded-full bg-(--tone)"
                                    :style="{
                                        '--fill': `${percent(day.fill)}%`,
                                        '--tone': heatColour(day.tone),
                                    }"
                                    data-month-fill
                                />
                            </span>
                        </Link>
                    </td>
                </tr>
            </tbody>
        </table>
        <ol class="flex flex-col md:hidden" :aria-label="caption">
            <template v-for="week in weeks">
                <template v-for="day in week" :key="day?.date">
                    <li
                        v-if="day"
                        class="border-border border-b last:border-b-0"
                        data-month-item
                    >
                        <Link
                            :href="day.href"
                            :aria-label="heatName(day, noun, locale)"
                            :aria-current="day.today ? 'date' : undefined"
                            class="focus-visible:outline-ring flex min-h-11 items-center gap-3 rounded-sm px-2 py-2 focus-visible:outline-2 focus-visible:-outline-offset-2"
                            :data-month-day="day.date"
                        >
                            <span
                                :class="[
                                    'w-28 shrink-0 text-sm',
                                    day.today
                                        ? 'text-foreground font-semibold'
                                        : day.count
                                          ? 'text-foreground font-medium'
                                          : 'text-muted-foreground',
                                ]"
                                >{{ day.label }}</span
                            >
                            {{ ' ' }}
                            <span
                                class="bg-muted block h-1.5 min-w-0 flex-1 overflow-hidden rounded-full"
                                aria-hidden="true"
                            >
                                <span
                                    class="block h-full w-(--fill) rounded-full bg-(--tone)"
                                    :style="{
                                        '--fill': `${percent(day.fill)}%`,
                                        '--tone': heatColour(day.tone),
                                    }"
                                />
                            </span>
                            <span
                                class="text-muted-foreground w-36 shrink-0 text-right text-xs tabular-nums"
                                >{{ heatSummary(day, noun, locale) }}</span
                            >
                        </Link>
                    </li>
                </template>
            </template>
        </ol>
    </div>
</template>
