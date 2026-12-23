import { defineComponent, h, reactive } from 'vue';

// One reactive page, as Inertia v3's usePage() gives: `props` (shared props such as Fortify's `status`) and `flash` (Inertia::flash()).
const page = reactive({ props: {}, flash: {}, url: '/' });
const listeners = {};
const fire = (name, detail) => (listeners[name] ?? []).slice().forEach((callback) => callback(new CustomEvent(`inertia:${name}`, { detail })));

// <Head> sets the document head in Inertia; here it renders nothing.
export const Head = defineComponent({ setup: () => () => null });
// data-stub-link marks an Inertia Link (a click is a visit), so a test can tell it from a plain <a>.
export const Link = defineComponent({ props: ['href'], setup: (p, { slots }) => () => h('a', { href: p.href, 'data-stub-link': '' }, slots.default?.()) });
export const Form = defineComponent({ props: { setDefaultsOnSuccess: { type: Boolean, default: false } }, setup: (_, { slots }) => () => h('form', slots.default?.({})) });
// ScrollList's (kit-ui.ts exports it for dashboard.html, which builds on the real Inertia): a pass-through here.
export const InfiniteScroll = defineComponent({ setup: (_, { slots }) => () => h('div', slots.default?.({})) });
export const router = {
    // A DELETE (a dismissal) is logged to window.kitVisits like a visit.
    delete(url, options = {}) { (window.kitVisits ??= []).push({ url, method: 'delete', data: options.data ?? null }); },
    // A GET is logged to window.kitGets (FilterPopover's visits) and starts like a visit (the `start` listeners run), without answering.
    get(url, data = {}, options = {}) { (window.kitGets ??= []).push({ url, data, options }); fire('start', { visit: { url, method: 'get', ...options } }); },
    post() {}, reload() {},
    // An Inertia GET visit about to start, as a Link click would begin one: runs the `before` listeners and says whether one cancelled it (a leave guard).
    // window.kitBefore(url) calls it from a test; window.kitBeforeListeners() counts the listeners (one leave guard, never two).
    attempt(url) {
        const event = new CustomEvent('inertia:before', { detail: { visit: { method: 'get', url: new URL(url, window.location.href) } } });
        return (listeners.before ?? []).slice().map((callback) => callback(event)).some((result) => result === false);
    },
    on: (name, callback) => {
        (listeners[name] ??= []).push(callback);
        return () => (listeners[name] = listeners[name].filter((c) => c !== callback));
    },
    // A visit in Inertia v3's order (core Request.send, Response.process): `start` then onStart; the response swaps the page (props, then flash); `flash` when the
    // flash is not empty; `success`, then onSuccess; finally `finish`, then onFinish. `respond` resolves with the new page's { props, flash }.
    async visit(_url, { onStart, onSuccess, onFinish, method, data } = {}, respond) {
        (window.kitVisits ??= []).push({ url: _url, method, data: data ?? null });
        fire('start', { visit: {} });
        onStart?.();
        // Without a `respond`, a test can hold the visit in flight with window.kitHold (a promise) and release it later.
        const next = (await (respond ?? window.kitHold)) ?? {};
        page.props = next.props ?? {};
        page.flash = next.flash ?? {};
        if (Object.keys(page.flash).length > 0) fire('flash', { flash: page.flash });
        fire('success', { page });
        onSuccess?.(page);
        fire('finish', { visit: {} });
        onFinish?.();
    },
};
export const usePage = () => page;
export const useFormContext = () => null;
// `post` hands the visit to window.kitFormPost(url, options) when a test sets one (FormLinkApp: a modal torn down before onSuccess), and otherwise does nothing.
export const useForm = (data = {}) => reactive({ ...data, errors: {}, processing: false, submit() {}, post(url, options) { window.kitFormPost?.(url, options); }, reset() {} });
// Inertia's HTTP client: offline, unless a page installs `window.kitHttpClient` (?workbench-reorder does, with v3's XHR client's shape: `data` is the raw text).
export const http = { getClient: () => window.kitHttpClient ?? { request: () => Promise.reject(new Error('offline')) }, onRequest: () => () => {} };

window.kitBefore = (url) => router.attempt(url);
window.kitBeforeListeners = () => (listeners.before ?? []).length;
