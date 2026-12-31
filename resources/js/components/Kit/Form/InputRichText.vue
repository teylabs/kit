<script setup lang="ts">
import {
    Bold,
    Code,
    Heading1,
    Heading2,
    Heading3,
    Heading4,
    Heading5,
    Heading6,
    Highlighter,
    ImagePlus,
    Italic,
    Link,
    List,
    ListOrdered,
    Minus,
    Quote,
    Redo,
    SquareCode,
    Strikethrough,
    Subscript as SubscriptIcon,
    Superscript as SuperscriptIcon,
    Table as TableIcon,
    Underline,
    Undo,
} from '@lucide/vue';
import { mergeAttributes, Node } from '@tiptap/core';
import CodeMark from '@tiptap/extension-code';
import Highlight from '@tiptap/extension-highlight';
import Placeholder from '@tiptap/extension-placeholder';
import Subscript from '@tiptap/extension-subscript';
import Superscript from '@tiptap/extension-superscript';
import {
    Table,
    TableCell,
    TableHeader,
    TableRow,
} from '@tiptap/extension-table';
import TextAlign from '@tiptap/extension-text-align';
import {
    Color,
    FontFamily,
    FontSize,
    TextStyle,
} from '@tiptap/extension-text-style';
import { history } from '@tiptap/pm/history';
import StarterKit from '@tiptap/starter-kit';
import { Editor, EditorContent } from '@tiptap/vue-3';
import {
    type Component,
    computed,
    nextTick,
    onBeforeUnmount,
    onMounted,
    onUpdated,
    ref,
    shallowRef,
    useAttrs,
    useId,
    watch,
} from 'vue';
import Button from '@/components/Kit/Form/Button.vue';
import Field from '@/components/Kit/Form/Field.vue';
import Input from '@/components/Kit/Form/Input.vue';
import Popover from '@/components/Kit/Overlay/Popover.vue';
import { useFieldAria } from './fieldAria';
import { customProperties } from './inputSelect';
import {
    fileIntent,
    fromEditorDocument,
    IMAGE_TYPES,
    imageAccept,
    isImageSource,
    isSafeLink,
    RICH_TEXT_TOOLS,
    splitImageFiles,
    toEditorDocument,
} from './richText';
import type {
    ContentError,
    FileIntent,
    RichDocument,
    RichTextAllow,
    RichTextTool,
} from './richText';

/*
 * A rich-text field on tiptap (InputRichText): `v-model` is the strict RichDocument (richText.ts), validated both ways, so the editor never silently drops what it
 * doesn't support. A stored document outside the subset locks the field and emits `content-error` instead of being rewritten. It sits in a kit Field like any
 * control: give it the Field's `id` and `label` (the textbox's accessible name; the toolbar is "{label} formatting"), and `described-by` for the Field's
 * description or error. `tools` picks and orders the toolbar's controls (all of RICH_TEXT_TOOLS by default); the link control opens a "Link settings" popover
 * (Ctrl/Cmd+K too) that refuses an unsafe link. Pasted or dropped files are never inserted: `file-intent` hands them to the host, which uploads them and adds its
 * own image blocks. `read-only` keeps the content focusable and selectable; `disabled` takes it out of the tab order. `allow` (read when the field mounts) admits
 * more than the strict subset for mirrored content: `textAlign` on paragraphs and headings, and the `textStyle` mark (colour, font family, font size), each value
 * checked strictly and round-tripped; `families` limits a style's font family to the host's own names. It adds no toolbar control. Utilities and tokens only.
 * Images (opt-in): with `allow` naming `image`, an `image-sources` pattern (the host's own references, such as /^media:[0-9a-f-]{36}$/) and an `upload-image`
 * callback, the toolbar's image control picks a file, and pasted or dropped image files are uploaded too. Each becomes an image block at the cursor (or the drop
 * point) with the `src` the callback returns. `image-types` lists the types it takes (PNG, JPEG, GIF, WebP and AVIF by default; add image/heic for a server
 * that converts). `image-url` maps a stored `src` to the address the editor shows, and `image-error` reports a failed upload. Any other
 * file is still the host's `file-intent`. The host's server enforces the same `image-sources` rule. Docs: docs/rich-text-images.md.
 * Fuller notes (opt-in, each with its own control): `allow` naming `headings` (levels 1 and 4–6), `underline`, `codeBlock`, `horizontalRule`, `table` (a Table
 * menu: insert, add or delete a row or column, delete the table), `highlight`, `subscript` or `superscript` adds that node or mark, its control, and its rule.
 * Without them the schema, the validation and the toolbar are the strict subset's.
 */
