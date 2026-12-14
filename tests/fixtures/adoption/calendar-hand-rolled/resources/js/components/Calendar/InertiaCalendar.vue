<script setup lang="ts">
import FullCalendar from '@fullcalendar/vue3';
import timeGridPlugin from '@fullcalendar/vue3/timegrid';
import '@fullcalendar/vue3/skeleton.css';
import '@fullcalendar/vue3/themes/classic/theme.css';
defineProps<{ date: string; events: { id: string; title: string; start: string }[] }>();
</script>
<template><FullCalendar :options="{ plugins: [timeGridPlugin], initialView: 'timeGridWeek', initialDate: date, headerToolbar: false, events }" /></template>
