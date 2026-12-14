<script setup lang="ts">
import { ref } from 'vue';
import Input from '@/components/Kit/Form/Input.vue';
import InputNumber from '@/components/Kit/Form/InputNumber.vue';
import InputSelect from '@/components/Kit/Form/InputSelect.vue';
import Select from '@/components/Kit/Form/Select.vue';
import Textarea from '@/components/Kit/Form/Textarea.vue';

// The kit's field focus (?focus-ring, `&dark`): Input, Select, InputSelect, Textarea and InputNumber, valid and invalid, on a card; with `&dialog` a
// Directions dialog over a dimmed page with one InputSelect, as a desk's is. `&brand` lays a fill brand over the kit's tokens (blue buttons with a plum strong
// accent, a near-white ground, a white card), with the ring Brand::css prints for it: the accent in light, accent_dark in dark.
const query = new URLSearchParams(location.search);
const dialog = query.has('dialog');
const name = ref('');
const plan = ref<string>();
const room = ref<string | number | null>(null);
const notes = ref('');
const options = [
    { value: 'basic', label: 'Basic' },
    { value: 'plus', label: 'Plus' },
];
const rooms = [
    { value: 'gallery', label: 'Gallery/Patio' },
    { value: 'lab', label: 'Design Lab' },
    { value: 'floor-2', label: 'Second floor' },
];
</script>
<template>
    <main class="bg-background text-foreground min-h-screen p-8">
        <h1 class="mb-4 text-lg font-medium">Focus ring</h1>
        <div
            v-if="!dialog"
            class="bg-card grid max-w-xl gap-4 rounded-lg border p-6"
        >
            <label class="grid gap-2 text-sm"
                >Name
                <Input id="name" v-model="name" placeholder="Ada Lovelace"
            /></label>
            <label class="grid gap-2 text-sm"
                >Name (invalid)
                <Input
                    id="name-bad"
                    v-model="name"
                    invalid
                    placeholder="Ada Lovelace"
            /></label>
            <div class="grid gap-2 text-sm">
                <span id="plan-label">Plan</span
                ><Select
                    id="plan"
                    v-model="plan"
                    :options="options"
                    placeholder="Pick a plan"
                    aria-labelledby="plan-label"
                />
            </div>
            <div class="grid gap-2 text-sm">
                <span id="plan-bad-label">Plan (invalid)</span
                ><Select
                    id="plan-bad"
                    v-model="plan"
                    :options="options"
                    invalid
                    placeholder="Pick a plan"
                    aria-labelledby="plan-bad-label"
                />
            </div>
            <div class="grid gap-2 text-sm">
                <label for="room">Room</label
                ><InputSelect
                    id="room"
                    v-model="room"
                    :options="rooms"
                    placeholder="Search a room or floor"
                />
            </div>
            <label class="grid gap-2 text-sm"
                >Notes <Textarea id="notes" v-model="notes"
            /></label>
            <label class="grid gap-2 text-sm"
                >Notes (invalid)
                <Textarea id="notes-bad" v-model="notes" invalid
            /></label>
            <InputNumber id="qty" name="qty" label="Quantity" />
            <InputNumber
                id="qty-bad"
                name="qty-bad"
                label="Quantity (invalid)"
                error="Enter a number."
            />
        </div>
        <template v-else>
            <div class="grid max-w-xl gap-3">
                <p v-for="n in 6" :key="n" class="text-sm">
                    Letter for C{{ n + 10 }}, logged at the desk.
                </p>
            </div>
            <div class="fixed inset-0 bg-black/40" />
            <div
                role="dialog"
                aria-labelledby="directions-title"
                class="bg-card fixed top-40 left-1/2 grid w-[min(36rem,90vw)] -translate-x-1/2 gap-4 rounded-lg border p-6 shadow-(--kit-elevation-5)"
            >
                <div>
                    <h2 id="directions-title" class="text-lg font-semibold">
                        Directions
                    </h2>
                    <p class="text-muted-foreground text-sm">
                        Pick a room or a floor to see how to get there.
                    </p>
                </div>
                <InputSelect
                    id="room"
                    v-model="room"
                    :options="rooms"
                    placeholder="Search a room or floor"
                    aria-label="Room or floor"
                />
                <Select
                    id="plan"
                    v-model="plan"
                    :options="options"
                    placeholder="Pick a plan"
                    aria-label="Plan"
                />
                <Input
                    id="name"
                    v-model="name"
                    placeholder="Who is it for?"
                    aria-label="Name"
                />
            </div>
        </template>
    </main>
</template>
