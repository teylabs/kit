<script setup lang="ts">
import SettingBlocker from '@/components/Kit/Settings/SettingBlocker.vue';
import SettingBlockers from '@/components/Kit/Settings/SettingBlockers.vue';
import SettingSuggestion from '@/components/Kit/Settings/SettingSuggestion.vue';
import type { SettingFixItem } from '@/components/Kit/Settings/types';
import SetupPage from '@/pages/Workspace/Settings/Setup/Page.vue';
import SetupWidget from '@/pages/Workspace/Dashboard/Partials/SetupWidget.vue';

// Setting blockers and suggestions (?setting-blockers) for run.mjs: a blocker with its fix and link, one for someone who may not fix it (the who line), a
// suggestion with its verb and Dismiss, one with Dismiss alone, and the SettingBlockers list. Invented copy only.
const blocker: SettingFixItem = { key: 'mail.key', detail: 'Mail cannot be sent until a sending key is added.', state: 'failing', level: 'blocker', dismissible: false, fix: { label: 'Add a key', url: '/settings/fix/mail.key', method: 'get', intent: 'dialog' }, link: { label: 'Open settings', url: '/settings/email', method: 'get' }, who: null };
const refused: SettingFixItem = { ...blocker, key: 'mail.key-refused', fix: null, link: null, who: 'An owner or admin can set this up in Settings → Mail.' };
const suggestion: SettingFixItem = { key: 'brand.logo', detail: 'Add a logo so invoices carry your brand.', state: 'missing', level: 'suggestion', dismissible: true, fix: { label: 'Add a logo', url: '/settings/fix/brand.logo', method: 'get', intent: 'dialog' }, link: { label: 'Open settings', url: '/settings/branding', method: 'get' }, who: null, dismiss: { label: 'Dismiss', url: '/settings/suggestions/brand.logo', method: 'delete' } };
const quiet: SettingFixItem = { ...suggestion, key: 'brand.colour', detail: 'Pick a brand colour for mail headers.', fix: null, link: null, who: 'An owner or admin can set this up in Settings → Branding.', dismiss: { label: 'Dismiss', url: '/settings/suggestions/brand.colour', method: 'delete' } };
// `?setting-blockers=surfaces`: the kit's own surfaces that carry a fix, Settings → Setup's row and the dashboard banner's alert, each with a form fix
// (intent `dialog`), which must open through the modal link, not a plain GET.
const surfaces = new URLSearchParams(window.location.search).get('setting-blockers') === 'surfaces';
const formFix = { label: 'Add a key', url: '/settings/fix/mail.key', method: 'get', intent: 'dialog' };
const setupRows = [{ key: 'mail.key', group: 'Mail', label: 'Sending key', state: 'missing', detail: 'No sending key.', fix: 'Mail stops until a key is added.', link: { label: 'Open settings', url: '/settings/email' }, action: null, fixAction: formFix }, { key: 'mail.dns', group: 'Mail', label: 'Sending domain', state: 'info', detail: 'Records are checked at the provider.', fix: null, link: { label: "Provider's guide", url: 'https://example.com/guide' }, action: null, fixAction: null }, { key: 'mail.relay', group: 'Mail', label: 'Relay', state: 'info', detail: 'A relay guide.', fix: null, link: { label: 'Relay guide', url: '//relay.example/guide' }, action: null, fixAction: null }, { key: 'mail.bad', group: 'Mail', label: 'Broken link', state: 'info', detail: 'A malformed link.', fix: null, link: { label: 'Broken', url: 'https://exa mple:99999/' }, action: null, fixAction: null }];
const widget = { key: 'kit.setup', title: 'Setup', component: 'setup', kind: 'setup', region: 'aside', span: { md: 6, lg: 6 }, state: 'ready', empty: null, error: null, actions: [], banner: { mode: 'alert', done: 0, total: 0, next: null, continue_url: '/welcome', alert: { label: 'Sending key', detail: 'Mail stops until a key is added.', url: '/settings/email', fix: formFix }, dismiss_url: '/setup/banner' } };
</script>
<template>
    <main class="min-h-screen bg-background p-4 font-sans text-foreground sm:p-8">
        <div v-if="surfaces" class="mx-auto grid max-w-3xl gap-4" data-fix-surfaces>
            <SetupWidget :widget="widget as never" />
            <SetupPage v-bind="{ title: 'Setup', rows: setupRows, appRows: false, testMail: null } as never" />
        </div>
        <div v-else class="mx-auto grid max-w-3xl gap-4">
            <h1 class="text-lg font-semibold">Setting blockers</h1>
            <SettingBlocker :blocker="blocker" />
            <SettingBlocker :blocker="refused" />
            <SettingSuggestion :suggestion="suggestion" />
            <SettingSuggestion :suggestion="quiet" />
            <SettingBlockers :items="{ [blocker.key]: { ...blocker, key: 'list.blocker' }, [suggestion.key]: { ...suggestion, key: 'list.suggestion' } }" />
        </div>
    </main>
</template>
