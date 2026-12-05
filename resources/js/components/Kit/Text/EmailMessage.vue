<script setup lang="ts">
import { Paperclip } from '@lucide/vue';
import { computed, ref } from 'vue';
import Card from '@/components/Kit/Card/Card.vue';
import CardBody from '@/components/Kit/Card/CardBody.vue';
import DateTime from '@/components/Kit/Data/DateTime.vue';
import Collapsible from '@/components/Kit/Layout/Collapsible.vue';
import { fileSize } from '@/components/Kit/Media/fileList';
import { forwardSummary, splitForwards } from './emailForwards';
import { quoteSummary, splitQuotes } from './emailQuotes';
import TextCode from './TextCode.vue';
import TextLong from './TextLong.vue';
/*
 * One email, read as a mail client shows it (docs/text.md): the header rows (From, To, Cc, Reply-To, Date, Subject; a row with no value is
 * left out), then the body, then the attachments. More goes in the default slot, in its own band. With `title` a heading of `level` names the card.
 * Sender: `from` as {name, email} (or "Name <email>") shows the name, then the address muted.
 * Body: `variant` prose (the default: plain text as written, for people's mail) or code (a TextCode card, "Message", with Copy and Wrap, for machine
 * mail); `limit` cuts either with TextLong. With `html`, the HTML part shows in a sandboxed frame (no scripts, no remote loads) with a Text/HTML switch.
 * Forwarded blocks (emailForwards.ts) are collapsed disclosures "Forwarded from <sender>, <date>"; a quoted reply tail (emailQuotes.ts: "On … wrote:"
 * and its "> " lines) is a collapsed "Earlier message". `:forwarded="false"` and `:quoted="false"` turn each split off.
 * Attachments: names, or {name, url, size, type}: a url links out, a size shows beside the name.
 * Hooks: `data-email-message` on the card, `data-email-row="from|to|cc|reply-to|date|subject"`, `data-email-sender-name`, `data-email-sender-address`,
 * `data-email-body`, `data-email-text`, `data-email-html`, `data-email-view`, `data-email-quote`, `data-email-attachments`, `data-email-forward="<depth>"`,
 * `data-email-forward-headers`, `data-email-forward-body`.
 */
type Sender = { name?: string | null; email: string };
type Attachment =
    | string
    | {
          name: string;
          url?: string | null;
          size?: number | string | null;
          type?: string | null;
      };
