<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { useOptionalFormContext } from '@/components/Kit/Form/formContext';
import { useStickyBars } from '@/components/Kit/Layout/stickyBars';
import {
    computed,
    onBeforeUnmount,
    onMounted,
    ref,
    useAttrs,
    useId,
    watch,
    type MaybeRefOrGetter,
} from 'vue';
import { fieldPath } from './repeaterState';
import Spinner from '@/components/ui/spinner/Spinner.vue';
import Button from './Button.vue';
import FormError from './FormError.vue';
import Dialog from '@/components/Kit/Overlay/Dialog.vue';
import {
    useFormFrameStatus,
    useLeaveGuard,
    useSaveFailure,
    useSubmitGate,
    warnOnce,
    type FormLike,
} from './formFrame';

/*
 * The bar at the foot of a form: the form's status, then Cancel, then the submit button, right-aligned. The status is one line; below `sm` it takes its
 * own row above the buttons, so the buttons never squeeze it into two lines. It reads the form from Inertia's <Form> context
 * (or the `form` prop, a useForm() or useSubmitForm() result, which wins). Status, one at a time: busy, errors, unsaved changes (neutral), saved. Sticky by default: pinned to
 * the viewport while the form's end is off-screen (tinted only then, measured with an IntersectionObserver sentinel), released at the form's end.
 * While the page is unsaved (the form dirty, or pending work such as an upload), leaving asks first (an Inertia visit, Back and Forward, and closing the tab;
 * formFrame.ts), and upload progress shows as a bar and a percentage. `warnOnLeave` false registers no guard at all (no router listener, no popstate or
 * navigate listener, no `beforeunload`), so a host that owns its own leave guard has it to itself. Every status line is
 * overridable: `dirtyLabel`, `errorsLabel`, `upToDateLabel` (empty by default), `savedLabel` and `failedLabel` ("Not saved", a save that failed).
 * Cancel (no `cancel-url`) resets the form and emits `cancel` every time, untouched or not, and the form's `reset` event fires either way (reset() below).
 * Save is disabled, and a second submit is swallowed, from the submit event until the save and its follow-up visit have finished (formFrame.ts's `saving`),
 * so a double click or a repeated Enter sends one save, even through an app's own button in the `submit` slot. A save that turned a dirty form clean keeps
 * Save disabled, and a submit swallowed, until the form changes again (it shows "Saved" meanwhile), so a press right after it never saves the same values twice.
 * Save is disabled, and Enter does not submit, while it cannot succeed (formFrame.ts's useSubmitGate): pending work in flight (an upload), an open stale-write
 * conflict (a useSubmitForm's `conflict`), or `canSubmit` false (this prop, a boolean, Ref or getter, or a useSubmitForm's option). The button is described by the reason.
 * It is the form's last child; delete never goes here (a separate danger zone). `density` compact is the bar inside something small that has its own edge and
 * padding (a comment composer, a card's footer row): no top border or padding of its own and an 8px gap; the default bar is unchanged.
 * The form error line: an error that names no field on the form would otherwise show nowhere, so the bar shows it on one line above the buttons
 * (role="alert", data-form-error). It shows the first of the `formErrorKeys` errors (`_form`, `lock_version`, `version` by default, in that order), else the
 * first error no field on the form claims. A field claims a name with `data-field-name` (every kit Field with a `name`), read inside the closest <form>
 * once mounted. The `form-error` slot ({ message, key }) replaces the whole line; an empty one turns it off for a form that lists its errors itself.
 * While the line (or its slot) shows, the errors status (`errorsLabel`) is left out, so the bar holds one red message; ordinary field errors keep it.
 * A save that fails with no answer the form can show (formFrame.ts's keepFormsOnFailure, installed by applyFormDefaults()): a 500, another error page (403,
 * 404) or no response at all keeps the form and its input, and the bar shows the failure in place of the form error line (role="alert", data-form-failure
 * with its kind) with a Try again button that submits the form again, and the status "Not saved". It clears on the next submit, edit or successful save. Only this
 * form's own save is kept: each submit the bar lets through claims the next visit (useSaveFailure's claim()). A 419 asks the session check first (session-ui's `pageSession.path`, `/session`), as the
 * page's own person, and sends the save again once on its own while they are still signed in (Save is disabled while it asks); signed out, or signed in as
 * someone else (a 409 `session_changed` too), the line links to sign in (a new tab). A guest page (a public form) asks whether the browser is still a
 * guest instead, retries once while it is, and never links to sign in; someone signed in since shows a `switched` line. A check that can't answer (no
 * session-ui routes, a 404, a host page) and a second 419 show "This page expired" with Try again and no Sign in. A browser offline says so. A 409
 * `workspace_changed` (another workspace opened in another tab) shows the `switched` line with Reload in place of Try again, and is never sent again. A 403
 * shows its page's message with no Try again: the same save would be refused again.
 * `layoutOnly` draws only the bar, for a form that isn't Inertia's (a passkey ceremony, a script that posts itself): no submit gate (Save is never held or
 * disabled by the bar, and the form's submit is never swallowed), no leave guard and no "needs a form" warning. The status, Cancel, the slots and the form
 * error line still read a `form` if one is given. It is read once, at mount.
 */
