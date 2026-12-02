<script setup lang="ts">
import { onBeforeUnmount, onMounted } from 'vue';
import {
    DialogContent,
    DialogDescription,
    DialogOverlay,
    DialogPortal,
    DialogRoot,
    DialogTitle,
    VisuallyHidden,
} from 'reka-ui';
import CommandPalettePanel from './CommandPalettePanel.vue';
import type {
    CommandGroup,
    CommandItem,
    CommandSource,
} from './commandPalette';
import { opensSearch } from './search';

/*
 * A command palette (a prototype, not for release): a field and a grouped list of things to go to or do, on Reka's Listbox. `inline` sits in the page
 * (a settings home's search: the list opens under the field); `dialog` is the global palette, a centred dialog that ⌘K, Ctrl+K or `/` (when not
 * typing) opens (`hotkeys`), with a visually hidden title, that returns focus to whatever opened it. The field is an ARIA combobox; the first option is
 * active (`highlightFirst`), Enter chooses it, ⌘/Ctrl+Enter submits the term (`submit`, then `url?q=` when `url` is set), ⌘/Ctrl-click opens an item's
 * url in a new tab. ↓/↑ wrap and skip disabled options, PageDown/PageUp jump between groups, ⌘↓/⌘↑ go to the last or first, Home/End stay with the
 * caret. Escape: inline clears the term, then closes the list; the dialog closes. Results come from `sources` (or the registered ones) and, with
 * `url`, a server answering `{ groups, partial }` as SearchBox's does. A local source answers at once; a promise waits `debounce` ms, and a stale
 * answer is dropped. A leading prefix (a source's `prefix`, `@` people) scopes the search to that source; the footer teaches the prefixes. Recents are
 * the host's: pass them as `idle` groups (readRecents / rememberRecent keep them per device). Slots: item, empty, footer.
 */
const props = withDefaults(
    defineProps<{
        presentation?: 'inline' | 'dialog';
        label?: string;
        placeholder?: string;
        url?: string;
        sources?: CommandSource[];
        idle?: CommandGroup[];
        minLength?: number;
        debounce?: number;
        seeAll?: boolean;
        highlightFirst?: boolean;
        hotkeys?: boolean;
    }>(),
    {
        presentation: 'inline',
        label: 'Search',
        placeholder: 'Search',
        url: undefined,
        sources: undefined,
        idle: undefined,
        minLength: 1,
        debounce: 250,
        seeAll: true,
        highlightFirst: true,
        hotkeys: true,
    },
);
defineEmits<{
    select: [item: CommandItem, event?: Event];
    submit: [term: string];
}>();
const query = defineModel<string>('query', { default: '' });
const open = defineModel<boolean>('open', { default: false });

function globalKey(event: KeyboardEvent): void {
    const target = event.target as HTMLElement | null;
    const typing =
        !!target &&
        (target.isContentEditable ||
            ['INPUT', 'TEXTAREA', 'SELECT'].includes(target.tagName));
    const overlayOpen = !!document.querySelector(
        '[role="dialog"][data-state="open"], [role="menu"][data-state="open"]',
    );
    if (open.value || !opensSearch(event, typing, overlayOpen)) return;
    event.preventDefault();
    open.value = true;
}
onMounted(() => {
    if (props.presentation === 'dialog' && props.hotkeys)
        window.addEventListener('keydown', globalKey);
});
onBeforeUnmount(() => window.removeEventListener('keydown', globalKey));
</script>
<template>
    <DialogRoot v-if="presentation === 'dialog'" v-model:open="open">
        <DialogPortal>
            <DialogOverlay class="fixed inset-0 z-50 bg-black/40" />
            <DialogContent
                class="border-border bg-popover text-popover-foreground fixed top-[10vh] left-1/2 z-50 flex max-h-[80vh] w-[calc(100%-2rem)] max-w-xl -translate-x-1/2 flex-col overflow-hidden rounded-xl border shadow-xl"
                data-command-dialog
            >
                <VisuallyHidden
                    ><DialogTitle>{{ label }}</DialogTitle
                    ><DialogDescription
                        >Type to search. Arrow keys move, Enter
                        opens.</DialogDescription
                    ></VisuallyHidden
                >
                <CommandPalettePanel
                    v-bind="props"
                    v-model:query="query"
                    v-model:open="open"
                    @select="(item, event) => $emit('select', item, event)"
                    @submit="(term) => $emit('submit', term)"
                >
                    <template v-for="(_, name) in $slots" #[name]="scope"
                        ><slot :name="name" v-bind="scope ?? {}"
                    /></template>
                </CommandPalettePanel>
            </DialogContent>
        </DialogPortal>
    </DialogRoot>
    <CommandPalettePanel
        v-else
        v-bind="props"
        v-model:query="query"
        v-model:open="open"
        @select="(item, event) => $emit('select', item, event)"
        @submit="(term) => $emit('submit', term)"
    >
        <template v-for="(_, name) in $slots" #[name]="scope"
            ><slot :name="name" v-bind="scope ?? {}"
        /></template>
    </CommandPalettePanel>
</template>
