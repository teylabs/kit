<script setup lang="ts">
// FormError with a message, a null or missing one (nothing renders), the default slot, and a caller's class and data attribute. Compiled by bin/typecheck-components.sh; never rendered.
import FormError from '@/components/Kit/Form/FormError.vue';

const errors: Record<string, string | undefined> = { lock_version: 'Someone else saved this event. Reload to see their changes.' };
</script>
<template>
    <FormError :message="errors.lock_version" />
    <FormError :message="null" />
    <FormError />
    <FormError message="The refund didn't go through." class="mt-2" data-refund-error />
    <FormError>Couldn't archive <strong>Beta Bot</strong>.</FormError>
</template>