// Caller attributes (`aria-describedby`, `required`, `data-*` and the rest) land on the editable textbox; its `aria-describedby` joins `described-by` and the
// content error's id, `required` becomes `aria-required`, and `invalid` sets `aria-invalid`. `class`, listeners and the custom properties (`--*`) of a `style` stay on the outer frame.
defineOptions({ inheritAttrs: false });
const props = withDefaults(
    defineProps<{
        modelValue: RichDocument | null;
        label: string;
        id?: string;
        placeholder?: string;
        disabled?: boolean;
        readOnly?: boolean;
        describedBy?: string;
        invalid?: boolean;
        tools?: readonly RichTextTool[];
        privateLinks?: RegExp | null;
        allow?: readonly RichTextAllow[];
        families?: readonly string[] | null;
        imageSources?: RegExp | null;
        uploadImage?:
            | ((
                  file: File,
              ) => Promise<string | { src: string; alt?: string | null }>)
            | null;
        imageUrl?: ((src: string) => string) | null;
        imageTypes?: readonly string[];
    }>(),
    {
        id: undefined,
        placeholder: 'Start typing…',
        disabled: false,
        readOnly: false,
        describedBy: undefined,
        tools: () => RICH_TEXT_TOOLS,
        privateLinks: null,
        allow: () => [],
        families: null,
        imageSources: null,
        uploadImage: null,
        imageUrl: null,
        imageTypes: () => IMAGE_TYPES,
    },
);
const emit = defineEmits<{
    'update:modelValue': [document: RichDocument];
    'file-intent': [intent: FileIntent];
    'content-error': [error: ContentError];
    'image-error': [error: unknown];
    focus: [];
    blur: [];
}>();
const uid = useId();
const controlId = computed(() => props.id ?? `rich-text-${uid}`);
const editor = shallowRef<Editor>();
const contentError = ref('');
const locked = computed(
    () => props.disabled || props.readOnly || Boolean(contentError.value),
);
const linkOpen = ref(false);
const linkValue = ref<string | number>('');
const linkError = ref('');
// Images are on only with all three: the allow flag, the host's source pattern, and its upload callback.
const imagesOn = computed(
    () =>
        props.allow.includes('image') &&
        props.imageSources instanceof RegExp &&
        typeof props.uploadImage === 'function',
);
// The fuller-notes extensions and controls, as `allow` was when the field mounted (the schema can't change after).
const allowed = new Set(props.allow);
const tableOpen = ref(false);
const uploading = ref(0);
// A file the field couldn't take, or an upload that failed, said under the field (it doesn't lock it, unlike a content error).
const imageError = ref('');
const REFUSED_FILE = "This file type can't be added; use a JPEG or PNG photo.";
const imagePicker = ref<HTMLInputElement>();
// The stored `src` stays in the document (data-src); the editor shows the host's address for it.
const ImageBlock = Node.create({
    name: 'image',
    group: 'block',
    atom: true,
    draggable: true,
    addAttributes: () => ({ src: { default: null }, alt: { default: null } }),
    parseHTML: () => [
        {
            tag: 'img[data-src]',
            getAttrs: (element) => ({
                src: (element as HTMLElement).getAttribute('data-src'),
                alt: (element as HTMLElement).getAttribute('alt'),
            }),
        },
    ],
    renderHTML: ({ node }) => [
        'img',
        mergeAttributes({
            'data-src': node.attrs.src,
            src: props.imageUrl
                ? props.imageUrl(String(node.attrs.src))
                : node.attrs.src,
            alt: node.attrs.alt ?? '',
            class: 'my-2 block h-auto max-w-full rounded-md',
            draggable: 'true',
            'data-rich-text-image': '',
        }),
    ],
});
// Whole class strings so Tailwind finds them.
const surface =
    'min-h-32 px-3 py-2 text-sm text-foreground outline-none [&_p]:min-h-5 [&_p+p]:mt-2 [&_h1]:text-2xl [&_h1]:font-semibold [&_h4]:text-base [&_h4]:font-semibold [&_h5]:font-semibold [&_h6]:font-semibold [&_h6]:text-muted-foreground [&_pre]:my-2 [&_pre]:overflow-x-auto [&_pre]:rounded-md [&_pre]:bg-muted [&_pre]:p-3 [&_pre]:font-mono [&_pre_code]:bg-transparent [&_pre_code]:p-0 [&_hr]:my-3 [&_hr]:border-border [&_table]:my-2 [&_table]:w-full [&_table]:border-collapse [&_td]:border [&_td]:border-border [&_td]:px-2 [&_td]:py-1 [&_td]:align-top [&_th]:border [&_th]:border-border [&_th]:bg-muted [&_th]:px-2 [&_th]:py-1 [&_th]:text-left [&_th]:align-top [&_th]:font-semibold [&_.selectedCell]:bg-accent [&_mark]:rounded-sm [&_mark]:bg-accent [&_mark]:px-0.5 [&_mark]:text-accent-foreground [&_h2]:text-xl [&_h2]:font-semibold [&_h3]:text-lg [&_h3]:font-semibold [&_ul]:list-disc [&_ul]:pl-6 [&_ol]:list-decimal [&_ol]:pl-6 [&_blockquote]:border-l-2 [&_blockquote]:border-border [&_blockquote]:pl-3 [&_blockquote]:text-muted-foreground [&_a]:text-primary [&_a]:underline [&_a]:underline-offset-4 [&_code]:rounded-sm [&_code]:bg-muted [&_code]:px-1 [&_code]:font-mono [&_p.is-editor-empty:first-child]:before:pointer-events-none [&_p.is-editor-empty:first-child]:before:float-left [&_p.is-editor-empty:first-child]:before:h-0 [&_p.is-editor-empty:first-child]:before:text-muted-foreground [&_p.is-editor-empty:first-child]:before:content-[attr(data-placeholder)]';

