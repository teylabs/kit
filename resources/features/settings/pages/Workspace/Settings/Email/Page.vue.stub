<script setup lang="ts">
import { Form } from '@inertiajs/vue3';
import { ArrowUpRight } from '@lucide/vue';
import { computed, ref } from 'vue';
import { Alert, Badge, Button, checkedAtLabel, Collapsible, CopyButton, DescriptionList, Field, FormCard, fromLine, fromPreview, fullRecordName, Input, List, ListRow, LockedForm, Page, RadioCardGroup, recordKind, SettingsSection, Textarea, useClock, useTimezone } from '@kit/ui';

// Email sending: who this workspace's mail is from, which address it goes from, where replies go, and how it ends: an optional sign-off that closes
// each mail and an optional mailing address given with the workspace's name at its foot (empty, mail has neither). The Preview under the form shows a
// message's end as it is typed. Inertia <Form>s only: Save is a PUT visit,
// Check now a POST visit; the server answers with the page again (pure Inertia). A custom domain shows its DNS records and status; until it is
// verified, mail keeps the platform address with this workspace's sender name, so nothing stops sending. A viewer whose role can only read (no `save`) sees it
// in a LockedForm: every control read-only and its notice where Save was. The domain is a SettingsSection of its own, its records a List.
const props = defineProps<Tey.Kit.Features.Settings.ViewModels.EditMailIdentityViewModel>();
defineExpose({ props });

// The page's three choices. A stored `domain` row is the send. subdomain when its domain starts with send., else the domain itself (`root`, posted as such):
// an existing send. setup stays on its choice until someone picks another.
type FromChoice = 'platform' | 'root' | 'domain';
const fromMode = ref<FromChoice>(props.identity.from_mode === 'platform' ? 'platform' : props.identity.domain?.startsWith('send.') === false ? 'root' : 'domain');
const replyToMode = ref(props.identity.reply_to_mode);
const senderInput = ref(props.identity.sender_name ?? '');
const domainInput = ref(props.identity.domain?.replace(/^send\./, '') ?? '');
const localInput = ref(props.identity.from_local);
const replyInput = ref(props.identity.reply_to_address ?? '');
const signOffInput = ref(props.identity.sign_off ?? '');
const addressInput = ref(props.identity.mailing_address ?? '');
const advancedOpen = ref(fromMode.value === 'domain');
const statusTone = { none: 'neutral', pending: 'warning', verified: 'success', failed: 'danger' } as const;
const statusLabel = { none: 'Not added', pending: 'Waiting for DNS', verified: 'Verified', failed: 'Failed' } as const;

