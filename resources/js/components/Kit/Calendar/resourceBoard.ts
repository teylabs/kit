import { h } from 'vue';
import type { Tone } from '@/components/Kit/Feedback/tones';

// ResourceBoard's types and its FullCalendar plugin (docs/calendar.md › ResourceBoard). FullCalendar is the host's dependency (free @fullcalendar/vue3
// v7, MIT), never the kit's: the board takes the FullCalendar component from the page, as Calendar does.
//
// The view is a custom one on free FullCalendar: FullCalendar keeps its toolbar title, its own grid collapses to nothing (`height: 0`), and the board
// renders right under it. So no resource plugin (premium) is needed.

/** A row: a crew, a room, a machine. `colour` is a stored `#rrggbb` read through the kit's avatarColor(); `tone` a kit tone, when the host has one. */
export type BoardResource = {
    id: string;
    title: string;
    colour?: string | null;
    tone?: Tone | null;
    /** Muted, for a catch-all row such as "No crew": it takes drops like any other. */
    quiet?: boolean;
};

/** A column: one day, as the server named it (the board does no date math). */
export type BoardDay = {
    date: string;
    weekday: string;
    label: string;
    today: boolean;
    /** Why no work is planned that day ("Saturday isn't one of your work days."): the column reads Day off and its cells are muted. */
    off?: string | null;
};

/** A card: FullCalendar's event shape plus the row it sits on. `start` is the day, `Y-m-d`. */
export type BoardEvent<Extra = Record<string, unknown>> = {
    id: string;
    title: string;
    start: string;
    resourceId: string;
    extendedProps: Extra;
};

/** A drop or a "Move to…" choice: from where to where. */
export type BoardMove = {
    eventId: string;
    from: { resourceId: string; date: string };
    to: { resourceId: string; date: string };
};

/** What the host answers before a move: nothing (go ahead), a warning the person confirms in a Dialog, or a refusal that puts the card back. */
export type BoardMoveCheck =
    void | undefined | { warn: string | string[] } | { refuse: string };

/** A small note in a cell, and beside the day in "Move to…" (a moving job's weather fit for that day at its site, say). */
export type BoardSlotBadge = { label: string; tone: Tone } | null;

/** The id a cell is known by, for drops and labels. */
export const cellKey = (resourceId: string, date: string): string =>
    resourceId + '|' + date;

/**
 * The plugin: one view, `resourceBoard`, `days` long, so FullCalendar's toolbar title reads the board's whole period. Its own grid collapses to nothing
 * (`height: 0`): the board renders right under the calendar in ResourceBoard.vue, so it stays reactive to the host's props.
 */
export function resourceBoardPlugin(days: number) {
    return {
        name: 'resource-board',
        views: {
            resourceBoard: {
                duration: { days },
                content: () => h('span', { hidden: true }),
                height: 0,
            },
        },
    };
}
