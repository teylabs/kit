import { http, router, usePage } from '@inertiajs/vue3';
import {
    computed,
    inject,
    nextTick,
    onBeforeUnmount,
    onMounted,
    provide,
    ref,
    watch,
    type InjectionKey,
    type MaybeRefOrGetter,
} from 'vue';
import { kitPageHeaders, pageId } from './pageIdentity';
import { usePendingWork } from './pendingWork';
import {
    networkFailureMessage,
    readCanSubmit,
    SAVE_FAILURE_MESSAGES,
    SUBMIT_GENERIC_MESSAGE,
    submitBlock,
    submitBlockMessages,
    type SubmitBlock,
} from './submitForm';

/*
 * What a form frame shares (FormActions, and a Workbench given `:form`): the form's status (busy, errors, unsaved changes, saved), the errors summary's
 * jump to the first invalid field, and the leave-page guard. One guard per page region: a frame inside another that already guards (a FormActions inside a
 * Workbench with `:form`) registers none of its own.
 */

const warned = new Set<string>();
/** Logs a console warning once per page load (a production build's FormActions with no form). */
export function warnOnce(message: string): void {
    if (warned.has(message)) return;
    warned.add(message);
    console.warn(message);
}

/** A refusal code that names a conflict: `stale_write`, `stale_*` or `*conflict*` (the server answers a visit's 409 as errors[<code>]). The same rule as workbench.ts's isConflict, which stays standalone. */
export function isConflictCode(code: unknown): boolean {
    return (
        typeof code === 'string' &&
        (code === 'stale_write' ||
            code.startsWith('stale_') ||
            code.includes('conflict'))
    );
}

/** The conflict a form holds: a useSubmitForm's `conflict`, else the first error keyed by a conflict code (a useForm visit refused with 409). */
export function formConflict(
    form: FormLike | null | undefined,
): { code: string; message: string } | null {
    if (form?.conflict)
        return { code: 'stale_write', message: form.errors?._form ?? '' };
    for (const [code, message] of Object.entries(form?.errors ?? {}))
        if (message && isConflictCode(code)) return { code, message };
    return null;
}

// Methods, not function-typed properties: method parameters are bivariant, so a typed useForm<T>(), whose reset and clearErrors take only T's keys, is accepted.
export interface FormLike {
    processing: boolean;
    isDirty: boolean;
    hasErrors: boolean;
    recentlySuccessful: boolean;
    progress?: { percentage?: number } | null;
    errors?: Record<string, string | undefined>;
    warnOnLeave?: boolean;
    conflict?: boolean;
    canSubmit?: boolean;
    reset(...fields: string[]): void;
    clearErrors?(...fields: string[]): void;
    resetAndClearErrors?(): void;
}
export type FormFrameState =
    'busy' | 'failed' | 'errors' | 'dirty' | 'saved' | 'idle' | 'readonly';
export type FormFrameLabels = {
    failedLabel?: string;
    busyLabel: string;
    savedLabel: string;
    dirtyLabel: string;
    errorsLabel: string;
    upToDateLabel: string;
};

/** Status, one at a time: read-only (a locked submit with a reason), busy, not saved (a save that failed: useSaveFailure), errors, unsaved changes, saved, else idle. */
export function useFormFrameStatus(
    source: () => FormLike | undefined,
    options: {
        labels: () => FormFrameLabels;
        locked?: () => boolean;
        reason?: () => string | null | undefined;
        failed?: () => boolean;
        /** Saved and still clean (FormActions' hold after a save): "Saved" stays until the form changes, past `recentlySuccessful`'s few seconds. */
        saved?: () => boolean;
    },
) {
    const processing = computed(() => Boolean(source()?.processing));
    const progress = computed(() => source()?.progress?.percentage ?? null);
    const state = computed<FormFrameState>(() => {
        if (options.locked?.() && options.reason?.()) return 'readonly';
        if (processing.value) return 'busy';
        if (options.failed?.()) return 'failed';
        if (source()?.hasErrors) return 'errors';
        if (source()?.isDirty) return 'dirty';
        if (source()?.recentlySuccessful || options.saved?.()) return 'saved';
        return 'idle';
    });
    // Unsaved changes, whatever the status shows: errors don't make an edit any less unsaved, so leaving warns on this, not on the status.
    // A form showing errors holds input its failed submit didn't save, even where <Form> re-reads its defaults after the error response.
    const dirty = computed(() =>
        Boolean(source()?.isDirty || source()?.hasErrors),
    );
    const statusText = computed(() => {
        const labels = options.labels();
        if (state.value === 'busy')
            return progress.value !== null
                ? `Uploading… ${Math.round(progress.value)}%`
                : labels.busyLabel;
        return {
            failed: labels.failedLabel ?? 'Not saved',
            errors: formConflict(source())?.message || labels.errorsLabel,
            dirty: labels.dirtyLabel,
            saved: labels.savedLabel,
            idle: labels.upToDateLabel,
            readonly: options.reason?.() ?? '',
        }[state.value];
    });
    const statusClass = computed(
        () =>
            ({
                failed: 'text-destructive-text',
                errors: 'text-destructive-text',
                dirty: 'text-muted-foreground',
                saved: 'text-success-text',
                busy: 'text-muted-foreground',
                idle: '',
                readonly: 'text-muted-foreground',
            })[state.value],
    );
    return { processing, progress, state, dirty, statusText, statusClass };
}

