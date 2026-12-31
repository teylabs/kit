<script setup lang="ts" generic="Extra">
import { ChevronLeft, ChevronRight } from '@lucide/vue';
import {
    type Component,
    computed,
    onBeforeUnmount,
    onMounted,
    ref,
    shallowRef,
    watch,
} from 'vue';
import { DropdownMenuLabel } from '@/components/ui/dropdown-menu';
import MiddleTruncate from '@/components/Kit/Data/MiddleTruncate.vue';
import { watchFonts } from '@/components/Kit/Data/middleTruncate';
import {
    useClock,
    useMinuteTicker,
    viewerLocale,
} from '@/components/Kit/Data/useTimezone';
import Select from '@/components/Kit/Form/Select.vue';
import Dropdown from '@/components/Kit/Menu/Dropdown.vue';
import DropdownItem from '@/components/Kit/Menu/DropdownItem.vue';
import Dialog from '@/components/Kit/Overlay/Dialog.vue';
import type { CalendarOpen } from './calendar';
import {
    clockLabel,
    eventClass,
    freeStretches,
    minutesOf,
    nowIn,
    resourceTimelinePlugin,
    stackLines,
    timeOf,
    type TimelineBlock,
    type TimelineEvent,
    type TimelineGroup,
    type TimelineMove,
    type TimelineMoveCheck,
    type TimelineResource,
    type TimelineSlot,
    VARIANT,
} from './resourceTimeline';

/*
 * One day at one place, rooms down (grouped, each group collapsible), hours across (docs/calendar.md › ResourceTimeline), on the host's FullCalendar, which
 * names the day. A bar sits at its start and end. A click on a free stretch asks to book there (a ghost shows the slot first); a click on a bar opens it.
 * A bar moves by drag (time or room), its right edge resizes it, all snapped to `stepMinutes`; the keyboard path is "Move to…" for another room and the
 * arrow keys for the time (Shift for the length). Every move asks `beforeMove` first, then emits `move`: the bar stays put until the page saves and the
 * server redraws. In a box under 45rem (the md viewport on the kit's own pages; 30rem when `compact`, or `listBelow`), a room picker and that room's day as a list, a free stretch tapped to book.
 * `fit` lets the hours shrink to 2.5rem each before the grid scrolls; a bar too narrow for its text shows only its title. Harvested from an app's
 * hand-rolled room timeline.
 */
const props = withDefaults(
    defineProps<{
        fullCalendar: Component;
        /** The shown day, 'YYYY-MM-DD'. */
        date: string;
        dayStarts: string;
        dayEnds: string;
        stepMinutes?: number;
        groups: TimelineGroup[];
        events: TimelineEvent<Extra>[];
        blocked?: TimelineBlock[];
        /** The location's IANA zone: the now-line is drawn while it is the shown day there. Without one, no now-line. */
        timeZone?: string | null;
        caption: string;
        /** No visible day name, for a page whose own toolbar already names it; `caption` still names the grid. */
        hideTitle?: boolean;
        resourceLabel?: string;
        /** How long the slot under the cursor is drawn, and what a click asks for. */
        defaultMinutes?: number;
        canCreate?: boolean;
        /** The phone list's word on a free stretch's button, such as 'Reserve'; its name adds the room and time ("Book Studio at 9:00 AM"). */
        createLabel?: string;
        readOnly?: boolean;
        /** Hours share the width down to 2.5rem each (4.5rem without), so a long day fits a modal; below that the grid scrolls. */
        fit?: boolean;
        /** The room column's width, a CSS length. */
        resourceWidth?: string;
        /** Short rows with one line per bar, for a read-only miniature. */
        compact?: boolean;
        /**
         * The box width under which the grid gives way to the room picker and list: '45rem' (the default), '36rem' or '30rem' (the default when `compact`),
         * or 'never' to keep the grid, scrolling sideways where the hours don't fit.
         */
        listBelow?: '45rem' | '36rem' | '30rem' | 'never' | null;
        beforeMove?: (
            move: TimelineMove,
        ) => TimelineMoveCheck | Promise<TimelineMoveCheck>;
    }>(),
    {
        stepMinutes: 15,
        blocked: () => [],
        timeZone: null,
        hideTitle: false,
        resourceLabel: 'Room',
        defaultMinutes: 60,
        canCreate: false,
        createLabel: 'Book',
        readOnly: false,
        fit: false,
        resourceWidth: '12rem',
        compact: false,
        listBelow: null,
        beforeMove: undefined,
    },
);
const emit = defineEmits<{
    move: [move: TimelineMove];
    create: [slot: TimelineSlot];
    open: [open: CalendarOpen<Extra>];
}>();
defineSlots<{ toolbar?(): unknown }>();

const options = computed(() => ({
    plugins: [resourceTimelinePlugin()],
    initialView: 'resourceTimeline',
    initialDate: props.date,
    headerToolbar: { start: 'title', center: '', end: '' },
    titleFormat: {
        weekday: 'long',
        month: 'short',
        day: 'numeric',
        year: 'numeric',
    } as const,
    toolbarTitleClass: 'text-foreground text-base font-semibold',
    height: 'auto',
}));

// Whole class strings per breakpoint (Tailwind finds classes by scanning the source): the grid hides under it, the list from it.
const LIST_BELOW = {
    '45rem': { grid: '@max-[45rem]:hidden', list: '@min-[45rem]:hidden' },
    '36rem': { grid: '@max-[36rem]:hidden', list: '@min-[36rem]:hidden' },
    '30rem': { grid: '@max-[30rem]:hidden', list: '@min-[30rem]:hidden' },
    never: { grid: '', list: 'hidden' },
} as const;
const switchAt = computed(
    () => LIST_BELOW[props.listBelow ?? (props.compact ? '30rem' : '45rem')],
);

