<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { ArrowUpRight } from '@lucide/vue';

/*
 * An inline text link (docs/text.md#textlink): in the ink tone and underlined at rest, as DataTable's and LineItems' `href` cells are, so it reads as a link
 * in a sentence or a description without the body-link blue. It keeps the surrounding text's size and weight. An Inertia Link by default; `external` is a
 * plain <a> in a new tab (`rel="noopener noreferrer"`) with the kit's new-tab arrow and "(opens in new tab)" for screen readers, as an Action's label has.
 */
withDefaults(defineProps<{ href: string; external?: boolean }>(), {
    external: false,
});
const linkClass =
    'text-foreground decoration-foreground/40 hover:decoration-foreground focus-visible:outline-ring rounded-sm underline underline-offset-4 focus-visible:outline-2 focus-visible:outline-offset-2';
</script>
<template>
    <a
        v-if="external"
        :href="href"
        target="_blank"
        rel="noopener noreferrer"
        :class="linkClass"
        data-text-link="external"
        ><slot /><ArrowUpRight
            class="ms-0.5 inline size-3.5 align-[-0.125em] opacity-70"
            aria-hidden="true"
            data-new-tab-arrow
        /><span class="sr-only"> (opens in new tab)</span></a
    >
    <Link v-else :href="href" :class="linkClass" data-text-link><slot /></Link>
</template>
