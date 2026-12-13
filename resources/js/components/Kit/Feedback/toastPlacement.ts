/*
 * Where the shell's Toaster sits and how a flashed toast meets its trigger. INTERNAL to Toaster; pure, so it is tested without a browser.
 *
 * Position: the app's `kit.toasts.position` (shared as `kitToasts`): auto, top-center, top-right, bottom-right or bottom-center; `auto` and an unknown value
 * are top-center, the most neutral spot. A toast may carry its own position (Toast::position()), which wins over the app's. Below `sm` a position keeps its
 * edge and centres, so a phone shows at most a top-center and a bottom-center stack.
 * Offsets: a top stack starts just below what is pinned at the screen's top: the shell's top bar (its pinned stack down to the breadcrumb bar, which doesn't
 * count, so a toast may cover the trail), a layout's own header bar at the top edge, and any top bar registered with useStickyBars. Nothing lower on the page
 * counts, so a toast never drops onto the page's title or first card, with one exception: a toast never covers a header's controls (controlsClearance), so
 * while a header's action row is visible near the top and in a stack's columns, that stack starts below it. A bottom stack is lifted above the registered bottom bars (the safe-area inset is added in CSS).
 *
 * Trigger: the server names it by action-descriptor key (`from`), and rendered descriptor buttons carry that key as `data-action`. The last activated
 * element with that key wins (a row's own button among many rows), else the only one on the page. Anything else, a gone or offscreen element, is no trigger.
 */
export type ToastPosition =
    'auto' | 'top-center' | 'top-right' | 'bottom-right' | 'bottom-center';
export type ResolvedPosition = Exclude<ToastPosition, 'auto'>;
export type ToastPlacement = { position: ResolvedPosition; offset: number };
export type ToastStyle = 'plain' | 'fly-out' | 'anchored' | 'pulse';
export type ShellState = {
    bars: { count: number; height: number; top?: number };
    small: boolean;
    headerActions: boolean;
};

const GAP = 16;
const POSITIONS: ResolvedPosition[] = [
    'top-center',
    'top-right',
    'bottom-right',
    'bottom-center',
];

export function resolvePosition(
    position: string | null | undefined,
    shell: ShellState,
): ResolvedPosition {
    const resolved = POSITIONS.includes(position as ResolvedPosition)
        ? (position as ResolvedPosition)
        : 'top-center';
    if (!shell.small) return resolved;
    return resolved.startsWith('top-') ? 'top-center' : 'bottom-center';
}

/** One toast's position: the position the server set on the toast (Toast::position()), else the app's; on phones centred on its edge. */
export function toastPosition(
    requested: string | null | undefined,
    app: string | null | undefined,
    shell: ShellState,
): ResolvedPosition {
    return resolvePosition(
        POSITIONS.includes(requested as ResolvedPosition) ? requested : app,
        shell,
    );
}

/** The gap from each edge, for every stack at once: top is below the shell's top bar and the registered top bars (topClearance, added by the Toaster); bottom clears the registered bottom bars and, while a Modal is open, its footer, whichever is taller. */
export function toastOffsets(
    shell: ShellState,
    modalFooter = 0,
): { top: number; bottom: number } {
    const lift = Math.max(
        shell.bars.count > 0 ? Math.max(0, shell.bars.height) : 0,
        Math.max(0, modalFooter),
    );
    return { top: GAP, bottom: GAP + (lift > 0 ? lift + GAP / 2 : 0) };
}

/** How far down the top stacks start: the bottom of the bars pinned at the screen's top when a toast shows (the shell's top bar, without the breadcrumb bar
 * under it, or a layout's own header bar) or of the top bars registered with useStickyBars (`stickyTop`), whichever is lower. A bar counts only
 * while it starts at the top edge and ends in the top third, so the page's title row, a card's header or a tall hero never push toasts down the page. */
export function topClearance(
    boxes: { top: number; bottom: number }[],
    viewportHeight: number,
    stickyTop = 0,
): number {
    const cap = viewportHeight / 3;
    return boxes.reduce(
        (clear, box) =>
            Math.abs(box.top) <= 1 && box.bottom > 0 && box.bottom <= cap
                ? Math.max(clear, box.bottom)
                : clear,
        Math.max(0, stickyTop),
    );
}

/** Control rows at most this far apart are stacked: one run (a Page header's actions over a Workbench's PaneTabs are 33px apart). */
export const CONTROL_ROW_GAP = 40;

/** How far down the top stacks start so they never cover a control row: `base` (topClearance's bars), or the bottom of the lowest control row in a run near
 * the top. Control rows are a header's (a Page header's actions, HeaderActions, PageTabs' actions, an element marked `data-header-controls`) and the kit's
 * own tab and control rows (PageTabs, PaneTabs, SegmentLinks, a table's toolbar, SettingsFrame's phone select). A run starts with a drawn row that shows below
 * the bars and starts in the top third; each row stacked under it (within CONTROL_ROW_GAP) joins it, even one that starts lower, so a Workbench's tabs under
 * a phone's tall header still count. A row scrolled under the bars, or alone lower on the page, doesn't count; titles and breadcrumbs may still be covered.
 * `notices` is the height of the shell's ShellNotice strips: they push the page down, so the top third starts that much lower, and with none the rule is unchanged. */
