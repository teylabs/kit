<script setup lang="ts">
import { Form, http, router } from '@inertiajs/vue3';
import { KeyRound } from '@lucide/vue';
import { onMounted, ref } from 'vue';
import { Alert, Button, CollectionCard, DateTime, Dialog, EmptyState, Field, FormCard, Input, List, ListRow, Modal, Page, PasswordInput, ScriptForm, Section, SettingsSection, confirmPasskeyPassword, passkeyName, passkeysSupported, registerPasskey } from '@kit/ui';

// Security: passkeys, two-factor authentication (Fortify's actions; the password is asked for again, and with it a code from the authenticator app turns it on), the devices
// you are signed in on (each but this one signed out on its own, with the password), and your own security log. Turning two-factor off, regenerating the
// recovery codes, signing out a device and signing out other sessions each ask first. The buttons on the page are quiet (secondary); the destructive one is only
// the dialog's or the modal's confirm. Passkeys and devices are SettingsSections of List rows: a row's Rename, Remove and Sign out open a Modal that holds the
// field (the new name, or the password) and sends it, so no field sits beside a button in a row.
const props = defineProps<Tey.Kit.Features.SessionUi.ViewModels.SecurityViewModel>();

// Passkeys (`passkeys`, null without Fortify's passkeys feature): add one with the password (confirmed with Fortify first, as its registration requires, then
// Fortify's registration; no password asked when the host turns that confirmation off and `confirm_url` is null), rename one, or remove one with the password.
const canAdd = ref(false);
onMounted(() => { canAdd.value = passkeysSupported(); });
const adding = ref(false);
const addFailed = ref(false);
const addPassword = ref('');
const addError = ref<string | null>(null);
async function addPasskey(): Promise<void> {
    if (!props.passkeys || adding.value) return;
    adding.value = true;
    addFailed.value = false;
    addError.value = null;
    const client = http.getClient() as never;
    try {
        // Fortify's password confirmation first, unless the host turned it off (no confirm_url).
        if (props.passkeys.confirm_url) {
            addError.value = await confirmPasskeyPassword(client, props.passkeys.confirm_url, addPassword.value);
            if (addError.value) return;
        }
        await registerPasskey(client, props.passkeys, passkeyName((navigator as { userAgentData?: { platform?: string } }).userAgentData?.platform));
        addPassword.value = '';
        // `log` too: the security log's card reads its empty or ready state from it, not from `events`.
        router.reload({ only: ['passkeys', 'events', 'log'] });
    } catch {
        addFailed.value = true;
    } finally {
        adding.value = false;
    }
}