/**
 * Whether Save can succeed now (submitForm.ts's submitBlock): not while pending work is in flight, a stale-write conflict is open (`conflict`, by default the
 * form's own), or the host's `canSubmit` (the frame's prop, or a useSubmitForm's option) is false. `blocked` is the reason, `reason` its text from the kit's `ui`
 * lang file; `describedBy` is the id the frame gives the reason's element, for the Save button's aria-describedby.
 */
export function useSubmitGate(
    source: () => FormLike | undefined,
    canSubmit: () => MaybeRefOrGetter<boolean> | null | undefined,
    id: string,
    conflict: () => boolean = () => formConflict(source()) !== null,
) {
    const work = usePendingWork();
    let shared: unknown;
    try {
        shared = (usePage().props as { kitUi?: { form?: unknown } }).kitUi
            ?.form;
    } catch {
        shared = undefined;
    }
    const blocked = computed<SubmitBlock | null>(() =>
        submitBlock({
            pending: work.pending.value,
            conflict: conflict(),
            canSubmit:
                source()?.canSubmit !== false && readCanSubmit(canSubmit()),
        }),
    );
    const reason = computed(() =>
        blocked.value ? submitBlockMessages(shared)[blocked.value] : null,
    );
    return {
        blocked,
        reason,
        describedBy: computed(() => (blocked.value ? id : undefined)),
    };
}

/** The field a summary jumps to: the control named by the first error's key, else the first control marked invalid. `_form` names no field. */
export function firstInvalidField(
    scopes: (ParentNode | null | undefined)[],
    errors: Record<string, unknown> | null | undefined,
): HTMLElement | null {
    const keys = Object.keys(errors ?? {}).filter(
        (key) => key !== '_form' && errors?.[key],
    );
    for (const key of keys) {
        for (const scope of scopes) {
            const named = scope?.querySelector<HTMLElement>(
                `[name="${CSS.escape(key)}"], [data-field="${CSS.escape(key)}"] [aria-invalid="true"], #${CSS.escape(key)}`,
            );
            if (named) return named;
        }
    }
    for (const scope of scopes) {
        const invalid = scope?.querySelector<HTMLElement>(
            '[aria-invalid="true"]',
        );
        if (invalid) return invalid;
    }
    return null;
}

/**
 * Focuses the first invalid field, after `reveal` has shown the pane it sits in (a collapsed inspector, a phone tab, a closed drawer). `reveal` gets the field
 * when it is in the DOM (or null when it is not rendered yet) and may return a promise; the field is looked up again after it. Returns the focused field.
 */
export async function focusFirstInvalid(
    scopes: () => (ParentNode | null | undefined)[],
    errors: Record<string, unknown> | null | undefined,
    reveal?: (field: HTMLElement | null) => unknown,
): Promise<HTMLElement | null> {
    const before = firstInvalidField(scopes(), errors);
    if (reveal) {
        await reveal(before);
        await nextTick();
        await new Promise((resolve) =>
            requestAnimationFrame(() => resolve(null)),
        );
    }
    const field = firstInvalidField(scopes(), errors) ?? before;
    field?.focus({ preventScroll: false });
    field?.scrollIntoView?.({
        block: 'center',
        behavior: 'instant' as ScrollBehavior,
    });
    return field;
}

// Whether an enclosing frame is guarding right now (a getter: a Workbench without `:form` guards nothing, so a FormActions inside it keeps its own).
const GUARDED: InjectionKey<() => boolean> = Symbol('kit.form-leave-guard');

// Each mounted frame with warn-on-leave on, while unsaved, nested or not: what a reload would lose (Feedback/newVersion.ts reloads only when none is).
const frames = new Set<() => boolean>();
export function pageUnsaved(): boolean {
    return [...frames].some((unsaved) => unsaved());
}

/**
 * A save that got no answer the form can show as errors. `expired`: a 419 (the session or its CSRF token, or a save after the session ended), or a 409
 * `session_changed` (someone else signed in in another tab); `switched`: a 409 `workspace_changed` (another workspace opened in another tab), or a guest
 * page's 419 after someone signed in, fixed only by reloading, never retried; `unavailable`: any other Inertia error page (a 403, a 404), its message the page's own; `server`: a response that isn't
 * Inertia's (a 500's HTML); `offline`: no response at all (its message says whether the browser is offline). `signIn`: the session check said the page's
 * person is signed out, so the line links to sign in; never on a guest page or an unknown answer. `permanent`: a 403, a refusal the same save would get
 * again (a host's own wording, Registry::shownDenials()), so the line offers no Try again.
 */
