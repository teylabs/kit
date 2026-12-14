<script setup lang="ts">
// InputMoney on a cents column (number), a nullable one and in a Field with a hidden label. Compiled by bin/typecheck-components.sh; never rendered.
import { reactive } from 'vue';
import { Field, InputMoney } from '@/components/Kit';

const line = reactive<{ amount_cents: number; deposit_cents: number | null }>({ amount_cents: 0, deposit_cents: null });
</script>
<template>
    <InputMoney v-model="line.deposit_cents" aria-label="Deposit" currency="CAD" />
    <InputMoney :model-value="line.amount_cents" :empty="0" aria-label="Amount" currency="CAD" signed @update:model-value="line.amount_cents = $event ?? 0" />
    <Field id="total" label="Total" label-hidden>
        <InputMoney id="total" v-model="line.deposit_cents" name="total_cents" locale="fr-CA" currency="EUR" />
    </Field>
</template>
