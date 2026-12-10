<script setup lang="ts" generic="Minutes extends number | string">
import { computed, inject, ref, useAttrs, watch } from 'vue';
import {
    clockLabel,
    minutesOf,
    timeOf,
} from '@/components/Kit/Calendar/resourceTimeline';
import { useClock, viewerLocale } from '@/components/Kit/Data/useTimezone';
import { FIELD_ARIA, useFieldAria } from './fieldAria';

/*
 * A booking's time as a control (docs/form-fields.md › SlotField): a few hours of one room's day around From, the booking a block that drags (From) or
 * stretches by its right edge (For), on the step, with what is already taken hatched. It is two-way bound to the form's own From ('HH:mm') and For (minutes)
 * fields: moving it changes them, and changing them moves it. For may be a number or a numeric string ('90', from a text input); it is written back as the
 * type it holds, and a string that isn't a number counts as no length. ← and → step From, Shift+← and Shift+→ step For. A block over taken time turns red, says
 * what it clashes with, and is aria-invalid (the server still decides on save). Every time is the location's wall clock, shown on the viewer's clock.
 * Inside a Field, the field's label names it and its error marks it invalid. Harvested from an app's hand-rolled booking slice.
 */
type Span = { start: string; end: string; label?: string | null };
defineOptions({ inheritAttrs: false });
const props = withDefaults(
    defineProps<{
        id?: string;
        dayStarts: string;
        dayEnds: string;
        stepMinutes?: number;
        /** How many hours the view shows: two before From, the rest after, kept inside the day. */
        hours?: number;
        taken?: Span[];
        blocked?: Span[];
        minMinutes?: number;
        maxMinutes?: number;
        /** The control's name when no Field labels it. */
        label?: string;
        disabled?: boolean;
        invalid?: boolean;
    }>(),
    {
        id: undefined,
        stepMinutes: 15,
        hours: 6,
        taken: () => [],
        blocked: () => [],
        minMinutes: undefined,
        maxMinutes: undefined,
        label: undefined,
        disabled: false,
        invalid: false,
    },
);
const from = defineModel<string>('from', { required: true });
const length = defineModel<Minutes>('for', { required: true });
// For as minutes: a numeric string reads as its number; '', 'abc' or NaN as none (the shortest length shows, and the field keeps what was typed).
const lengthMinutes = computed(() => {
    const value = length.value;
    const n =
        typeof value === 'string'
            ? value.trim() === ''
                ? NaN
                : Number(value)
            : (value as number);

    return Number.isFinite(n) ? n : 0;
});
const attrs = useAttrs();
const field = inject(FIELD_ARIA, null);
const controlId = computed(() => props.id ?? field?.id ?? 'slot');

const clock = useClock();
const locale = viewerLocale();
const shown = (minutes: number) => clockLabel(minutes, clock.value, locale);
const dayFrom = computed(() => minutesOf(props.dayStarts));
const dayTo = computed(() => minutesOf(props.dayEnds));
const shortest = computed(() => props.minMinutes ?? props.stepMinutes);
const longest = computed(() => props.maxMinutes ?? dayTo.value - dayFrom.value);
const start = computed(() =>
    from.value ? minutesOf(from.value) : dayFrom.value,
);
const end = computed(
    () => start.value + (lengthMinutes.value || shortest.value),
);

// Drag: the block follows the pointer in steps; the fields change once, on release.
const drag = ref<{
    mode: 'move' | 'resize';
    originX: number;
    width: number;
    start: number;
    end: number;
} | null>(null);

// The view: whole hours around From, kept inside the day. It stays put while the block is in it, and follows when the block leaves it.
const place = (minutes: number) => {
    const span = props.hours * 60;
    let at = Math.max(dayFrom.value, Math.floor(minutes / 60) * 60 - 120);

    if (at + span > dayTo.value) {
        at = Math.max(dayFrom.value, dayTo.value - span);
    }

    return at;
};
const viewFrom = ref(place(start.value));
const viewTo = computed(() =>
    Math.min(dayTo.value, viewFrom.value + props.hours * 60),
);
const span = computed(() => viewTo.value - viewFrom.value);
const shownStart = computed(() => drag.value?.start ?? start.value);
const shownEnd = computed(() => drag.value?.end ?? end.value);
watch([start, end], ([s, e]) => {
    if (s < viewFrom.value || e > viewTo.value) {
        viewFrom.value = place(s);
    }
});
const ticks = computed(() => {
    const list: number[] = [];

    for (
        let m = Math.ceil(viewFrom.value / 60) * 60;
        m < viewTo.value;
        m += 60
    ) {
        list.push(m);
    }

    return list;
});
const left = (minutes: number) =>
    `${((Math.max(minutes, viewFrom.value) - viewFrom.value) / span.value) * 100}%`;
