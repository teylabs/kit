<script setup lang="ts">
// SlotField's For bound as a number and as a text input's string, each written back as its own type. Compiled by bin/typecheck-components.sh; never rendered.
import { ref } from 'vue';
import SlotField from '@/components/Kit/Form/SlotField.vue';

const from = ref('11:00');
const minutes = ref(60);
const typed = ref('90');
const flag = ref(true);
</script>
<template>
    <SlotField v-model:from="from" v-model:for="minutes" day-starts="08:00" day-ends="20:00" label="When" />
    <SlotField v-model:from="from" v-model:for="typed" day-starts="08:00" day-ends="20:00" label="When" @update:for="(v: string) => (typed = v.trim())" />
    <!-- @vue-expect-error For is minutes, a number or a numeric string -->
    <SlotField v-model:from="from" v-model:for="flag" day-starts="08:00" day-ends="20:00" label="When" />
</template>
