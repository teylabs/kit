<script setup lang="ts">
/*
 * An inline error that belongs to no input: a stale save's `lock_version` line, a row action's refusal, a refund that failed. One line of text in the
 * destructive text tone (`text-destructive-text`, 4.5:1 on every kit surface), `role="alert"` so it is announced when it appears, and `data-form-error`.
 * The text is `message`, or the default slot. Nothing renders while both are empty, so `<FormError :message="form.errors.lock_version" />` can sit in place.
 * A field's own error is the Field's (`:error`); a longer message with a title or actions is an Alert. FormActions draws its form error line with it.
 */
defineProps<{ message?: string | null }>();
</script>
<template>
    <p
        v-if="message || $slots.default"
        role="alert"
        class="text-destructive-text text-sm"
        data-form-error
    >
        <slot>{{ message }}</slot>
    </p>
</template>
