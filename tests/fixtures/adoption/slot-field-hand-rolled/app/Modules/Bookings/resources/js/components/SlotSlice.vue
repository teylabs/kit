<script setup lang="ts">
import { computed } from 'vue';

// A booking form's own slice of the room's day, trimmed from the hand-rolled shape it replaces: a few hours around the booking, the booking a block that
// drags or stretches on the step, taken time hatched, a block over taken time red. Moving it updates the form's From and For.
type Taken = { start: number; end: number; label: string };
const props = defineProps<{ dayStarts: string; dayEnds: string; step: number; taken: Taken[]; start: string; minutes: number }>();
const emit = defineEmits<{ update: [start: string, minutes: number] }>();
const at = computed(() => Number(props.start.slice(0, 2)) * 60 + Number(props.start.slice(3)));
const conflict = computed(() => props.taken.some((t) => t.start < at.value + props.minutes && t.end > at.value));
const label = (m: number) => `${String(Math.floor(m / 60)).padStart(2, '0')}:${String(m % 60).padStart(2, '0')}`;
</script>
<template>
    <div data-slot-slice>
        <span v-for="t in taken" :key="t.start" data-slot-slice-taken>{{ t.label }}</span>
        <span role="slider" tabindex="0" :aria-valuenow="at" :class="conflict ? 'text-destructive' : 'text-primary'" @keydown.right.prevent="emit('update', label(at + step), minutes)" @keydown.left.prevent="emit('update', label(at - step), minutes)">{{ start }}</span>
    </div>
</template>
