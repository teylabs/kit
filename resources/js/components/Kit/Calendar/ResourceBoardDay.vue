<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import Badge from '@/components/Kit/Feedback/Badge.vue';
import ColourDot from '@/components/Kit/Feedback/ColourDot.vue';
import type { BoardDay } from './resourceBoard';

// A day's column heading, as ResourceBoard and ResourceWeek draw it: the weekday (semibold today, with a Today badge), the date, and Day off with its
// reason for a screen reader. With `href` the date links to that day's own view, named in full ("Thu Dec 17"). In a heading under 3.5rem wide (a week
// in a dashboard column), where the badge would be cut to "Tod…", today shows the badge's dot instead, still named Today.
defineProps<{ day: BoardDay; href?: string | null }>();
</script>

<template>
    <span class="@container block">
        <span class="flex flex-wrap items-center gap-x-2 gap-y-1">
            <span :class="['text-foreground', day.today && 'font-semibold']">{{
                day.weekday
            }}</span>
            <template v-if="day.today">
                <span class="inline-flex @max-[3.5rem]:hidden"
                    ><Badge tone="info" data-board-today>Today</Badge></span
                >
                <span
                    class="inline-flex @min-[3.5rem]:hidden"
                    data-board-today-dot
                    ><ColourDot tone="info" /><span class="sr-only"
                        >Today</span
                    ></span
                >
            </template>
        </span>
    </span>
    <Link
        v-if="href"
        :href="href"
        class="text-link focus-visible:outline-ring block rounded-sm font-normal underline-offset-2 hover:underline focus-visible:outline-2 focus-visible:outline-offset-2"
        data-board-day-link
        ><span class="sr-only">{{ day.weekday }} </span>{{ day.label }}</Link
    >
    <span v-else class="block font-normal">{{ day.label }}</span>
    <span v-if="day.off" class="block text-xs font-normal" data-board-day-off
        >Day off<span class="sr-only">: {{ day.off }}</span></span
    >
</template>
