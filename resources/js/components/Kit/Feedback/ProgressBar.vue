<script setup lang="ts">
import { computed, useId } from 'vue';

// How far a task that finishes has got (docs/text.md, ProgressBar): an upload, an import, an export. A label and the percentage on one line, a bar under
// them, read as one `role="progressbar"` named by the label. `value` is done so far out of `max` (100 by default); `null` is indeterminate, for a task that
// has started but can't say how far yet: no `aria-valuenow`, the whole track pulses (and holds still where motion is reduced), and the text is "Starting…".
// `value-text` words the amount, shown and read (default the rounded percentage, "40%"). Not for usage against a cap: that's Meter.
const props = withDefaults(
    defineProps<{
        value: number | null;
        max?: number;
        label: string;
        valueText?: string | null;
    }>(),
    { max: 100, valueText: null },
);
const id = useId();
const indeterminate = computed(() => props.value === null);
const fill = computed(() => {
    if (props.value === null || !(props.max > 0)) return 0;
    return Math.min(100, Math.max(0, (props.value / props.max) * 100));
});
// ARIA keeps aria-valuenow within [0, max].
const now = computed(() =>
    props.value === null
        ? undefined
        : Math.min(Math.max(props.value, 0), props.max),
);
const text = computed(
    () =>
        props.valueText ??
        (indeterminate.value ? 'Starting…' : `${Math.floor(fill.value)}%`),
);
const state = computed(() =>
    indeterminate.value
        ? 'indeterminate'
        : fill.value >= 100
          ? 'done'
          : 'running',
);
</script>
<template>
    <div
        role="progressbar"
        :aria-labelledby="`${id}-label`"
        aria-valuemin="0"
        :aria-valuemax="max"
        :aria-valuenow="now"
        :aria-valuetext="text"
        :aria-busy="state === 'done' ? undefined : 'true'"
        class="grid gap-1.5"
        :data-state="state"
        data-progress
    >
        <div class="flex items-baseline justify-between gap-3 text-sm">
            <span :id="`${id}-label`" class="min-w-0 truncate font-medium">{{
                label
            }}</span>
            <span
                class="text-muted-foreground shrink-0 tabular-nums"
                aria-hidden="true"
                data-progress-value
                >{{ text }}</span
            >
        </div>
        <div class="bg-muted h-2 overflow-hidden rounded-full">
            <div
                v-if="indeterminate"
                class="bg-primary/60 h-full w-full rounded-full motion-safe:animate-pulse"
                data-progress-fill
            />
            <div
                v-else
                class="bg-primary h-full w-(--kit-progress-fill) rounded-full transition-[width] duration-300 motion-reduce:transition-none"
                :style="{ '--kit-progress-fill': `${fill}%` }"
                data-progress-fill
            />
        </div>
    </div>
</template>
