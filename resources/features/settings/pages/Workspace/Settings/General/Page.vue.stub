<script setup lang="ts">
import { Form } from '@inertiajs/vue3';
import { Field, FormCard, FormFieldset, Input, LockedForm, Page, RadioCardGroup, TimezoneSelect } from '@kit/ui';
import { ref, watch } from 'vue';

// General settings: Inertia's <Form> (uncontrolled; every control submits a named value) in a FormCard. `save` is the server's action: absent for a viewer whose role can only read: LockedForm then makes every control read-only and puts its notice where Save was. Transferring ownership and leaving are not here: they
// are offered where they apply (Make owner on a member's row in People, Leave workspace in the workspace menu), and only to someone who can use them.
// Date & time groups the workspace's regional settings: its time zone, then its time format, shown only when the app keeps one (`settings.clock` is null
// otherwise; Registry::workspaceClockUsing) and saved through the app's setter.
const props = defineProps<Tey.Kit.Features.Settings.ViewModels.EditSettingsViewModel>();
defineExpose({ props });
const clock = ref<string | null>(props.settings.clock);
watch(() => props.settings.clock, (value) => (clock.value = value));
const clocks = [
    { value: '12h', label: '12-hour', description: '3:30 PM' },
    { value: '24h', label: '24-hour', description: '15:30' },
    { value: 'auto', label: 'Automatic', description: 'Each person’s language decides.' },
];
</script>
<template>
    <Page md>
        <Form :action="save?.url ?? ''" method="put" :options="{ preserveScroll: true }" set-defaults-on-success>
            <LockedForm :save="save">
                <FormCard title="General" description="How this workspace is named, and the time zone and time format it keeps." busy-label="Saving…" :submit="save ?? undefined">
                    <Input type="hidden" name="expected_version" :model-value="String(settings.version)" />
                    <Input type="hidden" name="intent_key" :model-value="intent_key" />
                    <Field id="display-name" name="display_name" label="Display name" :span="4">
                        <Input id="display-name" name="display_name" :model-value="settings.display_name" required maxlength="120" />
                    </Field>
                    <FormFieldset title="Date &amp; time" :level="3" data-date-time>
                        <Field id="timezone" name="timezone" label="Time zone" :span="4">
                            <TimezoneSelect id="timezone" name="timezone" :model-value="settings.timezone" />
                        </Field>
                        <Field v-if="settings.clock != null" id="clock" name="clock" label="Time format" :span="6">
                            <RadioCardGroup id="clock" v-model="clock" name="clock" :options="clocks" :columns="3" :disabled="!save" />
                        </Field>
                    </FormFieldset>
                </FormCard>
            </LockedForm>
        </Form>
    </Page>
</template>
