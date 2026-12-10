<script setup lang="ts">
import { Field, InputTime } from '@/components/Kit';
defineProps<{ days: { day: string; opens: string; closes: string }[] }>();
</script>
<template>
    <fieldset>
        <legend>Opening hours</legend>
        <template v-for="row in days" :key="row.day">
            <Field :label="`${row.day} opens`"><InputTime v-model="row.opens" /></Field>
            <Field :label="`${row.day} closes`"><InputTime v-model="row.closes" /></Field>
        </template>
    </fieldset>
</template>
