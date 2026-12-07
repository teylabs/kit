<script setup lang="ts">
import { computed } from 'vue';
import SettingBlocker from './SettingBlocker.vue';
import SettingSuggestion from './SettingSuggestion.vue';
import type { SettingFixItem } from './types';

// Blockers and suggestions where they apply, from a ViewModel's Blockers::for / Suggestions::for (a keyed object or a list): blockers first, as alerts,
// then suggestions as quiet lines. Nothing when there are none.
const props = defineProps<{
    items: Record<string, SettingFixItem> | SettingFixItem[];
}>();
const list = computed(() => Object.values(props.items));
const blockers = computed(() =>
    list.value.filter((item) => item.level === 'blocker'),
);
const suggestions = computed(() =>
    list.value.filter((item) => item.level === 'suggestion'),
);
</script>
<template>
    <div v-if="list.length" class="grid gap-3" data-setting-blockers>
        <SettingBlocker
            v-for="item in blockers"
            :key="item.key"
            :blocker="item"
        />
        <SettingSuggestion
            v-for="item in suggestions"
            :key="item.key"
            :suggestion="item"
        />
    </div>
</template>
