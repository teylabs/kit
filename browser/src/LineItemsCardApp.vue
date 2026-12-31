<script setup lang="ts">
import FormCard from '@/components/Kit/Form/FormCard.vue';
import Section from '@/components/Kit/Form/Section.vue';
import DetailSection from '@/components/Kit/Layout/DetailSection.vue';
import LineItems from '@/components/Kit/Table/LineItems.vue';

// LineItems on a card for run.mjs (?line-items-card, `=dark` for the dark tokens): the same lines in a Form/Section, a FormCard and a DetailSection, whose
// sticky first column (header and rows) must paint the card's colour, not the page ground under it.
if (new URLSearchParams(window.location.search).get('line-items-card') === 'dark') document.documentElement.classList.add('dark');
const columns = [
    { key: 'item', label: 'Item' },
    { key: 'description', label: 'Description' },
    { key: 'quantity', label: 'Qty', kind: 'number' as const },
    { key: 'amount', label: 'Amount', kind: 'money' as const },
];
const rows = [
    { item: 'Demolition', description: 'Remove old cabinets', quantity: 6, amount: '$510.00' },
    { item: 'Cabinets', description: 'Shaker, white, 8 units', quantity: 8, amount: '$2,480.00' },
];
</script>
<template>
    <main class="bg-background text-foreground grid max-w-3xl gap-6 p-4">
        <h1 class="text-xl font-semibold">Estimate 88</h1>
        <Section title="Lines" data-card="section">
            <LineItems :columns="columns" :rows="rows" caption="Lines in a Section" caption-hidden />
        </Section>
        <FormCard title="Lines" :cancel="false" data-card="form-card">
            <LineItems :columns="columns" :rows="rows" caption="Lines in a FormCard" caption-hidden />
        </FormCard>
        <DetailSection title="Lines" data-card="detail-section">
            <LineItems :columns="columns" :rows="rows" caption="Lines in a DetailSection" caption-hidden />
        </DetailSection>
    </main>
</template>
