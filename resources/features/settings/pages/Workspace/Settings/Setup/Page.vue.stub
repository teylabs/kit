<script setup lang="ts">
import { Form } from '@inertiajs/vue3';
import { ArrowUpRight } from '@lucide/vue';
import { computed, onMounted, ref } from 'vue';
import { Badge, Button, Page, PageSection, SettingFixButton } from '@kit/ui';

// Setup: each registered setup row (Registry::setupRow), grouped as registered, with its state and its fix (its verb inline when it has one). Read-only, apart from the test mail, which is
// a POST visit; the server answers with the page again.
const props = defineProps<Tey.Kit.Features.Settings.ViewModels.SetupViewModel>();
defineExpose({ props });
type Row = (typeof props.rows)[number];
const tone = { ok: 'success', info: 'neutral', warning: 'warning', failing: 'danger', missing: 'warning', held: 'warning', overridden: 'neutral', manual: 'neutral', na: 'neutral' } as const;
const label = { ok: 'OK', info: 'Info', warning: 'Warning', failing: 'Failing', missing: 'Missing', held: 'Held back', overridden: 'Set by env', manual: 'By hand', na: 'n/a' } as const;
// A row link to another site (a provider's dashboard, a guide) opens in a new tab. The origin is read once mounted, so the server render and the first client render agree.
const origin = ref<string | null>(null);
onMounted(() => (origin.value = window.location.origin));
const elsewhere = (url: string) => {
    if (origin.value === null) return false;
    try {
        // Resolved against this page, so a relative or protocol-relative (`//host/…`) link is judged by where it really goes; a malformed one stays in place.
        const target = new URL(url, origin.value);
        return /^https?:$/.test(target.protocol) && target.origin !== origin.value;
    } catch {
        return false;
    }
};
const groups = computed(() => {
    const out: { name: string; rows: Row[] }[] = [];
    for (const row of props.rows) {
        const last = out[out.length - 1];

        if (last && last.name === row.group) {
            last.rows.push(row);
        } else {
            out.push({ name: row.group, rows: [row] });
        }
    }
    return out;
});
</script>
<template>
    <Page md>
        <PageSection title="Setup" description="What is set up, what is missing, and how to fix each." data-setup>
            <p v-if="!appRows" class="text-muted-foreground text-sm" data-app-rows-hidden>The app-wide rows are shown to operators only.</p>
            <div v-for="group in groups" :key="group.name" :data-setup-group="group.name">
                <h3 class="text-sm font-semibold">{{ group.name }}</h3>
                <ul class="mt-2 divide-y divide-border border-y border-border">
                    <li v-for="row in group.rows" :key="row.key" class="grid gap-1 py-3" :data-setup-row="row.key" :data-state="row.state">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <p class="text-sm font-medium">{{ row.label }}</p>
                            <Badge :tone="tone[row.state]">{{ label[row.state] }}</Badge>
                        </div>
                        <p class="text-muted-foreground text-sm break-words">{{ row.detail }}</p>
                        <p v-if="row.fix" class="text-sm break-words" data-fix>{{ row.fix }}</p>
                        <div v-if="row.fixAction || row.link" class="flex flex-wrap items-center gap-3">
                            <SettingFixButton v-if="row.fixAction" :action="row.fixAction" data-fix-action />
                            <a v-if="row.link" :href="row.link.url" :target="elsewhere(row.link.url) ? '_blank' : undefined" :rel="elsewhere(row.link.url) ? 'noopener noreferrer' : undefined" class="text-sm underline underline-offset-4" data-link>{{ row.link.label }}<template v-if="elsewhere(row.link.url)"><ArrowUpRight class="ml-0.5 inline size-3.5 align-text-top opacity-70" aria-hidden="true" data-new-tab-arrow /><span class="sr-only"> (opens in new tab)</span></template></a>
                        </div>
                    </li>
                </ul>
                <Form v-if="group.name === 'Mail' && testMail" :action="testMail.url" method="post" :options="{ preserveScroll: true }" class="mt-3" #default="{ processing }">
                    <Button type="submit" variant="secondary" :disabled="processing" data-test-mail>{{ processing ? 'Sending…' : testMail.label }}</Button>
                </Form>
            </div>
        </PageSection>
    </Page>
</template>
