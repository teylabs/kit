<script setup lang="ts">
import { CircleCheck } from '@lucide/vue';
import type { Component } from 'vue';
import Alert from '@/components/Kit/Feedback/Alert.vue';
import EmptyState from '@/components/Kit/Feedback/EmptyState.vue';
import Button from '@/components/Kit/Form/Button.vue';

/*
 * A finished step as a page of its own: a thank-you after a public form, "request sent", "you're all set". One pattern (docs/done-state.md): EmptyState at
 * page size with a success tick and the page's h1, one line on what happens next, an optional info Alert for the one thing still to do (`notice`, e.g. "We've
 * sent you an email…"), and at most one way on, a secondary Button (`action`): nothing is left to do here, so nothing is filled. Utilities and tokens only.
 * The `notice` slot replaces the notice text; the `action` slot the action.
 */
withDefaults(
    defineProps<{
        title: string;
        body?: string | null;
        notice?: string | null;
        noticeIcon?: Component | null;
        action?: { label: string; href: string } | null;
        level?: 1 | 2;
    }>(),
    { body: null, notice: null, noticeIcon: null, action: null, level: 1 },
);
</script>
<template>
    <EmptyState
        :title="title"
        :icon="CircleCheck"
        :level="level"
        size="page"
        tone="success"
        data-done-state
    >
        <template v-if="body || notice || $slots.notice" #default>
            <div class="grid justify-items-center gap-5">
                <p v-if="body" class="m-0">{{ body }}</p>
                <Alert
                    v-if="notice || $slots.notice"
                    variant="info"
                    :icon="noticeIcon ?? true"
                    class="text-start text-sm"
                    data-done-state-notice
                    ><slot name="notice">{{ notice }}</slot></Alert
                >
            </div>
        </template>
        <template v-if="action || $slots.action" #action>
            <slot name="action"
                ><Button
                    v-if="action"
                    variant="secondary"
                    :href="action.href"
                    data-done-state-action
                    >{{ action.label }}</Button
                ></slot
            >
        </template>
    </EmptyState>
</template>
