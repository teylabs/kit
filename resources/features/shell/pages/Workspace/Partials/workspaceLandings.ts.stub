import { router } from '@inertiajs/vue3';
import { ref } from 'vue';

// The page each of the viewer's workspaces opens on. The shell sends only the list (`switcher.choices`: id, name, slug); this asks for the rest when the
// switcher opens, or on hover or focus, once per page, for the switcher, the drawer and the workspace list alike: a partial reload of the page for the
// server's optional `kitSwitcherLandings` prop, so it stays an Inertia visit, never a JSON request. Each is decided on the server inside its own workspace. A
// workspace is `undefined` until it arrives (loading), and `null` when the viewer may open nothing there or the load failed (unavailable; the next open asks
// again): never a link the server did not send.
type Landing = { id: number; url: string | null };
const PROP = 'kitSwitcherLandings';

const urls = ref(new Map<number, string | null>());
const status = ref<'idle' | 'loading' | 'loaded' | 'failed'>('idle');
let visit = 0;
let listening = false;

export function loadWorkspaceLandings(): void {
    if (status.value === 'loading' || status.value === 'loaded') return;
    // Each visit to another page asks again (what the viewer may open can change between pages): from its start. This reload is not one.
    if (!listening) {
        listening = true;
        router.on('start', (event) => {
            if (event.detail.visit.only.includes(PROP)) return;
            visit++;
            urls.value = new Map();
            status.value = 'idle';
        });
    }
    const asked = visit;
    status.value = 'loading';
    router.reload({
        only: [PROP],
        async: true,
        showProgress: false,
        onSuccess: (page) => {
            const landings = (page.props as Record<string, unknown>)[PROP];
            if (asked !== visit || !Array.isArray(landings)) return;
            urls.value = new Map((landings as Landing[]).map((landing) => [landing.id, landing.url]));
            status.value = 'loaded';
        },
        // A failed load (a server error, no network) shows the others unavailable, without Inertia's error dialog.
        onHttpException: () => false,
        onNetworkError: () => false,
        onFinish: () => {
            if (asked === visit && status.value === 'loading') status.value = 'failed';
        },
    });
}

/** A workspace's page: its URL, `null` when unavailable, `undefined` while it is loading (or not asked for yet). */
export function workspaceLanding(id: number): string | null | undefined {
    if (status.value === 'loaded') return urls.value.get(id) ?? null;

    return status.value === 'failed' ? null : undefined;
}
