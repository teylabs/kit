import { h } from 'vue';
import { TONE_BADGE, type Tone } from '@/components/Kit/Feedback/tones';
import { hourCycle, type Clock } from '@/components/Kit/Data/dateTime';
import type { BoardDay, BoardMoveCheck } from './resourceBoard';

// ResourceTimeline's types, its FullCalendar plugin and its time arithmetic (docs/calendar.md › ResourceTimeline). FullCalendar is the host's dependency, as
// for ResourceBoard: it names the day in its toolbar, its own grid collapses to nothing, and the timeline draws rooms × hours itself (FullCalendar's
// resource timeline is premium). Every time is the location's wall clock as 'HH:mm' on the shown day, never shifted.

/** A row: a room, a desk, a person. `detail` is a muted second line, such as "8 people · combined". */
export type TimelineResource = {
    id: string;
    title: string;
    detail?: string | null;
};

/** Rows grouped under a heading the person can collapse, such as a floor. */
export type TimelineGroup = {
    id: string;
    title: string;
    resources: TimelineResource[];
};

/**
 * A bar, from `start` to `end` ('HH:mm', `end` may be '24:00'). `tone` is a kit tone or `primary` (the theme's primary colour, filled; info without one).
 * `variant` is `held` (a provisional booking: hatched, read "Held"), `hold` (staff time that blocks the room, such as cleaning or tear-down: hatched
 * densely the other way, slate without a tone, read "Unavailable") or `noShow` (outlined and struck through, read "No-show"; it doesn't take the room).
 * `reason` is read after the title, time and room in place of the variant's word, such as "Closed for cleaning" ("Cleaning, 6:00 AM – 7:30 AM, Nourish
 * Kitchen, Closed for cleaning"); the kit composes the rest so the name keeps the bar's visible text in order (WCAG 2.5.3). `editable: false` keeps one
 * bar still on a board that moves.
 */
export type TimelineEvent<Extra = Record<string, unknown>> = {
    id: string;
    title: string;
    start: string;
    end: string;
    resourceId: string;
    tone?: Tone | 'primary' | null;
    variant?: 'held' | 'hold' | 'noShow' | null;
    reason?: string | null;
    editable?: boolean;
    extendedProps: Extra;
};

/** Time a room can't be booked though nothing of its own is there, such as a combined space's booking on its parts: hatched, labelled, never moved. */
export type TimelineBlock = {
    resourceId: string;
    start: string;
    end: string;
    label: string;
};

/** A drag, a resize, a step key or a "Move to…" choice: from where to where. */
export type TimelineMove = {
    eventId: string;
    from: { resourceId: string; start: string; end: string };
    to: { resourceId: string; start: string; end: string };
};

/** The host's answer before a move, as for ResourceBoard: nothing to go ahead, `{ warn }` to ask in a Dialog, `{ refuse }` to put the bar back. */
export type TimelineMoveCheck = BoardMoveCheck;

/** A free stretch clicked (or tapped on a phone): where a new booking would go. */
export type TimelineSlot = { resourceId: string; start: string; end: string };

/** How a screen reader and a tooltip read a bar's variant. */
export const VARIANT = {
    held: 'Held',
    hold: 'Unavailable',
    noShow: 'No-show',
} as const;

/** A bar's tone: its own, else slate for a hold (no one's booking; its stripes stand off slate better than neutral) and info for the rest. */
export const barTone = (event: Pick<TimelineEvent, 'tone' | 'variant'>) =>
    event.tone ?? (event.variant === 'hold' ? 'slate' : 'info');

// Whole class strings per hatch: stripes of the bar's own text colour at 18% over its fill (the strongest that keeps that text at 4.5:1 on a stripe in every
// tone, light and dark, while a stripe stands off the fill enough to read at 1x; tests/KitTokenContrastCheck.php). A hold leans the other way at half the
// period, so a room's staff time never reads as a pending booking.
const HATCH = {
    held: 'bg-[repeating-linear-gradient(135deg,transparent_0_6px,color-mix(in_oklab,currentColor_18%,transparent)_6px_12px)]',
    hold: 'bg-[repeating-linear-gradient(45deg,transparent_0_3px,color-mix(in_oklab,currentColor_18%,transparent)_3px_6px)]',
} as const;

