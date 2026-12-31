<script setup lang="ts">
import { Eye, EyeOff } from '@lucide/vue';
import { Toggle } from 'reka-ui';
import {
    computed,
    nextTick,
    onBeforeUnmount,
    onMounted,
    ref,
    useAttrs,
    useId,
    type PropType,
} from 'vue';
import Input from './Input.vue';
import type { Credential } from './passwordManagers';
import PasswordRules from './PasswordRules.vue';

// A password input with a show/hide toggle (Reka's Toggle holds the pressed state); the other attributes pass to the input. The toggle is a button in the Tab
// order after the input, named "Show password" ("Show value" for a secret) with `aria-pressed` saying whether it is shown: its name stays put while it toggles. `rules` (for a new password) shows
// the password rules under it (PasswordRules) and joins them to the input's description.
// `credential` (current-password, new-password) is a sign-in, register, reset or confirm-password field: a real `type="password"` input that password managers
// fill and save. Without it (`secret` for a value pasted in rather than remembered: an API key, a token, a signing secret) it invites none of them: a text
// input masked by `-webkit-text-security` until shown, so no browser offers to save it, with autocomplete="off", data-1p-ignore, data-lpignore and
// data-bwignore (Input's default, docs/password-managers.md), so a saved login is never filled into it and the form doesn't turn unsaved on load. A secret's
// toggle says "Show value". Spellcheck, autocapitalize and autocorrect are off, but an Android keyboard may still learn what is typed or pasted. The mask is
// visual only: a screen reader reads the value aloud, and copying it gives the plain text.
// It follows its form's `reset` (a native reset, or Inertia's whole-form reset): the value it holds becomes the input's reset value, so a re-render never
// writes the old password back. A reset of named fields only (Inertia's `reset-on-error` list) fires no event: the page clears its v-model.
defineOptions({ inheritAttrs: false });
// Declared at runtime so `credential` has a validator: current-password or new-password (an unknown one warns in development and opts nothing in).
const props = defineProps({
    invalid: Boolean,
    rules: Boolean,
    secret: Boolean,
    credential: {
        type: String as PropType<
            Extract<Credential, 'current-password' | 'new-password'>
        >,
        default: undefined,
        validator: (value: unknown) =>
            value === 'current-password' || value === 'new-password',
    },
});
// The credential the field holds: only current-password or new-password make it a password field; anything else (an unknown value, or Input's
// username and one-time-code) renders it as a secret.
const mode = computed(() =>
    props.credential === 'current-password' ||
    props.credential === 'new-password'
        ? props.credential
        : undefined,
);
const model = defineModel<string>();
const shown = ref(false);
const attrs = useAttrs();
const rulesId = `password-rules-${useId()}`;
const describedBy = computed(() =>
    props.rules
        ? [attrs['aria-describedby'], rulesId].filter(Boolean).join(' ')
        : (attrs['aria-describedby'] as string | undefined),
);
const noun = computed(() => (props.secret ? 'value' : 'password'));
const root = ref<HTMLElement | null>(null);
let owner: HTMLFormElement | null = null;
// The reset event fires before the browser resets the fields, so the value is read after it.
const followReset = () =>
    nextTick(
        () => (model.value = root.value?.querySelector('input')?.value ?? ''),
    );
onMounted(() => {
    owner = root.value?.closest('form') ?? null;
    owner?.addEventListener('reset', followReset);
});
onBeforeUnmount(() => owner?.removeEventListener('reset', followReset));
</script>
<template>
    <div ref="root" class="relative">
        <Input
            v-bind="attrs"
            v-model="model"
            :credential="mode"
            :aria-describedby="describedBy"
            :type="mode && !shown ? 'password' : 'text'"
            :invalid="invalid"
            :spellcheck="mode ? undefined : 'false'"
            :autocapitalize="mode ? undefined : 'off'"
            :autocorrect="mode ? undefined : 'off'"
            :class="[
                'pr-10',
                !mode && !shown && '[-webkit-text-security:disc]',
            ]"
        />
        <Toggle
            v-model="shown"
            :aria-label="`Show ${noun}`"
            class="text-muted-foreground hover:text-foreground focus-visible:ring-ring absolute inset-y-0 right-0 flex items-center rounded-r-md px-3 focus-visible:ring-2 focus-visible:outline-none focus-visible:ring-inset"
            data-password-toggle
        >
            <EyeOff v-if="shown" class="size-4" aria-hidden="true" />
            <Eye v-else class="size-4" aria-hidden="true" />
        </Toggle>
    </div>
    <PasswordRules v-if="rules" :id="rulesId" :value="model" />
</template>
