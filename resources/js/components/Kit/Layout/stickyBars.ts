import {
    computed,
    onBeforeUnmount,
    onMounted,
    reactive,
    watch,
    type Ref,
} from 'vue';

/*
 * The sticky-bar registry: every bar pinned at the viewport's foot (FloatingToolbar, a form's Save bar, a filling Workbench's actions bar) registers its inset
 * here, the distance from the viewport's bottom edge to the bar's top edge, and the shell's Toaster lifts bottom toasts by the largest so a toast never covers one.
 * A bar flush with the bottom has its height as its inset; one held above it by the layout (a Workbench under a shorter shell) has more. A bar pinned at the top
 * (a page's own toolbar stuck under the shell) registers with the `top` edge while it is stuck: its inset is the distance from the viewport's top edge to the
 * bar's bottom edge, and top toasts start below the largest. One module-level store per app; a bar unregisters when it unmounts. `track(el)` measures an element (on resize, scroll and
 * window resize); `register(px)` takes a fixed inset in pixels and returns the unregister function. Both take the edge last, `bottom` by default.
 */
export type StickyEdge = 'top' | 'bottom';
const bars = reactive(new Map<symbol, { edge: StickyEdge; inset: number }>());
const insets = (edge: StickyEdge): number[] =>
    [...bars.values()]
        .filter((bar) => bar.edge === edge)
        .map((bar) => bar.inset);

/** The clearance toasts need at one edge: the largest registered inset (insets all start at the viewport's edge, so stacked or side-by-side bars overlap). */
export function stickyBarsHeight(insets: Iterable<number>): number {
    let clearance = 0;
    for (const inset of insets)
        clearance =
            Number.isFinite(inset) && inset > clearance ? inset : clearance;
    return clearance;
}

export function useStickyBars() {
    // `height` and `count` are the bottom edge's (what bottom toasts and BulkBar clear); `top` is the clearance under the top edge's bars.
    const height = computed(() => stickyBarsHeight(insets('bottom')));
    const count = computed(() => insets('bottom').length);
    const top = computed(() => stickyBarsHeight(insets('top')));
    function register(px: number, edge: StickyEdge = 'bottom'): () => void {
        const id = Symbol('sticky-bar');
        bars.set(id, { edge, inset: px });
        return () => bars.delete(id);
    }
    // For a component: measure `el` while mounted and `enabled()` (re-checked when it changes, not only on resize), unregister on unmount.
    function track(
        el: Ref<HTMLElement | null | undefined>,
        enabled: () => boolean = () => true,
        edge: StickyEdge = 'bottom',
    ): void {
        const id = Symbol('sticky-bar');
        let observer: ResizeObserver | undefined;
        let mounted = false;
        // The inset: from the viewport's bottom to the bar's top (a top bar: from the viewport's top to its bottom), so a bar the layout holds away from its
        // edge is cleared too (never less than its height).
        const inset = (node: HTMLElement) => {
            const rect = node.getBoundingClientRect();
            return Math.max(
                rect.height,
                edge === 'top' ? rect.bottom : window.innerHeight - rect.top,
            );
        };
        // A top bar counts only while it is stuck (its top at or above its sticky `top`), so one still in the page's flow never pulls toasts down the page.
        const stuck = (node: HTMLElement) => {
            if (edge !== 'top') return true;
            const at = parseFloat(getComputedStyle(node).top);
            return (
                node.getBoundingClientRect().top <=
                (Number.isFinite(at) ? at : 0) + 1
            );
        };
        const measure = () =>
            mounted && enabled() && el.value && stuck(el.value)
                ? bars.set(id, { edge, inset: inset(el.value) })
                : bars.delete(id);
        let frame = 0;
        const later = () => {
            if (!frame)
                frame = requestAnimationFrame(() => {
                    frame = 0;
                    measure();
                });
        };
        watch(enabled, measure, { flush: 'post' });
        onMounted(() => {
            mounted = true;
            measure();
            if (el.value && 'ResizeObserver' in window) {
                // Next frame, as the window listeners: a measure inside the callback can resize what is observed (a ResizeObserver loop error).
                observer = new ResizeObserver(later);
                observer.observe(el.value);
            }
            window.addEventListener('resize', later, { passive: true });
            window.addEventListener('scroll', later, {
                passive: true,
                capture: true,
            });
        });
        onBeforeUnmount(() => {
            mounted = false;
            observer?.disconnect();
            window.removeEventListener('resize', later);
            window.removeEventListener('scroll', later, { capture: true });
            if (frame) cancelAnimationFrame(frame);
            bars.delete(id);
        });
    }
    return { height, count, top, register, track };
}
