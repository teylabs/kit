<script setup lang="ts">
// Input, Textarea, InputDate, InputCalendarDate and InputDateRange bound to a record's nullable columns with plain v-model. Compiled by bin/typecheck-components.sh; never rendered.
import { reactive } from 'vue';
import { Input, InputCalendarDate, InputDate, InputDateRange, Textarea, type NullableDateRange } from '@/components/Kit';

const form = reactive<{
    reference: string | null;
    terms: number | null;
    notes: string | null;
    issued: string | null;
    due: string | null;
    period: NullableDateRange | null;
    stay: NullableDateRange;
}>({ reference: null, terms: null, notes: null, issued: null, due: null, period: null, stay: { start: null, end: null } });
</script>
<template>
    <Input v-model="form.reference" />
    <Input v-model="form.terms" type="number" />
    <Textarea v-model="form.notes" />
    <InputDate v-model="form.issued" name="issued" label="Issued" />
    <InputCalendarDate id="due" v-model="form.due" label="Due" />
    <InputDateRange v-model="form.period" name="period" label="Period" />
    <InputDateRange v-model="form.stay" name="stay" label="Stay" />
</template>
