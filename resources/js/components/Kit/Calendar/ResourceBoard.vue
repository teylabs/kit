<script setup lang="ts" generic="Extra">
import { type Component, computed, ref, shallowRef } from 'vue';
import { avatarColor } from '@/components/Kit/Layout/avatarColor';
import Badge from '@/components/Kit/Feedback/Badge.vue';
import Dialog from '@/components/Kit/Overlay/Dialog.vue';
import { cellKey, resourceBoardPlugin } from './resourceBoard';
import ResourceBoardCell from './ResourceBoardCell.vue';
import type {
    BoardDay,
    BoardEvent,
    BoardMove,
    BoardMoveCheck,
    BoardResource,
    BoardSlotBadge,
} from './resourceBoard';

// Resources down, days across, events as cards (docs/calendar.md › ResourceBoard): a custom view on the host's free FullCalendar (MIT), which the page
// passes in as `full-calendar` with `@fullcalendar/vue3/skeleton.css` imported once. FullCalendar draws the toolbar's title for the period (its own grid
// is collapsed); the board draws the grid itself, so it stays reactive to the host's props. The period comes from the route: `days` are the server's, and the host's page puts its prev/next links beside.
//
// A move, by drag or by the card's "Move to…" menu (the keyboard path; drag alone fails WCAG 2.5.7), first asks `beforeMove`: nothing means go, `warn`
// opens the kit Dialog to confirm, `refuse` puts the card back with the reason. Only then is `move` emitted. The board never writes anything itself.
// Every cell is labelled ("North crew, Tue Dec 3"), and below md the same period is a day-by-day list, each card with its row's name.
const props = withDefaults(
    defineProps<{
        /** FullCalendar's Vue component (`import FullCalendar from '@fullcalendar/vue3'`). */
        fullCalendar: Component;
        caption: string;
        resources: BoardResource[];
        days: BoardDay[];
        events: BoardEvent<Extra>[];
        /** A note in each cell; `moving` is the card being dragged or opened in "Move to…", so a host can say how it would fit there. */
        slotBadge?: (
            resourceId: string,
            date: string,
            moving: BoardEvent<Extra> | null,
        ) => BoardSlotBadge;
        beforeMove?: (move: BoardMove) => Promise<BoardMoveCheck>;
        readOnly?: boolean;
        resourceLabel?: string;
    }>(),
    {
        slotBadge: undefined,
        beforeMove: undefined,
        readOnly: false,
        resourceLabel: 'Resource',
    },
);
const emit = defineEmits<{ move: [move: BoardMove] }>();
defineSlots<{
    event(props: {
        event: BoardEvent<Extra>;
        resource: BoardResource;
    }): unknown;
    empty?(props: { resource: BoardResource; day: BoardDay }): unknown;
    toolbar?(): unknown;
}>();

const options = computed(() => ({
    plugins: [resourceBoardPlugin(Math.max(1, props.days.length))],
    initialView: 'resourceBoard',
    initialDate: props.days[0]?.date,
    headerToolbar: { start: 'title', center: '', end: '' },
    titleFormat: { month: 'short', day: 'numeric', year: 'numeric' } as const,
    toolbarTitleClass: 'text-foreground text-base font-semibold',
    height: 'auto',
}));
// FullCalendar keeps its own date: a new period (an Inertia visit to another week) remounts it on the new first day.
const calendarKey = computed(() => props.days[0]?.date ?? '');

const colour = (resource: BoardResource): string =>
    resource.quiet
        ? 'var(--border)'
        : avatarColor(resource.id, resource.colour);
// A card's colour edge tells its resource apart from the others: with one resource there is nothing to tell apart, so no edge.
const edged = computed(() => props.resources.length > 1);
const inCell = computed(() => {
    const cells: Record<string, BoardEvent<Extra>[]> = {};

    for (const event of props.events) {
        (cells[cellKey(event.resourceId, event.start)] ??= []).push(event);
    }

    return cells;
});
const cellLabel = (resource: BoardResource, day: BoardDay) =>
    `${resource.title}, ${day.weekday} ${day.label}`;
const agenda = computed(() =>
    props.days.map((day) => ({
        ...day,
        events: props.resources.flatMap((resource) =>
            (inCell.value[cellKey(resource.id, day.date)] ?? []).map(
                (event) => ({ event, resource }),
            ),
        ),
    })),
);