export type SaveFailureKind =
    'expired' | 'switched' | 'unavailable' | 'server' | 'offline';
export type SaveFailure = {
    kind: SaveFailureKind;
    message: string;
    signIn?: boolean;
    permanent?: boolean;
};
// A frame's claim on the next visit it sends: set when its form's submit goes through (FormActions), taken by the first visit other than a GET that starts
// in that submit's task, dropped at the end of the task (and when the frame stops saving) with no visit taken.
type FailingFrame = {
    claimed: boolean;
    fail: (failure: SaveFailure) => void;
    succeed: () => void;
};
// Each mounted FormActions, in mount order: a visit is taken by the last one with a claim.
const failing = new Set<FailingFrame>();
type FailedResponse = {
    status: number;
    data: unknown;
    headers: Record<string, string | undefined>;
};
type VisitCallbacks = {
    method?: string;
    prefetch?: boolean;
    onHttpException?: (response: FailedResponse) => unknown;
    onNetworkError?: (error: unknown) => unknown;
    onSuccess?: (...args: unknown[]) => unknown;
};

/** What a failed visit's response means for a kit form, or null to leave it to Inertia (a 500 in a dev build keeps its stack trace in Inertia's modal). */
export function saveFailureOf(
    response: FailedResponse,
    dev = Boolean(import.meta.env?.DEV),
): SaveFailure | null {
    const page = response.data as {
        props?: { message?: unknown; code?: unknown };
    } | null;
    const code =
        response.headers?.['x-inertia'] && page && typeof page === 'object'
            ? page.props?.code
            : undefined;
    if (response.status === 419)
        return { kind: 'expired', message: SAVE_FAILURE_MESSAGES.pageExpired };
    // Someone else is signed in here: a sign-out the server already knows, so the line links to sign in whatever the session check answers.
    if (response.status === 409 && code === 'session_changed')
        return {
            kind: 'expired',
            message: SAVE_FAILURE_MESSAGES.expired,
            signIn: true,
        };
    if (response.status === 409 && code === 'workspace_changed')
        return { kind: 'switched', message: SAVE_FAILURE_MESSAGES.switched };
    if (response.headers?.['x-inertia'] && page && typeof page === 'object') {
        const message = page.props?.message;
        return {
            kind: 'unavailable',
            message:
                typeof message === 'string' && message.trim() !== ''
                    ? message
                    : SUBMIT_GENERIC_MESSAGE,
            ...(response.status === 403 ? { permanent: true } : {}),
        };
    }
    return dev
        ? null
        : { kind: 'server', message: SAVE_FAILURE_MESSAGES.server };
}

let failuresKept = false;
/**
 * Keeps a kit form on screen when its save fails (applyFormDefaults() installs it once). The save's own visit is the first visit other than a GET that starts
 * after a FormActions let its form's submit through; that visit's own `onHttpException` and `onNetworkError` are wrapped (after any the page passed), so its
 * error page, Inertia's modal for a non-Inertia response, and the unhandled rejection of a network failure give way to the failure shown inline with Try
 * again (a 419 asks the session check first, and retries once on its own while the same person is still signed in: useSaveFailure). Its `onSuccess` clears a
 * failure still showing. No global listener: any other visit, a host's own post or an async reload sent meanwhile, keeps
 * Inertia's default and never marks the form, and so do a Workbench, a host's own form and a 500 in a dev build.
 */
export function keepFormsOnFailure(): void {
    if (failuresKept || typeof document === 'undefined') return;
    failuresKept = true;
    router.on('start', (event) => {
        const visit = event.detail.visit as unknown as VisitCallbacks;
        if (visit.method === 'get' || visit.prefetch) return;
        const frame = [...failing].reverse().find((each) => each.claimed);
        if (!frame) return;
        frame.claimed = false;
        const { onHttpException, onNetworkError, onSuccess } = visit;
        visit.onHttpException = (response) => {
            if (onHttpException?.(response) === false) return false;
            const failure = saveFailureOf(response);
            if (!failure) return undefined;
            frame.fail(failure);
            return false;
        };
        visit.onNetworkError = (error) => {
            if (onNetworkError?.(error) === false) return false;
            frame.fail({ kind: 'offline', message: networkFailureMessage() });
            return false;
        };
        visit.onSuccess = (...args) => {
            frame.succeed();
            return onSuccess?.(...args);
        };
    });
}

/** What the session check answered: `signedIn` (the page's person, in its workspace), and whether the workspace is why not. */
export type SessionCheck = { signedIn: boolean; workspaceMatches: boolean };

