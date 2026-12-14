<script setup lang="ts">
import InertiaCalendar from '@/components/Calendar/InertiaCalendar.vue';
defineProps<{ date: string; events: { id: string; title: string; start: string }[] }>();
</script>
<template><InertiaCalendar :date="date" :events="events" /></template>
