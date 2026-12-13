<script setup>
defineProps({ count: Number });
</script>
<template>
  <button type="button" aria-label="Notifications">Bell <span v-if="count">{{ count }}</span></button>
</template>
