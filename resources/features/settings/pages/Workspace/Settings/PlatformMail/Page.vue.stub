<script setup lang="ts">
import { Form } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import { Button, Dialog, Field, FormCard, Input, List, ListRow, Page, SettingsSection, Textarea } from '@kit/ui';

// Platform mail, for the platform's operators: the mailing address and credit line at the foot of the platform's email, over the app's brand settings.
// Each field shows what an empty one keeps as its placeholder; nothing saved, mail reads as before. One Inertia <Form> in a FormCard (Save is a PUT visit),
// and a Preview of the footer that follows the form as it is typed. Stopped emails: look up an address (a GET visit) to see each sender it stopped, and send
// one sender's emails again when the person asked for it (the server's action, a DELETE visit confirmed in a Dialog first, its address,
// sender and workspace in the body so the address never sits in a URL).
const props = defineProps<Tey.Kit.Features.Settings.ViewModels.EditPlatformMailViewModel>();
defineExpose({ props });
const addressInput = ref(props.mail.mailing_address ?? '');
const creditInput = ref(props.mail.credit_text ?? '');
const lookupInput = ref(props.lookup);
// The footer as Brand::mailFooterLines() prints it: the support contact and "Manage your account", then the credit and the address (its lines joined with commas).
const address = computed(() => addressInput.value.split('\n').map((line) => line.trim()).filter((line) => line !== '').join(', ') || props.mail.default_mailing_address);
const credit = computed(() => creditInput.value.trim() || props.mail.default_credit);
// A legal name that ends in a full stop ("Acme Inc.") ends the sentence itself: no second one.
const creditHint = computed(() => (props.mail.legal_name === '' ? 'Who sends the platform’s email.' : `Who sends the platform’s email. It must name ${props.mail.legal_name}${props.mail.legal_name.endsWith('.') ? '' : '.'}`));
</script>
<template>
    <Page md>
        <Form :action="save.url" method="put" :options="{ preserveScroll: true }" set-defaults-on-success>
            <FormCard title="Platform mail" description="The mailing address and credit line at the foot of the platform’s email. Leave a field empty to keep the app’s brand settings." busy-label="Saving…" :submit="save">
                <Field id="platform-mailing-address" name="mailing_address" label="Mailing address" description="At the foot of every email the platform sends. Required in commercial email in many places.">
                    <Textarea id="platform-mailing-address" v-model="addressInput" name="mailing_address" maxlength="500" rows="3" :placeholder="mail.default_mailing_address" autocomplete="street-address" />
                </Field>
                <Field id="credit-text" name="credit_text" label="Credit line" :description="creditHint">
                    <Input id="credit-text" v-model="creditInput" name="credit_text" maxlength="100" :placeholder="mail.default_credit" />
                </Field>
            </FormCard>
        </Form>
        <SettingsSection title="Preview" description="The foot of the platform’s email, as you type." data-platform-mail-preview>
            <div class="text-muted-foreground grid gap-1 text-center text-xs break-words">
                <p data-footer-links>
                    <template v-if="mail.contact"><span class="underline underline-offset-4">{{ mail.contact }}</span> · </template><span class="underline underline-offset-4">Manage your account</span>
                </p>
                <p v-if="credit || address" data-footer-sender>
                    <span v-if="credit" data-footer-credit>{{ credit }}</span><template v-if="credit && address"> · </template><span v-if="address">{{ address }}</span>
                </p>
            </div>
        </SettingsSection>
        <SettingsSection title="Stopped emails" description="Someone who used “Stop these emails” and now wants those emails again. Look up their address, then send a sender’s emails again." data-platform-mail-stops>
            <Form :action="lookupUrl" method="get" class="flex flex-wrap items-end gap-2">
                <Field id="stop-lookup" name="address" label="Email address" class="min-w-0 flex-1">
                    <Input id="stop-lookup" name="address" type="email" v-model="lookupInput" maxlength="254" autocomplete="off" required />
                </Field>
                <Button type="submit" variant="secondary" data-stop-lookup>Look up</Button>
            </Form>
            <List v-if="stops.length" :label="`Senders ${lookup} stopped`" class="mt-4">
                <ListRow v-for="stop in stops" :key="`${stop.sender} ${stop.workspace ?? ''}`" :data-stop="stop.sender">
                    <span class="text-sm font-medium break-words">{{ stop.sender }}<template v-if="stop.workspace"> · workspace {{ stop.workspace }}</template></span>
                    <span v-if="stop.stopped_at" class="text-muted-foreground text-sm">Stopped {{ stop.stopped_at }}</span>
                    <template #control>
                        <Form v-slot="{ submit, processing }" :action="stop.send_again.url" method="delete" :options="{ preserveScroll: true }">
                            <input type="hidden" name="address" :value="lookup" />
                            <input type="hidden" name="sender" :value="stop.sender" />
                            <input type="hidden" name="workspace" :value="stop.workspace ?? ''" />
                            <Dialog :title="stop.send_again.confirm?.title ?? 'Send them again?'" :description="stop.send_again.confirm?.description ?? ''" :confirm-label="stop.send_again.confirm?.label ?? stop.send_again.label" @confirm="submit()">
                                <Button type="button" variant="secondary" size="sm" :disabled="processing" :aria-label="stop.send_again.ariaLabel ?? undefined" data-send-again>{{ stop.send_again.label }}</Button>
                            </Dialog>
                        </Form>
                    </template>
                </ListRow>
            </List>
            <p v-else-if="lookup" class="text-muted-foreground mt-4 text-sm" data-no-stops>{{ lookup }} hasn’t stopped any sender’s emails.</p>
        </SettingsSection>
    </Page>
</template>