type Tool = {
    label: string;
    icon: Component;
    active?: () => boolean;
    run: () => void;
    can?: () => boolean;
    /** Shown only with this allow value. */
    needs?: RichTextAllow;
};
const controls = computed<
    Record<Exclude<RichTextTool, 'link' | 'image' | 'table'>, Tool>
>(() => {
    const chain = () => editor.value!.chain().focus();
    const is = (name: string, attrs?: Record<string, unknown>) => () =>
        editor.value?.isActive(name, attrs) ?? false;
    const heading = (level: 1 | 2 | 3 | 4 | 5 | 6, icon: Component) => ({
        label: `Heading ${level}`,
        icon,
        active: is('heading', { level }),
        run: () => chain().toggleHeading({ level }).run(),
        needs: level === 2 || level === 3 ? undefined : ('headings' as const),
    });
    return {
        heading1: heading(1, Heading1),
        heading4: heading(4, Heading4),
        heading5: heading(5, Heading5),
        heading6: heading(6, Heading6),
        underline: {
            label: 'Underline',
            icon: Underline,
            active: is('underline'),
            run: () => chain().toggleUnderline().run(),
            needs: 'underline',
        },
        subscript: {
            label: 'Subscript',
            icon: SubscriptIcon,
            active: is('subscript'),
            run: () => chain().toggleSubscript().run(),
            needs: 'subscript',
        },
        superscript: {
            label: 'Superscript',
            icon: SuperscriptIcon,
            active: is('superscript'),
            run: () => chain().toggleSuperscript().run(),
            needs: 'superscript',
        },
        highlight: {
            label: 'Highlight',
            icon: Highlighter,
            active: is('highlight'),
            run: () => chain().toggleHighlight().run(),
            needs: 'highlight',
        },
        codeBlock: {
            label: 'Code block',
            icon: SquareCode,
            active: is('codeBlock'),
            run: () => chain().toggleCodeBlock().run(),
            needs: 'codeBlock',
        },
        horizontalRule: {
            label: 'Horizontal rule',
            icon: Minus,
            run: () => chain().setHorizontalRule().run(),
            needs: 'horizontalRule',
        },
        heading2: {
            label: 'Heading 2',
            icon: Heading2,
            active: is('heading', { level: 2 }),
            run: () => chain().toggleHeading({ level: 2 }).run(),
        },
        heading3: {
            label: 'Heading 3',
            icon: Heading3,
            active: is('heading', { level: 3 }),
            run: () => chain().toggleHeading({ level: 3 }).run(),
        },
        bold: {
            label: 'Bold',
            icon: Bold,
            active: is('bold'),
            run: () => chain().toggleBold().run(),
        },
        italic: {
            label: 'Italic',
            icon: Italic,
            active: is('italic'),
            run: () => chain().toggleItalic().run(),
        },
        strike: {
            label: 'Strikethrough',
            icon: Strikethrough,
            active: is('strike'),
            run: () => chain().toggleStrike().run(),
        },
        code: {
            label: 'Inline code',
            icon: Code,
            active: is('code'),
            run: () => chain().toggleCode().run(),
        },
        bulletList: {
            label: 'Bullet list',
            icon: List,
            active: is('bulletList'),
            run: () => chain().toggleBulletList().run(),
        },
        orderedList: {
            label: 'Ordered list',
            icon: ListOrdered,
            active: is('orderedList'),
            run: () => chain().toggleOrderedList().run(),
        },
        blockquote: {
            label: 'Blockquote',
            icon: Quote,
            active: is('blockquote'),
            run: () => chain().toggleBlockquote().run(),
        },
        undo: {
            label: 'Undo',
            icon: Undo,
            run: () => chain().undo().run(),
            can: () => editor.value?.can().undo() ?? false,
        },
        redo: {
            label: 'Redo',
            icon: Redo,
            run: () => chain().redo().run(),
            can: () => editor.value?.can().redo() ?? false,
        },
    };
});
// Toolbar state re-reads on every transaction.
const tick = ref(0);

