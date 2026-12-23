import type { ActionDescriptor } from '@/components/Kit/Action/actionPlacement';
import type { AiModelPicker } from '@/components/Kit/Form/ModelSelect.vue';

// The props of AiKeysSection (docs/ai-keys.md), as Tey\Kit\Support\AiKeysSection::props() builds them on the server. A key never reaches the browser:
// a row carries only its last four characters (`key_hint`), shown masked as "•••• 1234".
export type AiKeyStatus = 'working' | 'failed' | 'untested' | 'off';

export type AiKeyRow = {
    id: string;
    label: string;
    provider: string;
    provider_label: string;
    /** The model a call uses (AiModels::resolve()), and its name for the row (AiModels::name()). */
    model: string;
    model_name: string;
    key_hint: string;
    enabled: boolean;
    status: AiKeyStatus;
    last_error: string | null;
    checked_at: string | null;
    lock_version: number | null;
    /** The key's calls in the last 30 days, or null where the app keeps no ledger. */
    usage: { calls: number; failed: number } | null;
    /** PUT: `enabled`, or `model`, `label` and `api_key` (empty keeps the saved key), with `lock_version`. Null for a viewer who may only read. */
    save: ActionDescriptor | null;
    remove: ActionDescriptor | null;
    check: ActionDescriptor | null;
};

export type AiKeysSectionProps = {
    keys: AiKeyRow[];
    /** AiModels::picker() for the providers the app offers, in its order. */
    models: AiModelPicker;
    /** POST `provider`, `model`, `label` and `api_key`. Null for a viewer who may only read. */
    add: ActionDescriptor | null;
    /** PUT `ids`, the whole order; the first enabled key answers and the rest are failover. Null without an order. */
    reorder: ActionDescriptor | null;
    /** The usage log's URL, linked in the card's footer. */
    usage: string | null;
};

export const AI_KEY_STATUSES = {
    working: { label: 'Working', tone: 'success' },
    failed: { label: 'Failed', tone: 'danger' },
    untested: { label: 'Not tested', tone: 'neutral' },
    off: { label: 'Off', tone: 'neutral' },
} as const;

/** "•••• 1234": the masked key, from its last four characters. */
export const maskedKey = (hint: string): string => `•••• ${hint}`;

/** The order after moving one key up or down, as the ids `reorder` takes. */
export function movedOrder(
    ids: string[],
    id: string,
    offset: -1 | 1,
): string[] {
    const from = ids.indexOf(id);
    const to = from + offset;
    if (from < 0 || to < 0 || to >= ids.length) return ids;
    const order = [...ids];
    [order[from], order[to]] = [order[to], order[from]];
    return order;
}