export function controlsClearance(
    controls: { top: number; bottom: number; left: number; right: number }[],
    base: number,
    viewportHeight: number,
    notices = 0,
): number {
    const cap = viewportHeight / 3 + Math.max(0, notices);
    let clear = Math.max(0, base);
    let run: number | null = null;
    for (const box of controls
        .filter(
            (box) =>
                box.bottom > box.top &&
                box.right > box.left &&
                box.bottom > base,
        )
        .sort((a, b) => a.top - b.top)) {
        if (run !== null && box.top <= run + CONTROL_ROW_GAP)
            run = Math.max(run, box.bottom);
        else if (box.top < cap) run = box.bottom;
        else break;
        clear = Math.max(clear, run);
    }
    return clear;
}

export function toastPlacement(
    position: string | null | undefined,
    shell: ShellState,
): ToastPlacement {
    const resolved = resolvePosition(position, shell);
    if (resolved.startsWith('top-'))
        return {
            position: resolved,
            offset: GAP + Math.max(0, shell.bars.top ?? 0),
        };
    return {
        position: resolved,
        offset:
            GAP +
            (shell.bars.count > 0
                ? Math.max(0, shell.bars.height) + GAP / 2
                : 0),
    };
}

export type FlashedToast = {
    id?: string;
    type: 'success' | 'info' | 'warning' | 'error';
    message: string;
    description?: string;
    action?: {
        label: string;
        href: string;
        method?: 'get' | 'post' | 'put' | 'patch';
    };
    from?: string;
    style?: ToastStyle;
    position?: ResolvedPosition;
    politeness?: ToastPoliteness;
    duration?: number | null;
};

// How a screen reader hears a toast, named after aria-live: the server's (Toast::politeness()), else by type (warning and error interrupt). Polite is read at the
// next pause; assertive at once.
export type ToastPoliteness = 'polite' | 'assertive';
export function toastPoliteness(toast: FlashedToast): ToastPoliteness {
    if (toast.politeness === 'polite' || toast.politeness === 'assertive')
        return toast.politeness;
    return toast.type === 'warning' || toast.type === 'error'
        ? 'assertive'
        : 'polite';
}

// A flashed `toast` the Toaster can render, or null: it renders what the server sent and invents nothing.
export function flashedToast(value: unknown): FlashedToast | null {
    if (!value || typeof value !== 'object') return null;
    const toast = value as Record<string, unknown>;
    if (
        !['success', 'info', 'warning', 'error'].includes(
            toast.type as string,
        ) ||
        typeof toast.message !== 'string' ||
        toast.message === ''
    )
        return null;
    // An unknown position is dropped, not guessed: the toast takes the app's.
    if (
        toast.position !== undefined &&
        !POSITIONS.includes(toast.position as ResolvedPosition)
    ) {
        const { position: _dropped, ...rest } = toast;
        return rest as FlashedToast;
    }
    return toast as FlashedToast;
}

// How long a toast stays: null (persistent) is never timed. A timed toast shown while the viewer is away (the tab hidden or the window unfocused) is opened
// untimed, and its own duration starts only once they are back, so nobody misses a toast they never saw.
export const DEFAULT_DURATION = 4000;
export type ToastTiming = { duration: number; deferred: number | null };
export function toastTiming(
    duration: number | null | undefined,
    away: boolean,
): ToastTiming {
    if (duration === null) return { duration: Infinity, deferred: null };
    const ms =
        typeof duration === 'number' && duration > 0
            ? duration
            : DEFAULT_DURATION;
    return away
        ? { duration: Infinity, deferred: ms }
        : { duration: ms, deferred: null };
}

export type FocusDocument = EventTarget & {
    hidden: boolean;
    hasFocus(): boolean;
};
export const isAway = (doc: FocusDocument): boolean =>
    doc.hidden || !doc.hasFocus();

// Runs `back` once, the first time the document is visible and focused again; the returned function cancels it.
export function whenBack(
    doc: FocusDocument,
    win: EventTarget,
    back: () => void,
): () => void {
    const check = () => {
        if (isAway(doc)) return;
        cancel();
        back();
    };
    const cancel = () => {
        doc.removeEventListener('visibilitychange', check);
        win.removeEventListener('focus', check);
    };
    doc.addEventListener('visibilitychange', check);
    win.addEventListener('focus', check);
    return cancel;
}

// Whether a flashed value is a toast not yet shown. A toast with an `id` (the server's, unique per toast) shows once per id, so a full page load's flash, read on mount
// and again from the router's first `flash` event as an equal but different object, shows once, and two identical saves (two ids) both show. A toast without an id
// (an older server) falls back to identity. A few recent ids are kept.
export function toastGate(keep = 20): (value: unknown) => boolean {
    const seen: string[] = [];
    let last: unknown;
    return (value) => {
        if (value === undefined || value === null) return false;
        const id =
            typeof value === 'object'
                ? (value as { id?: unknown }).id
                : undefined;
        if (typeof id === 'string' && id !== '') {
            if (seen.includes(id)) return false;
            seen.push(id);
            if (seen.length > keep) seen.shift();
            last = value;
            return true;
        }
        if (value === last) return false;
        last = value;
        return true;
    };
}

