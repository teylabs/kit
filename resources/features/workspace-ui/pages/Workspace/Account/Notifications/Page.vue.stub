<script setup lang="ts">
import { NotificationPreferences, Page, SettingsSection } from '@kit/ui';

// Notifications (kit.notification_centre.preferences): which notifications reach you, on which channel and how often, and push on this device. The preferences
// load and save through inertiaui/notifications' own endpoints, as you change them.
defineProps<Tey.Kit.Features.SessionUi.ViewModels.NotificationPreferencesViewModel>();
</script>
<template>
    <Page md>
        <SettingsSection
            title="What reaches you"
            :description="`Turn each kind of notification on or off for each channel. Changes save as you make them.${digests ? ` A digest gathers a kind into one message: ${digests}, in your timezone.` : ''}`"
        >
            <NotificationPreferences />
        </SettingsSection>
    </Page>
</template>
