<script setup lang="ts">
import { Mail } from '@lucide/vue';
import DoneState from '@/components/Kit/Feedback/DoneState.vue';
import EmptyState from '@/components/Kit/Feedback/EmptyState.vue';

// DoneState (?done-state) for run.mjs: a thank-you with its next-step line, an email notice and the way home; `?done-state=plain` without the notice;
// `&dark` in dark mode. An ordinary EmptyState sits below, unchanged by the page size. Invented copy only.
const query = new URLSearchParams(window.location.search);
const plain = query.get('done-state') === 'plain';
if (query.has('dark')) document.documentElement.classList.add('dark');
</script>
<template>
    <main class="min-h-screen bg-background font-sans text-foreground">
        <div class="mx-auto max-w-xl">
            <DoneState
                title="Thanks for requesting early access."
                body="We'll be in touch personally to show you around."
                :notice="plain ? null : 'We’ve sent you an email to confirm your updates. Open the link in it to join the list.'"
                :notice-icon="Mail"
                :action="{ label: 'Back to the home page', href: '/' }"
            />
            <EmptyState :level="2" title="No notes yet" body="Notes you add show here." data-plain-empty />
        </div>
    </main>
</template>
