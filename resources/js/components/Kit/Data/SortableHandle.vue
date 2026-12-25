<script setup lang="ts">
import { GripVertical } from '@lucide/vue';

/**
 * A row's drag grip: a real button (it takes focus), so a row may hold links and other buttons beside it without nesting interactives. Pointer drag starts
 * here (useSortable's handle); while it has focus, ↑/↓ (or ←/→) move the row one place and Home/End to the ends. `label` names the row it moves.
 * `field` is the kit Input's 36px, for a grip on a row of inputs (Repeater's); without it the grip is 32px.
 */
const props = withDefaults(
    defineProps<{ label: string; disabled?: boolean; field?: boolean }>(),
    { disabled: false, field: false },
);
const emit = defineEmits<{ keydown: [event: KeyboardEvent] }>();
</script>
<template>
    <button
        type="button"
        :aria-label="`Reorder ${props.label}`"
        aria-roledescription="drag handle"
        :aria-disabled="props.disabled || undefined"
        title="Drag, or use the arrow keys, to reorder"
        :class="props.field ? 'size-9' : 'size-8'"
        class="text-muted-foreground hover:bg-accent hover:text-foreground focus-visible:ring-ring inline-flex shrink-0 cursor-grab touch-none items-center justify-center rounded-md focus-visible:ring-2 focus-visible:outline-none active:cursor-grabbing aria-disabled:pointer-events-none aria-disabled:opacity-30"
        data-sortable-handle
        @keydown="(event) => emit('keydown', event)"
    >
        <GripVertical class="size-4" aria-hidden="true" />
    </button>
</template>
