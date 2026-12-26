<script setup lang="ts">
import { router, usePage } from '@inertiajs/vue3';
import { Check } from '@lucide/vue';
import {
    computed,
    nextTick,
    onBeforeUnmount,
    onMounted,
    ref,
    watch,
    watchEffect,
} from 'vue';
import { Toaster as Sonner, toast } from 'vue-sonner';
import { pageUnsaved } from '@/components/Kit/Form/formFrame';
import { shellNotices } from '@/components/Kit/Layout/shellNotices';
import { useStickyBars } from '@/components/Kit/Layout/stickyBars';
import { useTopLayer } from '@/components/Kit/Overlay/layer';
import { inertiaUIToasts } from './inertiaui';
import { installNewVersion } from './newVersion';
import { fly, pulse } from './toastMotion';
import {
    bubblePlace,
    flashedToast,
    fromInertiaUI,
    isAway,
    resolveTrigger,
    toastGate,
    toastOffsets,
    topClearance,
    toastPlacement,
    toastPlan,
    toastPoliteness,
    toastPosition,
    toastTiming,
    toInertiaUI,
    whenBack,
    type FlashedToast,
} from './toastPlacement';

/*
 * The app's one toast renderer, mounted once by the shell (Workspace Layout, GuestShell). It renders the `toast` a controller flashed (Tey\Kit\Features\Core\Toast) and decides
 * nothing: pages never call it, and there is no page-level toast API. Where it sits is the app's (`kitToasts.position`, top-center by default, resolved by
 * toastPlacement): a top stack just below the shell's top bar (its breadcrumb bar doesn't count, so a toast may cover it) and any top bar registered with
 * useStickyBars while stuck, a bottom stack above the registered bottom bars and the safe-area inset; below `sm` each stack is centred. Nothing on the
 * page moves a top stack down: it may cover a header's actions, tabs and toolbars while it shows. `data-header-controls` is a no-op. An action is one link or request.
 * A toast `from` an action key meets its trigger (the rendered descriptor's `data-action`): fly-out animates from the trigger into the resolved position, anchored
 * shows a short "✓ message" bubble on the trigger instead of a shell toast (held inside the screen's edges, bubblePlace; a plain toast when it can't fit there), pulse rings the trigger beside a shell toast. No trigger found: a plain toast.
 * Reduced motion never flies: a fly-out is a toast and a pulse, and the bubble appears without animating.
 * How long it stays is the server's (`duration`, from kit.toasts.durations; null until dismissed). Shown while the viewer is away (tab hidden, window unfocused), a timed
 * toast waits: its duration starts when they are back.
 * It also installs, once, the reload after a deploy (newVersion.ts): a lazy chunk that fails to load reloads a page with nothing unsaved; otherwise, and on
 * an Inertia version change, it shows one persistent "A new version is available" toast with Reload.
 * With `kitToasts.driver` `inertiaui` (kit.toasts.driver), inertiaui/notifications delivers and renders the corner toasts: this mounts the package's Toaster
 * (handed over with bridgeInertiaUIToasts) at the same resolved position and offsets, and still meets each kit toast's trigger, finding the rendered toast by
 * its `data-toast-id`. Anchored toasts stay on the kit's `toast` key and render here as the bubble. The package times its own toasts while the tab is away.
 * Before the app calls bridgeInertiaUIToasts, it warns once and renders the kit toasts from the package's list with Sonner.
 * Sonner's stylesheet loads only where Sonner renders (not under a bridged `inertiaui` driver), requested as the Toaster is created; a Sonner toast waits for it.
 * The shell is measured only when a toast is placed, and again on a resize, a visit or a notice only while one shows, never on mount.
 * Screen readers hear each kit toast from the kit's own two live regions, by its politeness (toastPoliteness): aria-live polite or assertive, with no
 * role, so a page's getByRole('alert') still finds only its own alert. Under Sonner, whose one region is always polite, that region is muted so each toast is
 * said once. inertiaui/notifications announces each toast itself at the politeness the kit hands it, so under that driver the kit's regions stay empty.
 */
