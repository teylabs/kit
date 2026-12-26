<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { ModalLink } from '@inertiaui/modal-vue';

// A record's show page (history-modal.html): its title as the server last saved it, its Edit modal (in place, and `navigate`, at its own address) and a link to the list.
// The list (`list`) links to the record and opens New record the same two ways, and by a plain visit to its address: its save redirects to the record it creates.
defineProps<{ title: string; list?: boolean }>();
</script>
<template>
    <h1 v-if="list" data-page="list">Records</h1>
    <h1 v-else data-page="record">Record</h1>
    <p data-title>{{ title }}</p>
    <!-- Keyed by the title, as a table's row is by its version: a save that changes it replaces the links, so the opener of the Edit modal is a new element. -->
    <div v-if="!list" :key="title">
        <!-- A hidden copy first (a phone menu's), which focus must never be sent to. -->
        <a href="/@acme/records/1/edit" class="hidden" data-hidden-copy>Edit record</a>
        <ModalLink href="/@acme/records/1/edit">Edit record</ModalLink>
        <ModalLink href="/@acme/records/1/edit" navigate>Edit record at its address</ModalLink>
    </div>
    <template v-else>
        <Link href="/@acme/records/1" data-to-record>Open record</Link>
        <ModalLink href="/@acme/records/new">New record</ModalLink>
        <ModalLink href="/@acme/records/new" navigate>New record at its address</ModalLink>
        <Link href="/@acme/records/new">New record by a visit</Link>
    </template>
</template>
