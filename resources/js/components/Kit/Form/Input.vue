<script setup lang="ts">
import { computed, onMounted, ref, useAttrs, type PropType } from 'vue';
import { Input as BaseInput } from '@/components/ui/input';
import { useFieldAria } from './fieldAria';
import {
    autofillAttrs,
    isCredential,
    type Credential,
} from './passwordManagers';
import { useLocked } from './useLocked';

// The text input; `invalid` marks it for the error state, `autofocus` focuses it when the page arrives (an Inertia visit does not trigger the browser's own autofocus; a read-only input is never focused), and the other attributes pass through. A read-only input (the native `readonly`, so it stays focusable, selectable and
// announced) looks different from an editable one: a muted surface, the default cursor and no focus emphasis. Disabled keeps its own dimmed look.
// Inside a locked LockedForm it is read-only through the context (the LockedForm spec): native `readonly`, the `muted` fill, the `border` token, the value at full contrast, the focus ring kept and the default arrow pointer. A caller's own `disabled` still wins.
// Focus is the kit's field focus: one solid 2px ring in `--ring` outside the resting edge, red on an invalid field. The host's base Input (shadcn-vue's) also turns the
// border to the ring and draws a 3px ring at half strength; the classes here replace both.
// `v-model` may hold null (a stored null): the input shows empty and the model stays null until the person types. It emits only what the input holds, never null.
// The app's own base input (shadcn-vue's, `modelValue?: string | number`) never sees null: it is handed '' instead, and an unbound model stays undefined.
// It does not invite password managers (docs/password-managers.md): autocomplete="off", or the caller's own token (name, tel, street-address), never a login
// or card token, plus data-1p-ignore, data-lpignore and data-bwignore. `credential` (username, current-password, new-password, one-time-code) is the only
// way in, for the sign-in, register, reset, confirm-password and two-factor fields: the credential's token and none of the opt-outs.
defineOptions({ inheritAttrs: false });
// Declared at runtime so `credential` has a validator (an unknown one warns in development and opts nothing in).
const props = defineProps({
    invalid: Boolean,
    autofocus: Boolean,
    modelValue: {
        type: [String, Number, null] as PropType<string | number | null>,
        default: undefined,
    },
    credential: {
        type: String as PropType<Credential>,
        default: undefined,
        validator: isCredential,
    },
});
const emit = defineEmits<{ 'update:modelValue': [value: string | number] }>();
const attrs = useAttrs();
const lock = useLocked();
// Inside a Field: described only by what it renders, and invalid while it has an error.
const aria = useFieldAria(attrs, () => props.invalid);
const set = (value: unknown) => value !== undefined && value !== false;
const locked = computed(() => lock.locked && !set(attrs.disabled));
const autofill = computed(() =>
    autofillAttrs(props.credential, attrs.autocomplete),
);
const field = ref<{ $el?: HTMLElement } | HTMLElement | null>(null);
onMounted(() => {
    if (!props.autofocus || set(attrs.readonly) || locked.value) return;
    const el =
        field.value && '$el' in field.value ? field.value.$el : field.value;
    (el as HTMLElement | null | undefined)?.focus();
});
</script>
<template>
    <BaseInput
        ref="field"
        v-bind="{ ...$attrs, ...autofill }"
        :model-value="modelValue === null ? '' : modelValue"
        @update:model-value="emit('update:modelValue', $event)"
        :readonly="locked || (attrs.readonly as boolean | undefined)"
        :aria-describedby="aria['aria-describedby']"
        :aria-invalid="aria['aria-invalid']"
        :data-locked="locked || undefined"
        :class="[
            'focus-visible:ring-ring aria-invalid:ring-destructive dark:aria-invalid:ring-destructive focus-visible:ring-2',
            locked
                ? 'border-border bg-muted text-foreground dark:bg-muted focus-visible:border-border cursor-default shadow-none'
                : 'read-only:not-disabled:bg-muted read-only:not-disabled:text-muted-foreground read-only:not-disabled:focus-visible:border-input border-[color:var(--kit-field-edge,var(--input))] bg-[var(--kit-field,var(--card))] shadow-(--kit-elevation-1) read-only:not-disabled:cursor-default read-only:not-disabled:border-dashed read-only:not-disabled:shadow-none focus-visible:border-[color:var(--kit-field-edge,var(--input))] read-only:not-disabled:focus-visible:ring-0 dark:bg-[var(--kit-field,var(--card))]',
        ]"
    />
</template>
