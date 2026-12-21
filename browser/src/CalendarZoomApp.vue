<script setup lang="ts">
import FullCalendar from '@fullcalendar/vue3';
import '@fullcalendar/vue3/skeleton.css';
import MonthHeat from '@/components/Kit/Calendar/MonthHeat.vue';
import ResourceTimeline from '@/components/Kit/Calendar/ResourceTimeline.vue';
import ResourceWeek from '@/components/Kit/Calendar/ResourceWeek.vue';
import YearHeat from '@/components/Kit/Calendar/YearHeat.vue';
import type { HeatDay, HeatMonth, HeatWeek } from '@/components/Kit/Calendar/heat';
import type { TimelineEvent, TimelineGroup, WeekDay, WeekEvent } from '@/components/Kit/Calendar/resourceTimeline';
import PageGrid from '@/components/Kit/Layout/PageGrid.vue';
import SegmentLinks from '@/components/Kit/Layout/SegmentLinks.vue';
import Widget from '@/components/Kit/Layout/Widget.vue';

// The zoom views (?calendar-zoom&period=day|week|month|year, week by default; &dark under .dark; &sunday starts weeks on Sunday, Monday otherwise): a staff
// dashboard's calendar with a Day / Week / Month / Year switch (SegmentLinks), each link the same page with another period, as an app's server would send.
// This page stands in for the server: it does the date sums (weeks, padding, fills) the components never do. Today is Thu Dec 17, 2026. The week (Dec
// 14–20) puts three bookings in Studio on Thursday, one only 15 minutes (a count at any width), two overlapping 90-minute ones in the Board room on Wednesday
// (bars on two lines at 1280px, a count at 800px), and a day off on the weekend. Every day's URL is /calendar?period=day&date=… .
// &dashboard is the app's staff dashboard: a 111px pinned shell bar (--shell-top), a main-aside-wide PageGrid (7/5, a ~42rem main column at 1280px) whose
// main column holds today's rooms (a compact, fit, read-only ResourceTimeline with a 9rem room column), the week, the month and the year, each in a Widget
// card, and a tall aside.
// &slideover puts the same timeline in a 40rem panel instead of a Widget; &wide puts an ordinary read-only timeline in one full-width Widget. &holds adds
// staff holds to the week: Tuesday's cleaning in the Nook (no tone, its own reason) beside the lease, Friday's tear-down in the Loft alone (the no-show
// dropped), and Monday closed in every room for the whole day (the workshop dropped), so the days read 1 booking, Nothing booked and Unavailable.
const query = new URLSearchParams(window.location.search);
if (query.has('dark')) document.documentElement.classList.add('dark');
const period = query.get('period') ?? 'week';
const sunday = query.has('sunday');
const keep = [query.has('dark') && 'dark', sunday && 'sunday'].filter(Boolean).map((k) => `&${k}`).join('');
const periods = ['day', 'week', 'month', 'year'].map((key) => ({ key, label: key[0].toUpperCase() + key.slice(1), href: `?calendar-zoom&period=${key}${keep}` }));

const WD = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'];
const MON = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
const TODAY = '2026-12-17';
const iso = (d: Date) => d.toISOString().slice(0, 10);
const href = (date: string) => `/calendar?period=day&date=${date}`;
const first = sunday ? 0 : 1;
const weekdays = Array.from({ length: 7 }, (_, i) => WD[(first + i) % 7]);
/** A day's place in the week, 0 for the first weekday. */
const column = (d: Date) => (d.getUTCDay() - first + 7) % 7;
/** The made-up load: none on weekends, Dec 17 6 bookings at 40%, otherwise a spread over the five shades. */
const heat = (d: Date): HeatDay => {
    const date = iso(d);
    const weekend = d.getUTCDay() === 0 || d.getUTCDay() === 6;
    const n = Math.floor((Date.UTC(d.getUTCFullYear(), d.getUTCMonth(), d.getUTCDate()) - Date.UTC(2026, 0, 1)) / 864e5);
    const count = date === TODAY ? 6 : weekend ? 0 : (n * 7) % 11;
    const fill = date === TODAY ? 0.4 : count / 10;
    return {
        date, day: String(d.getUTCDate()), label: `${WD[d.getUTCDay()]} ${MON[d.getUTCMonth()]} ${d.getUTCDate()}`,
        count, fill: Math.min(fill, 1), href: href(date), today: date === TODAY,
        off: weekend ? `${WD[d.getUTCDay()]} isn't a work day.` : null,
        tone: fill >= 0.9 ? 'danger' : fill >= 0.7 ? 'warning' : null,
    };
};
/** The days from `from` to `to` in weeks of seven, padded with null before the first and after the last. */
const weeksOf = (from: Date, to: Date): HeatWeek[] => {
    const weeks: HeatWeek[] = [];
    let week: HeatWeek = Array(column(from)).fill(null);
    for (const d = new Date(from); d <= to; d.setUTCDate(d.getUTCDate() + 1)) {
        week.push(heat(new Date(d)));
        if (week.length === 7) { weeks.push(week); week = []; }
    }
    if (week.length) weeks.push([...week, ...Array(7 - week.length).fill(null)]);
    return weeks;
};
const month = weeksOf(new Date(Date.UTC(2026, 11, 1)), new Date(Date.UTC(2026, 11, 31)));
const year = weeksOf(new Date(Date.UTC(2026, 0, 1)), new Date(Date.UTC(2026, 11, 31)));
const months: HeatMonth[] = MON.map((label, m) => ({ label, week: year.findIndex((w) => w.some((d) => d?.date === iso(new Date(Date.UTC(2026, m, 1))))) }));

