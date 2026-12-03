<script setup lang="ts">
import { reactive } from 'vue';
import List from '@/components/Kit/Layout/List.vue';
import ListRow from '@/components/Kit/Layout/ListRow.vue';
import SettingsSection from '@/components/Kit/Layout/SettingsSection.vue';

// ListRow with a switch (?list-switch, `&dark`; docs/list.md), invented copy: alert rules in a SettingsSection and access keys on the page ground, each row a
// title, a meta line, a switch with its On/Off and a ⋮ menu; one rule's switch disabled, one key without a menu.
const rules = reactive([
    { id: 1, title: 'Booking cancelled', delivery: 'Email to the front desk', on: true },
    { id: 2, title: 'Invoice overdue by more than fourteen days', delivery: 'Chat message to #billing, then email to the account owner', on: false },
    { id: 3, title: 'Room left unlocked', delivery: 'Chat message to #facilities', on: true, locked: true },
]);
const keys = reactive([
    { id: 1, title: 'Reception tablet', meta: 'Made 2 Nov 2026 · last used today', on: true },
    { id: 2, title: 'Night porter', meta: 'Made 14 Oct 2026 · never used', on: false, bare: true },
]);
const menuFor = (key: string) => [
    { label: 'Edit', url: `/@acme/settings/alerts/${key}/edit`, method: 'get', key: 'edit' },
    { label: 'Delete', url: `/@acme/settings/alerts/${key}`, method: 'delete', key: 'delete', destructive: true, confirm: { description: 'It stops at once.', label: 'Delete' } },
];
</script>
<template>
    <main class="bg-background text-foreground mx-auto flex max-w-3xl flex-col gap-6 p-6">
        <h1 class="text-xl font-semibold">List rows with a switch</h1>
        <SettingsSection title="Alert rules" description="Who hears about what." data-case="card">
            <List label="Alert rules">
                <ListRow
                    v-for="rule in rules"
                    :key="rule.id"
                    v-model:on="rule.on"
                    :title="rule.title"
                    :description="rule.delivery"
                    :switch-disabled="rule.locked"
                    :menu="menuFor(`rule-${rule.id}`)"
                    noun="rule"
                    :data-rule="rule.id"
                />
            </List>
        </SettingsSection>
        <section aria-label="Access keys" class="flex flex-col gap-3">
            <h2 class="text-base font-semibold">Access keys (a List on the page ground)</h2>
            <List label="Access keys" data-case="ground">
                <ListRow
                    v-for="key in keys"
                    :key="key.id"
                    v-model:on="key.on"
                    :title="key.title"
                    :description="key.meta"
                    :menu="key.bare ? [] : menuFor(`key-${key.id}`)"
                    noun="key"
                    :data-key="key.id"
                />
            </List>
        </section>
        <section aria-label="Plain rows" class="flex flex-col gap-3">
            <h2 class="text-base font-semibold">Plain rows (unchanged)</h2>
            <List label="Plain rows" data-case="plain">
                <ListRow title="Import 14" description="12 sales" />
                <ListRow title="Import 13" description="9 sales" />
            </List>
        </section>
    </main>
</template>
