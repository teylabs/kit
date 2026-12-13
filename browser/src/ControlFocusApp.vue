<script setup lang="ts">
import { ref } from 'vue';
import AppearanceToggle from '@/components/Kit/Appearance/AppearanceToggle.vue';
import Button from '@/components/Kit/Form/Button.vue';
import InputCheckbox from '@/components/Kit/Form/InputCheckbox.vue';
import PaneToggle from '@/components/Kit/Layout/PaneToggle.vue';
import TextLink from '@/components/Kit/Text/TextLink.vue';

// The focus of every kit control outside the fields (?control-focus, `&dark`): Button in each variant on the page and on a card, InputCheckbox unchecked,
// checked and invalid (the host's real shadcn-vue Button and Checkbox underneath, whose own focus is a 3px ring at half strength), PaneToggle, the
// AppearanceToggle and a TextLink. Invented copy.
const terms = ref(false);
const reminders = ref(true);
const consent = ref(false);
</script>
<template>
    <main class="bg-background text-foreground grid min-h-screen content-start gap-6 p-4 sm:p-8">
        <h1 class="text-lg font-medium">Control focus</h1>
        <div class="flex flex-wrap items-center gap-3" data-ground="page">
            <Button id="page-primary">Send invoice</Button>
            <Button id="page-secondary" variant="secondary">Save draft</Button>
            <Button id="page-ghost" variant="ghost">Preview</Button>
            <AppearanceToggle id="appearance" />
        </div>
        <section class="bg-card grid max-w-xl gap-4 rounded-lg border p-6" data-ground="card">
            <div class="flex flex-wrap items-center gap-3">
                <Button id="card-primary">Record payment</Button>
                <Button id="card-destructive" variant="destructive">Void</Button>
                <Button id="card-success" variant="success">Mark paid</Button>
                <PaneToggle id="pane" label="Details" />
            </div>
            <InputCheckbox id="terms" v-model="terms">Send a copy to the client</InputCheckbox>
            <InputCheckbox id="reminders" v-model="reminders">Remind them before it is due</InputCheckbox>
            <InputCheckbox id="consent" v-model="consent" invalid>Accept the payment terms</InputCheckbox>
            <p class="text-sm">
                Billed to <TextLink id="client" href="/@acme/clients/7">Northwind Farms</TextLink> on the first of each month.
            </p>
        </section>
    </main>
</template>
