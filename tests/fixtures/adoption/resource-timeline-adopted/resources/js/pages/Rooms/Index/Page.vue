<script setup lang="ts">
import FullCalendar from '@fullcalendar/vue3';
import '@fullcalendar/vue3/skeleton.css';
import { router } from '@inertiajs/vue3';
import { ResourceTimeline, type TimelineBlock, type TimelineEvent, type TimelineGroup } from '@/components/Kit';
defineProps<{ date: string; opens: string; closes: string; timezone: string; floors: TimelineGroup[]; bookings: TimelineEvent[]; blocked: TimelineBlock[] }>();
</script>
<template>
    <ResourceTimeline
        :full-calendar="FullCalendar"
        :date="date"
        :day-starts="opens"
        :day-ends="closes"
        :groups="floors"
        :events="bookings"
        :blocked="blocked"
        :time-zone="timezone"
        caption="Rooms today"
        can-create
        @move="(move) => router.patch(`/bookings/${move.eventId}`, move.to)"
        @create="(slot) => router.get('/bookings/create', slot)"
        @open="(open) => router.get(`/bookings/${open.id}`)"
    />
</template>
