<script setup lang="ts">
import FullCalendar from '@fullcalendar/vue3';
import { MonthHeat, ResourceTimeline, ResourceWeek, SegmentLinks, YearHeat, type HeatMonth, type HeatWeek, type SegmentLink, type TimelineEvent, type TimelineGroup, type WeekDay, type WeekEvent } from '@/components/Kit';
defineProps<{ period: 'day' | 'week' | 'month' | 'year'; periods: SegmentLink[]; date: string; rooms: TimelineGroup[]; day: TimelineEvent[]; days: WeekDay[]; week: WeekEvent[]; weekdays: string[]; weeks: HeatWeek[]; months: HeatMonth[] }>();
</script>
<template>
    <SegmentLinks :segments="periods" :current="period" label="Period" />
    <ResourceTimeline v-if="period === 'day'" :full-calendar="FullCalendar" :date="date" day-starts="08:00" day-ends="18:00" :groups="rooms" :events="day" caption="Rooms today" read-only />
    <ResourceWeek v-else-if="period === 'week'" caption="Rooms this week" :groups="rooms" :days="days" :events="week" day-starts="08:00" day-ends="18:00" />
    <MonthHeat v-else-if="period === 'month'" caption="Bookings this month" :weekdays="weekdays" :weeks="weeks" />
    <YearHeat v-else caption="Bookings this year" :weekdays="weekdays" :weeks="weeks" :months="months" />
</template>
