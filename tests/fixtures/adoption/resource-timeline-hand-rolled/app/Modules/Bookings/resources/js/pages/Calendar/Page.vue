<script setup lang="ts">
import FullCalendar from '@fullcalendar/vue3';
import { Calendar, type CalendarEvent } from '@/components/Kit';
import RoomSchedule from '../../components/RoomSchedule.vue';
defineProps<{ view: 'day' | 'week'; week: CalendarEvent[]; dayStarts: number; dayEnds: number; floors: { id: number; name: string; rooms: { id: number; name: string }[] }[] }>();
</script>
<template>
    <Calendar v-if="view === 'week'" :full-calendar="FullCalendar" title="This week" :events="week" />
    <RoomSchedule v-else :day-starts="dayStarts" :day-ends="dayEnds" :step-minutes="15" :floors="floors" :events="[]" />
</template>
