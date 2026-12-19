<script setup lang="ts">
import { ref } from 'vue';
import List from '@/components/Kit/Layout/List.vue';
import ListRow from '@/components/Kit/Layout/ListRow.vue';
import SettingsSection from '@/components/Kit/Layout/SettingsSection.vue';
import TextLink from '@/components/Kit/Text/TextLink.vue';
import LineItems from '@/components/Kit/Table/LineItems.vue';
import SegmentLinks from '@/components/Kit/Layout/SegmentLinks.vue';

// Inline links (?text-link, `&dark`; docs/text.md#textlink, docs/list.md), invented copy: TextLink in a sentence, in a muted meta line and external; a
// LineItems with an `href` column (the same link classes as DataTable's) beside them, for the same underline at rest; ListRows with a linked title, one with a switch, on a card and on the ground.
// SegmentLinks (`text-link`) in a muted line: `&brand-link` sets the brand's `--brand-link` as Brand::css prints it, light and dark.
const query = new URLSearchParams(location.search);
if (query.has('dark')) document.documentElement.classList.add('dark');
if (query.has('brand-link')) document.documentElement.style.setProperty('--brand-link', query.has('dark') ? '#93c5fd' : '#1d4ed8');
const on = ref(true);
</script>
<template>
    <main class="bg-background text-foreground mx-auto grid max-w-3xl gap-6 p-4 sm:p-6">
        <h1 class="text-xl font-semibold">Inline links</h1>
        <p class="text-sm" data-case="sentence">
            Billed to <TextLink href="/@acme/clients/7" data-test-internal>Northwind Farms</TextLink> on the first of each month. Read the
            <TextLink href="https://example.com/guides/billing" external data-test-external>billing guide</TextLink> before you change it.
        </p>
        <p class="text-muted-foreground text-xs" data-case="meta">
            Raised by <TextLink href="/@acme/people/3" data-test-meta>Ada Lee</TextLink> · Tue 9am
        </p>
        <p class="text-muted-foreground text-sm" data-case="segments">
            <SegmentLinks
                :segments="[{ key: 'all', label: 'All', href: '/@acme/invoices' }, { key: 'overdue', label: 'Overdue', href: '/@acme/invoices?status=overdue', count: 3 }]"
                current="all"
                label="Invoices"
            />
        </p>
        <LineItems
            :columns="[{ key: 'name', label: 'Client', href: 'url' }, { key: 'city', label: 'City' }]"
            :rows="[{ name: 'Northwind Farms', url: '/@acme/clients/7', city: 'Halifax' }]"
            caption="Clients"
            data-case="table"
        />
        <SettingsSection title="Rooms" description="Rooms a booking can take." data-case="card">
            <List label="Rooms">
                <ListRow title="Harbour room" url="/@acme/rooms/harbour" description="Seats twelve" data-test-row="linked" />
                <ListRow v-model:on="on" title="Garden room" url="/@acme/rooms/garden" description="Seats six" data-test-row="switch" />
                <ListRow title="Annex" description="Closed for repairs" data-test-row="plain" />
            </List>
        </SettingsSection>
        <List label="Recent rooms" data-case="ground">
            <ListRow title="Loft with a long name that wraps onto a second line at phone width" url="/@acme/rooms/loft" data-test-row="ground" />
        </List>
    </main>
</template>
