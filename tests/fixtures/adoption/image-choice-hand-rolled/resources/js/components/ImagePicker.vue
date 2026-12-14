<script setup lang="ts">
// A slide editor's own picker of an image already uploaded, trimmed from the hand-rolled shape it replaces: a wrap of square buttons, the chosen one pressed.
defineProps<{ images: { id: string; url: string }[]; chosen: string | null; purpose: string }>();
const emit = defineEmits<{ choose: [id: string] }>();
</script>
<template>
    <div class="flex flex-wrap gap-2">
        <button v-for="(image, index) in images" :key="image.id" type="button" :aria-label="`Use image ${index + 1} as the ${purpose}`" :aria-pressed="chosen === image.id" class="size-16 overflow-hidden rounded border aria-pressed:ring-2" @click="emit('choose', image.id)">
            <img :src="image.url" alt="" class="size-full object-cover" />
        </button>
    </div>
</template>