const from = computed(() => minutesOf(props.dayStarts));
const to = computed(() => minutesOf(props.dayEnds));
const span = computed(() => Math.max(to.value - from.value, props.stepMinutes));
const hours = computed(() => {
    const list: number[] = [];

    for (let m = from.value; m < to.value; m += 60) {
        list.push(m);
    }

    return list;
});
const clock = useClock();
const locale = viewerLocale();
const label = (minutes: number) => clockLabel(minutes, clock.value, locale);
const range = (start: number, end: number) => `${label(start)} – ${label(end)}`;
const at = (minutes: number) =>
    `${((minutes - from.value) / span.value) * 100}%`;
const length = (start: number, end: number) =>
    `${((end - start) / span.value) * 100}%`;

const resources = computed(() => props.groups.flatMap((g) => g.resources));
const titleOf = (id: string) =>
    resources.value.find((r) => r.id === id)?.title ?? '';
const collapsed = ref<Set<string>>(new Set());
const toggle = (group: TimelineGroup) => {
    const next = new Set(collapsed.value);

    if (!next.delete(group.id)) {
        next.add(group.id);
    }

    collapsed.value = next;
};

/** `start` and `end` are what's drawn, cut to the day; `begins` and `ends` are the event's own times, which every move works from. `line` is its line in the row, below any bar that overlaps it earlier. */
type Bar = {
    event: TimelineEvent<Extra>;
    start: number;
    end: number;
    begins: number;
    ends: number;
    movable: boolean;
    line: number;
};
const barsOf = computed(() => {
    const rows: Record<string, Bar[]> = {};

    for (const event of props.events) {
        const begins = minutesOf(event.start);
        const ends = minutesOf(event.end);
        const start = Math.max(begins, from.value);
        const end = Math.min(ends, to.value);

        if (end > start) {
            (rows[event.resourceId] ??= []).push({
                event,
                start,
                end,
                begins,
                ends,
                movable: !props.readOnly && event.editable !== false,
                line: 0,
            });
        }
    }

    // Overlapping bars take lines in the row: each, by start, the first line free by then.
    Object.values(rows).forEach(stackLines);

    return rows;
});
/** How many lines a row's bars take: the row is one line's height for each. */
const linesOf = (resourceId: string) =>
    Math.max(1, ...(barsOf.value[resourceId] ?? []).map((bar) => bar.line + 1));
const blocksOf = computed(() => {
    const rows: Record<string, (TimelineBlock & { s: number; e: number })[]> =
        {};

    for (const block of props.blocked) {
        const s = Math.max(minutesOf(block.start), from.value);
        const e = Math.min(minutesOf(block.end), to.value);

        if (e > s) {
            (rows[block.resourceId] ??= []).push({ ...block, s, e });
        }
    }

    return rows;
});
/** What takes a room's time: its bars (a no-show doesn't) and its blocks, leaving out the bar being moved. */
const takenIn = (resourceId: string, except?: string): [number, number][] => [
    ...(barsOf.value[resourceId] ?? [])
        .filter(
            (bar) => bar.event.variant !== 'noShow' && bar.event.id !== except,
        )
        .map((bar): [number, number] => [bar.start, bar.end]),
    ...(blocksOf.value[resourceId] ?? []).map((b): [number, number] => [
        b.s,
        b.e,
    ]),
];
const clashes = (resourceId: string, start: number, end: number) =>
    takenIn(resourceId).some(([s, e]) => s < end && e > start);

const tick = useMinuteTicker();
// The minute it is now in the location, while that is in the shown day; else null and no now-line.
const nowMinutes = computed(() => {
    if (!props.timeZone) {
        return null;
    }

    const current = nowIn(props.timeZone, tick.value);

    return current.date === props.date &&
        current.minutes >= from.value &&
        current.minutes <= to.value
        ? current.minutes
        : null;
});
/** The now-line's place across the hours, 0 to 1. */
const now = computed(() =>
    nowMinutes.value === null
        ? null
        : (nowMinutes.value - from.value) / span.value,
);
const nowLabel = computed(() =>
    nowMinutes.value === null ? null : label(nowMinutes.value),
);

// The hour axis's width in px, read on mount and on every resize (0 while unknown or hidden): it spaces the hour labels and finds the bars too narrow
// for their text. Read in the next frame, never inside the observer's callback, so a bar's new layout is no "ResizeObserver loop".
const axis = ref<HTMLElement | null>(null);
const corner = ref<HTMLElement | null>(null);
const axisWidth = ref(0);
const rem = ref(16);
let observer: ResizeObserver | undefined;
let measuring = 0;
let stopFonts = () => {};
const measure = () => {
    measuring = 0;

    if (axis.value) {
        axisWidth.value = axis.value.getBoundingClientRect().width;
        rem.value =
            parseFloat(getComputedStyle(document.documentElement).fontSize) ||
            16;
        widths.clear();
    }
};
onMounted(() => {
    measure();

    if (typeof ResizeObserver !== 'undefined' && axis.value) {
        observer = new ResizeObserver(() => {
            measuring ||= requestAnimationFrame(measure);
        });
        observer.observe(axis.value);
    }
    // A web font that loads or fails changes the text widths, not the axis: measure them again.
    stopFonts = watchFonts(() => {
        widths.clear();
        fonts.value++;
    });
});
onBeforeUnmount(() => {
    stopFonts();
    observer?.disconnect();
    cancelAnimationFrame(measuring);
});
/**
 * Every hour keeps its grid line; an hour under 4rem labels every second hour, under 2.75rem every third. The hour label the now pill would cover is
 * left out (the pill is its text, 500 weight, with px-1.5; a label its text with px-1).
 */
