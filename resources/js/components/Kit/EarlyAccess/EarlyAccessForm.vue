<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, onMounted, ref, useId } from 'vue';
import Alert from '@/components/Kit/Feedback/Alert.vue';
import Button from '@/components/Kit/Form/Button.vue';
import Field from '@/components/Kit/Form/Field.vue';
import Input from '@/components/Kit/Form/Input.vue';
import InputCheckbox from '@/components/Kit/Form/InputCheckbox.vue';
import Select from '@/components/Kit/Form/Select.vue';
import Textarea from '@/components/Kit/Form/Textarea.vue';
import { loadTurnstile, type EarlyAccessFormView } from './earlyAccess';

/*
 * The early-access form (docs/early-access.md), for any public page: the fields the server sends from `kit.early_access.fields` (name and email first),
 * the shared Turnstile widget, an unticked "send me updates" box, a hidden bot trap (`website`) and the page's own path (`source`). Errors show by their
 * field; one about the form as a whole (a rate-limited check) shows as an alert above the button. Once sent, the thanks shows in its place.
 */
const props = defineProps<{ form: EarlyAccessFormView }>();
const uid = useId();
const initial: Record<string, string | boolean> = {
    website: '',
    token: '',
    wants_updates: false,
    source: '',
};
for (const field of props.form.fields) initial[field.key] = '';
const request = useForm(initial);
// The same reactive form, typed for v-model: text answers, and the updates box.
const text = request as unknown as Record<string, string>;
const flags = request as unknown as { wants_updates: boolean };
const done = ref(false);
const sent = computed(() => props.form.sent || done.value);
const widget = ref<HTMLElement | null>(null);
let widgetId: string | undefined;
let reset: (() => void) | null = null;
let remove: (() => void) | null = null;
onBeforeUnmount(() => remove?.());
const errors = computed(
    () => request.errors as Record<string, string | undefined>,
);
const formError = computed(() => errors.value.form ?? errors.value.token);

onMounted(async () => {
    request.source = window.location.pathname;
    if (!widget.value || props.form.siteKey === '') return;
    try {
        const turnstile = await loadTurnstile();
        if (!widget.value) return;
        widgetId = turnstile.render(widget.value, {
            sitekey: props.form.siteKey,
            action: props.form.turnstileAction,
            callback: (token: string) => (request.token = token),
            'expired-callback': () => (request.token = ''),
            'error-callback': () => (request.token = ''),
        });
        reset = () => turnstile.reset(widgetId);
        remove = () => turnstile.remove?.(widgetId);
    } catch {
        // No widget: the server answers with the token's message, so the person learns to try again.
    }
});

function submit() {
    request.post(props.form.action, {
        preserveScroll: true,
        onSuccess: () => {
            if (Object.keys(request.errors).length === 0) done.value = true;
        },
        // A token is good once: a refused send needs a fresh one.
        onError: () => {
            request.token = '';
            reset?.();
        },
    });
}
</script>

<template>
    <div
        v-if="sent"
        class="border-border bg-card text-card-foreground grid content-start gap-2 rounded-xl border p-6 shadow-sm [--avatar-ring:var(--card)]"
        role="status"
        data-early-access-sent
    >
        <h3 class="text-lg font-semibold">{{ form.thanks.heading }}</h3>
        <p v-if="form.thanks.body" class="text-muted-foreground leading-7">
            {{ form.thanks.body }}
        </p>
    </div>
    <form
        v-else
        class="border-border bg-card text-card-foreground grid gap-5 rounded-xl border p-6 shadow-sm [--avatar-ring:var(--card)] sm:grid-cols-6"
        novalidate
        data-early-access-form
        @submit.prevent="submit"
    >
        <Field
            v-for="field in form.fields"
            :id="`${uid}-${field.key}`"
            :key="field.key"
            :name="field.key"
            :label="field.label"
            :error="errors[field.key]"
            :class="
                field.type === 'textarea' ? 'sm:col-span-6' : 'sm:col-span-3'
            "
            :data-early-access-field="field.key"
        >
            <Textarea
                v-if="field.type === 'textarea'"
                :id="`${uid}-${field.key}`"
                v-model="text[field.key]"
                :name="field.key"
                rows="3"
                :maxlength="field.max"
                :placeholder="field.placeholder ?? undefined"
                :required="field.required"
                :invalid="!!errors[field.key]"
            />
            <Select
                v-else-if="field.type === 'select'"
                :id="`${uid}-${field.key}`"
                v-model="text[field.key]"
                :name="field.key"
                :options="field.options"
                :placeholder="field.placeholder ?? 'Choose one'"
                :required="field.required"
                :invalid="!!errors[field.key]"
            />
            <Input
                v-else
                :id="`${uid}-${field.key}`"
                v-model="text[field.key]"
                :name="field.key"
                :type="
                    field.type === 'phone'
                        ? 'tel'
                        : field.type === 'email'
                          ? 'email'
                          : 'text'
                "
                :maxlength="field.max"
                :placeholder="field.placeholder ?? undefined"
                :autocomplete="field.autocomplete ?? undefined"
                :required="field.required"
                :invalid="!!errors[field.key]"
            />
        </Field>
        <div class="sm:col-span-6">
            <InputCheckbox
                :id="`${uid}-updates`"
                v-model="flags.wants_updates"
                name="wants_updates"
                :description="form.updates.description ?? undefined"
                data-early-access-updates
                >{{ form.updates.label }}</InputCheckbox
            >
        </div>
        <!-- Left empty by people, who never see it; a bot that fills it is thanked and nothing is kept. -->
        <div class="sr-only" aria-hidden="true">
            <label :for="`${uid}-website`">Website</label>
            <input
                :id="`${uid}-website`"
                v-model="text.website"
                type="text"
                name="website"
                tabindex="-1"
                autocomplete="off"
                data-1p-ignore
                data-lpignore="true"
                data-bwignore
            />
        </div>
        <div ref="widget" class="sm:col-span-6" data-early-access-turnstile />
        <Alert
            v-if="formError"
            variant="danger"
            class="sm:col-span-6"
            role="alert"
            data-early-access-error
            >{{ formError }}</Alert
        >
        <div class="sm:col-span-6">
            <Button
                type="submit"
                :disabled="request.processing"
                data-early-access-submit
                >{{ request.processing ? 'Sending…' : form.submit }}</Button
            >
        </div>
    </form>
</template>