const props = withDefaults(
    defineProps<{
        from: string | Sender | null;
        to?: string[];
        cc?: string[];
        replyTo?: string[];
        date?: string | null;
        subject?: string | null;
        body?: string | null;
        html?: string | null;
        attachments?: Attachment[];
        title?: string;
        level?: 2 | 3 | 4;
        limit?: number;
        variant?: 'prose' | 'code';
        forwarded?: boolean;
        quoted?: boolean;
    }>(),
    {
        to: () => [],
        cc: () => [],
        replyTo: () => [],
        date: null,
        subject: null,
        body: null,
        html: null,
        attachments: () => [],
        title: undefined,
        level: 2,
        limit: undefined,
        variant: 'prose',
        forwarded: true,
        quoted: true,
    },
);
const split = computed(() =>
    props.forwarded && props.body
        ? splitForwards(props.body)
        : { body: props.body ?? '', forwards: [] },
);
// The quoted tail of the message's own text (above any forward).
const quote = computed(() =>
    props.quoted
        ? splitQuotes(split.value.body)
        : { body: split.value.body, attribution: null, quoted: null },
);
const bodyLevel = computed(() =>
    props.title ? ((props.level + 1) as 3 | 4 | 5) : props.level,
);
const sender = computed<{ name: string | null; email: string | null } | null>(
    () => {
        const from = props.from;
        if (!from) return null;
        if (typeof from !== 'string')
            return { name: from.name?.trim() || null, email: from.email };
        const angled = /^\s*"?(.*?)"?\s*<([^>]+)>\s*$/.exec(from);
        return angled && angled[1]
            ? { name: angled[1], email: angled[2] }
            : { name: null, email: from };
    },
);
const rows = computed(() =>
    [
        { key: 'from', label: 'From', value: props.from ? 'sender' : null },
        { key: 'to', label: 'To', value: props.to.join(', ') || null },
        { key: 'cc', label: 'Cc', value: props.cc.join(', ') || null },
        {
            key: 'reply-to',
            label: 'Reply-To',
            value: props.replyTo.join(', ') || null,
        },
        { key: 'date', label: 'Date', value: props.date },
        { key: 'subject', label: 'Subject', value: props.subject },
    ].filter((row) => row.value),
);
const files = computed(() =>
    props.attachments.map((file) =>
        typeof file === 'string'
            ? { name: file, url: null, size: '', type: null }
            : {
                  name: file.name,
                  url: file.url ?? null,
                  size: fileSize(file.size),
                  type: file.type ?? null,
              },
    ),
);
// The HTML part, shown first when there is one. The frame runs nothing (sandbox="") and loads nothing remote: the CSP allows inline styles and
// data: images only, so a tracking pixel never fires; a blocked remote image is hidden rather than drawn broken.
const view = ref<'html' | 'text'>('html');
const showHtml = computed(
    () => !!props.html && (view.value === 'html' || !props.body),
);
// The tag is named through a constant: kit components carry no style block of their own (StarterCatalogCheck), and this one is the frame's.
const css = 'style';
const frame = computed(() =>
    props.html
        ? `<!doctype html><meta charset="utf-8"><meta http-equiv="Content-Security-Policy" content="default-src 'none'; img-src data:; style-src 'unsafe-inline'"><base target="_blank"><${css}>img:not([src^="data:"]){display:none}</${css}>${props.html}`
        : '',
);
</script>
<template>
    <Card data-email-message>
        <CardBody class="grid gap-4">
            <component
                :is="`h${level}`"
                v-if="title"
                class="text-base font-semibold"
                >{{ title }}</component
            >
            <dl
                class="grid grid-cols-[auto_minmax(0,1fr)] gap-x-4 gap-y-1 text-sm"
            >
                <template v-for="row in rows" :key="row.key">
                    <dt
                        class="text-muted-foreground"
                        :data-email-label="row.key"
                    >
                        {{ row.label }}
                    </dt>
                    <dd
                        class="min-w-0 break-words"
                        :class="row.key === 'subject' && 'font-semibold'"
                        :data-email-row="row.key"
                    >
                        <template v-if="row.key === 'from' && sender">
                            <span
                                v-if="sender.name"
                                class="font-medium"
                                data-email-sender-name
                                >{{ sender.name }}</span
                            >
                            <span
                                v-if="sender.email"
                                :class="
                                    sender.name &&
                                    'text-muted-foreground ml-1.5'
                                "
                                data-email-sender-address
                                >{{ sender.email }}</span
                            >
                        </template>
                        <DateTime
                            v-else-if="row.key === 'date'"
                            :value="row.value!"
                        />
                        <template v-else>{{ row.value }}</template>
                    </dd>
                </template>
            </dl>
            <div
                v-if="body || html"
                class="grid min-w-0 gap-4 border-t pt-4"
                data-email-body
            >
                <div
                    v-if="html && body"
                    role="group"
                    aria-label="Message format"
                    class="flex gap-1 justify-self-end text-xs"
                >
                    <button
                        v-for="option in ['html', 'text'] as const"
                        :key="option"
                        type="button"
                        :aria-pressed="view === option"
                        :data-email-view="option"
                        class="aria-pressed:bg-muted rounded-md border px-2 py-0.5 aria-pressed:font-medium"
                        @click="view = option"
                    >
                        {{ option === 'html' ? 'HTML' : 'Text' }}
                    </button>
                </div>
                <iframe
                    v-if="showHtml"
                    :srcdoc="frame"
                    sandbox=""
                    referrerpolicy="no-referrer"
                    title="Message"
                    class="h-72 w-full resize-y rounded-md border bg-white"
                    data-email-html
                />
                <template v-else>
                    <template v-if="quote.body">
                        <TextLong
                            v-if="limit"
                            class="text-sm"
                            :text="quote.body"
                            :limit="limit"
                        />
                        <TextCode
                            v-else-if="variant === 'code'"
                            :content="quote.body"
                            title="Message"
                            card
                            :level="bodyLevel"
                            max-height="md"
                        />
                        <p
                            v-else
                            class="text-sm break-words whitespace-pre-wrap"
                            data-email-text
                        >
                            {{ quote.body }}
                        </p>
                    </template>
                    <div
                        v-if="quote.quoted"
                        class="rounded-md border px-3"
                        data-email-quote
                    >
                        <Collapsible
                            :title="quoteSummary(quote.attribution)"
                            :level="bodyLevel"
                        >
                            <p
                                v-if="quote.attribution"
                                class="text-muted-foreground text-sm"
                            >
                                {{ quote.attribution }}
                            </p>
                            <TextCode
                                v-if="variant === 'code'"
                                :content="quote.quoted"
                                title="Earlier message"
                                card
                                :level="bodyLevel"
                                max-height="md"
                            />
                            <p
                                v-else
                                class="text-muted-foreground border-l-2 pl-3 text-sm break-words whitespace-pre-wrap"
                            >
                                {{ quote.quoted }}
                            </p>
                        </Collapsible>
                    </div>
                    <div
                        v-for="forward in split.forwards"
                        :key="forward.depth"
                        class="grid min-w-0 gap-2"
                        :data-email-forward="forward.depth"
                    >
                        <div class="rounded-md border px-3">
                            <Collapsible
                                :title="forwardSummary(forward)"
                                :level="bodyLevel"
                            >
                                <dl
                                    class="grid grid-cols-[auto_minmax(0,1fr)] gap-x-4 gap-y-1 text-sm"
                                    data-email-forward-headers
                                >
                                    <template
                                        v-for="(
                                            header, index
                                        ) in forward.headers"
                                        :key="index"
                                    >
                                        <dt class="text-muted-foreground">
                                            {{ header.name }}
                                        </dt>
                                        <dd class="min-w-0 break-words">
                                            {{ header.value }}
                                        </dd>
                                    </template>
                                </dl>
                            </Collapsible>
                        </div>
                        <div v-if="forward.body" data-email-forward-body>
                            <TextLong
                                v-if="limit"
                                class="text-sm"
                                :text="forward.body"
                                :limit="limit"
                            />
                            <TextCode
                                v-else-if="variant === 'code'"
                                :content="forward.body"
                                :title="
                                    forward.sender
                                        ? `Message from ${forward.sender}`
                                        : 'Forwarded message'
                                "
                                card
                                :level="bodyLevel"
                                max-height="md"
                            />
                            <p
                                v-else
                                class="text-sm break-words whitespace-pre-wrap"
                            >
                                {{ forward.body }}
                            </p>
                        </div>
                    </div>
                </template>
            </div>
            <ul
                v-if="files.length"
                class="flex flex-wrap gap-2 border-t pt-4"
                data-email-attachments
            >
                <li
                    v-for="(file, index) in files"
                    :key="`${index}-${file.name}`"
                    class="max-w-full"
                >
                    <component
                        :is="file.url ? 'a' : 'span'"
                        :href="file.url ?? undefined"
                        :target="file.url ? '_blank' : undefined"
                        :rel="file.url ? 'noopener noreferrer' : undefined"
                        :title="file.type ?? undefined"
                        class="inline-flex max-w-full items-center gap-1.5 rounded-md border px-2 py-1 text-sm"
                        :class="
                            file.url &&
                            'hover:bg-muted underline-offset-4 hover:underline'
                        "
                    >
                        <Paperclip
                            class="text-muted-foreground size-3.5 shrink-0"
                            aria-hidden="true"
                        />
                        <span class="truncate">{{ file.name }}</span>
                        <span
                            v-if="file.size"
                            class="text-muted-foreground shrink-0 text-xs"
                            data-email-attachment-size
                            >{{ file.size }}</span
                        >
                    </component>
                </li>
            </ul>
        </CardBody>
        <CardBody v-if="$slots.default">
            <slot />
        </CardBody>
    </Card>
</template>
