<script setup lang="ts">
// LineItems section rows and `hideBelow`, Composer's chat mode with `streaming` and `stop`, and ShellNotice with each kind of action. Compiled by
// bin/typecheck-components.sh; never rendered.
import { ref } from 'vue';
import Composer from '@/components/Kit/Form/Composer.vue';
import ShellNotice from '@/components/Kit/Layout/ShellNotice.vue';
import LineItems, { type LineItemsColumn, type LineItemsSection } from '@/components/Kit/Table/LineItems.vue';
import type { ShellNoticeTone } from '@kit/ui';

const columns: LineItemsColumn[] = [
    { key: 'item', label: 'Item' },
    { key: 'price', label: 'Unit price', kind: 'money', hideBelow: 'sm' },
    { key: 'amount', label: 'Amount', kind: 'money' },
];
const labour: LineItemsSection = { section: 'Labour', rows: [{ item: 'Install', price: '$85.00', amount: '$850.00' }] };
const draft = ref('');
const streaming = ref(false);
const tone: ShellNoticeTone = 'warning';
</script>
<template>
    <LineItems caption="Estimate" :columns="columns" :rows="[{ item: 'Site visit', price: '$0.00', amount: '$0.00' }, labour]" stack />
    <Composer v-model="draft" mode="chat" :streaming="streaming" stop-label="Stop reply" @submit="(text: string) => (draft = text)" @stop="streaming = false" />
    <ShellNotice :tone="tone" text="Test mode" :action="{ label: 'Settings', href: '/settings' }" />
    <ShellNotice text="Support session" :action="{ label: 'End session' }" @action="streaming = false" />
</template>
