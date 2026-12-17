<script setup lang="ts">
import type { Tone } from '@/components/Kit/Feedback/tones';
import { eventClass, type TimelineEvent } from './resourceTimeline';

/*
 * A legend's key for ResourceTimeline and ResourceWeek (docs/calendar.md › Legend): a small box drawn with a bar's own tone and variant classes, so a
 * held or hold swatch carries the bar's hatch. Decorative: the legend's text beside it names it.
 */
withDefaults(
    defineProps<{
        tone?: Tone | 'primary' | null;
        variant?: TimelineEvent['variant'];
    }>(),
    { tone: null, variant: null },
);
</script>

<template>
    <span
        :class="[
            'inline-block h-4 w-6 shrink-0 rounded-xs border align-middle',
            eventClass({ tone, variant }),
        ]"
        aria-hidden="true"
        :data-calendar-variant="variant ?? undefined"
        data-timeline-swatch
    />
</template>
