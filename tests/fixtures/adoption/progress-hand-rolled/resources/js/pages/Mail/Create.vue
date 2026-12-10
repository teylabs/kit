<script setup lang="ts">
import UploadProgress from '@/components/UploadProgress.vue';
defineProps<{ percent: number }>();
</script>
<template><UploadProgress :percent="percent" /></template>
