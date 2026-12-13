<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import Alert from './Alert.vue';
import { inertiaUINotificationPreferences } from './inertiaui';

/*
 * The account's Notifications page body (docs/notification-centre.md#preferences-and-digests): inertiaui/notifications' own NotificationPreferences, handed
 * over with bridgeNotificationCentre({ NotificationCenter, NotificationPreferences }). The package loads and saves the signed-in person's preferences through
 * its endpoints: a switch per category and channel (the app's categories, from the package's `preferences.categories`), a switch per channel for every
 * category, each digest category's frequency, and, while the server shares push settings (`kit.notification_centre.push` with valid VAPID keys), the
 * device control: turn push on or off for this browser, the browser's blocked, insecure or home-screen states, and the person's other devices to remove.
 * Its colours are the kit's tokens: the wrapper carries `data-inbox`, where kit.css maps the package's inbox tokens. Each switch's hit area grows to 44px tall.
 * In a box under 32rem (a phone) the table stacks: each category on its own line, then its switches and frequency side by side and wrapping, each under
 * its column's name, which is copied from the table's header onto its cells (`data-kit-label`), so nothing hides off the edge.
 * It renders only with the centre on and a signed-in inbox; unbridged, it says preferences are unavailable instead of an empty card.
 */
const page = usePage<{
    kitNotificationCentre?: boolean;
    inertiauiInbox?: unknown;
}>();
const on = computed(
    () =>
        page.props.kitNotificationCentre === true &&
        Boolean(page.props.inertiauiInbox),
);
const Preferences = computed(() =>
    on.value ? inertiaUINotificationPreferences() : null,
);
const stacked = [
    '@max-lg:block @max-lg:[&_tbody]:block @max-lg:[&_thead]:sr-only',
    '@max-lg:[&_tr]:flex @max-lg:[&_tr]:flex-wrap @max-lg:[&_tr]:items-end @max-lg:[&_tr]:gap-x-4 @max-lg:[&_tr]:gap-y-2 @max-lg:[&_tr]:py-3',
    '@max-lg:[&_th]:block @max-lg:[&_th]:basis-full @max-lg:[&_th]:p-0',
    '@max-lg:[&_td]:hidden @max-lg:[&_td:has(button,select)]:flex @max-lg:[&_td]:flex-col @max-lg:[&_td]:items-start @max-lg:[&_td]:gap-1 @max-lg:[&_td]:p-0',
    '@max-lg:[&_td]:before:text-xs @max-lg:[&_td]:before:text-muted-foreground @max-lg:[&_td]:before:content-[attr(data-kit-label)]',
].join(' ');
const classes = {
    switch: "after:absolute after:-inset-x-1 after:-inset-y-3 after:content-['']",
    table: stacked,
};

// Each cell's column name, for the stacked layout: the header cell at the same index. Rewritten only when it differs, as the package re-renders rows.
const root = ref<HTMLElement | null>(null);
const label = (): void => {
    for (const table of root.value?.querySelectorAll('table') ?? []) {
        const names = [...table.querySelectorAll('thead th')].map(
            (th) => th.textContent?.trim() ?? '',
        );
        for (const row of table.querySelectorAll('tbody tr')) {
            [...row.children].forEach((cell, index) => {
                if (
                    cell.tagName === 'TD' &&
                    cell.getAttribute('data-kit-label') !== names[index]
                )
                    cell.setAttribute('data-kit-label', names[index] ?? '');
            });
        }
    }
};
let observer: MutationObserver | null = null;
watch(root, (element) => {
    observer?.disconnect();
    if (!element) return;
    label();
    observer = new MutationObserver(label);
    observer.observe(element, {
        childList: true,
        subtree: true,
        characterData: true,
    });
});
onBeforeUnmount(() => observer?.disconnect());
</script>
<template>
    <div
        v-if="Preferences"
        ref="root"
        class="@container"
        data-inbox
        data-kit-notification-preferences
    >
        <component :is="Preferences" :classes="classes" />
    </div>
    <Alert
        v-else-if="on"
        variant="info"
        data-kit-notification-preferences-unavailable
        >Notification preferences aren't available in this app yet.</Alert
    >
</template>
