<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { SearchX } from '@lucide/vue';
import { ActionGroup, Button, EmptyState, Page } from '@kit/ui';
import { computed, inject, type Ref } from 'vue';
const props = defineProps<Tey.Kit.Features.SessionUi.ViewModels.ErrorViewModel>();
// The title is the page's one h1. In the app shell <Page> draws it (the layout's title); in a GuestShell given the title it is the shell's. Anywhere else
// (a guest's error outside the app shell: the PublicShell, a bare GuestShell, a host's own layout) nothing draws it, so the page does.
const inShell = inject('kit.shell', false);
const shellTitled = inject<Ref<boolean> | null>('kit.shell.titled', null);
const ownHeading = computed(() => !inShell && !shellTitled?.value);
// A guest (no app shell) can't use "your workspaces" yet: they are offered signing in, and the home page. Where the error could tell a guest that a page
// exists (401, 403, 404) the copy says only that it may not, or may need signing in; any other status keeps the server's message. An expired page (419)
// offers its reload first, to a guest too.
const shell = computed(() => (usePage().props.shell ?? {}) as { kind?: string; links?: { sign_in?: string; home?: string } });
const guest = computed(() => !inShell && shell.value.kind !== 'app');
const hides = computed(() => guest.value && [401, 403, 404].includes(props.status));
const message = computed(() => (hides.value ? 'This page may not exist, or you may need to sign in to see it.' : props.message));
const primary = computed(() => (guest.value && props.status !== 419 ? { href: shell.value.links?.sign_in ?? '/login', label: 'Sign in' } : { href: props.recovery_url, label: props.recovery_label }));
const heading = computed(() => (props.status === 404 ? 'We can’t show you this page' : props.status === 419 ? 'This page expired' : 'This is unavailable'));
</script>
<template>
    <Page xs>
        <h1 v-if="ownHeading" class="font-display text-3xl font-(weight:--font-display-weight) tracking-tight" data-error-heading>{{ title }}</h1>
        <EmptyState :title="heading" :level="2" :icon="SearchX" data-error-state :data-error-guest="guest || undefined">
            <p role="alert">{{ message }}</p>
            <template #action>
                <ActionGroup class="justify-center">
                    <Button :href="primary.href" data-error-recovery>{{ primary.label }}</Button>
                    <Button v-if="guest" :href="shell.links?.home ?? '/'" variant="ghost" data-error-home>Go to the home page</Button>
                </ActionGroup>
            </template>
        </EmptyState>
    </Page>
</template>
