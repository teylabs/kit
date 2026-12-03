<script setup lang="ts">
import { ref } from 'vue';
import SortableList from '@/components/Kit/Data/SortableList.vue';
import ListRow from '@/components/Kit/Layout/ListRow.vue';

// ListRow inside a SortableList (?list-sortable, `&dark`; docs/list.md, sortable.md), invented copy: access keys whose rows are ListRows `as="div"` (the
// SortableList draws the <li>), each with a switch and a ⋮ menu. Emitted orders land in window.kitEvents.
const events = ((window as unknown as { kitEvents: string[] }).kitEvents = []);
const keys = ref([
    { id: 'k1', title: 'Reception tablet', meta: 'Made 2 Nov 2026 · last used today', on: true },
    { id: 'k2', title: 'Night porter', meta: 'Made 14 Oct 2026 · never used', on: false },
    { id: 'k3', title: 'Café till', meta: 'Made 1 Sep 2026 · last used yesterday', on: true },
]);
const menuFor = (id: string) => [
    { label: 'Rename', url: `/@acme/settings/keys/${id}/edit`, method: 'get', key: 'edit' },
    { label: 'Revoke', url: `/@acme/settings/keys/${id}`, method: 'delete', key: 'delete', destructive: true, confirm: { description: 'It stops working at once.', label: 'Revoke' } },
];
function updated(ids: string[]) {
    events.push(`update ${ids.join(',')}`);
    keys.value = ids.map((id) => keys.value.find((key) => key.id === id)!);
}
</script>
<template>
    <main class="bg-background text-foreground mx-auto flex max-w-3xl flex-col gap-6 p-6">
        <h1 class="text-xl font-semibold">Sortable list rows</h1>
        <section aria-labelledby="keys-heading" class="flex flex-col gap-3" data-case="keys">
            <h2 id="keys-heading" class="text-base font-semibold">Access keys</h2>
            <SortableList :items="keys" :item-label="(key) => key.title" label="Access keys" @update="updated">
                <template #default="{ item }">
                    <ListRow
                        v-model:on="item.on"
                        as="div"
                        :title="item.title"
                        :description="item.meta"
                        :menu="menuFor(item.id)"
                        noun="key"
                    />
                </template>
            </SortableList>
        </section>
    </main>
</template>
