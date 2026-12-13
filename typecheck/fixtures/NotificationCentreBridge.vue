<script setup lang="ts">
// docs/notification-centre.md's app.ts, as a host writes it with @inertiaui/notifications-vue 1.1.2 (Fleet #8641): the package's own initNotifications and
// its Echo shape hand over to bridgeNotificationCentre with no cast. v0.146.0 typed EchoLike.private() as returning unknown, so this failed with TS2322.
import { initNotifications, NotificationCenter, NotificationList, NotificationPreferences } from '@inertiaui/notifications-vue';
import type { EchoLike } from '@inertiaui/notifications-vue';
import { bridgeNotificationCentre } from '@kit/ui';

declare const echo: EchoLike;

bridgeNotificationCentre({ NotificationCenter, NotificationList, initNotifications });
bridgeNotificationCentre({ NotificationCenter, NotificationList, NotificationPreferences, initNotifications, echo });
bridgeNotificationCentre({ NotificationCenter, initNotifications, echo: () => echo });
</script>
<template><div /></template>
