<script setup lang="ts">
import { ref } from 'vue';
import Field from '@/components/Kit/Form/Field.vue';
import SwatchPicker from '@/components/Kit/Form/SwatchPicker.vue';

// SwatchPicker's errors (?swatch-error, `&dark`; docs/swatch-picker.md), invented copy: one in a Field with a description and an error, one standalone with
// `error` (the kit FormError line under it), and one standalone without, which must stay valid.
const palette = ['#1F2937', '#1D4ED8', '#15803D', '#0E7490', '#B91C1C'];
const accent = ref('');
const badge = ref('');
const banner = ref('#1D4ED8');
</script>
<template>
    <main class="bg-background text-foreground grid min-h-screen content-start gap-8 p-4 sm:p-8">
        <h1 class="text-lg font-medium">Branding</h1>
        <section class="grid gap-2" data-case="field">
            <h2 class="font-medium">In a Field</h2>
            <Field id="accent" label="Accent colour" description="Buttons and links use it." error="Pick a darker accent colour.">
                <SwatchPicker id="accent" v-model="accent" label="Accent colour" :palette="palette" :hex-level="3" />
            </Field>
        </section>
        <section class="grid gap-2" data-case="standalone">
            <h2 class="font-medium">Standalone</h2>
            <SwatchPicker id="badge" v-model="badge" label="Badge colour" :palette="palette" :hex-level="3" error="The badge colour is required." />
        </section>
        <section class="grid gap-2" data-case="valid">
            <h2 class="font-medium">Without an error</h2>
            <SwatchPicker id="banner" v-model="banner" label="Banner colour" :palette="palette" :hex-level="3" />
        </section>
    </main>
</template>
