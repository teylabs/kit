<script setup lang="ts">
import Alert from '@/components/Kit/Feedback/Alert.vue';
import Button from '@/components/Kit/Form/Button.vue';
import SettingFixButton from './SettingFixButton.vue';
import type { SettingFixItem } from './types';

// A setting that stops work here (Blockers::for): a warning Alert with the detail, the fix's verb (its modal) and "Open settings", or, for someone who may
// not fix it, the line naming who can. Never dismissible: it goes when the setting is fixed. docs/settings-blockers.md.
// `detail` overrides the row's text where a page says what it means there.
defineProps<{ blocker: SettingFixItem; detail?: string }>();
</script>
<template>
    <Alert
        variant="warning"
        actions-placement="inline"
        :data-setting-blocker="blocker.key"
    >
        {{ detail ?? blocker.detail }}
        <p
            v-if="blocker.who"
            class="text-muted-foreground mt-1"
            data-setting-who
        >
            {{ blocker.who }}
        </p>
        <template v-if="blocker.fix || blocker.link" #actions>
            <Button
                v-if="blocker.link"
                variant="link"
                :href="blocker.link.url"
                data-setting-link
                >{{ blocker.link.label }}</Button
            >
            <SettingFixButton v-if="blocker.fix" :action="blocker.fix" />
        </template>
    </Alert>
</template>
