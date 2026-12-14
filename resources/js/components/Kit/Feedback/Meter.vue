<script setup lang="ts">
import { computed, useId } from 'vue';
import { TONE_DOT, toneOf } from './tones';

// A measured amount against a cap (docs/text.md, Meter): usage of a plan ("12 of 50 jobs"), storage, a quota. A label and the amount on one line, a bar under
// them, read as one `role="meter"` named by the label. `max` defaults to 100; a value past it fills the bar, reads as the cap in
// aria-valuenow, and is still told as it is in the value text. `tone` is a kit tone
// name (a nearly full plan in warning, an exceeded one in danger); without one the bar is the primary colour. `value-text` words the amount, both shown
// and read (default "12 of 50"). Not a progress bar for a task that finishes: that's ProgressBar, and BusyIndicator is for waiting.
const props = withDefaults(
    defineProps<{
        value: number;
        max?: number;
        label: string;
        tone?: string | null;
        valueText?: string | null;
    }>(),
    { max: 100, tone: null, valueText: null },
);
const id = useId();
const fill = computed(() => {
    if (!(props.max > 0)) return 0;
    return Math.min(100, Math.max(0, (props.value / props.max) * 100));
});
// ARIA keeps aria-valuenow within [0, max]: a value past the cap is exposed as the cap, and its real amount is in the value text.
const shown = computed(() => Math.min(Math.max(props.value, 0), props.max));
const text = computed(
    () => props.valueText ?? `${props.value} of ${props.max}`,
);
const bar = computed(() =>
    props.tone ? TONE_DOT[toneOf(props.tone)] : 'bg-primary',
);
</script>
<template>
    <div
        role="meter"
        :aria-labelledby="`${id}-label`"
        :aria-valuenow="shown"
        aria-valuemin="0"
        :aria-valuemax="max"
        :aria-valuetext="text"
        class="grid gap-1.5"
        data-meter
    >
        <div class="flex items-baseline justify-between gap-3 text-sm">
            <span :id="`${id}-label`" class="min-w-0 truncate font-medium">{{
                label
            }}</span>
            <span
                class="text-muted-foreground shrink-0 tabular-nums"
                aria-hidden="true"
                data-meter-value
                >{{ text }}</span
            >
        </div>
        <div class="bg-muted h-2 overflow-hidden rounded-full">
            <div
                :class="[bar, 'h-full w-(--kit-meter-fill) rounded-full']"
                :style="{ '--kit-meter-fill': `${fill}%` }"
                data-meter-fill
            />
        </div>
    </div>
</template>