// The submit may be the server's action descriptor (`:submit="save"`): its label is the button's, and `disabled` with a `reason` shows the reason in the status
// slot and disables the button; a form the viewer cannot use is never a form with nothing to press. `destructive` draws it as the destructive button (a Modal
// that removes something), as the descriptor's own flag says.
type SubmitAction = {
    key?: string;
    label: string;
    disabled?: boolean;
    reason?: string | null;
    destructive?: boolean;
};
const props = withDefaults(
    defineProps<{
        form?: FormLike;
        submit?: SubmitAction;
        submitLabel?: string;
        busyLabel?: string;
        savedLabel?: string;
        dirtyLabel?: string;
        errorsLabel?: string;
        upToDateLabel?: string;
        failedLabel?: string;
        cancelUrl?: string;
        cancel?: boolean;
        sticky?: boolean;
        warnOnLeave?: boolean;
        canSubmit?: MaybeRefOrGetter<boolean>;
        density?: 'default' | 'compact';
        formErrorKeys?: string[];
        layoutOnly?: boolean;
    }>(),
    {
        formErrorKeys: () => ['_form', 'lock_version', 'version'],
        canSubmit: true,
        density: 'default',
        dirtyLabel: 'Unsaved changes',
        errorsLabel: 'There are errors in your submission.',
        upToDateLabel: '',
        failedLabel: 'Not saved',
        form: undefined,
        submit: undefined,
        submitLabel: 'Save',
        busyLabel: 'Saving…',
        savedLabel: 'Saved',
        cancelUrl: undefined,
        cancel: true,
        sticky: true,
        warnOnLeave: true,
        layoutOnly: false,
    },
);
defineOptions({ inheritAttrs: false });

const context = useOptionalFormContext() as FormLike | undefined;
const source = computed<FormLike | undefined>(() => props.form ?? context);
// With no form, Save never shows processing. A dev build logs an error for each such bar; a production build warns once per page load.
if (!props.layoutOnly && !props.form && !context) {
    const message =
        "<FormActions> needs a form: put it inside Inertia's <Form>, or pass a useForm() or useSubmitForm() result as :form.";
    if (import.meta.env?.DEV) console.error(message);
    else warnOnce(message);
}

const locked = computed(() => Boolean(props.submit?.disabled));
const label = computed(() => props.submit?.label ?? props.submitLabel);
// Status, the dirty flag and the leave guard are the form frame's (formFrame.ts), shared with the Workbench's `:form`. A failed save (below) shows "Not saved".
let saveFailure: ReturnType<typeof useSaveFailure> | undefined;
// Saved and clean (below): Save is held off and the status stays "Saved" until the form changes again.
const savedClean = ref(false);
const { processing, progress, state, dirty, statusText, statusClass } =
    useFormFrameStatus(() => source.value, {
        labels: () => props,
        locked: () => locked.value,
        reason: () => props.submit?.reason,
        failed: () => Boolean(saveFailure?.failure.value),
        saved: () => savedClean.value,
    });

// Why Save cannot succeed now, if it cannot: the button is disabled and described by it, and the form's own submit (Enter) is stopped before it starts.
// layoutOnly: no gate, so nothing on the page (an upload, a conflict, `canSubmit`) holds this bar's Save.
const gateId = `${useId()}-blocked`;
const gate = props.layoutOnly
    ? {
          blocked: computed(() => null),
          reason: computed<string | null>(() => null),
          describedBy: computed<string | undefined>(() => undefined),
      }
    : useSubmitGate(
          () => source.value,
          () => props.canSubmit,
          gateId,
      );
