<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { computed } from 'vue';
import ActionMenuItems from '@/components/Kit/Action/ActionMenuItems.vue';
import type { ActionDescriptor } from '@/components/Kit/Action/actionPlacement';
import Badge from '@/components/Kit/Feedback/Badge.vue';
import { toneOf } from '@/components/Kit/Feedback/tones';
import Button from '@/components/Kit/Form/Button.vue';
import Dropdown from '@/components/Kit/Menu/Dropdown.vue';

/*
 * One row of a dashboard widget's list (docs/widgets.md, "Rows"): two lines at most. The title (ink, medium weight, a link to the record) on the first; on the
 * second the status badge, the meta text (muted, 12px) and the flags. `maxBadges` caps the badges (status first, then flags; 2 by default) and folds the rest
 * into "+N", so a row never wraps into a third line of chips. The `#meta` slot replaces the meta text (a DateTime, a link). `value` (or the `#value` slot) is
 * one figure at the row's end, in ink and tabular figures (an invoice's amount). At the end, one action on the ghost tier (the dashboard's one filled button
 * is its page header's) and the rest under a ⋯ menu. Actions run through `action`.
 */
const props = withDefaults(
    defineProps<{
        title: string;
        url?: string | null;
        meta?: string | null;
        value?: string | number | null;
        badges?: { label: string; tone?: string | null }[];
        maxBadges?: number;
        action?: ActionDescriptor | null;
        menu?: ActionDescriptor[];
    }>(),
    {
        url: null,
        meta: null,
        value: null,
        badges: () => [],
        maxBadges: 2,
        action: null,
        menu: () => [],
    },
);
const emit = defineEmits<{ action: [action: ActionDescriptor] }>();
const shown = computed(() =>
    props.badges.slice(0, Math.max(0, props.maxBadges)),
);
const hidden = computed(() => props.badges.slice(shown.value.length));
const navigates = computed(
    () =>
        props.action && (props.action.method ?? 'get').toLowerCase() === 'get',
);
</script>
<template>
    <div class="flex min-w-0 items-center gap-3 py-2" data-widget-row>
        <div class="grid min-w-0 flex-1 gap-1">
            <p class="m-0 min-w-0 text-sm leading-6 font-medium">
                <Link
                    v-if="url"
                    :href="url"
                    :title="title"
                    class="text-foreground focus-visible:outline-ring block min-h-6 truncate rounded-sm underline-offset-2 hover:underline focus-visible:outline-2 focus-visible:outline-offset-2"
                    data-widget-row-title
                    >{{ title }}</Link
                >
                <span v-else class="block truncate" data-widget-row-title>{{
                    title
                }}</span>
            </p>
            <div
                v-if="meta || $slots.meta || badges.length"
                class="text-muted-foreground flex min-w-0 items-center gap-1.5 text-xs"
                data-widget-row-meta
            >
                <Badge
                    v-for="badge in shown"
                    :key="badge.label"
                    :tone="toneOf(badge.tone)"
                    dot
                    class="shrink-0"
                    >{{ badge.label }}</Badge
                >
                <span
                    v-if="hidden.length"
                    class="shrink-0 tabular-nums"
                    :title="hidden.map((b) => b.label).join(', ')"
                    data-widget-row-more
                    >+{{ hidden.length
                    }}<span class="sr-only"
                        >: {{ hidden.map((b) => b.label).join(', ') }}</span
                    ></span
                >
                <span
                    v-if="meta || $slots.meta"
                    class="min-w-0 truncate"
                    data-widget-row-meta-text
                    ><slot name="meta">{{ meta }}</slot></span
                >
            </div>
        </div>
        <div
            v-if="(value !== null && value !== '') || $slots.value"
            class="text-foreground shrink-0 text-end text-sm font-medium whitespace-nowrap tabular-nums"
            data-widget-row-value
        >
            <slot name="value">{{ value }}</slot>
        </div>
        <div
            v-if="action || menu.length"
            class="flex shrink-0 items-center gap-1"
            data-widget-row-actions
        >
            <Button
                v-if="action && navigates"
                variant="ghost"
                size="sm"
                :href="action.url"
                >{{ action.label
                }}<span class="sr-only">: {{ title }}</span></Button
            >
            <Button
                v-else-if="action"
                type="button"
                variant="ghost"
                size="sm"
                @click="emit('action', action)"
                >{{ action.label
                }}<span class="sr-only">: {{ title }}</span></Button
            >
            <Dropdown
                v-if="menu.length"
                :aria-label="`More actions for: ${title}`"
            >
                <ActionMenuItems
                    :actions="menu"
                    :on-action="(a: ActionDescriptor) => emit('action', a)"
                />
            </Dropdown>
        </div>
    </div>
</template>
