<script setup lang="ts">
import { Check, ImageOff } from '@lucide/vue';
import { computed, ref, useAttrs } from 'vue';
import { useFieldAria } from './fieldAria';
import { controlFocus } from './focusRing';

/** An image already uploaded, to choose: `label` is its alternative text and the radio's name ("Use image 3 as the cover", or what it shows). */
export type ImageChoiceImage = {
    value: string | number;
    url: string;
    label: string;
};

/*
 * Picks one image the page already has (docs/image-choice.md): a wrap of square thumbnails, 56px (`size="small"`) or 64px (`medium`, the default), such as a
 * slide's cover from the presentation's uploads. One `role="radiogroup"` of `role="radio"` buttons named by its Field's label (`<id>-label`) or `label`, and
 * described by the Field's description and error. One tab stop (a roving tabindex on the chosen tile, else the first); the arrow keys move and choose,
 * wrapping, and Home and End go to the first and last, as the APG radio group does. `v-model` is the chosen image's `value`, or null. `none-label` adds a
 * first tile that chooses null ("No cover"). The chosen tile has a 2px primary border and a check mark, so the state isn't colour alone; focus is the
 * kit's outline (controlFocus), 2px outside it. Thumbnails load lazily, sized before they load. With `name`, a hidden input posts the value ('' for none).
 */
defineOptions({ inheritAttrs: false });
const props = withDefaults(
    defineProps<{
        id: string;
        images: ImageChoiceImage[];
        label?: string;
        size?: 'small' | 'medium';
        noneLabel?: string;
        name?: string;
    }>(),
    {
        label: undefined,
        size: 'medium',
        noneLabel: undefined,
        name: undefined,
    },
);
const model = defineModel<string | number | null>({ default: null });
const attrs = useAttrs();
const aria = useFieldAria(attrs);
// Whole class strings, never built from the prop (Tailwind finds classes by scanning the source).
const sizes = { small: 'size-14', medium: 'size-16' } as const;
const pixels = computed(() => (props.size === 'small' ? 56 : 64));
const tiles = computed<
    { value: string | number | null; url?: string; label: string }[]
>(() => [
    ...(props.noneLabel === undefined
        ? []
        : [{ value: null, label: props.noneLabel }]),
    ...props.images,
]);
const isChosen = (value: string | number | null): boolean =>
    value === (model.value ?? null);
const stop = computed(() =>
    Math.max(
        0,
        tiles.value.findIndex((tile) => isChosen(tile.value)),
    ),
);
const buttons = ref<HTMLElement[]>([]);

function choose(index: number): void {
    const tile = tiles.value[index];
    if (!tile) return;
    model.value = tile.value;
    buttons.value[index]?.focus();
}
function key(event: KeyboardEvent, index: number): void {
    const count = tiles.value.length;
    const next = {
        ArrowRight: (index + 1) % count,
        ArrowDown: (index + 1) % count,
        ArrowLeft: (index - 1 + count) % count,
        ArrowUp: (index - 1 + count) % count,
        Home: 0,
        End: count - 1,
    }[event.key];
    if (next === undefined) return;
    event.preventDefault();
    choose(next);
}
</script>
<template>
    <div
        :id="id"
        role="radiogroup"
        :aria-label="label"
        :aria-labelledby="label ? undefined : `${id}-label`"
        v-bind="attrs"
        :aria-describedby="aria['aria-describedby']"
        :aria-invalid="aria['aria-invalid']"
        class="flex flex-wrap gap-2"
        data-image-choice
    >
        <input v-if="name" type="hidden" :name="name" :value="model ?? ''" />
        <button
            v-for="(tile, index) in tiles"
            :key="tile.value ?? ''"
            :ref="
                (el: unknown) => {
                    if (el) buttons[index] = el as HTMLElement;
                }
            "
            type="button"
            role="radio"
            :aria-checked="isChosen(tile.value) ? 'true' : 'false'"
            :tabindex="index === stop ? 0 : -1"
            :class="[
                sizes[size],
                'bg-muted relative shrink-0 overflow-hidden rounded-md',
                controlFocus,
                // A border, not a ring: controlFocus drops rings while focused, and its outline sits 2px out, so focus and the choice stay apart.
                isChosen(tile.value)
                    ? 'border-primary border-2'
                    : 'border-border hover:border-muted-foreground border',
            ]"
            :data-value="tile.value ?? ''"
            data-image-choice-tile
            @click="choose(index)"
            @keydown="key($event, index)"
        >
            <img
                v-if="tile.url"
                :src="tile.url"
                :alt="tile.label"
                :width="pixels"
                :height="pixels"
                loading="lazy"
                decoding="async"
                class="size-full object-cover"
            />
            <span
                v-else
                class="text-muted-foreground flex size-full items-center justify-center"
                data-image-choice-none
                ><ImageOff class="size-5" aria-hidden="true" /><span
                    class="sr-only"
                    >{{ tile.label }}</span
                ></span
            >
            <span
                v-if="isChosen(tile.value)"
                class="bg-primary text-primary-foreground ring-background absolute top-1 right-1 flex size-5 items-center justify-center rounded-full ring-2"
                aria-hidden="true"
                data-image-choice-check
                ><Check class="size-3.5" :stroke-width="3"
            /></span>
        </button>
    </div>
</template>
