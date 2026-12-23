<script setup lang="ts">
import { Form, router } from '@inertiajs/vue3';
import { Alert, Avatar, Button, Dialog, Field, FileInput, FormActions, FormCard, Input, Page, RadioCardGroup, Section, TimezoneSelect } from '@kit/ui';
import { computed, onBeforeUnmount, ref, watch } from 'vue';

// Your profile: your name and email address (Fortify's update; a changed address stays unconfirmed until its link is followed) and your photo. The photo
// can be removed in the danger zone, after a confirmation. Initials show wherever there is no photo. Date & time holds your regional preferences, saved
// together: the time zone your dates and times show in, then the time format, which decides how times of day show to you, here and in mail: the
// workspace's (its own setting, else the locale's), or without workspaces your language's own, or 12- or 24-hour.
const props = defineProps<Tey.Kit.Features.SessionUi.ViewModels.ProfileViewModel>();
const clock = ref<string>(props.clock);
watch(() => props.clock, (value) => (clock.value = value));
const clocks = [
    props.workspace_clock
        ? { value: 'workspace', label: 'Use workspace setting', description: 'The workspace’s clock, or your language’s own.' }
        : { value: 'workspace', label: 'Automatic', description: 'Your language’s own clock.' },
    { value: '12h', label: '12-hour', description: '3:30 PM' },
    { value: '24h', label: '24-hour', description: '15:30' },
];
const chosen = ref<File | null>(null);
const preview = ref<string | null>(null);
watch(chosen, (file) => {
    if (preview.value) URL.revokeObjectURL(preview.value);
    preview.value = file ? URL.createObjectURL(file) : null;
});
onBeforeUnmount(() => preview.value && URL.revokeObjectURL(preview.value));
const shown = computed(() => preview.value ?? props.avatar?.url ?? null);
const shown2x = computed(() => (preview.value ? null : props.avatar?.url_2x ?? null));
function remove() { router.delete(props.store_url, { preserveScroll: true }); }
</script>
<template>
    <Page md>
            <Alert v-if="notice" variant="info" live="status" data-account-notice>{{ notice }}</Alert>
            <Form :action="profile_url" method="put" :options="{ preserveScroll: true }" set-defaults-on-success>
                <FormCard title="Profile" description="Your name and email address." submit-label="Save">
                    <Field id="profile-name" name="name" label="Name" :span="3"><Input id="profile-name" name="name" :model-value="name" required autocomplete="name" /></Field>
                    <Field id="profile-email" name="email" label="Email address" :span="3" :description="email_verified ? undefined : 'This address is not confirmed yet. Follow the link we sent to confirm it.'"><Input id="profile-email" name="email" type="email" :model-value="email" required autocomplete="email" /></Field>
                </FormCard>
            </Form>
            <Form v-if="!email_verified" :action="verify_url" method="post" :options="{ preserveScroll: true }">
                <FormActions submit-label="Send the confirmation link again" busy-label="Sending…" :cancel="false" :sticky="false" :warn-on-leave="false" />
            </Form>
            <Form :action="clock_url" method="put" :options="{ preserveScroll: true }" set-defaults-on-success data-clock-form>
                <FormCard title="Date & time" description="How dates and times show to you, on pages and in email." submit-label="Save date & time">
                    <Field id="timezone" name="timezone" label="Time zone" :span="4">
                        <TimezoneSelect id="timezone" name="timezone" :model-value="timezone" />
                    </Field>
                    <Field id="clock" name="clock" label="Time format" :span="6">
                        <RadioCardGroup id="clock" v-model="clock" name="clock" :options="clocks" :columns="3" />
                    </Field>
                </FormCard>
            </Form>
            <Form :action="store_url" method="post" :options="{ preserveScroll: true }" reset-on-success @success="chosen = null">
                <FormCard title="Photo" :description="`A square photo, JPEG, PNG or WebP, up to ${max_kb} KB. Your initials show until you add one.`" :submit-label="avatar ? 'Replace photo' : 'Upload photo'" busy-label="Uploading…">
                    <div class="col-span-6 flex items-center gap-4">
                        <Avatar :initials="initials" :src="shown" :src2x="shown2x" large />
                        <p class="text-sm font-medium">{{ name }}</p>
                    </div>
                    <Field id="avatar" name="avatar" label="Choose a photo" :span="6">
                        <FileInput id="avatar" v-model="chosen" name="avatar" accept="image/jpeg,image/png,image/webp" dropzone :max-bytes="max_kb * 1024" label="a photo" />
                    </Field>
                </FormCard>
            </Form>
            <Section v-if="avatar" title="Remove photo" description="Your photo is deleted and your initials show instead.">
                <Dialog variant="danger" title="Remove your photo?" description="Your photo is deleted. You can upload another any time." confirm-label="Remove photo" @confirm="remove">
                    <Button variant="secondary" type="button">Remove photo</Button>
                </Dialog>
            </Section>
    </Page>
</template>
