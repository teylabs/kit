<script setup>
defineProps({ notifications: Object });
</script>
<template>
  <main>
    <h1>Notifications</h1>
    <ul>
      <li v-for="notification in notifications.data" :key="notification.id">{{ notification.data.title }}</li>
    </ul>
  </main>
</template>
