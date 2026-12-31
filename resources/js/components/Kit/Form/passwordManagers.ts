// Password managers (1Password, LastPass, Bitwarden, the browser's own) offer to fill and save logins, cards and identities wherever a field looks like one.
// Kit fields default to not inviting them: autocomplete="off" (or the caller's own token, such as name, tel or street-address) plus each manager's opt-out
// attribute. Only an explicit credential mode (Input's and PasswordInput's `credential`) opts a field in: the sign-in, register, reset, confirm-password,
// two-factor and passkey pages, and a re-entered current password. docs/password-managers.md.

/** The credential a field holds when it is one: the only way a kit field invites a password manager. */
export const CREDENTIALS = [
    'username',
    'current-password',
    'new-password',
    'one-time-code',
] as const;
export type Credential = (typeof CREDENTIALS)[number];

/** `credential`'s prop validator, as PasswordManagers::attributes() refuses an unknown one: Vue warns in development. */
export const isCredential = (value: unknown): value is Credential =>
    (CREDENTIALS as readonly unknown[]).includes(value);

/** 1Password, LastPass and Bitwarden each read their own opt-out. */
export const PASSWORD_MANAGER_IGNORE = {
    'data-1p-ignore': '',
    'data-lpignore': 'true',
    'data-bwignore': '',
} as const;

// Autocomplete tokens that make a field a login, a one-time code, a passkey or a card (and email, which managers fill as a login's username). A field
// outside credential mode never keeps one: it gets autocomplete="off".
const CREDENTIAL_TOKEN =
    /^(username|current-password|new-password|one-time-code|webauthn|email|cc-[a-z-]+)$/;

const tokens = (value: unknown) =>
    typeof value === 'string'
        ? value.trim().toLowerCase().split(/\s+/).filter(Boolean)
        : [];

/**
 * The autofill attributes a kit field renders. In credential mode: the credential's token (the caller's own when it names it, such as
 * "username webauthn") and a `data-kit-credential` marker the audit reads. Otherwise the caller's autocomplete unless it is missing, "on" or a
 * credential or card token (then "off"), plus the opt-outs.
 */
export function autofillAttrs(
    credential: Credential | undefined,
    autocomplete: unknown,
): Record<string, string> {
    const own = tokens(autocomplete);
    // An unknown credential (the validator warned) opts nothing in: the field renders as one without it.
    if (credential && isCredential(credential))
        return {
            autocomplete: own.includes(credential)
                ? (autocomplete as string)
                : credential,
            'data-kit-credential': credential,
        };
    const keep =
        own.length > 0 &&
        !own.includes('on') &&
        !own.some((token) => CREDENTIAL_TOKEN.test(token));
    if (!keep && own.some((token) => CREDENTIAL_TOKEN.test(token)))
        warnCredential(autocomplete as string);

    return {
        autocomplete: keep ? (autocomplete as string) : 'off',
        ...PASSWORD_MANAGER_IGNORE,
    };
}

/**
 * Sets autocomplete="off" and the opt-outs on the text inputs a primitive draws under `root` that a kit component can't pass attributes to: Reka's date
 * and time fields render a visually hidden input that carries the field's id, and so its label.
 */
export function ignoreFieldsIn(root: ParentNode | null | undefined) {
    root?.querySelectorAll<HTMLInputElement>(
        'input:not([type=hidden]):not([data-1p-ignore])',
    ).forEach((input) => {
        input.setAttribute('autocomplete', 'off');
        for (const [name, value] of Object.entries(PASSWORD_MANAGER_IGNORE))
            input.setAttribute(name, value);
    });
}

let warned = false;
function warnCredential(autocomplete: string) {
    if (warned || !import.meta.env?.DEV) return;
    warned = true;
    console.warn(
        `[kit] autocomplete="${autocomplete}" on a field without \`credential\`: it renders autocomplete="off". A sign-in, register, reset or confirm-password field passes \`credential\` (docs/password-managers.md).`,
    );
}

