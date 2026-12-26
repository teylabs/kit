<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { computed, onMounted, ref, watch } from 'vue';
import {
    configureNotificationCentreLive,
    inertiaUINotificationCentre,
    type NotificationCentreLive,
} from './inertiaui';

/*
 * The shell's bell (docs/notification-centre.md), mounted once by the Workspace Layout in the top bar, at every width (never in the phone drawer). It is
 * inertiaui/notifications' own NotificationCenter, handed over with bridgeNotificationCentre: the unread count on the bell, a panel with the list, Mark all
 * as read, an empty state, and opening a notification visits its url and marks it read. The package reads and changes the inbox through its own endpoints
 * and owns the keyboard and screen reader behaviour (a named dialog, Escape back to the bell, the count in the bell's name). On a phone the panel is a bottom
 * sheet.
 * It renders nothing unless the server turned the centre on (`kitNotificationCentre`, from kit.notification_centre.enabled) and shares the signed-in person's
 * inbox (`inertiauiInbox`, null for a guest), and the app bridged the component. The bell takes the bar's own control styling (UserMenu's trigger) and a
 * 44px target; the panel's colours are the kit's tokens, mapped in kit.css on `[data-inbox]`.
 * Real-time updates (`kitNotificationCentreLive`, from kit.notification_centre.broadcast or .poll): the package's client listens on the person's private channel
 * through the app's Echo, or refreshes the count every few seconds, so a background job's alert shows without a visit. The notifications page
 * (`kitNotificationCentrePage`) is the panel's "View all notifications" link, the package's own `href`.
 * On a phone (under 40rem) kit.css drops the panel from under the shell's pinned top (`--shell-top`), sized to its content, so it never covers a ShellNotice,
 * and the footer adds a labelled Close (the package's sheet has none; Escape and a tap outside also close it).
 * The package's component mounts after the page's first paint; until then a blank 44px box holds the bell's place, and only where the bell will render
 * (on, with an inbox, and bridged), so nothing in the bar moves when it arrives.
 */
const page = usePage<{
    kitNotificationCentre?: boolean;
    inertiauiInbox?: unknown;
    kitNotificationCentreLive?: NotificationCentreLive;
    kitNotificationCentrePage?: string;
}>();
const NotificationCenter = computed(() =>
    page.props.kitNotificationCentre === true && page.props.inertiauiInbox
        ? inertiaUINotificationCentre()
        : null,
);
watch(
    () =>
        NotificationCenter.value ? page.props.kitNotificationCentreLive : null,
    (live) => configureNotificationCentreLive(live),
    { immediate: true },
);
// Painted already (a later visit that mounts it again): nothing waits past the mount.
const painted = ref(false);
onMounted(() => {
    if (performance.getEntriesByType('paint').length > 0) painted.value = true;
    else requestAnimationFrame(() => setTimeout(() => (painted.value = true)));
});
const classes = {
    bell: 'size-11 rounded-full text-shell-bar-foreground hover:bg-shell-bar-foreground/10 hover:text-shell-bar-foreground aria-expanded:bg-shell-bar-foreground/10 aria-expanded:text-shell-bar-foreground focus-visible:ring-shell-bar-foreground',
    badge: 'top-1 inset-e-1',
    panel: 'shadow-(--kit-elevation-3)',
};
</script>
<template>
    <span
        v-if="NotificationCenter && !painted"
        class="size-11 shrink-0"
        aria-hidden="true"
        data-shell-part-loading="notifications"
    ></span>
    <component
        :is="NotificationCenter"
        v-else-if="NotificationCenter"
        :classes="classes"
        :href="page.props.kitNotificationCentrePage"
        placement="bottom-end"
        data-shell-notifications
    >
        <!-- The package's own footer (View all notifications, while the page is on), and on a phone a labelled Close beside it: the sheet has no other visible way out. -->
        <template #footer="{ href, close }">
            <div
                class="border-iui-inbox-border flex shrink-0 border-t"
                :class="href ? '' : 'sm:hidden'"
                data-shell-notifications-footer
            >
                <Link
                    v-if="href"
                    :href="href"
                    class="text-iui-inbox-accent hover:bg-iui-inbox-control-hover focus-visible:ring-iui-inbox-ring flex min-h-11 flex-1 items-center justify-center px-4 py-2.5 text-center text-sm font-medium focus-visible:ring-2 focus-visible:outline-hidden focus-visible:ring-inset"
                    data-inbox-view-all
                    @click="close"
                >
                    View all notifications
                </Link>
                <button
                    type="button"
                    :class="[
                        'text-iui-inbox-foreground hover:bg-iui-inbox-control-hover focus-visible:ring-iui-inbox-ring flex min-h-11 flex-1 items-center justify-center px-4 py-2.5 text-sm font-medium focus-visible:ring-2 focus-visible:outline-hidden focus-visible:ring-inset sm:hidden',
                        href ? 'border-iui-inbox-border border-s' : '',
                    ]"
                    aria-label="Close notifications"
                    data-shell-notifications-close
                    @click="close"
                >
                    Close
                </button>
            </div>
        </template>
    </component>
</template>
