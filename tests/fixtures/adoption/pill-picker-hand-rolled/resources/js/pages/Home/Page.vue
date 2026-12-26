<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import TradePillPicker from '../../components/TradePillPicker.vue';
defineProps<{ trades: { value: string; label: string }[] }>();
const form = useForm({ trade: null as string | null });
</script>
<template>
    <form @submit.prevent="form.post('/quotes/start')">
        <TradePillPicker :trades="trades" :chosen="form.trade" @choose="form.trade = $event" />
        <button type="submit">Get a quote</button>
    </form>
</template>
