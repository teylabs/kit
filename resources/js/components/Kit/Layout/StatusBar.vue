<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { computed } from 'vue';
import ColourDot from '@/components/Kit/Feedback/ColourDot.vue';
import { TONE_DOT, toneOf } from '@/components/Kit/Feedback/tones';

/*
 * A side summary card's body (docs/widgets.md, "Summary cards"): a stacked bar of counts by status, then a legend of links, one per status, each with its dot,
 * label and count in ink. Every item counts in exactly one segment. The bar is decorative; the legend carries the numbers. A zero segment draws no bar piece.
 */
const props = defineProps<{
    segments: {
        key: string;
        label: string;
        count: number;
        tone?: string | null;
        url?: string | null;
    }[];
}>();
const total = computed(() =>
    props.segments.reduce((sum, s) => sum + Math.max(0, s.count), 0),
);
</script>
<template>
    <div class="grid gap-3" data-status-bar>
        <div
            class="bg-muted flex h-3 w-full gap-0.5 overflow-hidden rounded-full"
            aria-hidden="true"
        >
            <span
                v-for="s in segments.filter((s) => s.count > 0)"
                :key="s.key"
                :class="['h-full w-(--share)', TONE_DOT[toneOf(s.tone)]]"
                :style="{ '--share': `${(s.count / total) * 100}%` }"
                data-status-bar-piece
            />
        </div>
        <ul class="m-0 flex list-none flex-wrap gap-x-3 gap-y-2 p-0 text-xs">
            <li v-for="s in segments" :key="s.key">
                <component
                    :is="s.url ? Link : 'span'"
                    :href="s.url ?? undefined"
                    class="text-muted-foreground inline-flex items-center gap-1.5 rounded-sm whitespace-nowrap"
                    :class="
                        s.url &&
                        'hover:text-foreground focus-visible:outline-ring underline-offset-2 hover:underline focus-visible:outline-2 focus-visible:outline-offset-2'
                    "
                    data-status-bar-legend
                >
                    <ColourDot :tone="s.tone" />{{ s.label }}
                    <strong
                        class="text-foreground font-semibold tabular-nums"
                        >{{ s.count }}</strong
                    >
                </component>
            </li>
        </ul>
    </div>
</template>
