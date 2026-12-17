<script setup lang="ts">
import FullCalendar from '@fullcalendar/vue3';
import '@fullcalendar/vue3/skeleton.css';
import ResourceTimeline from '@/components/Kit/Calendar/ResourceTimeline.vue';
import TimelineSwatch from '@/components/Kit/Calendar/TimelineSwatch.vue';
import type { TimelineBlock, TimelineEvent, TimelineGroup, TimelineMove, TimelineMoveCheck, TimelineSlot } from '@/components/Kit/Calendar/resourceTimeline';
import type { CalendarOpen } from '@/components/Kit/Calendar/calendar';

// ResourceTimeline (?resource-timeline, &dark under .dark, &read-only, &hide-title, &toolbar for a page's own controls): two floors of rooms over Thu Dec 10, 2026, 8 am to 6 pm in America/Toronto, the
// host's FullCalendar passed in. Studio's booking blocks the Board room, which is part of it. beforeMove refuses any move into the Board room and warns for a
// move past 5 pm. &long-day runs it 7 am to 11 pm (16 hours) with a 90-minute booking whose holder has a long name; &modal puts it in an 80rem box with a
// modal's padding (Modal size="full"), &slideover in a 40rem one; &fit, &compact (with a 9rem room column, read-only) pass those props; &long-names adds two rooms whose names differ only at the end; &single shows one floor with one room, Studio. &booked adds a 60-minute "Booked" in the Phone pod and a 9rem room column, so with &long-day&fit at 1024px its bar is 51px, narrower than the word. &clipped adds Studio's gala (primary), which runs past 6 pm, the pod's setup, which starts before 8 am, and a primary no-show. &overlaps adds two bookings over Studio's team sync (three at 9:45), one over the Loft's workshop at 2:30 pm, and a desk shift in the Nook, the last row, that runs past day-ends. &holds adds staff holds that block a room: the Nook's cleaning (no tone, so slate; never moved; read with
// its own reason, "Closed for cleaning") and the Loft's prep in warning right after the held workshop in warning, with a legend of TimelineSwatch keys above
// and the phone list's free-stretch button reading "Reserve". Every emitted move, create and open is logged to window.kitTimelineLog and nothing saves, so a bar stays put.
const query = new URLSearchParams(window.location.search);
if (query.has('dark')) document.documentElement.classList.add('dark');
type Logged = { move: TimelineMove } | { create: TimelineSlot } | { open: { id: string; button: number; ctrl: boolean } };
const log: Logged[] = [];
(window as unknown as { kitTimelineLog: Logged[] }).kitTimelineLog = log;
const groups: TimelineGroup[] = query.has('single') ? [
    { id: 'f1', title: 'Main floor', resources: [{ id: 'studio', title: 'Studio', detail: '20 people · combined' }] },
] : [
    { id: 'f1', title: 'Main floor', resources: [
        { id: 'studio', title: 'Studio', detail: '20 people · combined' },
        { id: 'board', title: 'Board room', detail: '10 people' },
        { id: 'pod', title: 'Phone pod', detail: '1 person' },
    ] },
    { id: 'f2', title: 'Second floor', resources: [
        { id: 'loft', title: 'Loft', detail: '12 people' },
        { id: 'nook', title: 'Nook', detail: '4 people' },
        ...(query.has('long-names') ? [
            { id: 'pt3', title: 'Part-time Coworking Desk 3', detail: '1 person' },
            { id: 'pt4', title: 'Part-time Coworking Desk 4', detail: '1 person' },
        ] : []),
    ] },
];
const events: TimelineEvent<{ holder: string }>[] = [
    { id: 'b1', title: 'Team sync', start: '09:00', end: '10:00', resourceId: 'studio', extendedProps: { holder: 'Ada' } },
    { id: 'b2', title: 'Interview', start: '11:00', end: '12:30', resourceId: 'pod', tone: 'purple', extendedProps: { holder: 'Ben' } },
    { id: 'b3', title: 'Pending workshop', start: '13:00', end: '15:00', resourceId: 'loft', variant: 'held', tone: 'warning', extendedProps: { holder: 'Cy' } },
    { id: 'b4', title: 'Missed call', start: '10:00', end: '10:30', resourceId: 'nook', variant: 'noShow', extendedProps: { holder: 'Di' } },
    { id: 'b5', title: 'Lease', start: '12:00', end: '18:00', resourceId: 'board', editable: false, tone: 'slate', extendedProps: { holder: 'Ed' } },
    ...(query.has('long-day') ? [
        { id: 'b9', title: 'Pi Reyes (Pi-Valencia Studio)', start: '10:30', end: '12:00', resourceId: 'loft', tone: 'teal' as const, extendedProps: { holder: 'Pi' } },
    ] : []),
    ...(query.has('booked') ? [
        { id: 'b10', title: 'Booked', start: '15:00', end: '16:00', resourceId: 'pod', tone: 'teal' as const, extendedProps: { holder: 'Mo' } },
    ] : []),
    ...(query.has('clipped') ? [
        { id: 'b6', title: 'Gala', start: '17:00', end: '21:00', resourceId: 'studio', tone: 'primary' as const, extendedProps: { holder: 'Fay' } },
        { id: 'b7', title: 'Early setup', start: '07:00', end: '08:30', resourceId: 'pod', tone: 'teal' as const, extendedProps: { holder: 'Gus' } },
        { id: 'b8', title: 'Missed demo', start: '15:00', end: '16:00', resourceId: 'nook', tone: 'primary' as const, variant: 'noShow' as const, extendedProps: { holder: 'Hal' } },
    ] : []),
    ...(query.has('holds') ? [
        { id: 'h1', title: 'Cleaning', start: '08:00', end: '09:30', resourceId: 'nook', variant: 'hold' as const, reason: 'Closed for cleaning', editable: false, extendedProps: { holder: 'Staff' } },
        { id: 'h2', title: 'Prep', start: '15:00', end: '16:30', resourceId: 'loft', tone: 'warning' as const, variant: 'hold' as const, extendedProps: { holder: 'Staff' } },
    ] : []),
    ...(query.has('overlaps') ? [
        { id: 'o1', title: 'Walk-in', start: '09:30', end: '11:00', resourceId: 'studio', tone: 'teal' as const, extendedProps: { holder: 'Ivy' } },
        { id: 'o2', title: 'Desk hold', start: '09:45', end: '10:15', resourceId: 'studio', tone: 'purple' as const, extendedProps: { holder: 'Jo' } },
        { id: 'o3', title: 'Desk cover', start: '14:00', end: '16:00', resourceId: 'loft', tone: 'primary' as const, extendedProps: { holder: 'Kai' } },
        { id: 'o4', title: 'Late desk shift', start: '17:30', end: '23:30', resourceId: 'nook', tone: 'primary' as const, extendedProps: { holder: 'Lu' } },
    ] : []),
];
const blocked: TimelineBlock[] = [{ resourceId: 'board', start: '09:00', end: '10:00', label: 'Blocked by Studio' }];
const beforeMove = async (move: TimelineMove): Promise<TimelineMoveCheck> => {
    if (move.to.resourceId === 'board') return { refuse: 'The Board room is leased.' };
    if (move.to.end > '17:00') return { warn: 'That runs past the 5 pm close of the front desk.' };
};
const opened = (open: CalendarOpen<{ holder: string }>) => log.push({ open: { id: open.id, button: open.jsEvent.button, ctrl: open.jsEvent.ctrlKey } });
</script>
<template>
    <div class="bg-background text-foreground min-h-screen">
        <main :class="['mx-auto grid content-start gap-6 p-4 sm:p-8', query.has('modal') ? 'max-w-[90rem]' : 'max-w-6xl']">
            <h1 class="text-xl font-semibold">Rooms</h1>
            <ul v-if="query.has('holds')" class="text-muted-foreground flex flex-wrap gap-x-5 gap-y-2 text-sm" aria-label="Key" data-timeline-legend>
                <li class="flex items-center gap-2"><TimelineSwatch />Booking</li>
                <li class="flex items-center gap-2"><TimelineSwatch tone="warning" variant="held" />Held, awaiting payment</li>
                <li class="flex items-center gap-2"><TimelineSwatch variant="hold" />Room unavailable</li>
                <li class="flex items-center gap-2"><TimelineSwatch tone="warning" variant="hold" />Prep (warning)</li>
                <li class="flex items-center gap-2"><TimelineSwatch variant="noShow" />No-show</li>
            </ul>
            <div :class="query.has('modal') ? 'border-border w-full max-w-7xl min-w-0 rounded-xl border p-6' : query.has('slideover') ? 'border-border w-full max-w-[40rem] min-w-0 rounded-xl border p-6' : 'contents'" data-timeline-frame>
            <ResourceTimeline
                :full-calendar="FullCalendar"
                date="2026-12-10"
                :day-starts="query.has('long-day') ? '07:00' : '08:00'"
                :day-ends="query.has('long-day') ? '23:00' : '18:00'"
                :step-minutes="15"
                :groups="groups"
                :events="events"
                :blocked="blocked"
                time-zone="America/Toronto"
                caption="Rooms on Thursday, Dec 10"
                :hide-title="query.has('hide-title')"
                :can-create="!query.has('read-only') && !query.has('compact')"
                :create-label="query.has('holds') ? 'Reserve' : undefined"
                :read-only="query.has('read-only') || query.has('compact')"
                :fit="query.has('fit')"
                :compact="query.has('compact')"
                :resource-width="query.has('compact') || query.has('booked') ? '9rem' : undefined"
                :before-move="beforeMove"
                @move="(move) => log.push({ move })"
                @create="(create) => log.push({ create })"
                @open="opened"
            >
                <template v-if="query.has('toolbar')" #toolbar>
                    <button v-for="control in ['Previous day', 'Today', 'Next day', 'All floors', 'New booking']" :key="control" type="button" class="border-border text-foreground rounded-md border px-3 py-1.5 text-sm whitespace-nowrap">
                        {{ control }}
                    </button>
                </template>
            </ResourceTimeline>
            </div>
        </main>
    </div>
</template>
