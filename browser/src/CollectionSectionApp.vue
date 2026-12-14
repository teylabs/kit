<script setup lang="ts">
import { ref } from 'vue';
import CollectionCard from '@/components/Kit/Card/CollectionCard.vue';
import CollectionSection from '@/components/Kit/Layout/CollectionSection.vue';
import SearchBox from '@/components/Kit/Search/SearchBox.vue';

// CollectionSection and CollectionCard in each of their parts (?collection-section, `&dark` for the dark tokens; docs/collection-section.md), invented copy.
// On a CollectionCard: a list with segment tabs (All / New / In progress), a Sort by menu, a header action, 30 linked rows in a 12rem scrolling body and its
// see-all in the footer, its title linking there; a stat card with its see-all in the header, a count and a plain title (`linkTitle: false`); an empty card with
// the descriptor's empty state and one with the `#empty` slot. Bare, on a CollectionSection: a grid of six project cards with a header action and its see-all
// under the grid, and an empty one. And, first so its results open in view, a SearchBox, whose results end with "All results →". With `&twin=section` or
// `&twin=card` the page holds only one descriptor (`twin`) with the same items, drawn by that component, so a test compares the two loads. With `&edge`: a card whose header actions are a plain link, a confirmed POST, a disabled
// action with its reason and a new-tab link to the see-all's URL; an empty card whose action is a POST; an error card that has a see-all and fills the `#actions` and `#filters` slots; and an empty card with no empty copy and no `#empty` slot.
// With `&long`: a card whose `#actions` slot holds a long label that wraps and a long file name that truncates, read at phone width.
// With `&resize`: a card whose `size` a button switches between `compact` and `section` after it mounts.
const rows = Array.from({ length: 30 }, (_, i) => 101 + i);
const cases = {
    title: 'Ongoing cases',
    description: 'Cases someone is working on.',
    actions: [{ label: 'New case', url: '/@acme/cases/new', method: 'get', key: 'new' }],
    segments: [
        { key: 'all', label: 'All', url: '/@acme/cases?status=ongoing', current: true, count: 30 },
        { key: 'new', label: 'New', url: '/@acme/cases?status=ongoing&segment=new', count: 4 },
        { key: 'progress', label: 'In progress', url: '/@acme/cases?status=ongoing&segment=progress', count: 26 },
    ],
    sortBy: { label: 'Sort by', options: [{ key: 'touched', label: 'Last touched' }, { key: 'due', label: 'Due soonest' }], current: 'touched', url: '/@acme', method: 'get', reload: [] },
    seeAll: { label: 'All ongoing cases', url: '/@acme/cases?status=ongoing' },
    maxHeight: '12rem',
};
const stat = { title: 'Cases this week', seeAll: { label: 'All cases', url: '/@acme/cases?week=current', count: 42, placement: 'header' as const, linkTitle: false } };
const empty = { title: 'Overdue cases', state: 'empty' as const, empty: { variant: 'first-use', title: 'Nothing overdue', description: 'Cases past their due date show up here.' }, seeAll: { label: 'All overdue cases', url: '/@acme/cases?overdue=1' } };
const projectNames = ['Harbour', 'Lantern', 'Meadow', 'Orchard', 'Quarry', 'Willow'];
const projects = { title: 'Active projects', actions: [{ label: 'New project', url: '/@acme/projects/new', method: 'get', key: 'new' }], seeAll: { label: 'All active projects', url: '/@acme/projects?status=active' } };
const noProjects = { title: 'Archived projects', state: 'empty' as const, empty: { variant: 'first-use', title: 'Nothing archived', description: 'Projects you archive show up here.' }, seeAll: { label: 'All archived projects', url: '/@acme/projects?status=archived' } };
const twin = {
    title: 'Due this week',
    description: 'Cases due by Friday.',
    actions: [{ label: 'New case', url: '/@acme/cases/new', method: 'get', key: 'new' }],
    segments: [
        { key: 'all', label: 'All', url: '/@acme/cases?due=week', current: true, count: 3 },
        { key: 'mine', label: 'Mine', url: '/@acme/cases?due=week&segment=mine', count: 1 },
    ],
    sortBy: { label: 'Sort by', options: [{ key: 'due', label: 'Due soonest' }, { key: 'touched', label: 'Last touched' }], current: 'due', url: '/@acme', method: 'get', reload: [] },
    seeAll: { label: 'All cases due this week', url: '/@acme/cases?due=week' },
};
const twinOf = new URLSearchParams(window.location.search).get('twin');
const edge = new URLSearchParams(window.location.search).has('edge');
const long = new URLSearchParams(window.location.search).has('long');
const resize = new URLSearchParams(window.location.search).has('resize');
const size = ref<'compact' | 'section'>('compact');
const reports = { title: 'Reports', description: 'What this workspace exported.', seeAll: { label: 'All reports', url: '/@acme/reports' } };
const withActions = {
    title: 'Open cases',
    actions: [
        { label: 'New case', url: '/@acme/cases/new', method: 'get', key: 'new', ariaLabel: 'New case in Open cases' },
        { label: 'Close all', url: '/@acme/cases/close', method: 'post', key: 'close', destructive: true, confirm: { title: 'Close all open cases?', description: 'Every open case is closed.', label: 'Close all' } },
        { label: 'Export', url: '/@acme/cases/export', method: 'get', key: 'export', disabled: true, reason: 'Exports are off on this plan' },
        { label: 'Open in a new tab', url: '/@acme/cases?status=open', method: 'get', key: 'tab', newTab: true },
    ],
    seeAll: { label: 'All open cases', url: '/@acme/cases?status=open' },
};
const failed = { title: 'Due cases', state: 'error' as const, error: { message: "This couldn't load." }, seeAll: { label: 'All due cases', url: '/@acme/cases?due=1' } };
const importable = { title: 'Imported cases', state: 'empty' as const, empty: { variant: 'first-use', title: 'Nothing imported', description: 'Cases you import show up here.', action: { label: 'Import cases', url: '/@acme/cases/import', method: 'post', key: 'import' } } };
const bareEmpty = { title: 'Stalled cases', state: 'empty' as const, seeAll: { label: 'All stalled cases', url: '/@acme/cases?stalled=1' } };
const slotted = { title: 'Flagged cases', state: 'empty' as const };
</script>
<template>
    <main v-if="edge" class="grid min-h-screen content-start gap-6 bg-background p-4 text-foreground sm:p-8">
        <h1 class="text-lg font-medium">Cases</h1>
        <CollectionCard :section="withActions" :level="2" data-case="actions"><p>Case 301</p></CollectionCard>
        <CollectionCard :section="failed" :level="2" data-case="error"
            ><template #actions><button type="button">Assign</button></template
            ><template #filters><button type="button">Only mine</button></template
            ><p>never shown</p></CollectionCard
        >
        <CollectionCard :section="bareEmpty" :level="2" data-case="bare-empty"><p>never shown</p></CollectionCard>
        <CollectionCard :section="importable" :level="2" data-case="empty-action"><p>never shown</p></CollectionCard>
    </main>
    <main v-else-if="long" class="grid min-h-screen content-start gap-6 bg-background p-4 text-foreground sm:p-8">
        <h1 class="text-lg font-medium">Reports</h1>
        <CollectionCard :section="reports" :level="2" data-case="long-action">
            <template #actions
                ><a href="/@acme/reports/export" class="text-sm font-medium" data-long-action="wrap">Download every report this workspace exported this year as one spreadsheet</a
                ><a href="/@acme/reports/latest" class="truncate text-sm" data-long-action="truncate">quarterly-security-report-for-the-northwind-farms-workspace-2026.csv</a></template
            >
            <p class="text-sm">Report 401</p>
        </CollectionCard>
    </main>
    <main v-else-if="resize" class="grid min-h-screen content-start gap-6 bg-background p-4 text-foreground sm:p-8">
        <h1 class="text-lg font-medium">Reports</h1>
        <button type="button" data-resize @click="size = size === 'compact' ? 'section' : 'compact'">Switch size</button>
        <CollectionCard :section="reports" :level="2" :size="size" data-case="resize">
            <template #footer>Exported weekly</template>
            <p class="text-sm">Report 401</p>
        </CollectionCard>
    </main>
    <main v-else-if="twinOf" class="grid min-h-screen content-start gap-6 bg-background p-4 text-foreground sm:p-8">
        <h1 class="text-lg font-medium">Cases</h1>
        <component :is="twinOf === 'card' ? CollectionCard : CollectionSection" :section="twin" :level="2" data-case="twin">
            <ul class="grid gap-2">
                <li v-for="row in [201, 202, 203]" :key="row" class="rounded-lg border bg-card p-3 text-sm"><a :href="`/@acme/cases/${row}`">Case {{ row }}</a></li>
            </ul>
        </component>
    </main>
    <main v-else class="grid min-h-screen content-start gap-6 bg-background p-4 text-foreground sm:p-8">
        <h1 class="text-lg font-medium">Cases</h1>
        <section data-search aria-label="Search cases"><SearchBox url="/search" /></section>
        <CollectionCard :section="cases" :level="2" data-case="list">
            <ul class="grid divide-y divide-border">
                <li v-for="row in rows" :key="row" class="py-2 text-sm"><a :href="`/@acme/cases/${row}`" class="font-medium">Case {{ row }}</a></li>
            </ul>
        </CollectionCard>
        <CollectionCard :section="stat" :level="2" data-case="stat"><p class="text-3xl font-semibold tabular-nums">42</p></CollectionCard>
        <CollectionCard :section="empty" :level="2" data-case="empty"><p>never shown</p></CollectionCard>
        <CollectionCard :section="slotted" :level="2" data-case="empty-slot">
            <p>never shown</p>
            <template #empty><p class="text-sm" data-own-empty>Flag a case to keep it here.</p></template>
        </CollectionCard>
        <CollectionSection :section="projects" :level="2" data-case="grid">
            <ul class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3" data-project-grid>
                <li v-for="(name, i) in projectNames" :key="name" class="rounded-xl border bg-card p-4 text-card-foreground shadow-sm" data-project-card>
                    <a :href="`/@acme/projects/${i + 1}`" class="font-medium">{{ name }}</a>
                    <p class="text-sm text-muted-foreground">{{ 3 + i }} open tasks</p>
                </li>
            </ul>
        </CollectionSection>
        <CollectionSection :section="noProjects" :level="2" data-case="grid-empty"><p>never shown</p></CollectionSection>
    </main>
</template>
