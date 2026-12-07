/*
 * The settings pages recently opened on this device, newest first, for the settings home's "Recently opened" (docs/settings-section.md › Settings home).
 * SettingsFrame records each page whose sidebar marks one item current; the home shows only those it lists itself, so a page the viewer may no longer
 * open, or another workspace's, never shows. Guarded: without localStorage (private mode, a full quota) nothing is kept and nothing breaks.
 */
const KEY = 'kit.settings.recent';
const KEEP = 12;

const storage = (): Storage | null => {
    try {
        return globalThis.localStorage ?? null;
    } catch {
        return null;
    }
};

export function recentSettings(): string[] {
    try {
        const stored: unknown = JSON.parse(storage()?.getItem(KEY) ?? '[]');
        return Array.isArray(stored)
            ? stored.filter((url): url is string => typeof url === 'string')
            : [];
    } catch {
        return [];
    }
}

export function rememberSetting(url: string): void {
    try {
        storage()?.setItem(
            KEY,
            JSON.stringify(
                [url, ...recentSettings().filter((seen) => seen !== url)].slice(
                    0,
                    KEEP,
                ),
            ),
        );
    } catch {
        // A full or refused store keeps nothing.
    }
}
