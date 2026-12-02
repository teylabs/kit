<script setup lang="ts">
import { ref } from 'vue';
import InputCalendarDate from '@/components/Kit/Form/InputCalendarDate.vue';
import InputDate from '@/components/Kit/Form/InputDate.vue';
import InputDateRange from '@/components/Kit/Form/InputDateRange.vue';

// InputDate's and InputDateRange's `format` (month names in the locale's date-style order) for run.mjs (?date-format, &lang=<locale> on <html lang>, en-GB by
// default, which viewerLocale reads): typed by keyboard, read for the visible text and the hidden ISO value, and reset.
const query = new URLSearchParams(window.location.search);
document.documentElement.lang = query.get('lang') ?? 'en-GB';
const canonical = ref('');
</script>
<template>
    <main class="bg-background text-foreground grid max-w-md gap-4 p-4">
        <h1>Date format</h1>
        <form id="date-format" class="grid gap-4" @submit.prevent>
            <InputDate name="starts" label="Starts" format="short" data-format="short" @canonical="canonical = $event" />
            <InputDate name="renews" label="Renews" format="long" default-value="2026-01-10" data-format="long" />
            <InputDate name="due" label="Due date" default-value="2026-10-01" data-format="numeric" />
            <InputCalendarDate id="loss_date" label="Loss date" format="short" default-value="2026-10-01" data-format="calendar" />
            <InputDateRange name="stay" label="Stay" format="short" :default-value="{ start: '2026-10-01', end: '2027-01-10' }" data-format="range" />
            <button type="reset">Reset</button>
        </form>
        <p data-canonical>{{ canonical }}</p>
    </main>
</template>
