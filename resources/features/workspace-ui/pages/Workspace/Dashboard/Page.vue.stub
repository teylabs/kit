<script setup lang="ts">
import { Button, EmptyState, Page } from '@kit/ui';
import { computed } from 'vue';
import SetupWidget, { type SetupBanner } from './Partials/SetupWidget.vue';
import WidgetGrid from './Partials/WidgetGrid.vue';
import type { WidgetFrame } from './Partials/types';
// The workspace home. The greeting is the page heading, under the word the menu names it by (the eyebrow: workspace-ui's 'Dashboard' navigation label); below it the setup banner (`kit.setup`: the workspace's and the viewer's own onboarding steps, one
// slim line), then the widget grid (`Registry::widget()`), or the empty state when the viewer has no widgets. An app adds widgets rather than forking this
// page, and its header actions with `Registry::dashboardActions()`; it can still replace it by registering its own dashboard component, which receives the same props and can render <WidgetGrid> where it likes.
const props = defineProps<Tey.Kit.Features.SessionUi.ViewModels.WorkspaceDashboardViewModel>();
const frames = computed(() => props.widgets as WidgetFrame[]);
// Only a frame that carries a banner is drawn as one: a kit.setup error card, or an app's replacement, stays in the grid as any widget does.
const isBanner = (widget: WidgetFrame): boolean => widget.key === 'kit.setup' && widget.state === 'ready' && typeof (widget as { banner?: unknown }).banner === 'object' && (widget as { banner?: unknown }).banner !== null;
const setup = computed(() => frames.value.find(isBanner) as (WidgetFrame & { banner: SetupBanner }) | undefined);
const grid = computed(() => frames.value.filter((widget) => !isBanner(widget)));
</script>
<template>
    <Page eyebrow="Dashboard" :title="greeting" :actions="actions">
    <SetupWidget v-if="setup" :widget="setup" />
    <WidgetGrid v-if="grid.length" :widgets="grid" :aside="aside" />
    <EmptyState v-else-if="!setup" :level="2" variant="first-use" icon="activity" title="No widgets yet" :body="`This is the home of ${workspace}. What your team works on will show up here.`" class="max-w-xl" data-dashboard-empty>
        <template #action><Button :href="next_url">{{ next_label }}</Button></template>
    </EmptyState>
    </Page>
</template>
