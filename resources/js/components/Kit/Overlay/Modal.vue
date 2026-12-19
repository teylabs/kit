<script setup lang="ts">
import { Form } from '@inertiajs/vue3';
import {
    Modal as PackageModal,
    useModal,
    visitModal,
} from '@inertiaui/modal-vue';
import {
    computed,
    inject,
    onBeforeUnmount,
    onMounted,
    provide,
    ref,
    useId,
    watch,
} from 'vue';
import { focusReturns } from '@/components/Kit/Overlay/focusReturn';
import ModalPanel from '@/components/Kit/Overlay/ModalPanel.vue';
import { provideCard, provideSurface } from '@/components/Kit/Surface/surface';

/*
 * The kit's Modal: content and forms in a layer over the page. ONE component, two ways to use it, with the same props, slots and behaviour:
 *  - as the root of a server-driven modal page (inertiaui/modal: the route owns the URL, the authorisation and the props, the opener's URL is the server's, a direct visit renders the page
 *    behind it). It detects that context by itself; close, leave, the stack and history are the package's.
 *  - locally, anywhere, declared in the template and opened with `v-model:open`.
 * The panel is a column capped at the viewport: a fixed header (title, description, an `actions` slot, Close), a body that scrolls (the default slot) and a footer. With `submit` (the server's
 * action) it is a form: Inertia's <Form> wraps the panel and FormActions is the sticky footer, so the footer submits it and sees its state; a successful submit closes it and the page behind
 * refreshes; validation errors stay in. Without it the footer is the `footer` slot (its slot prop `close` asks before closing).
 *
 * Closing is explicit (Escape, Close and Cancel; the backdrop never closes). With unsaved edits (the form's, the `dirty` prop's, or a control registered with the injected `kit.modal-guard`) it
 * asks first through <Dialog> ("Keep editing" / "Discard & close"; `confirm-message` words it). `size` is sm, md, lg, xl or full; `placement` is center (the default), slideover (from the side) or drawer (a bottom sheet at every width); `as="form"` (with `submit`) makes the panel a form. On a phone sm and md are a
 * bottom sheet, and lg, xl, full and slideovers are full screen (the package's sheetBelow / fullscreenBelow). Unsaved edits also hold Back, a link away, a swipe and a reload
 * (the package's guard). Confirmations and prompts are <Dialog>, not this.
 */
const props = withDefaults(
    defineProps<{
        title: string;
        description?: string;
        size?: 'sm' | 'md' | 'lg' | 'xl' | 'full';
        placement?: 'center' | 'slideover' | 'drawer';
        as?: 'form' | 'div';
        submit?: {
            label: string;
            url: string;
            method: string;
            destructive?: boolean;
        };
        dirty?: boolean;
        busyLabel?: string;
        cancelLabel?: string;
        showCloseButton?: boolean;
        initialFocus?: 'field' | 'body';
        confirmMessage?: string;
    }>(),
    {
        size: 'lg',
        placement: 'center',
        dirty: false,
        busyLabel: 'Saving…',
        cancelLabel: 'Cancel',
        showCloseButton: true,
        initialFocus: 'field',
        confirmMessage:
            'You have unsaved changes. Are you sure you want to close without saving?',
    },
);
const open = defineModel<boolean>('open');
const emit = defineEmits<{ closed: [] }>();

// Server-driven when it is the root of a modal page: the package's renderer provides that page's context (useModal), unnamed. Every component inside the page
// inherits the same context, so a Modal nested in one (a Popover's phone sheet, a local `v-model:open` Modal) sees a context a kit Modal above it already
// renders, and stays local; inside a local modal the context is that modal's, which has a name. Local otherwise.
const context = useModal();
const server =
    context !== null &&
    context.name === null &&
    context !== inject<unknown>('kit.modal-context', null);
