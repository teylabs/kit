<script setup lang="ts">
import { CARD_GUTTER, SECTION_GUTTER, type CardGutter } from './cardTone';

// A card's content, in the card's gutters (`gutter="section"`: the section components' px-6, as ActionCard's).
withDefaults(defineProps<{ gutter?: CardGutter }>(), { gutter: 'card' });
</script>
<template>
    <div
        :class="[gutter === 'section' ? SECTION_GUTTER : CARD_GUTTER, 'py-4']"
        data-card-body
    >
        <slot />
    </div>
</template>
