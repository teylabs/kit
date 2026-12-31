<script setup lang="ts">
import { ref } from 'vue';
import AddressFieldset from '@/components/Kit/Form/AddressFieldset.vue';
import Composer from '@/components/Kit/Form/Composer.vue';
import Field from '@/components/Kit/Form/Field.vue';
import FileInput from '@/components/Kit/Form/FileInput.vue';
import Input from '@/components/Kit/Form/Input.vue';
import InputDateRange from '@/components/Kit/Form/InputDateRange.vue';
import InputMoney from '@/components/Kit/Form/InputMoney.vue';
import InputNumber from '@/components/Kit/Form/InputNumber.vue';
import InputSelect from '@/components/Kit/Form/InputSelect.vue';
import InputTags from '@/components/Kit/Form/InputTags.vue';
import PasswordInput from '@/components/Kit/Form/PasswordInput.vue';
import Textarea from '@/components/Kit/Form/Textarea.vue';
import SearchBox from '@/components/Kit/Search/SearchBox.vue';
import type { Address } from '@/components/Kit/Form/address';

// ?password-managers (docs/password-managers.md): the kit's fields outside credential mode (named and labelled like the fields password managers grab: an
// invite email, an API key, a webhook secret, a door PIN, mail settings), each in `[data-field]`, and the credential modes in `[data-credential]`. An unknown credential (`bogus`, which the prop validator refuses) renders as a field without one. run.mjs
// reads each field's autocomplete and opt-outs, runs auditPasswordManagerFields() over the page and over tests/fixtures/password-managers/fields.html.
const address = ref<Address>({ country: 'CA' });
const tags = ref<string[]>([]);
const choice = ref<string | null>(null);
const file = ref<File | null>(null);
const options = [
    { value: 'smtp', label: 'SMTP' },
    { value: 'api', label: 'API' },
];
</script>
<template>
    <main class="grid max-w-2xl gap-6 bg-background p-8 text-foreground">
        <h1 class="text-lg font-medium">Mail settings</h1>
        <form class="grid gap-4" data-fields @submit.prevent>
            <Field id="invite-email" name="email" label="Email address" data-field="invite-email"><Input id="invite-email" name="email" type="email" /></Field>
            <Field id="display-name" name="name" label="Name" data-field="name"><Input id="display-name" name="name" autocomplete="name" /></Field>
            <Field id="smtp-user" name="smtp_username" label="SMTP username" data-field="smtp-user"><Input id="smtp-user" name="smtp_username" autocomplete="username" /></Field>
            <Field id="door-pin" name="door_pin" label="Door PIN" data-field="door-pin"><Input id="door-pin" name="door_pin" autocomplete="on" inputmode="numeric" /></Field>
            <Field id="api-key" name="api_key" label="API key" data-field="api-key"><PasswordInput id="api-key" name="api_key" secret /></Field>
            <Field id="webhook-secret" name="webhook_secret" label="Webhook secret" data-field="webhook-secret"><PasswordInput id="webhook-secret" name="webhook_secret" autocomplete="current-password" /></Field>
            <Field id="signature" name="signature" label="Signing key notes" data-field="notes"><Textarea id="signature" name="signature" /></Field>
            <div data-field="code-count"><InputNumber name="code_count" label="Codes per batch" kind="integer" /></div>
            <Field id="fee" name="fee" label="Fee" data-field="fee"><InputMoney id="fee" name="fee" currency="CAD" /></Field>
            <Field id="provider" name="provider" label="Provider key" data-field="provider"><InputSelect id="provider" v-model="choice" name="provider" :options="options" /></Field>
            <Field id="tags" name="tags" label="Token tags" data-field="tags"><InputTags id="tags" v-model="tags" name="tags" /></Field>
            <Field id="key-file" name="key_file" label="Key file" data-field="key-file"><FileInput id="key-file" v-model="file" name="key_file" /></Field>
            <div data-field="period"><InputDateRange name="valid" label="Key valid" /></div>
            <div data-field="address"><AddressFieldset v-model="address" name="mailing" title="Mailing address" locale="en-CA" /></div>
            <div data-field="composer"><Composer name="body" label="Reply with a code" /></div>
            <div data-field="search"><SearchBox url="/search" /></div>
            <Field id="bogus" name="nickname" label="Nickname" data-field="bogus"><Input id="bogus" name="nickname" :credential="'bogus' as never" /></Field>
        </form>
        <form class="grid gap-4" data-credentials @submit.prevent>
            <Field id="login-email" name="email" label="Email" data-credential="username"><Input id="login-email" name="email" type="email" credential="username" autocomplete="username webauthn" /></Field>
            <Field id="login-password" name="password" label="Password" data-credential="current-password"><PasswordInput id="login-password" name="password" credential="current-password" /></Field>
            <Field id="new-password" name="new_password" label="New password" data-credential="new-password"><PasswordInput id="new-password" name="new_password" credential="new-password" /></Field>
            <Field id="otp" name="code" label="Authentication code" data-credential="one-time-code"><Input id="otp" name="code" inputmode="numeric" credential="one-time-code" /></Field>
        </form>
        <div data-fixture />
    </main>
</template>
