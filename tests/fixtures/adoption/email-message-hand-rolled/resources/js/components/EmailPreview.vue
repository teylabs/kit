<script setup lang="ts">
import { format } from 'date-fns';

// The app's own email preview: a "Sends at" line, the subject and the email in a sandboxed frame, with no kit component.
defineProps<{ subject: string; html: string; sendsAt: string }>();
</script>
<template>
    <p class="text-sm">Sends at {{ format(new Date(sendsAt), 'PPpp') }}</p>
    <div class="rounded-md border p-4">
        <p class="font-semibold">{{ subject }}</p>
        <iframe :srcdoc="html" sandbox="" class="h-96 w-full" />
    </div>
</template>
