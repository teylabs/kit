<script setup lang="ts">
import FullCalendar from '@fullcalendar/vue3';
import dayGridPlugin from '@fullcalendar/vue3/daygrid';
import interactionPlugin from '@fullcalendar/vue3/interaction';
import listPlugin from '@fullcalendar/vue3/list';
import timeGridPlugin from '@fullcalendar/vue3/timegrid';
import '@fullcalendar/vue3/skeleton.css';
import { ref } from 'vue';
import Calendar from '@/components/Kit/Calendar/Calendar.vue';
import type { CalendarEvent, CalendarView } from '@/components/Kit/Calendar/calendar';

// Calendar (?calendar, &dark under .dark, &view=day|week|month): a room bookings week on the host's FullCalendar, with the server's nav URLs and tone
// colours, a held and a no-show event. &hide-title hides the heading (&no-nav drops the nav too). Every emit is logged to window.kitCalendarLog (an open
// with its click's ctrl, meta and button); nothing saves, so a moved event stays where it was.
const query = new URLSearchParams(window.location.search);
if (query.has('dark')) document.documentElement.classList.add('dark');
const view = (query.get('view') ?? 'week') as CalendarView;
const log: unknown[] = [];
(window as unknown as { kitCalendarLog: unknown[] }).kitCalendarLog = log;
const events = ref<CalendarEvent[]>([
    { id: 'b1', title: 'Board meeting', start: '2026-12-08T09:00:00', end: '2026-12-08T10:30:00', tone: 'info', extendedProps: { room: 'Boardroom' } },
    { id: 'b2', title: 'Yoga', start: '2026-12-09T12:00:00', end: '2026-12-09T13:00:00', tone: 'success', extendedProps: { room: 'Studio' } },
    { id: 'b3', title: 'Client workshop', start: '2026-12-10T14:00:00', end: '2026-12-10T17:00:00', tone: 'purple', extendedProps: { room: 'Loft' } },
    { id: 'b4', title: 'Locked hold', start: '2026-12-11T10:00:00', end: '2026-12-11T11:00:00', editable: false, extendedProps: { room: 'Booth 2' } },
    { id: 'b5', title: 'Pending wedding', start: '2026-12-12T09:00:00', end: '2026-12-12T12:00:00', tone: 'warning', variant: 'held', extendedProps: { room: 'Hall' } },
    { id: 'b6', title: 'Missed tour', start: '2026-12-13T10:00:00', end: '2026-12-13T11:00:00', tone: 'info', variant: 'noShow', extendedProps: { room: 'Lobby' } },
]);
const nav = {
    previous: '?calendar&date=2026-11-30',
    next: '?calendar&date=2026-12-14',
    today: '?calendar&date=2026-12-10',
    day: '?calendar&view=day',
    week: '?calendar&view=week',
    month: '?calendar&view=month',
};
const titles = { day: 'Thu Dec 10, 2026', week: 'Dec 7 – 13, 2026', month: 'December 2026' };
</script>
<template>
    <div class="bg-background text-foreground min-h-screen">
        <main class="mx-auto grid max-w-6xl content-start gap-6 p-4 sm:p-8">
            <h1 class="text-xl font-semibold">Room bookings</h1>
            <Calendar
                :full-calendar="FullCalendar"
                :plugins="[timeGridPlugin, dayGridPlugin, listPlugin, interactionPlugin]"
                :view="view"
                date="2026-12-10"
                :title="titles[view]"
                :events="events"
                :nav="query.has('no-nav') ? {} : nav"
                :hide-title="query.has('hide-title')"
                slot-min-time="08:00:00"
                slot-max-time="18:00:00"
                editable
                @select="(slot) => log.push({ select: slot })"
                @open="({ jsEvent, ...event }) => log.push({ open: { ...event, ctrl: jsEvent.ctrlKey, meta: jsEvent.metaKey, button: jsEvent.button } })"
                @change="(change) => log.push({ change })"
            />
        </main>
    </div>
</template>
