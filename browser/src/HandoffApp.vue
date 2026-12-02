<script setup lang="ts">
import { provide, ref } from 'vue';
import ListRow from '@/components/Kit/Layout/ListRow.vue';
import DetailSection from '@/components/Kit/Layout/DetailSection.vue';
import PageSection from '@/components/Kit/Layout/PageSection.vue';
import SectionHeader from '@/components/Kit/Layout/SectionHeader.vue';
import SettingsSection from '@/components/Kit/Layout/SettingsSection.vue';
import EmptyState from '@/components/Kit/Feedback/EmptyState.vue';

provide('kit.shell', true);
// Action hand-off (?handoff): each wrapper of ActionBar, drawn once without an `action` listener (its button must run the action: an Inertia visit) and once with
// one (the page gets the action and nothing visits). Before forwardAction, a wrapper always listened, so an unlistened button did nothing (ops#677's Stop).
const act = (key: string) => [{ key, label: 'Stop', url: `/followups/${key}/stop`, method: 'post' }];
const handled = ref<string[]>([]);
const take = (action: { key?: string }) => handled.value.push(action.key ?? '');
</script>
<template>
    <main class="flex flex-col gap-6 p-6">
        <ul data-test-list-row-run><ListRow title="Follow-up" :actions="act('list-row-run')" /></ul>
        <ul data-test-list-row-host><ListRow title="Follow-up" :actions="act('list-row-host')" @action="take" /></ul>
        <DetailSection title="Follow-ups" :actions="act('detail-run')" data-test-detail-run><p>Body</p></DetailSection>
        <DetailSection title="Follow-ups" :actions="act('detail-host')" data-test-detail-host @action="take"><p>Body</p></DetailSection>
        <PageSection title="Follow-ups" :actions="act('page-section-run')"><p>Body</p></PageSection>
        <PageSection title="Follow-ups" :actions="act('page-section-host')" @action="take"><p>Body</p></PageSection>
        <SectionHeader title="Follow-ups" :actions="act('section-header-run')" />
        <SectionHeader title="Follow-ups" :actions="act('section-header-host')" @action="take" />
        <SettingsSection title="Follow-ups" :actions="act('settings-run')"><p>Body</p></SettingsSection>
        <SettingsSection title="Follow-ups" :actions="act('settings-host')" @action="take"><p>Body</p></SettingsSection>
        <EmptyState title="No follow-ups" :actions="act('empty-run')" />
        <EmptyState title="No follow-ups" :actions="act('empty-host')" @action="take" />
        <output data-test-handled>{{ handled.join(',') }}</output>
    </main>
</template>
