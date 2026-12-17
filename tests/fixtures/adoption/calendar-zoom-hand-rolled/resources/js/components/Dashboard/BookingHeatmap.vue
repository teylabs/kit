<script setup lang="ts">
// A dashboard's own year of bookings, trimmed from the hand-rolled shape it replaces: weeks as columns, each day a square shaded by how full it is.
defineProps<{ weeks: { date: string; count: number; fill: number }[][] }>();
const shade = (fill: number) => ['#ebedf0', '#9be9a8', '#40c463', '#30a14e', '#216e39'][Math.min(4, Math.ceil(fill * 4))];
</script>
<template>
    <div class="flex gap-0.5">
        <div v-for="(week, w) in weeks" :key="w" class="flex flex-col gap-0.5">
            <a v-for="day in week" :key="day.date" :href="`/calendar?date=${day.date}`" :title="`${day.date}: ${day.count}`" class="size-3" :style="{ background: shade(day.fill) }" />
        </div>
    </div>
</template>
