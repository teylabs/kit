import { usePage } from '@inertiajs/vue3';

/*
 * The page's own person and workspace (session-ui's `pageSession` share), as the headers a write sends so the server can refuse a page drawn for someone or
 * somewhere else than the session now has (StalePage). Its own module, so a fetch that is not Inertia's (directUpload's) can send them too.
 */

/** session-ui's `pageSession` share: who and where the page was drawn for (null for a guest, or a personal page), and the session check's path (null without its routes). */
export type PageSession = {
    user: string | number | null;
    workspace: number | null;
    path: string | null;
};

/** An id as the header carries it: a number or a non-empty string, else null. */
export const pageId = (id: unknown): string | null =>
    typeof id === 'number' || (typeof id === 'string' && id !== '')
        ? String(id)
        : null;

/**
 * `X-Page-User` and `X-Page-Workspace` from the page now shown, each left out when the page has none (a guest, a personal page). The server
 * refuses a write whose page was drawn for someone or somewhere else than the session now has with a 409 (`session_changed`, `workspace_changed`).
 * formFrame.ts's sendPageIdentity() adds them to Inertia's own requests; an app's own fetch adds them itself.
 */
export function kitPageHeaders(): Record<string, string> {
    let session: Partial<PageSession> | undefined;
    try {
        session = (
            usePage().props as
                { pageSession?: Partial<PageSession> } | undefined
        )?.pageSession;
    } catch {
        // No Inertia page yet: nothing to send.
    }
    const headers: Record<string, string> = {};
    const user = pageId(session?.user);
    const workspace = pageId(session?.workspace);
    if (user !== null) headers['X-Page-User'] = user;
    if (workspace !== null) headers['X-Page-Workspace'] = workspace;
    return headers;
}
