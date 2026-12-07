<script setup lang="ts">
import { ref } from 'vue';
import { Field, Input, Modal, RadioCardGroup } from '@kit/ui';

// Email sending's reply-to in a server-driven Modal: the form a reply-to fix (Registry::fix, MailIdentityController::replyToFix) opens anywhere in
// the app, with Cancel and Save in the Modal's footer. It saves through the section's own PUT, carrying the rest of the identity as it stands and the same version check,
// and posts `return` so the save goes back to the page the person came from (FixReturn::to). docs/settings-blockers.md.
const props = defineProps<{ title: string; action: string; identity: Tey.Kit.Features.Settings.Data.MailIdentityView; return?: string | null }>();
defineExpose({ props });

const replyToMode = ref(props.identity.reply_to_mode);
const replyInput = ref(props.identity.reply_to_address ?? '');
// The from address as stored: a send. domain is the subdomain mode, posted without send.; any other domain is the domain itself.
const subdomain = props.identity.domain?.startsWith('send.') === true;
const fromMode = props.identity.from_mode === 'platform' ? 'platform' : subdomain ? 'domain' : 'root';
const domain = props.identity.domain?.replace(/^send\./, '') ?? '';
</script>
<template>
    <Modal :title="title" size="md" description="Where replies to this workspace's mail go." :submit="{ label: 'Save', url: action, method: 'put' }" busy-label="Saving…">
        <div class="grid gap-6" data-reply-to-fix>
        <input type="hidden" name="expected_version" :value="String(identity.version)" />
        <input type="hidden" name="sender_name" :value="identity.sender_name ?? ''" />
        <input type="hidden" name="from_mode" :value="fromMode" />
        <template v-if="fromMode !== 'platform'">
            <input type="hidden" name="domain" :value="domain" />
            <input type="hidden" name="from_local" :value="identity.from_local" />
        </template>
        <input v-if="props.return" type="hidden" name="return" :value="props.return" />
        <Field id="reply-to-mode" name="reply_to_mode" label="Replies go to">
            <div class="grid gap-3">
                <RadioCardGroup
                    id="reply-to-mode"
                    v-model="replyToMode"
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
        </div>
    </Modal>
</template>
