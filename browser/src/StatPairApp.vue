<script setup lang="ts">
import PageGrid from '@/components/Kit/Layout/PageGrid.vue';
import StatPair from '@/components/Kit/Layout/StatPair.vue';
import StatusBar from '@/components/Kit/Layout/StatusBar.vue';
import Widget from '@/components/Kit/Layout/Widget.vue';
import WidgetRow from '@/components/Kit/Layout/WidgetRow.vue';

// StatPair's fit (?stat-pair, `&dark`; docs/widgets.md), invented copy: a main-aside PageGrid whose aside holds formatted amounts in a StatPair (each value one
// line, stepped down from text-2xl by StatPair's own width), a long amount that fits no size side by side and stacks, and counts with comparison lines; the
// main column holds the same amounts at full size. The aside's last widget holds the other value displays (StatusBar's legend, WidgetRow's value, the meta).
const dark = new URLSearchParams(location.search).has('dark');
document.documentElement.classList.toggle('dark', dark);
const amounts = [
    { key: 'owing', label: 'Owing', value: '$2,450.00 CAD' },
    { key: 'overdue', label: 'Overdue', value: '$1,250.00 CAD' },
];
</script>
<template>
    <main class="bg-background text-foreground grid min-h-screen content-start gap-6 p-4 sm:p-8">
        <h1 class="text-lg font-medium">Billing</h1>
        <PageGrid preset="main-aside">
            <Widget :widget="{ key: 'wide', title: 'Balance this year' }" data-case="wide">
                <StatPair :stats="amounts" />
            </Widget>
            <div class="grid content-start gap-6">
                <Widget :widget="{ key: 'amounts', title: 'Balance' }" data-case="amounts">
                    <StatPair :stats="amounts" />
                </Widget>
                <Widget :widget="{ key: 'long', title: 'Receivables' }" data-case="long">
                    <StatPair :stats="[{ key: 'billed', label: 'Billed to date', value: '$12,284,450,000.00 CAD', compare: '$9,810,000,000.00 CAD by now last year' }, { key: 'owing', label: 'Owing', value: '$1,250.00 CAD' }]" />
                </Widget>
                <Widget :widget="{ key: 'pace', title: 'Pace' }" data-case="pace">
                    <StatPair :stats="[{ key: 'week', label: 'Delivered this week', value: 4, compare: '3 by now last week' }, { key: 'month', label: 'Delivered this month', value: 17 }]" />
                </Widget>
                <Widget :widget="{ key: 'others', title: 'Invoices', meta: '$12,480.00 CAD across 14 invoices' }" data-case="others">
                    <StatusBar :segments="[{ key: 'paid', label: 'Paid', count: 1280, tone: 'success' }, { key: 'sent', label: 'Sent', count: 312, tone: 'info' }, { key: 'late', label: 'Overdue', count: 47, tone: 'danger' }]" />
                    <WidgetRow title="Invoice 1041" meta="Northwind Farms" value="$12,480.00 CAD" />
                </Widget>
            </div>
        </PageGrid>
    </main>
</template>