provide('kit.modal-context', context);
const localName = `kit-modal-${useId()}`;
// The package ships no declaration for its Modal component, so its instance is typed here by the one method used.
const modal = ref<{ close: () => void } | null>(null);
// The panel ends its opening focus window before every close the Modal starts, so nothing queued moves focus into a leaving panel.
const panel = ref<{ settle: () => void; $el?: Element } | null>(null);
const checks = new Set<() => boolean>();
provide('kit.modal-guard', {
    register: (check: () => boolean) => checks.add(check),
    unregister: (check: () => boolean) => checks.delete(check),
});

const widths: Record<string, string> = {
    sm: 'md',
    md: 'lg',
    lg: '2xl',
    xl: '4xl',
    full: '7xl',
};
const maxWidth = computed(() => widths[props.size]);
const slideover = computed(() => props.placement === 'slideover');
const formMode = computed(
    () =>
        (props.as ?? (props.submit ? 'form' : 'div')) === 'form' &&
        Boolean(props.submit),
);
const fullScreen = computed(
    () => slideover.value || (props.size !== 'sm' && props.size !== 'md'),
);
// The package draws the phone layouts (v4): below sm a small modal (sm, md) is a bottom sheet, and a large one (lg, xl, full) or a slideover fills the screen.
// A drawer is a slideover from the bottom edge at every width. The panel's own padding is the kit's (ModalPanel), so the package's is cleared.
const sheetBelow = computed(() =>
    !slideover.value && props.placement !== 'drawer' && !fullScreen.value
        ? 'sm'
        : false,
);
const fullscreenBelow = computed(() =>
    props.placement !== 'drawer' && fullScreen.value ? 'sm' : false,
);
const panelClasses = computed(() => ({
    panel: 'overflow-hidden border border-border bg-card p-0 text-card-foreground [--avatar-ring:var(--card)] shadow-(--kit-modal-shadow) sm:rounded-xl',
}));

// Focus returns to the opener: the package does not, so once the panel is leaving and focus has fallen to the page (or still sits in the leaving modal), the
// element focused when it opened gets it back, or with none the page's heading (pageStart). It keeps watching until the panel has left: a pointer press on
// Close in WebKit drops focus to the page while the panel is still there, and the package's focus trap (its role=dialog panel) pulls an early return back into it.
let opener: HTMLElement | null = null;
const remember = () => {
    focusReturns.generation++;
    opener =
        document.activeElement instanceof HTMLElement &&
        document.activeElement !== document.body
            ? document.activeElement
            : null;
};
const layers =
    'dialog, [role="dialog"], .im-dialog, .im-modal-dialog, .im-modal-wrapper, .im-modal-container, .im-modal-positioner, .im-modal-content, .im-slideover-dialog, .im-slideover-wrapper, .im-slideover-container, .im-slideover-positioner, .im-slideover-content';
// A modal opened by its URL (a server-driven modal on a direct visit) has no opener: focus goes to the page's main heading instead of falling to <body>
// (made focusable for the move, and plain again once focus leaves it), or, with no heading, to <main> (#1057).
function pageStart(): HTMLElement | null {
    const heading = [...document.querySelectorAll<HTMLElement>('h1')].find(
        (h1) => !h1.closest(layers),
    );
    const start = heading ?? document.querySelector<HTMLElement>('main');
    if (start && !start.hasAttribute('tabindex')) {
        start.tabIndex = -1;
        const plain = () => start.removeAttribute('tabindex');
        start.addEventListener('blur', plain, { once: true });
    }
    return start;
}
function returnFocus() {
    const leaving: Element | null = panel.value?.$el ?? null;
    // A modal opened by its URL mounted with focus already in its own dialog (the package focuses its panel first): that is no opener.
    const own = leaving?.closest('dialog, [role="dialog"], .im-dialog');
    const target = own?.contains(opener) ? null : opener;
    opener = null;
    const mine = ++focusReturns.generation;
    const started = Date.now();
    // Only once the leaving modal is gone: while any of its layers is mounted with focus inside, the package's focus trap takes focus straight back
    // from anything outside it. Then focus returns, and is checked again in case a trap still held it, until the cap.
    const settle = () => {
        if (
            mine !== focusReturns.generation ||
            (target !== null && !target.isConnected) ||
            Date.now() - started > 5000
        )
            return;
        const active = document.activeElement;
        const held = Boolean(
            active &&
            active !== document.body &&
            active.isConnected &&
            active.closest(layers),
        );
        if (leaving?.isConnected || held) return void setTimeout(settle, 25);
        const fallen =
            !active || active === document.body || !active.isConnected;
        // Anywhere else, the viewer moved focus on purpose.
        if (!fallen) return;
        (target ?? pageStart())?.focus({ preventScroll: true });
        setTimeout(settle, 100);
    };
    setTimeout(settle, 25);
}
if (server) onMounted(remember);
onBeforeUnmount(() => {
    if (server) returnFocus();
});

