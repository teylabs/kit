<script setup>
const enable = () => Notification.requestPermission();
</script>
<template>
  <button type="button" @click="enable">Turn on push notifications</button>
</template>
