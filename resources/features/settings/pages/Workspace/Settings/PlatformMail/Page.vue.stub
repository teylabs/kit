<script setup lang="ts">
import { Form } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import { Field, FormCard, Input, Page, SettingsSection, Textarea } from '@kit/ui';

// Platform mail, for the platform's operators: the mailing address and credit line at the foot of the platform's email, over the app's brand settings.
// Each field shows what an empty one keeps as its placeholder; nothing saved, mail reads as before. One Inertia <Form> in a FormCard (Save is a PUT visit),
// and a Preview of the footer that follows the form as it is typed.
const props = defineProps<Tey.Kit.Features.Settings.ViewModels.EditPlatformMailViewModel>();
defineExpose({ props });
const addressInput = ref(props.mail.mailing_address ?? '');
const creditInput = ref(props.mail.credit_text ?? '');
const linkInput = ref(props.mail.credit_url ?? '');
// The footer's sender line as Brand::mailBrand() prints it: the credit, the address (its lines joined with commas), then the support address.
const address = computed(() => addressInput.value.split('\n').map((line) => line.trim()).filter((line) => line !== '').join(', ') || props.mail.default_mailing_address);
const credit = computed(() => creditInput.value.trim() || props.mail.default_credit);
const linked = computed(() => creditInput.value.trim() !== '' && linkInput.value.trim() !== '');
const rest = computed(() => [address.value, props.mail.contact].filter((part) => part !== '').join(' · '));
</script>
<template>
    <Page md>
        <Form :action="save.url" method="put" :options="{ preserveScroll: true }" set-defaults-on-success>
            <FormCard title="Platform mail" description="The mailing address and credit line at the foot of the platform’s email. Leave a field empty to keep the app’s brand settings." busy-label="Saving…" :submit="save">
                <Field id="platform-mailing-address" name="mailing_address" label="Mailing address" description="At the foot of every email the platform sends. Required in commercial email in many places.">
                    <Textarea id="platform-mailing-address" v-model="addressInput" name="mailing_address" maxlength="500" rows="3" :placeholder="mail.default_mailing_address" autocomplete="street-address" />
                </Field>
                <Field id="credit-text" name="credit_text" label="Credit line" description="Who built or runs the platform, such as Built by Example Company.">
                    <Input id="credit-text" v-model="creditInput" name="credit_text" maxlength="100" :placeholder="mail.default_credit" />
                </Field>
                <Field id="credit-url" name="credit_url" label="Credit link" description="Where the credit line links. Leave empty for no link.">
                    <Input id="credit-url" v-model="linkInput" type="url" name="credit_url" maxlength="2048" placeholder="https://" />
                </Field>
            </FormCard>
        </Form>
        <SettingsSection title="Preview" description="The foot of the platform’s email, as you type." data-platform-mail-preview>
            <div class="text-muted-foreground grid gap-1 text-center text-xs break-words">
                <p data-footer-identity>{{ mail.default_identity }}</p>
                <p v-if="credit || rest" data-footer-sender>
                    <span v-if="credit" :class="linked && 'underline underline-offset-4'" data-footer-credit>{{ credit }}</span><template v-if="credit && rest"> · </template>{{ rest }}
                </p>
            </div>
        </SettingsSection>
    </Page>
</template>
