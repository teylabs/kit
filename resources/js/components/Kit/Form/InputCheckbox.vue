<script setup lang="ts">
import { computed, useAttrs } from 'vue';
import { Checkbox as BaseCheckbox } from '@/components/ui/checkbox';
import { customProperties } from './inputSelect';
import { useLocked } from './useLocked';
import { useFieldAria } from './fieldAria';
import { controlFocus } from './focusRing';

// A checkbox with its label beside it, in the default slot. `id` is required: the label points at it (`for`), and so does a Field's error.
// Inside a locked LockedForm it is read-only through the context (the LockedForm spec): `aria-readonly`, the checked state and colours kept at full contrast, still in the Tab order, and click, Space and the label leave it unchanged (the click is stopped before the control sees it). A caller's own `disabled` still wins.
// The box is 16px, but its hit area is 24×24 (WCAG 2.2 target size): an invisible 24px `before:` layer is centred on it, reaching into the gap to the label, so the row keeps its
// 16px height and nothing moves. Stack rows at least 24px apart (`gap-2`, or `py-1` each) so the layers don't overlap.
// Focus is the kit's control focus (focusRing): one solid 2px outline outside the box, its border kept, in place of the host Checkbox's half-strength ring.
// Caller attributes (`aria-describedby`, `required`, `data-*` and the rest) land on the checkbox itself; `class` stays on the row, and only the custom properties (`--*`) of a `style`. `invalid` sets `aria-invalid`.
// `description` shows under the label as `<id>-hint` (not `-description`, which is the Field's) and joins the checkbox's `aria-describedby`, after any the caller gives.
defineOptions({ inheritAttrs: false });
const props = defineProps<{
    id: string;
    name?: string;
    value?: string;
    disabled?: boolean;
    invalid?: boolean;
    description?: string;
}>();
const model = defineModel<boolean>();
const attrs = useAttrs();
const lock = useLocked();
const locked = computed(() => lock.locked && !props.disabled);
const controlAttrs = computed(() => {
    const rest: Record<string, unknown> = { ...attrs };
    delete rest.class;
    delete rest.style;
    return rest;
});
const set = (value: unknown) => value !== undefined && value !== false;
// Inside a Field: described only by what it renders, and invalid while it has an error.
const aria = useFieldAria(attrs, () => props.invalid);
const describedBy = computed(() => {
    const ids = [
        ...String(aria.value['aria-describedby'] ?? '').split(/\s+/),
        props.description ? `${props.id}-hint` : '',
    ].filter(Boolean);
    return ids.length ? [...new Set(ids)].join(' ') : undefined;
});
function guard(event: Event) {
    if (!locked.value) return;
    event.preventDefault();
    event.stopPropagation();
}
</script>
<template>
    <div
        :class="['grid gap-1', attrs.class]"
        :style="customProperties(attrs.style)"
        @click.capture="guard"
    >
        <div class="flex items-center gap-2">
            <BaseCheckbox
                v-bind="controlAttrs"
                :id="id"
                v-model="model"
                :name="name"
                :value="value"
                :disabled="disabled"
                :required="set(attrs.required) || undefined"
                :aria-required="
                    set(attrs.required)
                        ? 'true'
                        : (attrs['aria-required'] as
                              'true' | 'false' | undefined)
                "
                :aria-invalid="aria['aria-invalid']"
                :aria-describedby="describedBy"
                :aria-readonly="locked || undefined"
                :data-locked="locked || undefined"
                :class="[
                    controlFocus,
                    'focus-visible:border-input',
                    'relative before:absolute before:top-1/2 before:left-1/2 before:size-6 before:-translate-x-1/2 before:-translate-y-1/2',
                    locked && 'cursor-default',
                ]"
            />
            <label
                :for="id"
                :class="['text-sm leading-none', locked && 'cursor-default']"
                ><slot
            /></label>
        </div>
        <p
            v-if="description"
            :id="`${id}-hint`"
            class="text-muted-foreground pl-6 text-sm"
        >
            {{ description }}
        </p>
    </div>
</template>
