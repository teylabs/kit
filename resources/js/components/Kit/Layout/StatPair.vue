<script setup lang="ts">
/*
 * A side summary card's figures (docs/widgets.md, "Summary cards"): up to two stats side by side, each a muted label, the number large, and an optional
 * comparison line under it ("3 by now last week"). Counts only; more than two belongs in a report, not a dashboard card.
 *
 * A value never wraps, so a formatted amount ("$2,450.00 CAD") is passed as is and never sized by the app. The list is a size container: the value is
 * text-2xl from 24rem of StatPair's own width, text-xl from 20rem and text-lg below. Each stat is a flex item at least as wide as its value (the label and
 * comparison line wrap and add nothing to that width), so when the two values can't sit side by side at that size, the pair stacks into one column.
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
    <dl class="@container m-0 flex flex-wrap gap-3" data-stat-pair>
        <div
            v-for="s in stats.slice(0, 2)"
            :key="s.key"
            class="grid flex-1 basis-0 content-start gap-0.5"
            :data-stat="s.key"
        >
            <dt class="text-muted-foreground text-xs contain-inline-size">
                {{ s.label }}
            </dt>
            <dd
                class="m-0 text-lg font-semibold whitespace-nowrap tabular-nums @xs:text-xl @sm:text-2xl"
                data-stat-value
            >
                {{ s.value }}
            </dd>
            <dd
                v-if="s.compare"
                class="text-muted-foreground m-0 text-xs contain-inline-size"
            >
                {{ s.compare }}
            </dd>
        </div>
    </dl>
</template>
