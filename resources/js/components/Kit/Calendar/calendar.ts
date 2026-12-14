import { cn } from '@/components/Kit/utils';
import type { Tone } from '@/components/Kit/Feedback/tones';

// Calendar's types and its look (docs/calendar.md). FullCalendar (free @fullcalendar/vue3 v7, MIT) is the host's dependency, never the kit's: the page
// passes the FullCalendar component and its plugins in, so nothing in the kit imports it and an app without a calendar builds without it. The look is FullCalendar's skeleton.css (the host imports it) plus the class names below: Tailwind on the kit's tokens, forked from
// FullCalendar's own Shadcn "classic" flavour (MIT), so no theme or palette stylesheet is loaded and dark mode follows the tokens.

/** The views a server can ask for: one day or one week on a time grid, or a month of days. Below md, a week or a month is a list (with the list plugin). */
export type CalendarView = 'day' | 'week' | 'month';

/** An event as the server sends it: times in the location's wall clock (`YYYY-MM-DDTHH:mm:ss`, or `YYYY-MM-DD` when all day), never shifted. */
export type CalendarEvent<Extra = Record<string, unknown>> = {
    id: string;
    title: string;
    start: string;
    end?: string | null;
    allDay?: boolean;
    /** A kit tone for the event's colour: its pale background, strong text and border. Without one it is the primary colour. */
    tone?: Tone | null;
    /** `held` (provisional, such as a booking awaiting payment) is hatched; `noShow` (the guest didn't come) is faded to a dashed outline and struck through. Each also reads its
     * state to a screen reader ("Held", "No-show"), so the pattern never carries the meaning alone. */
    variant?: CalendarEventVariant | null;
    /** false keeps this one event still when the calendar is `editable`. */
    editable?: boolean;
    extendedProps?: Extra;
};

/** How an event is drawn beyond its tone: hatched while held, faded once a no-show. */
export type CalendarEventVariant = 'held' | 'noShow';

/** The words a screen reader hears after a variant's title. */
export const CALENDAR_VARIANT_LABEL: Record<CalendarEventVariant, string> = {
    held: 'Held',
    noShow: 'No-show',
};

/** The server's real URLs for moving the calendar: the period before and after, today's, and each view of this period. Each is a visit. */
export type CalendarNav = {
    previous?: string;
    next?: string;
    today?: string;
    day?: string;
    week?: string;
    month?: string;
};

/** An empty slot clicked: where a new booking would start. `allDay` for a day in the month grid. */
export type CalendarSlot = { start: string; allDay: boolean };

/** An event clicked. */
export type CalendarOpen<Extra = Record<string, unknown>> = {
    id: string;
    extendedProps: Extra;
    /** The click (or middle-click) itself, so the page can open a new tab on ctrl, cmd or the middle button. */
    jsEvent: MouseEvent;
};

/** An event dragged or resized: where the person put it. The calendar has already put it back; the page saves it and the server redraws. */
export type CalendarChange<Extra = Record<string, unknown>> = {
    id: string;
    start: string;
    end: string;
    allDay: boolean;
    extendedProps: Extra;
};

/** FullCalendar's view name for a kit view, and for the list it becomes on a phone. */
export const fullCalendarView = (view: CalendarView, list: boolean): string =>
    list && view !== 'day'
        ? view === 'week'
            ? 'listWeek'
            : 'listMonth'
        : { day: 'timeGridDay', week: 'timeGridWeek', month: 'dayGridMonth' }[
              view
          ];

/** A date as the wall-clock string the page's events use, from the date FullCalendar built in the browser's zone for that wall-clock time. */
export function wallClock(date: Date, allDay = false): string {
    const pad = (n: number) => String(n).padStart(2, '0');
    const day = `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}`;

    return allDay
        ? day
        : `${day}T${pad(date.getHours())}:${pad(date.getMinutes())}:00`;
}

// Whole class strings per tone (Tailwind finds classes by scanning the source): the event's colour, text and border as CSS variables FullCalendar reads.
const TONE_EVENT: Record<
    Tone,
    { color: string; contrastColor: string; className: string }
