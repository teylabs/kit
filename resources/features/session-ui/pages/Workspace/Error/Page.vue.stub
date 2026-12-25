<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { SearchX } from '@lucide/vue';
import { ActionGroup, Button, EmptyState, Page } from '@kit/ui';
import { computed, inject, type Ref } from 'vue';
const props = defineProps<Tey.Kit.Features.SessionUi.ViewModels.ErrorViewModel>();
// The title is the page's one h1. In the app shell <Page> draws it (the layout's title); in a GuestShell given the title it is the shell's. Anywhere else
// (a guest's error outside the app shell: the PublicShell, a bare GuestShell, a host's own layout) the page draws it, and tells <Page> not to (in the PublicShell
// <Page> would draw one too).
const inShell = inject('kit.shell', false);
const shellTitled = inject<Ref<boolean> | null>('kit.shell.titled', null);
const ownHeading = computed(() => !inShell && !shellTitled?.value);
// A PublicShell with `padded` off (a branded site whose pages set their own spacing) hands its top padding over, so the heading keeps its gap under the header.
const publicTop = inject<Ref<string | null> | null>('kit.public.top', null);
const top = computed(() => publicTop?.value ?? undefined);
// A guest (no app shell) can't use "your workspaces" yet: they are offered signing in, and the home page (the server's `home_url`, the public home). Where
// a refusal could tell a guest that a page exists (401, 403) the copy says only that it may not, or may need signing in; a 404 says the page isn't there
// (the server's message), and any other status keeps the server's message too. An expired page (419) offers its reload first, to a guest too.
const shell = computed(() => (usePage().props.shell ?? {}) as { kind?: string; links?: { sign_in?: string } });
const guest = computed(() => !inShell && shell.value.kind !== 'app');
const hides = computed(() => guest.value && [401, 403].includes(props.status));
const message = computed(() => (hides.value ? 'This page may not exist, or you may need to sign in to see it.' : props.message));
const primary = computed(() => (guest.value && props.status !== 419 ? { href: shell.value.links?.sign_in ?? '/login', label: 'Sign in' } : { href: props.recovery_url, label: props.recovery_label }));
const heading = computed(() => (props.status === 404 ? 'We can’t find this page' : props.status === 419 ? 'This page expired' : 'This is unavailable'));
</script>
<template>
    <Page xs :class="top" :heading="!ownHeading">
        <h1 v-if="ownHeading" class="font-display text-3xl font-(weight:--font-display-weight) tracking-tight" data-error-heading>{{ title }}</h1>
        <EmptyState :title="heading" :level="2" :icon="SearchX" data-error-state :data-error-guest="guest || undefined">
            <p role="alert">{{ message }}</p>
            <template #action>
                <ActionGroup class="justify-center">
                    <Button :href="primary.href" data-error-recovery>{{ primary.label }}</Button>
                    <Button v-if="guest" :href="home_url ?? '/'" variant="ghost" data-error-home>Go to the home page</Button>
                </ActionGroup>
            </template>
        </EmptyState>
    </Page>
</template>