const attrs = useAttrs();
// A host's own aria-describedby on the button is kept, after the reason.
const describedBy = computed(
    () =>
        [gate.describedBy.value, attrs['aria-describedby']]
            .filter(Boolean)
            .join(' ') || undefined,
);
// A submit while the last one is still saving is swallowed too, from its submit event on: before Inertia's onStart turns `processing` on, and whatever
// button sent it (an app's own button in the `submit` slot is never disabled by the bar). `submitting` is set by the submit this lets through and cleared
// when the leave guard's `saving` ends (formFrame.ts: processing off and no visit in flight).
let submitting = false;
// Saved and clean: a save that went out with changes and came back with the form clean holds Save off (disabled, a submit swallowed) until the form
// changes again, so a press right after it never sends the same values twice. A form saved clean (an action with nothing to edit) can be pressed again.
let sentDirty = false;
watch(processing, (now) => {
    if (now) sentDirty = dirty.value;
});
watch(
    () => !processing.value && Boolean(source.value?.recentlySuccessful),
    (now) => {
        if (now && sentDirty && !dirty.value) savedClean.value = true;
    },
);
watch(dirty, (now) => {
    if (now) savedClean.value = false;
});
function holdSubmit(event: Event) {
    if (
        !gate.blocked.value &&
        !processing.value &&
        !submitting &&
        !savedClean.value
    ) {
        submitting = true;
        saveFailure?.claim();
        return;
    }
    event.preventDefault();
    event.stopImmediatePropagation();
}

const emit = defineEmits<{ cancel: [] }>();
// Cancel resets the form and clears its errors, then emits `cancel`. Inertia's <Form> fires `reset` on its form only when a field changed, so on an untouched
// form the bar fires it itself: a host that closes on the form's reset closes either way, and only one reset reaches it.
function reset() {
    const form = bar.value?.closest('form');
    let fired = false;
    const seen = () => (fired = true);
    form?.addEventListener('reset', seen);
    if (source.value?.resetAndClearErrors) source.value.resetAndClearErrors();
    else {
        source.value?.reset();
        source.value?.clearErrors?.();
    }
    form?.removeEventListener('reset', seen);
    if (!fired)
        form?.dispatchEvent(
            new Event('reset', { bubbles: true, cancelable: true }),
        );
    emit('cancel');
}

// Sticky: the bar is pinned while the sentinel after it (the form's end) is off-screen.
const bar = ref<HTMLElement>();
const sentinel = ref<HTMLElement>();
const pinned = ref(false);

