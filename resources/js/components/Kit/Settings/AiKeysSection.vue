<script setup lang="ts">
import { router, usePage } from '@inertiajs/vue3';
import { computed, nextTick, ref, watch } from 'vue';
import type { ActionDescriptor } from '@/components/Kit/Action/actionPlacement';
import CollectionCard from '@/components/Kit/Card/CollectionCard.vue';
import { formatDateTime } from '@/components/Kit/Data/dateTime';
import { useClock, useTimezone } from '@/components/Kit/Data/useTimezone';
import Alert from '@/components/Kit/Feedback/Alert.vue';
import Badge from '@/components/Kit/Feedback/Badge.vue';
import Field from '@/components/Kit/Form/Field.vue';
import Input from '@/components/Kit/Form/Input.vue';
import InputSelect from '@/components/Kit/Form/InputSelect.vue';
import ModelSelect from '@/components/Kit/Form/ModelSelect.vue';
import PasswordInput from '@/components/Kit/Form/PasswordInput.vue';
import ConnectionCard from '@/components/Kit/Layout/ConnectionCard.vue';
import type { CollectionSectionData } from '@/components/Kit/Layout/collectionSection';
import List from '@/components/Kit/Layout/List.vue';
import ListRow from '@/components/Kit/Layout/ListRow.vue';
import Stack from '@/components/Kit/Layout/Stack.vue';
import Dialog from '@/components/Kit/Overlay/Dialog.vue';
import Modal from '@/components/Kit/Overlay/Modal.vue';
import {
    AI_KEY_STATUSES,
    maskedKey,
    movedOrder,
    type AiKeyRow,
    type AiKeysSectionProps,
} from './aiKeys';

/*
 * Settings › Agent Integration's AI keys (docs/ai-keys.md): an app mounts it with kit.mcp.page.sections (`'component' => 'AiKeys'`), its props built by
 * Tey\Kit\Support\AiKeysSection::props(). One CollectionCard, "Keys", with the keys in the order they are tried. Each key is a ListRow: its label and status,
 * then its provider, model, masked key ("•••• 1234"), use and last test, with the switch at its end and a menu (Test, Edit, Move up, Move down, Remove).
 * "Add key" is the card's header action and opens the kit Modal: Provider, Model (ModelSelect, on the kit's AiModels list), Label, then "{Provider} API key".
 * Edit opens the saved key as a ConnectionCard (its provider, model, masked key, last test and error, with Test) above Model, Label and an optional
 * replacement key. Remove asks first, saying what is kept and that the key can be added again. Every write is the server's descriptor (`add`, `reorder` and
 * each row's `save`, `remove`, `check`); without them a viewer sees the keys, read-only. A key is never sent to the browser, and the key fields are secrets.
 */
const props = defineProps<AiKeysSectionProps>();
const providers = computed(() =>
    Object.entries(props.models).map(([value, provider]) => ({
        value,
        label: provider.label,
    })),
);
const timezone = useTimezone();
const clock = useClock();
const card = computed<CollectionSectionData>(() => ({
    title: 'Keys',
    description:
        props.keys.length > 1
            ? 'Tried in this order: when one fails, the next answers.'
            : null,
    state: props.keys.length ? 'ready' : 'empty',
    empty: {
        title: 'No keys yet',
        description: 'Add a provider key so this workspace can use AI.',
    },
    actions: props.add
        ? [{ ...props.add, key: 'add', intent: 'panel', icon: 'plus' }]
        : [],
    seeAll: props.usage
        ? { label: 'Usage log', url: props.usage, linkTitle: false }
        : null,
}));

// A key's second line: provider, model, masked key, its 30-day use, then its last error or when it was last tested (relative, in the viewer's zone).
function details(key: AiKeyRow): string {
    const use = key.usage
        ? `${key.usage.calls} ${key.usage.calls === 1 ? 'call' : 'calls'}${key.usage.failed ? ` (${key.usage.failed} failed)` : ''} in 30 days`
        : null;
    const last =
        key.last_error ??
        (key.checked_at
            ? `tested ${formatDateTime(key.checked_at, 'relative', { timezone: timezone.value, clock: clock.value })}`
            : null);
    return [
        key.provider_label,
        key.model_name,
        maskedKey(key.key_hint),
        use,
        last,
    ]
        .filter(Boolean)
        .join(' · ');
}

const busy = ref<string | null>(null);
// The section's own visits keep its state, so a Test from an open Edit leaves Edit open with the result (or the refusal) in it.
const visit = {
    preserveScroll: true,
    preserveState: true,
    onFinish: () => (busy.value = null),
};
function toggle(key: AiKeyRow, on: boolean) {
    if (!key.save) return;
    busy.value = key.id;
    router.put(
        key.save.url,
        { enabled: on, lock_version: key.lock_version },
        visit,
    );
}
function test(key: AiKeyRow) {
    if (!key.check) return;
    busy.value = key.id;
    router.post(key.check.url, {}, visit);
}
function move(key: AiKeyRow, offset: -1 | 1) {
    if (!props.reorder) return;
    const ids = props.keys.map((each) => each.id);
    router.put(
        props.reorder.url,
        { ids: movedOrder(ids, key.id, offset) },
        visit,
    );
}

