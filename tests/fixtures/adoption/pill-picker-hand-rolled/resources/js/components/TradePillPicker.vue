<script setup lang="ts">
// A public home's own trade picker, trimmed from the hand-rolled shape it replaces: a wrap of rounded buttons, the chosen one pressed and filled.
defineProps<{ trades: { value: string; label: string }[]; chosen: string | null }>();
const emit = defineEmits<{ choose: [value: string] }>();
</script>
<template>
    <div class="flex flex-wrap gap-2">
        <button v-for="trade in trades" :key="trade.value" type="button" :aria-pressed="chosen === trade.value" class="rounded-full border px-3 py-1 text-sm aria-pressed:bg-primary aria-pressed:text-primary-foreground" @click="emit('choose', trade.value)">{{ trade.label }}</button>
    </div>
</template>
