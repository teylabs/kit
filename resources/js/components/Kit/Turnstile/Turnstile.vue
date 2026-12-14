<script setup lang="ts">
import { onBeforeUnmount, onMounted, ref } from 'vue';

/**
 * teylabs.com's shared Turnstile widget (docs/turnstile.md). Renders the challenge with this form's `action`, writes the token to a hidden
 * `name` field (cf-turnstile-response by default) and to v-model, and clears it when the token expires or fails. The server checks it with
 * HttpTurnstileVerifier::request($request, $action). Call `reset()` after a refused submit.
 */
const props = withDefaults(
    defineProps<{ siteKey: string; action: string; name?: string }>(),
    { name: 'cf-turnstile-response' },
);
const token = defineModel<string>({ default: '' });
const SCRIPT =
    'https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit';
type Api = {
    render: (el: HTMLElement, o: Record<string, unknown>) => string;
    reset: (id: string) => void;
    remove?: (id: string) => void;
};
let loading: Promise<Api> | null = null;
function load(): Promise<Api> {
    const ready = (window as unknown as { turnstile?: Api }).turnstile;
    if (ready) return Promise.resolve(ready);
    loading ??= new Promise((resolve, reject) => {
        const script = document.createElement('script');
        script.src = SCRIPT;
        script.async = true;
        script.onload = () => {
            const loaded = (window as unknown as { turnstile?: Api }).turnstile;
            if (loaded) resolve(loaded);
            else reject(new Error('Turnstile did not load.'));
        };
        script.onerror = () => {
            loading = null;
            reject(new Error('Turnstile did not load.'));
        };
        document.head.appendChild(script);
    });
    return loading;
}
const el = ref<HTMLElement | null>(null);
let api: Api | null = null;
let id: string | null = null;
onMounted(async () => {
    if (!el.value || props.siteKey === '') return;
    try {
        api = await load();
        if (!el.value) return;
        id = api.render(el.value, {
            sitekey: props.siteKey,
            action: props.action,
            callback: (t: string) => (token.value = t),
            'expired-callback': () => (token.value = ''),
            'error-callback': () => (token.value = ''),
        });
    } catch {
        // No widget: the server finds no token and refuses, so the person can try again.
    }
});
onBeforeUnmount(() => {
    if (api && id) api.remove?.(id);
});
function reset() {
    token.value = '';
    if (api && id) api.reset(id);
}
defineExpose({ reset });
</script>
<template>
    <div data-turnstile>
        <div ref="el" />
        <input type="hidden" :name="name" :value="token" />
    </div>
</template>