> = {
    neutral: {
        color: 'var(--kit-tone-neutral-bg)',
        contrastColor: 'var(--kit-tone-neutral-fg)',
        className:
            '[--kit-event-border:var(--kit-tone-neutral-border)] [--kit-event-dot:var(--kit-tone-neutral-dot)]',
    },
    info: {
        color: 'var(--kit-tone-info-bg)',
        contrastColor: 'var(--kit-tone-info-fg)',
        className:
            '[--kit-event-border:var(--kit-tone-info-border)] [--kit-event-dot:var(--kit-tone-info-dot)]',
    },
    success: {
        color: 'var(--kit-tone-success-bg)',
        contrastColor: 'var(--kit-tone-success-fg)',
        className:
            '[--kit-event-border:var(--kit-tone-success-border)] [--kit-event-dot:var(--kit-tone-success-dot)]',
    },
    warning: {
        color: 'var(--kit-tone-warning-bg)',
        contrastColor: 'var(--kit-tone-warning-fg)',
        className:
            '[--kit-event-border:var(--kit-tone-warning-border)] [--kit-event-dot:var(--kit-tone-warning-dot)]',
    },
    danger: {
        color: 'var(--kit-tone-error-bg)',
        contrastColor: 'var(--kit-tone-error-fg)',
        className:
            '[--kit-event-border:var(--kit-tone-error-border)] [--kit-event-dot:var(--kit-tone-error-dot)]',
    },
    purple: {
        color: 'var(--kit-tone-purple-bg)',
        contrastColor: 'var(--kit-tone-purple-fg)',
        className:
            '[--kit-event-border:var(--kit-tone-purple-border)] [--kit-event-dot:var(--kit-tone-purple-dot)]',
    },
    teal: {
        color: 'var(--kit-tone-teal-bg)',
        contrastColor: 'var(--kit-tone-teal-fg)',
        className:
            '[--kit-event-border:var(--kit-tone-teal-border)] [--kit-event-dot:var(--kit-tone-teal-dot)]',
    },
    pink: {
        color: 'var(--kit-tone-pink-bg)',
        contrastColor: 'var(--kit-tone-pink-fg)',
        className:
            '[--kit-event-border:var(--kit-tone-pink-border)] [--kit-event-dot:var(--kit-tone-pink-dot)]',
    },
    orange: {
        color: 'var(--kit-tone-orange-bg)',
        contrastColor: 'var(--kit-tone-orange-fg)',
        className:
            '[--kit-event-border:var(--kit-tone-orange-border)] [--kit-event-dot:var(--kit-tone-orange-dot)]',
    },
    slate: {
        color: 'var(--kit-tone-slate-bg)',
        contrastColor: 'var(--kit-tone-slate-fg)',
        className:
            '[--kit-event-border:var(--kit-tone-slate-border)] [--kit-event-dot:var(--kit-tone-slate-dot)]',
    },
};

// Whole class strings per variant: held hatches the event in its own text colour at 18% (the strongest that keeps that text at 4.5:1 on a stripe in every
// tone, light and dark; tests/KitTokenContrastCheck.php); a no-show loses its fill (a dashed outline in its tone) and
// strikes its title through, its text still at full strength so it keeps its contrast.
const VARIANT_EVENT: Record<CalendarEventVariant, string> = {
    held: 'bg-[repeating-linear-gradient(135deg,transparent_0_6px,color-mix(in_oklab,var(--fc-event-contrast-color)_18%,transparent)_6px_12px)]',
    noShow: 'border-dashed bg-transparent line-through',
};

/** The server's event as FullCalendar's input: its tone as FullCalendar's colour variables. */
export const fullCalendarEvent = (event: CalendarEvent) => ({
    id: event.id,
    title: event.title,
    start: event.start,
    ...(event.end ? { end: event.end } : {}),
    ...(event.allDay !== undefined ? { allDay: event.allDay } : {}),
    ...(event.editable !== undefined ? { editable: event.editable } : {}),
    extendedProps: event.extendedProps ?? {},
    ...(event.tone ? TONE_EVENT[event.tone] : {}),
    ...(event.variant
        ? {
              className: [
                  event.tone ? TONE_EVENT[event.tone].className : '',
                  VARIANT_EVENT[event.variant],
              ].join(' '),
          }
        : {}),
});

type State = Record<string, any>; // eslint-disable-line @typescript-eslint/no-explicit-any

const xxsText = 'text-[0.6875rem]/[1.090909]';
const rowPointerResizer = 'absolute hidden group-hover:block inset-y-0 w-2';
const columnPointerResizer = 'absolute hidden group-hover:block inset-x-0 h-2';
const touchResizer =
    'absolute size-2 rounded-full border border-(--fc-event-color) bg-background';
const dayClass = (info: State) =>
    cn(
        'border-border border',
        info.isMajor && 'border-foreground/20',
        info.isDisabled ? 'bg-muted/60' : info.isToday && 'bg-primary/5',
    );
const slotClass = (info: State) =>
    cn('border-border border', info.isMinor && 'border-dotted');

