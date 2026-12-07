<script setup lang="ts">
/*
 * A side summary card's figures (docs/widgets.md, "Summary cards"): up to two stats side by side, each a muted label, the number large, and an optional
 * comparison line under it ("3 by now last week"). Counts only; more than two belongs in a report, not a dashboard card.
 */
defineProps<{
    stats: {
        key: string;
        label: string;
        value: string | number;
        compare?: string | null;
    }[];
}>();
</script>
<template>
    <dl class="m-0 grid grid-cols-2 gap-3" data-stat-pair>
        <div
            v-for="s in stats.slice(0, 2)"
            :key="s.key"
            class="grid gap-0.5"
            :data-stat="s.key"
        >
            <dt class="text-muted-foreground text-xs">{{ s.label }}</dt>
            <dd class="m-0 text-2xl font-semibold tabular-nums">
                {{ s.value }}
            </dd>
            <dd v-if="s.compare" class="text-muted-foreground m-0 text-xs">
                {{ s.compare }}
            </dd>
        </div>
    </dl>
</template>
