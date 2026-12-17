import type { Tone } from '@/components/Kit/Feedback/tones';

// MonthHeat's and YearHeat's types and their shared wording (docs/calendar.md › MonthHeat, › YearHeat). Read-only summaries: the server does every date
// sum (which weeks, which day a week starts on, where each month begins, how full a day is) and sends a URL for each day; the components draw and link.

/**
 * One day. `day` is what the month cell shows ("17"); `label` names it in full ("Thu Dec 17") for its link's accessible name and the phone list. `fill`
 * is how full it is, 0 to 1; `count` how many bookings it has. `tone` colours the month cell's meter (the theme's primary without one). `off` is why
 * nothing is planned ("Saturday isn't a work day."): an empty off day reads Day off.
 */
export type HeatDay = {
    date: string;
    day: string;
    label: string;
    count: number;
    fill: number;
    href: string;
    tone?: Tone | 'primary' | null;
    today?: boolean;
    off?: string | null;
};

/** Seven days in the order of `weekdays`: a row of the month, a column of the year. `null` pads a week before the first day or after the last. */
export type HeatWeek = (HeatDay | null)[];

/** A month's label over the year, from the column (`week`, 0-based) its first day falls in. */
export type HeatMonth = { label: string; week: number };

/** What a count counts, as the viewer's language picks its form: `{ one: 'booking', other: 'bookings' }`. */
export type HeatNoun = { one: string; other: string };

export const BOOKINGS: HeatNoun = { one: 'booking', other: 'bookings' };

/** A count with its noun: "1 booking", "6 bookings". */
export const counted = (count: number, noun: HeatNoun, locale = 'en') =>
    `${count} ${new Intl.PluralRules(locale).select(count) === 'one' ? noun.one : noun.other}`;

/** How full, as a whole percent from 0 to 100. */
export const percent = (fill: number) =>
    Math.round(Math.min(Math.max(fill, 0), 1) * 100);

/** What a day says without its name: "6 bookings, 40% full", "Nothing booked" or "Day off". */
export const heatSummary = (day: HeatDay, noun: HeatNoun, locale = 'en') =>
    day.count
        ? `${counted(day.count, noun, locale)}, ${percent(day.fill)}% full`
        : day.off
          ? 'Day off'
          : 'Nothing booked';

/** A day's accessible name: "Thu Dec 17: 6 bookings, 40% full". */
export const heatName = (day: HeatDay, noun: HeatNoun, locale = 'en') =>
    `${day.label}: ${heatSummary(day, noun, locale)}`;

/** The year's five shades: 0 for nothing booked, then 1 to 4 by quarters of `fill` (under 25%, under 50%, under 75%, 75% and up). */
export const heatLevel = (day: Pick<HeatDay, 'count' | 'fill'>) =>
    day.count ? Math.min(4, 1 + Math.floor(Math.max(day.fill, 0) * 4)) : 0;

/** A tone's strong colour as a CSS value, for a meter or a shade: `primary` (and none) is the theme's primary. */
export const heatColour = (tone?: Tone | 'primary' | null) =>
    !tone || tone === 'primary'
        ? 'var(--primary)'
        : `var(--kit-tone-${tone === 'danger' ? 'error' : tone}-dot)`;