const dayRowClasses = {
    listItemEventClass: (info: State) =>
        cn(
            'mb-px rounded-sm p-px',
            info.isNarrow ? 'mx-px' : 'mx-0.5',
            info.isSelected ? 'bg-foreground/5' : 'hover:bg-foreground/5',
        ),
    listItemEventBeforeClass: (info: State) =>
        cn('border-4', info.isNarrow ? 'mx-px' : 'mx-1'),
    listItemEventInnerClass: (info: State) =>
        cn(
            'flex flex-row items-center gap-0.5 py-px',
            info.isNarrow ? xxsText : 'text-xs',
        ),
    listItemEventTimeClass: 'shrink-1 overflow-hidden px-px whitespace-nowrap',
    listItemEventTitleClass:
        'shrink-100 overflow-hidden px-px font-semibold whitespace-nowrap',
    rowEventClass: (info: State) =>
        cn(
            info.isStart && [
                'rounded-s-sm',
                info.isNarrow ? 'ms-px' : 'ms-0.5',
            ],
            info.isEnd && ['rounded-e-sm', info.isNarrow ? 'me-px' : 'me-0.5'],
        ),
    rowEventInnerClass: 'gap-0.5 py-px',
    rowEventTimeClass: 'px-px',
    rowEventTitleClass: 'px-px',
    rowMoreLinkClass: (info: State) =>
        cn(
            'hover:bg-foreground/5 mb-px rounded-sm border',
            info.isNarrow
                ? 'border-primary mx-px'
                : 'mx-0.5 self-start border-transparent',
        ),
    rowMoreLinkInnerClass: (info: State) =>
        cn('p-px', info.isNarrow ? xxsText : 'text-xs'),
};