const width = (s: number, e: number) =>
    `${((Math.min(e, viewTo.value) - Math.max(s, viewFrom.value)) / span.value) * 100}%`;
// The block's time sits under the lane, never cut off by a short block: anchored at the block's middle and shifted by the same share of its own width, so
// it is centred under a block mid-view and stays inside the lane at either end.
const timeAt = computed(
    () =>
        `${Math.min(100, Math.max(0, (((shownStart.value + shownEnd.value) / 2 - viewFrom.value) / span.value) * 100))}%`,
);
const spans = computed(() =>
    [...props.taken, ...props.blocked].map((t) => ({
        start: minutesOf(t.start),
        end: minutesOf(t.end),
        label: t.label ?? 'Taken',
    })),
);
const visible = computed(() =>
    spans.value.filter((t) => t.end > viewFrom.value && t.start < viewTo.value),
);
const clash = computed(() =>
    spans.value.find(
        (t) => t.start < shownEnd.value && t.end > shownStart.value,
    ),
);
const aria = useFieldAria(attrs, () => props.invalid || Boolean(clash.value));
const describedBy = computed(
    () =>
        [aria.value['aria-describedby'], `${controlId.value}-clash`]
            .filter(Boolean)
            .join(' ') || undefined,
);

const set = (s: number, minutes: number) => {
    const m = Math.min(Math.max(minutes, shortest.value), longest.value);
    const at = Math.min(Math.max(s, dayFrom.value), dayTo.value - m);

    if (timeOf(at) !== from.value) {
        from.value = timeOf(at);
    }

    if (m !== lengthMinutes.value) {
        length.value = (
            typeof length.value === 'string' ? String(m) : m
        ) as Minutes;
    }
};
const key = (event: KeyboardEvent) => {
    if (props.disabled || !['ArrowLeft', 'ArrowRight'].includes(event.key)) {
        return;
    }

    event.preventDefault();
    const step = (event.key === 'ArrowLeft' ? -1 : 1) * props.stepMinutes;
    const minutes = end.value - start.value;

    if (event.shiftKey) {
        set(start.value, minutes + step);
    } else {
        set(start.value + step, minutes);
    }
};

const begin = (mode: 'move' | 'resize', event: PointerEvent) => {
    if (props.disabled || event.button !== 0) {
        return;
    }

    const lane = (event.currentTarget as HTMLElement).closest(
        '[data-slot-field-lane]',
    );

    if (!lane) {
        return;
    }

    event.preventDefault();
    (event.currentTarget as HTMLElement).focus();
    drag.value = {
        mode,
        originX: event.clientX,
        width: lane.getBoundingClientRect().width,
        start: start.value,
        end: end.value,
    };
    window.addEventListener('pointermove', follow);
    window.addEventListener('pointerup', release, { once: true });
    window.addEventListener('pointercancel', stop, { once: true });
};
const follow = (event: PointerEvent) => {
    const d = drag.value;

    if (!d) {
        return;
    }

    const delta =
        Math.round(
            (((event.clientX - d.originX) / d.width) * span.value) /
                props.stepMinutes,
        ) * props.stepMinutes;
    const minutes = end.value - start.value;

    if (d.mode === 'move') {
        const at = Math.min(
            Math.max(start.value + delta, dayFrom.value),
            dayTo.value - minutes,
        );
        drag.value = { ...d, start: at, end: at + minutes };
    } else {
        drag.value = {
            ...d,
            end: Math.min(
                Math.max(end.value + delta, start.value + shortest.value),
                start.value + longest.value,
                dayTo.value,
            ),
        };
    }
};
const stop = () => {
    window.removeEventListener('pointermove', follow);
    window.removeEventListener('pointerup', release);
    window.removeEventListener('pointercancel', stop);
    drag.value = null;
};
const release = () => {
    const d = drag.value;
    stop();

    if (d) {
        set(d.start, d.end - d.start);
    }
};
</script>

