<script setup lang="ts">
import { ref } from 'vue';
import SortableList from '@/components/Kit/Data/SortableList.vue';
import ListRow from '@/components/Kit/Layout/ListRow.vue';
import SortableHandle from '@/components/Kit/Data/SortableHandle.vue';

// ListRow inside a SortableList (?list-sortable, `&dark`; docs/list.md, sortable.md), invented copy: access keys whose rows are ListRows `as="div"` (the
// SortableList draws the <li>), each with a switch and a ⋮ menu. Emitted orders land in window.kitEvents.
// A second list ("Keys with a leading grip") draws its grip in ListRow's #leading (`grip-in-slot`) and intercepts Edit, Test and Revoke: `act` lands in
// window.kitEvents as `act <key> <id>` and makes no visit; Rotate (a POST) still visits (window.kitVisits).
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
const own = ref(keys.value.map((key) => ({ ...key, id: `o${key.id}` })));
const ownMenu = (id: string) => [
    { label: 'Edit', url: `/@acme/settings/keys/${id}/edit`, method: 'get', key: 'edit' },
    { label: 'Rotate', url: `/@acme/settings/keys/${id}/rotate`, method: 'post', key: 'rotate' },
    { label: 'Test', url: `/@acme/settings/keys/${id}/test`, method: 'post', key: 'test' },
    { label: 'Revoke', url: `/@acme/settings/keys/${id}`, method: 'delete', key: 'delete', destructive: true },
];
function ownUpdated(ids: string[]) {
    events.push(`own ${ids.join(',')}`);
    own.value = ids.map((id) => own.value.find((key) => key.id === id)!);
}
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
        <section aria-labelledby="own-heading" class="flex flex-col gap-3" data-case="own">
            <h2 id="own-heading" class="text-base font-semibold">Keys with a leading grip</h2>
            <SortableList :items="own" :item-label="(key) => key.title" label="Keys with a leading grip" grip-in-slot @update="ownUpdated">
                <template #default="{ item, grip }">
                    <ListRow
                        v-model:on="item.on"
                        as="div"
                        :title="item.title"
                        :description="item.meta"
                        :menu="ownMenu(item.id)"
                        :intercept="['edit', 'test', 'delete']"
                        noun="key"
                        @act="(action) => events.push(`act ${action.key} ${item.id}`)"
                    >
                        <template #leading><SortableHandle :label="grip.label" :disabled="grip.disabled" @keydown="grip.onKeydown" /></template>
                    </ListRow>
                </template>
            </SortableList>
        </section>
    </main>
</template>
