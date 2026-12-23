<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { ModalLink } from '@inertiaui/modal-vue';

// A record's show page (history-modal.html): its title as the server last saved it, its Edit modal (in place, and `navigate`, at its own address) and a link to the list.
defineProps<{ title: string; list?: boolean }>();
</script>
<template>
    <h1 v-if="list" data-page="list">Records</h1>
    <h1 v-else data-page="record">Record</h1>
    <p data-title>{{ title }}</p>
    <template v-if="!list">
        <ModalLink href="/@acme/records/1/edit">Edit record</ModalLink>
        <ModalLink href="/@acme/records/1/edit" navigate>Edit record at its address</ModalLink>
    </template>
    <Link v-else href="/@acme/records/1" data-to-record>Open record</Link>
</template>