function reportError(error: unknown): void {
    contentError.value =
        error instanceof Error
            ? error.message
            : 'Unsupported rich-text document.';
    emit('content-error', {
        code: 'invalid-document',
        message: contentError.value,
    });
}

const attrs = useAttrs();
const frameAttrs = computed(() =>
    Object.fromEntries(
        Object.entries(attrs).filter(
            ([name]) => name === 'class' || /^on[A-Z]/.test(name),
        ),
    ),
);
function callerAttributes(): Record<string, string> {
    const own: Record<string, string> = {};
    for (const [name, value] of Object.entries(attrs)) {
        if (
            name === 'class' ||
            name === 'style' ||
            /^on[A-Z]/.test(name) ||
            name === 'required' ||
            value === undefined ||
            value === null ||
            value === false
        )
            continue;
        own[name] = value === true ? '' : String(value);
    }
    if (attrs.required !== undefined && attrs.required !== false)
        own['aria-required'] = 'true';
    return own;
}

// Inside a Field: described only by what it renders (plus the caller's ids and `described-by`), and invalid while it has an error.
const fieldAria = useFieldAria(
    {
        get 'aria-describedby'() {
            return [callerAttributes()['aria-describedby'], props.describedBy]
                .filter(Boolean)
                .join(' ');
        },
        get 'aria-invalid'() {
            return callerAttributes()['aria-invalid'];
        },
    },
    () => props.invalid,
);

function attributes(): Record<string, string> {
    const caller = callerAttributes();
    delete caller['aria-describedby'];
    // Only ids of nodes that exist: none, and the attribute is left off.
    const describedBy = [
        ...new Set(
            [
                fieldAria.value['aria-describedby'],
                contentError.value ? `${controlId.value}-error` : '',
                imageError.value ? `${controlId.value}-image-error` : '',
            ]
                .flatMap((ids) => (ids ?? '').split(/\s+/))
                .filter(Boolean),
        ),
    ].join(' ');
    return {
        ...caller,
        ...(describedBy ? { 'aria-describedby': describedBy } : {}),
        id: controlId.value,
        role: 'textbox',
        'aria-label': props.label,
        'aria-multiline': 'true',
        'aria-disabled': String(props.disabled),
        'aria-readonly': String(props.readOnly || Boolean(contentError.value)),
        'aria-invalid': String(
            Boolean(contentError.value) ||
                fieldAria.value['aria-invalid'] === 'true',
        ),
        tabindex: props.disabled ? '-1' : '0',
        class: surface,
        'data-rich-text-content': '',
    };
}