// GET `path` (the session check, from the `pageSession` share) with `query`: its JSON body, or null with no path (session-ui's routes off, or no session-ui),
// no response, a status other than 2xx (a 404 where the route is missing) or a body that isn't a JSON object (a host page answering the path).
async function askSession(
    path: string | null,
    query: URLSearchParams,
): Promise<Record<string, unknown> | null> {
    if (path === null) return null;
    const search = query.toString();
    try {
        const response = await fetch(`${path}${search ? `?${search}` : ''}`, {
            headers: {
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
            },
            credentials: 'same-origin',
            cache: 'no-store',
        });
        if (!response.ok) return null;
        const body = (await response.json()) as unknown;
        return body && typeof body === 'object'
            ? (body as Record<string, unknown>)
            : null;
    } catch {
        return null;
    }
}

/**
 * GET `path`?as=<id>&in=<workspace id> (session-ui's SessionStatusController, at `kit.routes.session-ui.check_path`, `/session`): whether this browser is still signed in as the person this page was
 * rendered for, in the workspace it was rendered for (`in` is left out on a personal page). `workspaceMatches` is false only when that person is signed in
 * but the session is in another workspace (or none: a remember-me cookie that restarted the session): the save must not be retried there. Signed in as
 * someone else (they signed out and back in as another person in another tab) answers not signed in. Its answer carries a fresh XSRF-TOKEN cookie, which
 * Inertia sends on the next visit. Null when it is unknown: no page person to ask about (no `pageSession` share), no answer, or an answer without
 * `signed_in`. Unknown is never read as signed out.
 */
export async function stillSignedIn(
    path: string | null,
    as: string | null,
    inWorkspace: string | null = null,
): Promise<SessionCheck | null> {
    if (as === null) return null;
    const query = new URLSearchParams({ as });
    if (inWorkspace !== null) query.set('in', inWorkspace);
    const body = await askSession(path, query);
    if (typeof body?.signed_in !== 'boolean') return null;
    return {
        signedIn: body.signed_in,
        workspaceMatches: body.workspace_matches !== false,
    };
}

/**
 * GET `path` with no `as`, for a page drawn for a guest (`pageSession.user` null): true while no one is signed in in this browser, false once
 * someone has signed in since (the page's save must not go as them), null with no answer (or a server that doesn't say). Its answer carries a fresh
 * XSRF-TOKEN cookie, which Inertia sends on the next visit.
 */
export async function stillGuest(path: string | null): Promise<boolean | null> {
    const guest = (await askSession(path, new URLSearchParams()))?.guest;
    return typeof guest === 'boolean' ? guest : null;
}

type SessionProps = {
    shell?: { links?: { sign_in?: unknown } };
    pageSession?: { user?: unknown; workspace?: unknown; path?: unknown };
};

let identitySent = false;
/**
 * Sends kitPageHeaders() with every same-origin request Inertia's HTTP client makes that isn't a GET, HEAD or OPTIONS: router visits (a <Form>, useForm,
 * router.post) and useHttp (so useSubmitForm over httpSubmit), through `http.onRequest`. A header the request already sets is kept. applyFormDefaults()
 * installs it once.
 */
export function sendPageIdentity(): void {
    if (identitySent || typeof window === 'undefined') return;
    identitySent = true;
    http?.onRequest?.((config) => {
        const method = String(config.method ?? 'get').toUpperCase();
        if (['GET', 'HEAD', 'OPTIONS'].includes(method)) return config;
        try {
            if (
                new URL(String(config.url), window.location.href).origin !==
                window.location.origin
            )
                return config;
        } catch {
            return config;
        }
        const headers: Record<string, string> = {
            ...((config.headers ?? {}) as Record<string, string>),
        };
        const set = Object.keys(headers).map((name) => name.toLowerCase());
        for (const [name, value] of Object.entries(kitPageHeaders()))
            if (!set.includes(name.toLowerCase())) headers[name] = value;
        config.headers = headers;
        return config;
    });
}

