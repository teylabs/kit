<script setup lang="ts">
import FullCalendar from '@fullcalendar/vue3';
import '@fullcalendar/vue3/skeleton.css';
import { ref } from 'vue';
import ButtonGroup from '@/components/Kit/Action/ButtonGroup.vue';
import ResourceBoard from '@/components/Kit/Calendar/ResourceBoard.vue';
import Button from '@/components/Kit/Form/Button.vue';
import type { BoardDay, BoardEvent, BoardMove, BoardMoveCheck, BoardResource } from '@/components/Kit/Calendar/resourceBoard';

// ResourceBoard (?resource-board, &dark under .dark, &read-only): three crews and a quiet "No crew" row over a work week with a day off, the host's
// FullCalendar passed in. beforeMove refuses any move onto Saturday and warns for a move onto South crew; every emitted move is logged to
// window.kitBoardLog and nothing saves, so a card stays put. slotBadge notes the weather on Wednesday's cells. &one keeps North crew alone (no colour edge).
// #toolbar holds the week's Previous/Next buttons beside FullCalendar's title.
const query = new URLSearchParams(window.location.search);
if (query.has('dark')) document.documentElement.classList.add('dark');
const log: BoardMove[] = [];
(window as unknown as { kitBoardLog: BoardMove[] }).kitBoardLog = log;
const crews: BoardResource[] = [
    { id: 'north', title: 'North crew', colour: '#2563eb' },
    { id: 'south', title: 'South crew', colour: '#16a34a' },
    { id: 'east', title: 'East crew' },
    { id: 'none', title: 'No crew', quiet: true },
];
const resources = query.has('one') ? crews.slice(0, 1) : crews;
const days: BoardDay[] = [
    { date: '2026-12-07', weekday: 'Mon', label: 'Dec 7', today: false },
    { date: '2026-12-08', weekday: 'Tue', label: 'Dec 8', today: false },
    { date: '2026-12-09', weekday: 'Wed', label: 'Dec 9', today: false },
    { date: '2026-12-10', weekday: 'Thu', label: 'Dec 10', today: true },
    { date: '2026-12-11', weekday: 'Fri', label: 'Dec 11', today: false },
    { date: '2026-12-12', weekday: 'Sat', label: 'Dec 12', today: false, off: "Saturday isn't one of your work days." },
];
const jobs: BoardEvent<{ address: string }>[] = [
    { id: 'j1', title: 'Roof repair', start: '2026-12-07', resourceId: 'north', extendedProps: { address: '12 Elm St' } },
    { id: 'j2', title: 'Gutter clean', start: '2026-12-08', resourceId: 'south', extendedProps: { address: '4 Bay Rd' } },
    { id: 'j3', title: 'Deck stain', start: '2026-12-10', resourceId: 'east', extendedProps: { address: '88 Hill Ave' } },
    { id: 'j4', title: 'Quote visit', start: '2026-12-09', resourceId: 'none', extendedProps: { address: '3 Pine Ct' } },
];
const events = ref(jobs.filter((job) => resources.some((r) => r.id === job.resourceId)));
const beforeMove = async (move: BoardMove): Promise<BoardMoveCheck> => {
    if (move.to.date === '2026-12-12') return { refuse: 'Saturday is a day off.' };
    if (move.to.resourceId === 'south') return { warn: 'South crew is already full that day.' };
};
const slotBadge = (_resource: string, date: string) => (date === '2026-12-09' ? { label: 'Rain', tone: 'info' as const } : null);
</script>
<template>
    <div class="bg-background text-foreground min-h-screen">
        <main class="mx-auto grid max-w-6xl content-start gap-6 p-4 sm:p-8">
            <h1 class="text-xl font-semibold">Schedule</h1>
            <ResourceBoard
                :full-calendar="FullCalendar"
                caption="Crews by day, Dec 7 to 12"
                resource-label="Crew"
                :resources="resources"
                :days="days"
                :events="events"
                :before-move="beforeMove"
                :slot-badge="slotBadge"
                :read-only="query.has('read-only')"
                @move="(move) => log.push(move)"
            >
                <template #event="{ event }">
                    <div class="grid gap-0.5 p-2 pr-9 text-sm">
                        <span class="font-medium">{{ event.title }}</span>
                        <span class="text-muted-foreground text-xs">{{ event.extendedProps.address }}</span>
                    </div>
                </template>
                <template #empty></template>
                <template #toolbar>
                    <ButtonGroup>
                        <Button variant="outline">Previous week</Button>
                        <Button variant="outline">Next week</Button>
                    </ButtonGroup>
                </template>
            </ResourceBoard>
        </main>
    </div>
</template>