function syncState(): void {
    editor.value?.setEditable(!locked.value, false);
    editor.value?.setOptions({
        editorProps: {
            ...editor.value.options.editorProps,
            attributes: attributes(),
        },
    });
    if (locked.value) {
        linkOpen.value = false;
        tableOpen.value = false;
    }
}

function hydrate(): void {
    const current = editor.value;
    if (!current) return;
    try {
        const document = toEditorDocument(
            props.modelValue,
            props.privateLinks,
            props.allow,
            props.families,
            props.imageSources,
        );
        const node = current.schema.nodeFromJSON(document);
        node.check();
        contentError.value = '';
        if (!node.eq(current.state.doc)) {
            current.commands.setContent(document, {
                emitUpdate: false,
                errorOnInvalidContent: true,
            });
            // A document the host replaced starts a new history: undo must not bring back the previous one.
            current.unregisterPlugin('history');
            current.registerPlugin(history());
            linkOpen.value = false;
        }
    } catch (error) {
        reportError(error);
    }
    syncState();
}

function files(
    source: FileIntent['source'],
    list: FileList | undefined,
    position: number,
): boolean {
    const { handled, intent } = fileIntent(
        source,
        list,
        position,
        locked.value,
    );
    if (!intent) return handled;
    const { images, rest } = imagesOn.value
        ? splitImageFiles(intent.files, props.imageTypes)
        : { images: [], rest: intent.files };
    // An image the field doesn't take (a HEIC photo, say) is said under the field; any other file is the host's, as before.
    if (imagesOn.value)
        imageError.value = rest.some(looksLikeImage) ? REFUSED_FILE : '';
    if (images.length) void insertImages(images, position);
    if (rest.length) emit('file-intent', { ...intent, files: rest });
    return handled;
}

/** Uploads each file through the host's callback and puts its image at `position` (the cursor when null), in order. A failed upload inserts nothing. */
async function insertImages(
    list: readonly File[],
    position: number | null,
): Promise<void> {
    if (!imagesOn.value || locked.value || !props.uploadImage) return;
    // Mapped through every change while the uploads run, so typing meanwhile doesn't misplace the images.
    let at = position;
    for (const file of list) {
        uploading.value++;
        try {
            const result = await props.uploadImage(file);
            const image =
                typeof result === 'string'
                    ? { src: result, alt: null }
                    : { src: result?.src, alt: result?.alt ?? null };
            if (!isImageSource(image.src, props.imageSources))
                throw new Error('The uploaded image has no allowed source.');
            const current = editor.value;
            if (!current || locked.value) return;
            const content = { type: 'image', attrs: image };
            const target =
                at === null
                    ? current.state.selection.to
                    : Math.min(at, current.state.doc.content.size);
            current.chain().focus().insertContentAt(target, content).run();
            at = current.state.selection.to;
        } catch (error) {
            imageError.value =
                error instanceof Error && error.message
                    ? error.message
                    : "The image couldn't be uploaded.";
            emit('image-error', error);
        } finally {
            uploading.value--;
        }
    }
}
function pickImage(): void {
    if (imagesOn.value && !locked.value) imagePicker.value?.click();
}
function picked(event: Event): void {
    const input = event.target as HTMLInputElement;
    const chosen = Array.from(input.files ?? []);
    input.value = '';
    const { images, rest } = splitImageFiles(chosen, props.imageTypes);
    imageError.value = rest.length ? REFUSED_FILE : '';
    if (images.length) void insertImages(images, null);
}
/** A file that is an image of some kind, by its type or its name, though maybe not one the field takes. */
function looksLikeImage(file: File): boolean {
    return (
        file.type.startsWith('image/') ||
        /\.(png|jpe?g|gif|webp|avif|heic|heif|tiff?|bmp|svg)$/i.test(file.name)
    );
}

