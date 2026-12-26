<script setup lang="ts">
import { ModalLink } from '@inertiaui/modal-vue';
import Button from '@/components/Kit/Form/Button.vue';
import type { SettingFixAction } from './types';

// A fix's verb (an Action with intent `dialog` opens its modal): the fix modal (a GET to settings/fix/<key>) through the package's ModalLink, or the settings link as a plain Button.
defineProps<{
    action: SettingFixAction & { intent?: string | null };
    variant?: 'primary' | 'secondary' | 'ghost' | 'link';
}>();
</script>
<template>
    <ModalLink
        v-if="action.intent === 'dialog'"
        :href="action.url"
        navigate
        as="a"
        class="focus-visible:ring-ring inline-flex h-8 cursor-pointer items-center justify-center rounded-md px-3 text-sm font-medium whitespace-nowrap focus-visible:ring-2 focus-visible:outline-none"
        :class="
            variant === 'secondary'
                ? 'bg-secondary text-secondary-foreground hover:bg-secondary/80'
                : 'bg-primary text-primary-foreground hover:bg-[color:var(--primary-hover,color-mix(in_oklab,var(--primary)_90%,transparent))]'
        "
        data-setting-fix
        >{{ action.label }}</ModalLink
    >
    <Button
        v-else
        size="sm"
        :variant="variant"
        :href="action.url"
        data-setting-fix
        >{{ action.label }}</Button
    >
</template>