// A key's menu: every item is handled here (`intercept`), so none is a visit of its own.
const intercepted = ['test', 'edit', 'up', 'down', 'remove'];
function menu(key: AiKeyRow, index: number): ActionDescriptor[] {
    const item = (
        itemKey: string,
        label: string,
        extra: Partial<ActionDescriptor> = {},
    ): ActionDescriptor => ({
        key: itemKey,
        label,
        url: '#',
        method: 'get',
        destructive: false,
        confirm: null,
        ...extra,
    });
    const count = props.keys.length;
    return [
        ...(key.check
            ? [
                  item('test', busy.value === key.id ? 'Testing…' : 'Test', {
                      disabled: busy.value === key.id,
                      icon: 'refresh-cw',
                  }),
              ]
            : []),
        ...(key.save ? [item('edit', 'Edit', { icon: 'pencil' })] : []),
        ...(props.reorder && count > 1
            ? [
                  item('up', 'Move up', {
                      disabled: index === 0,
                      reason: 'Already tried first',
                      icon: 'arrow-up',
                  }),
                  item('down', 'Move down', {
                      disabled: index === count - 1,
                      reason: 'Already tried last',
                      icon: 'arrow-down',
                  }),
              ]
            : []),
        ...(key.remove
            ? [item('remove', 'Remove', { destructive: true, icon: 'trash' })]
            : []),
    ];
}
const editing = ref<AiKeyRow | null>(null);
const editOpen = ref(false);
const removing = ref<AiKeyRow | null>(null);
const removeOpen = ref(false);
// The Modal and the Dialog mount for the key they're about, then open: a kit Modal opens on a change of `open`, not when it mounts open.
async function choose(key: AiKeyRow, action: ActionDescriptor) {
    if (action.key === 'test') test(key);
    else if (action.key === 'up' || action.key === 'down')
        move(key, action.key === 'up' ? -1 : 1);
    else if (action.key === 'edit') {
        editing.value = key;
        await nextTick();
        editOpen.value = true;
    } else if (action.key === 'remove') {
        removing.value = key;
        await nextTick();
        removeOpen.value = true;
    }
}

// Add a key: the provider leads, and its label names the key field ("Anthropic API key"). ModelSelect moves to a new provider's default.
const adding = ref(false);
const provider = ref(providers.value[0]?.value ?? '');
const model = ref<string | null>(null);
const providerLabel = computed(
    () => props.models[provider.value]?.label ?? 'Provider',
);
function resetAdd() {
    provider.value = providers.value[0]?.value ?? '';
    model.value = null;
}

// Edit: the saved key as a connection (a failed test is the card's error), with Test while it is open. Its model starts at the saved one.
const editModel = ref<string | null>(null);
watch(editing, (key) => (editModel.value = key?.model ?? null));
const editSubmit = computed(() =>
    editing.value?.save
        ? {
              label: 'Save',
              url: editing.value.save.url,
              method: editing.value.save.method,
          }
        : undefined,
);
const editState = computed(() => {
    const key = editing.value;
    if (!key) return null;
    const extra =
        key.status === 'untested'
            ? 'Not tested yet'
            : key.status === 'off'
              ? 'Switched off'
              : null;
    return {
        status:
            busy.value === key.id
                ? ('checking' as const)
                : key.status === 'failed'
                  ? ('error' as const)
                  : ('connected' as const),
        description: [key.model_name, extra].filter(Boolean).join(' · '),
        actions: key.check
            ? [{ ...key.check, key: 'test', label: 'Test' }]
            : [],
    };
});
// An open key follows the page's fresh props (a test's result, a save elsewhere), and closes when it is gone.
watch(
    () => props.keys,
    (keys) => {
        if (editing.value)
            editing.value =
                keys.find((key) => key.id === editing.value!.id) ?? null;
    },
);

const removeAction = computed(() =>
    removing.value?.remove
        ? {
              url: removing.value.remove.url,
              method: removing.value.remove.method,
          }
        : undefined,
);