const page = usePage<{ kitToasts?: { position?: string; driver?: string } }>();
const inertiaUI = page.props.kitToasts?.driver === 'inertiaui';
const iui = inertiaUI ? inertiaUIToasts() : null;
const bars = useStickyBars();
const small = ref(false);
const headerActions = ref(false);
const placement = computed(() =>
    toastPlacement(page.props.kitToasts?.position, {
        bars: {
            count: bars.count.value,
            height: bars.height.value,
            top: bars.top.value,
        },
        small: small.value,
        headerActions: headerActions.value,
    }),
);
// A toast may carry its own position (Toast::position()), so several stacks can show at once: every edge gets its offset, the bottom one clearing the sticky
// bars and an open Modal's footer when it sits at the viewport's foot (a phone's full-screen modal).
const modalFooter = ref(0);
// The bottom of the bars pinned at the top of the screen (the shell's top bar, a layout's header bar), measured as each toast shows and on resize, and of the
// registered top bars.
const topBars = ref(0);
const topClear = computed(() => Math.max(topBars.value, bars.top.value));
const shellState = () => ({
    bars: { count: bars.count.value, height: bars.height.value },
    small: small.value,
    headerActions: headerActions.value,
});
const edges = computed(() => toastOffsets(shellState(), modalFooter.value));
const offset = computed(() => ({
    top: `${topClear.value + edges.value.top}px`,
    bottom: `calc(${edges.value.bottom}px + env(safe-area-inset-bottom))`,
}));
const bubble = ref<{
    message: string;
    top: number;
    left: number;
    animate: boolean;
    placed: boolean;
} | null>(null);
const bubbleEl = ref<HTMLElement | null>(null);
let bubbleTimer: ReturnType<typeof setTimeout> | undefined;
const spoken = ref<{ polite: string; assertive: string }>({
    polite: '',
    assertive: '',
});

// Cleared first, so the same message twice is still announced twice.
async function announce(flashed: FlashedToast): Promise<void> {
    const level = toastPoliteness(flashed);
    spoken.value[level] = '';
    await nextTick();
    spoken.value[level] = [flashed.message, flashed.description]
        .filter(Boolean)
        .join('. ');
    document
        .querySelectorAll('[data-sonner-toaster]')
        .forEach((list) =>
            list.closest('[aria-live]')?.setAttribute('aria-live', 'off'),
        );
}
let lastTrigger: HTMLElement | null = null;
const waiting = new Set<() => void>();
const timers = new Set<ReturnType<typeof setTimeout>>();

function measureShell(): void {
    headerActions.value = !!document.querySelector('[data-shell-actions] > *');
    const footer = [
        ...document.querySelectorAll<HTMLElement>(
            'dialog[open] [data-modal-footer]',
        ),
    ].at(-1);
    const box = footer?.getBoundingClientRect();
    modalFooter.value =
        box && box.bottom >= window.innerHeight - 4
            ? Math.max(0, window.innerHeight - box.top)
            : 0;
    // Only bars that start at the screen's top edge count (topClearance): a card's <header> lower down, or the page's title row, never does. The shell's
    // pinned stack counts down to its breadcrumb bar, not past it: the trail is not a top bar, so a toast may cover it (not `--shell-top`, which includes it).
    topBars.value = topClearance(
        [
            ...document.querySelectorAll<HTMLElement>(
                '[data-shell-top], header, [role="banner"]',
            ),
        ]
            .filter(
                (el) =>
                    !el.closest(
                        'dialog, [data-sonner-toaster], .iui-toast-list, [data-shell-breadcrumbs]',
                    ),
            )
            .map((el) => {
                const box = el.getBoundingClientRect();
                const trail = el.matches('[data-shell-top]')
                    ? el.querySelector('[data-shell-breadcrumbs]')
                    : null;
                return trail
                    ? {
                          top: box.top,
                          bottom: trail.getBoundingClientRect().top,
                      }
                    : box;
            }),
        window.innerHeight,
    );
}
let stopNavigate: (() => void) | undefined;

