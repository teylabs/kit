<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { Field, FormCard, InputNumber, InputTime, SlotField } from '@/components/Kit';
const props = defineProps<{ opens: string; closes: string; taken: { start: string; end: string; label: string }[]; from: string }>();
const form = useForm({ from: props.from, minutes: 60 });
</script>
<template>
    <FormCard title="Book the room" @submit="form.post('/bookings')">
        <Field id="from" label="From" name="from"><InputTime id="from" v-model="form.from" /></Field>
        <Field id="minutes" label="For" name="minutes"><InputNumber id="minutes" v-model="form.minutes" /></Field>
        <Field id="slot" label="When"><SlotField v-model:from="form.from" v-model:for="form.minutes" :day-starts="opens" :day-ends="closes" :taken="taken" /></Field>
    </FormCard>
</template>