onMounted(() => {
    editor.value = new Editor({
        extensions: [
            StarterKit.configure({
                heading: {
                    levels: allowed.has('headings')
                        ? [1, 2, 3, 4, 5, 6]
                        : [2, 3],
                },
                codeBlock: allowed.has('codeBlock') ? {} : false,
                code: false,
                horizontalRule: allowed.has('horizontalRule') ? {} : false,
                underline: allowed.has('underline') ? {} : false,
                trailingNode: false,
                link: {
                    openOnClick: false,
                    autolink: false,
                    linkOnPaste: false,
                    isAllowedUri: (href) =>
                        isSafeLink(href, props.privateLinks),
                    HTMLAttributes: {
                        target: null,
                        rel: 'noopener noreferrer',
                    },
                },
            }),
            CodeMark.extend({ excludes: '' }),
            Placeholder.configure({ placeholder: () => props.placeholder }),
            ...(props.allow.includes('textAlign')
                ? [
                      TextAlign.configure({
                          types: ['heading', 'paragraph'],
                          alignments: ['left', 'center', 'right', 'justify'],
                          defaultAlignment: null,
                      }),
                  ]
                : []),
            ...(props.allow.includes('textStyle')
                ? [TextStyle, Color, FontFamily, FontSize]
                : []),
            ...(props.allow.includes('image') ? [ImageBlock] : []),
            ...(allowed.has('table')
                ? [Table, TableRow, TableHeader, TableCell]
                : []),
            ...(allowed.has('highlight')
                ? [Highlight.configure({ multicolor: true })]
                : []),
            // Subscript and superscript exclude each other, as the document rule does.
            ...(allowed.has('subscript')
                ? [Subscript.extend({ excludes: 'superscript' })]
                : []),
            ...(allowed.has('superscript')
                ? [Superscript.extend({ excludes: 'subscript' })]
                : []),
        ],
        content: { type: 'doc', content: [{ type: 'paragraph' }] },
        editable: false,
        editorProps: {
            attributes: attributes(),
            handlePaste: (view, event) =>
                files(
                    'paste',
                    event.clipboardData?.files,
                    view.state.selection.from,
                ),
            handleDOMEvents: {
                drop: (view, event) => {
                    const handled = files(
                        'drop',
                        event.dataTransfer?.files,
                        view.posAtCoords({
                            left: event.clientX,
                            top: event.clientY,
                        })?.pos ?? view.state.selection.from,
                    );
                    if (handled) event.preventDefault();
                    return handled;
                },
            },
            handleKeyDown: (_view, event) => {
                if (
                    (event.ctrlKey || event.metaKey) &&
                    event.key.toLowerCase() === 'k' &&
                    props.tools.includes('link')
                ) {
                    event.preventDefault();
                    void openLink();
                    return true;
                }
                return false;
            },
        },
        onTransaction: () => {
            tick.value++;
        },
        onUpdate: ({ editor: current }) => {
            if (locked.value) return;
            try {
                emit(
                    'update:modelValue',
                    fromEditorDocument(
                        current.getJSON(),
                        props.privateLinks,
                        props.allow,
                        props.families,
                        props.imageSources,
                    ),
                );
            } catch (error) {
                reportError(error);
                syncState();
            }
        },
        onFocus: () => emit('focus'),
        onBlur: () => emit('blur'),
    });
    hydrate();
});
watch(
    [
        () => props.modelValue,
        () => props.privateLinks,
        () => props.allow,
        () => props.families,
        () => props.imageSources,
    ],
    hydrate,
    { deep: true },
);
watch(
    [
        locked,
        () => props.disabled,
        () => props.readOnly,
        () => props.label,
        controlId,
        fieldAria,
        imageError,
    ],
    syncState,
);
// Attributes aren't reactive: after a render, re-apply them to the editable only when the caller's have changed.
let lastCaller = '';
onUpdated(() => {
    const next = JSON.stringify(callerAttributes());
    if (next === lastCaller) return;
    lastCaller = next;
    syncState();
});
onBeforeUnmount(() => editor.value?.destroy());