function trigger(from: string | undefined): HTMLElement | null {
    return resolveTrigger(
        from,
        [...document.querySelectorAll<HTMLElement>('[data-action]')],
        lastTrigger,
        { width: window.innerWidth, height: window.innerHeight },
    );
}

// Sonner's own stylesheet, requested as the Toaster is created wherever Sonner renders, so it comes with the page's own build rather than minutes later
// from one a deploy may have replaced. A toast shown before it arrives would be unstyled, so show() waits for it; one that fails to load (the Toaster's
// reload after a deploy then takes over) holds no toast back.
const sonnerStyle: Promise<unknown> =
    iui || typeof window === 'undefined'
        ? Promise.resolve()
        : import('vue-sonner/style.css').catch(() => undefined);
// A toast on screen (Sonner's, the package's, or the anchored bubble): only then does a resize, a visit or a notice move one, so only then is the shell measured.
const showing = () =>
    bubble.value !== null ||
    !!document.querySelector(
        '[data-kit-toaster] [data-sonner-toast], .iui-toast-list [data-toast-id]',
    );
const remeasure = () => {
    if (showing()) measureShell();
};

// The first page's flash arrives both on the page and as the router's first `flash` event (an equal copy): one toast per server id, not two.
const fresh = toastGate();
async function show(value: unknown, added = false): Promise<void> {
    if (!fresh(value)) return;
    const flashed: FlashedToast | null = added
        ? fromInertiaUI(value)
        : flashedToast(value);
    if (!flashed) return;
    // Headless history: the app can record every shown toast (a notification bell, say) without the kit owning one.
    window.dispatchEvent(new CustomEvent('kit:toast', { detail: flashed }));
    // inertiaui/notifications announces its own toasts at the politeness the kit sends it (toInertiaUI, InertiaUIToasts), so only Sonner needs the kit's regions.
    if (!iui) void announce(flashed);
    measureShell();
    const el = trigger(flashed.from);
    const plan = toastPlan(
        flashed.style,
        el !== null,
        window.matchMedia('(prefers-reduced-motion: reduce)').matches,
    );
    if (plan.anchored && el) {
        const box = el.getBoundingClientRect();
        clearTimeout(bubbleTimer);
        bubble.value = {
            message: flashed.message,
            top: box.top - 8,
            left: box.left + box.width / 2,
            animate: plan.animate,
            placed: false,
        };
        // Rendered unseen first, to read its size (offsetWidth ignores the zoom-in's scale), then held inside the screen's edges.
        await nextTick();
        const spot = bubbleEl.value
            ? bubblePlace(
                  box,
                  {
                      width: bubbleEl.value.offsetWidth,
                      height: bubbleEl.value.offsetHeight,
                  },
                  document.documentElement.clientWidth,
              )
            : null;
        if (spot) {
            bubble.value = { ...bubble.value, ...spot, placed: true };
            bubbleTimer = setTimeout(() => (bubble.value = null), 2500);
            return;
        }
        bubble.value = null;
    }
    const position = toastPosition(
        flashed.position,
        page.props.kitToasts?.position,
        shellState(),
    );
    if (iui) {
        // A flashed toast is already in the package's list (`added`); one from `kit:toast:show` is added here.
        if (!added) {
            const { title, options } = toInertiaUI({ ...flashed, position });
            iui.toast(title, options);
        }
        await nextTick();
        const sel = `[data-toast-id="${CSS.escape(flashed.id ?? '')}"]`;
        if (el && plan.flight)
            fly(el, () => document.querySelector<HTMLElement>(sel));
        if (el && plan.pulse) pulse(el);
        return;
    }
    await sonnerStyle;
    const action = flashed.action;
    const timing = toastTiming(flashed.duration, isAway(document));
    // The toast keeps the position it was shown at: a sticky bar that registers or leaves right after (a form that reflows on save) flips `auto`, and an
    // unpositioned toast would move with the Toaster mid-show.
    const id = toast[flashed.type](flashed.message, {
        position,
        description: flashed.description,
        duration: timing.duration,
        action: action
            ? {
                  label: action.label,
                  onClick: () =>
                      router.visit(action.href, {
                          method: action.method ?? 'get',
                      }),
              }
            : undefined,
    });
    if (timing.deferred !== null) {
        const ms = timing.deferred;
        const cancel = whenBack(document, window, () => {
            waiting.delete(cancel);
            const timer = setTimeout(() => {
                timers.delete(timer);
                toast.dismiss(id);
            }, ms);
            timers.add(timer);
        });
        waiting.add(cancel);
    }
    await nextTick();
    if (el && plan.flight)
        fly(el, () =>
            document.querySelector<HTMLElement>(
                '[data-kit-toaster] [data-sonner-toast][data-front="true"]',
            ),
        );
    if (el && plan.pulse) pulse(el);
}