<template>
    <div
        :class="['grid gap-1', attrs.class]"
        :data-slot-field="controlId"
        :data-slot-field-clash="clash ? '' : undefined"
    >
        <div
            class="text-muted-foreground relative h-5 text-xs"
            aria-hidden="true"
        >
            <span
                v-for="tick in ticks"
                :key="tick"
                class="absolute left-(--at) -translate-x-1/2 whitespace-nowrap first:translate-x-0"
                :style="{ '--at': left(tick) }"
                >{{ clockLabel(tick, clock, locale, true) }}</span
            >
        </div>
        <div
            class="border-input bg-card relative h-14 overflow-hidden rounded-md border bg-[repeating-linear-gradient(to_right,var(--border)_0_1px,transparent_1px_calc(100%/var(--hours)))]"
            :style="{ '--hours': span / 60 }"
            data-slot-field-lane
        >
            <span
                v-for="t in visible"
                :key="`${t.start}-${t.end}`"
                class="border-muted-foreground/60 text-muted-foreground absolute inset-y-1.5 left-(--left) flex w-(--width) items-center overflow-hidden rounded-sm border border-dashed bg-[repeating-linear-gradient(135deg,var(--muted)_0_6px,transparent_6px_12px)] px-1.5 text-xs whitespace-nowrap"
                :style="{
                    '--left': left(t.start),
                    '--width': width(t.start, t.end),
                }"
                :title="`${t.label}, ${shown(t.start)} – ${shown(t.end)}`"
                aria-hidden="true"
                data-slot-field-taken
                >{{ t.label }}</span
            >
            <span
                :id="controlId"
                :class="[
                    'focus-visible:outline-ring absolute inset-y-1 left-(--left) flex w-(--width) min-w-0 touch-none items-center overflow-hidden rounded-sm border px-1.5 text-xs font-medium whitespace-nowrap select-none focus-visible:outline-2 focus-visible:outline-offset-1',
                    clash
                        ? 'border-destructive bg-destructive/10 text-destructive-text'
                        : 'border-primary bg-primary/15 text-foreground',
                    disabled
                        ? 'cursor-not-allowed opacity-60'
                        : drag
                          ? 'ring-ring cursor-grabbing ring-2'
                          : 'cursor-grab',
                ]"
                :style="{
                    '--left': left(shownStart),
                    '--width': width(shownStart, shownEnd),
                }"
                role="slider"
                :tabindex="disabled ? -1 : 0"
                :aria-labelledby="
                    field && !label ? `${field.id}-label` : undefined
                "
                :aria-label="label"
                :aria-valuemin="dayFrom"
                :aria-valuemax="dayTo"
                :aria-valuenow="shownStart"
                :aria-valuetext="`${shown(shownStart)} to ${shown(shownEnd)}`"
                :aria-describedby="describedBy"
                :aria-invalid="aria['aria-invalid']"
                :aria-disabled="disabled ? 'true' : undefined"
                aria-keyshortcuts="ArrowLeft ArrowRight Shift+ArrowLeft Shift+ArrowRight"
                data-slot-field-block
                @pointerdown="begin('move', $event)"
                @keydown="key"
                ><span
                    v-if="!disabled"
                    class="absolute inset-y-0 right-0 w-2 cursor-ew-resize"
                    aria-hidden="true"
                    data-slot-field-resize
                    @pointerdown.stop="begin('resize', $event)"
                />
            </span>
        </div>
        <div class="relative h-4 text-xs font-medium" aria-hidden="true">
            <span
                :class="[
                    'absolute left-(--at) -translate-x-(--at) whitespace-nowrap',
                    clash ? 'text-destructive-text' : 'text-foreground',
                ]"
                :style="{ '--at': timeAt }"
                data-slot-field-time
                >{{ shown(shownStart) }} – {{ shown(shownEnd) }}</span
            >
        </div>
        <p
            :id="`${controlId}-clash`"
            :class="[
                'text-xs',
                clash ? 'text-destructive-text' : 'text-muted-foreground',
            ]"
            aria-live="polite"
            data-slot-field-hint
        >
            <template v-if="clash"
                >Clashes with {{ clash.label }}, {{ shown(clash.start) }} –
                {{ shown(clash.end) }}.</template
            >
            <template v-else
                >Drag it or its right edge. ← → move it, Shift
                resizes.</template
            >
        </p>
    </div>
</template>
