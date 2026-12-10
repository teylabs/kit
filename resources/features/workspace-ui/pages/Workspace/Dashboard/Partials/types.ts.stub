import type { SeeAll } from '@kit/ui';

// A resolved widget's frame (`Dashboard\Widget`), with whatever typed props its own class adds.
export type WidgetAction = { label: string; url: string; method: string; key: string | null };
export type WidgetFrame = {
    key: string;
    title: string;
    component: string;
    /** What the card is; placement follows it by convention (task and feed in main, status and setup in aside), never by code. */
    kind: 'task' | 'feed' | 'status' | 'setup';
    /** The column the card stacks in: `main` (primary work) or `aside` (context). */
    region: 'main' | 'aside';
    /** @deprecated No longer drives the layout; set `region` on the widget instead. */
    span: { md: number; lg: number };
    /** True: the card draws without its title bar (You, or a widget that opens with a Composer); its title stays the accessible name. Absent in older payloads. */
    headless?: boolean;
    /** True on a main-column card: on a phone the main column comes before the aside. Absent in older payloads. */
    lead?: boolean;
    /** The body's minimum height while ready (a CSS length such as `18rem`), so the card holds its place while deferred content loads. Null or absent: natural height. */
    loadingHeight?: string | null;
    state: 'ready' | 'empty' | 'error';
    empty: { title: string; description: string; action: WidgetAction | null } | null;
    error: { message: string; retry: WidgetAction | null } | null;
    actions: WidgetAction[];
    /** The card's one "see all" link (docs/see-all.md): in its footer (the default, for a list) or its header (`placement: 'header'`). Null or absent: none. */
    seeAll?: SeeAll | null;
    /** The header's Sort by control: the widget's declared orders, the viewer's current one, where a choice is saved and the props it reloads, and `token`, which
     * the choice sends back (`X-Kit-Sort`) so the reload merges only this card (docs/dashboard.md). Null without one. */
    sortBy?: { label: string; options: { key: string; label: string }[]; current: string; url: string; method: string; reload: string[]; token?: string | null } | null;
    [prop: string]: unknown;
};
