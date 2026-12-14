<script setup lang="ts">
import FullCalendar from '@fullcalendar/vue3';
import interactionPlugin from '@fullcalendar/vue3/interaction';
import timeGridPlugin from '@fullcalendar/vue3/timegrid';
import '@fullcalendar/vue3/skeleton.css';
import { Calendar, type CalendarEvent, type CalendarNav } from '@/components/Kit';
defineProps<{ date: string; title: string; events: CalendarEvent[]; nav: CalendarNav }>();
</script>
<template>
    <Calendar :full-calendar="FullCalendar" :plugins="[timeGridPlugin, interactionPlugin]" view="week" :date="date" :title="title" :events="events" :nav="nav" />
</template>
