<script setup lang="ts" generic="Extra">
import { DropdownMenuLabel } from '@/components/ui/dropdown-menu';
import Badge from '@/components/Kit/Feedback/Badge.vue';
import Dropdown from '@/components/Kit/Menu/Dropdown.vue';
import DropdownItem from '@/components/Kit/Menu/DropdownItem.vue';
import type {
    BoardDay,
    BoardEvent,
    BoardResource,
    BoardSlotBadge,
} from './resourceBoard';

// One resource's day on the ResourceBoard: its note (the host's slot badge, such as the weather) and its cards, each draggable with its own
// "Move to…" menu, the keyboard path to another day or resource. The board owns the move itself; a cell only says which card and where.
const props = defineProps<{
    resource: BoardResource;
    day: BoardDay;
    events: BoardEvent<Extra>[];
    colour: string | null;
    badge: BoardSlotBadge | null;
    readOnly: boolean;
    busy: string | null;
    draggingId: string | null;
    resourceLabel: string;
    otherDays: (event: BoardEvent<Extra>) => BoardDay[];
    otherResources: (event: BoardEvent<Extra>) => BoardResource[];
    slotBadge?: (
        resourceId: string,
        date: string,
        moving: BoardEvent<Extra> | null,
    ) => BoardSlotBadge;
}>();
const emit = defineEmits<{
    dragstart: [event: BoardEvent<Extra>];
    dragend: [];
    request: [event: BoardEvent<Extra>, resourceId: string, date: string];
}>();
defineSlots<{
    event(props: {
        event: BoardEvent<Extra>;
        resource: BoardResource;
    }): unknown;
    empty?(props: { resource: BoardResource; day: BoardDay }): unknown;
}>();

const fit = (date: string, event: BoardEvent<Extra>) =>
    props.slotBadge?.(props.resource.id, date, event) ?? null;
</script>

<template>
    <Badge
        v-if="badge"
        :tone="badge.tone"
        dot
        class="mb-2"
        data-board-slot-badge
        >{{ badge.label }}</Badge
    >
    <ul v-if="events.length" class="flex flex-col gap-2">
        <li
            v-for="event in events"
            :key="event.id"
            :draggable="!readOnly"
            :class="[
                'group bg-card dark:bg-muted border-border relative rounded-md border shadow-xs',
                colour && 'border-l-4 border-l-(--row)',
                readOnly ? '' : 'cursor-grab',
                draggingId === event.id || busy === event.id
                    ? 'opacity-50'
                    : '',
            ]"
            :style="colour ? { '--row': colour } : undefined"
            :aria-busy="busy === event.id ? 'true' : undefined"
            :data-board-event="event.id"
            @dragstart="
                (e: DragEvent) => {
                    emit('dragstart', event);
                    e.dataTransfer?.setData('text/plain', event.id);
                }
            "
            @dragend="emit('dragend')"
        >
            <slot name="event" :event="event" :resource="resource" />
            <div v-if="!readOnly" class="absolute top-1 right-1">
                <Dropdown
                    :aria-label="`Move ${event.title} to…`"
                    data-board-move
                >
                    <DropdownMenuLabel
                        >Another day, {{ resource.title }}</DropdownMenuLabel
                    >
                    <DropdownItem
                        v-for="other in otherDays(event)"
                        :key="other.date"
                        as="button"
                        :on-chosen="
                            () =>
                                emit('request', event, resource.id, other.date)
                        "
                        >{{ other.weekday }} {{ other.label
                        }}<template v-if="fit(other.date, event)">
                            · {{ fit(other.date, event)!.label }}</template
                        ></DropdownItem
                    >
                    <DropdownMenuLabel
                        >Another {{ resourceLabel.toLowerCase() }}, same
                        day</DropdownMenuLabel
                    >
                    <DropdownItem
                        v-for="other in otherResources(event)"
                        :key="other.id"
                        as="button"
                        :on-chosen="
                            () => emit('request', event, other.id, event.start)
                        "
                        >{{ other.title }}</DropdownItem
                    >
                </Dropdown>
            </div>
        </li>
    </ul>
    <slot v-else name="empty" :resource="resource" :day="day" />
</template>
