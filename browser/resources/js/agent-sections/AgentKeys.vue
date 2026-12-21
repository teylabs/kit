<script setup lang="ts">
import List from '@/components/Kit/Layout/List.vue';
import ListRow from '@/components/Kit/Layout/ListRow.vue';
import SettingsSection from '@/components/Kit/Layout/SettingsSection.vue';

// An app's own section on the Agent Integration page (auth.html?auth=Workspace/Settings/Connections&sections), invented copy: its API keys, from `props`.
defineProps<{ keys: { id: number; name: string; used: string }[] }>();
</script>
<template>
    <SettingsSection title="Keys" description="Keys your own scripts use to reach this workspace.">
        <List label="Keys">
            <ListRow v-for="key in keys" :key="key.id" :title="key.name" :description="key.used" />
        </List>
    </SettingsSection>
</template>