// One move at a time: the card being dragged, the cell it's over, and a move waiting on the Dialog.
const dragging = shallowRef<BoardEvent<Extra> | null>(null);
const over = ref<string | null>(null);
const busy = ref<string | null>(null);
const pending = ref<BoardMove | null>(null);
const warnings = ref<string[]>([]);
const refusal = ref<string | null>(null);
const confirming = ref(false);

const request = async (
    event: BoardEvent<Extra>,
    resourceId: string,
    date: string,
) => {
    if (
        props.readOnly ||
        (event.resourceId === resourceId && event.start === date)
    ) {
        return;
    }

    const move: BoardMove = {
        eventId: event.id,
        from: { resourceId: event.resourceId, date: event.start },
        to: { resourceId, date },
    };
    refusal.value = null;
    busy.value = event.id;

    try {
        const answer = props.beforeMove
            ? await props.beforeMove(move)
            : undefined;

        if (answer && 'refuse' in answer) {
            refusal.value = answer.refuse;
        } else if (answer && 'warn' in answer) {
            pending.value = move;
            warnings.value = ([] as string[]).concat(answer.warn);
            confirming.value = true;
        } else {
            emit('move', move);
        }
    } finally {
        busy.value = null;
    }
};
const drop = (resourceId: string, date: string) => {
    const event = dragging.value;
    dragging.value = null;
    over.value = null;

    if (event) {
        void request(event, resourceId, date);
    }
};
const confirm = () => {
    if (pending.value) {
        emit('move', pending.value);
    }

    pending.value = null;
    confirming.value = false;
};
const cancel = () => {
    pending.value = null;
    confirming.value = false;
};
const badge = (resourceId: string, date: string) =>
    props.slotBadge?.(resourceId, date, dragging.value) ?? null;
// "Move to…": the same crew on another day, or another crew on the same day; two steps reach any cell.
const otherDays = (event: BoardEvent<Extra>) =>
    props.days.filter((day) => day.date !== event.start);
const otherResources = (event: BoardEvent<Extra>) =>
    props.resources.filter((r) => r.id !== event.resourceId);
</script>

