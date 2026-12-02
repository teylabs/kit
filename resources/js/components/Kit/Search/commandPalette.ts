import type { Component } from 'vue';

/*
 * The command palette's data, plain TypeScript with no Vue: items, groups and the sources that fill them, the word match local sources use, a registry
 * an app's features add sources to, the prefix that scopes a search to one source, and the per-device recents list. A prototype (not for release).
 */
export type CommandItem = {
    id: string;
    label: string;
    url?: string;
    run?: () => void;
    description?: string;
    meta?: string;
    icon?: Component;
    keywords?: string[];
    disabled?: boolean;
};
export type CommandGroup = { key: string; label: string; items: CommandItem[] };
/**
 * One kind of thing the palette searches. `search` may answer at once (a local list, shown without waiting) or with a promise (a server, asked
 * `debounce` ms after the person stops typing); a promise must honour `signal`, which aborts when the term changes. `prefix` (one character, such as
 * `@`) scopes a search to this source; `idle` gives what it shows before anything is typed.
 */
export type CommandSource = {
    key: string;
    label: string;
    order?: number;
    prefix?: string;
    idle?: () => CommandItem[];
    search: (
        term: string,
        signal: AbortSignal,
    ) => CommandItem[] | Promise<CommandItem[]>;
};

/** Whether every word of `term` appears in some field, ignoring case. An empty term matches everything. */
export function matchesWords(
    term: string,
    fields: Array<string | null | undefined>,
): boolean {
    const haystack = fields
        .filter(Boolean)
        .map((field) => field!.toLowerCase());
    return term
        .toLowerCase()
        .split(/\s+/)
        .filter(Boolean)
        .every((word) => haystack.some((field) => field.includes(word)));
}

const registry = new Map<string, CommandSource>();
/** Adds (or replaces, by key) a source every palette without its own `sources` searches. Returns a function that removes it. */
export function registerCommandSource(source: CommandSource): () => void {
    registry.set(source.key, source);
    return () => {
        if (registry.get(source.key) === source) registry.delete(source.key);
    };
}
export function registeredCommandSources(): CommandSource[] {
    return [...registry.values()];
}

/** The source a leading prefix scopes the term to, and the term without it; with no known prefix, every source and the whole term. */
export function scopeTerm(
    raw: string,
    sources: CommandSource[],
): { scope: CommandSource | null; term: string } {
    const scope =
        sources.find(
            (source) => source.prefix && raw.startsWith(source.prefix),
        ) ?? null;
    return {
        scope,
        term: (scope ? raw.slice(scope.prefix!.length) : raw).trim(),
    };
}

/** The DOM id of an item, unique across groups. */
export function commandOptionId(group: string, item: string): string {
    return `command-${group}-${item}`.replace(/[^A-Za-z0-9_-]/g, '-');
}

/** Recents, kept per device in localStorage under `key`: newest first, at most `limit`, without run functions or icons (they do not serialize). */
export function readRecents(key: string): CommandItem[] {
    try {
        const stored = JSON.parse(localStorage.getItem(key) ?? '[]');
        return Array.isArray(stored) ? stored : [];
    } catch {
        return [];
    }
}
export function rememberRecent(
    key: string,
    item: CommandItem,
    limit = 5,
): CommandItem[] {
    const { id, label, url, description, meta } = item;
    const next = [
        { id, label, url, description, meta },
        ...readRecents(key).filter((recent) => recent.id !== id),
    ].slice(0, limit);
    try {
        localStorage.setItem(key, JSON.stringify(next));
    } catch {
        // Storage full or blocked: recents are a convenience.
    }
    return next;
}
