# useSubmitForm

> **Use `useForm` (or `<Form>`) first.** Pure Inertia is the house rule (2026-11-06): your own UI saves through an Inertia visit, so a save to your own app is `useForm().post(...)` / `<Form>`, with `async`, `preserveState`, `preserveScroll` and `optimistic` where needed. `FormCard`, `FormActions` and `Workbench` take a `useForm()` directly. `useSubmitForm` and `httpSubmit` are only for the allowed non-Inertia targets: a third-party or public API, direct-to-bucket upload signing, a socket or package run transport, typeahead. Put a one-line reason beside the call. Anything else needs an explicit exception.

`useSubmitForm(initial, handler, options?)` is a form whose save is the app's own async handler (a `fetch`, Inertia's `useHttp` through `httpSubmit`, a socket) instead of an Inertia visit. It never touches the router: no visit, no new history entry, no page swap. `FormCard`, `FormActions` and `Workbench` take its result as `:form`, just as they take a `useForm()`. It's part of core, exported from the kit barrel.

```vue
<script setup lang="ts">
import { Field, FormCard, Input, SubmitError, useSubmitForm } from '@kit/ui';

const form = useSubmitForm({ title: '', body: '' }, async (data) => {
    if (!data.title.trim()) throw new SubmitError({ title: 'Give the post a title.' });
    // A third-party API: the allowed case. Your own endpoint would be a useForm visit instead.
    const response = await fetch('https://api.example.test/posts', { method: 'POST', headers: { 'content-type': 'application/json', accept: 'application/json' }, body: JSON.stringify(data) });
    if (!response.ok) throw response;
}, { timeout: 15000 });
</script>

<template>
    <FormCard :form="form" title="New post">
        <Field id="title" name="title" label="Title" :error="form.errors.title"><Input id="title" v-model="form.data.title" name="title" :invalid="!!form.errors.title" /></Field>
    </FormCard>
</template>
```

