<script setup lang="ts">
import { ref } from 'vue';
import Field from '@/components/Kit/Form/Field.vue';
import SlotField from '@/components/Kit/Form/SlotField.vue';

// SlotField (?slot-field, &dark under .dark, &error): a booking form's From and For fields, both bound to one SlotField over an 8 am to 8 pm day, 15-minute
// steps, a 6-hour view. Team sync (10 to 11) is taken and the Studio's 2 to 3 pm booking blocks this room. &error passes the Field an error. &text binds For
// as a string to a plain text input (no .number); &from=HH:mm and &for=<minutes> start the booking elsewhere.
const query = new URLSearchParams(window.location.search);
if (query.has('dark')) document.documentElement.classList.add('dark');
const text = query.has('text');
const from = ref(query.get('from') ?? '11:00');
const minutes = ref<number | string>(text ? (query.get('for') ?? '60') : Number(query.get('for') ?? 60));
(window as unknown as { kitSlot: () => [string, number | string] }).kitSlot = () => [from.value, minutes.value];
const taken = [{ start: '10:00', end: '11:00', label: 'Team sync' }];
const blocked = [{ start: '14:00', end: '15:00', label: 'Blocked by Studio' }];
</script>
<template>
    <div class="bg-background text-foreground min-h-screen">
        <main class="mx-auto grid max-w-2xl content-start gap-6 p-4 sm:p-8">
            <h1 class="text-xl font-semibold">Book the Board room</h1>
            <div class="grid grid-cols-2 gap-4 [&>*]:min-w-0">
                <Field id="from" label="From"><input id="from" v-model="from" type="time" step="900" class="border-input h-9 w-full min-w-0 rounded-md border px-2" /></Field>
                <Field id="minutes" label="For (minutes)">
                    <input v-if="text" id="minutes" v-model="minutes" type="text" inputmode="numeric" class="border-input h-9 w-full min-w-0 rounded-md border px-2" />
                    <input v-else id="minutes" v-model.number="minutes" type="number" step="15" class="border-input h-9 w-full min-w-0 rounded-md border px-2" />
                </Field>
            </div>
            <Field id="slot" label="When" :error="query.has('error') ? 'The room is closed then.' : undefined">
                <SlotField v-model:from="from" v-model:for="minutes" day-starts="08:00" day-ends="20:00" :taken="taken" :blocked="blocked" :max-minutes="240" />
            </Field>
        </main>
    </div>
</template>
