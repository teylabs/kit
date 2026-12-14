<script setup lang="ts">
import { ProgressBar } from '@/components/Kit';
defineProps<{ loaded: number | null; total: number }>();
</script>
<template><ProgressBar label="Uploading photos" :value="loaded" :max="total" /></template>
