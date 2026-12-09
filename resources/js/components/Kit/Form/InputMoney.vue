<script setup lang="ts">
import { computed, ref, watch, watchEffect } from 'vue';
import { usePage } from '@inertiajs/vue3';
import Input from './Input.vue';
import { numberDefaults, numberFormat } from './number';

// A money amount bound with `v-model` in integer minor units (cents): `1234.5` typed is `123450`. It is a bare control, so it sits label-less in a line row,
// named by `aria-label` or by a Field (`label-hidden` keeps the label as its name only). What the person types is the source of truth while it still parses to
// the model, so the text is never reformatted under the cursor; on blur a valid amount shows in the locale's form ("1,234.50"), and a new model from outside
// (a reload, a computed total) rewrites the text. Text it cannot read exactly (letters, more decimals than the currency has, a negative without `signed`, an
// amount past a safe integer) stays on screen, marked `aria-invalid` with the reason as the input's validity message, and is never committed or rounded.
// An empty field writes `empty` (default null; `:empty="0"` for a required amount). `currency` and `locale` default to the host's `kitNumber`, as InputNumber's.
// With `name` a hidden input submits the minor units. The other attributes land on the input, as on Input; a locked LockedForm makes it read-only.
defineOptions({ inheritAttrs: false });
const props = withDefaults(
    defineProps<{
        modelValue?: number | null;
        currency?: string;
        locale?: string;
        signed?: boolean;
        empty?: number | null;
        name?: string;
        invalid?: boolean;
    }>(),
    {
        modelValue: null,
        currency: undefined,
        locale: undefined,
        empty: null,
        name: undefined,
    },
);
const emit = defineEmits<{ 'update:modelValue': [value: number | null] }>();
const page = usePage();
const codec = computed(() => {
    const defaults = numberDefaults(
        page?.props?.kitNumber as
            { locale?: string; currency?: string } | undefined,
        typeof navigator === 'undefined' ? null : navigator.language,
    );
    return numberFormat({
        kind: 'money',
        currency: props.currency ?? defaults.currency,
        locale: props.locale ?? defaults.locale,
        signed: props.signed,
    });
});
// The text for a model: the locale's form, or empty for null.
const show = (value: number | null | undefined) =>
    value === null || value === undefined || !Number.isSafeInteger(value)
        ? ''
        : codec.value.format(String(value));
// What typed text means: { value } (null when empty) or { error }.
function read(text: string): { value?: number | null; error?: string } {
    const { value, error } = codec.value.parse(text);
    if (error) return { error };
    if (value === '') return { value: null };
    const units = Number(value);
    return Number.isSafeInteger(units)
        ? { value: units }
        : { error: 'Enter a smaller amount.' };
}
const text = ref(show(props.modelValue));
const error = ref('');
const field = ref<InstanceType<typeof Input>>();
watch(
    () => [props.modelValue, codec.value] as const,
    ([value]) => {
        const typed = read(text.value);
        const same =
            !typed.error &&
            (typed.value ?? props.empty) === (value ?? props.empty);
        if (!same) {
            text.value = show(value);
            error.value = '';
        }
    },
);
function onInput(raw: string | number) {
    text.value = String(raw);
    const typed = read(text.value);
    error.value = typed.error ?? '';
    if (typed.error) return;
    const next = typed.value ?? props.empty;
    if (next !== props.modelValue) emit('update:modelValue', next);
}
function onBlur() {
    if (!error.value) text.value = show(props.modelValue);
}
// The reason travels as the input's validity, so a native submit stops on it and assistive technology can read it.
watchEffect(
    () => {
        const el = (field.value?.$el ?? null) as HTMLInputElement | null;
        el?.setCustomValidity?.(error.value);
    },
    { flush: 'post' },
);
</script>
<template>
    <Input
        ref="field"
        v-bind="$attrs"
        type="text"
        inputmode="decimal"
        autocomplete="off"
        data-slot="input-money"
        :data-invalid="error ? true : undefined"
        :model-value="text"
        :invalid="invalid || Boolean(error)"
        class="text-right tabular-nums"
        @update:model-value="onInput"
        @blur="onBlur"
    />
    <input
        v-if="name"
        type="hidden"
        :name="name"
        :value="modelValue ?? ''"
        :disabled="($attrs.disabled as boolean | undefined) || undefined"
    />
</template>
