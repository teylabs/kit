<script setup lang="ts">
import { reactive } from 'vue';
import Field from '@/components/Kit/Form/Field.vue';
import InputMoney from '@/components/Kit/Form/InputMoney.vue';

// InputMoney, for run.mjs (?input-money): a line row named by aria-label, one in a Field with a hidden label, a signed credit, a yen amount (no minor unit),
// a required one (`:empty="0"`) and one submitted by name. `window.money()` reads the models (null kept apart from 0), `window.setMoney(next)` stands in for
// a new value from outside, and `window.moneyEvents` lists each update:modelValue as `key:value`.
document.documentElement.lang = 'en-US';
const models = reactive<Record<string, number | null>>({ line: 1250, field: null, credit: null, yen: null, required: 0, posted: 4999 });
const events: string[] = [];
const w = window as unknown as { money: () => string; setMoney: (next: Record<string, number | null>) => void; moneyEvents: string[] };
w.money = () => JSON.stringify(models);
w.setMoney = (next) => Object.assign(models, next);
w.moneyEvents = events;
const set = (key: string, value: number | null) => {
    events.push(`${key}:${value}`);
    models[key] = value;
};
const posted = (event: Event) => {
    (event.target as HTMLFormElement).dataset.posted = JSON.stringify(Object.fromEntries(new FormData(event.target as HTMLFormElement)));
};
</script>
<template>
    <main class="bg-background text-foreground grid max-w-xl gap-4 p-4">
        <h1>Money</h1>
        <form id="money" class="grid gap-4" @submit.prevent="posted">
            <div class="flex items-center gap-2" data-row>
                <span class="flex-1">Design work</span>
                <InputMoney class="w-32" aria-label="Amount for Design work" currency="CAD" :model-value="models.line" data-money="line" @update:model-value="set('line', $event)" />
            </div>
            <Field id="deposit" label="Deposit" label-hidden>
                <InputMoney id="deposit" currency="CAD" :model-value="models.field" data-money="field" @update:model-value="set('field', $event)" />
            </Field>
            <InputMoney aria-label="Credit" currency="CAD" signed :model-value="models.credit" data-money="credit" @update:model-value="set('credit', $event)" />
            <InputMoney aria-label="Yen" currency="JPY" :model-value="models.yen" data-money="yen" @update:model-value="set('yen', $event)" />
            <InputMoney aria-label="Required" currency="CAD" :empty="0" :model-value="models.required" data-money="required" @update:model-value="set('required', $event)" />
            <InputMoney aria-label="Posted" currency="CAD" name="total" :model-value="models.posted" data-money="posted" @update:model-value="set('posted', $event)" />
            <button type="submit">Save</button>
        </form>
    </main>
</template>