/**
 * A FormActions' failed save (keepFormsOnFailure): `failure` until the next submit, edit or successful save, and `retry()`, which submits the form again.
 * `claim()` is called for each submit the bar lets through, so the next visit is this form's save. An `offline` failure can't be retried while the browser
 * says it is offline; the `online` event turns Try again back on, and it is never retried on its own: a request that failed on the network may still have
 * been written. An `expired` one (a 419) asks the session check first (GET at the `pageSession` share's `path`), as the page's own person in its own workspace (`pageSession`): still signed in as them
 * there (a rotated token, or a remember-me cookie that restarted the session), the save is sent again once on its own, with the fresh token; signed out, or
 * signed in as someone else, the failure shows with a Sign in link (the shell's, opened in a new tab), and Try again asks again before it submits; signed
 * in as them but in another workspace (or none), it becomes `switched`, which is never retried. A page drawn for a guest (`pageSession.user` null: a
 * public form) asks the session check with no `as` instead: still a guest, the save is sent again once with the fresh token; someone signed in since, it
 * becomes `switched` (its own line) and is not retried. An unknown answer (no check path: session-ui's routes off or no session-ui; a 404, a host page or
 * no response) and a second 419 show `expired` with the page-expired line, Try again and no Sign in; Try again asks again, and sends the save unless the
 * check now refuses it, or, on a guest page with a check path, unless it still can't answer (nothing on the server would stop a guest page's save
 * going as someone who signed in since). While a check is out `checking` is true (FormActions disables Save); a submit meanwhile cancels the retry it would have sent, and a
 * person's own submit makes the next 419 retry once again. A retry the browser refuses to submit (failed validation), or the bar swallows (Save blocked
 * meanwhile), shows the failure instead.
 */
export function useSaveFailure(
    saving: () => boolean,
    ownForm: () => HTMLFormElement | null | undefined,
) {
    const failure = ref<SaveFailure | null>(null);
    const online = ref(true);
    const checking = ref(false);
    let page: { props: unknown } | null = null;
    try {
        page = usePage();
    } catch {
        // No Inertia page (a test mount): signed out, the default sign-in address.
    }
    const props = () => (page?.props ?? {}) as SessionProps;
    // Drawn for a guest: session-ui shared `pageSession` with no user (a public form). Without the share (no session-ui) it is not one.
    const guestPage = () => props().pageSession?.user === null;
    // Where a failure with `signIn` links: the shell's sign-in address.
    const signInUrl = computed(() => {
        const url = props().shell?.links?.sign_in;
        return typeof url === 'string' ? url : '/login';
    });
    const pageUser = () => pageId(props().pageSession?.user);
    // The session check's path, as session-ui shares it; null without session-ui (or its routes off), and the check is then no answer.
    const checkPath = () => {
        const path = props().pageSession?.path;
        return typeof path === 'string' &&
            path.startsWith('/') &&
            !path.startsWith('//')
            ? path
            : null;
    };
    // `retried`: this save's one automatic retry after a 419 is spent; `automatic`: the submit about to run is that retry; `attempt` counts submits, so a
    // check that comes back after a newer submit sends nothing.
    let retried = false;
    let automatic = false;
    let attempt = 0;
    const clear = () => {
        failure.value = null;
    };
    const idle = () =>
        new Promise<void>((resolve) => {
            if (!saving()) return resolve();
            const stop = watch(saving, (now) => {
                if (now) return;
                stop();
                resolve();
            });
        });
    const pageWorkspace = () => pageId(props().pageSession?.workspace);
    const switched: SaveFailure = {
        kind: 'switched',
        message: SAVE_FAILURE_MESSAGES.switched,
    };
    const signedOut: SaveFailure = {
        kind: 'expired',
        message: SAVE_FAILURE_MESSAGES.expired,
        signIn: true,
    };
    const signedInSince: SaveFailure = {
        kind: 'switched',
        message: SAVE_FAILURE_MESSAGES.signedInSince,
    };
    // `retry` when the save may go again on its own, `unknown` when the check can't say, else the failure to show. The page's person must still be signed
    // in, in the page's workspace: signed in but elsewhere (a remember-me restart with no remembered workspace, another workspace opened meanwhile), the
    // failure becomes `switched`, which is never retried. A guest page needs the browser still a guest: someone signed in since is `switched` too, not retried.
    // A guest page sends no X-Page-User, so nothing on the server refuses a retry sent just after a sign-in that came between the check and the retry.
    async function recheck(): Promise<SaveFailure | 'retry' | 'unknown'> {
        checking.value = true;
        try {
            if (guestPage()) {
                const guest = await stillGuest(checkPath());
                return guest === null
                    ? 'unknown'
                    : guest
                      ? 'retry'
                      : signedInSince;
            }
            const check = await stillSignedIn(
                checkPath(),
                pageUser(),
                pageWorkspace(),
            );
            if (check === null) return 'unknown';
            if (check.signedIn) return 'retry';
            return check.workspaceMatches ? signedOut : switched;
        } finally {
            checking.value = false;
        }
    }
    const frame: FailingFrame = {
        claimed: false,
        fail: (failed) => {
            online.value = navigator.onLine;
            if (failed.kind !== 'expired' || retried) {
                failure.value = failed;
                return;
            }
            retried = true;
            const mine = attempt;
            void recheck().then(async (answer) => {
                if (mine !== attempt) return;
                if (answer !== 'retry') {
                    failure.value = answer === 'unknown' ? failed : answer;
                    return;
                }
                await idle();
                if (mine !== attempt) return;
                automatic = true;
                ownForm()?.requestSubmit();
                // Not claimed: the browser refused it (failed validation), or the bar's gate swallowed it (Save blocked meanwhile). Nothing was sent, so say why.
                if (automatic) {
                    automatic = false;
                    failure.value = failed;
                }
            });
        },
        succeed: clear,
    };
    watch(saving, (now) => {
        if (!now) frame.claimed = false;
    });
    const onOnline = () => (online.value = true);
    const onOffline = () => (online.value = false);
    let form: HTMLFormElement | null | undefined;
    onMounted(() => {
        form = ownForm();
        form?.addEventListener('input', clear);
        failing.add(frame);
        window.addEventListener('online', onOnline);
        window.addEventListener('offline', onOffline);
    });
    onBeforeUnmount(() => {
        form?.removeEventListener('input', clear);
        failing.delete(frame);
        window.removeEventListener('online', onOnline);
        window.removeEventListener('offline', onOffline);
    });
    return {
        failure,
        checking,
        signInUrl,
        // The claim lasts the submit's own task: <Form> and useForm start their visit inside it (microtasks included), so they keep it; a save that
        // starts later (a useSubmitForm, an async @submit handler) leaves nothing an unrelated visit could take, and keeps Inertia's default.
        // Only a submit the bar lets through gets here, so one its double-submit guard swallows changes nothing: no new attempt, no spent retry restored.
        claim: () => {
            clear();
            attempt++;
            if (automatic) automatic = false;
            else retried = false;
            frame.claimed = true;
            setTimeout(() => {
                frame.claimed = false;
            }, 0);
        },
        canRetry: computed(
            () =>
                !checking.value &&
                (failure.value?.kind !== 'offline' || online.value),
        ),
        retry: async () => {
            const mine = attempt;
            const shown = failure.value;
            // An expired save asks again first; the person pressed Try again, so an unknown answer sends it (as the page-expired line says to) where
            // there is no check to ask (session-ui's routes off, no session-ui). A guest page with a check sends no X-Page-User, so nothing on the server
            // would refuse it under someone who signed in since: there an unknown answer keeps the line, and the next Try again asks again.
            if (shown?.kind === 'expired') {
                const answer = await recheck();
                if (
                    typeof answer === 'object' ||
                    (answer === 'unknown' &&
                        guestPage() &&
                        checkPath() !== null)
                ) {
                    if (mine === attempt)
                        failure.value =
                            typeof answer === 'object' ? answer : shown;
                    return;
                }
            }
            if (mine === attempt) ownForm()?.requestSubmit();
        },
    };
}

