<script setup lang="ts">
import { computed, ref } from 'vue';

// A bookings module's own room timeline, trimmed from the hand-rolled shape it replaces: one day at a location, rooms as rows grouped by floor (each
// collapsible), the hours across, each booking a bar at its time; a click on an empty stretch asks to book, a bar is dragged or resized by its right edge.
type Room = { id: number; name: string };
type Floor = { id: number; name: string; rooms: Room[] };
type Booking = { id: number; resource_id: number; start: number; end: number; holder: string };
const props = defineProps<{ dayStarts: number; dayEnds: number; stepMinutes: number; floors: Floor[]; events: Booking[] }>();
const emit = defineEmits<{ create: [roomId: number, at: number]; move: [id: number, roomId: number, at: number, minutes: number] }>();
const span = computed(() => props.dayEnds - props.dayStarts);
const collapsed = ref(new Set<number>());
const left = (minutes: number) => `${((minutes - props.dayStarts) / span.value) * 100}%`;
const createAt = (room: Room, event: MouseEvent) => {
    const lane = (event.currentTarget as HTMLElement).getBoundingClientRect();
    const at = props.dayStarts + Math.floor((((event.clientX - lane.left) / lane.width) * span.value) / props.stepMinutes) * props.stepMinutes;
    emit('create', room.id, at);
};
</script>
<template>
    <div data-room-timeline>
        <section v-for="floor in floors" :key="floor.id" :aria-label="floor.name">
            <h3><button type="button" @click="collapsed.has(floor.id) ? collapsed.delete(floor.id) : collapsed.add(floor.id)">{{ floor.name }}</button></h3>
            <ul v-show="!collapsed.has(floor.id)">
                <li v-for="room in floor.rooms" :key="room.id" :data-timeline-room="room.id">
                    <span>{{ room.name }}</span>
                    <div data-timeline-lane @click.self="createAt(room, $event)">
                        <a v-for="b in events.filter((e) => e.resource_id === room.id)" :key="b.id" href="#" :style="{ left: left(b.start), width: left(b.end - span) }">{{ b.holder }}</a>
                    </div>
                </li>
            </ul>
        </section>
    </div>
</template>
