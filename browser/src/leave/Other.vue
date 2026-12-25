<script setup lang="ts">
import { Link } from '@inertiajs/vue3';

// `saved` is the record's title as the server last saved it (a show page); `tall` makes the page long enough to scroll.
defineProps<{ saved?: string; tall?: boolean }>();
</script>
<template>
    <h1 data-page="other">Other</h1>
    <p v-if="saved" data-saved>{{ saved }}</p>
    <Link href="/edit" data-to-edit>Edit</Link>
    <Link href="/editor" data-to-editor>Invoice editor</Link>
    <div v-if="tall" style="height: 3000px" />
</template>
