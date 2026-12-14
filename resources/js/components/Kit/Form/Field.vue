<script setup lang="ts">
import {
    cardErrorsKey,
    useOptionalFormContext,
} from '@/components/Kit/Form/formContext';
import { computed, inject, provide } from 'vue';
import { FIELD_ARIA } from './fieldAria';
import {
    fieldError,
    fieldPath,
    rowErrorsKey,
    rowPathKey,
} from './repeaterState';
import { Label } from '@/components/ui/label';

// A labelled field: the label, the control in the default slot, an optional description, and the error as an alert. Inside Inertia's <Form> (or a FormCard
// given a `form`, outside one) the error is the form's `errors[name]`, with `name` a bracket path (`items[0][name]`, `items[0].name`) or a dot path (`items.0.name`); inside a Repeater row, a name
// under that row reads the row's errors instead (the form's, re-keyed to the row's current place, so an error stays with its row when the rows move). `error` passes one explicitly. `span` is how many of a FormCard's six columns it takes (a whole row by default, from the card; the wider
// widths apply from `sm` up); outside a card there is no grid and no span. `labelHidden` hides the label visually (it stays the control's name): `true`, or from the viewport's `lg` or a container's `@lg` up. The control takes `id`; every Kit/Form control then reads this field (fieldAria) for `aria-describedby`, naming only the description and error actually rendered, and `aria-invalid` while there is an error. The label is `<id>-label`, for a group control (RadioCardGroup) to name itself by.
// The root carries `data-field-name` (the `name`), so FormActions knows which errors a field on the form shows and which it must show itself.
const props = withDefaults(
    defineProps<{
        id: string;
        label: string;
        name?: string;
        description?: string;
        error?: string;
        span?: 1 | 2 | 3 | 4 | 5 | 6;
        labelHidden?: boolean | 'lg' | '@lg';
    }>(),
    {
        name: undefined,
        description: undefined,
        error: undefined,
        span: undefined,
        labelHidden: false,
    },
);
const context = useOptionalFormContext() as
    { errors?: Record<string, string> } | undefined;
const cardErrors = inject(cardErrorsKey, undefined);
const rowErrors = inject(rowErrorsKey, undefined);
const rowPath = inject(rowPathKey, undefined);
const inRow = (name: string) =>
    rowPath !== undefined &&
    fieldPath(name).startsWith(`${fieldPath(rowPath.value)}.`);
const message = computed(
    () =>
        props.error ??
        (props.name
            ? fieldError(
                  inRow(props.name)
                      ? rowErrors?.value
                      : (context?.errors ?? cardErrors?.()),
                  props.name,
              )
            : undefined),
);
// Whole class strings, never built from the prop (Tailwind finds classes by scanning the source).
// The ids the control is described by: only nodes this field renders, so none dangles.
provide(FIELD_ARIA, {
    id: props.id,
    describedBy: computed(() =>
        [
            props.description ? `${props.id}-description` : '',
            message.value ? `${props.id}-error` : '',
        ].filter(Boolean),
    ),
    invalid: computed(() => Boolean(message.value)),
});
// `labelHidden` keeps the label for assistive technology only (sr-only): always (true), or from a width up, where a grid's column headers already say it.
// `lg` is the viewport; `@lg` is the nearest container, as a Repeater's table layout uses.
const labelHides = {
    lg: 'lg:sr-only',
    '@lg': '@lg:sr-only',
} as const;
const spans = {
    1: 'col-span-6 sm:col-span-1',
    2: 'col-span-6 sm:col-span-2',
    3: 'col-span-6 sm:col-span-3',
    4: 'col-span-6 sm:col-span-4',
    5: 'col-span-6 sm:col-span-5',
    6: 'col-span-6',
} as const;
</script>
<template>
    <div
        :class="['grid min-w-0 content-start gap-2', span && spans[span]]"
        :data-field-name="name"
    >
        <Label
            :id="`${id}-label`"
            :for="id"
            :class="
                labelHidden === true
                    ? 'sr-only'
                    : labelHidden
                      ? labelHides[labelHidden]
                      : undefined
            "
            >{{ label }}</Label
        >
        <slot />
        <p
            v-if="description"
            :id="`${id}-description`"
            class="text-muted-foreground text-sm"
        >
            {{ description }}
        </p>
        <p
            v-if="message"
            :id="`${id}-error`"
            role="alert"
            class="text-destructive-text text-sm"
        >
            {{ message }}
        </p>
    </div>
</template>
