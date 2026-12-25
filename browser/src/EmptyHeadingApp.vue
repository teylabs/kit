<script setup lang="ts">
import { provide } from 'vue';
import EmptyState from '@/components/Kit/Feedback/EmptyState.vue';
import Page from '@/components/Kit/Layout/Page.vue';
import PageSection from '@/components/Kit/Layout/PageSection.vue';
import SettingsSection from '@/components/Kit/Layout/SettingsSection.vue';

// EmptyState's heading level from where it sits (?empty-heading): straight under a <Page>'s h1, in a titled PageSection (h2) and in a SettingsSection (h2),
// none given a `level`, so each takes one below the heading it sits under. The shell is stood in for by the value it provides, so <Page> draws its h1.
provide('kit.shell', true);
</script>
<template>
    <main class="p-4">
        <Page md title="Members">
            <EmptyState icon="people" title="No members yet" body="Invite your team and they show up here." data-test-empty="page" />
            <PageSection title="Imports">
                <EmptyState compact title="No imports yet" data-test-empty="section" />
            </PageSection>
            <SettingsSection title="Passkeys">
                <EmptyState compact align="start" title="No passkeys yet" data-test-empty="settings" />
            </SettingsSection>
        </Page>
    </main>
</template>