// The package's list sits `--toast-offset` from the edge, in a layer: one unlayered rule moves it to the kit's resolved offset (under the shell's pinned top
// and the registered top bars, above the bottom bars and the safe area), read from custom properties this keeps current. Its Toaster renders into its own host on <body>, out of reach of a prop.
function placeInertiaUI(): void {
    if (!document.getElementById('kit-iui-toasts')) {
        const rule = document.createElement('style');
        rule.id = 'kit-iui-toasts';
        rule.textContent =
            ".iui-toast-list[data-position^='top']{top:var(--kit-iui-toast-top)}.iui-toast-list[data-position^='bottom']{bottom:var(--kit-iui-toast-bottom)}";
        document.head.append(rule);
    }
}
watchEffect(() => {
    if (!iui || typeof document === 'undefined') return;
    const root = document.documentElement.style;
    root.setProperty(
        '--kit-iui-toast-top',
        `${topClear.value + edges.value.top}px`,
    );
    root.setProperty(
        '--kit-iui-toast-bottom',
        `calc(${edges.value.bottom}px + env(safe-area-inset-bottom))`,
    );
});

let media: MediaQueryList | undefined;
const onMedia = () => (small.value = !!media?.matches);
const onActivate = (event: Event) =>
    (lastTrigger =
        (event.target as Element | null)?.closest<HTMLElement>(
            '[data-action]',
        ) ?? lastTrigger);
let stop: (() => void) | undefined;
// A kit component that acts without a page visit (the Workbench's refused reorder) asks through `kit:toast:show`; it renders like a flash. Pages never send it.
const onClientToast = (event: Event) =>
    show((event as CustomEvent<unknown>).detail);