async function openLink(): Promise<void> {
    if (locked.value || !editor.value) return;
    linkValue.value = editor.value.getAttributes('link').href ?? '';
    linkError.value = '';
    linkOpen.value = true;
    await nextTick();
    // The field exists once the popover's content has mounted, which reka-ui 2.12 does a frame or more after `open`: focus it then, within a few frames.
    // The Popover's own panel focus leaves focus alone once it is inside the panel.
    for (let frame = 0; frame < 10 && linkOpen.value; frame++) {
        const field = document.getElementById(`${controlId.value}-link`);
        if (field) {
            field.focus();
            if (document.activeElement === field) return;
        }
        await new Promise((done) => requestAnimationFrame(done));
    }
}
function closeLink(): void {
    linkOpen.value = false;
    editor.value?.view.focus();
}
function applyLink(): void {
    if (locked.value || !editor.value) return;
    const href = String(linkValue.value ?? '').trim();
    if (!isSafeLink(href, props.privateLinks)) {
        linkError.value = 'Enter an http, https, mailto, tel or relative link.';
        return;
    }
    editor.value
        .chain()
        .focus()
        .extendMarkRange('link')
        .setLink({ href })
        .run();
    closeLink();
}
function removeLink(): void {
    if (locked.value) return;
    editor.value?.chain().focus().extendMarkRange('link').unsetLink().run();
    closeLink();
}
const tableCommands = computed(() => {
    const run =
        (
            command: (chain: ReturnType<Editor['chain']>) => unknown,
            check: (can: ReturnType<Editor['can']>) => boolean,
        ) =>
        () => ({
            run: () => {
                if (locked.value || !editor.value) return;
                command(editor.value.chain().focus());
                tableOpen.value = false;
            },
            off:
                tick.value < 0 ||
                locked.value ||
                !editor.value ||
                !check(editor.value.can()),
        });
    return [
        {
            name: 'insert',
            label: 'Insert table',
            ...run(
                (c) =>
                    c
                        .insertTable({ rows: 3, cols: 3, withHeaderRow: true })
                        .run(),
                (c) => c.insertTable({ rows: 3, cols: 3, withHeaderRow: true }),
            )(),
        },
        {
            name: 'addRow',
            label: 'Add row',
            ...run(
                (c) => c.addRowAfter().run(),
                (c) => c.addRowAfter(),
            )(),
        },
        {
            name: 'deleteRow',
            label: 'Delete row',
            ...run(
                (c) => c.deleteRow().run(),
                (c) => c.deleteRow(),
            )(),
        },
        {
            name: 'addColumn',
            label: 'Add column',
            ...run(
                (c) => c.addColumnAfter().run(),
                (c) => c.addColumnAfter(),
            )(),
        },
        {
            name: 'deleteColumn',
            label: 'Delete column',
            ...run(
                (c) => c.deleteColumn().run(),
                (c) => c.deleteColumn(),
            )(),
        },
        {
            name: 'deleteTable',
            label: 'Delete table',
            ...run(
                (c) => c.deleteTable().run(),
                (c) => c.deleteTable(),
            )(),
        },
    ];
});
const pressed = (tool: Tool) =>
    tick.value >= 0 && tool.active ? String(tool.active()) : undefined;
const off = (tool: Tool) =>
    tick.value >= 0 && (locked.value || (tool.can ? !tool.can() : false));