// The names the form's fields claim, read once mounted and after each change of errors (post-flush, so a field the errors brought in counts). Until
// then nothing counts as unclaimed: a page that loads with field errors never flashes them on the line.
const claimed = ref<Set<string>>();
function readClaimed() {
    const scope =
        bar.value?.closest('form') ?? bar.value?.closest('[data-form-card]');
    claimed.value = new Set(
        Array.from(
            scope?.querySelectorAll<HTMLElement>('[data-field-name]') ?? [],
            (field) => fieldPath(field.dataset.fieldName ?? ''),
        ),
    );
}
watch(() => source.value?.errors, readClaimed, { flush: 'post', deep: true });
const formError = computed(() => {
    const errors = Object.entries(source.value?.errors ?? {}).filter(
        (entry): entry is [string, string] => Boolean(entry[1]),
    );
    const named = props.formErrorKeys
        .map((key) => errors.find(([name]) => name === key))
        .find(Boolean);
    const unclaimed = claimed.value
        ? errors.find(
              ([name]) =>
                  !props.formErrorKeys.includes(name) &&
                  !claimed.value!.has(fieldPath(name)),
          )
        : undefined;
    const [key, message] = named ?? unclaimed ?? [];
    return key ? { key, message: message! } : undefined;
});
// The form error line already says what went wrong: the errors status would be a second red message beside it.
const shownStatus = computed(() =>
    formError.value && state.value === 'errors' ? '' : statusText.value,
);
// While pinned at the viewport's foot, the bar registers its inset so the shell's Toaster lifts bottom toasts clear of Save. Only at the foot: a bar still
// marked pinned while the form reflows (a save that shrinks it) sits mid-page, and its inset would lift the toasts off-screen.
const atFoot = () => {
    const rect = bar.value?.getBoundingClientRect();
    return (
        rect !== undefined && Math.abs(window.innerHeight - rect.bottom) <= 12
    );
};
useStickyBars().track(bar, () => props.sticky && pinned.value && atFoot());
let observer: IntersectionObserver | undefined;
let frame = 0;
function revealFocus() {
    cancelAnimationFrame(frame);
    // A focused field the pinned bar covers scrolls clear (after the browser's own caret scrolling).
    frame = requestAnimationFrame(() =>
        requestAnimationFrame(() => {
            const active = document.activeElement;
            const form = bar.value?.closest('form');
            if (
                !props.sticky ||
                !pinned.value ||
                !(active instanceof HTMLElement) ||
                !form?.contains(active) ||
                bar.value?.contains(active)
            )
                return;
            const field = active.getBoundingClientRect();
            const footer = bar.value?.getBoundingClientRect();
            if (
                footer &&
                field.bottom > footer.top &&
                field.top < footer.bottom
            )
                active.scrollIntoView({
                    block: 'center',
                    behavior: 'instant' as ScrollBehavior,
                });
        }),
    );
}
// Leave warning (formFrame.ts): off with `warn-on-leave` false here, or `warnOnLeave: false` on a useSubmitForm.
const { askLeave, leave, saving } = useLeaveGuard(
    () => dirty.value,
    () =>
        !props.layoutOnly &&
        props.warnOnLeave &&
        source.value?.warnOnLeave !== false,
    // layoutOnly: the guard never sees the form's submits, so it never marks a save in flight, which would disable Save for a moment after each press.
    () => (props.layoutOnly ? null : bar.value?.closest('form')),
    () => processing.value,
);
watch(saving, (now) => {
    if (!now) submitting = false;
});
// A save that failed with no answer the form can show (a 500, another error page, the network): the form stays, the line says why and offers Try again.
saveFailure = useSaveFailure(
    () => saving.value,
    () => bar.value?.closest('form'),
);
const { failure, checking, signInUrl, canRetry, retry } = saveFailure;
// A `switched` failure (another workspace opened in another tab) is fixed only by reading the page again: never retried.
const reloadPage = () => window.location.reload();
let ownForm: HTMLFormElement | null | undefined;
onMounted(() => {
    const form = bar.value?.closest('form');
    ownForm = form;
    readClaimed();
    // Capture on the form itself: it runs before the form's own submit handlers (Inertia's <Form>, FormCard), so a blocked save never starts.
    if (!props.layoutOnly) form?.addEventListener('submit', holdSubmit, true);
    form?.addEventListener('focusin', revealFocus);
    form?.addEventListener('input', revealFocus);
    if (props.sticky && sentinel.value && 'IntersectionObserver' in window) {
        // Pinned only while the form's end is BELOW the viewport (not when the whole form has been scrolled past).
        observer = new IntersectionObserver(
            ([entry]) => {
                pinned.value =
                    !entry.isIntersecting && entry.boundingClientRect.top > 0;
            },
            { threshold: 0 },
        );
        observer.observe(sentinel.value);
    }
});
onBeforeUnmount(() => {
    ownForm?.removeEventListener('submit', holdSubmit, true);
    cancelAnimationFrame(frame);
    observer?.disconnect();
});
</script>
<template>
    <div
        ref="bar"
        data-form-actions
        :data-density="density === 'compact' ? density : undefined"
        :data-state="state"
        :data-pinned="sticky && pinned"
        :class="[
            'relative z-5 flex flex-wrap items-center justify-end transition-colors',
            density === 'compact'
                ? 'gap-2'
                : 'gap-3 border-t px-6 py-3 pb-[calc(0.75rem+env(safe-area-inset-bottom))]',
            sticky && 'sticky bottom-0',
            sticky && pinned
                ? 'border-border bg-background shadow-[0_-4px_12px_-8px_rgb(0_0_0/0.15)] dark:shadow-[0_-4px_12px_-8px_rgb(0_0_0/0.6)]'
                : 'border-transparent',
        ]"
    >
        <div
            v-if="progress !== null"
            role="progressbar"
            aria-label="Upload progress"
            aria-valuemin="0"
            aria-valuemax="100"
            :aria-valuenow="Math.round(progress)"
            class="bg-muted absolute inset-x-0 top-0 h-0.5"
            data-form-progress
        >
            <div
                class="bg-primary h-full w-(--kit-form-progress)"
                :style="{ '--kit-form-progress': `${progress}%` }"
            />
        </div>
        <div
            v-if="failure"
            role="alert"
            class="text-destructive-text flex min-w-0 basis-full flex-wrap items-center gap-x-3 gap-y-1 text-sm"
            :data-form-failure="failure.kind"
        >
            <span class="min-w-0" data-form-failure-message>{{
                failure.message
            }}</span>
            <a
                v-if="failure.signIn"
                :href="signInUrl"
                target="_blank"
                rel="noopener"
                class="focus-visible:ring-ring rounded-sm font-medium underline underline-offset-4 focus-visible:ring-2 focus-visible:outline-none"
                data-form-sign-in
                >Sign in</a
            >
            <Button
                v-if="failure.kind === 'switched'"
                variant="secondary"
                size="sm"
                type="button"
                data-form-reload
                @click="reloadPage"
                >Reload</Button
            >
            <Button
                v-else-if="!failure.permanent"
                variant="secondary"
                size="sm"
                type="button"
                :disabled="!canRetry || processing || saving"
                data-form-retry
                @click="retry"
                >Try again</Button
            >
        </div>
        <template v-else-if="formError">
            <slot
                v-if="$slots['form-error']"
                name="form-error"
                :message="formError.message"
                :key="formError.key"
            />
            <FormError
                v-else
                :message="formError.message"
                class="min-w-0 basis-full"
                :data-form-error-key="formError.key"
            />
        </template>
        <slot name="status" :state="state">
            <span
                :class="[
                    'min-h-5 min-w-0 flex-1 truncate text-right text-sm whitespace-nowrap',
                    shownStatus && 'max-sm:basis-full',
                    statusClass,
                ]"
                data-form-status
                :data-state="state"
                >{{ shownStatus }}</span
            >
        </slot>
        <span class="sr-only" role="status" aria-live="polite">{{
            shownStatus
        }}</span>
        <slot name="actions" />
        <template v-if="cancel">
            <Link
                v-if="cancelUrl"
                :href="cancelUrl"
                class="bg-secondary text-secondary-foreground hover:bg-secondary/80 focus-visible:ring-ring inline-flex h-9 items-center justify-center rounded-md px-4 text-sm font-medium focus-visible:ring-2 focus-visible:outline-none"
                data-form-cancel
                >Cancel</Link
            >
            <Button
                v-else
                variant="secondary"
                type="button"
                :disabled="processing"
                data-form-cancel
                @click="reset"
                >Cancel</Button
            >
        </template>
        <slot name="submit">
            <Button
                type="submit"
                :variant="submit?.destructive ? 'destructive' : 'primary'"
                :disabled="
                    processing ||
                    saving ||
                    savedClean ||
                    checking ||
                    locked ||
                    !!gate.blocked.value
                "
                :aria-busy="processing || undefined"
                data-form-submit
                :data-action="submit?.key ?? 'save'"
                :data-blocked="gate.blocked.value ?? undefined"
                :title="gate.reason.value ?? undefined"
                v-bind="$attrs"
                :aria-describedby="describedBy"
            >
                <span class="grid">
                    <span
                        :class="[
                            'col-start-1 row-start-1',
                            processing && 'invisible',
                        ]"
                        >{{ label }}</span
                    >
                    <span
                        :class="[
                            'col-start-1 row-start-1 flex items-center justify-center gap-2',
                            !processing && 'invisible',
                        ]"
                        aria-hidden="true"
                        ><Spinner />{{ busyLabel }}</span
                    >
                </span>
            </Button>
        </slot>
        <span
            v-if="gate.reason.value"
            :id="gate.describedBy.value"
            class="sr-only"
            data-form-blocked
            >{{ gate.reason.value }}</span
        >
    </div>
    <div ref="sentinel" aria-hidden="true" class="h-px" data-form-sentinel />
    <Dialog
        v-model:open="askLeave"
        title="Leave this page?"
        description="You have unsaved changes. If you leave, they are lost."
        confirm-label="Leave"
        cancel-label="Stay"
        @confirm="leave"
    />
</template>
