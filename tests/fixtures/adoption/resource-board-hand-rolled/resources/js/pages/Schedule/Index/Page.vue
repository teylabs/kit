<script setup lang="ts">
import ResourceBoard from '@/components/Calendar/ResourceBoard.vue';
defineProps<{ resources: { id: string; title: string }[]; days: { date: string; label: string }[] }>();
</script>
<template><ResourceBoard :resources="resources" :days="days" /></template>
