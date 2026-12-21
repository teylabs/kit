<script setup lang="ts">
import SettingsSection from '@/components/Kit/Layout/SettingsSection.vue';

// An app's own section on the Agent Integration page (auth.html?auth=Workspace/Settings/Connections&sections), invented copy: photo reading, from `props`.
defineProps<{ plan: string }>();
</script>
<template>
    <SettingsSection title="Photo reading" description="Read receipts and labels from photos you upload.">
        <p class="text-muted-foreground text-sm" data-photo-plan>Included on the {{ plan }} plan.</p>
    </SettingsSection>
</template>
