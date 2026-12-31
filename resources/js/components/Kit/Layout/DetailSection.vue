<script setup lang="ts">
import { provide } from 'vue';
import { forwardAction } from '@/components/Kit/Action/actionRunner';
import type { ActionDescriptor } from '@/components/Kit/Action/actionPlacement';
import SectionHeader from '@/components/Kit/Layout/SectionHeader.vue';
import { provideCard } from '@/components/Kit/Surface/surface';

// One part of a record's detail page (docs/detail-section.md): the heading (and its actions) on the page ground, the body on a card of its own. A
// DescriptionList, List or EmptyState inside draws no second card.
const props = withDefaults(
    defineProps<{
        title: string;
        description?: string | null;
        actions?: ActionDescriptor[];
        level?: 2 | 3;
    }>(),
    { description: null, actions: () => [], level: 2 },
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
        class="flex flex-col gap-3"
        data-detail-section
    >
        <SectionHeader
            :title="title"
            :description="description"
            :actions="actions"
            :level="level"
            v-bind="forward"
        />
        <div
            class="bg-card text-card-foreground flex flex-col gap-4 rounded-xl border p-6 [--avatar-ring:var(--card)]"
            data-detail-body
        >
            <slot />
        </div>
    </section>
</template>
