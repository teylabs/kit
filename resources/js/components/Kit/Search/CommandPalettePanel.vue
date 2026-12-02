<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { computed, nextTick, onBeforeUnmount, ref, useId, watch } from 'vue';
import {
    ListboxContent,
    ListboxFilter,
    ListboxGroup,
    ListboxGroupLabel,
    ListboxItem,
    ListboxRoot,
} from 'reka-ui';
import EmptyState from '@/components/Kit/Feedback/EmptyState.vue';
import { provideCard } from '@/components/Kit/Surface/surface';
import {
    commandOptionId,
    registeredCommandSources,
    scopeTerm,
    type CommandGroup,
    type CommandItem,
    type CommandSource,
} from './commandPalette';

/*
 * CommandPalette's field and list (see CommandPalette.vue): the combobox on Reka's Listbox, the sources, the keys and the status. Internal.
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
    },
);
const emit = defineEmits<{
    select: [item: CommandItem, event?: Event];
    submit: [term: string];
}>();
const query = defineModel<string>('query', { default: '' });
const open = defineModel<boolean>('open', { default: false });
const id = useId();
const listId = `${id}-list`;
// Reka's ListboxRoot is generic, so its instance type is spelled out: what the palette calls on it.
const root = ref<{
    highlightItem: (value: string) => void;
    highlightFirstItem: () => void;
    highlightedElement: HTMLElement | null;
}>();
const field = ref<{ $el: HTMLInputElement }>();
const dialog = computed(() => props.presentation === 'dialog');
// The popup and the dialog are surfaces of their own: what is inside (the empty state) draws no ground card.
provideCard(() => true);

const allSources = computed(() =>
    [...(props.sources ?? registeredCommandSources())].sort(
        (a, b) => (a.order ?? 0) - (b.order ?? 0),
    ),
);
const scoped = computed(() => scopeTerm(query.value, allSources.value));
const term = computed(() => scoped.value.term);
const idleMode = computed(
    () => term.value.length < props.minLength && !scoped.value.scope,
);
const answers = ref<Record<string, CommandItem[]>>({});
const pending = ref<Set<string>>(new Set());
const failed = ref<Set<string>>(new Set());
let sequence = 0;
let timer: ReturnType<typeof setTimeout> | undefined;
let controller: AbortController | undefined;

const groups = computed<CommandGroup[]>(() => {
    if (idleMode.value) {
        const idle =
            props.idle ??
            allSources.value.map((source) => ({
                key: source.key,
                label: source.label,
                items: source.idle?.() ?? [],
            }));
        return idle.filter((group) => group.items.length);
    }
    const keys = [
        ...(scoped.value.scope ? [scoped.value.scope] : allSources.value).map(
            (source) => source.key,
        ),
        ...Object.keys(answers.value).filter((key) =>
            key.startsWith('server:'),
        ),
    ];
    return keys
        .map((key) => ({
            key,
            label:
                allSources.value.find((source) => source.key === key)?.label ??
                serverLabels.value[key] ??
                key,
            items: answers.value[key] ?? [],
        }))
        .filter((group) => group.items.length);
});
const serverLabels = ref<Record<string, string>>({});
const options = computed(() =>
    groups.value.flatMap((group) =>
        group.items.map((item) => ({
            item,
            group: group.key,
            optionId: commandOptionId(group.key, item.id),
        })),
    ),
);
const byValue = computed(
    () => new Map(options.value.map((option) => [option.optionId, option])),
);
const busy = computed(() => pending.value.size > 0);
const partial = computed(() => failed.value.size > 0);
const active = ref<string | null>(null);
const listShown = computed(() =>
    dialog.value
        ? open.value
        : open.value && (groups.value.length > 0 || !idleMode.value),
);
const prefixed = computed(() =>
    allSources.value.filter((source) => source.prefix),
);

function search(): void {
    sequence++;
    clearTimeout(timer);
    controller?.abort();
    answers.value = {};
    pending.value = new Set();
    failed.value = new Set();
    serverLabels.value = {};
    if (idleMode.value) return void refreshHighlight();
    const asked = sequence;
    const signal = (controller = new AbortController()).signal;
    const settle = (
        key: string,
        run: () => Promise<CommandItem[] | void> | CommandItem[],
    ) => {
        let result: ReturnType<typeof run>;
        try {
            result = run();
        } catch {
            failed.value = new Set([...failed.value, key]);
            return;
        }
        if (!(result instanceof Promise)) {
            answers.value = {
                ...answers.value,
                [key]: result as CommandItem[],
            };
            return;
        }
        pending.value = new Set([...pending.value, key]);
        result
            .then((items) => {
                if (asked === sequence && items)
                    answers.value = { ...answers.value, [key]: items };
            })
            .catch((error) => {
                if (
                    asked === sequence &&
                    !(
                        error instanceof DOMException &&
                        error.name === 'AbortError'
                    )
                )
                    failed.value = new Set([...failed.value, key]);
            })
            .finally(() => {
                if (asked !== sequence) return;
                const next = new Set(pending.value);
                next.delete(key);
                pending.value = next;
                refreshHighlight();
            });
    };
    const remote: Array<() => void> = [];
    for (const source of scoped.value.scope
        ? [scoped.value.scope]
        : allSources.value) {
        // A local source answers at once; a source that returns a promise is asked again after the debounce, so a server sees one request per pause.
        let probe: unknown;
        const local = new AbortController();
        try {
            probe = source.search(term.value, local.signal);
        } catch {
            failed.value = new Set([...failed.value, source.key]);
            continue;
        }
        if (probe instanceof Promise) {
            local.abort();
            probe.catch(() => {});
            pending.value = new Set([...pending.value, source.key]);
            remote.push(() =>
                settle(
                    source.key,
                    () =>
                        source.search(term.value, signal) as Promise<
                            CommandItem[]
                        >,
                ),
            );
        } else settle(source.key, () => probe as CommandItem[]);
    }
    if (props.url && !scoped.value.scope) {
        pending.value = new Set([...pending.value, 'server']);
        remote.push(() =>
            settle('server', async () => {
                const response = await fetch(
                    `${props.url}?${new URLSearchParams({ q: term.value })}`,
                    {
                        headers: {
                            Accept: 'application/json',
                            'X-Requested-With': 'XMLHttpRequest',
                        },
                        credentials: 'same-origin',
                        signal,
                    },
                );
                if (!response.ok) throw new Error(String(response.status));
                const body = (await response.json()) as {
                    groups: Array<{
                        key: string;
                        label: string;
                        results: CommandItem[];
                    }>;
                    partial: boolean;
                };
                if (asked !== sequence) return;
                const next = { ...answers.value };
                for (const group of body.groups) {
                    next[`server:${group.key}`] = group.results.map(
                        (result) => ({
                            ...result,
                            url: result.url ?? undefined,
                        }),
                    );
                    serverLabels.value = {
                        ...serverLabels.value,
                        [`server:${group.key}`]: group.label,
                    };
                }
                answers.value = next;
                if (body.partial)
                    failed.value = new Set([...failed.value, 'server']);
            }),
        );
    }
    if (remote.length)
        timer = setTimeout(
            () => remote.forEach((start) => start()),
            props.debounce,
        );
    refreshHighlight();
}
watch(query, () => {
    if (!dialog.value) open.value = true;
    search();
});
watch(open, (now) => {
    if (now) search();
    else if (dialog.value) query.value = '';
});

function refreshHighlight(): void {
    nextTick(() => {
        const current = active.value && byValue.value.get(active.value);
        if (current && !current.item.disabled)
            return root.value?.highlightItem(active.value!);
        active.value = null;
        if (props.highlightFirst) root.value?.highlightFirstItem();
    });
}
function onHighlight(
    payload: { ref: HTMLElement; value: unknown } | undefined,
): void {
    active.value = (payload?.value as string | undefined) ?? null;
    payload?.ref?.scrollIntoView({ block: 'nearest' });
}
function enabled(): string[] {
    return options.value
        .filter((option) => !option.item.disabled)
        .map((option) => option.optionId);
}
function jump(direction: 1 | -1): void {
    const list = options.value.filter((option) => !option.item.disabled);
    if (!list.length) return;
    const index = list.findIndex((option) => option.optionId === active.value);
    const group = list[index]?.group;
    const order = groups.value
        .map((g) => g.key)
        .filter((key) => list.some((option) => option.group === key));
    const at = order.indexOf(group ?? '');
    const target = order[(at + direction + order.length) % order.length];
    const first = list.find((option) => option.group === target);
    if (first) root.value?.highlightItem(first.optionId);
}

function choose(item: CommandItem, event?: Event): void {
    if (item.disabled) return;
    emit('select', item, event);
    const pointer = event instanceof MouseEvent ? event : null;
    if (item.url && pointer && (pointer.metaKey || pointer.ctrlKey)) {
        window.open(item.url, '_blank', 'noopener');
        return;
    }
    finish();
    if (item.run) item.run();
    else if (item.url) router.visit(item.url);
}
function onSelect(event: {
    preventDefault: () => void;
    detail: { originalEvent: Event; value?: unknown };
}): void {
    event.preventDefault();
    const option = byValue.value.get(event.detail.value as string);
    if (option) choose(option.item, event.detail.originalEvent);
}
const allResults = computed(() =>
    props.url ? `${props.url}?${new URLSearchParams({ q: term.value })}` : '',
);
function submit(): void {
    const raw = term.value;
    if (!raw) return;
    emit('submit', raw);
    const target = props.url
        ? `${props.url}?${new URLSearchParams({ q: raw })}`
        : '';
    finish();
    if (target) router.visit(target);
}
function finish(): void {
    if (dialog.value) open.value = false;
    else {
        query.value = '';
        open.value = false;
    }
}

// Keys the palette takes before Reka's filter sees them (capture on the wrapper): Home/End go back to the caret, the group and edge jumps,
// ⌘/Ctrl+Enter, and Escape. ↓/↑ and Enter go on to Reka (loop on, disabled options skipped). Nothing while an IME is composing.
function keydown(event: KeyboardEvent): void {
    if (event.isComposing || event.keyCode === 229) {
        event.stopPropagation();
        return;
    }
    const command = event.metaKey || event.ctrlKey;
    if (event.key === 'Home' || event.key === 'End')
        return event.stopPropagation();
    if (
        !listShown.value &&
        (event.key === 'ArrowDown' || event.key === 'ArrowUp')
    ) {
        open.value = true;
        return;
    }
    if (event.key === 'PageDown' || event.key === 'PageUp') {
        event.preventDefault();
        event.stopPropagation();
        jump(event.key === 'PageDown' ? 1 : -1);
    } else if (
        command &&
        (event.key === 'ArrowDown' || event.key === 'ArrowUp')
    ) {
        event.preventDefault();
        event.stopPropagation();
        const list = enabled();
        const target = event.key === 'ArrowDown' ? list.at(-1) : list[0];
        if (target) root.value?.highlightItem(target);
    } else if (command && event.key === 'Enter') {
        event.preventDefault();
        event.stopPropagation();
        submit();
    } else if (event.key === 'Escape' && !dialog.value) {
        event.preventDefault();
        event.stopPropagation();
        if (query.value) query.value = '';
        else open.value = false;
    }
}

const status = computed(() => {
    if (!listShown.value || idleMode.value) return '';
    if (busy.value) return 'Searching…';
    const count = options.value.length;
    const found =
        count === 0
            ? 'No results'
            : `${count} ${count === 1 ? 'result' : 'results'}`;
    return partial.value
        ? `${found}. Some sources could not be searched`
        : found;
});
// The status is announced a beat after it settles, so typing does not read out every count on the way.
const announced = ref('');
let announceTimer: ReturnType<typeof setTimeout> | undefined;
watch(status, (now) => {
    clearTimeout(announceTimer);
    announceTimer = setTimeout(() => (announced.value = now), 400);
});

onBeforeUnmount(() => {
    clearTimeout(timer);
    clearTimeout(announceTimer);
    controller?.abort();
});
defineExpose({
    focus: () => field.value?.$el?.focus(),
});
</script>
<template>
    <div
        :class="dialog ? 'flex min-h-0 flex-1 flex-col' : 'relative min-w-0'"
        :data-command-palette="presentation"
    >
        <ListboxRoot
            ref="root"
            :loop="true"
            :highlight-on-hover="true"
            class="flex min-h-0 flex-col"
            @highlight="onHighlight"
            @keydown.capture="keydown"
        >
            <div :class="dialog ? 'border-border border-b p-2' : ''">
                <ListboxFilter
                    ref="field"
                    v-model="query"
                    role="combobox"
                    autocomplete="off"
                    spellcheck="false"
                    maxlength="100"
                    aria-autocomplete="list"
                    :auto-focus="dialog"
                    :aria-label="label"
                    :placeholder="placeholder"
                    :aria-expanded="listShown"
                    :aria-controls="listId"
                    :aria-activedescendant="
                        listShown && active
                            ? (root?.highlightedElement?.id ?? undefined)
                            : undefined
                    "
                    :class="
                        dialog
                            ? 'text-foreground placeholder:text-muted-foreground h-10 w-full rounded-md bg-transparent px-2 text-base focus-visible:outline-none'
                            : 'text-foreground placeholder:text-muted-foreground focus-visible:outline-ring h-9 w-full rounded-md border border-[color:var(--kit-field-edge,var(--input))] bg-[var(--kit-field,var(--card))] px-3 text-sm shadow-(--kit-elevation-1) focus-visible:outline-2 focus-visible:outline-offset-2'
                    "
                    data-command-input
                    @focus="!dialog && (open = true)"
                    @click="!dialog && (open = true)"
                    @blur="!dialog && (open = false)"
                />
            </div>
            <div
                v-show="listShown"
                :class="
                    dialog
                        ? 'flex min-h-0 flex-1 flex-col'
                        : 'border-border bg-popover text-popover-foreground absolute inset-x-0 top-full z-40 mt-1 flex max-h-96 flex-col overflow-hidden rounded-md border shadow-md'
                "
                data-command-popup
            >
                <ListboxContent
                    :id="listId"
                    :aria-label="label"
                    class="min-h-0 flex-1 overflow-y-auto overscroll-contain p-1 empty:hidden"
                    @mousedown.prevent
                >
                    <ListboxGroup
                        v-for="group in groups"
                        :key="group.key"
                        class="py-1"
                        :data-command-group="group.key"
                    >
                        <ListboxGroupLabel
                            class="text-muted-foreground px-2 pt-1 pb-1 text-xs font-medium"
                            >{{ group.label }}</ListboxGroupLabel
                        >
                        <ListboxItem
                            v-for="item in group.items"
                            :key="item.id"
                            :value="commandOptionId(group.key, item.id)"
                            :disabled="item.disabled"
                            class="data-highlighted:bg-accent data-highlighted:text-accent-foreground flex min-h-10 cursor-default items-center gap-3 rounded-md px-2 py-1.5 text-sm select-none data-disabled:opacity-50"
                            :data-command-item="item.id"
                            @select="onSelect"
                        >
                            <slot name="item" :item="item" :group="group">
                                <component
                                    :is="item.icon"
                                    v-if="item.icon"
                                    class="text-muted-foreground size-4 shrink-0"
                                    aria-hidden="true"
                                />
                                <span class="min-w-0 flex-1">
                                    <span class="block truncate">{{
                                        item.label
                                    }}</span>
                                    <span
                                        v-if="item.description"
                                        class="text-muted-foreground block truncate text-xs"
                                        >{{ item.description }}</span
                                    >
                                </span>
                                <span
                                    v-if="item.meta"
                                    class="text-muted-foreground shrink-0 text-xs"
                                    >{{ item.meta }}</span
                                >
                            </slot>
                        </ListboxItem>
                    </ListboxGroup>
                </ListboxContent>
                <div
                    v-if="busy"
                    class="text-muted-foreground flex items-center gap-2 px-3 py-2 text-sm"
                    data-command-loading
                >
                    <span
                        class="border-muted-foreground size-3 animate-spin rounded-full border-2 border-t-transparent"
                        aria-hidden="true"
                    />
                    Searching
                    {{
                        [...pending]
                            .map(
                                (key) =>
                                    allSources.find(
                                        (source) => source.key === key,
                                    )?.label ?? 'more',
                            )
                            .join(', ')
                    }}…
                </div>
                <p
                    v-if="partial && !busy"
                    class="text-muted-foreground px-3 py-2 text-xs"
                    data-command-partial
                >
                    Some sources could not be searched.
                </p>
                <div
                    v-if="!idleMode && !busy && options.length === 0"
                    class="p-2"
                    data-command-empty
                >
                    <slot name="empty" :term="term">
                        <EmptyState
                            compact
                            icon="search"
                            title="Nothing matches"
                            :body="`Nothing matches “${term}”. Try fewer words${prefixed.length ? ' or another prefix' : ''}.`"
                        />
                    </slot>
                </div>
                <div
                    v-if="dialog || prefixed.length || (seeAll && url)"
                    class="border-border text-muted-foreground flex flex-wrap items-center gap-x-3 gap-y-1 border-t px-3 py-2 text-xs"
                    data-command-footer
                >
                    <slot name="footer" :scope="scoped.scope">
                        <span v-if="scoped.scope"
                            >Searching {{ scoped.scope.label }} only</span
                        >
                        <template v-else>
                            <span
                                v-for="source in prefixed"
                                :key="source.key"
                                class="inline-flex items-center gap-1"
                                ><kbd
                                    class="border-border bg-muted text-foreground rounded border px-1.5 font-mono"
                                    >{{ source.prefix }}</kbd
                                >{{ source.label }}</span
                            >
                        </template>
                        <span
                            class="ms-auto hidden items-center gap-1 sm:inline-flex"
                            ><kbd
                                class="border-border bg-muted text-foreground rounded border px-1.5 font-mono"
                                >↵</kbd
                            >open</span
                        >
                        <a
                            v-if="seeAll && url && term"
                            :href="allResults"
                            class="text-foreground font-medium underline-offset-4 hover:underline"
                            tabindex="-1"
                            @mousedown.prevent
                            @click.prevent="submit"
                            >All results</a
                        >
                    </slot>
                </div>
            </div>
        </ListboxRoot>
        <div
            class="sr-only"
            role="status"
            aria-live="polite"
            data-command-status
        >
            {{ announced }}
        </div>
    </div>
</template>
