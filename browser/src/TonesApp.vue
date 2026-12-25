<script setup lang="ts">
import Badge from '@/components/Kit/Feedback/Badge.vue';
import ColourDot from '@/components/Kit/Feedback/ColourDot.vue';
import ToneLabel from '@/components/Kit/Feedback/ToneLabel.vue';
import { TONES } from '@/components/Kit/Feedback/tones';

// Every named tone as a Badge (plain and with a dot), a ToneLabel and a ColourDot, for run.mjs: ?tones in light, ?tones=dark under .dark. Non-modal, so axe checks contrast.
const query = new URLSearchParams(window.location.search);
if (query.get('tones') === 'dark') document.documentElement.classList.add('dark');
// `&host`: a host theme over kit.css, shadcn-vue's default tokens as a starter app's app.css declares them (they win over the kit's :where() defaults).
if (query.has('host')) {
    const style = document.createElement('style');
    style.textContent = ':root { --background: oklch(1 0 0); --foreground: oklch(0.145 0 0); --muted: oklch(0.97 0 0); --muted-foreground: oklch(0.556 0 0); --border: oklch(0.922 0 0); } .dark { --background: oklch(0.145 0 0); --foreground: oklch(0.985 0 0); --muted: oklch(0.269 0 0); --muted-foreground: oklch(0.708 0 0); --border: oklch(1 0 0 / 10%); }';
    document.head.append(style);
}
</script>
<template>
    <main class="bg-background text-foreground min-h-screen p-4">
        <h1>Tones</h1>
        <ul class="grid gap-2">
            <li v-for="tone in TONES" :key="tone" class="flex items-center gap-3" :data-row="tone">
                <Badge :tone="tone">{{ tone }}</Badge>
                <Badge :tone="tone" dot size="md">{{ tone }} with a dot</Badge>
                <ToneLabel :label="`${tone} label`" :tone="tone" />
                <ColourDot :tone="tone" />
            </li>
        </ul>
        <p>Archived <ColourDot tone="slate" label="Archived" data-labelled /></p>
        <Badge tone="not-a-tone" data-unknown>Unknown</Badge>
    </main>
</template>
