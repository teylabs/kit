<script setup lang="ts">
import FullCalendar from '@fullcalendar/vue3';
import '@fullcalendar/vue3/skeleton.css';
defineProps<{ resources: { id: string; title: string }[]; days: { date: string; label: string }[] }>();
const emit = defineEmits<{ move: [eventId: string, resourceId: string, date: string] }>();
</script>
<template>
    <div>
        <FullCalendar :options="{ initialView: 'resourceBoard', headerToolbar: { start: 'title', center: '', end: '' } }" />
        <table>
            <tr v-for="resource in resources" :key="resource.id">
                <th scope="row">{{ resource.title }}</th>
                <td v-for="day in days" :key="day.date" @drop.prevent="emit('move', '', resource.id, day.date)" />
            </tr>
        </table>
    </div>
</template>
