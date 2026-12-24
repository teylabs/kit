<script setup lang="ts">
// A stand-in for session-ui's error page (Workspace/Error/Page): what replaces the form when a save's error page swaps in.
defineProps<{ title?: string; message?: string }>();
</script>
<template>
    <div data-error-page>
        <h1 class="text-xl font-semibold">{{ title }}</h1>
        <p>{{ message }}</p>
    </div>
</template>
