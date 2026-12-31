<script setup lang="ts">
import { provide } from 'vue';
import { forwardAction } from '@/components/Kit/Action/actionRunner';
import type { ActionDescriptor } from '@/components/Kit/Action/actionPlacement';
import ActionBar from '@/components/Kit/Action/ActionBar.vue';
import SectionHeader from '@/components/Kit/Layout/SectionHeader.vue';
import { provideCard } from '@/components/Kit/Surface/surface';
import type { CardVariant } from '@/components/Kit/Card/cardTone';

// One block of a settings page (docs/settings-section.md): a title and description, the body in the default slot, and footer `actions` (or a `#footer` slot).
// It draws its own card on any ground, like the form Section, so a List or EmptyState inside draws none. Its rules and title follow the card variant tokens
// (docs/cards.md, Variants) as a Card's parts do; `variant` picks one for this section over the theme's.
const props = withDefaults(
    defineProps<{
        title: string;
        description?: string | null;
        actions?: ActionDescriptor[];
        level?: 2 | 3;
        variant?: CardVariant | null;
    }>(),
    { description: null, actions: () => [], level: 2, variant: null },
);
const emit = defineEmits<{ action: [action: ActionDescriptor] }>();
// Forwarded only when the host listens; otherwise the ActionBar runs the action itself (forwardAction).
const forward = forwardAction(emit);
provideCard();
// Its title is the heading an EmptyState inside sits under (`kit.heading-level`).
provide('kit.heading-level', () => props.level);
</script>
<template>
    <section
        :aria-label="title"
        class="bg-card text-card-foreground divide-border rounded-xl border shadow-(--kit-card-shadow) [--avatar-ring:var(--card)] [&>:not(:last-child)]:border-b-[length:var(--kit-card-rule,1px)]"
        :data-card-variant="variant ?? undefined"
        data-settings-section
    >
        <div
            class="px-6 py-4 [&_:is(h2,h3)]:text-[length:var(--kit-card-title,1rem)]"
        >
            <SectionHeader
                :title="title"
                :description="description"
                :level="level"
            />
        </div>
        <div
            v-if="$slots.default"
            class="flex flex-col gap-4 p-6"
            data-settings-body
        >
            <slot />
        </div>
        <div
            v-if="$slots.footer || actions.length"
            class="flex justify-end gap-2 px-6 py-3"
            data-settings-footer
        >
            <slot name="footer"
                ><ActionBar :actions="actions" v-bind="forward"
            /></slot>
        </div>
    </section>
</template>
