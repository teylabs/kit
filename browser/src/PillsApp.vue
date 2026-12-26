<script setup lang="ts">
import { ref } from 'vue';
import Field from '@/components/Kit/Form/Field.vue';
import RadioCardGroup, { type RadioCardOption } from '@/components/Kit/Form/RadioCardGroup.vue';
import HeaderActions from '@/components/Kit/Action/HeaderActions.vue';
import Button from '@/components/Kit/Form/Button.vue';

// RadioCardGroup variant="pills" and the primary hover, for run.mjs: ?pills in light, ?pills&dark under .dark. A trade picker in a Field inside a form whose
// submit shows its FormData (Plumbing chosen, Roofing disabled), then HeaderActions' filled primary ("Invite member") and the kit Button's primary (on the host's shadcn button) on the kit's own tokens and in a section
// with a light primary (#2f73c4) that sets --primary-hover (#245a9b). Non-modal, so axe checks contrast. Invented labels.
if (new URLSearchParams(window.location.search).has('dark')) document.documentElement.classList.add('dark');
const trade = ref<string | number | null>('plumbing');
const trades: RadioCardOption[] = ['Plumbing', 'Electrical', 'Roofing', 'Landscaping', 'Painting', 'Carpentry', 'Heating & cooling', 'Flooring'].map((label) => ({
    value: label.toLowerCase().replace(/[^a-z]+/g, '-'),
    label,
    disabled: label === 'Roofing',
    description: label === 'Electrical' ? 'Licensed electricians only' : undefined,
}));
const submitted = ref('');
function submit(event: Event) {
    submitted.value = JSON.stringify(Object.fromEntries(new FormData(event.target as HTMLFormElement)));
}
const actions = [
    { key: 'invite', label: 'Invite member', url: '/people/invite', method: 'get', destructive: false, confirm: null },
    { key: 'export', label: 'Export', url: '/people/export', method: 'get', destructive: false, confirm: null },
    { key: 'roles', label: 'Roles', url: '/people/roles', method: 'get', destructive: false, confirm: null },
    { key: 'audit', label: 'Audit log', url: '/people/audit', method: 'get', destructive: false, confirm: null },
];
</script>
<template>
    <main class="grid min-h-screen content-start gap-8 bg-background p-6 text-foreground">
        <h1 class="text-lg font-medium">Find a pro</h1>
        <form class="grid max-w-2xl gap-4" data-pills-form @submit.prevent="submit">
            <Field id="trade" label="Your trade" name="trade" description="Pick the closest match">
                <RadioCardGroup id="trade" v-model="trade" name="trade" variant="pills" :options="trades" data-pills />
            </Field>
            <button type="submit" class="justify-self-start rounded-md border px-3 py-1.5 text-sm" data-pills-submit>Continue</button>
            <output data-pills-value>{{ submitted }}</output>
        </form>
        <section class="grid gap-2" data-hover="kit"><h2 class="text-sm font-medium">Kit tokens</h2><HeaderActions :actions="actions" /><Button class="justify-self-start" data-kit-primary>Send invite</Button></section>
        <section class="grid gap-2 [--primary-hover:#245a9b] [--primary:#2f73c4] [--primary-foreground:#ffffff]" data-hover="light-primary"><h2 class="text-sm font-medium">A light primary with --primary-hover</h2><HeaderActions :actions="actions" /><Button class="justify-self-start" data-kit-primary>Send invite</Button></section>
        <section class="grid gap-2 [--primary:#2f73c4] [--primary-foreground:#ffffff]" data-hover="light-primary-unset"><h2 class="text-sm font-medium">A light primary without it</h2><HeaderActions :actions="actions" /><Button class="justify-self-start" data-kit-primary>Send invite</Button></section>
    </main>
</template>