defineExpose({
    focus: () => {
        if (!props.disabled) editor.value?.view.focus();
    },
});
</script>
<template>
    <div
        v-bind="frameAttrs"
        :style="customProperties(attrs.style)"
        :class="[
            'dark:bg-background focus-within:ring-ring min-w-0 rounded-md border border-[color:var(--kit-field-edge,var(--input))] bg-[var(--kit-field,var(--card))] shadow-(--kit-elevation-1) focus-within:ring-2',
            disabled && 'opacity-50',
            readOnly && 'bg-muted',
        ]"
        data-input-rich-text
        :data-locked="locked || undefined"
    >
        <div
            v-if="editor && tools.length && !readOnly"
            role="toolbar"
            :aria-label="`${label} formatting`"
            class="border-border flex flex-wrap gap-1 border-b p-1"
            data-rich-text-toolbar
        >
            <template v-for="name in tools" :key="name">
                <Popover
                    v-if="name === 'link'"
                    v-model:open="linkOpen"
                    label="Link settings"
                    width="sm"
                    :close-button="false"
                >
                    <template #trigger>
                        <Button
                            type="button"
                            variant="ghost"
                            size="icon"
                            aria-label="Edit link"
                            title="Edit link"
                            :aria-pressed="
                                tick >= 0 && editor.isActive('link')
                                    ? 'true'
                                    : 'false'
                            "
                            :disabled="locked"
                            data-rich-text-tool="link"
                            @mousedown.prevent
                            @click.prevent="openLink"
                        >
                            <Link class="size-4" aria-hidden="true" />
                        </Button>
                    </template>
                    <form
                        class="grid gap-3"
                        data-rich-text-link
                        @submit.prevent="applyLink"
                    >
                        <Field
                            :id="`${controlId}-link`"
                            label="Link address"
                            :error="linkError || undefined"
                        >
                            <Input
                                :id="`${controlId}-link`"
                                v-model="linkValue"
                                :invalid="Boolean(linkError)"
                                autocomplete="off"
                                inputmode="url"
                            />
                        </Field>
                        <div class="flex flex-wrap gap-2">
                            <Button type="submit" size="sm">Apply link</Button>
                            <Button
                                type="button"
                                size="sm"
                                variant="ghost"
                                @click="removeLink"
                                >Remove link</Button
                            >
                            <Button
                                type="button"
                                size="sm"
                                variant="ghost"
                                @click="closeLink"
                                >Cancel</Button
                            >
                        </div>
                    </form>
                </Popover>
                <template v-else-if="name === 'image'">
                    <template v-if="imagesOn">
                        <Button
                            type="button"
                            variant="ghost"
                            size="icon"
                            aria-label="Insert image"
                            title="Insert image"
                            :disabled="locked"
                            :aria-busy="uploading > 0 ? 'true' : undefined"
                            data-rich-text-tool="image"
                            @mousedown.prevent
                            @click="pickImage"
                        >
                            <ImagePlus class="size-4" aria-hidden="true" />
                        </Button>
                    </template>
                </template>
                <template v-else-if="name === 'table'">
                    <Popover
                        v-if="allowed.has('table')"
                        v-model:open="tableOpen"
                        label="Table"
                        width="sm"
                        :close-button="false"
                    >
                        <template #trigger>
                            <Button
                                type="button"
                                variant="ghost"
                                size="icon"
                                aria-label="Table"
                                title="Table"
                                :aria-pressed="
                                    tick >= 0 && editor.isActive('table')
                                        ? 'true'
                                        : 'false'
                                "
                                :disabled="locked"
                                data-rich-text-tool="table"
                                @mousedown.prevent
                            >
                                <TableIcon class="size-4" aria-hidden="true" />
                            </Button>
                        </template>
                        <div class="grid gap-1" data-rich-text-table-menu>
                            <Button
                                v-for="command in tableCommands"
                                :key="command.name"
                                type="button"
                                size="sm"
                                variant="ghost"
                                class="justify-start"
                                :disabled="command.off"
                                :data-rich-text-table="command.name"
                                @mousedown.prevent
                                @click="command.run"
                                >{{ command.label }}</Button
                            >
                        </div>
                    </Popover>
                </template>
                <Button
                    v-else-if="
                        !controls[name].needs ||
                        allowed.has(controls[name].needs)
                    "
                    type="button"
                    variant="ghost"
                    size="icon"
                    :aria-label="controls[name].label"
                    :title="controls[name].label"
                    :aria-pressed="pressed(controls[name])"
                    :disabled="off(controls[name])"
                    :data-rich-text-tool="name"
                    @mousedown.prevent
                    @click="controls[name].run()"
                >
                    <component
                        :is="controls[name].icon"
                        class="size-4"
                        aria-hidden="true"
                    />
                </Button>
            </template>
            <!-- Outside the v-for, so `imagePicker` is this one input and not an array of them. -->
            <input
                v-if="imagesOn"
                ref="imagePicker"
                type="file"
                :accept="imageAccept(imageTypes)"
                multiple
                class="sr-only"
                tabindex="-1"
                aria-hidden="true"
                data-rich-text-image-picker
                data-1p-ignore
                data-lpignore="true"
                data-bwignore
                @change="picked"
            />
        </div>
        <EditorContent :editor="editor" />
        <p
            v-if="uploading > 0"
            role="status"
            class="border-border text-muted-foreground border-t px-3 py-2 text-sm"
            data-rich-text-uploading
        >
            Uploading image…
        </p>
        <p
            v-if="imageError"
            :id="`${controlId}-image-error`"
            role="alert"
            class="border-border text-destructive-text border-t px-3 py-2 text-sm"
            data-rich-text-image-error
        >
            {{ imageError }}
        </p>
        <p
            v-if="contentError"
            :id="`${controlId}-error`"
            role="alert"
            class="border-border text-destructive-text border-t px-3 py-2 text-sm"
            data-rich-text-error
        >
            {{ contentError }}
        </p>
    </div>
</template>
