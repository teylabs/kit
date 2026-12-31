<script setup lang="ts">
import { Upload } from '@lucide/vue';
import { computed, inject, ref, useAttrs, useId } from 'vue';
import Spinner from '@/components/ui/spinner/Spinner.vue';
import {
    captureDrop,
    capturePaste,
    checkSelection,
    describeProblem,
    setCaptureFiles,
    sizeHint,
} from './captureFiles';
import { directUpload, type DirectRoutes } from './directUpload';
import { FIELD_ARIA, useFieldAria } from './fieldAria';
import { usePendingWork } from './pendingWork';
import { useFileDropGuard } from './useFileDropGuard';

/*
 * The one dropzone (BulkDrop.md §9): a dashed, focusable surface that takes files by drop, paste (focus it and paste) or a native browse button, into a visually
 * hidden native file input that stays the form's value. It starts no upload: it emits `files` and the host sends them. `compact` is the overlay-only form for a
 * host that draws its own tile; the host then supplies the labelled picker. `handleDrops` makes this control consume drops; otherwise the host owns them.
 * `busy` only changes the look; `disabled` blocks attaching and removing, and shows as a muted, not-allowed surface with aria-disabled and the input
 * disabled, its text kept at full contrast (no opacity). `hasFiles` and `empty` are accepted and not yet rendered.
 * `direct` (request and confirm routes) makes this control upload itself: each file goes straight to the bucket (directUpload.ts) with progress, then
 * `uploaded` carries the confirm routes' results. The input is cleared afterwards, so no bytes are also submitted with the form. An upload in flight is pending
 * work (pendingWork.ts): the leave-page guard asks before leaving until it ends.
 * While any dropzone is mounted, the page-wide file drop guard (fileDropGuard.ts) keeps a file released outside every zone from the browser, which would
 * otherwise open it and leave the app; while files are dragged anywhere over the page, every zone shows its active ring so the target is easy to find.
 * `accept` reads as the picker does (captureFiles.ts's acceptsFile): `.md` by the file's name, `image/*` as a prefix, else the exact type; empty takes any file.
 * The zone (the tab stop) is the control: caller attributes land on it, its `aria-describedby` joins a Field's description and error, and `invalid` (or a
 * Field's error) sets `aria-invalid` and a destructive border. Named by a caller's `aria-label` or `aria-labelledby`, else, inside the Field whose id is `inputId`, by the
 * Field's label and the prompt ("Signature, Drop, paste or browse"), else by "Add files to {label}: drop, paste or browse".
 */
defineOptions({ inheritAttrs: false });
const props = withDefaults(
    defineProps<{
        name: string;
        label: string;
        /** The file input's id, so a field's label (`for`) names it and a click on the label opens the picker. */
        inputId?: string;
        accept: string[];
        maxBytes: number;
        hasFiles: boolean;
        empty?: object | null;
        active?: boolean;
        multiple?: boolean;
        maxFiles?: number;
        handOff?: boolean;
        handleDrops?: boolean;
        prompt?: string;
        /** The words before "browse", in place of "Drop, paste or" (e.g. "Drop shots here, or"). */
        lead?: string;
        hint?: string;
        showLimit?: boolean;
        disabled?: boolean;
        compact?: boolean;
        busy?: string;
        direct?: DirectRoutes;
        invalid?: boolean;
    }>(),
    { showLimit: true },
);
const emit = defineEmits<{
    files: [files: File[]];
    uploaded: [results: unknown[]];
}>();
const attrs = useAttrs();
const aria = useFieldAria(attrs, () => props.invalid);
const field = inject(FIELD_ARIA, null);
const promptId = `${useId()}-prompt`;
// A caller's aria-label or aria-labelledby wins; the compact overlay has no prompt to name it by.
const labelledBy = computed(() => {
    if (attrs['aria-labelledby']) return String(attrs['aria-labelledby']);
    return !props.compact &&
        !attrs['aria-label'] &&
        field &&
        props.inputId === field.id
        ? `${field.id}-label ${promptId}`
        : undefined;
});
const ariaLabel = computed(() => {
    if (attrs['aria-label']) return String(attrs['aria-label']);
    return props.compact || labelledBy.value
        ? undefined
        : `Add files to ${props.label}: drop, paste or browse`;
});
const uploading = ref<number | null>(null);
const work = usePendingWork();
const busyText = () =>
    props.busy ??
    (uploading.value === null
        ? undefined
        : `Uploading… ${Math.round(uploading.value * 100)}%`);
