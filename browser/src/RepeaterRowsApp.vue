<script setup lang="ts">
import Field from '@/components/Kit/Form/Field.vue';
import Input from '@/components/Kit/Form/Input.vue';
import Repeater from '@/components/Kit/Form/Repeater.vue';

// Repeater rows beside their inputs (?repeater-rows), invented copy: a draggable input grid with move and remove buttons, one with its actions in a
// menu, and draggable cards. The grip and every row action are read against the rows' inputs.
const lines = [
    { id: 'l1', name: 'Site visit', hours: '2' },
    { id: 'l2', name: 'Report', hours: '5' },
    { id: 'l3', name: 'Review', hours: '1' },
];
</script>
<template>
    <main class="bg-background text-foreground grid min-h-screen max-w-2xl content-start gap-10 p-4 sm:p-8">
        <h1 class="text-lg font-medium">Appraisal work</h1>
        <section class="grid gap-4" data-case="grid">
            <h2 class="font-medium">Line items</h2>
            <Repeater name="lines" :rows="lines" :template="{ name: '', hours: '' }" :columns="['Task', 'Hours']" grid-class="@lg:grid-cols-[1fr_6rem_auto]" draggable item-label="Line" add-label="Add line" label="Line items">
                <template #row="{ row, name }">
                    <Field :id="`grid-name-${row.id}`" :name="name('name')" label="Task"><Input :id="`grid-name-${row.id}`" :name="name('name')" :model-value="row.name" /></Field>
                    <Field :id="`grid-hours-${row.id}`" :name="name('hours')" label="Hours"><Input :id="`grid-hours-${row.id}`" :name="name('hours')" :model-value="row.hours" /></Field>
                </template>
            </Repeater>
        </section>
        <section class="grid gap-4" data-case="menu">
            <h2 class="font-medium">Comparables</h2>
            <Repeater name="comparables" :rows="lines" :template="{ name: '', hours: '' }" :columns="['Address', 'Weight']" grid-class="@lg:grid-cols-[1fr_6rem_auto]" draggable actions-in-menu item-label="Comparable" add-label="Add comparable" label="Comparables">
                <template #row="{ row, name }">
                    <Field :id="`menu-name-${row.id}`" :name="name('name')" label="Address"><Input :id="`menu-name-${row.id}`" :name="name('name')" :model-value="row.name" /></Field>
                    <Field :id="`menu-hours-${row.id}`" :name="name('hours')" label="Weight"><Input :id="`menu-hours-${row.id}`" :name="name('hours')" :model-value="row.hours" /></Field>
                </template>
            </Repeater>
        </section>
        <section class="grid gap-4" data-case="cards">
            <h2 class="font-medium">Visits</h2>
            <Repeater name="visits" :rows="lines.slice(0, 2)" :template="{ name: '', hours: '' }" draggable item-label="Visit" add-label="Add visit" label="Visits">
                <template #row="{ row, name }">
                    <Field :id="`card-name-${row.id}`" :name="name('name')" label="Purpose"><Input :id="`card-name-${row.id}`" :name="name('name')" :model-value="row.name" /></Field>
                </template>
            </Repeater>
        </section>
    </main>
</template>