// A refused toggle, test, move or stale save, said above the keys; a field's own error stays in its Modal. While Edit is open, a refused Test (and a stale
// save, which FormActions shows) is said inside it, where the person is looking.
const page = usePage();
const bag = computed(
    () => (page.props.errors ?? {}) as Record<string, string | undefined>,
);
const errors = computed(() =>
    [
        ...new Set([
            editOpen.value ? null : bag.value.key,
            bag.value.ids,
            editOpen.value ? null : bag.value.lock_version,
        ]),
    ].filter((error): error is string => !!error),
);
</script>
<template>
    <Stack data-ai-keys-section>
        <CollectionCard
            :section="card"
            :level="2"
            size="section"
            data-ai-keys
            @action="adding = true"
        >
            <Stack>
                <Alert
                    v-for="error in errors"
                    :key="error"
                    variant="danger"
                    live="alert"
                    data-ai-keys-error
                    >{{ error }}</Alert
                >
                <List v-if="keys.length" label="Keys">
                    <ListRow
                        v-for="(key, index) in keys"
                        :key="key.id"
                        :title="key.label"
                        :description="details(key)"
                        :on="key.enabled"
                        :switch-disabled="busy === key.id"
                        :switch-readonly="!key.save"
                        :menu="menu(key, index)"
                        :intercept="intercepted"
                        noun="key"
                        :data-ai-key="key.id"
                        @update:on="(on: boolean) => toggle(key, on)"
                        @act="(action: ActionDescriptor) => choose(key, action)"
                    >
                        <template #meta>
                            <Badge
                                :tone="AI_KEY_STATUSES[key.status].tone"
                                dot
                                data-key-status
                                >{{ AI_KEY_STATUSES[key.status].label }}</Badge
                            >
                        </template>
                    </ListRow>
                </List>
            </Stack>
        </CollectionCard>
        <Modal
            v-if="add"
            v-model:open="adding"
            title="Add a key"
            :description="
                keys.length
                    ? 'A new key goes to the bottom of the list.'
                    : undefined
            "
            size="md"
            :submit="add"
            busy-label="Adding…"
            data-ai-key-add
            @closed="resetAdd"
        >
            <Field id="ai-key-provider" name="provider" label="Provider">
                <InputSelect
                    id="ai-key-provider"
                    v-model="provider"
                    name="provider"
                    :options="providers"
                />
            </Field>
            <Field id="ai-key-model" name="model" label="Model">
                <ModelSelect
                    id="ai-key-model"
                    v-model="model"
                    name="model"
                    :models="models"
                    :provider="provider"
                />
            </Field>
            <Field
                id="ai-key-label"
                name="label"
                label="Label"
                description="Optional. The provider's name if empty."
            >
                <Input
                    id="ai-key-label"
                    name="label"
                    maxlength="80"
                    autocomplete="off"
                    data-1p-ignore
                />
            </Field>
            <Field
                id="ai-key-secret"
                name="api_key"
                :label="`${providerLabel} API key`"
                description="Stored encrypted. It is never shown again."
            >
                <PasswordInput
                    id="ai-key-secret"
                    name="api_key"
                    secret
                    required
                />
            </Field>
        </Modal>
        <Modal
            v-if="editing && editSubmit && editState"
            v-model:open="editOpen"
            :title="`Edit ${editing.label}`"
            size="md"
            :submit="editSubmit"
            data-ai-key-edit
            @closed="editing = null"
        >
            <Alert
                v-if="bag.key"
                variant="danger"
                live="alert"
                data-ai-key-edit-error
                >{{ bag.key }}</Alert
            >
            <ConnectionCard
                :title="`${editing.provider_label} API key`"
                :description="editState.description"
                :status="editState.status"
                :account="maskedKey(editing.key_hint)"
                :last-checked-at="editing.checked_at"
                :error="editing.last_error"
                :actions="editState.actions"
                :level="3"
                data-ai-key-connection
                @action="test(editing)"
            />
            <input
                type="hidden"
                name="lock_version"
                :value="editing.lock_version ?? ''"
            />
            <Field
                :id="`ai-key-model-${editing.id}`"
                name="model"
                label="Model"
            >
                <ModelSelect
                    :id="`ai-key-model-${editing.id}`"
                    v-model="editModel"
                    name="model"
                    :models="models"
                    :provider="editing.provider"
                />
            </Field>
            <Field
                :id="`ai-key-label-${editing.id}`"
                name="label"
                label="Label"
            >
                <Input
                    :id="`ai-key-label-${editing.id}`"
                    name="label"
                    :model-value="editing.label"
                    maxlength="80"
                    autocomplete="off"
                    data-1p-ignore
                />
            </Field>
            <Field
                :id="`ai-key-replace-${editing.id}`"
                name="api_key"
                :label="`Replace the ${editing.provider_label} API key`"
                description="Leave empty to keep the saved key. Stored encrypted; never shown again."
            >
                <PasswordInput
                    :id="`ai-key-replace-${editing.id}`"
                    name="api_key"
                    secret
                />
            </Field>
        </Modal>
        <Dialog
            v-if="removing && removeAction"
            v-model:open="removeOpen"
            variant="danger"
            :title="`Remove ${removing.label}?`"
            :description="`${removing.label} stops answering straight away. Its past calls and usage are kept, and you can add the key again any time.`"
            confirm-label="Remove key"
            :action="removeAction"
            data-ai-key-remove
        />
    </Stack>
</template>
