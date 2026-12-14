<script setup lang="ts">
import { Form } from '@inertiajs/vue3';
defineProps<{ startedAt: string }>();
</script>
<template>
    <Form action="/contact" method="post">
        <label for="message">Message</label>
        <textarea id="message" name="message"></textarea>
        <div class="sr-only" aria-hidden="true">
            <label for="company">Company</label>
            <input id="company" type="text" name="company" tabindex="-1" autocomplete="off">
        </div>
        <input type="hidden" name="started_at" :value="startedAt">
        <button type="submit">Send</button>
    </Form>
</template>