<template>
    <div class="flex flex-col gap-3" data-resource-board>
        <div class="flex flex-wrap items-center justify-between gap-3">
            <component
                :is="fullCalendar"
                :key="calendarKey"
                :options="options"
                class="min-w-0 flex-1"
            />
            <div v-if="$slots.toolbar" class="flex shrink-0 items-center gap-2">
                <slot name="toolbar" />
            </div>
        </div>
        <p
            v-if="refusal"
            class="text-destructive-text text-sm"
            role="alert"
            data-resource-board-refusal
        >
            {{ refusal }}
        </p>
        <div
            class="bg-card border-border overflow-x-auto rounded-xl border shadow-xs max-md:hidden"
        >
            <table
                class="w-full min-w-[60rem] table-fixed border-collapse text-sm"
            >
                <caption class="sr-only">
                    {{
                        caption
                    }}
                </caption>
                <colgroup>
                    <col class="w-40" />
                    <col v-for="day in days" :key="day.date" />
                </colgroup>
                <thead>
                    <tr class="border-border border-b">
                        <th
                            scope="col"
                            class="bg-card text-muted-foreground sticky left-0 z-10 px-4 py-3 text-left align-top font-medium"
                        >
                            {{ resourceLabel }}
                        </th>
                        <th
                            v-for="day in days"
                            :key="day.date"
                            scope="col"
                            :class="[
                                'border-border border-l px-3 py-3 text-left align-top font-medium',
                                day.today
                                    ? 'bg-primary/5 text-foreground'
                                    : day.off
                                      ? 'bg-muted/60 text-muted-foreground'
                                      : 'text-muted-foreground',
                            ]"
                            :title="day.off ?? undefined"
                            :aria-current="day.today ? 'date' : undefined"
                        >
                            <span class="flex items-center gap-2">
                                <span
                                    :class="[
                                        'text-foreground',
                                        day.today && 'font-semibold',
                                    ]"
                                    >{{ day.weekday }}</span
                                >
                                <Badge
                                    v-if="day.today"
                                    tone="info"
                                    data-board-today
                                    >Today</Badge
                                >
                            </span>
                            <span class="block font-normal">{{
                                day.label
                            }}</span>
                            <span
                                v-if="day.off"
                                class="block text-xs font-normal"
                                data-board-day-off
                                >Day off<span class="sr-only"
                                    >: {{ day.off }}</span
                                ></span
                            >
                        </th>
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="resource in resources"
                        :key="resource.id"
                        class="border-border border-b last:border-b-0"
                        :data-board-row="resource.id"
                    >
                        <th
                            scope="row"
                            class="bg-card text-foreground sticky left-0 z-10 px-4 py-3 text-left align-top font-medium"
                        >
                            <span class="inline-flex items-center gap-2">
                                <span
                                    class="size-2.5 shrink-0 rounded-full bg-(--row)"
                                    :style="{ '--row': colour(resource) }"
                                    aria-hidden="true"
                                />
                                <span
                                    :class="
                                        resource.quiet
                                            ? 'text-muted-foreground'
                                            : undefined
                                    "
                                    >{{ resource.title }}</span
                                >
                            </span>
                        </th>
                        <td
                            v-for="day in days"
                            :key="day.date"
                            :aria-label="cellLabel(resource, day)"
                            :class="[
                                'border-border border-l p-2 align-top transition-colors',
                                over === cellKey(resource.id, day.date)
                                    ? 'bg-accent ring-ring ring-2 ring-inset'
                                    : day.today
                                      ? 'bg-primary/5'
                                      : day.off
                                        ? 'bg-muted/60'
                                        : '',
                            ]"
                            :data-board-cell="cellKey(resource.id, day.date)"
                            @dragover.prevent="
                                !readOnly &&
                                (over = cellKey(resource.id, day.date))
                            "
                            @dragleave="
                                over === cellKey(resource.id, day.date) &&
                                (over = null)
                            "
                            @drop.prevent="drop(resource.id, day.date)"
                        >
                            <ResourceBoardCell
                                :resource="resource"
                                :day="day"
                                :events="
                                    inCell[cellKey(resource.id, day.date)] ?? []
                                "
                                :colour="edged ? colour(resource) : null"
                                :badge="badge(resource.id, day.date)"
                                :read-only="readOnly"
                                :busy="busy"
                                :dragging-id="dragging?.id ?? null"
                                :resource-label="resourceLabel"
                                :other-days="otherDays"
                                :other-resources="otherResources"
                                :slot-badge="slotBadge"
                                @dragstart="(event) => (dragging = event)"
                                @dragend="
                                    dragging = null;
                                    over = null;
                                "
                                @request="request"
                            >
                                <template #event="slotProps">
                                    <slot name="event" v-bind="slotProps" />
                                </template>
                                <template #empty="slotProps">
                                    <slot name="empty" v-bind="slotProps" />
                                </template>
                            </ResourceBoardCell>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
        <ol class="flex flex-col md:hidden" :aria-label="caption">
            <li
                v-for="day in agenda"
                :key="day.date"
                :class="[
                    'border-border border-b last:border-b-0',
                    day.events.length ? 'py-3' : 'py-2',
                ]"
                data-board-day
            >
                <h3
                    class="flex items-center gap-2 text-sm"
                    :aria-current="day.today ? 'date' : undefined"
                >
                    <span
                        :class="[
                            'font-semibold',
                            day.today || day.events.length
                                ? 'text-foreground'
                                : 'text-muted-foreground',
                        ]"
                        >{{ day.weekday }}, {{ day.label }}</span
                    >
                    <Badge v-if="day.today" tone="info" data-board-today
                        >Today</Badge
                    >
                    <span
                        v-if="!day.events.length"
                        class="text-muted-foreground ml-auto text-xs"
                        >{{ day.off ? 'Day off' : 'Nothing booked' }}</span
                    >
                </h3>
                <ul v-if="day.events.length" class="mt-2 flex flex-col gap-2">
                    <li
                        v-for="{ event, resource } in day.events"
                        :key="event.id"
                        :class="[
                            'bg-card border-border rounded-lg border shadow-xs',
                            edged && 'border-l-4 border-l-(--row)',
                        ]"
                        :style="
                            edged ? { '--row': colour(resource) } : undefined
                        "
                    >
                        <slot
                            name="event"
                            :event="event"
                            :resource="resource"
                        />
                    </li>
                </ul>
            </li>
        </ol>
        <Dialog
            v-model:open="confirming"
            variant="neutral"
            title="Move it anyway?"
            :description="warnings.join(' ')"
            confirm-label="Move anyway"
            @confirm="confirm"
            @cancel="cancel"
        />
    </div>
</template>