const labels = computed(() => {
    const hour = axisWidth.value / hours.value.length / rem.value;
    const every = !axisWidth.value || hour >= 4 ? 1 : hour >= 2.75 ? 2 : 3;
    const pill =
        now.value !== null && nowLabel.value !== null && axisWidth.value
            ? {
                  at: now.value * axisWidth.value,
                  half: (textWidth(nowLabel.value, 500) + 12) / 2 + 2,
              }
            : null;

    return hours.value
        .map((m, i) => ({ m, i }))
        .filter(({ m, i }) => {
            if (i % every !== 0) {
                return false;
            }

            if (!pill) {
                return true;
            }

            const left = ((i * 60) / span.value) * axisWidth.value;
            const right =
                left +
                textWidth(clockLabel(m, clock.value, locale, true), 400) +
                8;

            return right <= pill.at - pill.half || left >= pill.at + pill.half;
        });
});
/** A hidden span in the header, in the bar's type, that measures a text's width; widths are kept until the next resize or web font load. */
const ruler = ref<HTMLElement | null>(null);
const widths = new Map<string, number>();
// Bumped when a web font loads or fails: it is in each key, so `narrow` measures its texts again.
const fonts = ref(0);
const textWidth = (text: string, weight: number) => {
    const key = `${fonts.value} ${weight} ${text}`;
    let width = widths.get(key);

    if (width === undefined && ruler.value) {
        ruler.value.style.fontWeight = String(weight);
        ruler.value.textContent = text;
        width = ruler.value.getBoundingClientRect().width;
        widths.set(key, width);
    }

    return width ?? 0;
};
/**
 * The bars narrower than their title or time (with the button's padding and border): they show the title alone, on up to two lines that wrap only
 * where the browser may (a space or after a hyphen). `tiny` are those narrower than the title's longest such piece: they show no text, since any cut
 * would leave a fragment ("Boo…", "De s…"); the tooltip and accessible name still give the whole title.
 */
const fits = computed(() => {
    const narrow = new Set<string>();
    const tiny = new Set<string>();

    if (!axisWidth.value) {
        return { narrow, tiny };
    }

    for (const bar of Object.values(barsOf.value).flat()) {
        const width = (axisWidth.value * (bar.end - bar.start)) / span.value;
        const padding =
            rem.value *
                (0.75 +
                    (bar.begins < from.value ? 0.5 : 0) +
                    (bar.ends > to.value ? 0.5 : 0)) +
            2;
        const text = Math.max(
            textWidth(bar.event.title, 500),
            textWidth(range(bar.begins, bar.ends), 400),
        );

        if (width - padding < text) {
            narrow.add(bar.event.id);

            const word = Math.max(
                ...bar.event.title
                    .split(/\s+|(?<=-)/)
                    .map((piece) => textWidth(piece, 500)),
            );

            if (width - padding < word) {
                tiny.add(bar.event.id);
            }
        }
    }

    return { narrow, tiny };
});
const narrow = computed(() => fits.value.narrow);
const tiny = computed(() => fits.value.tiny);

