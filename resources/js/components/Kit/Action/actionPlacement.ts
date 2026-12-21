// Where a list of server action descriptors goes: inline or in a menu. Nothing here checks a permission: a forbidden action is absent from the list.
// `intent` is `dialog`, `panel` (opened by the host, like a dialog: always a button that emits, never a link), `document` or `edit` (an action that changes the record; ActionBar hides it inside a locked LockedForm). `checked` (true or false) makes a menu
// row a checkbox item (role="menuitemcheckbox" with aria-checked); choosing it emits the action as any other, and the host flips `checked`. Null or absent: a plain row.
// `ariaLabel` is the accessible name when the visible label, a verb, needs its record ("Remove Billing").
// `download` makes a GET a file download: a plain <a href download> with the Download icon, never an Inertia visit or a new tab.
export type ActionDescriptor = {
    label: string;
    url: string;
    method: string;
    key?: string | null;
    disabled?: boolean;
    reason?: string | null;
    ariaLabel?: string | null;
    description?: string | null;
    destructive?: boolean;
    confirm?: {
        title?: string | null;
        description: string;
        label: string;
        typed?: string | null;
        /** A text the confirmation asks for (a reason): a labelled textarea, posted as `name` (default `reason`); `required` keeps Confirm disabled until it has text. */
        prompt?: {
            label: string;
            name?: string | null;
            required?: boolean | null;
            placeholder?: string | null;
        } | null;
    } | null;
    /** Fields posted with the visit (a stage, a lock version), under any confirmation, prompt or form data. */
    payload?: Record<string, unknown> | null;
    /** A form the host draws for this action (ActionDialogs' `form-<name>` slot, such as a date to record), its fields posted with the visit. */
    form?: string | null;
    intent?: string | null;
    group?: string | null;
    menu?: boolean;
    icon?: string | null;
    /** In a menu, the labelled section this action sits in (MenuGroup): consecutive actions with the same `section` share one, separated from the next. Not `group`, which joins a button group. */
    section?: string | null;
    newTab?: boolean | null;
    download?: boolean | null;
    priority?: 'primary' | 'secondary' | 'overflow' | null;
    checked?: boolean | null;
};
export type PlaceableAction = {
    method: string;
    key?: string | null;
    intent?: string | null;
    destructive?: boolean;
};

/** The intents the host opens itself (a dialog, a panel): a GET with one is an operation, rendered as a button, never a link. */
const HOST_OPENED = ['dialog', 'panel'];

/** Ordinary GET navigation; a dialog- or panel-intent GET or an intercepted key is an operation. */
export function isNavigation(
    action: PlaceableAction,
    intercept: string[] = [],
): boolean {
    return (
        action.method.toLowerCase() === 'get' &&
        !HOST_OPENED.includes(action.intent ?? '') &&
        !intercept.includes(action.key ?? '')
    );
}

/**
 * Whether an action renders as a link (an Inertia Link, or an <a> for a new tab) rather than a button: a GET that is not a dialog or panel, asks no confirmation, is not
 * disabled and is not intercepted. A link can be opened in a new tab, copied and is announced as a link; everything else stays a button.
 */
export function rendersAsLink(
    action: {
        method: string;
        intent?: string | null;
        key?: string | null;
        confirm?: unknown;
        disabled?: boolean;
    },
    intercept: string[] = [],
): boolean {
    return (
        action.method.toLowerCase() === 'get' &&
        !HOST_OPENED.includes(action.intent ?? '') &&
        !action.confirm &&
        !action.disabled &&
        !intercept.includes(action.key ?? '')
    );
}

/**
 * Without declared groups: navigation stays inline whatever the limit; one or two operations stay inline, three or more show the first (an explicit limit, clamped
 * at zero, counts operations only); a destructive operation goes in the menu when a non-destructive action exists, and stays inline when only destructive ones do.
 */
export function placeActions<T extends PlaceableAction>(
    actions: T[],
    inlineLimit?: number,
    intercept: string[] = [],
): { inline: T[]; menu: T[] } {
    const operations = actions.filter(
        (action) => !isNavigation(action, intercept) && !action.destructive,
    );
    const destructive = actions.filter(
        (action) => action.destructive && !isNavigation(action, intercept),
    );
    const limit = Math.max(
        0,
        inlineLimit ?? (operations.length >= 3 ? 1 : operations.length),
    );
    const visible = new Set(operations.slice(0, limit));
    if (!actions.some((action) => !action.destructive))
        destructive.forEach((action) => visible.add(action));
    return {
        inline: actions.filter(
            (action) => isNavigation(action, intercept) || visible.has(action),
        ),
        menu: actions.filter(
            (action) =>
                !isNavigation(action, intercept) && !visible.has(action),
        ),
    };
}

export type GroupedAction = PlaceableAction & {
    group?: string | null;
    menu?: boolean;
};
export type ActionLayout<T> =
    | { kind: 'group'; key: string; inline: T[]; menu: T[] }
    | { kind: 'single'; key: string; action: T };

/**
 * Declared layout: actions sharing a `group` join one group (adjacent or not), its `menu` actions in that group's menu; ungrouped actions stand alone. Groups
 * carrying a menu move after every other part, keeping their relative order and their own menus. Null when no action declares a group (`menu` alone does not count).
 */
