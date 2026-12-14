<script setup lang="ts">
import { ref } from 'vue';
import InputSwitch from '@/components/Kit/Form/InputSwitch.vue';
import List from '@/components/Kit/Layout/List.vue';
import ListRow from '@/components/Kit/Layout/ListRow.vue';
import SettingsSection from '@/components/Kit/Layout/SettingsSection.vue';
import DataTable from '@/components/Kit/Table/DataTable.vue';

// The settings audit's pieces (?settings-pieces, `&dark`; docs/list.md, docs/data-table.md), invented copy: InputSwitch `readonly` on and off in a form whose submit
// shows its FormData, beside an editable one; ListRow `switch-readonly` on and off in a SettingsSection; and DataTable's first-use `empty`, worded by the prop,
// with an action, and with the `empty-first-use` slot, which wins over it.
const digest = ref(true);
const reminders = ref(false);
const editable = ref(true);
const sent = ref<string[] | null>(null);
function submit(event: Event) {
    sent.value = [...new FormData(event.target as HTMLFormElement).keys()];
}
const table = {
    rows: [],
    columns: [{ key: 'name', label: 'Name', sortable: false, hideable: false, hiddenByDefault: false, align: null, srOnlyLabel: false, sortBy: null }],
    sort: null,
    search: null,
    filters: {},
    tabs: [],
    pagination: { page: 1, perPage: 25, total: 0, from: null, to: null, lastPage: 1 },
    emptyState: 'first-use' as const,
};
const empty = { title: 'No rooms yet', description: 'Rooms you add show up here, with their floor and capacity.', icon: 'calendar', action: { label: 'Add a room', url: '/@acme/rooms/create', method: 'get', key: 'create' } };
</script>
<template>
    <main class="bg-background text-foreground mx-auto flex max-w-3xl flex-col gap-6 p-6">
        <h1 class="text-xl font-semibold">Settings pieces</h1>
        <form class="grid gap-4" data-case="switches" @submit.prevent="submit">
            <InputSwitch id="digest" v-model="digest" name="digest" readonly description="A summary of the week's bookings each Monday.">Weekly digest</InputSwitch>
            <InputSwitch id="reminders" v-model="reminders" name="reminders" readonly description="A reminder the day before each booking.">Booking reminders</InputSwitch>
            <InputSwitch id="editable" v-model="editable" name="editable">Editable switch</InputSwitch>
            <button type="submit" class="justify-self-start rounded-md border px-3 py-1 text-sm" data-submit>Send</button>
            <output v-if="sent" data-sent>{{ sent.join(',') }}</output>
        </form>
        <SettingsSection title="Alerts" description="Who hears about what." data-case="rows">
            <List label="Alerts">
                <ListRow title="Booking cancelled" description="Email to the front desk" :on="true" switch-readonly data-row="on" />
                <ListRow title="Invoice overdue" description="Chat message to #billing" :on="false" switch-readonly data-row="off" />
            </List>
        </SettingsSection>
        <section aria-label="Rooms" data-case="empty-prop"><DataTable :table="table" :toolbar="false" :empty="empty" /></section>
        <section aria-label="Rooms with a slot" data-case="empty-slot">
            <DataTable :table="table" :toolbar="false" :empty="empty"><template #empty-first-use><p data-own-empty>The page's own empty state.</p></template></DataTable>
        </section>
    </main>
</template>
