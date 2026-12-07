<script setup lang="ts">
import { Button, Field, InputCheckbox, InputSelect, Page, Stack } from '@kit/ui';
import { computed, onMounted, onUnmounted, ref } from 'vue';

// Passport's consent screen for an AI assistant: who is asking, what it asks for in plain words, and the workspace its connection is bound to. Approve and Deny are
// plain form posts, not Inertia visits: each ends in a redirect to the assistant's own address, which an XHR visit cannot follow.
const props = defineProps<Tey.Kit.Features.Mcp.ViewModels.AuthorizeViewModel>();
const workspace = ref<number | null>(props.workspace);
const options = computed(() => props.workspaces.map((choice) => ({ value: choice.id, label: choice.name })));
// Several workspaces: one box each, the current one ticked, and "every workspace, including new ones", which ticks them all.
const ticked = ref<Record<number, boolean>>(Object.fromEntries(props.workspaces.map((choice) => [choice.id, choice.id === props.workspace])));
const every = ref(false);
const chosen = computed(() => props.workspaces.filter((choice) => every.value || ticked.value[choice.id]).map((choice) => choice.id));
const primary = computed(() => (workspace.value !== null && chosen.value.includes(workspace.value) ? workspace.value : (chosen.value[0] ?? null)));
// Show which choice is on its way, block a second submit, and reset when the browser restores this page from the back-forward cache.
const sent = ref<'approve' | 'deny' | null>(null);
function submit(event: Event, choice: 'approve' | 'deny') {
    if (sent.value !== null) {
        event.preventDefault();
        return;
    }
    sent.value = choice;
}
const restore = (event: PageTransitionEvent) => {
    if (event.persisted) sent.value = null;
};
onMounted(() => window.addEventListener('pageshow', restore));
onUnmounted(() => window.removeEventListener('pageshow', restore));
</script>
<template>
    <Page xs :heading="false">
        <!-- A compact consent card (docs/page-rhythm.md): the request and its scopes are one block (gap-4), Approve and Deny one decision (gap-3). -->
        <Stack>
            <div class="space-y-2">
                <h1 class="font-display text-2xl font-semibold tracking-tight" data-consent-title>Connect {{ client }}</h1>
                <p class="text-sm text-muted-foreground" data-consent-summary>{{ client }} is asking to work with your account. It can only do what your role allows, and you can revoke it at any time.</p>
                <p v-if="redirect_host" class="text-sm" data-consent-redirect-host>After you approve, you will be sent to <strong>{{ redirect_host }}</strong>.</p>
                <p v-if="registered" class="text-sm text-muted-foreground" data-consent-unverified>Unverified app: "{{ client }}" is the name it gave itself. Check that <strong>{{ redirect_host }}</strong> is where you expect to go; if not, deny.</p>
            </div>
            <ul class="grid list-disc gap-1 pl-5 text-sm" data-consent-scopes>
                <li v-for="scope in scopes" :key="scope.key" :data-scope="scope.key">{{ scope.label }}</li>
            </ul>
        </Stack>
        <Stack class="gap-3">
            <form v-if="workspaces.length" :action="approve_url" method="post" class="grid gap-4" data-kit-consent="approve" @submit="submit($event, 'approve')">
                <input type="hidden" name="_token" :value="csrf_token" />
                <input type="hidden" name="auth_token" :value="auth_token" />
                <Field v-if="workspaces.length === 1" id="consent-workspace" label="Workspace" description="The agent works in this workspace only.">
                    <InputSelect id="consent-workspace" v-model="workspace" name="workspace" :options="options" />
                </Field>
                <fieldset v-else class="grid gap-2" data-consent-workspaces>
                    <legend class="text-sm font-medium">Workspaces</legend>
                    <p class="text-sm text-muted-foreground">The agent works only in the workspaces you tick. Each workspace's owners can revoke it there.</p>
                    <input v-if="primary !== null" type="hidden" name="workspace" :value="primary" />
                    <template v-for="id in chosen" :key="id"><input type="hidden" name="workspaces[]" :value="id" /></template>
                    <InputCheckbox v-for="choice in workspaces" :id="`consent-workspace-${choice.id}`" :key="choice.id" v-model="ticked[choice.id]" :disabled="every" :data-workspace="choice.id">{{ choice.name }}</InputCheckbox>
                    <InputCheckbox id="consent-all-workspaces" v-model="every" name="all_workspaces" value="1" data-consent-all description="Includes workspaces you join later, while you are a member there.">Every workspace, including new ones</InputCheckbox>
                </fieldset>
                <fieldset v-if="grants.length" class="grid gap-2" data-consent-grants>
                    <legend class="text-sm font-medium">Also allow</legend>
                    <p class="text-sm text-muted-foreground">Off unless you tick it. A blanket approval never includes these.</p>
                    <InputCheckbox v-for="grant in grants" :id="`grant-${grant.scope}`" :key="grant.scope" name="grants[]" :value="grant.scope" :checked="grant.checked" :data-grant="grant.scope">{{ grant.label }}: {{ grant.explains }}</InputCheckbox>
                </fieldset>
                <Button type="submit" class="w-full" :disabled="sent !== null || (workspaces.length === 1 ? workspace === null : chosen.length === 0)" :aria-busy="sent === 'approve'" data-test="consent-approve">{{ sent === 'approve' ? 'Connecting…' : 'Approve' }}</Button>
            </form>
            <p v-else class="text-sm text-muted-foreground" data-consent-no-workspace>You have no workspace you can connect an agent to. Ask a workspace owner for access, then try again.</p>
            <form :action="deny_url" method="post" class="grid" data-kit-consent="deny" @submit="submit($event, 'deny')">
                <input type="hidden" name="_token" :value="csrf_token" />
                <input type="hidden" name="_method" value="DELETE" />
                <input type="hidden" name="auth_token" :value="auth_token" />
                <Button type="submit" variant="secondary" class="w-full" :disabled="sent !== null" :aria-busy="sent === 'deny'" data-test="consent-deny">{{ sent === 'deny' ? 'Cancelling…' : 'Deny' }}</Button>
            </form>
        </Stack>
    </Page>
</template>
