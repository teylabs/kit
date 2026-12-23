import { http, router } from '@inertiajs/vue3';

// The tab's count of writes, kept in sessionStorage because history entries outlive the document (a full reload, a Back across documents).
const SAVES = 'kit:history:saves';
// Each history entry's count when its page came from the server, in the entry's remembered state (kept through Inertia's own rewrites of the entry).
const STAMP = 'kit:saves';
const READS = new Set(['get', 'head', 'options', 'query']);

let installed = false;

function saves(): number {
    try {
        return Number(sessionStorage.getItem(SAVES)) || 0;
    } catch {
        return 0;
    }
}

function countSave() {
    try {
        sessionStorage.setItem(SAVES, String(saves() + 1));
    } catch {
        // No storage: nothing is counted, and history behaves as Inertia's own.
    }
}

function stamp() {
    router.remember(saves(), STAMP);
}

// An entry is stale when the tab has written since its page came from the server. An encrypted entry can't be read here, so after any write it counts as stale.
function stale(page: unknown): boolean {
    const count = saves();
    if (count === 0) return false;
    if (page instanceof ArrayBuffer) return true;
    const at = (page as { rememberedState?: Record<string, unknown> })
        ?.rememberedState?.[STAMP];
    return !(typeof at === 'number' && at >= count);
}

type Scroll = { top: number; left: number };

// Reads the page again into the current entry, as a fresh page (no kept component state, so a form starts from the server's values), then puts back the scroll
// position the entry had.
function refetch(document?: Scroll, regions: Scroll[] = []) {
    router.visit(window.location.href, {
        replace: true,
        preserveState: false,
        preserveScroll: true,
        onSuccess: () =>
            requestAnimationFrame(() => {
                if (document) window.scrollTo(document.left, document.top);
                window.document
                    .querySelectorAll('[scroll-region]')
                    .forEach((region, index) => {
                        const at = regions[index];
                        if (at) region.scrollTo(at.left, at.top);
                    });
            }),
    });
}

/**
 * Back and Forward show what the server has now, not a page from before a save. Inertia restores a page from its history entry, props and all, without asking
 * the server, so an entry made before a save came back with the old record: an edit form refilled with the old values, ready to save them over the new ones.
 *
 * Every write the tab sends through Inertia (a visit or useHttp, other than GET, HEAD, OPTIONS, QUERY or a Precognition request) is counted, and each entry
 * records the count when its page came from the server. Back or Forward onto an entry from before the latest write reads that page again (a fresh page, so no
 * remembered form draft) and puts its scroll position back; any other entry is restored from history as Inertia does. A Back across documents onto one is read
 * again once it has rendered.
 *
 * applyFormDefaults() installs it, and bridgeInertiaUIToasts() calls that, so every app's entry already does. Call it before createInertiaApp(). Installing it
 * twice changes nothing.
 */
export function keepHistoryFresh() {
    if (installed || typeof window === 'undefined') return;
    installed = true;
    const crossDocumentBack =
        (
            performance.getEntriesByType('navigation')[0] as
                PerformanceNavigationTiming | undefined
        )?.type === 'back_forward';

    http.onRequest((config) => {
        const precognition = Object.keys(config.headers ?? {}).some(
            (name) => name.toLowerCase() === 'precognition',
        );
        if (!READS.has(String(config.method).toLowerCase()) && !precognition)
            countSave();
        return config;
    });

    // Before Inertia's own listener (a capture listener on the target runs first): a stale entry is read again instead of shown. The leave guard's history
    // fallback (formFrame.ts) acts only on its own entry, whose state is null, and Back from an unsaved form lands there first, so it is passed through and the
    // guard still asks; Leave then goes back onto the stale entry, which is read again here.
    window.addEventListener(
        'popstate',
        (event) => {
            const state = event.state as {
                page?: unknown;
                documentScrollPosition?: Scroll;
                scrollRegions?: Scroll[];
            } | null;
            if (!state?.page || !stale(state.page)) return;
            event.stopImmediatePropagation();
            refetch(state.documentScrollPosition, state.scrollRegions);
        },
        true,
    );

    // The browser's back/forward cache brings a whole document back as it was left, with no popstate and no navigate event.
    window.addEventListener('pageshow', (event) => {
        if (
            event.persisted &&
            window.history.state?.page &&
            stale(window.history.state.page)
        )
            refetch();
    });

    // The document's first page. Reached by Back or Forward from another document, it is the entry's page or the browser's cached copy, so it is read again
    // if stale.
    const offFirst = router.on('navigate', (event) => {
        offFirst();
        if (crossDocumentBack && stale(event.detail.page)) refetch();
        else stamp();
    });

    // A whole page from the server (not a partial reload or a prefetch) is current: a visit's new entry, or one it replaced (a save's redirect back, a refetch).
    router.on('finish', (event) => {
        const visit = event.detail.visit;
        if (
            visit.completed &&
            !visit.prefetch &&
            !visit.only.length &&
            !visit.except.length
        )
            stamp();
    });
}