const input = ref<HTMLInputElement>();
const dragging = ref(0);
const { pageDragging } = useFileDropGuard();
const error = ref('');
const filename = ref('');
// `showLimit: false` drops the size line when no `hint` is given; an empty hint renders nothing.
const hintText = () =>
    props.hint ?? (props.showLimit ? sizeHint(props.maxBytes) : '');
function clear() {
    error.value = '';
    filename.value = '';
    input.value?.setCustomValidity('');
}
function selected() {
    const files = Array.from(input.value?.files ?? []);
    // An emptied input (cleared or the last file removed) leaves no stale names or errors.
    if (!files.length) {
        if (filename.value || error.value) {
            clear();
            emit('files', []);
        }
        return;
    }
    const problem = checkSelection(files, props);
    if (problem) {
        error.value = describeProblem(problem, props);
        filename.value = '';
        if (input.value) {
            input.value.value = '';
            input.value.setCustomValidity(error.value);
        }
        emit('files', []);
        return;
    }
    clear();
    filename.value = files.map((file) => file.name).join(', ');
    emit('files', files);
    if (props.direct) upload(files);
    // `handOff`: the host takes the files and sends them itself, so the input empties for the next drop, which then counts on its own.
    else if (props.handOff && input.value) {
        input.value.value = '';
        filename.value = '';
    }
}
async function upload(files: File[]) {
    const routes = props.direct!;
    const total = files.reduce((sum, file) => sum + file.size, 0) || 1;
    let done = 0;
    uploading.value = 0;
    const end = work.begin();
    try {
        const results = [];
        for (const file of files) {
            results.push(
                await directUpload(file, routes, (fraction) => {
                    uploading.value = (done + fraction * file.size) / total;
                }),
            );
            done += file.size;
        }
        if (input.value) input.value.value = '';
        filename.value = '';
        emit('uploaded', results);
    } catch {
        error.value = 'The upload failed. Try again.';
    } finally {
        end();
        uploading.value = null;
    }
}
function attach(files: File[]) {
    if (props.disabled || !input.value || !files.length) return;
    setCaptureFiles(
        input.value,
        props.multiple
            ? [...Array.from(input.value.files ?? []), ...files]
            : files.slice(0, 1),
    );
}
function remove(index: number) {
    if (props.disabled || !input.value) return;
    setCaptureFiles(
        input.value,
        Array.from(input.value.files ?? []).filter(
            (_, position) => position !== index,
        ),
    );
}
function browse() {
    if (!props.disabled) input.value?.click();
}
defineExpose({ attach, remove, open: () => input.value?.click() });
function drop(event: DragEvent) {
    dragging.value = 0;
    // A file dropped here never reaches the browser: the zone accepted the drag (dragover), so without this the browser opens the file and leaves the
    // page. Propagation is left alone, so a host that owns drops (no handleDrops) still gets the event.
    if (isFiles(event)) event.preventDefault();
    if (props.handleDrops) {
        event.stopPropagation();
        attach(captureDrop(event));
    }
}
function paste(event: ClipboardEvent) {
    if (props.disabled || event.defaultPrevented) return;
    attach(capturePaste(event, props.accept));
}
const isFiles = (event: DragEvent) =>
    Boolean(event.dataTransfer?.types.includes('Files'));