// Moves: one at a time, asked of beforeMove, a warning confirmed in the Dialog.
const busy = ref<string | null>(null);
const refusal = ref<string | null>(null);
const pending = ref<TimelineMove | null>(null);
const warnings = ref<string[]>([]);
const confirming = ref(false);
const request = async (
    event: TimelineEvent<Extra>,
    resourceId: string,
    start: number,
    end: number,
) => {
    if (
        event.resourceId === resourceId &&
        minutesOf(event.start) === start &&
        minutesOf(event.end) === end
    ) {
        return;
    }

    const move: TimelineMove = {
        eventId: event.id,
        from: {
            resourceId: event.resourceId,
            start: event.start,
            end: event.end,
        },
        to: { resourceId, start: timeOf(start), end: timeOf(end) },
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

/** Where a bar may go: within the day, or as far past it as the bar already runs, so a move never cuts off the part outside the day. */
const reach = (bar: Bar) => ({
    low: Math.min(bar.begins, from.value),
    high: Math.max(bar.ends, to.value),
});
/** A bar moved by `delta` minutes, its length kept, within its reach. */
const shifted = (bar: Bar, delta: number) => {
    const { low, high } = reach(bar);
    const length = bar.ends - bar.begins;
    const start = Math.min(Math.max(bar.begins + delta, low), high - length);

    return { start, end: start + length };
};
/** A bar's end moved by `delta` minutes, at least a step long, within its reach. */
const stretched = (bar: Bar, delta: number) =>
    Math.min(
        Math.max(bar.ends + delta, bar.begins + props.stepMinutes),
        reach(bar).high,
    );

// The keyboard path on a focused bar: ←/→ a step earlier or later, Shift+←/→ a step shorter or longer, within the day.
const stepKey = (bar: Bar, key: KeyboardEvent) => {
    if (!bar.movable || !['ArrowLeft', 'ArrowRight'].includes(key.key)) {
        return;
    }

    key.preventDefault();
    const step = (key.key === 'ArrowLeft' ? -1 : 1) * props.stepMinutes;

    if (key.shiftKey) {
        void request(
            bar.event,
            bar.event.resourceId,
            bar.begins,
            stretched(bar, step),
        );
    } else {
        const { start, end } = shifted(bar, step);
        void request(bar.event, bar.event.resourceId, start, end);
    }
};

// Drag: a pointer down on a movable bar (its right edge for a resize) follows the pointer in steps across lanes; up asks to move when anything changed.
// The click the release fires, in the same task (on the bar, a lane, or for a release over another row the rows' common ancestor), is swallowed so the bar
// doesn't open and no lane books; nothing else is. No timer: a flag cleared on one ate the next click whenever that click ran first (a busy page runs input
// before timers). A browser that fires no click there leaves the guard to the next press or key, which drops it. `start` and `end` are the event's own
// times, past the day when it runs past it. Near the lanes' left or right edge the scroller follows, and near the top or bottom, toward rows out of view,
// the page does.
type Drag = {
    bar: Bar;
    mode: 'move' | 'resize';
    laneWidth: number;
    originX: number;
    originScroll: number;
    x: number;
    y: number;
    start: number;
    end: number;
    lane: string;
};
const drag = shallowRef<Drag | null>(null);
const body = ref<HTMLElement | null>(null);
const head = ref<HTMLElement | null>(null);
let dragged = false;
let scrolling = 0;
/** How near an edge, in px, the pointer starts the scroll; the room column is not lane. */
const EDGE = 40;
const snap = (minutes: number) =>
    Math.round(minutes / props.stepMinutes) * props.stepMinutes;
const startDrag = (bar: Bar, mode: Drag['mode'], event: PointerEvent) => {
    if (!bar.movable || event.button !== 0 || drag.value) {
        return;
    }

    const lane = (event.currentTarget as HTMLElement).closest(
        '[data-timeline-lane]',
    );

    if (!lane) {
        return;
    }

    event.preventDefault();
    dragged = false;
    drag.value = {
        bar,
        mode,
        laneWidth: lane.getBoundingClientRect().width,
        originX: event.clientX,
        originScroll: body.value?.scrollLeft ?? 0,
        x: event.clientX,
        y: event.clientY,
        start: bar.begins,
        end: bar.ends,
        lane: bar.event.resourceId,
    };
    window.addEventListener('pointermove', onDrag);
    window.addEventListener('pointerup', endDrag, { once: true });
    window.addEventListener('pointercancel', cancelDrag, { once: true });
};
/** The drop under the pointer: the time from how far it has come, the scroll included, and the room from the row under it. */
const follow = () => {
    const current = drag.value;

    if (!current) {
        return;
    }

    const moved =
        current.x -
        current.originX +
        (body.value?.scrollLeft ?? 0) -
        current.originScroll;
    const delta = snap((moved / current.laneWidth) * span.value);

    if (current.mode === 'move') {
        const row = document
            .elementFromPoint(current.x, current.y)
            ?.closest<HTMLElement>('[data-timeline-row]');
        drag.value = {
            ...current,
            ...shifted(current.bar, delta),
            lane: row?.dataset.timelineRow ?? current.lane,
        };
    } else {
        drag.value = { ...current, end: stretched(current.bar, delta) };
    }
};
/** One frame of the edge scroll: faster the nearer the edge, and on while the pointer stays there. */
const edgeScroll = () => {
    scrolling = 0;
    const current = drag.value;
    const scroller = body.value;

    if (!current || !scroller) {
        return;
    }

    const rect = scroller.getBoundingClientRect();
    const speed = (gap: number) =>
        Math.ceil(((EDGE - Math.max(gap, 0)) / EDGE) * 16);
    const left = current.x - (rect.left + (corner.value?.offsetWidth ?? 0));
    const right = rect.right - current.x;
    // Up only while rows hide under the sticky hour header, down only while they run past the window.
    const ceiling = head.value?.getBoundingClientRect().bottom ?? 0;
    const top = rect.top < ceiling ? current.y - ceiling : EDGE;
    const bottom =
        rect.bottom > window.innerHeight
            ? window.innerHeight - current.y
            : EDGE;
    const dx = left < EDGE ? -speed(left) : right < EDGE ? speed(right) : 0;
    const dy = top < EDGE ? -speed(top) : bottom < EDGE ? speed(bottom) : 0;
    const before = [scroller.scrollLeft, window.scrollY];

    if (dx) {
        scroller.scrollLeft += dx;
    }

    if (dy) {
        window.scrollBy(0, dy);
    }

    if (scroller.scrollLeft !== before[0] || window.scrollY !== before[1]) {
        follow();
        scrolling = requestAnimationFrame(edgeScroll);
    }
};
const onDrag = (event: PointerEvent) => {
    if (!drag.value) {
        return;
    }

    drag.value = { ...drag.value, x: event.clientX, y: event.clientY };
    follow();
    dragged = true;

    if (!scrolling) {
        scrolling = requestAnimationFrame(edgeScroll);
    }
};
const stopListening = () => {
    window.removeEventListener('pointermove', onDrag);
    window.removeEventListener('pointerup', endDrag);
    window.removeEventListener('pointercancel', cancelDrag);
    cancelAnimationFrame(scrolling);
    scrolling = 0;
    drag.value = null;
};
const unguard = () => {
    window.removeEventListener('click', swallowClick, true);
    window.removeEventListener('pointerdown', unguard, true);
    window.removeEventListener('keydown', unguard, true);
};
const swallowClick = (event: MouseEvent) => {
    event.stopPropagation();
    event.preventDefault();
    unguard();
};
const endDrag = () => {
    const current = drag.value;
    const moved = dragged;
    stopListening();

    if (moved) {
        window.addEventListener('click', swallowClick, true);
        window.addEventListener('pointerdown', unguard, true);
        window.addEventListener('keydown', unguard, true);
    }

    if (current && moved) {
        void request(
            current.bar.event,
            current.lane,
            current.start,
            current.end,
        );
    }
};
const cancelDrag = () => stopListening();
const open = (bar: Bar, event: MouseEvent) => {
    if (event.button === 0 || event.button === 1) {
        emit('open', {
            id: bar.event.id,
            extendedProps: bar.event.extendedProps,
            jsEvent: event,
        });
    }
};

// The ghost: the slot a click would book, under the cursor, snapped to the step and cut short by the next taken stretch. Over taken time, nothing.
const hover = ref<{ resourceId: string; start: number; end: number } | null>(
    null,
);
/** The slot a booking at `start` would take: the default length, cut short by the next taken stretch; null over taken time. */
const slotFrom = (resourceId: string, start: number) => {
    if (clashes(resourceId, start, start + props.stepMinutes)) {
        return null;
    }

    const next = Math.min(
        ...takenIn(resourceId)
            .map(([s]) => s)
            .filter((s) => s > start),
        to.value,
    );

    return {
        resourceId,
        start,
        end: Math.min(start + props.defaultMinutes, next),
    };
};
const slotAt = (resourceId: string, lane: HTMLElement, clientX: number) => {
    const rect = lane.getBoundingClientRect();
    const ratio = Math.min(Math.max((clientX - rect.left) / rect.width, 0), 1);

    return slotFrom(
        resourceId,
        from.value +
            Math.min(
                Math.floor((ratio * span.value) / props.stepMinutes),
                Math.floor(span.value / props.stepMinutes) - 1,
            ) *
                props.stepMinutes,
    );
};
const hoverAt = (resourceId: string, event: PointerEvent) => {
    keyed.value = false;
    hover.value =
        props.canCreate && !drag.value
            ? slotAt(
                  resourceId,
                  event.currentTarget as HTMLElement,
                  event.clientX,
              )
            : null;
};
const createAt = (resourceId: string, event: MouseEvent) => {
    if (!props.canCreate) {
        return;
    }

    const slot = slotAt(
        resourceId,
        event.currentTarget as HTMLElement,
        event.clientX,
    );

    if (slot) {
        emit('create', {
            resourceId,
            start: timeOf(slot.start),
            end: timeOf(slot.end),
        });
    }
};

// The keyboard path to book on the grid: a focused lane offers its first free slot as the ghost (and says so); ← and → move it a step, skipping taken
// time; Enter asks to book it, as a click would.
const keyed = ref(false);
const seek = (resourceId: string, at: number, direction: 1 | -1) => {
    for (
        let m = at;
        m >= from.value && m + props.stepMinutes <= to.value;
        m += direction * props.stepMinutes
    ) {
        const slot = slotFrom(resourceId, m);

        if (slot) {
            return slot;
        }
    }

    return null;
};
const laneFocus = (resourceId: string) => {
    if (props.canCreate) {
        keyed.value = true;
        hover.value = seek(resourceId, from.value, 1);
    }
};
const laneBlur = () => {
    if (keyed.value) {
        hover.value = null;
        keyed.value = false;
    }
};
const laneKey = (resourceId: string, event: KeyboardEvent) => {
    if (!props.canCreate) {
        return;
    }

    const current = hover.value?.resourceId === resourceId ? hover.value : null;

    if (event.key === 'Enter' || event.key === ' ') {
        event.preventDefault();

        if (current) {
            emit('create', {
                resourceId,
                start: timeOf(current.start),
                end: timeOf(current.end),
            });
        }
    } else if (event.key === 'ArrowLeft' || event.key === 'ArrowRight') {
        event.preventDefault();
        const direction = event.key === 'ArrowLeft' ? -1 : 1;
        keyed.value = true;
        hover.value =
            seek(
                resourceId,
                (current?.start ?? from.value) + direction * props.stepMinutes,
                direction,
            ) ?? current;
    }
};

// The hour header sits outside the sideways scroll (so it can stick under the shell as the page scrolls) and follows it; its first cell stays put.
const scrolled = ref(0);

// The phone: one room at a time, its day in order, free stretches to tap.
const picked = ref(resources.value[0]?.id ?? '');
watch(resources, (list) => {
    if (!list.some((r) => r.id === picked.value)) {
        picked.value = list[0]?.id ?? '';
    }
});
const day = computed(() => {
    const id = picked.value;
    const items = [
        ...(barsOf.value[id] ?? []).map((bar) => ({
            kind: 'event' as const,
            start: bar.start,
            end: bar.end,
            bar,
        })),
        ...(blocksOf.value[id] ?? []).map((block) => ({
            kind: 'blocked' as const,
            start: block.s,
            end: block.e,
            label: block.label,
        })),
        ...freeStretches(takenIn(id), from.value, to.value).map(
            ([start, end]) => ({ kind: 'free' as const, start, end }),
        ),
    ];

    return items.sort((a, b) => a.start - b.start);
});
const pickerOptions = computed(() =>
    props.groups.flatMap((group) =>
        group.resources.map((r) => ({
            value: r.id,
            label: `${r.title} · ${group.title}`,
        })),
    ),
);
const book = (start: number, end: number) =>
    emit('create', {
        resourceId: picked.value,
        start: timeOf(start),
        end: timeOf(Math.min(start + props.defaultMinutes, end)),
    });
const barLabel = (bar: Bar, resource: TimelineResource) =>
    [
        bar.event.title,
        range(bar.begins, bar.ends),
        resource.title,
        bar.event.reason ||
            (bar.event.variant ? VARIANT[bar.event.variant] : null),
    ]
        .filter(Boolean)
        .join(', ');
const barClass = (bar: Bar) => [
    ...eventClass(bar.event),
    bar.begins < from.value && 'rounded-l-none',
    bar.ends > to.value && 'rounded-r-none',
];
</script>

<template>
    <div class="@container flex min-w-0 flex-col gap-3" data-resource-timeline>
        <div
            v-if="!hideTitle || $slots.toolbar"
            class="flex flex-wrap items-center justify-between gap-3"
        >
            <component
                :is="fullCalendar"
                v-if="!hideTitle"
                :key="date"
                :options="options"
                class="min-w-0 flex-1"
            />
            <div
                v-if="$slots.toolbar"
                class="flex min-w-0 flex-wrap items-center gap-2"
                data-timeline-toolbar
            >
                <slot name="toolbar" />
            </div>
        </div>
        <p
            v-if="refusal"
            class="text-destructive-text text-sm"
            role="alert"
            data-resource-timeline-refusal
        >
            {{ refusal }}
        </p>
        <section
            :class="[
                'bg-card border-border isolate rounded-xl border text-sm shadow-xs [--avatar-ring:var(--card)]',
                switchAt.grid,
            ]"
            :aria-label="caption"
            :style="{
                '--hours': hours.length,
                '--resource-width': resourceWidth,
                '--line': compact ? '2rem' : '3.5rem',
                '--timeline-width': `calc(${resourceWidth} + ${hours.length} * ${fit ? 2.5 : 4.5}rem)`,
            }"
        >
            <span v-if="nowLabel !== null" class="sr-only"
                >Now, {{ nowLabel }}</span
            >
            <div
                ref="head"
                class="bg-card border-border sticky top-(--shell-top,0px) z-20 overflow-hidden rounded-t-xl border-b"
                aria-hidden="true"
                data-timeline-head
            >
                <div
                    class="grid min-w-(--timeline-width) translate-x-(--scroll) grid-cols-[var(--resource-width)_1fr]"
                    :style="{ '--scroll': `${-scrolled}px` }"
                >
                    <div
                        ref="corner"
                        class="bg-card border-border text-muted-foreground sticky left-0 z-10 translate-x-(--scroll) border-r px-4 py-2 text-xs font-medium"
                        :style="{ '--scroll': `${scrolled}px` }"
                    >
                        {{ resourceLabel }}
                    </div>
                    <div ref="axis" class="relative h-8">
                        <span
                            ref="ruler"
                            class="pointer-events-none absolute top-0 left-0 text-xs whitespace-nowrap opacity-0"
                        />
                        <span
                            v-for="{ m, i } in labels"
                            :key="m"
                            class="text-muted-foreground absolute top-2 left-(--at) px-1 text-xs whitespace-nowrap"
                            :style="{ '--at': `${(i * 60 * 100) / span}%` }"
                            >{{ clockLabel(m, clock, locale, true) }}</span
                        >
                        <span
                            v-if="now !== null"
                            class="bg-destructive text-destructive-foreground before:bg-destructive absolute top-1.5 left-(--at) -translate-x-1/2 rounded-full px-1.5 py-0.5 text-xs leading-none font-medium whitespace-nowrap tabular-nums before:absolute before:top-full before:left-1/2 before:-ml-px before:h-4 before:w-0.5"
                            :style="{ '--at': `${now * 100}%` }"
                            data-timeline-now-label
                            >{{ nowLabel }}</span
                        >
                    </div>
                </div>
            </div>
            <div
                ref="body"
                class="overflow-x-auto rounded-b-xl"
                data-timeline-body
                @scroll="scrolled = ($event.target as HTMLElement).scrollLeft"
            >
                <div class="relative min-h-24 min-w-(--timeline-width)">
                    <!-- One now-line for the whole grid, through the floors' headings; first, so the bars paint over it and keep their labels. -->
                    <span
                        v-if="now !== null"
                        class="bg-destructive ring-destructive/20 pointer-events-none absolute inset-y-0 left-(--at) -ml-px w-0.5 ring-2"
                        :style="{
                            '--at': `calc(var(--resource-width) + (100% - var(--resource-width)) * ${now})`,
                        }"
                        aria-hidden="true"
                        data-timeline-now
                    />
                    <section
                        v-for="group in groups"
                        :key="group.id"
                        :aria-label="group.title"
                        data-timeline-group
                    >
                        <component
                            :is="hideTitle ? 'h2' : 'h3'"
                            class="bg-muted/60 border-border border-b"
                        >
                            <button
                                type="button"
                                class="text-foreground sticky left-0 flex w-(--resource-width) items-center gap-2 px-4 py-1.5 text-left text-xs font-semibold"
                                :aria-expanded="!collapsed.has(group.id)"
                                data-timeline-group-toggle
                                @click="toggle(group)"
                            >
                                <span aria-hidden="true">{{
                                    collapsed.has(group.id) ? '▸' : '▾'
                                }}</span>
                                {{ group.title }}
                                <span class="text-muted-foreground font-normal"
                                    >· {{ group.resources.length }}</span
                                >
                            </button>
                        </component>
                        <ul v-show="!collapsed.has(group.id)" role="list">
                            <li
                                v-for="resource in group.resources"
                                :key="resource.id"
                                class="border-border grid grid-cols-[var(--resource-width)_1fr] border-b last:border-b-0"
                                :data-timeline-row="resource.id"
                            >
                                <div
                                    :class="[
                                        'bg-card border-border sticky left-0 z-10 flex min-w-0 flex-col justify-center border-r',
                                        compact ? 'px-3 py-1' : 'px-4 py-1.5',
                                    ]"
                                >
                                    <MiddleTruncate
                                        :value="resource.title"
                                        kind="file"
                                        class="font-medium"
                                        data-timeline-resource-title
                                    />
                                    <span
                                        v-if="resource.detail && !compact"
                                        class="text-muted-foreground truncate text-xs"
                                        >{{ resource.detail }}</span
                                    >
                                </div>
                                <div
                                    :class="[
                                        'relative isolate h-[calc(var(--lines)*var(--line))] bg-[repeating-linear-gradient(to_right,var(--border)_0_1px,transparent_1px_calc(100%/var(--hours)))]',
                                        canCreate &&
                                            'focus-visible:outline-ring cursor-pointer focus-visible:outline-2 focus-visible:-outline-offset-2',
                                    ]"
                                    :style="{ '--lines': linesOf(resource.id) }"
                                    :tabindex="canCreate ? 0 : undefined"
                                    :role="canCreate ? 'group' : undefined"
                                    :aria-label="
                                        canCreate
                                            ? `Book ${resource.title}`
                                            : undefined
                                    "
                                    :aria-describedby="
                                        canCreate
                                            ? `${resource.id}-timeline-slot`
                                            : undefined
                                    "
                                    data-timeline-lane
                                    @click.self="createAt(resource.id, $event)"
                                    @pointermove="hoverAt(resource.id, $event)"
                                    @pointerleave="!keyed && (hover = null)"
                                    @focus="laneFocus(resource.id)"
                                    @blur="laneBlur"
                                    @keydown.self="laneKey(resource.id, $event)"
                                >
                                    <span
                                        v-if="canCreate"
                                        :id="`${resource.id}-timeline-slot`"
                                        class="sr-only"
                                        aria-live="polite"
                                        >{{
                                            keyed &&
                                            hover?.resourceId === resource.id
                                                ? `${range(hover.start, hover.end)}. Enter books it; ← and → choose another time.`
                                                : ''
                                        }}</span
                                    >
                                    <span
                                        v-if="hover?.resourceId === resource.id"
                                        class="border-primary bg-primary/10 text-foreground pointer-events-none absolute inset-y-1.5 left-(--left) z-10 flex w-(--width) items-center overflow-hidden rounded-sm border border-dashed px-1.5 text-xs whitespace-nowrap"
                                        :style="{
                                            '--left': at(hover.start),
                                            '--width': length(
                                                hover.start,
                                                hover.end,
                                            ),
                                        }"
                                        aria-hidden="true"
                                        data-timeline-ghost
                                        >{{
                                            range(hover.start, hover.end)
                                        }}</span
                                    >
                                    <span
                                        v-for="block in blocksOf[resource.id] ??
                                        []"
                                        :key="`${block.start}-${block.label}`"
                                        class="border-muted-foreground/60 absolute inset-y-1.5 left-(--left) w-(--width) rounded-sm border border-dashed bg-[repeating-linear-gradient(135deg,var(--muted)_0_6px,transparent_6px_12px)]"
                                        :style="{
                                            '--left': at(block.s),
                                            '--width': length(block.s, block.e),
                                        }"
                                        :title="`${block.label}, ${range(block.s, block.e)}`"
                                        data-timeline-blocked
                                        ><span class="sr-only"
                                            >{{ block.label }},
                                            {{ range(block.s, block.e) }}</span
                                        ></span
                                    >
                                    <div
                                        v-for="bar in barsOf[resource.id] ?? []"
                                        :key="bar.event.id"
                                        :class="[
                                            'group absolute top-(--top) left-(--left) z-10 h-[calc(var(--line)-0.75rem)] w-(--width) min-w-0 rounded-sm border shadow-xs',
                                            barClass(bar),
                                            drag?.bar.event.id ===
                                                bar.event.id ||
                                            busy === bar.event.id
                                                ? 'opacity-40'
                                                : '',
                                        ]"
                                        :style="{
                                            '--top': `calc(${bar.line} * var(--line) + 0.375rem)`,
                                            '--left': at(bar.start),
                                            '--width': length(
                                                bar.start,
                                                bar.end,
                                            ),
                                        }"
                                        :aria-busy="
                                            busy === bar.event.id
                                                ? 'true'
                                                : undefined
                                        "
                                        :data-timeline-event="bar.event.id"
                                        :data-calendar-variant="
                                            bar.event.variant ?? undefined
                                        "
                                        :data-timeline-narrow="
                                            narrow.has(bar.event.id) ||
                                            undefined
                                        "
                                        :data-timeline-tiny="
                                            tiny.has(bar.event.id) || undefined
                                        "
                                    >
                                        <button
                                            type="button"
                                            :class="[
                                                'focus-visible:outline-ring flex size-full min-w-0 flex-col justify-center overflow-hidden rounded-sm px-1.5 text-left text-xs leading-tight select-none focus-visible:outline-2 focus-visible:outline-offset-1',
                                                bar.movable && 'cursor-grab',
                                                bar.begins < from && 'pl-3.5',
                                                bar.ends > to && 'pr-3.5',
                                            ]"
                                            :aria-label="
                                                barLabel(bar, resource)
                                            "
                                            :title="barLabel(bar, resource)"
                                            :aria-keyshortcuts="
                                                bar.movable
                                                    ? 'ArrowLeft ArrowRight Shift+ArrowLeft Shift+ArrowRight'
                                                    : undefined
                                            "
                                            @pointerdown="
                                                startDrag(bar, 'move', $event)
                                            "
                                            @click="open(bar, $event)"
                                            @auxclick="open(bar, $event)"
                                            @keydown="stepKey(bar, $event)"
                                        >
                                            <template
                                                v-if="tiny.has(bar.event.id)"
                                            />
                                            <span
                                                v-else-if="
                                                    compact ||
                                                    narrow.has(bar.event.id)
                                                "
                                                :class="[
                                                    'font-medium break-normal',
                                                    compact
                                                        ? 'truncate'
                                                        : 'line-clamp-2',
                                                ]"
                                                >{{ bar.event.title }}</span
                                            >
                                            <template v-else>
                                                <span
                                                    class="truncate font-medium"
                                                    >{{ bar.event.title }}</span
                                                >
                                                <!-- A space between the lines, so the visible text reads as the name's opening words (WCAG 2.5.3). -->
                                                {{ ' ' }}
                                                <span class="truncate">{{
                                                    range(bar.begins, bar.ends)
                                                }}</span>
                                            </template>
                                        </button>
                                        <ChevronLeft
                                            v-if="bar.begins < from"
                                            class="pointer-events-none absolute top-1/2 left-0 size-3.5 -translate-y-1/2"
                                            aria-hidden="true"
                                            data-timeline-continues="start"
                                        />
                                        <ChevronRight
                                            v-if="bar.ends > to"
                                            class="pointer-events-none absolute top-1/2 right-0 size-3.5 -translate-y-1/2"
                                            aria-hidden="true"
                                            data-timeline-continues="end"
                                        />
                                        <span
                                            v-if="bar.movable && bar.ends <= to"
                                            class="absolute inset-y-0 right-0 w-2 cursor-ew-resize"
                                            aria-hidden="true"
                                            data-timeline-resize
                                            @pointerdown.stop="
                                                startDrag(bar, 'resize', $event)
                                            "
                                        />
                                        <div
                                            v-if="bar.movable"
                                            class="absolute inset-y-0 right-2 flex items-center opacity-0 group-focus-within:opacity-100 group-hover:opacity-100"
                                        >
                                            <Dropdown
                                                :aria-label="`Move ${bar.event.title} to…`"
                                                data-timeline-move
                                            >
                                                <DropdownMenuLabel
                                                    >Another
                                                    {{
                                                        resourceLabel.toLowerCase()
                                                    }}, same
                                                    time</DropdownMenuLabel
                                                >
                                                <DropdownItem
                                                    v-for="other in resources.filter(
                                                        (r) =>
                                                            r.id !==
                                                            resource.id,
                                                    )"
                                                    :key="other.id"
                                                    as="button"
                                                    :on-chosen="
                                                        () =>
                                                            request(
                                                                bar.event,
                                                                other.id,
                                                                bar.start,
                                                                bar.end,
                                                            )
                                                    "
                                                    >{{ other.title
                                                    }}<template
                                                        v-if="
                                                            clashes(
                                                                other.id,
                                                                bar.start,
                                                                bar.end,
                                                            )
                                                        "
                                                    >
                                                        · taken</template
                                                    ></DropdownItem
                                                >
                                            </Dropdown>
                                        </div>
                                    </div>
                                    <span
                                        v-if="drag && drag.lane === resource.id"
                                        class="border-ring bg-card/80 pointer-events-none absolute inset-y-1.5 left-(--left) z-20 flex w-(--width) min-w-0 items-center overflow-hidden rounded-sm border-2 border-dashed px-1.5 text-xs whitespace-nowrap"
                                        :style="{
                                            '--left': at(
                                                Math.max(drag.start, from),
                                            ),
                                            '--width': length(
                                                Math.max(drag.start, from),
                                                Math.min(drag.end, to),
                                            ),
                                        }"
                                        aria-hidden="true"
                                        data-timeline-drop
                                        >{{ range(drag.start, drag.end) }}</span
                                    >
                                </div>
                            </li>
                        </ul>
                    </section>
                </div>
            </div>
        </section>
        <section
            :class="['flex flex-col gap-3', switchAt.list]"
            :aria-label="caption"
        >
            <Select
                v-model="picked"
                :options="pickerOptions"
                :aria-label="resourceLabel"
                data-timeline-picker
            />
            <ol class="flex flex-col">
                <li
                    v-for="item in day"
                    :key="`${item.kind}-${item.start}`"
                    class="border-border flex items-center gap-3 border-b py-2 last:border-b-0"
                    :data-timeline-item="item.kind"
                >
                    <span
                        class="text-muted-foreground w-32 shrink-0 text-xs tabular-nums"
                        >{{
                            item.kind === 'event'
                                ? range(item.bar.begins, item.bar.ends)
                                : range(item.start, item.end)
                        }}</span
                    >
                    <button
                        v-if="item.kind === 'event'"
                        type="button"
                        :class="[
                            'min-w-0 flex-1 truncate rounded-sm border px-2 py-1.5 text-left text-sm font-medium',
                            barClass(item.bar),
                        ]"
                        :data-calendar-variant="
                            item.bar.event.variant ?? undefined
                        "
                        :aria-label="
                            item.bar.event.reason || item.bar.event.variant
                                ? `${item.bar.event.title}, ${item.bar.event.reason || VARIANT[item.bar.event.variant!]}`
                                : undefined
                        "
                        @click="open(item.bar, $event)"
                    >
                        {{ item.bar.event.title }}
                    </button>
                    <span
                        v-else-if="item.kind === 'blocked'"
                        class="text-muted-foreground flex-1 text-sm"
                        >{{ item.label }}</span
                    >
                    <template v-else>
                        <span class="text-muted-foreground flex-1 text-sm"
                            >Free</span
                        >
                        <button
                            v-if="canCreate"
                            type="button"
                            class="text-foreground decoration-foreground/40 hover:decoration-foreground focus-visible:outline-ring rounded-sm text-sm font-medium underline underline-offset-4 focus-visible:outline-2 focus-visible:outline-offset-2"
                            :aria-label="`${createLabel} ${titleOf(picked)} at ${label(item.start)}`"
                            data-timeline-book
                            @click="book(item.start, item.end)"
                        >
                            {{ createLabel }}
                        </button>
                    </template>
                </li>
            </ol>
        </section>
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
