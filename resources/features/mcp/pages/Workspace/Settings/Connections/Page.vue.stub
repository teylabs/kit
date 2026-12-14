<script setup lang="ts">
import { Form, router } from '@inertiajs/vue3';
import { Alert, Button, DataTable, Field, FormCard, Input, InputCheckbox, InputSelect, List, ListRow, Page, SettingsSection } from '@kit/ui';
import { computed, ref, watch } from 'vue';

// AI assistants: connect assistants like Claude or ChatGPT to this workspace over MCP. The server sends the address and the "add an assistant" cards (a one-click link, a
// command, or steps); an assistant that has signed in shows up under "Waiting for your approval" until you approve it, and the connected ones are a table with Revoke.
// The way to add one is a SettingsSection: the address, then a List with a row per assistant (its one-click link a kit Button at the row's end). With no
// connection and no way to add one, the table's own empty state says so.
const props = defineProps<Tey.Kit.Features.Mcp.ViewModels.ConnectionsViewModel>();
const options = computed(() => props.pending.map((token) => ({ value: token.id, label: token.label })));
// InputSelect is controlled: the chosen assistant lives here, and its hidden input submits it.
const chosenToken = ref<string | null>(null);
// An approval refreshes `pending` without a remount: a choice that left the list is dropped, so the next approval can't resubmit it.
watch(options, (list) => {
    if (chosenToken.value !== null && !list.some((option) => option.value === chosenToken.value)) chosenToken.value = null;
});
const copied = ref<string | null>(null);
async function copy(text: string, key: string) {
    try {
        await navigator.clipboard.writeText(text);
        copied.value = key;
        setTimeout(() => (copied.value = null), 2000);
    } catch {
        copied.value = null;
    }
}
const empty = computed(() => !props.approve && props.table.rows.length === 0);
</script>
<template>
    <Page md>
        <Form v-if="approve" :action="approve.url" method="post" :options="{ preserveScroll: true }" reset-on-success>
            <FormCard title="Waiting for your approval" description="An agent signed in and is asking to use this workspace. Choose it and what it may do." :submit="approve" busy-label="Approving…" :cancel="false" :sticky="false">
                <Input type="hidden" name="intent_key" :model-value="intent_key" />
                <Field id="token" name="token_id" label="Agent" :span="6">
                    <InputSelect id="token" v-model="chosenToken" name="token_id" :options="options" placeholder="Choose an agent" />
                </Field>
                <div class="col-span-6 grid gap-3">
                    <template v-for="scope in scopes" :key="scope.key">
                        <template v-if="scope.required"><Input type="hidden" name="scopes[]" :model-value="scope.key" /><p class="text-sm text-muted-foreground">{{ scope.description }} (always included)</p></template>
                        <InputCheckbox v-else :id="`scope-${scope.key}`" name="scopes[]" :value="scope.key">{{ scope.description }}</InputCheckbox>
                    </template>
                </div>
            </FormCard>
        </Form>
        <DataTable v-if="table.rows.length || (!cards && allowed)" :table="table as never" :toolbar="false" :empty="{ title: 'No agents are connected', description: 'Agents that are approved for this workspace show up here.', icon: 'list' }" @act="() => undefined" />
        <Alert v-if="!allowed" data-mcp-not-allowed>Agents can't connect to this workspace. You can still revoke the connections listed here.</Alert>
        <SettingsSection v-else-if="cards" :title="empty ? 'Connect an agent' : 'Add an agent'" :description="empty ? 'Let agents like Claude or ChatGPT work with this workspace over MCP. They only see what you approve, and you can revoke access at any time.' : 'Give it this address, then approve it here when it signs in.'">
            <div class="flex flex-wrap items-center gap-2" data-mcp-address>
                <code class="min-w-0 flex-1 rounded-md bg-muted px-3 py-2 text-sm break-all">{{ server_url }}</code>
                <Button variant="secondary" type="button" data-copy="address" @click="copy(server_url, 'address')">{{ copied === 'address' ? 'Copied' : 'Copy address' }}</Button>
            </div>
            <List label="Agents you can connect" data-assistant-cards>
                <ListRow v-for="client in assistants" :key="client.key" :data-assistant="client.key">
                    <span class="text-sm font-medium" data-assistant-name>{{ client.label }}</span>
                    <span class="text-muted-foreground text-sm">{{ client.summary }}</span>
                    <span v-if="client.command" class="mt-2 grid justify-items-start gap-2">
                        <code class="w-full rounded-md bg-muted px-3 py-2 text-xs break-all">{{ client.command }}</code>
                        <Button variant="secondary" size="sm" type="button" :data-copy="client.key" @click="copy(client.command, client.key)">{{ copied === client.key ? 'Copied' : 'Copy command' }}</Button>
                    </span>
                    <ol class="text-muted-foreground mt-2 grid list-decimal gap-1 pl-5 text-sm">
                        <li v-for="step in client.steps" :key="step">{{ step }}</li>
                    </ol>
                    <template v-if="client.install" #control>
                        <Button :href="client.install.url" external type="button" variant="secondary" data-install>{{ client.install.label }}</Button>
                    </template>
                </ListRow>
            </List>
        </SettingsSection>
    </Page>
</template>
