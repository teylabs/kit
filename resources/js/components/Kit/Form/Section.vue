<script setup lang="ts">
import SectionHeader from '@/components/Kit/Layout/SectionHeader.vue';
import { provideCard } from '@/components/Kit/Surface/surface';

// A card for a group of fields: an optional title and description above (a SectionHeader), the content in the default slot. With no content it is the
// header alone: no divider and no empty strip under it.
defineProps<{ title?: string; description?: string }>();
// A card on any ground: nothing inside draws a ground card.
provideCard();
</script>
<template>
    <section
        class="bg-card text-card-foreground rounded-xl border shadow-(--kit-card-shadow) [--avatar-ring:var(--card)]"
    >
        <div v-if="title" :class="['px-6 py-4', $slots.default && 'border-b']">
            <SectionHeader :title="title" :description="description" />
        </div>
        <div v-if="$slots.default" class="grid gap-6 p-6"><slot /></div>
    </section>
</template>
