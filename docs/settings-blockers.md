# Settings blockers and suggestions

One definition on the kit's existing setup rows (`Registry::setupRow`) says what a missing setting stops, who may fix it and how. The same row then shows in
Settings → Setup, on the dashboard's setup banner, and wherever the app's work needs it, with an inline fix.

## Registering a fix

```php
$registry->setupRow('Mail', 'mail.key', fn () => SetupRow::of('Sending key', $key ? 'ok' : 'missing', 'No sending key.', 'Mail stops until a key is added.', SetupRow::link('Open settings', 'settings/email')), 'workspace')
    ->fix('mail.key', 'Add a key', 'Settings/Email/Key/Page', fn (Workspace $w): array => ['action' => WorkspaceUrl::to($w, 'settings/email'), 'key' => null], 'settings.write');
```

`->fix(string $key, string $label, ?string $form, ?callable $props, string $ability, string $level = 'blocker')`:

- `label` is a verb per setting: "Add a key", "Verify the domain", never "Fix" or "Settings".
- `form` is an Inertia page that renders the section's fields inside the kit's `<Modal>` (its `title` prop, a description, and `:submit` with the section's save action, which gives it Cancel and Save), like People's modals. Null makes a link-only fix: its button goes to the row's link, and it has no separate "Open settings" (`link` is null), since the fix already is the link.
- `props` is `fn (Workspace $w): array`, built per request inside the workspace, never at registration. Include `action`, the section's save URL.
  To type the form, return a `SettingFixViewModel` (`Tey\Kit\Features\Settings\ViewModels`) instead: extend it with `#[TypeScript]` and the form's own props, override `action()`, and the page writes `defineProps<WorkingDaysFixViewModel>()`. The kit sets its `title` (the label) and `return` (the page to go back to), so the generated type has both: `fn (Workspace $w) => new WorkingDaysFixViewModel($w)`.
- `ability` is who may fix it, checked inside the workspace on the principal's own grant.
- `level` is `blocker` or `suggestion` (below).

## Showing it where work needs it

```php
'blockers' => Blockers::for(['mail.key'], $principal),
'suggestions' => Suggestions::for(['brand.logo'], $principal),
```

Both run only the rows named, in the current workspace, and return the rows that are not `ok` or `na` now, keyed by key. `Blockers::for` also leaves out `info` rows, since they never stop work; `Suggestions::for` keeps them ("Assumed Mon–Fri until you confirm"). Put them in the page's ViewModel data so the MCP read of
the same page carries them too (there is no write tool for them). Each item is `{key, detail, state, level, dismissible, fix, link, who, dismiss}`: `fix` and
`link` are kit Action descriptors only for someone with the ability; otherwise `who` says "An owner or admin can set this up in Settings → X". Suggestions also
leave out what this person dismissed.

```vue
<SettingBlockers :items="{ ...blockers, ...suggestions }" />
<!-- or one at a time -->
<SettingBlocker :blocker="blockers['mail.key']" />
<SettingSuggestion :suggestion="suggestions['brand.logo']" />
```

**The form's name.** Inertia's modal resolves a page component, so the form must be a page your app's page glob finds (with the template's `pages/**/Page.vue`, name it `Settings/Email/Key/Page`, not a `Partials/` file). The fix route renders it as the modal itself, so the page must draw `<Modal>`; a frameless form would append below the page with no dialog.

**A page's own wording.** `<SettingBlocker :blocker detail="…">` and `<SettingSuggestion :suggestion detail="…">` take an optional `detail` that replaces the row's text on that page, to say what it means there ("Replies use your templates. Set up Agent Integration to draft each one from the customer's email."). The row's text stays the default everywhere else.

**Email sending's reply-to.** The kit ships one fix form: `Workspace/Settings/Email/ReplyTo/Page` (published with settings) with its props builder:

```php
->fix('messaging.replies', 'Set a reply-to address', 'Workspace/Settings/Email/ReplyTo/Page', [MailIdentityController::class, 'replyToFix'], 'settings.write')
```

It saves through Settings → Email sending's own PUT, with the rest of the identity as stored and the same version check, and returns to the page.

**Breadcrumb tests.** The fix route's controller is `SettingFixModalController`, so an app test that skips modal routes by a `ModalController` action name skips it too.

## The fix modal and returning

`GET /@{workspace}/settings/fix/{key}` renders the fix's form in a server-driven modal (inertiaui, like People's modals) over the page the person came from,
with its props, `title`, `action` and `return` (that page, same-origin only; else Settings → Setup). It is 404 for an unknown key or a row without a form fix and
403 when the ability is refused. The form posts `return` with its fields; the section's save sends the person back there:

```php
return redirect(FixReturn::to($request, WorkspaceUrl::to($workspace, 'settings/email', 'settings')));
```

`FixReturn::to` accepts the `return` input only when `SafeRedirect::sameOrigin` does, and falls back to the section's normal redirect.

`DELETE /@{workspace}/settings/suggestions/{key}` dismisses a suggestion for this person in this workspace (`user_state`
`settings.suggestion.dismissed.<key>`). A blocker cannot be dismissed (404). Dismissing never touches the setup banner.

## Patterns

### The slim, dismissible setup banner

- One line: "N of M set up · next: <step>".
- Dismiss directly left of Continue setup; the main action last. Never a lone text link on the far edge.
- It counts the person's own steps (and the workspace's for those who manage its settings).
- Dismiss is per person per workspace.
- After a dismiss it returns only as an alert, when something that stops real work breaks: a blocker-level row starts failing. The alert carries that fix's
  verb when the person may use it.
- Gated on `dashboard.read`; the workspace's steps and failing rows count on `settings.write` on the principal's own grant.

### Blocker or suggestion

- A **blocker** means work stops. It is an alert (`<SettingBlocker>`), with a verb button, and it can bring the dashboard banner back. It is never dismissible:
  it goes when the setting is fixed.
- A **suggestion** means work goes on, less well. It is a quiet muted line where it applies (`<SettingSuggestion>`), never an alert, with the verb for owners
  and admins and Dismiss for everyone (per person, per key). It shows only while it can help and never brings the banner back.

### A verb per fix button

Each fix button names what it does to that setting: "Add a key", "Verify the domain", "Add a logo". Not "Fix", "Fix it" or "Go to settings".

### Where a suggestion shows

One quiet line under the control it affects (under the reply buttons, say), only before the person acts. Once they've acted, nothing shows.

### Dismiss placement and feedback

Dismiss sits directly left of the main action, both on the right, the main action last. Never leave a lone text link on the far edge. A toast confirms a dismiss and says where the item still lives (Settings → Setup, or the welcome steps for the setup banner).

### Who can fix

Only people with the fix's ability (the write grant) see the verb button. Everyone else sees the same line without it, plus who can fix it.

### Labels and confirms

Action labels stay short: at most 24 characters or 4 words. A destructive confirm says what can't be undone. tey/standards v0.23.0 reports both as advisory.
