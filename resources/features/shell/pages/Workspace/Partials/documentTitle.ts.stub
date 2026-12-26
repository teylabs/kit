import { onBeforeUnmount, watch } from 'vue';

/*
 * The shell owns the document title on the client. Inertia's <Head> collects every provider's head and writes it on a debounced timer, so a write queued
 * from the page being left could still land after Back or a visit had rendered the next page, leaving the heading, the current item and the address on the
 * new page and the tab on the old one. Here the title is written in the same flush as the page, into the shell's own <title data-kit-title>, which Inertia
 * neither renders nor diffs: no Inertia head update can name an older page. On the server there is no document; the shell renders <Head :title> there
 * instead, and the first client commit removes that server <title> (it is no longer a provider's), leaving this one.
 *
 * Inertia's head update does remove it, though: whenever its head holds a title (always, with an app's `title` callback), each update removes every
 * <title> it doesn't manage and adds its own, about a debounce after the shell wrote this one. So while the shell holds a title, a removal by anyone else
 * puts it back, and any other <title> (Inertia's own, the bare app name an error page shows with a `title` callback) goes: the head holds exactly one.
 * Inertia adds its title again on its next update, which the shell then removes again; once the shell hands the title back, Inertia's stays.
 */
// The title the shell holds, put back when something else removes its element; null once it hands the title back.
let held: string | null = null;
let guard: MutationObserver | null = null;

export function writeDocumentTitle(title: string | null | undefined): void {
    if (typeof document === 'undefined') return;
    held = title || null;
    // No title to own (`documentTitle` false, a layout without one): the shell's element goes, so a page's own <Head> title is the one shown.
    if (!title) {
        document.head.querySelector('title[data-kit-title]')?.remove();
        return;
    }
    if (!guard && typeof MutationObserver !== 'undefined') {
        guard = new MutationObserver(() => {
            if (held && (!document.head.querySelector('title[data-kit-title]') || document.head.querySelector('title:not([data-kit-title])'))) writeDocumentTitle(held);
        });
        guard.observe(document.head, { childList: true });
    }
    let element = document.head.querySelector<HTMLTitleElement>('title[data-kit-title]');
    if (!element) {
        element = document.createElement('title');
        element.setAttribute('data-kit-title', '');
    }
    // One <title>, the shell's: the host's static one (<title inertia>) and any Inertia renders go.
    document.head.querySelectorAll('title:not([data-kit-title])').forEach((other) => other.remove());
    if (!element.isConnected) document.head.appendChild(element);
    if (element.textContent !== title) element.textContent = title;
}

// The shell instance whose title the element shows. A visit that changes the persistent layouts can mount a new Workspace Layout before it unmounts the
// old one (a <Suspense> boundary around them does): the old instance's unmount then finds the element the new one wrote, and leaves it.
let owner: symbol | null = null;

/**
 * Keeps the document title on `source` (the page's `layout.documentTitle`, or undefined to hand it back to the pages' <Head>), from the first render on;
 * when the shell unmounts (a visit to a page outside it), its title goes with it, unless another shell instance has written it since.
 */
export function useDocumentTitle(source: () => string | null | undefined): void {
    const token = Symbol('kit-title');
    let first = true;
    watch(
        source,
        (title) => {
            // The first run, as the instance mounts, claims the title; later runs act only while it is this instance's (or no one's). An old instance
            // that Suspense keeps mounted while the new one resolves sees the new page too, and must not take the title back before its unmount.
            if (first || owner === null || owner === token) {
                first = false;
                owner = title ? token : null;
                writeDocumentTitle(title);
            }
        },
        { flush: 'post', immediate: true },
    );
    onBeforeUnmount(() => {
        if (owner !== token) return;
        owner = null;
        writeDocumentTitle(null);
    });
}
