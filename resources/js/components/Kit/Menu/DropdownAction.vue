<script setup lang="ts">
import { computed } from 'vue';
import { actionIcons } from '@/components/Kit/Action/actionIcons';
import { actionIconName } from '@/components/Kit/Action/actionPlacement';
import {
    normalAction,
    type SingleAction,
} from '@/components/Kit/Action/singleAction';
import DropdownConfirm from '@/components/Kit/Menu/DropdownConfirm.vue';
import DropdownItem from '@/components/Kit/Menu/DropdownItem.vue';

/*
 * A menu entry from one server action (DropdownAction.md, docs/single-actions.md), the twin of InertiaAction. It takes the kit's Action or the older keyed-link
 * shape: a DropdownConfirm when it has a confirmation, else an Inertia DropdownItem; `newTab` opens a plain link, `download` is a plain <a download>. Its icon
 * sits left of the label, as in every descriptor menu (docs/single-actions.md › Menu rows): `icon` naming one in `actionIcons`, else the verb map's from the
 * action's `key` or its label's first word (actionIconName: Edit a pencil, Download its arrow…). An `icon` that names none is the older CSS class for an `<i>`,
 * drawn as before. A destructive row is red, icon included. The default slot replaces the label; a null action renders nothing. A typed confirmation can't be
 * asked from a menu, so such an action is shown disabled with that reason (place it as an InertiaAction instead): it never runs without the typing.
 */
const props = defineProps<{ action: SingleAction | null | undefined }>();
const normal = computed(() =>
    props.action ? normalAction(props.action) : null,
);
const iconClass = computed(() =>
    normal.value?.danger ? 'text-destructive-text' : '',
);
// The row's lucide icon: a known `icon` name, else the verb map's; an unknown `icon` is a CSS class (`legacyIcon`) and infers nothing.
const icon = computed(() => {
    if (!normal.value) return undefined;
    const own = normal.value.icon;
    if (own && !actionIcons[own]) return undefined;
    return actionIcons[actionIconName(normal.value, true) ?? ''];
});
const legacyIcon = computed(() =>
    !icon.value && normal.value?.icon ? normal.value.icon : null,
);
const blocked = computed(
    () =>
        normal.value !== null &&
        (normal.value.disabled || Boolean(normal.value.confirm?.typed)),
);
const blockedReason = computed(() =>
    normal.value?.confirm?.typed
        ? 'Needs a typed confirmation: use the button.'
        : (normal.value?.reason ?? null),
);
</script>
<template>
    <template v-if="normal">
        <DropdownItem
            v-if="blocked"
            as="button"
            disabled
            :destructive="normal.danger"
            aria-disabled="true"
            :title="blockedReason ?? undefined"
        >
            <template #icon
                ><component
                    :is="icon"
                    v-if="icon"
                    class="size-4"
                    :class="iconClass"
                    aria-hidden="true"
                    data-action-icon /><i
                    v-else-if="legacyIcon"
                    aria-hidden="true"
                    :class="[legacyIcon, iconClass]"
            /></template>
            <slot>{{ normal.label }}</slot>
            <template v-if="blockedReason" #caption>{{
                blockedReason
            }}</template>
        </DropdownItem>
        <DropdownConfirm
            v-else-if="normal.confirm"
            :href="normal.url"
            :method="normal.method"
            :variant="normal.danger ? 'danger' : undefined"
            :confirm-label="normal.confirm.label"
        >
            <template #icon
                ><component
                    :is="icon"
                    v-if="icon"
                    class="size-4"
                    :class="iconClass"
                    aria-hidden="true"
                    data-action-icon /><i
                    v-else-if="legacyIcon"
                    aria-hidden="true"
                    :class="[legacyIcon, iconClass]"
            /></template>
            <slot>{{ normal.label }}</slot>
            <template v-if="normal.caption" #caption>{{
                normal.caption
            }}</template>
            <template #title>{{ normal.confirm.title }}</template>
            <template #confirmation
                ><p>{{ normal.confirm.description }}</p></template
            >
        </DropdownConfirm>
        <DropdownItem
            v-else-if="normal.download && normal.method === 'get'"
            as="a"
            :href="normal.url"
            download
            :destructive="normal.danger"
            data-action-download
        >
            <template #icon
                ><component
                    :is="icon"
                    v-if="icon"
                    class="size-4"
                    :class="iconClass"
                    aria-hidden="true"
                    data-action-icon /><i
                    v-else-if="legacyIcon"
                    aria-hidden="true"
                    :class="[legacyIcon, iconClass]"
            /></template>
            <slot>{{ normal.label }}</slot>
            <template v-if="normal.caption" #caption>{{
                normal.caption
            }}</template>
        </DropdownItem>
        <DropdownItem
            v-else-if="normal.newTab"
            :destructive="normal.danger"
            :href="normal.url"
            target="_blank"
            rel="noopener noreferrer"
        >
            <template #icon
                ><component
                    :is="icon"
                    v-if="icon"
                    class="size-4"
                    :class="iconClass"
                    aria-hidden="true"
                    data-action-icon /><i
                    v-else-if="legacyIcon"
                    aria-hidden="true"
                    :class="[legacyIcon, iconClass]"
            /></template>
            <slot>{{ normal.label }}</slot>
            <template v-if="normal.caption" #caption>{{
                normal.caption
            }}</template>
        </DropdownItem>
        <DropdownItem
            v-else
            as="button"
            :href="normal.url"
            inertia
            :destructive="normal.danger"
            :method="normal.method"
        >
            <template #icon
                ><component
                    :is="icon"
                    v-if="icon"
                    class="size-4"
                    :class="iconClass"
                    aria-hidden="true"
                    data-action-icon /><i
                    v-else-if="legacyIcon"
                    aria-hidden="true"
                    :class="[legacyIcon, iconClass]"
            /></template>
            <slot>{{ normal.label }}</slot>
            <template v-if="normal.caption" #caption>{{
                normal.caption
            }}</template>
        </DropdownItem>
    </template>
</template>
