<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { Lightbulb } from '@lucide/vue';
import Button from '@/components/Kit/Form/Button.vue';
import SettingFixButton from './SettingFixButton.vue';
import type { SettingFixItem } from './types';

// A setting that would make this work better (Suggestions::for): one quiet muted line, never an alert. The verb for those who may fix it, Dismiss for
// everyone (kept per person, workspace and key on the server). The actions stay on the right, also when they wrap below the text. docs/settings-blockers.md.
// `detail` overrides the row's text where a page says what it means there ("Replies use your templates…").
const props = defineProps<{ suggestion: SettingFixItem; detail?: string }>();
const dismiss = () => {
    if (props.suggestion.dismiss)
        router.delete(props.suggestion.dismiss.url, { preserveScroll: true });
};
</script>
<template>
    <div
        class="text-muted-foreground flex flex-wrap items-center gap-x-3 gap-y-1 text-sm"
        :data-setting-suggestion="suggestion.key"
    >
        <Lightbulb class="size-4 shrink-0" aria-hidden="true" />
        <p class="min-w-0 flex-1 basis-48">{{ detail ?? suggestion.detail }}</p>
        <div class="ml-auto flex shrink-0 items-center gap-2">
            <Button
                v-if="suggestion.dismiss"
                variant="ghost"
                size="sm"
                data-setting-dismiss
                @click="dismiss"
                >Dismiss</Button
            >
            <SettingFixButton
                v-if="suggestion.fix"
                :action="suggestion.fix"
                variant="secondary"
            />
        </div>
    </div>
</template>