function enter(event: DragEvent) {
    if (!props.disabled && isFiles(event)) {
        event.preventDefault();
        dragging.value++;
    }
}
function leave(event: DragEvent) {
    if (isFiles(event)) dragging.value = Math.max(0, dragging.value - 1);
}
function over(event: DragEvent) {
    if (isFiles(event)) event.preventDefault();
}
</script>
<template>
    <div
        v-bind="attrs"
        :class="
            compact
                ? 'relative min-w-0'
                : [
                      'focus-visible:outline-ring grid gap-2 rounded-lg border-2 border-dashed px-4 py-5 text-center transition-colors focus-visible:outline-2 focus-visible:outline-offset-2',
                      dragging > 0
                          ? 'border-ring bg-accent/40'
                          : disabled
                            ? 'border-border bg-muted/50 cursor-not-allowed'
                            : aria['aria-invalid']
                              ? 'border-destructive bg-muted/20'
                              : 'border-border bg-muted/20',
                      (active || pageDragging) && 'ring-ring/50 ring-2',
                  ]
        "
        :tabindex="compact ? undefined : 0"
        :aria-labelledby="labelledBy"
        :aria-label="ariaLabel"
        :aria-describedby="aria['aria-describedby']"
        :aria-invalid="aria['aria-invalid']"
        :aria-disabled="compact || !disabled ? undefined : 'true'"
        data-dropzone
        :data-dragging="dragging > 0 || undefined"
        :data-page-dragging="pageDragging || undefined"
        @paste="paste"
        @dragenter="enter"
        @dragleave="leave"
        @dragover="over"
        @drop="drop"
        @keydown.esc="dragging = 0"
        @dragend="dragging = 0"
    >
        <div
            v-if="compact && dragging > 0"
            class="border-ring bg-background/95 pointer-events-none absolute inset-0 z-10 flex items-center justify-center rounded-lg border-2 border-dashed p-3 text-sm font-medium"
            data-dropzone-overlay
        >
            Drop to add to {{ label }}
        </div>
        <div v-if="!compact" class="grid justify-items-center gap-2">
            <Spinner v-if="busyText()" />
            <Upload
                v-else
                class="text-muted-foreground size-6"
                aria-hidden="true"
            />
            <p
                :class="[
                    'text-sm font-medium',
                    disabled && !busyText() && 'text-muted-foreground',
                ]"
                :id="promptId"
                data-dropzone-prompt
            >
                <template v-if="busyText()">{{ busyText() }}</template>
                <template v-else-if="dragging > 0"
                    >Drop to add to {{ label }}</template
                >
                <template v-else-if="disabled && prompt">{{ prompt }}</template>
                <template v-else
                    >{{ lead ?? 'Drop, paste or' }}
                    <button
                        type="button"
                        class="text-primary focus-visible:outline-ring disabled:text-muted-foreground rounded-sm font-medium underline-offset-4 hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 disabled:cursor-not-allowed disabled:no-underline"
                        :disabled="disabled"
                        data-dropzone-browse
                        @click="browse"
                    >
                        browse
                    </button></template
                >
            </p>
            <p
                v-if="hintText()"
                class="text-muted-foreground text-xs"
                data-dropzone-hint
            >
                {{ hintText() }}
            </p>
        </div>
        <input
            :id="inputId"
            ref="input"
            :aria-label="`Files for ${label}`"
            :name="name"
            :multiple="multiple"
            :disabled="disabled || uploading !== null"
            type="file"
            :accept="accept.join(',')"
            class="sr-only"
            tabindex="-1"
            data-dropzone-input
            data-1p-ignore
            data-lpignore="true"
            data-bwignore
            @change="selected"
        />
        <p v-if="!compact && filename" role="status" class="text-sm break-all">
            {{ filename }} · ready
        </p>
        <p v-if="error" role="alert" class="text-destructive-text text-sm">
            {{ error }}
        </p>
        <slot :browse="browse" />
    </div>
</template>