type Box = {
    top: number;
    left: number;
    bottom: number;
    right: number;
    width: number;
    height: number;
};
export type TriggerLike = {
    isConnected: boolean;
    getAttribute(name: string): string | null;
    getBoundingClientRect(): Box;
};

// The trigger element for `from`, or null for a plain toast.
export function resolveTrigger<T extends TriggerLike>(
    from: string | undefined,
    candidates: T[],
    last: T | null,
    viewport: { width: number; height: number },
): T | null {
    if (!from) return null;
    const live = candidates.filter(
        (el) => el.isConnected && el.getAttribute('data-action') === from,
    );
    const chosen =
        last && last.isConnected && last.getAttribute('data-action') === from
            ? last
            : live.length === 1
              ? live[0]
              : null;
    if (!chosen) return null;
    const box = chosen.getBoundingClientRect();
    const visible =
        box.width > 0 &&
        box.height > 0 &&
        box.bottom > 0 &&
        box.right > 0 &&
        box.top < viewport.height &&
        box.left < viewport.width;
    return visible ? chosen : null;
}

export type ToastPlan = {
    shell: boolean;
    flight: boolean;
    anchored: boolean;
    pulse: boolean;
    animate: boolean;
};

// What one toast does, from its style, whether its trigger resolved and the viewer's motion preference. No trigger is always a plain shell toast; reduced
// motion never flies (a fly-out becomes a toast and a pulse) and the anchored bubble appears without animating.
export function toastPlan(
    style: ToastStyle | undefined,
    resolved: boolean,
    reducedMotion: boolean,
): ToastPlan {
    const plain = {
        shell: true,
        flight: false,
        anchored: false,
        pulse: false,
        animate: !reducedMotion,
    };
    if (!resolved) return plain;
    switch (style) {
        case 'fly-out':
            return reducedMotion
                ? { ...plain, pulse: true }
                : { ...plain, flight: true };
        case 'anchored':
            return {
                shell: false,
                flight: false,
                anchored: true,
                pulse: false,
                animate: !reducedMotion,
            };
        case 'pulse':
            return { ...plain, pulse: true };
        default:
            return plain;
    }
}

// inertiaui/notifications' toast as the kit's shim flashes it (InertiaUIToasts::payload): only a toast carrying `data.kit` is the kit's own, so a toast the
// package made itself is left to the package. Returns the kit's FlashedToast, so trigger, style and history work the same under either driver.
export function fromInertiaUI(value: unknown): FlashedToast | null {
    if (!value || typeof value !== 'object') return null;
    const toast = value as Record<string, unknown>;
    const kit = (
        toast.data as
            | {
                  kit?: {
                      from?: unknown;
                      style?: unknown;
                      politeness?: unknown;
                  };
              }
            | undefined
    )?.kit;
    if (!kit || typeof toast.uuid !== 'string') return null;
    const action = Array.isArray(toast.actions)
        ? (toast.actions[0] as
              { label?: unknown; href?: unknown; method?: unknown } | undefined)
        : undefined;
    return flashedToast({
        id: toast.uuid,
        type: toast.type,
        message: toast.title,
        ...(typeof toast.description === 'string'
            ? { description: toast.description }
            : {}),
        ...(action &&
        typeof action.label === 'string' &&
        typeof action.href === 'string'
            ? {
                  action: {
                      label: action.label,
                      href: action.href,
                      method:
                          typeof action.method === 'string'
                              ? action.method
                              : 'get',
                  },
              }
            : {}),
        ...(typeof kit.from === 'string' ? { from: kit.from } : {}),
        style: typeof kit.style === 'string' ? kit.style : 'plain',
        ...(typeof kit.politeness === 'string'
            ? { politeness: kit.politeness }
            : {}),
        duration: toast.duration === undefined ? null : toast.duration,
        ...(typeof toast.position === 'string'
            ? { position: toast.position }
            : {}),
    });
}

// The package's `toast()` options for a kit toast raised in the browser (`kit:toast:show`): its id (so it shows once and the shim finds it by
// `data-toast-id`), the kit's duration as is (null stays), and its one action as a visit.
export function toInertiaUI(toast: FlashedToast): {
    title: string;
    options: Record<string, unknown>;
} {
    return {
        title: toast.message,
        options: {
            id: toast.id,
            type: toast.type,
            ...(toast.description ? { description: toast.description } : {}),
            duration: toast.duration ?? null,
            politeness: toastPoliteness(toast),
            ...(toast.position ? { position: toast.position } : {}),
            ...(toast.action
                ? {
                      actions: [
                          {
                              label: toast.action.label,
                              href: toast.action.href,
                              method: toast.action.method ?? 'get',
                          },
                      ],
                  }
                : {}),
        },
    };
}
