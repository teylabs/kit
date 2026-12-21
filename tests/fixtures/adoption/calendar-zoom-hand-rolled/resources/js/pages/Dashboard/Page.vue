<script setup lang="ts">
import FullCalendar from '@fullcalendar/vue3';
import { Calendar, type CalendarEvent } from '@/components/Kit';
import BookingHeatmap from '../../components/Dashboard/BookingHeatmap.vue';
defineProps<{ events: CalendarEvent[]; year: { date: string; count: number; fill: number }[][] }>();
</script>
<template>
    <Calendar :full-calendar="FullCalendar" title="This week" :events="events" />
    <BookingHeatmap :weeks="year" />
</template>