// The row being renamed, removed or signed out: one Modal each, mounted with the section and opened from the row's button (a Modal opens on a change of
// `open`, so it is never mounted already open). The row stays chosen while its Modal closes; a save that succeeds closes it.
type Passkey = NonNullable<typeof props.passkeys>['items'][number];
type Device = (typeof props.sessions.items)[number];
const renaming = ref<Passkey | null>(null);
const removing = ref<Passkey | null>(null);
const signingOut = ref<Device | null>(null);
const renameOpen = ref(false);
const removeOpen = ref(false);
const signOutOpen = ref(false);
</script>
<template>
    <Page md>
            <Alert v-if="notice" variant="info" live="status" data-account-notice>{{ notice }}</Alert>

            <Section v-if="two_factor.recovery_codes.length" title="Your recovery codes" description="Keep these somewhere safe. Each works once if you lose your authenticator app. They are shown only now.">
                <ul class="grid gap-1 font-mono text-sm sm:grid-cols-2" data-recovery-codes>
                    <li v-for="code in two_factor.recovery_codes" :key="code">{{ code }}</li>
                </ul>
            </Section>

            <Section v-if="two_factor.state === 'unavailable'" title="Two-factor authentication" description="This app's user model does not support two-factor authentication yet." />

            <Form v-else-if="two_factor.state === 'off'" :action="two_factor_url" method="post" :options="{ preserveScroll: true }" reset-on-success>
                <FormCard title="Two-factor authentication" description="Add a second step to signing in: a code from an authenticator app. You confirm it with a code before it is on." submit-label="Turn on" busy-label="Turning on…" :cancel="false" :sticky="false">
                    <Field id="two-factor-password" name="password" label="Your password"><PasswordInput id="two-factor-password" name="password" required autocomplete="current-password" /></Field>
                </FormCard>
            </Form>

            <template v-else-if="two_factor.state === 'pending'">
                <!-- The QR code and key come only while the password was confirmed recently; after that, the password shows a new one (Turn on again). -->
                <Form v-if="!two_factor.secret_key" :action="two_factor_url" method="post" :options="{ preserveScroll: true }" reset-on-success>
                    <FormCard title="Show the QR code again" description="The QR code and setup key are hidden until you enter your password. You get a new one: scan it again." submit-label="Show a new QR code" busy-label="Showing…" :cancel="false" :sticky="false">
                        <Field id="two-factor-show-password" name="password" label="Your password" :span="3"><PasswordInput id="two-factor-show-password" name="password" required autocomplete="current-password" /></Field>
                    </FormCard>
                </Form>
                <Form :action="two_factor_url" method="put" :options="{ preserveScroll: true }" reset-on-success>
                    <FormCard title="Finish setting up two-factor authentication" :description="two_factor.secret_key ? 'Scan the QR code with an authenticator app, or enter the key by hand, then type the code the app shows.' : 'Already added it to your authenticator app? Type the code the app shows.'" submit-label="Confirm and turn on" busy-label="Confirming…" :cancel="false" :sticky="false">
                        <div v-if="two_factor.secret_key" class="col-span-6 grid gap-3">
                            <div v-if="two_factor.qr_svg" class="w-48 rounded-md bg-white p-2" aria-label="QR code for your authenticator app" role="img" data-two-factor-qr v-html="two_factor.qr_svg" />
                            <p class="text-sm text-muted-foreground">Setup key: <code class="font-mono text-foreground" data-two-factor-key>{{ two_factor.secret_key }}</code></p>
                        </div>
                        <Field id="two-factor-confirm-password" name="password" label="Your password" :span="3"><PasswordInput id="two-factor-confirm-password" name="password" required autocomplete="current-password" /></Field>
                        <Field id="two-factor-code" name="code" label="Code from the app" :span="3"><Input id="two-factor-code" name="code" required inputmode="numeric" autocomplete="one-time-code" /></Field>
                    </FormCard>
                </Form>
                <Form v-slot="{ submit }" :action="two_factor_url" method="delete" :options="{ preserveScroll: true }" reset-on-success>
                    <FormCard title="Cancel setup" description="Turn it off again without finishing." submit-label="Cancel setup" :cancel="false" :sticky="false">
                        <Field id="cancel-password" name="password" label="Your password" :span="3"><PasswordInput id="cancel-password" name="password" required autocomplete="current-password" /></Field>
                        <template #submit>
                            <Dialog variant="danger" title="Cancel two-factor setup?" description="The secret is discarded. You can start again any time." confirm-label="Cancel setup" @confirm="submit()">
                                <Button variant="secondary" type="button">Cancel setup</Button>
                            </Dialog>
                        </template>
                    </FormCard>
                </Form>
            </template>

            <template v-else>
                <Section title="Two-factor authentication is on" :description="`You sign in with a code from your authenticator app. ${two_factor.codes_left} recovery ${two_factor.codes_left === 1 ? 'code' : 'codes'} left.`" />
                <Form v-slot="{ submit }" :action="recovery_codes_url" method="post" :options="{ preserveScroll: true }" reset-on-success>
                    <FormCard title="Recovery codes" description="Make a new set. The old codes stop working." submit-label="Regenerate recovery codes" :cancel="false" :sticky="false">
                        <Field id="codes-password" name="password" label="Your password" :span="3"><PasswordInput id="codes-password" name="password" required autocomplete="current-password" /></Field>
                        <template #submit>
                            <Dialog variant="danger" title="Regenerate recovery codes?" description="Your current recovery codes stop working. The new ones are shown once." confirm-label="Regenerate recovery codes" @confirm="submit()">
                                <Button variant="secondary" type="button">Regenerate recovery codes</Button>
                            </Dialog>
                        </template>
                    </FormCard>
                </Form>
                <Form v-slot="{ submit }" :action="two_factor_url" method="delete" :options="{ preserveScroll: true }" reset-on-success>
                    <FormCard title="Turn off two-factor authentication" description="Signing in goes back to your password alone." submit-label="Turn off" :cancel="false" :sticky="false">
                        <Field id="off-password" name="password" label="Your password" :span="3"><PasswordInput id="off-password" name="password" required autocomplete="current-password" /></Field>
                        <template #submit>
                            <Dialog variant="danger" title="Turn off two-factor authentication?" description="Your account is protected by your password alone until you turn it on again." confirm-label="Turn off" @confirm="submit()">
                                <Button variant="secondary" type="button">Turn off</Button>
                            </Dialog>
                        </template>
                    </FormCard>
                </Form>
            </template>

            <ScriptForm v-if="passkeys" data-passkey-add-form :busy="adding" @submit="addPasskey">
                <SettingsSection title="Passkeys" description="Sign in with your fingerprint, face or device PIN instead of your password." data-passkeys>
                    <EmptyState v-if="!passkeys.items.length" compact align="start" :level="3" :icon="KeyRound" title="No passkeys yet" body="Add one to sign in without typing your password." class="p-0" data-passkeys-empty />
                    <List v-else label="Passkeys">
                        <ListRow v-for="passkey in passkeys.items" :key="passkey.id" :data-passkey="passkey.id">
                            <span class="text-sm font-medium" data-passkey-name>{{ passkey.name }}</span>
                            <span class="text-muted-foreground text-sm">Added <DateTime :value="passkey.created" /> · <template v-if="passkey.last_used">Last used <DateTime :value="passkey.last_used" /></template><template v-else>Not used yet</template></span>
                            <template #control>
                                <Button type="button" variant="secondary" size="sm" :aria-label="`Rename ${passkey.name}`" data-passkey-rename @click="renaming = passkey; renameOpen = true">Rename</Button>
                                <Button type="button" variant="secondary" size="sm" :aria-label="`Remove ${passkey.name}`" data-passkey-remove @click="removing = passkey; removeOpen = true">Remove</Button>
                            </template>
                        </ListRow>
                    </List>
                    <Field v-if="canAdd && passkeys.confirm_url" id="passkey-add-password" name="password" label="Your password" description="Asked again before your device makes the passkey." :error="addError ?? undefined"><PasswordInput id="passkey-add-password" v-model="addPassword" name="password" required autocomplete="current-password" /></Field>
                    <Alert v-if="addFailed" variant="danger" live="alert" data-passkey-add-failed>No passkey was added. Try again, or check that your device supports passkeys.</Alert>
                    <template v-if="canAdd" #footer>
                        <Button type="submit" variant="secondary" :disabled="adding" data-passkey-add>{{ adding ? 'Waiting for your device…' : 'Add a passkey' }}</Button>
                    </template>
                </SettingsSection>
            </ScriptForm>
            <Modal v-if="passkeys" v-model:open="renameOpen" title="Rename passkey" size="sm" :submit="{ label: 'Rename', url: `${passkeys.url}/${renaming?.id}`, method: 'patch' }" busy-label="Renaming…">
                <Field v-if="renaming" :id="`passkey-name-${renaming.id}`" name="name" label="Name"><Input :id="`passkey-name-${renaming.id}`" name="name" :model-value="renaming.name" required maxlength="60" /></Field>
            </Modal>
            <Modal v-if="passkeys" v-model:open="removeOpen" :title="`Remove ${removing?.name ?? 'passkey'}?`" description="You can't sign in with it any more. Your password and other passkeys still work." size="sm" :submit="{ label: 'Remove passkey', url: `${passkeys.url}/${removing?.id}`, method: 'delete', destructive: true }" busy-label="Removing…">
                <Field v-if="removing" :id="`passkey-password-${removing.id}`" name="password" label="Your password"><PasswordInput :id="`passkey-password-${removing.id}`" name="password" required autocomplete="current-password" /></Field>
            </Modal>

            <SettingsSection title="Signed-in devices" description="Where you are signed in now. Sign out a device you don't recognise, or that you no longer use.">
                <p v-if="!sessions.supported" class="text-sm text-muted-foreground" data-sessions-unsupported>Signed-in devices can't be listed with the array session driver, which is for tests.</p>
                <List v-else label="Signed-in devices" data-sessions>
                    <ListRow v-for="session in sessions.items" :key="session.id" :data-device="session.id">
                        <span class="text-sm font-medium">{{ session.agent }}<span v-if="session.current" class="font-normal text-muted-foreground" data-this-device> · this device</span></span>
                        <span class="text-muted-foreground text-sm">{{ session.ip ?? 'Unknown network' }}<template v-if="session.country"> · {{ session.country }}</template> · Signed in <DateTime :value="session.signed_in_at" /> · Last active <DateTime :value="session.last_active" /></span>
                        <template v-if="session.url" #control>
                            <Button type="button" variant="secondary" size="sm" :aria-label="`Sign out ${session.agent}`" data-device-sign-out @click="signingOut = session; signOutOpen = true">Sign out</Button>
                        </template>
                    </ListRow>
                </List>
            </SettingsSection>
            <Modal v-if="sessions.supported" v-model:open="signOutOpen" :title="`Sign out ${signingOut?.agent ?? 'device'}?`" :description="signingOut?.remembered ? 'It is signed out straight away. It was remembered, so your other devices will ask you to sign in again next time.' : 'It is signed out straight away. Your other devices stay signed in.'" size="sm" :submit="{ label: 'Sign out device', url: signingOut?.url ?? sessions_url, method: 'delete', destructive: true }" busy-label="Signing out…">
                <Field v-if="signingOut" :id="`device-password-${signingOut.id}`" name="password" label="Your password"><PasswordInput :id="`device-password-${signingOut.id}`" name="password" required autocomplete="current-password" /></Field>
            </Modal>
            <Form v-if="sessions.supported" v-slot="{ submit }" :action="sessions_url" method="delete" :options="{ preserveScroll: true }" reset-on-success>
                <FormCard title="Sign out other sessions" description="Every other device is signed out. This one stays." submit-label="Sign out other sessions" :cancel="false" :sticky="false">
                    <Field id="sessions-password" name="password" label="Your password" :span="3"><PasswordInput id="sessions-password" name="password" required autocomplete="current-password" /></Field>
                    <template #submit>
                        <Dialog variant="danger" title="Sign out your other sessions?" description="Every other device is signed out straight away, and asked to sign in again next time. This one stays." confirm-label="Sign out other sessions" @confirm="submit()">
                            <Button variant="secondary" type="button">Sign out other sessions</Button>
                        </Dialog>
                    </template>
                </FormCard>
            </Form>

            <CollectionCard :section="log" :level="2" size="section" data-security-log-card>
                <ul class="grid divide-y divide-border" data-security-log>
                    <li v-for="(event, index) in events" :key="index" class="flex flex-wrap items-center justify-between gap-2 py-3 text-sm" :data-event="event.type">
                        <span class="flex flex-col"><span class="font-medium">{{ event.label }}</span><span class="text-muted-foreground">{{ event.agent }} · {{ event.ip ?? 'Unknown address' }}</span></span>
                        <span class="text-muted-foreground"><DateTime :value="event.at" /></span>
                    </li>
                </ul>
            </CollectionCard>
    </Page>
</template>