const groups: TimelineGroup[] = [
    { id: 'f1', title: 'Main floor', resources: [
        { id: 'studio', title: 'Studio', detail: '20 people' },
        { id: 'board', title: 'Board room', detail: '10 people' },
        { id: 'pod', title: 'Phone pod' },
    ] },
    { id: 'f2', title: 'Second floor', resources: [
        { id: 'loft', title: 'Loft', detail: '12 people' },
        { id: 'nook', title: 'Nook' },
    ] },
];
const weekStart = sunday ? new Date(Date.UTC(2026, 11, 13)) : new Date(Date.UTC(2026, 11, 14));
const days: WeekDay[] = Array.from({ length: 7 }, (_, i) => {
    const d = new Date(weekStart); d.setUTCDate(d.getUTCDate() + i);
    const h = heat(d);
    return { date: h.date, weekday: WD[d.getUTCDay()], label: `${MON[d.getUTCMonth()]} ${d.getUTCDate()}`, today: h.today ?? false, off: h.off, href: h.href };
});
const holds = query.has('holds');
const events: WeekEvent[] = [
    { id: 'w1', title: 'Workshop', date: '2026-12-14', start: '09:00', end: '12:00', resourceId: 'studio' },
    { id: 'w2', title: 'Desk hold', date: '2026-12-17', start: '09:00', end: '09:15', resourceId: 'studio', tone: 'purple' },
    { id: 'w3', title: 'Team sync', date: '2026-12-17', start: '10:00', end: '12:00', resourceId: 'studio' },
    { id: 'w4', title: 'Interview', date: '2026-12-17', start: '13:00', end: '15:00', resourceId: 'studio', tone: 'teal' },
    { id: 'w5', title: 'Lease', date: '2026-12-15', start: '12:00', end: '18:00', resourceId: 'board', tone: 'slate' },
    { id: 'w6', title: 'Board prep', date: '2026-12-16', start: '09:00', end: '10:30', resourceId: 'board', tone: 'primary' },
    { id: 'w7', title: 'Investor call', date: '2026-12-16', start: '09:30', end: '11:00', resourceId: 'board', tone: 'orange' },
    { id: 'w8', title: 'Pending call', date: '2026-12-17', start: '11:00', end: '13:00', resourceId: 'pod', tone: 'warning', variant: 'held' },
    { id: 'w9', title: 'Training', date: '2026-12-17', start: '08:00', end: '18:00', resourceId: 'loft', tone: 'primary' },
    { id: 'w10', title: 'Missed demo', date: '2026-12-18', start: '14:00', end: '16:00', resourceId: 'nook', variant: 'noShow' },
    ...(holds ? [
        ...groups.flatMap((g) => g.resources).map((r) => ({ id: `c-${r.id}`, title: 'Closed', date: '2026-12-14', start: '08:00', end: '18:00', resourceId: r.id, variant: 'hold' as const })),
        { id: 'w11', title: 'Cleaning', date: '2026-12-15', start: '08:00', end: '09:30', resourceId: 'nook', variant: 'hold' as const, reason: 'Closed for cleaning' },
        { id: 'w12', title: 'Tear-down', date: '2026-12-18', start: '15:00', end: '18:00', resourceId: 'loft', variant: 'hold' as const },
    ] : []),
].filter((e) => !(holds && (e.id === 'w1' || e.id === 'w10')));
const dayEvents: TimelineEvent[] = events.filter((e) => e.date === TODAY).map(({ date: _, ...e }) => ({ ...e, extendedProps: {} }));
</script>
<template>
    <div v-if="query.has('dashboard')" class="bg-background text-foreground min-h-[300vh] [--shell-top:111px]">
        <header class="bg-card border-border sticky top-0 z-30 h-[111px] border-b px-6 py-4" data-shell-top><h1 class="text-xl font-semibold">Dashboard</h1></header>
        <main class="mx-auto max-w-7xl p-6">
            <div v-if="query.has('slideover')" class="border-border bg-card ml-auto w-full max-w-[40rem] rounded-xl border p-6" data-zoom-frame>
                <ResourceTimeline :full-calendar="FullCalendar" :date="TODAY" day-starts="08:00" day-ends="18:00" :groups="groups" :events="dayEvents" caption="Rooms on Thursday, Dec 17" hide-title compact fit read-only resource-width="9rem" />
            </div>
            <Widget v-else-if="query.has('wide')" :widget="{ key: 'rooms', title: 'Rooms today' }" data-zoom-frame>
                <ResourceTimeline :full-calendar="FullCalendar" :date="TODAY" day-starts="08:00" day-ends="18:00" :groups="groups" :events="dayEvents" caption="Rooms on Thursday, Dec 17" hide-title read-only />
            </Widget>
            <PageGrid v-else preset="main-aside-wide">
                <div class="grid min-w-0 content-start gap-6" data-zoom-frame>
                    <Widget :widget="{ key: 'rooms', title: 'Rooms today' }">
                        <ResourceTimeline :full-calendar="FullCalendar" :date="TODAY" day-starts="08:00" day-ends="18:00" :groups="groups" :events="dayEvents" caption="Rooms on Thursday, Dec 17" hide-title compact fit read-only resource-width="9rem" />
                    </Widget>
                    <Widget :widget="{ key: 'week', title: 'This week' }">
                        <ResourceWeek :caption="`Rooms, week of ${days[0].label}`" :groups="groups" :days="days" :events="events" day-starts="08:00" day-ends="18:00" />
                    </Widget>
                    <Widget :widget="{ key: 'month', title: 'December' }">
                        <MonthHeat caption="Bookings by day, December 2026" :weekdays="weekdays" :weeks="month" />
                    </Widget>
                    <Widget :widget="{ key: 'year', title: '2026' }">
                        <YearHeat caption="Bookings by day, 2026" :weekdays="weekdays" :weeks="year" :months="months" />
                    </Widget>
                </div>
                <Widget :widget="{ key: 'notes', title: 'Front desk' }"><p class="text-muted-foreground h-[60rem] p-6 text-sm">Notes for the day.</p></Widget>
            </PageGrid>
        </main>
    </div>
    <div v-else class="bg-background text-foreground min-h-screen">
        <main class="mx-auto grid max-w-6xl content-start gap-6 p-4 sm:p-8">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <h1 class="text-xl font-semibold">Bookings</h1>
                <SegmentLinks :segments="periods" :current="period" label="Period" appearance="neutral" />
            </div>
            <ResourceTimeline v-if="period === 'day'" :full-calendar="FullCalendar" :date="TODAY" day-starts="08:00" day-ends="18:00" :groups="groups" :events="dayEvents" caption="Rooms on Thursday, Dec 17" read-only />
            <section v-else-if="period === 'week'" aria-labelledby="week-title" class="grid gap-3">
                <h2 id="week-title" class="text-base font-semibold">Week of {{ days[0].label }}</h2>
                <ResourceWeek :caption="`Rooms, week of ${days[0].label}`" :groups="groups" :days="days" :events="events" day-starts="08:00" day-ends="18:00" />
            </section>
            <section v-else-if="period === 'month'" aria-labelledby="month-title" class="grid gap-3">
                <h2 id="month-title" class="text-base font-semibold">December 2026</h2>
                <MonthHeat caption="Bookings by day, December 2026" :weekdays="weekdays" :weeks="month" />
            </section>
            <section v-else aria-labelledby="year-title" class="grid gap-3">
                <h2 id="year-title" class="text-base font-semibold">2026</h2>
                <YearHeat caption="Bookings by day, 2026" :weekdays="weekdays" :weeks="year" :months="months" />
            </section>
        </main>
    </div>
</template>
