<script setup lang="ts">
import {
    cardErrorsKey,
    useOptionalFormContext,
} from '@/components/Kit/Form/formContext';
import { computed, provide, ref, watch } from 'vue';
import FormActions from './FormActions.vue';
import { focusFirstInvalid, formConflict, type FormLike } from './formFrame';
import { provideFormSubmit } from './formSubmit';
import { provideCard } from '@/components/Kit/Surface/surface';
import { isSubmitForm } from './submitForm';
import { provideNoticeOwner, useLockedNotice } from './useLocked';

// A card for a form: an optional title and description, a six-column grid for the fields (each Field takes a `span`), fieldsets inside it, and the
// FormActions bar in its footer. The submit and Cancel wording pass through (`submit-label`, `busy-label`, `cancel`, `cancel-url`); `actions` replaces the bar.
// Inside a locked LockedForm the footer is the notice (and the reason) instead: no submit, no Cancel, no status, no sticky bar and no leave-page warning.
// Given a useSubmitForm() result as `form` (and no Inertia <Form> around it), the card is the <form> itself: novalidate, Enter and Save call form.submit()
// with no visit and a failure moves focus to the first invalid field. Given a useForm() result as `form` and a `@submit` handler (and no <Form> around it),
// the card is the <form> too: Enter and Save call the handler with the submit event (default prevented), which makes the visit itself
// (`form.put(url, { onFinish: () => form.reset('secret') })`), so its options stay the page's. Inside an Inertia <Form>, or after a useForm visit the card
// submitted, a visit that ends with field errors moves focus to the first invalid field, unless focus has moved outside the card meanwhile; a conflict
// leaves it to the conflict notice. A card that owns its form gives a Field with a `name` its `errors[name]`, as <Form> does. `submit` stays the action descriptor. The bar shows the form error line (FormActions):
// `form-error-keys` and the `form-error` slot pass through. `tone="danger"` is a danger zone's form (delete your account): a red edge and a red title, as on an
// ActionCard, and the card keeps its background; pass the server's `submit` with `destructive` so its button is the destructive one.
const props = withDefaults(
    defineProps<{
        title?: string;
        description?: string;
        tone?: 'default' | 'danger';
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
        form?: object;
        submit?: { label: string; disabled?: boolean; reason?: string | null };
        formErrorKeys?: string[];
        onSubmit?: (event: SubmitEvent) => unknown;
    }>(),
    {
        title: undefined,
        description: undefined,
        tone: 'default',
        submitLabel: 'Save',
        busyLabel: 'Saving…',
        savedLabel: 'Saved',
        cancelUrl: undefined,
        cancel: true,
        sticky: true,
        warnOnLeave: true,
        form: undefined,
        submit: undefined,
        formErrorKeys: undefined,
        onSubmit: undefined,
    },
);
// Cancel's `cancel` passes through (FormActions emits it whether or not anything changed).
const emit = defineEmits<{ cancel: [] }>();
provideNoticeOwner();
// A Button in the card submits its form unless it says otherwise.
provideFormSubmit();
const lock = useLockedNotice();
const context = useOptionalFormContext();
// A useForm() with a `@submit` handler: the page's own visit (the handler is a prop, so a FormCard without one never becomes a <form>).
const visits = computed(
    () =>
        !context &&
        !isSubmitForm(props.form) &&
        !!props.form &&
        !!props.onSubmit,
);
const own = computed(
    () => !context && (isSubmitForm(props.form) || visits.value),
);
provide(cardErrorsKey, () =>
    own.value
        ? ((props.form as FormLike).errors as Record<string, string>)
        : undefined,
);
const card = ref<HTMLElement>();
async function submitted(event: Event) {
    if (!own.value) return;
    event.preventDefault();
    if (visits.value) return props.onSubmit!(event as SubmitEvent);
    if (!isSubmitForm(props.form)) return;
    const form = props.form;
    if (await form.submit()) return;
    if (form.hasErrors && !form.conflict)
        await focusFirstInvalid(() => [card.value], form.errors);
}
// A visit ending with errors (an Inertia <Form>'s, or the `@submit` handler's useForm): the browser has dropped focus on <body> (the busy Save is disabled),
// so it goes to the first invalid field.
const visiting = computed(
    () =>
        (context as FormLike | null) ??
        (visits.value ? (props.form as FormLike) : null),
);
watch(
    () => visiting.value?.processing,
    async (processing, was) => {
        const form = visiting.value;
        if (!was || processing || !form?.hasErrors || formConflict(form))
            return;
        const active = document.activeElement;
        if (active && active !== document.body && !card.value?.contains(active))
            return;
        await focusFirstInvalid(() => [card.value], form.errors);
    },
    { flush: 'post' },
);
// A FormCard is a card on any ground: nothing inside draws a ground card.
provideCard();
</script>
<template>
    <component
        :is="own ? 'form' : 'section'"
        ref="card"
        :novalidate="own || undefined"
        :class="[
            'bg-card text-card-foreground rounded-xl border shadow-(--kit-card-shadow) [--avatar-ring:var(--card)]',
            tone === 'danger' && 'border-destructive/50',
        ]"
        data-form-card
        :data-form-card-tone="tone"
        @submit="submitted"
    >
        <header v-if="title" class="px-6 pt-6">
            <h2
                :class="[
                    'text-base font-semibold',
                    tone === 'danger' && 'text-destructive-text',
                ]"
            >
                {{ title }}
            </h2>
            <p v-if="description" class="text-muted-foreground mt-1 text-sm">
                {{ description }}
            </p>
        </header>
        <div
            :class="[
                'grid grid-cols-6 gap-x-4 gap-y-6 p-6 *:col-span-6',
                title ? 'pt-5' : '',
            ]"
        >
            <slot />
        </div>
        <div
            v-if="lock.shown"
            :id="lock.id"
            class="text-muted-foreground border-t px-4 py-3 text-sm sm:px-6"
            data-form-notice
        >
            <p>{{ lock.notice }}</p>
            <p v-if="lock.reason" class="mt-1" data-form-notice-reason>
                {{ lock.reason }}
            </p>
        </div>
        <slot v-if="!lock.locked" name="actions">
            <FormActions
                :form="form as never"
                :submit="submit"
                :submit-label="submitLabel"
                :busy-label="busyLabel"
                :saved-label="savedLabel"
                :dirty-label="dirtyLabel"
                :errors-label="errorsLabel"
                :up-to-date-label="upToDateLabel"
                :failed-label="failedLabel"
                :cancel-url="cancelUrl"
                :cancel="cancel"
                :sticky="sticky"
                :warn-on-leave="warnOnLeave"
                :form-error-keys="formErrorKeys"
                @cancel="emit('cancel')"
                ><template v-if="$slots['form-error']" #form-error="slotProps"
                    ><slot name="form-error" v-bind="slotProps" /></template
                ><template v-if="$slots.status" #status="slotProps"
                    ><slot name="status" v-bind="slotProps" /></template
                ><template v-if="$slots.submit" #submit
                    ><slot name="submit" /></template
            ></FormActions>
        </slot>
    </component>
</template>