/** The kit's look as FullCalendar class-name options. */
export const calendarClasses = {
    eventColor: 'var(--primary)',
    eventContrastColor: 'var(--primary-foreground)',
    eventClass: (info: State) =>
        cn(
            info.isSelected
                ? ['outline-3', info.isDragging ? 'shadow-lg' : 'shadow-md']
                : 'focus-visible:outline-3',
            'outline-ring/50',
        ),
    backgroundEventColor: 'var(--muted-foreground)',
    backgroundEventClass:
        'bg-[color-mix(in_oklab,var(--fc-event-color)_10%,transparent)]',
    backgroundEventTitleClass: (info: State) =>
        cn(
            'italic opacity-70',
            info.isNarrow ? `p-0.5 ${xxsText}` : 'p-1.5 text-xs',
        ),
    listItemEventClass: 'items-center',
    listItemEventBeforeClass:
        'rounded-full border-(--kit-event-dot,var(--fc-event-color))',
    blockEventClass: (info: State) =>
        cn(
            'group relative border-(--kit-event-border,transparent) bg-(--fc-event-color)',
            info.isDragging && !info.isSelected && 'opacity-75',
        ),
    blockEventInnerClass: 'text-(--fc-event-contrast-color)',
    blockEventTimeClass: 'shrink-1 overflow-hidden whitespace-nowrap',
    blockEventTitleClass: 'shrink-100 overflow-hidden whitespace-nowrap',
    rowEventClass: (info: State) =>
        cn(
            'mb-px border-y',
            info.isStart && 'border-s',
            info.isEnd && 'border-e',
        ),
    rowEventBeforeClass: (info: State) =>
        cn(
            info.isStartResizable && [
                info.isSelected
                    ? `${touchResizer} top-1/2 -mt-1`
                    : rowPointerResizer,
                '-start-1',
            ],
        ),
    rowEventAfterClass: (info: State) =>
        cn(
            info.isEndResizable && [
                info.isSelected
                    ? `${touchResizer} top-1/2 -mt-1`
                    : rowPointerResizer,
                '-end-1',
            ],
        ),
    rowEventInnerClass: (info: State) =>
        cn('flex flex-row items-center', info.isNarrow ? xxsText : 'text-xs'),
    rowEventTimeClass: 'font-semibold',
    columnEventClass: (info: State) =>
        cn(
            'ring-background border-x ring',
            info.isStart && 'rounded-t-sm border-t',
            info.isEnd && 'mb-px rounded-b-sm border-b',
        ),
    columnEventBeforeClass: (info: State) =>
        cn(
            info.isStartResizable && [
                info.isSelected
                    ? `${touchResizer} left-1/2 -ml-1`
                    : columnPointerResizer,
                '-top-1',
            ],
        ),
    columnEventAfterClass: (info: State) =>
        cn(
            info.isEndResizable && [
                info.isSelected
                    ? `${touchResizer} left-1/2 -ml-1`
                    : columnPointerResizer,
                '-bottom-1',
            ],
        ),
    columnEventInnerClass: (info: State) =>
        cn(
            'flex',
            info.isShort
                ? 'flex-row items-center gap-1 p-0.5'
                : 'flex-col px-1',
        ),
    columnEventTimeClass: (info: State) =>
        cn(!info.isShort && 'pt-0.5', xxsText),
    columnEventTitleClass: (info: State) =>
        cn(
            'font-medium',
            !info.isShort && 'py-0.5',
            info.isShort || info.isNarrow ? xxsText : 'text-xs',
        ),
    moreLinkClass: 'focus-visible:outline-3 outline-ring/50',
    moreLinkInnerClass: 'overflow-hidden whitespace-nowrap',
    columnMoreLinkClass:
        'bg-muted hover:bg-accent ring-background mb-px rounded-sm border border-transparent ring',
    columnMoreLinkInnerClass: (info: State) =>
        cn('p-0.5', info.isNarrow ? xxsText : 'text-xs'),
    dayHeaderAlign: (info: State) => (info.inPopover ? 'start' : 'center'),
    dayHeaderClass: (info: State) =>
        cn(
            'justify-center',
            info.isDisabled && 'bg-muted/60',
            info.inPopover
                ? 'bg-muted border-border border-b'
                : [
                      'border-border border',
                      info.isMajor && 'border-foreground/20',
                  ],
        ),
    dayHeaderInnerClass: (info: State) =>
        cn(
            'text-muted-foreground mx-1 my-1 flex flex-col font-medium',
            info.isNarrow ? xxsText : 'text-xs',
        ),
    dayHeaderDividerClass: 'border-border border-b',
    dayCellClass: dayClass,
    dayCellTopClass: (info: State) =>
        cn(
            info.isNarrow ? 'min-h-px' : 'min-h-0.5',
            'flex flex-row justify-end',
        ),
    dayCellTopInnerClass: (info: State) =>
        cn(
            'mx-1 whitespace-nowrap',
            info.isNarrow ? `my-0.5 ${xxsText}` : 'my-1 text-sm',
            info.isOther && 'text-muted-foreground',
            info.monthText && 'font-semibold',
        ),
    dayCellInnerClass: (info: State) => cn(info.inPopover && 'p-2'),
    popoverClass:
        'bg-popover text-popover-foreground pointer-events-auto m-1 min-w-55 overflow-hidden rounded-md border border-border shadow-lg [--fc-popover-z:50]',
    popoverCloseClass:
        'group absolute end-0.5 top-0.5 focus-visible:outline-3 outline-ring/50',
    dayLaneClass: dayClass,
    dayLaneInnerClass: (info: State) =>
        info.isStack ? 'm-1' : info.isNarrow ? 'mx-px' : 'ms-0.5 me-[2.5%]',
    slotLaneClass: slotClass,
    listDayHeaderClass:
        'bg-muted border-border -mb-px flex flex-row items-center justify-between border-b',
    listDayHeaderInnerClass: 'px-3 py-2 text-sm font-semibold',
    tableHeaderClass: 'bg-card',
    fillerClass: 'border-border border opacity-50',
    dayHeaderRowClass: 'border-border border',
    dayRowClass: 'border-border border',
    slotHeaderRowClass: 'border-border border',
    slotHeaderClass: slotClass,
    navLinkClass:
        'hover:underline focus-visible:outline-3 -outline-offset-3 outline-ring/50',
    nonBusinessHoursClass: 'bg-muted/60',
    highlightClass: 'bg-primary/15',
    views: {
        dayGrid: { ...dayRowClasses, dayCellBottomClass: 'min-h-px' },
        timeGrid: {
            ...dayRowClasses,
            dayCellBottomClass: 'min-h-3',
            allDayHeaderClass: 'items-center justify-end',
            allDayHeaderInnerClass: (info: State) =>
                cn('mx-1 my-2 text-end', info.isNarrow ? xxsText : 'text-xs'),
            allDayDividerClass: 'bg-muted border-border border-y pb-0.5',
            slotHeaderClass: 'justify-end',
            slotHeaderInnerClass: (info: State) =>
                cn(
                    'text-muted-foreground mx-1 my-0.5',
                    info.isNarrow ? xxsText : 'text-xs',
                ),
            slotHeaderDividerClass: 'border-border border-e',
            nowIndicatorHeaderClass:
                'border-s-destructive start-0 -mt-1.25 border-y-5 border-s-6 border-y-transparent',
            nowIndicatorLineClass: 'border-destructive border-t',
        },
        list: {
            listDayClass: (info: State) =>
                cn(!info.isLast && 'border-border border-b', 'flex flex-col'),
            listItemEventClass: (info: State) =>
                cn(
                    'group hover:bg-muted/50 border-border gap-3 border-t px-3 py-2',
                    info.isInteractive &&
                        'focus-visible:bg-muted/50 -outline-offset-3',
                ),
            listItemEventBeforeClass: 'border-5',
            listItemEventInnerClass: '[display:contents]',
            listItemEventTimeClass:
                'text-muted-foreground -order-1 w-1/3 max-w-50 shrink-0 text-sm tabular-nums',
            listItemEventTitleClass:
                'min-w-0 grow overflow-hidden text-sm whitespace-nowrap',
            noEventsClass:
                'bg-muted/60 flex flex-col items-center justify-center',
            noEventsInnerClass:
                'text-muted-foreground sticky bottom-0 py-15 text-sm',
        },
    },
};