/** A bar's tone and variant classes, shared by ResourceTimeline, ResourceWeek's list and TimelineSwatch. */
export const eventClass = (event: Pick<TimelineEvent, 'tone' | 'variant'>) => {
    const tone = barTone(event);

    return [
        tone !== 'primary'
            ? TONE_BADGE[tone]
            : event.variant === 'noShow'
              ? 'border-primary text-foreground'
              : 'border-primary bg-primary text-primary-foreground',
        (event.variant === 'held' || event.variant === 'hold') &&
            HATCH[event.variant],
        event.variant === 'noShow' &&
            'border-dashed bg-transparent line-through',
    ];
};

/** Overlapping bars take lines in a row: each, by start, the first line free by then. Sets `line` on each and returns how many lines the row takes. */
export const stackLines = (
    row: { start: number; end: number; line: number }[],
): number => {
    const ends: number[] = [];

    for (const bar of [...row].sort(
        (a, b) => a.start - b.start || a.end - b.end,
    )) {
        bar.line = ends.findIndex((end) => end <= bar.start);

        if (bar.line === -1) {
            bar.line = ends.length;
        }

        ends[bar.line] = bar.end;
    }

    return Math.max(1, ends.length);
};

/** 'HH:mm' to minutes after midnight. */
export const minutesOf = (time: string): number => {
    const [hours, minutes] = time.split(':').map(Number);

    return hours * 60 + minutes;
};

/** Minutes after midnight to 'HH:mm' ('24:00' for the end of the day). */
export const timeOf = (minutes: number): string =>
    `${String(Math.floor(minutes / 60)).padStart(2, '0')}:${String(minutes % 60).padStart(2, '0')}`;

/** Minutes as the viewer reads a time of day: their 12- or 24-hour clock, in their locale. Formatted in UTC so nothing shifts. */
export const clockLabel = (
    minutes: number,
    clock: Clock,
    locale: string,
    hourOnly = false,
): string =>
    new Intl.DateTimeFormat(locale, {
        hour: 'numeric',
        ...(hourOnly ? {} : { minute: '2-digit' }),
        timeZone: 'UTC',
        ...hourCycle(clock),
    }).format(new Date(Date.UTC(2000, 0, 1, 0, minutes % 1440)));

/** The stretches of [from, to) no span covers, in order. */
export const freeStretches = (
    spans: [number, number][],
    from: number,
    to: number,
): [number, number][] => {
    const free: [number, number][] = [];
    let at = from;

    for (const [start, end] of [...spans].sort((a, b) => a[0] - b[0])) {
        if (start > at) {
            free.push([at, Math.min(start, to)]);
        }

        at = Math.max(at, end);

        if (at >= to) {
            break;
        }
    }

    if (at < to) {
        free.push([at, to]);
    }

    return free.filter(([start, end]) => end > start);
};

/** The date and minute it is now in an IANA zone, for the now-line. */
export const nowIn = (
    timeZone: string,
    at: number = Date.now(),
): { date: string; minutes: number } => {
    const parts = Object.fromEntries(
        new Intl.DateTimeFormat('en-CA', {
            timeZone,
            year: 'numeric',
            month: '2-digit',
            day: '2-digit',
            hour: '2-digit',
            minute: '2-digit',
            hourCycle: 'h23',
        })
            .formatToParts(new Date(at))
            .map((part) => [part.type, part.value]),
    );

    return {
        date: `${parts.year}-${parts.month}-${parts.day}`,
        minutes: Number(parts.hour) * 60 + Number(parts.minute),
    };
};

/** The plugin: one view, `resourceTimeline`, one day long, so FullCalendar's toolbar title names the day. Its own grid collapses to nothing (`height: 0`). */
export function resourceTimelinePlugin() {
    return {
        name: 'resource-timeline',
        views: {
            resourceTimeline: {
                duration: { days: 1 },
                content: () => h('span', { hidden: true }),
                height: 0,
            },
        },
    };
}

/** ResourceWeek's column: ResourceBoard's day, with `href` to that day's own view (the Day zoom) when the page has one. */
export type WeekDay = BoardDay & { href?: string | null };

/** ResourceWeek's bar: a timeline event on `date` (`YYYY-MM-DD`), read-only, so no `editable` or `extendedProps`. */
export type WeekEvent = Omit<TimelineEvent, 'editable' | 'extendedProps'> & {
    date: string;
};