// Local use: `open` shows and hides the package's named modal; its own close (Escape, Close, Cancel) sets it back.
let handle: { close: () => void } | null = null;
const opened = (instance: unknown) =>
    (handle = instance as { close: () => void });
watch(
    () => open.value,
    async (now) => {
        if (server) return;
        if (now && !handle) {
            remember();
            opened(
                await visitModal(`#${localName}`, {
                    onClose: () => {
                        handle = null;
                        open.value = false;
                        returnFocus();
                        emit('closed');
                    },
                }),
            );
        } else if (!now && handle) {
            panel.value?.settle();
            handle.close();
        }
    },
    { immediate: true, flush: 'post' },
);
const close = () => {
    panel.value?.settle();
    modal.value?.close();
};
defineExpose({ close });
// A modal is its own surface: buttons inside it are ordinary even when it was opened from a pill or inverse toolbar.
provideSurface(() => ({ tone: 'default', shape: 'default' }));
// Its panel is the card: nothing inside draws a ground card.
provideCard();
</script>
<template>
    <PackageModal
        ref="modal"
        v-bind="server ? {} : { name: localName }"
        :close-button="false"
        close-explicitly
        :slideover="slideover || placement === 'drawer'"
        :max-width="maxWidth"
        :part-classes="panelClasses"
        :sheet-below="sheetBelow"
        :fullscreen-below="fullscreenBelow"
        :position="placement === 'drawer' ? 'bottom' : undefined"
    >
        <Form
            v-if="formMode"
            v-slot="{ isDirty }"
            :action="submit!.url"
            :method="submit!.method as 'post'"
            :options="{ preserveScroll: true }"
            class="contents"
            data-form-modal
            @success="close()"
        >
            <ModalPanel
                ref="panel"
                :title="title"
                :description="description"
                :form-mode="true"
                :submit="submit"
                :busy-label="busyLabel"
                :cancel-label="cancelLabel"
                :show-close-button="showCloseButton"
                :initial-focus="initialFocus"
                :confirm-message="confirmMessage"
                :dirty="isDirty || dirty"
                :full-screen="fullScreen"
                :checks="checks"
                @close="close()"
            >
                <template #actions><slot name="actions" /></template>
                <slot />
            </ModalPanel>
        </Form>
        <ModalPanel
            v-else
            ref="panel"
            :title="title"
            :description="description"
            :form-mode="false"
            :busy-label="busyLabel"
            :cancel-label="cancelLabel"
            :show-close-button="showCloseButton"
            :initial-focus="initialFocus"
            :confirm-message="confirmMessage"
            :dirty="dirty"
            :full-screen="fullScreen"
            :checks="checks"
            data-modal
            @close="close()"
        >
            <template #actions><slot name="actions" /></template>
            <slot />
            <template v-if="$slots.footer" #footer="{ close: ask }"
                ><slot name="footer" :close="ask"
            /></template>
        </ModalPanel>
    </PackageModal>
</template>
