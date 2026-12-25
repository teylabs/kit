<script setup lang="ts">
import { forwardAction } from '@/components/Kit/Action/actionRunner';
import {
    Activity,
    Calculator,
    CalendarDays,
    ClipboardList,
    Inbox,
    List,
    Search,
    Users,
} from '@lucide/vue';
import { type Component, computed, inject, useId } from 'vue';
import { actionIcons } from '@/components/Kit/Action/actionIcons';
import ActionBar from '@/components/Kit/Action/ActionBar.vue';
import type { ActionDescriptor } from '@/components/Kit/Action/actionPlacement';
import { groundCard, useGroundSurface } from '@/components/Kit/Surface/surface';

/*
 * Nothing here yet: an icon, a title, a line of body and what to do next. The next step is the `action` slot (a kit Button) or server `actions` descriptors (an
 * ActionBar, whose `action` event is re-emitted). `compact` is the small form for a panel, a list or a table body; the default is centred for a whole page section.
 * It is a plain region labelled by its title, never a live region: it is there when the view renders, so announcing it would be noise. The `icon` slot replaces
 * the `icon` component, and the default slot the `body` text. Utilities and tokens only. On a tinted page ground it draws its own card (README, "Tinted page
 * grounds"), unless it already sits on one. `align` start puts it at the start edge (a dashboard widget's body); `variant` first-use gives it a dashed
 * border, for a place that has never had anything in it. `icon` also takes a name (a server descriptor's `icon`): one of the empty states' own or an action
 * icon; an unknown name draws no icon. `size` page is the whole page's message (DoneState: a finished step, a thank-you), with a display heading and
 * larger body; `tone` success draws the icon in the success colour, so a done state reads as done and not as empty.
 * The title's heading `level` is one below the heading it sits under: a <Page>'s h1 (an h2), a PageSection's or CollectionSection's title (one below its
 * level), or, with none of them around it, a page's h1 (an h2). Pass `level` to set it yourself.
 */
const props = withDefaults(
    defineProps<{
        title: string;
        body?: string | null;
        icon?: Component | string | null;
        actions?: ActionDescriptor[];
        compact?: boolean;
        level?: 1 | 2 | 3 | 4 | 5 | 6;
        align?: 'center' | 'start';
        variant?: 'default' | 'first-use';
        size?: 'default' | 'page';
        tone?: 'neutral' | 'success';
    }>(),
    {
        body: null,
        icon: null,
        actions: () => [],
        compact: false,
        level: undefined,
        align: 'center',
        variant: 'default',
        size: 'default',
        tone: 'neutral',
    },
);
const emptyIcons: Record<string, Component> = {
    activity: Activity,
    assignments: ClipboardList,
    calculator: Calculator,
    calendar: CalendarDays,
    inbox: Inbox,
    list: List,
    people: Users,
    search: Search,
};
const iconComponent = computed<Component | null>(() =>
    typeof props.icon === 'string'
        ? (emptyIcons[props.icon] ?? actionIcons[props.icon] ?? null)
        : props.icon,
);
const start = computed(() => props.align === 'start');
const page = computed(() => props.size === 'page' && !props.compact);
const emit = defineEmits<{ action: [action: ActionDescriptor] }>();
// Forwarded only when the host listens; otherwise the ActionBar runs the action itself (forwardAction).
const forward = forwardAction(emit, (action) => original(action));
// ActionBar hands back its own copy of a descriptor; the host gets the one it passed.
const original = (action: ActionDescriptor) =>
    (action.key
        ? props.actions.find((item) => item.key === action.key)
        : undefined) ?? action;
// The heading this one sits under (`kit.heading-level`: Page, PageSection, CollectionSection), else a page's h1.
const outer = inject<() => number>('kit.heading-level', () => 1);
const level = computed(() => props.level ?? Math.min(outer() + 1, 6));
const titleId = `empty-state-${useId()}`;
const surface = useGroundSurface();
</script>
<template>
    <section
        :aria-labelledby="titleId"
        :class="[
            'grid min-w-0',
            start
                ? 'justify-items-start text-start'
                : 'justify-items-center text-center',
            compact
                ? 'gap-2 px-4 py-6'
                : page
                  ? 'gap-5 px-6 py-16 sm:py-24'
                  : 'gap-3 px-6 py-12',
            variant === 'first-use' &&
                'border-border rounded-lg border border-dashed',
            surface && groundCard,
        ]"
        :data-compact="compact || undefined"
        :data-align="start ? 'start' : undefined"
        :data-variant="variant === 'first-use' ? 'first-use' : undefined"
        :data-size="page ? 'page' : undefined"
        :data-tone="tone === 'success' ? 'success' : undefined"
        :data-ground-surface="surface || undefined"
        data-empty-state
    >
        <div
            v-if="$slots.icon || iconComponent"
            :class="[
                'flex items-center justify-center rounded-full',
                tone === 'success'
                    ? 'bg-success-text/10 text-success-text'
                    : 'bg-muted text-muted-foreground',
                compact ? 'size-9' : page ? 'size-14' : 'size-12',
            ]"
            aria-hidden="true"
            data-empty-state-icon
        >
            <slot name="icon"
                ><component
                    :is="iconComponent"
                    :class="compact ? 'size-4' : page ? 'size-7' : 'size-6'"
            /></slot>
        </div>
        <component
            :is="`h${level}`"
            :id="titleId"
            :class="[
                'text-foreground m-0',
                page
                    ? 'font-display text-3xl font-(weight:--font-display-weight) tracking-tight text-balance sm:text-4xl'
                    : 'font-semibold',
                !page && (compact ? 'text-sm' : 'text-base'),
            ]"
            >{{ title }}</component
        >
        <div
            v-if="$slots.default || body"
            :class="[
                'text-muted-foreground max-w-prose',
                compact ? 'text-xs' : page ? 'text-lg leading-8' : 'text-sm',
            ]"
            data-empty-state-body
        >
            <slot>{{ body }}</slot>
        </div>
        <div
            v-if="$slots.action || actions.length"
            :class="[
                'flex flex-wrap items-center gap-2',
                start ? 'justify-start' : 'justify-center',
                compact ? 'pt-1' : 'pt-2',
            ]"
            data-empty-state-action
        >
            <slot name="action" />
            <ActionBar
                v-if="actions.length"
                :actions="actions"
                v-bind="forward"
            />
        </div>
    </section>
</template>
