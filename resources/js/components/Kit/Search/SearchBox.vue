<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, ref, useId, watch } from 'vue';
import EmptyState from '@/components/Kit/Feedback/EmptyState.vue';
import SeeAllLink from '@/components/Kit/Action/SeeAllLink.vue';
import { flatten, move, type SearchGroup, type SearchOption } from './search';

/*
 * A search field with a live list of results (an ARIA combobox): typing waits 250ms, then asks `url` for JSON (`{ groups, partial }`, each provider's
 * first few results). Arrow keys move through every result across groups; Enter opens the active one, or with none active goes to the full results
 * page (`url?q=`), as the list's "All results →" link does. Escape clears, then closes. A stale answer (the person typed on, or left) is dropped. It renders the server's results as they are:
 * labels and descriptions are text, never markup. The host focuses it with the exposed `focus()`.
 * Controlled: pass `results` (with `busy`, `failed` and `partial` as the host knows them) and bind `v-model:query`; the box then never fetches, the host
 * searches. Choosing a result emits `select` (it still visits the result's `url` when it has one); Enter with none active emits `submit` with the term,
 * and visits `url?q=` only when `url` is set. `select` is emitted in both modes.
 */
const props = withDefaults(
    defineProps<{
        url?: string;
        label?: string;
        placeholder?: string;
        minLength?: number;
        results?: SearchGroup[] | null;
        busy?: boolean;
        failed?: boolean;
        partial?: boolean;
    }>(),
    {
        url: undefined,
        label: 'Search',
        placeholder: 'Search',
        minLength: 1,
        results: undefined,
        busy: false,
        failed: false,
        partial: false,
    },
);
const emit = defineEmits<{
    navigate: [];
    select: [option: SearchOption];
    submit: [term: string];
}>();
const id = useId();
const input = ref<HTMLInputElement>();
const query = defineModel<string>('query', { default: '' });
const groups = ref<SearchGroup[]>([]);
const partial = ref(false);
const busy = ref(false);
const failed = ref(false);
const open = ref(false);
const active = ref(-1);
// Controlled when the host passes `results`: then the box shows what the host sent and never fetches.
const controlled = computed(() => props.results != null);
const shownGroups = computed(() =>
    controlled.value ? (props.results ?? []) : groups.value,
);
const shownBusy = computed(() => (controlled.value ? props.busy : busy.value));
const shownFailed = computed(() =>
    controlled.value ? props.failed : failed.value,
);
const shownPartial = computed(() =>
    controlled.value ? props.partial : partial.value,
);
const options = computed<SearchOption[]>(() => flatten(shownGroups.value));
const term = computed(() => query.value.trim());
const allResults = computed(() =>
    props.url ? `${props.url}?${new URLSearchParams({ q: term.value })}` : '',
);
let sequence = 0;
let timer: ReturnType<typeof setTimeout> | undefined;
let controller: AbortController | undefined;