// "Mail will show as": the form's choices as typed.
const rootAddress = computed(() => fromPreview(localInput.value, domainInput.value, true));
const subdomainAddress = computed(() => fromPreview(localInput.value, domainInput.value));
const chosenAddress = computed(() => ({ root: rootAddress.value, domain: subdomainAddress.value, platform: props.identity.platform_address })[fromMode.value]);
const chosenFrom = computed(() => fromLine(senderInput.value.trim() || props.identity.sender_name_default, chosenAddress.value));
const chosenReplies = computed(() => ({ member: 'the member who sent it', fixed: props.identity.fixed_reply_to ?? 'no reply-to address', custom: replyInput.value.trim() || 'the address you enter below' })[replyToMode.value]);
// "Right now": only what the server resolved (effective_from), never the form.
const currentFrom = computed(() => fromLine(props.identity.sender_name ?? props.identity.sender_name_default, props.identity.effective_from));
const waitingFor = computed(() => (props.identity.from_mode === 'domain' && props.identity.domain_status !== 'verified' ? props.identity.domain : null));
const timezone = useTimezone();
const clock = useClock();
// With the guide, each record is typed as the DNS host wants it (name relative to the zone); without it, as the provider listed it.
const records = computed(() =>
    props.identity.guide
        ? props.identity.guide.records.map((r) => ({ type: r.type, name: r.host, value: r.value, priority: r.priority, status: r.status, optional: r.optional }))
        : props.identity.dns_records.map((r) => ({ ...r, optional: false })),
);
const fullName = (name: string) => (props.identity.guide ? (name === '@' ? props.identity.guide.zone : `${name}.${props.identity.guide.zone}`) : fullRecordName(name, props.identity.domain ?? ''));
// The summary at the top of the form: what the choices make of a message, then what the server sends right now.
const summary = computed(() => [
    { term: 'Mail will show as', description: chosenFrom.value, key: 'from' },
    { term: 'Replies go to', description: chosenReplies.value, key: 'replies' },
    { term: waitingFor.value ? `Until ${waitingFor.value} is verified, mail goes from` : 'Right now, mail goes from', description: currentFrom.value, key: 'current' },
]);
// Preview: the sign-off as typed, and the foot's line, the workspace's name then each line of its mailing address (WorkspaceMailIdentity::legal()).
const signOffPreview = computed(() => signOffInput.value.trim());
const legalPreview = computed(() => {
    const lines = addressInput.value.split('\n').map((line) => line.trim()).filter((line) => line !== '');
    return lines.length ? [props.identity.sender_name_default, ...lines].join(', ') : '';
});
// The background re-check runs only when the app turns it on (kit.mail_identity.recheck); off, only Check now reads the domain again.
const recheckLine = computed(() => ({ hourly: 'We check again every hour for three days, then daily.', daily: 'We check again daily.', none: 'Check now once you have added them.' })[props.identity.recheck ?? 'none']);
const lastChecked = computed(() => (props.identity.checked_at ? checkedAtLabel(props.identity.checked_at, timezone.value, undefined, undefined, clock.value) : null));
</script>
<template>
    <Page md>
        <Form :action="save?.url ?? ''" method="put" :options="{ preserveScroll: true }" set-defaults-on-success>
            <LockedForm :save="save">
                <FormCard title="Email sending" description="How mail from this workspace names its sender, which address it comes from, where replies go, and how it ends." busy-label="Saving…" :submit="save ?? undefined">
                    <Input type="hidden" name="expected_version" :model-value="String(identity.version)" />
                    <DescriptionList :items="summary" layout="stacked" aria-label="Mail will show as" data-from-summary>
                        <template #description="{ item }"><span :class="item.key === 'from' && 'font-semibold'" :data-from-line="item.key === 'from' || undefined" :data-replies-line="item.key === 'replies' || undefined" :data-current-sender="item.key === 'current' || undefined">{{ item.description }}</span></template>
                    </DescriptionList>
                    <Field id="sender-name" name="sender_name" label="Sender name" :description="`Leave empty to use the workspace's name, ${identity.sender_name_default}.`">
                        <Input id="sender-name" v-model="senderInput" name="sender_name" :placeholder="identity.sender_name_default" maxlength="120" />
                    </Field>
                    <Field id="from-mode" name="from_mode" label="From address">
                        <div class="grid gap-3">
                            <RadioCardGroup
                                id="from-mode"
                                v-model="fromMode"
                                :disabled="!save"
                                name="from_mode"
                                :options="[{ value: 'root', label: 'Your own domain (recommended)', description: `Mail goes from ${rootAddress} once its DNS records are verified. Your domain's other mail stays as it is.` }]"
                            />
                            <div v-if="fromMode === 'root'" class="grid gap-6 border-l-2 border-border pl-4" data-domain-fields>
                                <Field id="domain" name="domain" label="Domain" description="For example example.com.">
                                    <Input id="domain" v-model="domainInput" name="domain" placeholder="example.com" />
                                </Field>
                                <Field id="from-local" name="from_local" label="Address name" description="The part before the @.">
                                    <Input id="from-local" v-model="localInput" name="from_local" maxlength="64" />
                                </Field>
                            </div>
                            <RadioCardGroup
                                id="from-mode-platform"
                                v-model="fromMode"
                                :disabled="!save"
                                name="from_mode"
                                label="Platform address"
                                :options="[{ value: 'platform', label: 'Platform address', description: `${identity.platform_address}. Works right away, with no DNS records.` }]"
                            />
                            <Collapsible v-model:open="advancedOpen" title="Advanced" data-from-advanced>
                                <div class="grid gap-3 pt-1">
                                    <RadioCardGroup
                                        id="from-mode-subdomain"
                                        v-model="fromMode"
                                        :disabled="!save"
                                        name="from_mode"
                                        label="A send. subdomain of your domain"
                                        :options="[{ value: 'domain', label: 'A send. subdomain of your domain', description: `Mail goes from ${subdomainAddress}, kept apart from your domain's other mail.` }]"
                                    />
                                    <div v-if="fromMode === 'domain'" class="grid gap-6 border-l-2 border-border pl-4" data-domain-fields>
                                        <Field id="domain" name="domain" label="Domain" description="For example example.com. Mail goes from its send. subdomain.">
                                            <Input id="domain" v-model="domainInput" name="domain" placeholder="example.com" />
                                        </Field>
                                        <Field id="from-local" name="from_local" label="Address name" description="The part before the @.">
                                            <Input id="from-local" v-model="localInput" name="from_local" maxlength="64" />
                                        </Field>
                                    </div>
                                </div>
                            </Collapsible>
                        </div>
                    </Field>
                    <Field id="reply-to-mode" name="reply_to_mode" label="Replies go to">
                        <div class="grid gap-3">
                            <RadioCardGroup
                                id="reply-to-mode"
                                v-model="replyToMode"
                                :disabled="!save"
                                name="reply_to_mode"
                                :options="[
                                    { value: 'member', label: 'The member who sent it', description: 'Mail sent by the platform itself replies to the fixed address.' },
                                    { value: 'fixed', label: 'The fixed address', description: identity.fixed_reply_to ?? 'The platform has no reply-to address.' },
                                    { value: 'custom', label: 'Another address' },
                                ]"
                            />
                            <div v-if="replyToMode === 'custom'" class="border-l-2 border-border pl-4" data-custom-reply>
                                <Field id="reply-to-address" name="reply_to_address" label="Reply-to address">
                                    <Input id="reply-to-address" v-model="replyInput" type="email" name="reply_to_address" />
                                </Field>
                            </div>
                        </div>
                    </Field>
                    <Field id="sign-off" name="sign_off" label="Sign-off" description="Closes every email. Leave empty for none.">
                        <Textarea id="sign-off" v-model="signOffInput" name="sign_off" maxlength="500" rows="3" />
                    </Field>
                    <Field id="mailing-address" name="mailing_address" label="Mailing address" :description="`Shown with ${identity.sender_name_default} at the foot of every email. Leave empty to leave the line out.`">
                        <Textarea id="mailing-address" v-model="addressInput" name="mailing_address" maxlength="500" rows="3" autocomplete="street-address" />
                    </Field>
                </FormCard>
            </LockedForm>
        </Form>

        <SettingsSection title="Preview" description="How every email from this workspace ends, as you type." data-mail-preview>
            <div class="grid gap-3 text-sm">
                <p class="text-muted-foreground" aria-hidden="true">…</p>
                <p v-if="signOffPreview" class="whitespace-pre-line" data-sign-off-preview>{{ signOffPreview }}</p>
                <p v-else class="text-muted-foreground" data-sign-off-preview>No sign-off</p>
                <p class="text-muted-foreground border-t pt-3 text-xs break-words" data-legal-preview>{{ legalPreview || 'No mailing address: the footer leaves the line out.' }}</p>
            </div>
        </SettingsSection>

        <SettingsSection v-if="identity.domain" :title="identity.domain" description="The domain mail goes from, once its DNS records are verified." data-domain>
            <Badge class="self-start" :tone="statusTone[identity.domain_status]" data-domain-status>{{ statusLabel[identity.domain_status] }}</Badge>
            <div v-if="identity.guide && identity.domain_status !== 'verified'" class="grid gap-2 text-sm" data-dns-guide>
                <p class="font-medium" data-dns-host>Your domain's DNS is at {{ identity.guide.host.label }}</p>
                <ol class="text-muted-foreground grid list-decimal gap-1 pl-5" data-dns-steps>
                    <li v-for="step in identity.guide.host.steps" :key="step">{{ step }}</li>
                </ol>
                <p v-if="identity.guide.host.help_url"><a :href="identity.guide.host.help_url" target="_blank" rel="noopener noreferrer" class="underline underline-offset-4" data-dns-help>Where do I add DNS records?<ArrowUpRight class="ml-0.5 inline size-3.5 align-text-top opacity-70" aria-hidden="true" data-new-tab-arrow /><span class="sr-only"> (opens in new tab)</span></a></p>
            </div>
            <p v-if="records.length" class="text-muted-foreground text-sm">Add these records at your domain's DNS host.</p>
            <List v-if="records.length" label="DNS records to add at your domain's DNS host" data-dns-records>
                <ListRow v-for="record in records" :key="record.type + record.name + record.value" data-dns-record>
                    <span class="grid gap-3">
                        <span class="flex flex-wrap items-center justify-between gap-2">
                            <span class="text-sm font-medium" data-record-kind>
                                {{ recordKind(record) }}<span class="text-muted-foreground font-normal">{{ (recordKind(record) !== record.type ? ` ${record.type}` : '') + (record.priority !== null ? `, priority ${record.priority}` : '') }}</span>
                            </span>
                            <span class="flex items-center gap-2">
                                <Badge v-if="record.optional" tone="neutral" data-record-optional>Optional</Badge>
                                <Badge :tone="statusTone[record.status as keyof typeof statusTone] ?? 'neutral'" data-record-status>{{ record.optional && record.status === 'pending' ? 'Not added' : (statusLabel[record.status as keyof typeof statusLabel] ?? record.status) }}</Badge>
                            </span>
                        </span>
                        <span class="grid grid-cols-[minmax(0,1fr)_auto] items-start gap-x-3 gap-y-1 text-sm" data-record-name-row>
                            <span class="text-muted-foreground col-span-2 text-xs">Name</span>
                            <span class="font-mono break-all select-all" :title="fullName(record.name)" data-record-name>{{ record.name }}</span>
                            <CopyButton icon variant="ghost" :value="record.name" :label="`Copy ${recordKind(record)} name`" />
                        </span>
                        <span class="grid grid-cols-[minmax(0,1fr)_auto] items-start gap-x-3 gap-y-1 text-sm" data-record-value-row>
                            <span class="text-muted-foreground col-span-2 text-xs">Value</span>
                            <span class="font-mono break-all select-all" data-record-value>{{ record.value }}</span>
                            <CopyButton icon variant="ghost" :value="record.value" :label="`Copy ${recordKind(record)} value`" />
                        </span>
                    </span>
                </ListRow>
            </List>
            <p v-if="records.length && identity.domain_status !== 'verified'" class="text-muted-foreground text-xs" data-dns-wait>DNS can take a few hours to update after you add the records. {{ recheckLine }}</p>
            <Form v-if="check && identity.domain_status !== 'verified'" :action="check.url" method="post" :options="{ preserveScroll: true }" class="grid justify-items-start gap-3" #default="{ errors, processing }">
                <Alert v-if="errors.domain" variant="danger" live="alert" data-domain-check-error>{{ errors.domain }}</Alert>
                <Button type="submit" variant="secondary" :disabled="processing">{{ processing ? 'Checking…' : check.label }}</Button>
            </Form>
            <p v-if="lastChecked" class="text-muted-foreground text-xs" data-last-checked>Last checked {{ lastChecked }}</p>
        </SettingsSection>
    </Page>
</template>
