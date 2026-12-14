<script setup lang="ts">
// ResourceTimeline's time arithmetic from the barrel, and a bar in the primary tone. Compiled by bin/typecheck-components.sh; never rendered.
import { minutesOf, timeOf, type TimelineEvent } from '@/components/Kit';

const later: string = timeOf(minutesOf('09:00') + 90);
const gala: TimelineEvent = { id: 'g', title: 'Gala', start: later, end: '24:00', resourceId: 'hall', tone: 'primary', extendedProps: {} };
</script>
<template>
    <span>{{ gala.title }}</span>
</template>
