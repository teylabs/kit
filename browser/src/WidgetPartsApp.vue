<script setup lang="ts">
import CollectionCard from '@/components/Kit/Card/CollectionCard.vue';
import StatPair from '@/components/Kit/Layout/StatPair.vue';
import StatusBar from '@/components/Kit/Layout/StatusBar.vue';
import WidgetRow from '@/components/Kit/Layout/WidgetRow.vue';
import DateTime from '@/components/Kit/Data/DateTime.vue';

// Dashboard widget parts (?widget-parts, `&dark`; docs/widgets.md), invented copy: a list of WidgetRows (one with four badges, capped to two and "+2"), a
// StatusBar card and a StatPair card. A review queue with no index page and so no see-all, its rows within the cap. Unpaid invoices: an end-aligned `value`
// (a prop and the slot) and a `#meta` slot holding a DateTime, one row with an action beside its value.
const dark = new URLSearchParams(location.search).has('dark');
document.documentElement.classList.toggle('dark', dark);
const rows = [
    { id: 1, title: 'Case 301 · 12 Elm Street with a very long subject that must truncate on one line', meta: 'Ada Lee · Tue 9am', badges: [{ label: 'In progress', tone: 'info' }, { label: 'Overdue', tone: 'danger' }, { label: 'Unpaid', tone: 'warning' }, { label: 'Stalled', tone: 'neutral' }] },
    { id: 2, title: 'Case 302 · 4 Oak Road', meta: 'Ben Ito', badges: [{ label: 'New', tone: 'success' }] },
];
const invoices = [
    { id: 1041, client: 'Northwind Farms', due: '2026-12-01', total: '$12,480.00' },
    { id: 1042, client: 'Birch Lane', due: '2026-12-15', total: '$452.00' },
];
const more = [{ label: 'Archive', url: '/@acme/cases/1/archive', method: 'post', key: 'archive' }];
</script>
<template>
    <main class="bg-background text-foreground grid min-h-screen content-start gap-6 p-4 sm:p-8">
        <h1 class="text-lg font-medium">Dashboard</h1>
        <CollectionCard :section="{ title: 'Open jobs', seeAll: { label: 'All jobs', url: '/@acme/jobs' } }" :level="2" data-case="rows">
            <ul class="divide-border m-0 grid list-none divide-y p-0">
                <li v-for="row in rows" :key="row.id"><WidgetRow :title="row.title" :url="`/@acme/cases/${row.id}`" :meta="row.meta" :badges="row.badges" :action="{ label: 'Open', url: `/@acme/cases/${row.id}`, method: 'get' }" :menu="more" /></li>
            </ul>
        </CollectionCard>
        <CollectionCard :section="{ title: 'Unpaid invoices' }" :level="2" data-case="values">
            <ul class="divide-border m-0 grid list-none divide-y p-0">
                <li v-for="invoice in invoices" :key="invoice.id">
                    <WidgetRow :title="`Invoice ${invoice.id}`" :url="`/@acme/invoices/${invoice.id}`" :value="invoice.total" :badges="[{ label: 'Overdue', tone: 'danger' }]">
                        <template #meta>{{ invoice.client }} · due <DateTime :value="invoice.due" format="date" /></template>
                    </WidgetRow>
                </li>
                <li>
                    <WidgetRow title="Invoice 1043" url="/@acme/invoices/1043" meta="Ada Lee" :action="{ label: 'Remind', url: '/@acme/invoices/1043/remind', method: 'post', key: 'remind' }">
                        <template #value><strong data-test-slot-value>$90.00</strong></template>
                    </WidgetRow>
                </li>
            </ul>
        </CollectionCard>
        <CollectionCard :section="{ title: 'Review queue' }" :level="2" data-case="queue">
            <ul class="divide-border m-0 grid list-none divide-y p-0">
                <li v-for="n in 3" :key="n"><WidgetRow :title="`Request ${n}`" meta="Waiting for review" /></li>
            </ul>
        </CollectionCard>
        <CollectionCard :section="{ title: 'Cases by status' }" :level="2" data-case="status">
            <StatusBar :segments="[{ key: 'open', label: 'Open', count: 6, tone: 'info', url: '/@acme/cases?s=open' }, { key: 'done', label: 'Delivered', count: 3, tone: 'success', url: '/@acme/cases?s=done' }, { key: 'none', label: 'Discarded', count: 0, tone: 'neutral' }]" />
        </CollectionCard>
        <CollectionCard :section="{ title: 'Pace' }" :level="2" data-case="pace">
            <StatPair :stats="[{ key: 'week', label: 'Delivered this week', value: 4, compare: '3 by now last week' }, { key: 'month', label: 'Delivered this month', value: 17 }]" />
        </CollectionCard>
    </main>
</template>
