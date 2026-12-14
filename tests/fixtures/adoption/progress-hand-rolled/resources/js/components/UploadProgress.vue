<script setup lang="ts">
defineProps<{ percent: number }>();
</script>
<template>
    <div role="progressbar" aria-label="Upload progress" aria-valuemin="0" aria-valuemax="100" :aria-valuenow="percent" class="h-2 rounded-full bg-muted">
        <div class="h-full rounded-full bg-primary" :style="{ width: `${percent}%` }" />
    </div>
</template>
