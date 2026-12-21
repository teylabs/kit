<script setup lang="ts">
import { X } from '@lucide/vue';
import Button from '@/components/Kit/Form/Button.vue';
import Card from './Card.vue';
import CardBody from './CardBody.vue';
import CardHeader from './CardHeader.vue';
import { hasSlotContent } from './slotContent';

/*
 * A plain panel with one decision in it (docs/cards.md; SummaryCard before v0.16), built from the card parts: no header band, the title (a heading at `level`, 3 by
 * default) and its `description` (or #description), capped at max-w-xl, on the left, and #actions on the right. `align` places the actions: `center`
 * (default) centres them on the text, `top` pins them top-right. On a phone the actions stack under the text. More content goes in the default slot, below.
 * `tone="danger"` (a destructive step: delete, leave, revoke) gives it a red edge and a red title and keeps the card's own background: no tint, so the
 * description and whatever button goes in #actions keep the contrast they have on any card. Use a quiet button with red text there (Button
 * `variant="secondary"` with `class="text-destructive-text"`), and save the filled red for the confirm dialog (or a confirm-step ActionCard, tone unset).
 * As a floating drawer: `dismissible` puts a close X (named `dismissLabel`) in the header's top-right corner, outside #actions, and emits `dismiss`; `#dismiss`
 * replaces that button. `body="scroll"` makes the card a flex column whose body scrolls (min-h-0 flex-1 overflow-y-auto), so a card capped in height keeps
 * its header in view. Its header and body take the section components' gutter (px-6, `gutter="section"`), so its title and text line up with a SettingsSection or
 * ConnectionCard on the same page.
 */
withDefaults(
    defineProps<{
        title: string;
        description?: string | null;
        level?: 1 | 2 | 3 | 4 | 5 | 6;
        tone?: 'default' | 'danger';
        align?: 'center' | 'top';
        dismissible?: boolean;
        dismissLabel?: string;
        body?: 'auto' | 'scroll';
    }>(),
    {
        description: null,
        level: 3,
        tone: 'default',
        align: 'center',
        dismissible: false,
        dismissLabel: 'Close',
        body: 'auto',
    },
);
const emit = defineEmits<{ dismiss: [] }>();
</script>
<template>
    <Card
        :class="[
            tone === 'danger' && 'border-destructive/50',
            body === 'scroll' && 'flex min-h-0 flex-col',
        ]"
        data-action-card
        :data-action-card-tone="tone"
        :data-align="align"
    >
        <CardHeader
            :title="title"
            :level="level"
            :actions-align="align === 'top' ? 'start' : 'center'"
            stack-actions
            gutter="section"
            :class="[
                tone === 'danger' ? 'text-destructive-text' : 'text-foreground',
                body === 'scroll' && 'shrink-0',
            ]"
        >
            <template
                v-if="
                    $slots.description
                        ? hasSlotContent($slots.description)
                        : description
                "
                #meta
                ><p class="max-w-xl" data-action-card-description>
                    <slot name="description">{{ description }}</slot>
                </p></template
            >
            <template v-if="hasSlotContent($slots.actions)" #actions
                ><div
                    class="flex flex-wrap items-center gap-2"
                    data-action-card-actions
                >
                    <slot name="actions" /></div
            ></template>
            <template v-if="$slots.dismiss || dismissible" #dismiss
                ><slot name="dismiss"
                    ><Button
                        variant="ghost"
                        :aria-label="dismissLabel"
                        class="size-9 px-0 max-sm:size-11"
                        data-action-card-dismiss
                        @click="emit('dismiss')"
                        ><X class="size-4" aria-hidden="true" /></Button></slot
            ></template>
        </CardHeader>
        <CardBody
            v-if="hasSlotContent($slots.default)"
            gutter="section"
            :class="body === 'scroll' && 'min-h-0 flex-1 overflow-y-auto'"
            :tabindex="body === 'scroll' ? 0 : undefined"
            data-action-card-body
            ><slot
        /></CardBody>
    </Card>
</template>
