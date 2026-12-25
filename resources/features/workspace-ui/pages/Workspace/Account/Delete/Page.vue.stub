<script setup lang="ts">
import { Form, Link, usePage } from '@inertiajs/vue3';
import { Alert, Field, FormCard, Page, PasswordInput } from '@kit/ui';
import { computed } from 'vue';

// Delete your account with your current password, in a danger card whose button is the destructive one (the server's `submit` says so). While you own a
// workspace with other members the server refuses, and this page names them: transfer them first (or delete them, only where the server offers it). A
// workspace you are the only member of refuses it too by default: the server's `unavailable` says so in place of the form, with `unavailable_actions` as
// links under it (Make owner in People, and any of the app's own). Where the app deletes that workspace with your account instead, the card names it before
// the password.
const props = defineProps<Tey.Kit.Features.SessionUi.ViewModels.DeleteAccountViewModel>();
// A workspace handed to you, or a member who joined yours, since this page loaded: the server's refusal names it.
const refusal = computed(() => (usePage().props.errors as Record<string, string>).account);
const names = (list: string[]) => (list.length < 2 ? list.join('') : `${list.slice(0, -1).join(', ')} and ${list[list.length - 1]}`);
const those = computed(() => (props.owned.length === 1 ? 'that workspace' : 'those workspaces'));
</script>
<template>
    <Page md>
        <Alert v-if="refusal && refusal !== unavailable" variant="danger" live="alert" data-account-refusal>{{ refusal }}</Alert>
        <Alert v-if="owned.length" variant="warning" data-owned-workspaces>
            You own {{ names(owned) }}, where other people are members.
            {{ deletes_workspaces ? `Transfer ownership or delete ${those}` : `Transfer ownership of ${those}` }} before you delete your account.
        </Alert>
        <Alert v-else-if="unavailable" variant="warning" actions-style="link" data-account-unavailable>
            {{ unavailable }}
            <template v-if="unavailable_actions?.length" #actions>
                <Link v-for="(action, index) in unavailable_actions" :key="`${index}:${action.url}`" :href="action.url" data-unavailable-action>{{ action.label }}</Link>
            </template>
        </Alert>
        <Form v-else :action="submit.url" method="delete">
            <FormCard title="Delete your account" description="You leave every workspace and are signed out. This cannot be undone." :submit="submit" tone="danger" busy-label="Deleting…" :cancel="false" :warn-on-leave="false">
                <Alert v-if="deletes.length" variant="warning" data-deleted-workspaces>
                    {{ names(deletes) }} will be deleted too, with everything in {{ deletes.length === 1 ? 'it' : 'them' }}. You're {{ deletes.length === 1 ? 'its' : 'their' }} only member.
                </Alert>
                <Field v-if="confirms_password" id="delete-account-password" name="password" label="Your password"><PasswordInput id="delete-account-password" name="password" required autocomplete="current-password" /></Field>
            </FormCard>
        </Form>
    </Page>
</template>