const IGNORED_TYPES = new Set([
    'hidden',
    'checkbox',
    'radio',
    'submit',
    'button',
    'reset',
    'image',
    'range',
    'color',
    'file',
]);
// A name, id, label or placeholder a manager reads as a login, a code or a card: email, password, PIN, code, key, secret, token and the like.
const CREDENTIAL_WORDS =
    /\b(e ?mail|password|passwd|pwd|passcode|pass ?phrase|pin|otp|code|key|secret|token|login|username|user name|card number|credit card|cvc|cvv)s?\b/;

const words = (value: string | null | undefined) =>
    (value ?? '')
        .replace(/([a-z])([A-Z])/g, '$1 $2')
        .replace(/[^A-Za-z0-9]+/g, ' ')
        .toLowerCase();

function labelText(field: HTMLInputElement | HTMLTextAreaElement): string {
    const labelled = (field.getAttribute('aria-labelledby') ?? '')
        .split(/\s+/)
        .map((id) => (id ? field.ownerDocument.getElementById(id) : null))
        .map((el) => el?.textContent ?? '');

    return [
        ...Array.from(field.labels ?? [], (label) => label.textContent ?? ''),
        ...labelled,
        field.getAttribute('aria-label'),
        field.getAttribute('placeholder'),
    ].join(' ');
}

function describe(field: Element): string {
    const tag = field.tagName.toLowerCase();
    const id = field.getAttribute('id');
    const name = field.getAttribute('name');

    return `<${tag}${id ? ` id="${id}"` : ''}${name ? ` name="${name}"` : ''}>`;
}

/**
 * The fields under `root` that a password manager would treat as a login, a one-time code or a card, each as "<input id=… name=…>: reason"; empty
 * when there are none. Run it on every page that is not a sign-in, register, reset, confirm-password, two-factor or passkey page. A field rendered in
 * `credential` mode (`data-kit-credential`) passes when its credential is in `allow`: a re-entered current password by default.
 *
 *     expect(await page.evaluate(() => auditPasswordManagerFields(document))).toEqual([]);
 */
export function auditPasswordManagerFields(
    root: ParentNode = document,
    { allow = ['current-password'] }: { allow?: Credential[] } = {},
): string[] {
    const found: string[] = [];
    root.querySelectorAll<HTMLInputElement | HTMLTextAreaElement>(
        'input, textarea',
    ).forEach((field) => {
        const type = (field.getAttribute('type') ?? 'text').toLowerCase();
        if (field.tagName === 'INPUT' && IGNORED_TYPES.has(type)) return;
        const credential = field.getAttribute('data-kit-credential');
        if (credential !== null && (allow as string[]).includes(credential))
            return;
        const reasons: string[] = [];
        if (credential !== null)
            reasons.push(
                `credential mode "${credential}" outside a credential page`,
            );
        if (type === 'password') reasons.push('type="password"');
        const autocomplete = tokens(field.getAttribute('autocomplete'));
        const token = autocomplete.find((t) => CREDENTIAL_TOKEN.test(t));
        if (token) reasons.push(`autocomplete="${token}"`);
        const looks =
            type === 'email' ||
            [
                field.getAttribute('name'),
                field.getAttribute('id'),
                labelText(field),
            ].some((value) => CREDENTIAL_WORDS.test(words(value)));
        const ignored = Object.keys(PASSWORD_MANAGER_IGNORE).every((name) =>
            field.hasAttribute(name),
        );
        const autofill =
            autocomplete.length > 0 && !autocomplete.includes('on');
        if (looks && !(ignored && autofill))
            reasons.push(
                'looks like a login, code or key field without autocomplete and data-1p-ignore, data-lpignore and data-bwignore',
            );
        if (reasons.length)
            found.push(`${describe(field)}: ${reasons.join('; ')}`);
    });

    return found;
}
