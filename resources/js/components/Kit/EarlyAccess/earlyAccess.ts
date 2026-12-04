// The early-access form's props as the server sends them (Tey\Kit\Features\EarlyAccess\EarlyAccessForm::props(), docs/early-access.md).

export type EarlyAccessFieldType =
    'text' | 'email' | 'textarea' | 'select' | 'phone';

export type EarlyAccessField = {
    key: string;
    label: string;
    type: EarlyAccessFieldType;
    required: boolean;
    options: { value: string; label: string }[];
    max: number;
    placeholder: string | null;
    autocomplete: string | null;
};

export type EarlyAccessFormView = {
    action: string;
    fields: EarlyAccessField[];
    siteKey: string;
    turnstileAction: string;
    updates: { label: string; description: string | null };
    submit: string;
    thanks: { heading: string; body: string };
    sent: boolean;
};

type Turnstile = {
    render: (
        el: HTMLElement,
        options: Record<string, unknown>,
    ) => string | undefined;
    reset: (id?: string) => void;
    remove?: (id?: string) => void;
};

const SCRIPT =
    'https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit';
let loading: Promise<Turnstile> | null = null;

/** Cloudflare's Turnstile script, loaded once per page (explicit render), or the `window.turnstile` already there. */
export function loadTurnstile(): Promise<Turnstile> {
    const ready = (window as unknown as { turnstile?: Turnstile }).turnstile;
    if (ready) return Promise.resolve(ready);
    loading ??= new Promise((resolve, reject) => {
        const script = document.createElement('script');
        script.src = SCRIPT;
        script.async = true;
        script.onload = () => {
            const loaded = (window as unknown as { turnstile?: Turnstile })
                .turnstile;
            if (loaded) resolve(loaded);
            else reject(new Error('Turnstile did not load.'));
        };
        script.onerror = () => {
            loading = null;
            reject(new Error('Turnstile did not load.'));
        };
        document.head.appendChild(script);
    });
    return loading;
}
