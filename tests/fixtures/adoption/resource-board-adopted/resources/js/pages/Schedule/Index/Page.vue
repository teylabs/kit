<script setup lang="ts">
import FullCalendar from '@fullcalendar/vue3';
import '@fullcalendar/vue3/skeleton.css';
import { router } from '@inertiajs/vue3';
import { ResourceBoard, type BoardDay, type BoardEvent, type BoardResource } from '@/components/Kit';
defineProps<{ resources: BoardResource[]; days: BoardDay[]; events: BoardEvent[] }>();
</script>
<template>
    <ResourceBoard :full-calendar="FullCalendar" caption="Crews by day" :resources="resources" :days="days" :events="events" @move="(move) => router.patch(`/jobs/${move.eventId}`, move.to)">
        <template #event="{ event }">{{ event.title }}</template>
    </ResourceBoard>
</template>