export function layoutActions<T extends GroupedAction>(
    actions: T[],
): ActionLayout<T>[] | null {
    if (!actions.some((action) => action.group)) return null;
    const layout: ActionLayout<T>[] = [];
    const groups = new Map<
        string,
        { kind: 'group'; key: string; inline: T[]; menu: T[] }
    >();
    actions.forEach((action, index) => {
        if (!action.group) {
            layout.push({ kind: 'single', key: `single-${index}`, action });
            return;
        }
        let group = groups.get(action.group);
        if (!group) {
            group = { kind: 'group', key: action.group, inline: [], menu: [] };
            groups.set(action.group, group);
            layout.push(group);
        }
        (action.menu ? group.menu : group.inline).push(action);
    });
    const withMenu = (part: ActionLayout<T>) =>
        part.kind === 'group' && part.menu.length > 0;
    return [
        ...layout.filter((part) => !withMenu(part)),
        ...layout.filter(withMenu),
    ];
}

/** A menu row's role: `menuitemcheckbox` when the action's `checked` is a boolean (either way), else `menuitem`. */
export function menuItemRole(action: {
    checked?: boolean | null;
}): 'menuitemcheckbox' | 'menuitem' {
    return typeof action.checked === 'boolean'
        ? 'menuitemcheckbox'
        : 'menuitem';
}

/**
 * The icon name an action shows: its own, else `plus` for a label starting Add, New or Create, else, in a menu, the common verb's, by key, then by the label's
 * first word (the table below; docs/single-actions.md › Menu rows). A label matches on its first word only, so "Reconnect with Square" is Reconnect, "Disconnect"
 * is never Connect and "Connection settings" is nothing. An explicit `icon` always wins; a `download` action shows the download icon inline as well as in a menu.
 */
const menuVerbs: [string[], RegExp | null, string][] = [
    [['edit'], /^Edit\b/i, 'pencil'],
    [['reopen', 're-open'], /^Re-?open\b/i, 'lock-open'],
    [['cancel', 'decline'], /^(Cancel|Decline)\b/i, 'x'],
    [['merge'], /^Merge\b/i, 'merge'],
    [['delete', 'remove'], /^(Delete|Remove)\b/i, 'trash'],
    [['download'], /^Download\b/i, 'download'],
    [['payment'], null, 'credit-card'],
    [['revoke', 'void'], /^(Revoke|Void)\b/i, 'ban'],
    [['disconnect'], /^Disconnect\b/i, 'unplug'],
    [['connect'], /^Connect\b/i, 'plug'],
    [['reconnect'], /^Reconnect\b/i, 'refresh-cw'],
    [['replace'], /^Replace\b/i, 'replace'],
    [['unlink'], /^Unlink\b/i, 'unlink'],
    [['link'], /^Link\b/i, 'link'],
    [['approve', 'make-active'], /^(Approve|Make active)\b/i, 'check'],
    [['resume'], /^Resume\b/i, 'play'],
    [['pause'], /^Pause\b/i, 'pause'],
    [['archive'], /^Archive\b/i, 'archive'],
    [['restore'], /^Restore\b/i, 'archive-restore'],
    [['send', 'publish'], /^(Send|Publish)\b/i, 'send'],
    [['pair'], /^Pair\b/i, 'link-2'],
    // "Check in" and "Check out" are arrivals and departures, not a check.
    [['check'], /^Check\b(?![ -](in|out)\b)/i, 'circle-check'],
    [['test'], /^Test\b/i, 'flask-conical'],
    // Suspend is a hold Reinstate lifts (roles kept), so the pair is pause and play, as Pause and Resume; never Remove's trash or Revoke's ban.
    [['suspend'], /^Suspend\b/i, 'pause'],
    [['reinstate'], /^Reinstate\b/i, 'play'],
    // Concierge's raw label is Transfer ownership; the kit's People calls it Make owner. Make active is a different verb (check), matched above.
    [
        ['make-owner', 'transfer-ownership'],
        /^(Make owner|Transfer ownership)\b/i,
        'crown',
    ],
];
const menuKeyIcons = new Map<string, string>(
    menuVerbs.flatMap(([keys, , icon]) => keys.map((key) => [key, icon])),
);
export function actionIconName(
    action: {
        label: string;
        icon?: string | null;
        key?: string | null;
        download?: boolean | null;
    },
    menu = false,
): string | null {
    if (action.icon) return action.icon;
    if (action.download) return 'download';
    if (/^(Add|New|Create)\b/.test(action.label)) return 'plus';
    if (!menu) return null;
    const key = (action.key ?? '').toLowerCase();
    return (
        menuKeyIcons.get(key) ??
        menuVerbs.find(([, pattern]) => pattern?.test(action.label))?.[2] ??
        null
    );
}

/** Whether the label shows the new-tab arrow: an explicit `newTab`, else document intent; never a download. It describes the link; it does not change navigation. */
export function opensNewTab(action: {
    newTab?: boolean | null;
    intent?: string | null;
    download?: boolean | null;
}): boolean {
    if (action.download) return false;
    return action.newTab ?? action.intent === 'document';
}

/** Whether the action is a file download drawn as a plain <a href download>: `download` on a GET that renders as a link (no confirmation, not disabled). */
export function downloads(
    action: Parameters<typeof rendersAsLink>[0] & { download?: boolean | null },
    intercept: string[] = [],
): boolean {
    return Boolean(action.download) && rendersAsLink(action, intercept);
}
