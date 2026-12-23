<script setup lang="ts">
import EmailPreview from '@/components/EmailPreview.vue';

defineProps<{ preview: never }>();
</script>
<template>
    <EmailPreview v-bind="preview" />
</template>
