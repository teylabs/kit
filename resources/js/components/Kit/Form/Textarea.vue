<script setup lang="ts">
import { computed, onMounted, ref, useAttrs, useModel } from 'vue';
import { useFieldAria } from './fieldAria';
import { autofillAttrs } from './passwordManagers';
import { useLocked } from './useLocked';

// The multi-line input, styled as Input is; `invalid` marks it for the error state, and the other attributes pass through.
// `defaultValue` is the starting text when there is no v-model (uncontrolled); `hasFocus` focuses it on mount; `autosize` grows it with its content, from
// two lines up to the locked maximum, then scrolls. `focus()` is exposed. `v-model` may hold null (a stored null): it shows empty, stays null until the person types, and
// `defaultValue` fills only an unbound model, never a null one. Bound one way (`:model-value` with no update listener) it keeps the person's text, as defineModel does,
// until the parent passes a new value.
// Like Input, it invites no password manager: autocomplete="off" (or the caller's own token) and data-1p-ignore, data-lpignore and data-bwignore.
// Inside a locked LockedForm it is read-only through the context (the LockedForm spec): native `readonly`, sized to its content up to its maximum, then scrolling; the `muted` fill, the value at full contrast and the default arrow pointer. A caller's own `disabled` still wins.
defineOptions({ inheritAttrs: false });
const props = defineProps<{
    invalid?: boolean;
    defaultValue?: string;
    hasFocus?: boolean;
    autosize?: boolean;
    modelValue?: string | null;
}>();
// The model is typed apart from the emit, which never carries null: an edit emits the text.
defineEmits<{ 'update:modelValue': [value: string] }>();
const model = useModel(props, 'modelValue');
if (model.value === undefined && props.defaultValue !== undefined)
    model.value = props.defaultValue;
const field = ref<HTMLTextAreaElement>();
onMounted(() => {
    if (props.hasFocus) field.value?.focus();
});
defineExpose({ focus: () => field.value?.focus() });
const attrs = useAttrs();
const lock = useLocked();
// Inside a Field: described only by what it renders, and invalid while it has an error.
const aria = useFieldAria(attrs, () => props.invalid);
const locked = computed(
    () =>
        lock.locked &&
        (attrs.disabled === undefined || attrs.disabled === false),
);
const autofill = computed(() => autofillAttrs(undefined, attrs.autocomplete));
</script>
<template>
    <textarea
        ref="field"
        v-bind="{ ...$attrs, ...autofill }"
        v-model="model"
        :readonly="locked || (attrs.readonly as boolean | undefined)"
        :aria-describedby="aria['aria-describedby']"
        :aria-invalid="aria['aria-invalid']"
        :data-locked="locked || undefined"
        :data-autosize="autosize || undefined"
        :class="[
            autosize && !locked
                ? 'field-sizing-content max-h-80 min-h-16'
                : 'min-h-24',
            'placeholder:text-muted-foreground focus-visible:ring-ring aria-invalid:border-destructive aria-invalid:ring-destructive w-full rounded-md border px-3 py-2 text-base transition-[color,box-shadow] outline-none focus-visible:ring-2 disabled:cursor-not-allowed disabled:opacity-50 md:text-sm',
            locked
                ? 'border-border bg-muted text-foreground field-sizing-content max-h-80 cursor-default shadow-none'
                : 'border-[color:var(--kit-field-edge,var(--input))] bg-[var(--kit-field,var(--card))] shadow-(--kit-elevation-1) dark:bg-[var(--kit-field,var(--card))]',
        ]"
    />
</template>
