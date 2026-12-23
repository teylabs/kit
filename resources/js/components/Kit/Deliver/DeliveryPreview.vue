<script setup lang="ts">
import { computed } from 'vue';
import Card from '@/components/Kit/Card/Card.vue';
import CardBody from '@/components/Kit/Card/CardBody.vue';
import BusyIndicator from '@/components/Kit/Feedback/BusyIndicator.vue';
import EmptyState from '@/components/Kit/Feedback/EmptyState.vue';
import type { DeliverPreviewView } from './deliver';

/*
 * The email exactly as it will be sent (kit DeliveryPreview), framed as EmailMessage frames one: a themed card with the header rows (the subject, and what
 * happens to the document: attached, or linked because it is too large), then under a rule the email in a sandboxed iframe: no scripts, no same-origin
 * access, no forms, links do not navigate. The email stays light, as real mail is. With no preview yet, or html that came back empty, the card holds an
 * EmptyState saying so; `loading` is its own state while a preview is made. Hooks: `data-deliver-preview="filled|empty|loading"` on the card,
 * `data-deliver-preview-subject`, `data-deliver-preview-attachment`, `data-deliver-preview-frame`.
 */
const props = defineProps<{
    preview: DeliverPreviewView | null;
    attachmentUrl?: string | null;
    loading?: boolean;
}>();

const state = computed(() =>
    props.loading ? 'loading' : props.preview?.html ? 'filled' : 'empty',
);
const size = computed(() => {
    const bytes = props.preview?.attachmentBytes ?? null;
    if (bytes === null) return null;
    return bytes >= 1048576
        ? `${(bytes / 1048576).toFixed(1)} MB`
        : `${Math.max(1, Math.round(bytes / 1024))} KB`;
});
</script>
<template>
    <Card
        :data-deliver-preview="state"
        :aria-busy="state === 'loading' || undefined"
    >
        <CardBody class="grid gap-4">
            <dl
                v-if="preview && state !== 'loading'"
                class="grid grid-cols-[auto_minmax(0,1fr)] gap-x-4 gap-y-1 text-sm"
            >
                <dt class="text-muted-foreground">Subject</dt>
                <dd
                    class="text-foreground min-w-0 font-semibold break-words"
                    data-deliver-preview-subject
                >
                    {{ preview.subject }}
                </dd>
                <template v-if="preview.attachment !== 'none'">
                    <dt class="text-muted-foreground">Document</dt>
                    <dd
                        class="text-foreground min-w-0 break-words"
                        data-deliver-preview-attachment
                    >
                        <a
                            v-if="attachmentUrl"
                            :href="attachmentUrl"
                            target="_blank"
                            rel="noopener"
                            class="underline underline-offset-4"
                            >{{
                                preview.attachmentName ?? 'Document'
                            }}</a><template v-else>{{
                            preview.attachmentName ?? 'Document'
                        }}</template>
                        <span v-if="size" class="text-muted-foreground">
                            · {{ size }}</span
                        >
                        <span class="text-muted-foreground">
                            ·
                            {{
                                preview.attachment === 'attached'
                                    ? 'attached'
                                    : 'too large to attach: sent as a link'
                            }}</span
                        >
                    </dd>
                </template>
            </dl>
            <div
                v-if="state === 'filled'"
                class="border-border min-w-0 border-t pt-4"
            >
                <iframe
                    :srcdoc="preview!.html"
                    sandbox=""
                    referrerpolicy="no-referrer"
                    title="Email preview"
                    class="border-border h-[32rem] w-full rounded-md border bg-white"
                    data-deliver-preview-frame
                />
            </div>
            <EmptyState
                v-else-if="state === 'loading'"
                title="Making the preview"
                body="The email shows here when it is ready."
                compact
            >
                <template #icon><BusyIndicator /></template>
            </EmptyState>
            <EmptyState
                v-else
                :title="preview ? 'Nothing to preview' : 'No preview yet'"
                :body="
                    preview
                        ? 'The email came back with no body. Check the app\'s mail setup, then preview again.'
                        : 'The email shows here once a preview is made.'
                "
                icon="inbox"
                compact
                :class="preview && 'border-border border-t'"
            />
        </CardBody>
    </Card>
</template>
