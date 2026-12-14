<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { InputTime } from '@/components/Kit';
import SlotSlice from '../../../components/SlotSlice.vue';
const props = defineProps<{ opens: string; closes: string; taken: { start: number; end: number; label: string }[]; from: string }>();
const form = useForm({ from: props.from, minutes: 60 });
</script>
<template>
    <form @submit.prevent="form.post('/bookings')">
        <InputTime v-model="form.from" />
        <SlotSlice :day-starts="opens" :day-ends="closes" :step="15" :taken="taken" :start="form.from" :minutes="form.minutes" @update="(at, m) => { form.from = at; form.minutes = m; }" />
    </form>
</template>
