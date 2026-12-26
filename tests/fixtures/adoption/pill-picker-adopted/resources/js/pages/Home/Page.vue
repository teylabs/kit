<script setup lang="ts">
import { Form } from '@inertiajs/vue3';
import { ref } from 'vue';
import { Field, RadioCardGroup } from '@/components/Kit';
defineProps<{ trades: { value: string; label: string }[] }>();
const trade = ref<string | number | null>(null);
</script>
<template>
    <Form action="/quotes/start" method="post">
        <Field id="trade" label="Your trade" name="trade">
            <RadioCardGroup id="trade" v-model="trade" name="trade" variant="pills" :options="trades" />
        </Field>
        <button type="submit">Get a quote</button>
    </Form>
</template>