Given a `useSubmitForm()` result, with no Inertia `<Form>` around it, `FormCard` renders the `<form novalidate>` itself. Enter and Save call `form.submit()`, a failure moves focus to the first invalid field, and the form's `_form` message shows on the bar's form error line ([docs/form-fields.md › The form error line](form-fields.md#the-form-error-line)). `submit` stays the server's action descriptor (its label, and `disabled` with a `reason`). A `useForm()` is never submitted this way: the card tells the two apart by a brand on the result (`isSubmitForm()`), never by whether the form has a `submit()` method. A `useForm()` makes the card a `<form>` only with a `@submit` handler, which makes the visit ([docs/form-fields.md › Which form](form-fields.md#which-form-form-useform-or-usesubmitform)).

## The result

What `FormActions` reads from a `useForm()`: `processing`, `isDirty`, `hasErrors`, `recentlySuccessful`, `progress` (always null), `reset(...fields)`, `clearErrors(...fields)`, `setError(field, message)` and `resetAndClearErrors()`. On top of that:

- `data`: the fields, for `v-model`.
- `errors`: one plain-text message per field, plus `_form` for a message that names no field.
- `submit()`: resolves `true` on success and `false` on a failure. It never rejects. A submit while one is processing is ignored and resolves `false` at once.
- `setDefaults(values?)`: with no argument the current data becomes the defaults; with values, only those fields' defaults change.
- `conflict`: the last submit was refused as a stale write.
- `keepMine()`: keep the edits after a conflict. Clears `conflict` and its `_form` line and leaves the data and other errors alone, so Save is enabled again. In a Workbench, call `useWorkbench(key).keepMine(form)`, which calls it and resets the bar ([docs/workbench.md › The stale-write flow](workbench.md#the-stale-write-flow)).
- `warnOnLeave`: whether the leave-page guard applies to this form.
- `canSubmit`: the `canSubmit` option, read now.

`isDirty` is a deep compare of `data` against the defaults. A success moves the defaults to the submitted data, so the form is clean again, and `recentlySuccessful` is true for about 2 seconds.

## The handler

The handler gets a copy of the data (through `transform` when given). It must return a Promise: an `async` function, or one that returns the request. The kit calls it as `Promise.resolve().then(() => handler(data))`, so a synchronous throw is a failure like any other, never an exception out of `submit()`.

## With Inertia's `useHttp`

Don't await `useHttp` on its own in a handler. It doesn't reject on a 422: it calls `onError` and resolves `undefined`, so the handler returns normally and a refused save reads as a success. Wrap the request in `httpSubmit` and pass it the hooks it gives you:

```ts
import { useHttp } from '@inertiajs/vue3';
import { httpSubmit, useSubmitForm } from '@kit/ui';

const http = useHttp({});
const form = useSubmitForm({ title: '', body: '' }, httpSubmit((data, hooks) => http.transform(() => data).post('/api/posts', hooks)));
// With options of your own: http.put(url, { ...hooks, headers: { 'X-Version': version } })
```

What each `useHttp` outcome becomes (as of `@inertiajs/vue3` 3.9.1):

| useHttp does | httpSubmit |
|---|---|
| 2xx: resolves the parsed body (`null` for an empty one) | resolves with it: a success |
| 422: calls `onError(errors)`, resolves `undefined` | rejects with a `SubmitError` of the field errors (the first message per field) |
| 409 and any other status: calls `onHttpException`, throws an `HttpResponseError` with `response` | rejects with that error: a 409 `stale_write` sets `conflict`, any other status is the generic message |
| network failure: calls `onNetworkError`, throws | rejects with that error: the generic message |
| cancelled: throws `HttpCancelledError` | rejects: the generic message |
| resolves `undefined` with no `onError` call (the hooks weren't passed) | rejects with the generic message |

It never resolves on a failure. Pass `onError` through the hooks, not on your own: one of your own in the same options would replace it.

## Errors

A failure is read in this order:

1. **`SubmitError`**: `throw new SubmitError({ title: 'Required.' }, 'Fix the title.')` maps the fields, and the optional summary becomes `_form`. It's for a refusal the client decides itself, with no request made.
2. **A thrown fetch `Response`, or an error with a `response`** (the `HttpResponseError` `useHttp` throws for a status other than 2xx and 422): the body is read through the kit's `http.ts` (`responseJson` and `errorJson`), so a string body or an object both work.
   - A **422** whose `errors` is Laravel's shape maps to the fields.
   - A **409 `{ "error": "stale_write" }`** sets `conflict`, with a `_form` line. The edits are kept.
   - **Any other status**, or a 422 or 409 whose body doesn't match, is the generic `_form` message.
3. **A thrown plain object of Laravel's 422 shape** (`{ title: ['Required.'] }`) maps to the fields.
4. **A 419** is the page-expired `_form` message: "This page expired. Your changes are kept, so save again." useSubmitForm never retries on its own. A 409 `session_changed` is the expired one: "Your session ended. Sign in, then save again. Your changes are still here."
5. **A network failure** (fetch's `TypeError`, in Chrome's, Firefox's or Safari's wording, or `useHttp`'s `HttpNetworkError`) is the offline `_form` message while the browser is offline: "You're offline. Your changes are kept, so save again when you're back." Online, it is the dropped one: "The connection dropped. This may already be saved, so check before you try again." Any other `TypeError` is a bug, not a lost connection, and stays generic.
6. **Anything else** is the generic `_form` message: "This could not be saved. Try again."

Laravel's shape means exactly a non-empty plain object whose every value is a non-empty list of strings. Anything else, an `errors` that is a string, a list, or a field whose value isn't a list of strings, is never mapped: it's the generic message. Only the first message per field is kept.

**Server text is never HTML.** The kit renders every message as text (`{{ }}`, never `v-html`), and keeps at most `SUBMIT_MESSAGE_MAX` (300) characters; a longer one is cut and ends with an ellipsis. A field named `__proto__`, `constructor` or `prototype` is dropped.

**Setting an error by hand.** For a check the page makes outside the handler, such as a file picker refusing a photo that is too large before anything is sent, call `form.setError('photo', 'Choose a photo smaller than 5 MB.')`, or `form.setError({ photo: '…', _form: '…' })` for several at once. It works like Inertia's `useForm().setError`:

- The message is plain text, capped like a server's.
- An empty message clears that field.
- Other fields keep their errors.
- The next `submit()` starts from no errors, as with server errors.

To refuse inside the handler instead, throw a `SubmitError`.

The 409 body is the one kit's stale-write guard answers (`GuardsStaleWrites::updateIfCurrent()`, a `RuntimeException('stale_write')`), to a JSON request (`useHttp`, `fetch`, an API). An Inertia visit never gets it: since 0.8.0 a visit refused with any 409 code goes back to the page with `errors.<code>` instead (see workbench.md). `tests/fixtures/stale-write-409.json` holds it; the PHP check sends a stale save through the real kernel and compares the response to that file, and the JS test feeds the same file to `useSubmitForm`, so the two halves can't drift.

## Options

| Option | Does |
|---|---|
| `timeout` | Milliseconds. A handler that hasn't settled by then fails with `_form` "Timed out. Try again." The handler isn't cancelled: pass an `AbortSignal` of your own if the request should stop too. Off by default. |
| `resetOnSuccess` | `true`: after a success, every field goes back to the default it had before the submit (a "new comment" box that empties). A list: only those fields; the others' defaults move to the submitted values. |
| `transform` | `(data) => payload`: what the handler receives, built from a copy of the data. |
| `warnOnLeave` | `false`: no leave-page guard for this form, in `FormActions` or the Workbench. The default is unchanged: an unsaved form asks before leaving ([Leaving the page](#leaving-the-page)). |
| `canSubmit` | A boolean, a `Ref` or a getter: the host's own "this can be saved now" (a slide still rendering, a required upload missing). While it's false, `submit()` resolves `false` without calling the handler, and the frame disables Save ([When Save is disabled](#when-save-is-disabled)). `true` by default. |

## When Save is disabled

`FormActions` and a Workbench with `:form` disable Save, and ignore Enter and ⌘S, while the save can't succeed. The first reason that applies wins:

| Reason | When | Text (`kit::ui` `form.submit_blocked.*`) |
|---|---|---|
| `pending` | [Pending work](#pending-work) is in flight: an upload, a draft being written. | Waiting for uploads to finish |
| `conflict` | A 409 `stale_write` is open (the form's `conflict`, or the Workbench's conflict alert). It stays until the page is reloaded or the form is reset. | Reload to see the latest version before you save |
| `host` | `canSubmit` is false: the frame's `can-submit` prop (a boolean, `Ref` or getter), or the form's `canSubmit` option. | This can't be saved yet |

The button carries `data-blocked` (the reason) and `aria-describedby` pointing at a visually hidden element with the text, and the text as its `title`. A host's own `aria-describedby` on `FormActions` is kept after it. Override the text for the app in `lang/vendor/kit/{locale}/ui.php`. `submitBlock()` and `submitBlockMessages()` are exported for a bar of your own.

```vue
<Workbench workbench-key="slides" label="Slides" :form="form" :can-submit="() => !rendering">…</Workbench>
<FormActions :form="form" :can-submit="ready" />
```

## Leaving the page

`FormActions`, `FormCard` and a Workbench with `:form` guard the page while it's unsaved. Unsaved means the form is dirty or shows errors, or **pending work** is registered (below). Leaving then asks first in the frame's "Leave this page?" dialog: Stay keeps the page and the edits, Leave goes on. The guard covers:

- **An Inertia visit** to another page (a GET). A partial reload, a visit to the same path and any other method go through.
- **Back and Forward.** Where the browser has the Navigation API, a same-document traverse is cancelled and, on Leave, made again. Elsewhere (Safari, Firefox without it) the guard adds one history entry for the page while it's unsaved: Back lands on the entry below with the page kept, and asks; Leave goes back once more. The entry is taken off again when the page is clean, when a save starts, and before a confirmed visit, so it never leaves a duplicate entry behind. The fallback puts back the scroll position Inertia resets.
- **Closing or reloading the tab**, through `beforeunload` (the browser's own prompt).

**A save in flight counts as unsaved until it settles**, since edits made after pressing Save may not be in it. From the form's submit (or `processing` turning on) until `processing` is off and every visit started meanwhile has finished, the guard is saving: a visit someone starts with a click, tap or key (a link) asks, and so does closing the tab. Once the save settles, the dirty state decides again. **The save's own follow-up goes through**, since no click or key starts it: Inertia's redirect, a `router.visit()` in `onSuccess` (where a `useForm()` is still dirty), or one after `await form.submit()`. Back asks while a save is in flight where the Navigation API exists; the history fallback takes its entry off for the save, so there Back isn't held. `useLeaveGuard` knows a save is in flight only through `ownForm` (its submit) or `processing`, so pass one.

`warnOnLeave: false` (here, or `warn-on-leave="false"` on the frame) registers none of it, for a host that owns its own guard.

**Cancel.** `FormActions`' Cancel with `cancel-url` is an Inertia link, so the guard asks before it leaves; without one it resets the form in place. A Workbench with `:form` takes `cancel-url` too: Cancel sits before Save and asks first while the form is unsaved.

### A page no form frame sees: useLeaveGuard

An editor whose unsaved state lives outside the form (line items in a reactive array, Save in the page header) guards itself with `useLeaveGuard` from `@kit/ui`: the same guard, Back, Forward, Inertia visits and `beforeunload` included, with the page's own dirty check. Bind the kit's Dialog to `askLeave` and `leave`; `confirmLeave(go)` is a Cancel of your own, which runs `go` at once while nothing is unsaved and asks first otherwise. A `go` that stays on the page (a reset) puts the guard back once it has run.

```vue
<script setup lang="ts">
import { router, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import { Button, Dialog, Page, useLeaveGuard } from '@kit/ui';

const form = useForm({ client: props.invoice.client });
const lines = ref(structuredClone(props.invoice.lines));
const savedLines = ref(JSON.stringify(props.invoice.lines));
const unsaved = computed(() => form.isDirty || JSON.stringify(lines.value) !== savedLines.value);
const { askLeave, leave, confirmLeave } = useLeaveGuard(() => unsaved.value, undefined, undefined, () => form.processing);
const cancel = () => confirmLeave(() => router.visit('/invoices'));
</script>
<template>
    <Page :title="invoice.number">
        <template #actions><Button variant="secondary" @click="cancel">Cancel</Button><Button @click="save">Save</Button></template>
        …
    </Page>
    <Dialog v-model:open="askLeave" title="Leave this page?" description="You have unsaved changes. If you leave, they are lost." confirm-label="Leave" cancel-label="Stay" @confirm="leave" />
</template>
```

Its arguments are `dirty`, then `enabled` (on by default), `ownForm` (the `<form>` whose submit starts a save, so the save's own redirect goes through; none by default) and `processing` (the save is in flight). One guard per page region: a `FormActions` or Workbench `:form` inside the page's guard registers none of its own, so fold its form's dirty state into `dirty`. Pass `ownForm` and `processing`, or stop counting the page as unsaved before the save's redirect, or the guard asks on its way out.

### Pending work

`usePendingWork()` is the page's registry of work the form doesn't see yet: an upload in flight, a draft being written, an autosave. While any is registered, the guard treats the page as unsaved, even with a clean form.

```ts
import { usePendingWork } from '@/components/Kit';

const work = usePendingWork();
await work.track(uploadPoster(file)); // registered until it settles; resolves or rejects as it does

const end = work.begin(); // or by hand
try { await saveDraft(); } finally { end(); } // end() is idempotent
```

`work.pending` (a computed boolean) and `work.count` are readable for a status of your own. BulkDrop's `direct` uploads register themselves. `FileInput` starts no upload of its own: its File is sent with the form's submit, which the guard already treats as the save. `createPendingWork()` makes a separate registry, which the guard doesn't read.

## Tests

- **`node --test tests/js/submit-form.test.mjs`** runs `useSubmitForm` over the real `http.ts`. It covers every error path above, `httpSubmit` over a stand-in for `useHttp` (422, 409 `stale_write`, 500, a network failure, a success, and a bare `useHttp` handler that reads a 422 as success), the timeout, `resetOnSuccess` (`true` and a list), a double submit, dirty after the defaults move, the HTML and length cap, a synchronous throw and `transform`. It also covers `canSubmit` (a boolean, a ref and a getter, refused with no handler call), `submitBlock`'s order and `submitBlockMessages` against `lang/en/ui.php`.
- **`composer test:workspace-models`** sends a stale guarded save through the real kernel and handler and checks the response against `tests/fixtures/stale-write-409.json`.
- **`bin/typecheck-components.sh`** (`typecheck/fixtures/SubmitForm.vue`): a typed `useSubmitForm<T>()` keeps its field keys, the handler must return a Promise, and `FormCard`, `FormActions` and `Workbench` take the result, and `httpSubmit`'s hooks are valid `useHttp` options.
- **`node --test tests/js/pending-work.test.mjs`** covers the pending-work registry: `begin()` and an idempotent `end()`, `track()` on a resolve and a reject, and one page registry.
- **The browser job, leave guard** (`leave.html`, on the real `@inertiajs/vue3`): Back with a dirty form asks, Stay keeps the page, Leave goes back; once clean again Back doesn't ask; both with the Navigation API and with `window.navigation` deleted (the history fallback, which leaves no entry behind). A BulkDrop upload in flight counts as unsaved on a clean form, and a save whose `onSuccess` visits another page isn't held.
- **The browser job, a save in flight** (`leave.html`, on the real `@inertiajs/vue3`): with the save held, a link clicked on the invoice editor asks, and so do Back (Navigation API) and `beforeunload`; once it succeeds with nothing edited since, a link goes through, and with an edit made during it the link still asks. The same link check on FormActions' page, without the Navigation API. Both fail on v0.187.0, where the link goes through.
- **The browser job, an editor's own guard** (`leave.html`'s invoice editor, on the real `@inertiajs/vue3`): a page with lines outside its form, guarded by `useLeaveGuard` from `@kit/ui`. A line edit makes Cancel, a link away and Back ask; Stay keeps the edit, Leave goes; `beforeunload` is cancelled while unsaved; a clean page's Cancel goes at once; a Cancel that resets in place leaves the guard on. Axe at 1280 and 390px, the dialog open.
- **The browser job, Back and Forward after a save** (`leave.html?saved`, on the real `@inertiajs/vue3`): a save that redirects to the show page, then Back onto the form shows the saved value, read again from the server, and isn't dirty; Forward and Back over entries from after the save make no request; Back with an unsaved draft asks first, then the show page from before the save is read again with its scroll position put back. Both with the Navigation API and without it. It fails on v0.171.7, where Back shows the value from before the save.
- **The browser job** (`?form-submit`): a `FormCard` over a fake socket handler. Enter submits with no navigation, Save is disabled while pending, a 422 shows the field error and summary, then Saved; axe passes, colour contrast included.

## Saved forms are no longer dirty: applyFormDefaults()

Inertia's `<Form>` re-snapshots its defaults after a successful submit only with `set-defaults-on-success`, so without it a saved form keeps showing "Unsaved changes" and the leave-page prompt. Since v0.72.0 `bridgeInertiaUIToasts()`, which every app on the default toasts driver (`inertiaui`) calls in its entry, also makes that the default for every `<Form>` (useForm already behaves this way). An app on the kit's own Toaster (`kit.toasts.driver` `kit`) still calls `applyFormDefaults()` once in its entry, before mounting; calling both changes nothing:

```ts
import { applyFormDefaults } from '@/components/Kit';

applyFormDefaults(); // only needed on kit.toasts.driver 'kit'
```

A form can still opt out with `:set-defaults-on-success="false"`. It returns false, and changes nothing, on an Inertia version without the prop.

## Back and Forward after a save: keepHistoryFresh()

Inertia restores a page from its history entry, props and all, without asking the server. So an entry made before a save came back with the record as it was: Back onto an edit form refilled it with the old values, ready to be saved over the new ones, and Back onto a show page showed the old state. Since v0.171.8, `applyFormDefaults()` (so `bridgeInertiaUIToasts()` too) also installs `keepHistoryFresh()`, and Back and Forward show what the server has now:

- **Every write is counted.** A request through Inertia's client (a visit or `useHttp`) other than GET, HEAD, OPTIONS, QUERY or a Precognition request counts as a write, per tab (in `sessionStorage`, so it outlives a full reload). Each history entry records the count when its page came from the server.
- **An entry from before the latest write is read again.** Back or Forward onto it asks the server for the page instead of showing the stored one: the page you're leaving stays up until the answer arrives (Inertia's progress bar shows if it takes a while), then the page renders fresh, so a form starts from the saved values and isn't dirty, and the entry's scroll position (the window and each `scroll-region`) is put back.
- **Every other entry is restored as before**: at once, from history, with no request, its scroll position and remembered state kept. A tab that hasn't written anything behaves exactly as Inertia does.
- **A Back across documents** (from another site, or after a full reload) onto such an entry renders the stored page, then reads it again at once.

What changes for an entry from before a write: its remembered state (`useRemember`, a `useForm` with a remember key, an `<InfiniteScroll>`'s loaded pages) is dropped with the stale props, so a remembered draft doesn't come back and an infinite list starts at its first page again. History encryption (`encryptHistory`) hides the count, so once a tab has written, every Back and Forward onto an encrypted entry is read again. A write sent outside Inertia's client (a plain `fetch`, a socket) isn't counted. The leave guard still asks first when the page you're leaving is unsaved, and so does a modal with unsaved edits (`@inertiaui/modal`): while a modal is open, or the entry is one the modal wrote, Back and Forward go to the modal first, which asks, keeps the modal on Keep editing or restores the page beneath, and the page is read again once it shows, if its entry is from before the latest write (since v0.171.14).

Nothing to do in an app whose entry calls `bridgeInertiaUIToasts()` or `applyFormDefaults()`. An entry that calls neither calls `keepHistoryFresh()` once, before `createInertiaApp()`; calling it again changes nothing:

```ts
import { keepHistoryFresh } from '@/components/Kit';

keepHistoryFresh(); // already installed by applyFormDefaults() and bridgeInertiaUIToasts()
```

## A save that fails: keepFormsOnFailure()

A save can fail with no answer the form can show as field errors: a 500, another error page (a 403, a 404), or no response at all. Inertia then opens its error modal over the page, swaps the error page in for the form, or does nothing visible and leaves an unhandled rejection. Since v0.186, `applyFormDefaults()` (so `bridgeInertiaUIToasts()` too) also installs `keepFormsOnFailure()`, and a kit form keeps the person's input on screen instead:

- **Which saves.** The save's own visit: the first visit other than GET that starts in the same task as the submit a `FormActions` lets through (`<Form>` and `useForm` start theirs there; a visit sent later, from an async `@submit` handler, keeps Inertia's default), from a `FormCard` inside `<Form>`, over `useForm` with `@submit`, or a bare `FormActions` with a form. Only that visit's own `onHttpException` and `onNetworkError` are wrapped (after any your page passed); there is no global listener, so a host's own post or an async reload sent while the save is in flight keeps Inertia's default and never marks the form. A host's own form, any GET visit and a Workbench's `:form` keep Inertia's default, and so does a 500 in a dev build, so its stack trace still shows.
- **What it shows.** The visit's error page, Inertia's modal or the network failure's rejection gives way (its `httpException` or `networkError` event never fires), and the bar shows one line in place of its form error line, `role="alert"` with `data-form-failure` set to the kind, then a **Try again** button that submits the form again with what it holds now. The status reads "Not saved". The line clears on the next submit, edit or successful save.

| Kind | When | Message |
| --- | --- | --- |
| `expired` | A 419 (the session or its CSRF token, or a save after the session ended) not retried and not known to be a sign-out: a guest page, a second 419, or a session check that can't answer | This page expired. Your changes are kept, so save again. |
| `expired`, with Sign in | The session check answers signed out, or a 409 `session_changed` (someone else signed in in another tab) | Your session ended. Sign in, then save again. Your changes are still here. |
| `switched` | A 409 `workspace_changed` (another workspace opened in another tab). Shows **Reload** in place of Try again, and is never sent again | You opened another workspace in another tab, so this wasn't saved. Reload the page, check the workspace, then save again. |
| `unavailable` | Any other Inertia error page (a 403, a 404). A 403 shows no Try again (`permanent`): the same save would be refused again | The page's own `message` prop: a refusal's own words when its code is listed with `Registry::shownDenials()`, else the generic copy |
| `server` | A response that isn't Inertia's (a 500's HTML) | Something went wrong on our side. Your changes are still here. |
| `offline` | No response, with the browser offline | You're offline. Your changes are kept, so save again when you're back. |
| `offline` | No response, with the browser online | The connection dropped. This may already be saved, so check before you try again. |

**A 419 asks first.** The form calls the session check, `GET /session?as=<id>&in=<workspace id>` (session-ui, in the `web` group and behind `kit.routes.session-ui`'s middleware but never its prefix, throttled, no `auth`, never cached), with the ids of the person and workspace its page was rendered for, from session-ui's `pageSession` share (`{ user, workspace, path }`: the ids are null for a guest or a personal page, which sends no `in`). The form asks at the share's `path`, never a path of its own: `kit.routes.session-ui.check_path` moves it (default `/session`; an absolute path of plain segments). A host route at that path stops the boot with a message naming `check_path`, so a host that already serves `/session` sets another. A host catch-all registered before the kit's routes that answers it first only logs a warning naming `check_path`; the form then reads the host's page as an unknown answer (below). `/kit/session`, the path before 0.187, still answers the same for one release, for a tab opened before the upgrade, and goes in the next. Like every kit prop, `pageSession` yields to a host's share of the same name, and the guard then fails open (no ids sent, a 419 asks nothing), so a host must not share its own `pageSession`. For this release session-ui also shares the same ids as `kitSession`, the name before 0.187, for a tab still on the old client. It answers `{ "signed_in": true|false, "workspace_matches": true|false, "guest": true|false }` and sets a fresh `XSRF-TOKEN` cookie. `signed_in` is true only when the session's user is that person and, given `in`, the session's workspace (as a short-form page resolves it: the remembered one, else the person's only one) is that workspace. `workspace_matches` is false only when that person is signed in somewhere else, or nowhere: a remember-me cookie that restarted the session remembers no workspace. Then the form shows `switched` and never retries, so the save can't land in whichever workspace the session falls back to. Otherwise it is true, so it never says anything about someone else's session (`guest` says only whether anyone is signed in, never who); it never says who is signed in, or where. Still signed in as them (the token rotated, or a remember-me cookie restarted the session), the form sends the same save again once on its own, with the new token, and no failure shows. A second 419 stops there. Signed out, or signed in as someone else in another tab, the `expired` line shows with a **Sign in** link (the shell's sign-in address, else `/login`) that opens in a new tab, so the form stays and nothing is saved as the other person; Try again asks the session check again and saves only once it answers signed in. Save is disabled while the form asks, and a submit that gets through meanwhile (a script, an app's own button) is the save: the retry is dropped. A second submit the bar swallows while a save is still out (a double click on an app's own button) is no submit at all: it neither drops the retry nor lets the retry's own 419 retry again. A retry the browser refuses to submit (a required field emptied meanwhile), or the bar swallows because Save is blocked at that moment, shows the `expired` line. A page drawn for a guest (a public form: `pageSession` with `user` null) has no one to sign back in, so it asks the session check with no `as`, and `guest` is true while no one is signed in in this browser. Still a guest, the form sends the same save again once with the new token. Someone signed in since (in another tab), the line is `switched` ("You signed in in another tab, so this wasn't saved. Reload the page, then save again.") and the save is not retried. A guest page sends no `X-Page-User`, so the server doesn't compare it: a sign-in that lands between the check and the retry is not caught, nor, in a browser that sends `Sec-Fetch-Site`, a guest page's first save after a sign-in elsewhere. A second 419 shows `expired` with "This page expired. Your changes are kept, so save again." and no Sign in link. A guest page's 419 is a CSRF mismatch: it shows only in a browser that sends no `Sec-Fetch-Site` (older Safari), since only signed-in routes turn `auth`'s redirect into a 419. **An unknown answer is never a sign-out.** A host with session-ui's routes off shares the check's `path` as null, and a host without session-ui shares no `pageSession`, so a 419 there asks nothing; a check answered with a 404, a host's HTML page, no response, or JSON without `signed_in` (or `guest` on a guest page) can't say either. Each is unknown: the form sends nothing on its own, keeps the input and shows `expired` with "This page expired. Your changes are kept, so save again.", Try again and no Sign in. Try again asks again (where there is a check) and sends the save unless the check now refuses it. A guest page with a check sends only once the check says it is still a guest: it sends no `X-Page-User`, so nothing on the server would stop its save going as someone who signed in since, and while the check still can't answer the line stays. Only a host with no check to ask (routes off, no session-ui) sends on Try again without an answer. Before 0.187 an unknown answer read as signed out: the line linked to sign in and Try again sent nothing, so a reload, which lost the input, was the only way out. A full-page (non-Inertia) form still gets the error page. A save after the session ended is a 419 too, from any current browser: Laravel 13's CSRF check passes a request with `Sec-Fetch-Site: same-origin` before it reads the token, so the visit reaches `auth`, and core answers an `AuthenticationException` on an Inertia visit other than GET or HEAD that wants a page (not JSON) with the same 419 page instead of sign-in's redirect, which would swap the page and lose the form. A GET, a full-page form post and a JSON request keep `auth`'s redirect or 401.

An `offline` failure's Try again stays disabled while the browser says it is offline and turns on with the `online` event. A retry is never automatic: a request that failed on the network may already have been written, so a retried create can make a second record. Give a create that may be retried an idempotency key (a hidden `intent_key` the server records, as the settings pages send), so a second arrival is a no-op.

**A page drawn for someone or somewhere else is refused.** One browser shares one session across its tabs, so a page can outlive the person or workspace it was drawn for: signing in as someone else in another tab, or opening another workspace there (a short-form page, `/settings/general`, means the session's workspace). `applyFormDefaults()` also installs `sendPageIdentity()`: every same-origin request through Inertia's HTTP client that isn't a GET, HEAD or OPTIONS (router visits, so `<Form>`, `useForm` and a host's own `router.post`, and `useHttp`, so `useSubmitForm` over `httpSubmit`) sends the page's `pageSession` (session-ui's share, `{ user, workspace, path }`) as `X-Page-User` and `X-Page-Workspace`, each left out when the page has none (a guest, a personal page). For one release the server also reads the names before 0.187, `X-Kit-Page-User` and `X-Kit-Page-Workspace`, from a tab opened before the upgrade, preferring the new name when a request sends both (an empty one counts as absent); the client sends only the new ones. A CORS or proxy allowlist that names request headers must let `X-Page-User` and `X-Page-Workspace` through, as it did the old names. The server refuses a mismatch with a 409 before anything is written: session-ui's `MatchPageUser` (in `web`) for the person, `ResolveWorkspace` for the workspace, after its membership check. An Inertia visit gets the error page with `code` `session_changed` or `workspace_changed` in its props; a JSON caller gets `{ "message": "…", "code": "…" }` (tests/fixtures/stale-page-409.json). A kit form shows `session_changed` as `expired` (its session check answers false for the other person, so it never retries) and `workspace_changed` as `switched`; useSubmitForm shows the same two messages as `_form`. The headers guard only against a stale tab of the person's own browser, never against a forged request: the client sets them, so a request can carry any ids, or none, and who may do what is still decided by the session, CSRF and each operation. A request without the headers is not checked: an app's own `fetch` in a useSubmitForm handler sends them itself, `fetch(url, { method: 'PUT', headers: { ...kitPageHeaders(), … } })`. With no one signed in, the person isn't compared: `auth` answers, a 419 for an Inertia write. Sign out (Fortify's `logout`) from a stale tab is refused the same way, so it never signs the other person out, with its own message: "This tab belongs to another sign-in, so it didn't sign anyone out. Reload the page." A host's own error page (`Registry::errorPages()`) gets the code as its first argument; a page that doesn't pass it on shows the 409 as `unavailable`, with its message.

The messages are `SAVE_FAILURE_MESSAGES` (`expired`, `pageExpired`, `switched`, `signedInSince`, `server`, `offline`, `dropped`, and `guestExpired`, a deprecated alias of `pageExpired` for this release), and `SaveFailure` (`{ kind, message, signIn? }`) is the type; `signIn` is set only when the line links to sign in. Nothing to do in an app whose entry calls `bridgeInertiaUIToasts()` or `applyFormDefaults()`; an entry that calls neither calls `keepFormsOnFailure()` once, before `createInertiaApp()`.
