<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { computed, useId, useSlots } from 'vue';
import { forwardAction } from '@/components/Kit/Action/actionRunner';
import { useInCard } from '@/components/Kit/Surface/surface';
import ActionBar from '@/components/Kit/Action/ActionBar.vue';
import InputSwitch from '@/components/Kit/Form/InputSwitch.vue';
import RowActions from '@/components/Kit/Table/RowActions.vue';
import type { ActionDescriptor } from '@/components/Kit/Action/actionPlacement';

// One row of a List: a title with an optional description (or the default slot), a `meta` slot beside it (a Badge, a date) and descriptor `actions` at the end.
// `url` links the title to its record (an Inertia Link in the ink tone, underlined on hover), as WidgetRow's does.
// A setting row takes a switch: `on` (v-model:on) draws an InputSwitch with its visible On/Off, named by the row's title (aria-labelledby), and `switchDisabled`
// leaves it unchangeable, and `switchReadonly` draws the state in words instead (InputSwitch's `readonly`: an On or Off Badge, no control) for a viewer who may not
// switch it. A `control` slot takes any other control in the same place, between the text and the actions. `menu` is a row's server actions as
// RowActions (a ⋮ menu, its trigger "Actions for <title>", `noun` naming the record in a confirmation), drawn last.
// `as` is the row's element: an <li> in a List; `div` where the host already draws the <li>, as SortableList does for each row. A `div` row has no side
// padding of its own (the host's row already sits beside its grip and buttons), only the vertical.
// `intercept` names menu actions the page performs itself (an inline form, a move, its own Dialog), as RowActions' does: choosing one emits `act` with the
// action and makes no visit. A `leading` slot sits before the text (a SortableList grip, an icon), on the text's first line when the row wraps.
const props = withDefaults(
    defineProps<{
        title?: string;
        url?: string | null;
        description?: string | null;
        actions?: ActionDescriptor[];
        on?: boolean | null;
        switchDisabled?: boolean;
        switchReadonly?: boolean;
        menu?: ActionDescriptor[];
        noun?: string | null;
        as?: 'li' | 'div';
        intercept?: string[];
    }>(),
    {
        title: undefined,
        url: null,
        description: null,
        actions: () => [],
        on: null,
        switchDisabled: false,
        switchReadonly: false,
        menu: () => [],
        noun: null,
        as: 'li',
        intercept: () => [],
    },
);
const emit = defineEmits<{
    action: [action: ActionDescriptor];
    'update:on': [on: boolean];
    act: [action: ActionDescriptor];
}>();
// Forwarded only when the host listens; otherwise the ActionBar runs the action itself (forwardAction).
const forward = forwardAction(emit);
// Inside a card the row is flush with the card's padding; on the ground the List's own card gives it a side inset.
const inCard = useInCard();
const id = useId();
const titleId = `${id}-title`;
const hasSwitch = computed(() => props.on !== null);
// The text takes what the row's control and actions leave (flex 1 1 0), so they stay on its line at any width. Everything sits at the top: a tall row keeps
// them by its title, not halfway down. Beside a control the text (and the meta, from sm) is at least as tall as a small button (h-8) and centred in it, so a
// one-line row looks as it did centred. Below sm the meta goes onto a line of its own under the text, at the end.
const slots = useSlots();
const controlled = computed(
    () =>
        hasSwitch.value ||
        props.menu.length > 0 ||
        props.actions.length > 0 ||
        !!slots.control,
);
</script>
<template>
    <component
        :is="as"
        :class="[
            'flex flex-wrap items-start justify-between gap-3 py-3',
            as === 'div'
                ? 'px-0'
                : inCard
                  ? 'px-0 first:pt-0 last:pb-0'
                  : 'px-4',
        ]"
        data-list-row
    >
        <div
            v-if="$slots.leading"
            class="flex shrink-0 items-center self-start"
            data-list-row-leading
        >
            <slot name="leading" />
        </div>
        <div
            :class="[
                'flex min-w-0 flex-[1_1_0] flex-col gap-0.5',
                controlled && 'min-h-8 justify-center',
            ]"
        >
            <slot>
                <Link
                    v-if="url"
                    :id="titleId"
                    :href="url"
                    class="text-foreground focus-visible:outline-ring self-start rounded-sm text-sm font-medium underline-offset-2 hover:underline focus-visible:outline-2 focus-visible:outline-offset-2"
                    data-list-row-title
                    >{{ title }}</Link
                >
                <span
                    v-else
                    :id="titleId"
                    class="text-foreground text-sm font-medium"
                    data-list-row-title
                    >{{ title }}</span
                >
                <span
                    v-if="description"
                    class="text-muted-foreground text-sm"
                    >{{ description }}</span
                >
            </slot>
        </div>
        <div
            v-if="$slots.meta"
            :class="[
                'flex items-center gap-2 text-sm max-sm:order-last max-sm:basis-full max-sm:justify-end',
                controlled && 'sm:min-h-8',
            ]"
        >
            <slot name="meta" />
        </div>
        <!-- The switch and the menu stay together at the end, level with the text's first line. -->
        <div
            v-if="hasSwitch || $slots.control || menu.length"
            class="flex shrink-0 items-center gap-3"
            data-list-row-control
        >
            <slot name="control">
                <InputSwitch
                    v-if="hasSwitch"
                    :id="`${id}-switch`"
                    :model-value="Boolean(on)"
                    :disabled="switchDisabled"
                    :readonly="switchReadonly"
                    :aria-labelledby="title ? titleId : undefined"
                    @update:model-value="
                        (value: boolean) => emit('update:on', value)
                    "
                    ><template v-if="!switchReadonly" #default
                        ><span class="text-muted-foreground text-sm">{{
                            on ? 'On' : 'Off'
                        }}</span></template
                    ></InputSwitch
                >
            </slot>
            <RowActions
                v-if="menu.length"
                :actions="menu as never"
                :label="`Actions for ${title}`"
                :record="title"
                :noun="noun"
                :intercept="intercept"
                variant="menu"
                trigger="vertical"
                @act="(action) => emit('act', action as ActionDescriptor)"
            />
        </div>
        <!-- At most half the row on a phone: past that the bar keeps its main action and puts the rest behind its ⌄ (it fits its own width). -->
        <ActionBar
            v-if="actions.length"
            class="min-w-0 max-sm:max-w-1/2"
            :actions="actions"
            v-bind="forward"
        />
    </component>
</template>