// Whether the code running now was started by someone's click, tap or key: a Link starts its visit inside the event, in the same task, while a save's follow-up
// runs from a response, in a later one. (window.event can't tell: inside Inertia's listeners it is Inertia's own `inertia:before`.) Installed once, by the first guard.
let gesture = false;
let watchingGestures = false;
function watchGestures() {
    if (watchingGestures || typeof window === 'undefined') return;
    watchingGestures = true;
    for (const type of ['click', 'auxclick', 'keydown', 'keyup', 'pointerup'])
        window.addEventListener(
            type,
            (event) => {
                if (!event.isTrusted) return;
                gesture = true;
                setTimeout(() => {
                    gesture = false;
                }, 0);
            },
            true,
        );
}
const startedByPerson = () => gesture;

type NavigateEvent = Event & {
    navigationType: string;
    cancelable: boolean;
    destination: { key: string };
};
type NavigationApi = EventTarget & { traverseTo(key: string): unknown };

/**
 * The leave-page guard. While the page is unsaved (`dirty`, or any pending work: pendingWork.ts, which BulkDrop's uploads join), leaving asks first in the
 * frame's Dialog (`askLeave` opens it, `leave()` goes on, closing it stays):
 * - an Inertia GET visit to another page (a partial reload, a visit to this path and any other method go through);
 * - Back and Forward: through the Navigation API where the browser has it (a same-document traverse is cancelled, then traversed to on Leave); elsewhere
 *   through one extra history entry for this page while unsaved (Back lands on the entry below it with the page kept, and asks; Leave goes back once more).
 *   The entry is taken off again (history.back()) when the page is clean, when a save starts, and before a confirmed visit, so none is left behind;
 * - closing or reloading the tab, through beforeunload (the browser's own prompt).
 * A save in flight counts as unsaved until it settles (edits made after pressing Save may not be in it): from the form's submit event (or `processing` turning
 * on) until `processing` is off and every visit started meanwhile has finished, the guard is saving, and a visit someone starts (a link clicked, a key pressed)
 * asks, as do Back (Navigation API only) and closing the tab. The save's own follow-up goes through: Inertia's redirect, and a visit from onSuccess or after `await form.submit()`,
 * which no click or key starts. Once the save settles, the dirty state decides again.
 * `enabled` false (warnOnLeave false on the frame, or on a useSubmitForm) registers none of it. Inside a frame that is guarding it registers nothing: one guard,
 * one dialog. `saving` is returned whatever `enabled` says: FormActions holds a second submit while it is on.
 * `confirmLeave(go)` is a Cancel of the caller's own (a button, not a link): it runs `go` at once while there is nothing to lose, else asks in the same Dialog and
 * runs `go` on Leave. A `go` that stays on the page (a reset) puts the guard back once it has run.
 * Public from `@kit/ui` for a page whose unsaved state no form frame sees (docs/submit-form.md › Leaving the page): `useLeaveGuard(dirty)` with the page's own
 * dirty check, `enabled` (on) and `ownForm` (the <form> whose submit starts a save; none) optional, and the kit's Dialog bound to `askLeave` and `leave`.
 */
