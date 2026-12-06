<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { ActionGroup, Alert, Button, SettingFixButton, Surface } from '@kit/ui';
import { computed } from 'vue';
import type { WidgetFrame } from './types';

// The dashboard's setup banner (SetupWidget): one slim line the dashboard page draws above the grid. Progress reads "N of M set up · next: …" beside a
// progress ring; an alert names the workspace setup row that started failing after a dismiss, with its fix's verb when the viewer may use it. Both actions sit together on the right, Dismiss first and the
// main action last: never a lone text link on the far edge.
export type SetupBanner = {
    mode: 'progress' | 'alert';
    done: number;
    total: number;
    next: string | null;
    continue_url: string;
    alert: { label: string; detail: string | null; url: string; fix: { label: string; url: string; method: string; intent?: string | null } | null } | null;
    dismiss_url: string;
};
const props = defineProps<{ widget: WidgetFrame & { banner: SetupBanner } }>();
const banner = computed(() => props.widget.banner);
const ring = computed(() => (banner.value.total > 0 ? Math.round((banner.value.done / banner.value.total) * 100) : 0));
const dismiss = () => router.delete(banner.value.dismiss_url, { preserveScroll: true });
</script>
<template>
    <Alert v-if="banner.mode === 'alert' && banner.alert" variant="warning" :title="banner.alert.label" actions-placement="inline" data-setup-banner="alert">
        {{ banner.alert.detail }}
        <template #actions>
            <ActionGroup>
                <Button variant="ghost" size="sm" data-setup-banner-dismiss @click="dismiss">Dismiss</Button>
                <SettingFixButton v-if="banner.alert.fix" :action="banner.alert.fix" data-setup-banner-continue />
                <Button v-else size="sm" :href="banner.alert.url" data-setup-banner-continue>Fix it</Button>
            </ActionGroup>
        </template>
    </Alert>
    <Surface v-else padding="sm" class="flex flex-wrap items-center gap-x-3 gap-y-2" data-setup-banner="progress">
        <span class="grid size-6 shrink-0 place-items-center rounded-full bg-[conic-gradient(var(--primary)_0_var(--ring),var(--muted)_var(--ring)_100%)]" :style="{ '--ring': `${ring}%` }" aria-hidden="true">
            <span class="size-4 rounded-full bg-card" />
        </span>
        <p class="min-w-0 flex-1 basis-56 text-sm">
            <span class="font-semibold" data-setup-banner-count>{{ banner.done }} of {{ banner.total }} set up</span>
            <span v-if="banner.next" class="text-muted-foreground"> · next: {{ banner.next }}</span>
        </p>
        <ActionGroup class="ml-auto shrink-0 gap-2">
            <Button variant="ghost" size="sm" data-setup-banner-dismiss @click="dismiss">Dismiss</Button>
            <Button size="sm" :href="banner.continue_url" data-setup-banner-continue>Continue setup</Button>
        </ActionGroup>
    </Surface>
</template>
