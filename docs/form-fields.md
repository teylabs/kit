# Field errors and the FormActions bar

## Which form: `<Form>`, `useForm` or `useSubmitForm`

A FormCard is always the frame. Never wrap one in a hand-written `<form @submit.prevent>`: standards' `form.frame` reads that as hand-rolled. Pick the form by what the page needs:

| The page | Write | The `<form>` is |
| --- | --- | --- |
| Posts its fields as typed and needs none of their values in script | `<Form action method>` around `<FormCard>` | Inertia's `<Form>` |
| Needs the form's state in script: a value it reads or sets, a field it clears in `onFinish`, a `transform` | `<FormCard :form="form" @submit="form.post(url, options)">` over `useForm()` | the FormCard |
| Saves to an allowed non-Inertia target ([docs/submit-form.md](submit-form.md)) | `<FormCard :form="form">` over `useSubmitForm()` | the FormCard |

Each way, the FormCard handles Enter and Save, sends one save for a double click or a repeated Enter (through your own `#submit` button too), keeps the form and says why when a save fails with a 500, another error page or no connection ([docs/submit-form.md › A save that fails](submit-form.md#a-save-that-fails-keepformsonfailure)), shows processing on Save, puts errors in FormActions and in each Field with a `name`, moves focus to the first invalid field after a refused save, and guards a dirty leave.

### `<Form>`

```vue
<Form action="/settings/document" method="post" :reset-on-error="['secret']">
    <FormCard title="Document">
        <Field id="document" name="document" label="Document"><FileInput id="document" name="document" dropzone accept="text/plain" label="Document" /></Field>
        <Field id="secret" name="secret" label="Signing secret"><PasswordInput id="secret" name="secret" secret /></Field>
    </FormCard>
</Form>
```

A FileInput posts its file as multipart, picked or dropped: the dropzone puts a dropped or pasted file in the native input. A PasswordInput listed in `reset-on-error` is empty after a refused save.

With `dropzone`, the zone is the control a keyboard or screen reader reaches, so it carries what the native input would: it's named by the Field's label and the prompt ("Document, Drop, paste or browse", or a caller's `aria-labelledby`), described by the Field's description and error (plus any `aria-describedby` you pass), and `aria-invalid` with a destructive border while the Field has an error or `invalid` is set. `accept` reads as the browser's picker does: `.md` matches the file's name, so a `.md` the browser reports with no type, or a `.csv` reported as `application/vnd.ms-excel`, is taken; `image/*` takes any `image/` type; anything else is the exact MIME type. With no `accept` any file is taken, as the native input does. Without `dropzone`, the native picker merges your `class` with its own (tailwind-merge), so a `file:` class you pass wins, and its button keeps an `--input` edge, so it stays visible on a muted card in light and dark.

### `useForm` with `@submit`

Given a `useForm()` as `form` and a `@submit` handler, with no `<Form>` around it, FormCard renders the `<form novalidate>` itself. Enter and Save call the handler with the submit event (its default already prevented). The handler makes the visit, so its options stay in the page:

```vue
<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { Field, FileInput, FormCard, Input, PasswordInput } from '@kit/ui';

const upload = useForm<{ title: string; document: File | null }>({ title: '', document: null });
const signing = useForm({ secret: '' });
</script>

<template>
    <FormCard :form="upload" title="Document" submit-label="Upload" busy-label="Uploading…" @submit="upload.post('/documents', { onSuccess: () => upload.reset() })">
        <Field id="title" name="title" label="Title"><Input id="title" v-model="upload.title" name="title" /></Field>
        <Field id="document" name="document" label="Document"><FileInput id="document" v-model="upload.document" name="document" dropzone accept="text/plain" label="Document" /></Field>
    </FormCard>
    <!-- Write-only: cleared after every attempt, saved or refused. -->
    <FormCard :form="signing" title="Signing secret" @submit="signing.put('/settings/secret', { onFinish: () => signing.reset('secret') })">
        <Field id="secret" name="secret" label="Secret"><PasswordInput id="secret" v-model="signing.secret" name="secret" secret /></Field>
    </FormCard>
</template>
```

useForm sends a form holding a `File` as multipart. The Fields need no `error`: inside a FormCard that owns its form, a Field with a `name` reads `form.errors[name]`, as it does inside `<Form>`. The handler is the opt-in: a FormCard given a `useForm()` and no `@submit` stays a `<section>`, as before.

Why a handler and not `action` and `method` props: a useSubmitForm carries its own save, and a useForm's save is the visit plus its options (`onFinish`, `onSuccess`, `forceFormData`, `preserveScroll`). An `action` and `method` pair would need an options prop beside it, so the card would wrap Inertia's visit API.

### `useSubmitForm`

`<FormCard :form="form">` with no handler: Enter and Save call `form.submit()`. See [docs/submit-form.md](submit-form.md).

## A Field's error, by name

`<Field name="…">` shows the error for `name` from the enclosing Inertia `<Form>` (`errors[name]`), or from the `form` of a FormCard that owns it (a `useForm()` with `@submit`, or a `useSubmitForm()`); `error` passes one explicitly and wins. Laravel keys a nested field's error with dots (`items.0.name`), while a native control posts a bracket path (`items[0][name]`). A Field finds the error whichever way either is written:

| `name` | Finds |
| --- | --- |
| `title` | `errors.title` |
| `items[0][name]` | `errors['items.0.name']` or `errors['items[0][name]']` |
| `items[0].name` | the same |
| `items.0.name` | the same |

An exact key wins. Nothing else about a Field changes: the same markup, label, description and error, and the control is still described by the error and `aria-invalid` while there is one.

### In a Repeater row

Inside a Repeater row, a Field named under that row (with the row slot's `name('amount')`, which is `lines[1][amount]` today) reads the row's own errors: the form's, re-keyed from the row's place when the server answered to its current place. Move or remove a row and each error stays with the row it belongs to, not with the position.

```vue
<Repeater name="lines" :rows="lines" :template="{ amount: '' }" item-label="Line" add-label="Add line" label="Lines">
    <template #row="{ row, name }">
        <Field :id="`amount-${row.id}`" :name="name('amount')" label="Amount">
            <Input :id="`amount-${row.id}`" :name="name('amount')" :model-value="row.amount" />
        </Field>
    </template>
</Repeater>
```

You no longer pass `errors[name('amount')]` to the Field yourself. A Field in a row named outside the row (`title`) reads the form's errors, as anywhere else. `fieldError(errors, name)` is the lookup, in `Form/repeaterState.ts`.

### The list's own error

Laravel puts an error about the list as a whole under the list's own key: "The shares must add up to 100%." on `fee_instalments`, beside `fee_instalments.1.share` for one row. A Repeater shows the form's error for its `name` (or the outer row's, for a nested Repeater), or `error` when you pass one, which wins: an empty `error` shows none. It's the kit `FormError` line under the rows, above the Add button, with `role="alert"`.

The Repeater is a group, named by `label` ("Instalments") when you pass one; inside a FormFieldset, whose legend already names the list, leave it out. It is never named by `add-label`, which names the button. While the list has an error, the group is described by that line and is `aria-invalid`, and it claims its `name` the way a Field does, so FormActions doesn't repeat the error on its form error line. The rows' own errors are unchanged: each row still shows "N problems in Item 2" and its Fields their own errors.

A `FormFieldset` takes `error` too, for a group's error that belongs to no single field in it. It's the fieldset's last line, and the fieldset is described by its description and the error and is `aria-invalid` while it shows. It reads nothing from the form by itself.

```vue
<Repeater name="fee_instalments" :rows="instalments" :template="{ share: '' }" item-label="Instalment" add-label="Add instalment" label="Instalments">…</Repeater>
<FormFieldset title="Reminders" :error="form.errors.reminders">…</FormFieldset>
```

## FormActions density

`FormActions` is the bar at a form's foot: a top border, 24px side padding and 12px above and below, with a 12px gap. That stays the default. `density="compact"` is the bar inside something small that already has its own edge and padding, such as a comment composer or a card's footer row: no border or padding of its own and an 8px gap. Status, Cancel, the submit button, the leave guard and the submit gate are the same.

Cancel (without `cancel-url`) resets the form, clears its errors and emits `cancel`, every time: on an untouched form too, where Inertia's `<Form>` fires no `reset` of its own, the bar fires the form's `reset` event itself. Close an inline form on `@cancel` (FormActions or FormCard) or on the form's `@reset`; either fires once per press.

```vue
<FormActions density="compact" :sticky="false" :cancel="false" submit-label="Post" />
```

A compact bar is usually not sticky: pass `:sticky="false"` when it sits in a small box. It carries `data-density="compact"`.

## Inside an Inertia Form: what the bar adds, and turning it off

Inside Inertia's `<Form>` (or over a `useForm()`), the bar does two things a page may already do itself:

- **It repeats an error no field claims** on its form error line ([below](#the-form-error-line)). A form that lists its errors itself turns the line off with an empty slot: `<FormActions><template #form-error /></FormActions>`.
- **Its screen-reader status says "Unsaved changes"** while the form is dirty, in a polite live region beside the visible status. `dirty-label=""` turns both off; any other text replaces it.

## A bar without a form: `layout-only`

A form that isn't Inertia's, such as a passkey ceremony or a script that posts itself, can still use the bar's layout: `<FormActions layout-only>`. It draws the bar (status, Cancel, Save and the slots, sticky or compact as usual) with no submit gate, so nothing on the page holds or disables Save and the form's own submit is never swallowed, no leave guard, and no "needs a form" warning. Pass a `form` and the status, Cancel and the form error line read it as usual. Drive the busy look yourself through the `#submit` or `#status` slot. Without `layout-only`, a bar with no form still logs that it needs one.

```vue
<form @submit.prevent="ceremony.start()">
    <FormActions layout-only :cancel="false" submit-label="Add passkey" />
</form>
```

## The form error line

Some errors name no field the person can see: `_form` (a refusal with no field), a stale `lock_version` or `version`, or a key the server checks that has no control on the form, such as `venue_id`. Without a home they showed nowhere, so the save just looked broken. `FormActions` now shows one such error on a line of its own above the buttons: a [`FormError`](#formerror), `role="alert"` and `data-form-error`.

- It shows the first of the `form-error-keys` errors, in their order. The default is `['_form', 'lock_version', 'version']`.
- Otherwise it shows the first error that no field on the form claims. A kit `Field` with a `name` claims it: the Field renders `data-field-name`, and FormActions reads those inside the closest `<form>` (a bracket name such as `items[0][name]` claims Laravel's `items.0.name`). Another element can claim a name with the same attribute.
- With an explicit `:error` and no `name`, a Field claims nothing, so give it the `name` too: `<Field id="title" name="title" label="Title" :error="form.errors.title">`.
- While the line shows, the bar leaves out its errors status (`errors-label`, "There are errors in your submission."), so a stale save shows one red message, not two. Field errors alone still show the status.

`FormCard` passes `form-error-keys` and the `form-error` slot through. The slot replaces the whole line and gets `{ message, key }`; it owns its own `role="alert"`. An empty slot turns the line off, for a form that lists its errors itself, as CommentForm does:

```vue
<FormActions :form-error-keys="['_form', 'stale']">
    <template #form-error="{ message }"><Alert variant="danger" live="alert">{{ message }}</Alert></template>
</FormActions>
```

## FormError

`FormError` is one line of text for an error that belongs to no input: a stale save's `lock_version` outside a FormActions bar, a row action's refusal, a refund that failed. It is the same line FormActions draws: `text-destructive-text` at `text-sm`, `role="alert"` so a screen reader announces it when it appears, and `data-form-error`. The text is `message` or the default slot. While both are empty it renders nothing, so it can stay in the template:

```vue
<FormError :message="form.errors.lock_version" />
<FormError :message="refundError" />
<FormError v-if="failed">Couldn't archive <strong>{{ row.name }}</strong>: it has open bookings.</FormError>
```

It wraps rather than cutting the message off, and adds no margin; place it with the parent's gap or a class.

Which one to use for a red message (standards' `ui.hand-error` flags a hand-rolled `<p class="text-destructive">` showing `errors.*`):

- The error is about one control: put the control in `Field` with `:error` (and `name`), which shows it under the control and links it with `aria-describedby`.
- It belongs to no input, and one line says it: `FormError`.
- It needs a title, more than a sentence, or an action such as Reload: an `Alert` with `variant="danger"`.

## Choosing a select: InputSelect or Select

`InputSelect` is the default for a choice in a form. Reach for the plain `Select` only when every answer below points to it; this is a judgement call, and no check fails on either.

Ask at build time:

1. **Does the list come from data, or can it grow?** (records, users, tags, anything a person or a seeder adds to) → `InputSelect`. It turns search on past 8 options and takes `filter="remote"`.
2. **Will anyone need to search it?** → `InputSelect`.
3. **Is the field optional, or must the person be able to clear it?** → `InputSelect` with `clearable`. A plain `Select` has no clear control: once chosen, the only way back is an option for "none".
4. **Does "no choice" need its own label** ("Any scope", "No team")? → `InputSelect`, with the label as its `placeholder` and `clearable`. A plain `Select` can carry an option whose value is `''`, and shows its label (fixed in v0.39.3), but nothing tells the reader it means "none".

A plain `Select` is right for a short, fixed list the code owns (a handful of enum cases that never change at runtime), that always holds a value, needs no search and has no "none" choice: a status on a dense settings row, a unit beside a number, a role picked from three. A choice that changes what a page shows (a sort order, a view) is neither: use `InlineDropdown`.

## InputSelect: select-only or searchable

A short fixed list is never typeable. `searchable` left unset is off for up to 8 local options (`SEARCH_THRESHOLD` in `inputSelect.ts`) and on above that and for `filter="remote"`; pass it to override. A select that is not searchable is a select-only combobox that reads as a button: a pointer cursor, no text caret or selection, and no on-screen keyboard (`inputmode="none"`, `data-select-only`). Only a searchable select shows a text cursor. For a choice that changes what a page shows (a sort order, a view), use `InlineDropdown` (docs/inline-dropdown.md) rather than a bordered field. The browser job (`?inline-dropdown`) reads both kinds: the select-only field's cursor, caret and `inputmode`, typing into it changing nothing, and the searchable one's text cursor.

## InputSelect: its own value

`InputSelect` keeps its own value (`defineModel`, as `InputCheckbox`). With `v-model` it follows the parent both ways. Bound one way (`:model-value` with no listener), or not at all, a choice still shows and posts under `name`, and a new value from the parent still replaces it. A form's reset (Cancel on a kit form, or a native `reset`) returns it to the value its parent last gave it, not to a person's choice, as `InputNumber` returns to its `defaultValue`. Bind `v-model` whenever the page reads the choice back; the browser job (`?select-state`) covers the one-way case.

The empty choice is the `placeholder`, not an option. A model of `''` counts as no value: the placeholder shows and `clearable` offers no Clear. An option whose value is `''` is left out of the list (Reka refuses it), and in development the console names the field and the option; use `placeholder` and `clearable` instead.

## Nullable columns: v-model may hold null

`Input`, `Textarea`, `InputDate`, `InputCalendarDate` and `InputDateRange` take a model of `null`, so a record's nullable column binds with plain `v-model`, without handing `null` over as `undefined` and writing the emit back by hand:

```vue
<Input id="reference" v-model="form.reference" />
<Textarea id="notes" v-model="form.notes" />
<InputDate name="issue_date" label="Issue date" v-model="form.issue_date" />
<InputDateRange name="period" label="Period" v-model="form.period" />
```

A `null` model shows an empty control and stays `null` until the person edits it: mounting, focus, blur, a form reset and a new value from the server emit nothing. An edit emits what the control holds, never `null`: the text (a typed number included, as a string), a date or `''`, or `{ start, end }` with `''` for an empty end. A Textarea's `defaultValue` fills only an unbound Textarea, never a `null` one. `InputDateRange`'s model is `NullableDateRange | null` (either end may be `null`); its `defaultValue` stays a `DateRange`. Without `v-model` these controls behave as before. The app's own base input (shadcn-vue's `ui/input`, typed `string | number`) never sees `null`: `Input` hands it `''`, so an app's existing copy type-checks unchanged.

## Textarea: v-model, one way or unbound

Bind `Textarea` with `v-model` (or `:model-value` with `@update:model-value`) whenever the page reads the text back. Bound one way (`:model-value` with no update listener, saved on `@change`, say), it keeps its own text, as `InputSelect` above does: a re-render with the same model (an error flag appearing) leaves the person's typing in place, and a new value from the parent replaces it. v0.117.0 to v0.120.0 put the old model back on that re-render and lost the typed text; v0.120.1 fixes it.

On an Inertia `<Form>` page that posts by name, it can stay unbound:

```vue
<Textarea name="notes" :default-value="page.notes ?? ''" />
```

It is uncontrolled and keeps the person's text across re-renders.

## SlotField: a booking's time on a slice of the day

`<SlotField>` shows a few hours of one room's day around a booking. The booking is a block the person drags (From) or stretches by its right edge (For), on the step, with the room's taken time hatched. It is two-way bound to the form's own From and For fields: moving the block changes them, and typing in them moves the block.

```vue
<Field id="slot" label="When" name="from">
    <SlotField v-model:from="form.from" v-model:for="form.minutes" day-starts="08:00" day-ends="20:00" :step-minutes="15" :taken="taken" :blocked="blocked" :max-minutes="240" />
</Field>
```

- `from` is an `'HH:mm'` string and `for` is a duration in minutes, a number or a numeric string such as `'90'`, so a plain text input binds to it with no computed in between. SlotField writes `for` back as the type it holds: a string model gets `'105'`, a number model `105`. A string that isn't a number (`''`, `'abc'`) counts as no length: the block shows the shortest length, nothing reads NaN, and the field keeps what was typed until the block is moved or resized. `day-starts`, `day-ends`, `taken` and `blocked` (`{ start, end, label? }`) are `'HH:mm'` too, all in the location's wall clock. Labels follow the viewer's 12- or 24-hour clock.
- `hours` (6 by default) is how wide the view is: two hours before From, the rest after, kept inside the day. It stays put while the block is in view and follows it when it leaves.
- `step-minutes` (15), `min-minutes` (one step) and `max-minutes` (the whole day) bound every drag, resize and key.
- From the keyboard, ← and → step From, and Shift+← and Shift+→ step For.
- The block's time ("5:15 PM – 5:30 PM") sits on its own line under the lane, under the block and inside the lane's edges, so a short block on a phone never cuts it off. The block's `aria-valuetext` reads the same time. The hint under it ("Drag it or its right edge. ← → move it, Shift resizes.") is one line at 390px and describes the block.
- A block over taken or blocked time turns red, is `aria-invalid`, and says what it clashes with ("Clashes with Team sync, 10:00 AM – 11:00 AM."). The server still decides on save.
- Inside a Field, the Field's label names it and its error marks it invalid, as for every Kit/Form control. Outside one, pass `label`. `disabled` stops every change.

Hooks: `data-slot-field`, `data-slot-field-lane`, `data-slot-field-block`, `data-slot-field-resize`, `data-slot-field-taken`, `data-slot-field-time`, `data-slot-field-hint`, `data-slot-field-clash` (while it clashes).

## Coverage

- **Nullable models (vue-tsc, `typecheck/fixtures/NullableModels.vue`, with `@/components/ui/input` resolved to the starter kit's real Input in `typecheck/host`; browser, `?nullable-models`):** each control binds to a `string | null`, `number | null` or `NullableDateRange | null` model; in Chromium a stored null shows empty and stays null through mount, focus, blur and a form reset, an edit writes the text, `YYYY-MM-DD` or `{ start, end }`, emptying an edited Input writes `''`, and a server value replaces a null and back without the field rewriting it; axe with contrast.
- **Textarea bound one way (browser, `?textarea`):** a Textarea with `:model-value` saved on `@change`, and one bound to `null` with a `defaultValue`, are typed into and blurred; the change flags them invalid and they re-render with the old model, keeping the typed text. The `null` one starts empty. Fails on v0.120.0.
- **Node:** `tests/js/number.test.mjs` covers `fieldError`: bracket, mixed and dot names against dot-keyed and bracket-keyed errors, another field of the same row, an index that is a prefix of another (`2` and `20`) and an exact key winning.
- **Browser (`?field-paths`):** Fields named `title`, `contacts[0][email]`, `contacts[0].email` and `contacts.1.name` show Laravel's dot-path errors, are `aria-invalid` and described by the error; a Field with no error is described by its description only; the default Field's classes are unchanged. A Repeater row's error shows on its row's Field and follows the row when it moves up. The default FormActions bar keeps its border, padding and gap; the compact bar has none of its own and an 8px gap. axe with contrast, light and dark.
- **Browser (`?repeater-error`):** a Repeater's list error from the form, and one passed as `error` in the table layout, is the FormError line under the rows, describing the list's group, which is `aria-invalid`; FormActions doesn't repeat it, and the row's own errors stay on its row. A Repeater without an error stays valid. A FormFieldset's `error` is its last line and describes it beside its description. axe with contrast, light and dark, 1280 and 390px.
- **Browser (`?form-error`, light and dark, 1280 and 390px):** each named Field carries `data-field-name`; a FormCard over useSubmitForm shows `lock_version` and then `_form` (before `version`) on one alert line, nothing for errors its Fields claim (a dot key against a bracket name too), and an unclaimed `venue_id` once; a bare FormActions with `form-error-keys` `['stale']` renders its `form-error` slot with `{ message, key }` and no default line, and treats `_form` as unclaimed. The line sits above the buttons inside the bar; axe with contrast. Fails without the change.
- **Browser (`?layout-only`):** a FormActions with `layout-only` on a plain form: two clicks and an Enter right after them reach the form's handler three times, Save is not disabled after a press, no "needs a form" warning is logged and nothing asks before leaving; without `layout-only` the same form warns and disables Save right after a press.
- **Browser (`?bulk-drop`, light and dark):** a FileInput dropzone in a Field with a description and an error: the zone named by the label and the prompt, described by the Field's description and error and the caller's id, `aria-invalid` with the destructive border; a dropped `.md` with no type, a pasted `.csv` and a dropped `.webp` taken under `.md,.csv,image/*`, a `.exe` refused. The native picker on a muted card has a 1px `--input` edge, and a caller's `file:bg-primary` wins. `composer test:js` (`split-drop.test.mjs`) covers the accept rules.
- **Browser (`?slot-field`, light and dark, 1280 and 390px):** From and For bound both ways; ← and → step From and Shift with them steps For, within the day and `max-minutes`; a drag and a right-edge resize land on the step; typing in From moves the block and the view follows it; over taken or blocked time it is red, `aria-invalid` and described by the named clash; a Field's label names it and its error marks it invalid; axe with contrast. Fails on v0.132.0. `&text` binds For to a text input's string: `'90'` is 90 minutes, a step writes `'105'` back, and `'abc'` is the shortest block, never NaN, kept as typed. A 15-minute block beside blocked time and at the view's right end shows its whole time under the lane, inside it and clear of the taken labels. The hint is one line. Each in light and dark at 1280 and 390px with axe contrast; each fails on v0.135.0. vue-tsc (`typecheck/fixtures/SlotFieldFor.vue`): For binds a number or a string model, each written back as its own type, and not a boolean.
- **Not covered:** a host's real Inertia `<Form>` (the fixture provides the context Inertia does) and a screen-reader run.

## Secret fields (API keys, tokens)

Use `<PasswordInput secret />` for a value that is pasted in rather than remembered: an API key, a token or a webhook signing secret. It is a text field masked until shown, never `type="password"`, with `autocomplete="off"`, `data-1p-ignore`, `data-lpignore="true"` and `data-bwignore`, so browsers and password managers (1Password, LastPass, Bitwarden) neither fill a saved login into it nor offer to save it. That autofill is what made such a form show "Unsaved changes" on load. The toggle reads "Show value". Every kit field outside a credential mode opts out the same way, and only `credential="current-password"` or `"new-password"` makes a PasswordInput a real password field ([docs/password-managers.md](password-managers.md)).

A kit form is not marked unsaved when autofill leaves the loaded value, because `isDirty` compares against the defaults. It clears its unsaved state after a successful save. If your `onSuccess` calls `form.defaults(...)` itself, Inertia leaves the defaults to you.
