<script setup lang="ts">
import { inertiaUINotificationList } from './inertiaui';

/*
 * The notification centre's full list (docs/notification-centre.md#the-notifications-page), for the shell's notifications page: inertiaui/notifications' own
 * NotificationList, handed over with bridgeNotificationCentre({ NotificationList }), over the page's `notifications` scroll prop (Inbox::page(), the signed-in
 * person's own in the workspace they are in). It has the panel's tabs (All, Unread, and Snoozed and Archived as the package's `inbox.actions` allow), Mark all
 * as read and the More actions menu, selection, and loads the next page as the person scrolls; a notification that arrives in real time shows at the top. Its
 * colours are the kit's tokens, mapped in kit.css on `[data-inbox]`: the package marks only the bell's root so, and the list's root (`data-inbox-list`) gets it
 * here. Unbridged it renders nothing and warns once.
 */
const NotificationList = inertiaUINotificationList();
</script>
<template>
    <component
        :is="NotificationList"
        v-if="NotificationList"
        data="notifications"
        data-inbox
        data-notification-centre-list
    />
</template>