export function useLeaveGuard(
    dirty: () => boolean,
    enabled: () => boolean = () => true,
    ownForm: () => Element | null | undefined = () => null,
    processing: () => boolean = () => false,
) {
    const outer = inject(GUARDED, null);
    const active = () => !outer?.() && enabled();
    provide(GUARDED, active);
    const work = usePendingWork();
    const unsaved = () => dirty() || work.pending.value;
    const frame = () => enabled() && unsaved();
    const leaving = ref(false);
    const askLeave = ref(false);
    const saving = ref(false);
    // Unsaved, or a save still in flight (it may not hold every edit): what the guard asks about.
    const held = () => unsaved() || saving.value;
    const mounted = ref(false);
    const navigation =
        typeof window === 'undefined'
            ? undefined
            : (window as Window & { navigation?: NavigationApi }).navigation;
    // What Leave does; `history` when it moves through the guard's own entry itself (the fallback's Back).
    let proceed: { go: () => void; history?: boolean } | null = null;
    let visits = 0;
    let sawProcessing = false;
    let settle: ReturnType<typeof setTimeout> | undefined;
    let offRouter: (() => void)[] = [];
    let form: Element | null | undefined;

    // Saving: the submit and its follow-up. It ends a task after `processing` is off with no visit in flight, so a visit started in onSuccess counts.
    function startSaving() {
        saving.value = true;
        sawProcessing = processing();
        clearTimeout(settle);
        // A submit refused before it starts (the browser's validation, a handler that never processes) stops saving on its own.
        settle = setTimeout(() => {
            if (!sawProcessing && !processing() && visits === 0)
                saving.value = false;
        }, 250);
    }
    function checkSaved() {
        clearTimeout(settle);
        settle = setTimeout(() => {
            if (saving.value && !processing() && visits === 0)
                saving.value = false;
        }, 0);
    }
    const onSubmit = () => startSaving();
    watch(processing, (now) => {
        if (now) {
            if (!saving.value) startSaving();
            sawProcessing = true;
        } else if (saving.value) checkSaved();
    });

    // The history fallback (no Navigation API). While unsaved the page's entry is split in two: the entry below carries a null state, the one on top the page's
    // own. Inertia's popstate listener runs first (it was registered first) and treats a null state as "this page", rewriting that entry with the page and
    // scrolling to the top, never re-rendering; any other state would re-render the page and lose the edits. So Back lands on the null entry with the page
    // kept, the guard gives that entry the page's state back, and asks: Stay splits again (the old top is dropped as the new one is pushed), Leave goes back once more. Taking the guard off steps back
    // onto the lower entry the same way, so nothing is left behind. The scroll position Inertia resets is put back.
    let sentinel = false;
    let restoring = false;
    let afterRestore: (() => void) | null = null;
    // The page's own state, which the lower entry gets back whenever the guard lands on it.
    let pageState: unknown = null;
    let scroll: {
        x: number;
        y: number;
        regions: [Element, number, number][];
    } | null = null;
    const wantSentinel = () =>
        !navigation &&
        mounted.value &&
        active() &&
        unsaved() &&
        !leaving.value &&
        !saving.value &&
        visits === 0;
    const remember = () => {
        scroll = {
            x: window.scrollX,
            y: window.scrollY,
            regions: Array.from(
                document.querySelectorAll('[scroll-region]'),
                (el): [Element, number, number] => [
                    el,
                    el.scrollLeft,
                    el.scrollTop,
                ],
            ),
        };
    };
    function putScrollBack() {
        if (!scroll) return;
        window.scrollTo(scroll.x, scroll.y);
        for (const [el, left, top] of scroll.regions) {
            el.scrollLeft = left;
            el.scrollTop = top;
        }
    }
    function dropSentinel(then?: () => void) {
        sentinel = false;
        restoring = true;
        afterRestore = then ?? null;
        remember();
        window.history.back();
    }
    function syncSentinel() {
        if (restoring) return;
        if (wantSentinel() && !sentinel) {
            pageState = window.history.state;
            window.history.replaceState(null, '', window.location.href);
            window.history.pushState(pageState, '', window.location.href);
            sentinel = true;
            remember();
        } else if (!wantSentinel() && sentinel) {
            dropSentinel();
        }
    }
    watch(wantSentinel, () => syncSentinel());
    const onScroll = () => {
        if (sentinel) remember();
    };
    function popstate(event: PopStateEvent) {
        if (navigation) return;
        // On the lower entry: give it the page's state back (Inertia skips its own rewrite when its page has not changed), so a later Forward or Back to it
        // shows this page.
        if (event.state === null && (restoring || sentinel))
            window.history.replaceState(pageState, '', window.location.href);
        if (restoring) {
            restoring = false;
            putScrollBack();
            const then = afterRestore;
            afterRestore = null;
            if (then) then();
            else syncSentinel();
            return;
        }
        if (!sentinel || leaving.value || event.state !== null) return;
        // Back from the top entry onto the null one: the page is still here. Ask; Stay splits the entry again (wantSentinel, once the dialog closes).
        sentinel = false;
        putScrollBack();
        proceed = { go: () => window.history.back(), history: true };
        askLeave.value = true;
    }
    function navigate(event: Event) {
        const visit = event as NavigateEvent;
        if (
            leaving.value ||
            !active() ||
            visit.navigationType !== 'traverse' ||
            !visit.cancelable ||
            !held()
        )
            return;
        visit.preventDefault();
        const key = visit.destination.key;
        proceed = { go: () => navigation?.traverseTo(key) };
        askLeave.value = true;
    }

    const unload = (event: BeforeUnloadEvent) => {
        if (held() && !leaving.value) {
            event.preventDefault();
            event.returnValue = '';
        }
    };
    function confirmLeave(go: () => void) {
        if (!active() || !held() || leaving.value) return go();
        proceed = {
            go: () => {
                go();
                // No visit started: the page stays, and so does the guard.
                setTimeout(() => {
                    if (visits === 0) leaving.value = false;
                }, 0);
            },
        };
        askLeave.value = true;
    }
    function leave() {
        leaving.value = true;
        askLeave.value = false;
        const next = proceed;
        proceed = null;
        if (!next) return;
        if (sentinel && !next.history) dropSentinel(next.go);
        else next.go();
    }
    // Stay: forget the way out, and (the fallback) split the entry again.
    watch(askLeave, (open) => {
        if (!open && !leaving.value) {
            proceed = null;
            syncSentinel();
        }
    });
    onMounted(() => {
        watchGestures();
        form = ownForm();
        form?.addEventListener('submit', onSubmit, true);
        frames.add(frame);
        if (!active()) return;
        offRouter = [
            router.on('before', (event) => {
                const visit = event.detail.visit;
                // While saving, a visit no click or key started is the save's own follow-up (a redirect, onSuccess): it goes through.
                if (
                    leaving.value ||
                    (saving.value && !startedByPerson()) ||
                    (visit.only?.length ?? 0) > 0
                )
                    return;
                if (
                    held() &&
                    visit.method === 'get' &&
                    visit.url.pathname !== window.location.pathname
                ) {
                    proceed = { go: () => router.visit(visit.url.href) };
                    askLeave.value = true;
                    return false;
                }
                // Anything else goes through; the guard's entry is taken off first, so the visit's own entry does not land on top of it.
                if (sentinel) dropSentinel();
            }),
            // A new page: a guard that outlived the visit (a persistent layout) guards it afresh.
            router.on('navigate', () => {
                leaving.value = false;
            }),
            router.on('start', (event) => {
                if (!(event.detail.visit?.only?.length > 0)) visits++;
            }),
            router.on('finish', (event) => {
                if (event.detail.visit?.only?.length > 0) return;
                visits = Math.max(0, visits - 1);
                if (saving.value) checkSaved();
                else syncSentinel();
            }),
        ];
        window.addEventListener('popstate', popstate, true);
        window.addEventListener('scroll', onScroll, {
            capture: true,
            passive: true,
        });
        navigation?.addEventListener('navigate', navigate);
        mounted.value = true;
    });
    watch(
        () => active() && held(),
        (now) => {
            if (now) window.addEventListener('beforeunload', unload);
            else window.removeEventListener('beforeunload', unload);
        },
        { immediate: true },
    );
    onBeforeUnmount(() => {
        clearTimeout(settle);
        form?.removeEventListener('submit', onSubmit, true);
        frames.delete(frame);
        offRouter.forEach((off) => off());
        window.removeEventListener('beforeunload', unload);
        window.removeEventListener('popstate', popstate, true);
        window.removeEventListener('scroll', onScroll, true);
        navigation?.removeEventListener('navigate', navigate);
    });
    return {
        askLeave,
        leave,
        confirmLeave,
        saving,
        guarding: computed(() => active()),
    };
}