function reset(): void {
    sequence++;
    clearTimeout(timer);
    controller?.abort();
    groups.value = [];
    partial.value = false;
    busy.value = false;
    failed.value = false;
    active.value = -1;
}
watch(query, () => {
    reset();
    open.value = term.value.length >= props.minLength;
    if (!open.value || controlled.value || !props.url) return;
    const asked = ++sequence;
    busy.value = true;
    timer = setTimeout(async () => {
        controller = new AbortController();
        try {
            const response = await fetch(
                `${props.url}?${new URLSearchParams({ q: term.value })}`,
                {
                    headers: {
                        Accept: 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                    credentials: 'same-origin',
                    signal: controller.signal,
                },
            );
            if (!response.ok) throw new Error(String(response.status));
            const body = (await response.json()) as {
                groups: SearchGroup[];
                partial: boolean;
            };
            if (asked !== sequence) return;
            groups.value = body.groups;
            partial.value = body.partial;
        } catch (error) {
            if (
                asked === sequence &&
                !(error instanceof DOMException && error.name === 'AbortError')
            )
                failed.value = true;
        } finally {
            if (asked === sequence) busy.value = false;
        }
    }, 250);
});
onBeforeUnmount(reset);

function choose(option: SearchOption): void {
    emit('select', option);
    if (option.url) go(option.url);
    else if (controlled.value) {
        open.value = false;
        active.value = -1;
    }
}
function submit(): void {
    if (!term.value) return;
    emit('submit', term.value);
    if (allResults.value) go(allResults.value);
    else open.value = false;
}
function go(url: string): void {
    reset();
    open.value = false;
    query.value = '';
    emit('navigate');
    router.visit(url);
}
function keydown(event: KeyboardEvent): void {
    if (event.isComposing) return;
    if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
        event.preventDefault();
        open.value = term.value.length >= props.minLength;
        active.value = move(
            active.value,
            options.value.length,
            event.key === 'ArrowDown' ? 1 : -1,
        );
    } else if (event.key === 'Enter') {
        event.preventDefault();
        const chosen = options.value[active.value];
        if (chosen && (chosen.url || controlled.value)) choose(chosen);
        else if (!chosen) submit();
    } else if (event.key === 'Escape') {
        if (query.value) {
            event.preventDefault();
            query.value = '';
        } else open.value = false;
    }
}
const status = computed(() =>
    shownBusy.value || !open.value
        ? ''
        : shownFailed.value
          ? 'Search is unavailable. Try again.'
          : options.value.length === 0
            ? 'No results'
            : `${options.value.length} results${shownPartial.value ? ', some sources could not be searched' : ''}`,
);
defineExpose({ focus: () => input.value?.focus() });
</script>
<template>
    <div class="relative min-w-0" data-search-box>
        <input
            ref="input"
            v-model="query"
            type="search"
            role="combobox"
            autocomplete="off"
            data-1p-ignore
            data-lpignore="true"
            data-bwignore
            :aria-label="label"
            :placeholder="placeholder"
            :aria-expanded="open"
            :aria-controls="`${id}-list`"
            :aria-activedescendant="options[active]?.optionId"
            aria-autocomplete="list"
            maxlength="100"
            class="text-foreground placeholder:text-muted-foreground focus-visible:outline-ring h-9 w-full rounded-md border border-[color:var(--kit-field-edge,var(--input))] bg-[var(--kit-field,var(--card))] px-3 text-sm shadow-(--kit-elevation-1) focus-visible:outline-2 focus-visible:outline-offset-2"
            data-search-input
            @keydown="keydown"
            @blur="open = false"
            @focus="open = term.length >= minLength"
        />
        <!-- The popup: the listbox, which scrolls and owns only the results, then the see-all under it, outside the listbox and its scroll. -->
        <div
            v-show="open"
            class="border-border bg-popover text-popover-foreground absolute inset-x-0 top-full z-50 mt-1 flex max-h-[60svh] min-w-72 flex-col rounded-md border text-sm shadow-(--kit-elevation-3)"
            data-search-popup
            @mousedown.prevent
        >
            <div
                :id="`${id}-list`"
                role="listbox"
                :aria-label="label"
                class="min-h-0 flex-1 overflow-y-auto p-1"
                data-search-results
            >
                <p v-if="shownBusy" class="text-muted-foreground px-2 py-1.5">
                    Searching…
                </p>
                <p
                    v-else-if="shownFailed"
                    class="text-destructive-text px-2 py-1.5"
                >
                    Search is unavailable. Try again.
                </p>
                <template v-else-if="options.length">
                    <div
                        v-for="group in shownGroups"
                        :key="group.key"
                        role="group"
                        :aria-label="group.label"
                        :data-search-group="group.key"
                    >
                        <p
                            aria-hidden="true"
                            class="text-muted-foreground px-2 pt-2 pb-1 text-xs font-medium"
                        >
                            {{ group.label }}
                        </p>
                        <div
                            v-for="option in options.filter(
                                (candidate) => candidate.group === group.key,
                            )"
                            :id="option.optionId"
                            :key="option.optionId"
                            role="option"
                            :aria-selected="
                                options[active]?.optionId === option.optionId
                            "
                            :aria-disabled="
                                option.url || controlled ? undefined : 'true'
                            "
                            :class="[
                                'grid gap-0.5 rounded-sm px-2 py-1.5',
                                options[active]?.optionId === option.optionId &&
                                    'bg-accent text-accent-foreground',
                                option.url || controlled
                                    ? 'cursor-pointer'
                                    : 'cursor-default',
                            ]"
                            data-search-option
                            @click="
                                (option.url || controlled) && choose(option)
                            "
                        >
                            <span class="font-medium">{{ option.label }}</span>
                            <span
                                v-if="option.description || option.meta"
                                class="text-muted-foreground text-xs"
                                >{{
                                    [option.description, option.meta]
                                        .filter(Boolean)
                                        .join(' · ')
                                }}</span
                            >
                        </div>
                    </div>
                    <p
                        v-if="shownPartial"
                        class="text-muted-foreground px-2 py-1.5 text-xs"
                    >
                        Some sources could not be searched.
                    </p>
                </template>
            </div>
            <!-- Nothing found: outside the listbox too (it owns only options), so the empty state is a labelled region, not text among options. -->
            <EmptyState
                v-if="!shownBusy && !shownFailed && !options.length"
                compact
                icon="search"
                title="No results"
                body="Try other words."
                data-search-empty
            />
            <!-- The kit's see-all link (docs/see-all.md), "All results →": outside the listbox (which owns only options), and outside its scroll, so it stays in
                 view at the bottom while the results scroll. The click is taken on the way down so `go` closes the list and clears the field before it visits,
                 and the link's own visit never starts. -->
            <div
                v-if="term && allResults"
                class="border-border flex shrink-0 justify-end border-t p-1"
                data-search-all
                @click.capture.prevent="go(allResults)"
            >
                <SeeAllLink
                    :see-all="{ label: 'All results', url: allResults }"
                />
            </div>
        </div>
        <span class="sr-only" role="status" aria-live="polite">{{
            status
        }}</span>
    </div>
</template>
