<script setup lang="ts">
import { computed, nextTick, ref, useAttrs } from 'vue';
import { customProperties } from './inputSelect';
import { autofillAttrs } from './passwordManagers';

/*
 * A seamless composer (docs/composer.md): one quiet field on the page, no card title and no boxed textarea inside a card. Closed it is a single line, with
 * `#avatar` before the placeholder. Focus it, or give it text, and it opens in place: the field grows to a few lines, `#below` shows under it (chosen files,
 * an error), and a toolbar row shows `#tools` (attach, colour) on the left and Cancel and the submit button on the right. The whole box draws the focus ring.
 * Escape or Cancel closes it while it is empty; ⌘/Ctrl+Enter submits. `as="form"` (the default) emits `submit` with the text; `as="div"` sits inside the
 * page's own <Form> (Inertia's), whose fields it submits: the textarea is a named field (`name`), and Post is that form's submit button. `rows` (3) is
 * the open field's height in lines; `rows=1` keeps it one line, with no empty space below the text.
 * `mode="chat"` is an assistant's message box: Enter sends and Shift+Enter adds a line (Enter that commits an IME composition sends nothing), and while
 * `streaming` (a reply is still arriving) a Stop button stands in Send's place and emits `stop`; Send and Enter wait until it ends. It shows no Cancel:
 * Send (or Stop) is its only button.
 * A caller's other attributes (`data-1p-ignore`, `autocomplete="off"`, listeners) land on the textarea, as on Input; `class` and `style`'s custom properties stay on the box.
 */
defineOptions({ inheritAttrs: false });
const props = withDefaults(
    defineProps<{
        placeholder?: string;
        label?: string;
        submitLabel?: string;
        busy?: boolean;
        open?: boolean;
        as?: 'form' | 'div';
        name?: string;
        id?: string;
        maxlength?: number;
        invalid?: boolean;
        describedby?: string;
        rows?: number;
        mode?: 'post' | 'chat';
        streaming?: boolean;
        stopLabel?: string;
    }>(),
    {
        as: 'form',
        name: 'body',
        id: undefined,
        maxlength: undefined,
        invalid: false,
        describedby: undefined,
        placeholder: 'Write something…',
        label: undefined,
        submitLabel: 'Post',
        busy: false,
        open: false,
        rows: 3,
        mode: 'post',
        streaming: false,
        stopLabel: 'Stop',
    },
);
const body = defineModel<string>({ default: '' });
const attrs = useAttrs();
const fieldAttrs = computed(() => {
    const rest: Record<string, unknown> = { ...attrs };
    delete rest.class;
    delete rest.style;
    return { ...rest, ...autofillAttrs(undefined, attrs.autocomplete) };
});
const emit = defineEmits<{ submit: [body: string]; cancel: []; stop: [] }>();
const focused = ref(props.open);
const field = ref<HTMLTextAreaElement | null>(null);
// Open while focused, while it holds text, while a reply streams (Stop stays in reach), or while the host says so (`open`: files chosen, say).
const expanded = computed(
    () =>
        focused.value ||
        body.value.length > 0 ||
        props.open ||
        (props.mode === 'chat' && props.streaming),
);
const stoppable = computed(() => props.mode === 'chat' && props.streaming);
const empty = computed(() => body.value.trim() === '');
function close() {
    if (empty.value) focused.value = false;
    emit('cancel');
}
async function expand() {
    focused.value = true;
    await nextTick();
    field.value?.focus();
}
function submit() {
    if (empty.value || props.busy || stoppable.value) return;
    if (props.as === 'form') emit('submit', body.value);
    else field.value?.form?.requestSubmit();
}
// Chat: a bare Enter sends; Shift+Enter is the browser's new line. Enter that ends an IME composition (isComposing, or keyCode 229 in Safari, which fires
// keydown after compositionend) only commits the text.
function enter(event: KeyboardEvent) {
    if (props.mode !== 'chat' || event.shiftKey || event.altKey) return;
    if (event.metaKey || event.ctrlKey) return;
    if (event.isComposing || event.keyCode === 229) return;
    event.preventDefault();
    submit();
}
</script>
<template>
    <component
        :is="as"
        :class="[
            'bg-card text-card-foreground focus-within:ring-ring rounded-xl border shadow-(--kit-card-shadow) focus-within:ring-2',
            expanded ? 'grid gap-0' : '',
            attrs.class as string | undefined,
        ]"
        :style="customProperties(attrs.style)"
        :data-composer="expanded ? 'open' : 'closed'"
        @submit="as === 'form' && ($event.preventDefault(), submit())"
    >
        <div
            :class="[
                'flex gap-3 px-3',
                expanded ? 'items-start pt-3' : 'min-h-14 items-center',
            ]"
        >
            <div v-if="$slots.avatar" class="shrink-0">
                <slot name="avatar" />
            </div>
            <textarea
                v-bind="fieldAttrs"
                :id="id"
                ref="field"
                v-model="body"
                :name="name"
                :maxlength="maxlength"
                :aria-invalid="invalid || undefined"
                :aria-describedby="describedby"
                :aria-label="label ?? placeholder"
                :placeholder="placeholder"
                :rows="expanded ? rows : 1"
                class="placeholder:text-muted-foreground min-h-0 w-full flex-1 resize-none bg-transparent py-1.5 text-sm outline-none"
                data-composer-field
                @focus="expand"
                @keydown.esc.prevent="close"
                @keydown.meta.enter.prevent="submit"
                @keydown.ctrl.enter.prevent="submit"
                @keydown.enter="enter"
            />
        </div>
        <div v-if="expanded && $slots.below" class="grid gap-2 px-3 pt-2">
            <slot name="below" />
        </div>
        <div
            v-if="expanded"
            class="flex flex-wrap items-center justify-between gap-2 px-3 pt-1 pb-3"
            data-composer-toolbar
        >
            <div class="flex min-w-0 flex-wrap items-center gap-2">
                <slot name="tools" />
            </div>
            <div class="ml-auto flex items-center gap-2">
                <button
                    v-if="mode !== 'chat'"
                    type="button"
                    class="text-muted-foreground hover:text-foreground focus-visible:ring-ring inline-flex min-h-9 items-center rounded-md px-3 text-sm font-medium focus-visible:ring-2 focus-visible:outline-none"
                    @mousedown.prevent
                    @click="close"
                >
                    Cancel
                </button>
                <button
                    v-if="stoppable"
                    type="button"
                    class="border-input bg-background text-foreground hover:bg-accent focus-visible:outline-ring inline-flex min-h-9 items-center gap-2 rounded-md border px-4 text-sm font-medium focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-solid"
                    data-composer-stop
                    @mousedown.prevent
                    @click="emit('stop')"
                >
                    <span
                        class="size-2.5 rounded-xs bg-current"
                        aria-hidden="true"
                    />{{ stopLabel }}
                </button>
                <button
                    v-else
                    type="submit"
                    :disabled="empty || busy"
                    :aria-busy="busy || undefined"
                    class="bg-primary text-primary-foreground focus-visible:outline-ring inline-flex min-h-9 items-center rounded-md px-4 text-sm font-medium hover:bg-[color:var(--primary-hover,color-mix(in_oklab,var(--primary)_90%,transparent))] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-solid disabled:opacity-50"
                >
                    {{ submitLabel }}
                </button>
            </div>
        </div>
    </component>
</template>
