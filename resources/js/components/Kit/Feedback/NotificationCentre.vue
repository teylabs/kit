<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import { inertiaUINotificationCentre } from './inertiaui';

/*
 * The shell's bell (docs/notification-centre.md), mounted once by the Workspace Layout in the top bar, at every width (never in the phone drawer). It is
 * inertiaui/notifications' own NotificationCenter, handed over with bridgeNotificationCentre: the unread count on the bell, a panel with the list, Mark all
 * as read, an empty state, and opening a notification visits its url and marks it read. The package reads and changes the inbox through its own endpoints
 * and owns the keyboard and screen reader behaviour (a named dialog, Escape back to the bell, the count in the bell's name). On a phone the panel is a bottom
 * sheet.
 * It renders nothing unless the server turned the centre on (`kitNotificationCentre`, from kit.notification_centre.enabled) and shares the signed-in person's
 * inbox (`inertiauiInbox`, null for a guest), and the app bridged the component. The bell takes the bar's own control styling (UserMenu's trigger) and a
 * 44px target; the panel's colours are the kit's tokens, mapped in kit.css on `[data-inbox]`.
 */
const page = usePage<{
    kitNotificationCentre?: boolean;
    inertiauiInbox?: unknown;
}>();
const NotificationCenter = computed(() =>
    page.props.kitNotificationCentre === true && page.props.inertiauiInbox
        ? inertiaUINotificationCentre()
        : null,
);
const classes = {
    bell: 'size-11 rounded-full text-shell-bar-foreground hover:bg-shell-bar-foreground/10 hover:text-shell-bar-foreground aria-expanded:bg-shell-bar-foreground/10 aria-expanded:text-shell-bar-foreground focus-visible:ring-shell-bar-foreground/40',
    badge: 'top-1 inset-e-1',
    panel: 'shadow-(--kit-elevation-3)',
};
</script>
<template>
    <component
        :is="NotificationCenter"
        v-if="NotificationCenter"
        :classes="classes"
        placement="bottom-end"
        data-shell-notifications
    />
</template>
