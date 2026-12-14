<script setup lang="ts">
import { Form } from '@inertiajs/vue3';
import { Field, FormActions, Honeypot, Textarea } from '@/components/Kit';
defineProps<{ honeypot: Tey.Kit.Honeypot.HoneypotField }>();
</script>
<template>
    <Form action="/contact" method="post">
        <Field id="message" name="message" label="Message"><Textarea id="message" name="message" /></Field>
        <Honeypot :field="honeypot" />
        <FormActions submit-label="Send" />
    </Form>
</template>