type UntypedOn = (
    type: string,
    callback: (event: { detail: { versionChange?: boolean } }) => void,
) => () => void;
onMounted(() => {
    installNewVersion({
        target: window,
        // `location` is Inertia 3.6's event: an older router's types don't name it, and its listener simply never fires there, so the call is untyped.
        onLocation: (listener) =>
            (router.on as unknown as UntypedOn)('location', listener),
        unsaved: pageUnsaved,
        reload: () => window.location.reload(),
        toast: iui
            ? (message, { id, action }) => {
                  measureShell();
                  return iui.toast(message, {
                      id,
                      // Info, not the package's default (a grey dot), at the kit's resolved position under the shell's pinned top like every kit toast.
                      type: 'info',
                      position: toastPosition(
                          undefined,
                          page.props.kitToasts?.position,
                          shellState(),
                      ),
                      duration: null,
                      actions: [
                          { label: action.label, onClick: action.onClick },
                      ],
                  });
              }
            : (message, options) => {
                  measureShell();
                  return toast.info(message, options);
              },
    });
    if (iui) placeInertiaUI();
    window.addEventListener('kit:toast:show', onClientToast);
    media = window.matchMedia('(max-width: 39.99rem)');
    onMedia();
    media.addEventListener('change', onMedia);
    window.addEventListener('resize', remeasure, { passive: true });
    // A new page brings its own header: measured once it has rendered, for a toast that stays across the visit.
    stopNavigate = router.on('navigate', () => void nextTick(remeasure));
    // A ShellNotice coming or going moves the shell's pinned stack (the notices sit above its breadcrumb bar): measured again once it has rendered.
    watch(
        () => shellNotices.length,
        () => void nextTick(remeasure),
    );
    document.addEventListener('pointerdown', onActivate, true);
    document.addEventListener('keydown', onActivate, true);
    const flashed = (flash: Record<string, unknown> | undefined) => {
        show(flash?.toast);
        // The package's list (its default flash key): its own Toaster adds them; here each kit toast meets its trigger and reaches `kit:toast`.
        // Unbridged (iui null), show() renders each kit toast from the list with Sonner instead.
        if (inertiaUI)
            for (const toast of (flash?.inertiaui as { toasts?: unknown[] })
                ?.toasts ?? [])
                show(toast, true);
    };
    flashed((page as unknown as { flash?: Record<string, unknown> }).flash);
    stop = router.on(
        'flash',
        (event: CustomEvent<{ flash?: Record<string, unknown> }>) =>
            flashed(event.detail.flash),
    );
});
onBeforeUnmount(() => {
    window.removeEventListener('kit:toast:show', onClientToast);
    media?.removeEventListener('change', onMedia);
    window.removeEventListener('resize', remeasure);
    stopNavigate?.();
    document.removeEventListener('pointerdown', onActivate, true);
    document.removeEventListener('keydown', onActivate, true);
    clearTimeout(bubbleTimer);
    waiting.forEach((cancel) => cancel());
    timers.forEach((timer) => clearTimeout(timer));
    stop?.();
});
// While a Modal is open (a native <dialog> in the top layer), the toasts move into it, or a toast raised from the Modal would show under it (layer.ts).
const layer = useTopLayer();
</script>
<template>
    <component
        :is="iui.Toaster"
        v-if="iui"
        :position="placement.position"
        data-kit-toaster
    />
    <Teleport :to="layer" :disabled="layer === 'body'">
        <Sonner
            v-if="!iui"
            :position="placement.position"
            :offset="offset"
            :mobile-offset="offset"
            close-button
            rich-colors
            data-kit-toaster
            :data-position="placement.position"
        />
        <div
            v-if="bubble"
            ref="bubbleEl"
            aria-hidden="true"
            :class="[
                'bg-foreground text-background pointer-events-none fixed top-(--kit-toast-top) left-(--kit-toast-left) z-50 inline-flex -translate-x-1/2 -translate-y-full items-center gap-1 rounded-full px-2.5 py-1 text-xs font-medium whitespace-nowrap shadow-(--kit-elevation-4)',
                !bubble.placed && 'invisible',
                bubble.animate &&
                    'motion-safe:animate-in motion-safe:fade-in motion-safe:zoom-in-95',
            ]"
            :style="{
                '--kit-toast-top': `${bubble.top}px`,
                '--kit-toast-left': `${bubble.left}px`,
            }"
            data-kit-toast-anchored
        >
            <Check class="size-3.5" aria-hidden="true" />{{ bubble.message }}
        </div>
        <div
            class="sr-only"
            aria-live="polite"
            aria-atomic="true"
            data-kit-toast-announce="polite"
        >
            {{ spoken.polite }}
        </div>
        <div
            class="sr-only"
            aria-live="assertive"
            aria-atomic="true"
            data-kit-toast-announce="assertive"
        >
            {{ spoken.assertive }}
        </div>
    </Teleport>
</template>
