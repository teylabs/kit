# Changelog

## v0.138.3

Features affected: none (library components `Kit/Form/FormActions.vue`, `Kit/Form/FormCard.vue` and `Kit/Action/ButtonGroup.vue`; no resource pins change). No ViewModel changes shape.

### Fixed

- **Cancel on a kit form closes it whether or not anything changed.** FormActions' Cancel (and so FormCard's) reset the form, and a host closed the form on the form's `reset` event. Inertia's `<Form>` fires `reset` only when a field actually changed, so Cancel on an untouched form did nothing a host could see and the form stayed open ([L] Hubcommons, on its ConnectionCard credentials). Cancel now fires `reset` on the form itself when Inertia did not, and emits a new `cancel` event every time; FormCard passes `cancel` through. A changed form is reset as before and gets one `reset`, Inertia's own, not two. Cancel with `cancel-url` is still a link and emits nothing.
  Features affected: none
- **A hovered ButtonGroup segment keeps its contrast.** A hovered segment dropped to 70% opacity, which put a plain segment's label (the outline text colour) at 4.33:1 on white, under AA. A hovered segment now stays at full opacity and takes the outline wash (`bg-outline-wash`, the menu trigger's hover), in light and dark; a disabled segment takes no wash and stays dimmed. A host that relied on the dim to show hover now sees the wash instead.
  Features affected: none

Checked by the browser job. On the real Inertia `<Form>` (`leave.html?cancel`), Cancel closes an untouched and a changed form, one closed by the form's `reset` and one by FormCard's `cancel`, and a form that stays open counts one `reset` and one `cancel` per press and has its changed field back. On `?button-group`, now with a pair of plain-button segments, each hovered segment is at full opacity and passes axe's `color-contrast`, light and dark at 1280 and 390px (axe 4.11 cannot parse Chromium's `oklab()` with an exponent, so the test pins the hovered colours as the same rgba first). On v0.138.2 the Cancel test fails (the untouched form stays open), the light hover tests fail axe at 4.33:1, and the dark ones fail on the 70% opacity; axe alone passes the old dark hover, its dim label still above 4.5:1 there. Not covered: Hubcommons' own ConnectionCard page, and a host theme's own outline tokens.

## v0.138.2

Features affected: none (a library Blade component and the browser snapshots; no resource pins change). No ViewModel changes shape.

### Fixed

- **`<x-kit::pager>` keeps "Page N of M" centred on the first and last pages.** The nav was a flex row with `justify-between`, so with Older alone (the first page) or Newer alone (the last) the page sat off-centre, 34px left of it on a 1280px card ([L] Hubcommons, on kit 0.138.1). The nav is now a three-column grid, `grid-cols-[1fr_auto_1fr]`, whose two outer columns are equal and hold their place when a link is missing. Still Blade, no script. Its markup changes (the nav's classes, an empty first or middle column), so an app that styles `[data-kit-pager]` as a flex row should check it.
  Features affected: none

Checked by `composer test:blade` (the first page of a paginator renders an empty column before the page; a new `pager` snapshot holds the first, a middle and the last page) and the browser job (on that snapshot, light and dark at 1280 and 390px, the page's centre is within 1px of each pager's centre, with axe). On v0.138.1 the browser job fails: the first page's label is 34.1px left of centre at 1280px. Not covered: Hubcommons' own orders page.

## v0.138.1

Features affected: none (no resource pins change). Runtime: session-ui (Fortify's registration feature, its `fortify.limiters` and `fortify.middleware`, settled as the app boots; the `PageLayouts` binding). Library: the `Section` component. Docs: the GuestShell layout callback. No ViewModel changes shape.

Sign-in gaps [L] Ops found adopting session-ui's sign-in (0.137.0) beside a `config/fortify.php` of its own. The kit's Fortify defaults are skipped whole when an app has that file, so every key the file left out was Fortify's own: registration on and no rate limits. **Check `/register` and your sign-in limits after upgrading.** Two smaller fixes from Ops ride along (a host's `PageLayouts`, an empty `Section`).

### Fixed

- **Registration is off unless your own `config/fortify.php` lists it.** With a `config/fortify.php` that had no `features` key (only `middleware`, say), Fortify's default features applied and `GET /register` answered 200, with no `CreatesNewUsers` bound. Now Fortify's `registration` feature is on only when the app's own file lists `Features::registration()`; anywhere else session-ui drops it, so `/register` is a 404. An app that lists it keeps its sign-up page.
  Features affected: session-ui
- **Sign-in, two-factor and passkeys are rate limited.** `fortify.limiters` was null and nothing defined the `login` or `two-factor` limiter, so `POST /login` and `POST /two-factor-challenge` were unthrottled and a 6-digit code could be guessed without limit. An empty `fortify.limiters.login`, `two-factor` or `passkeys` now names the kit's limiter, defined as Fortify's install stub defines it: 5 a minute for sign-in (by email and address) and two-factor, 10 for passkeys (by credential and address); the 6th attempt is a 429. Two-factor is keyed by the person being challenged (`login.id`), as Fortify's stub keys it, and by the address when no sign-in is pending: the stub's empty key there is one bucket every client shares, so about 5 junk requests locked everyone out of two-factor ([L] Starter, after its Copilot review). A limiter name the app sets is kept, and so is its own `RateLimiter::for()` of the kit's names. An app whose tests sign in more than 5 times a minute with one email defines its own `login` limiter there.
  Features affected: session-ui
- **The sign-in pages send `X-Robots-Tag: noindex, nofollow`.** session-ui adds its `NoIndex` middleware to `fortify.middleware`; a response that already has an `X-Robots-Tag` (the app's own middleware) keeps it.
  Features affected: session-ui
- **One h1 on the auth pages.** Under Inertia v3 a layout gets the page's props, so the documented `name.startsWith('Auth/') ? GuestShell` drew the view model's title as the shell's h1 above the page's own ("Two-factor verification" twice). docs/public-shell.md and docs/public-site.md now route the auth pages to `[GuestShell, { title: undefined, description: undefined }]`. Change the same line in your `resources/js/app.ts`; an app already clearing the title is unaffected.
  Features affected: none
- **A host's own `PageLayouts` wins.** session-ui bound its `SessionUiPageLayouts` in `boot()`, so a `PageLayouts` a host bound in its provider's `register()` (its own trails) was silently replaced. session-ui now binds it with `bindIf()` in `register()`.
  Features affected: session-ui
- **No empty strip under a `Section` with nothing in it.** The library's `Section` drew its divider and an empty padded body under the header even with no content, as on Security's "Two-factor authentication is on" card at every width. With no default slot it is now the header alone. A library component, so it reaches apps without re-scaffolding; [the card at 390px](docs/shots/security/two-factor-on-390.png).
  Features affected: none

Checked by `composer test:sign-in-defaults` (a core, shell and session-ui host with no `config/fortify.php` and with one holding only `middleware`: `/register` is a 404 and posting it creates nothing, the 6th sign-in and the 6th two-factor code in a minute are 429s, 5 two-factor requests with no sign-in pending from one address leave another address unthrottled while the 6th from the first is a 429 (with Fortify's stub key the other address gets the 429), passkey sign-in is limited at 10 a minute, and `/login`, `/forgot-password`, `/two-factor-challenge` and a refused sign-in carry noindex; a host that lists registration, names its own login limiter, defines its own `two-factor` limiter and sends its own `X-Robots-Tag` keeps each) and the browser job (each of the seven auth pages in the documented GuestShell layout has one h1, the page's own, and both docs and the test build use that callback; Security with two-factor on, at 1280 and 390px, has its "is on" card as the header alone) and `composer test:host-boot` (a host provider's own `PageLayouts`, bound in `register()`, is the one resolved). On v0.138.0 the partial-config host answers `/register` with a 200, neither host refuses the 6th sign-in or two-factor code, the sign-in pages carry no `X-Robots-Tag`, the documented layout draws two h1s, a host's `PageLayouts` is replaced by session-ui's, and the "is on" card has a divider over a 66px empty strip. `composer test:home` signs one person in more than 5 times, so its host now defines its own `login` limiter. Not covered: Ops' own app, a cached config or route list on a real host, and a screen-reader run.

## v0.138.0

Features affected: none (library Blade components under `resources/views/components`, the browser snapshots and the adoption inventory; no resource pins change). No ViewModel changes shape.

Blade gaps [L] Hubcommons found moving its customer sign-in and orders page onto the no-JS components (its b94754d8, on kit 0.134.1).

### Added

- **`<x-kit::form-card>`: a `header-actions` slot**, beside the heading and outside the card's form, wrapping under the heading on a narrow screen. Hook: `data-kit-form-card-header-actions`.
- **`<x-kit::action-form>`: a form that is one button**, such as Sign out: `action`, `method` (post by default; put, patch and delete spoofed, get with no token), the CSRF token, and the button's `label` (or slot), `variant` and `full`. A page with it has no raw `<form>`, which `form.frame` reads as hand-rolled.
- **`<x-kit::guest-header>`: the guest lockup** over the card, as the Vue GuestShell draws it: a link home with the `logo` (and `logo-dark`), or the name's initial and the name. `name` defaults to `app.name`.
- **`<x-kit::pager>`: Newer and Older** around "Page 2 of 5", from a Laravel paginator or from URLs; nothing when there is one page.
- **Adoption:** `form.blade` counts the three new components; `form.frame` counts `<x-kit::form-card>` and `<x-kit::action-form>`; the `has-forms` fact counts the kit's Blade form tags, so an app whose only forms are the kit's isn't read as having none.

### Fixed

- **`<x-kit::button variant="outline">` sets its own `text-foreground`.** It inherited its container's colour, so in a card's muted footer it read as grey text in a box. Only `ghost` still takes its container's colour.

Checked by `composer test:blade` (a new orders snapshot: Sign out in the header actions as one POST form with the token, the lockup linking home, Newer `rel=prev` and Older `rel=next` around "Page 2 of 3"; the outline button alone sets `text-foreground`; a spoofed DELETE action form, a GET one with no token; logos per scheme; a paginator's first page, a simple paginator and a single page), the browser job's Blade test with JavaScript off (on the orders page the lockup and pager links, Sign out beside the heading at 1280px posting the token, the footer's outline button in the foreground colour; then light and dark at 1280 and 390px, every button 44px, no sideways scroll, axe with contrast), and `composer test:adoption-fixtures` (`blade-no-js-adopted`, now on the three components, reads adopted on `form.blade` and on `form.frame`). Each fails on v0.137.0: the components and the slot don't exist, the outline button has no text colour of its own, and that app reads n/a with no forms. Not covered: Hubcommons' own pages and a screen-reader run.

## v0.137.0

Features affected: none (no resource pins change). Runtime: session-ui (Security's routes on an auth-only host, the `RequireTwoFactor` middleware in `web`, `kit.two_factor.required`); workspace-ui loads its Security routes from the same definition, unchanged. No ViewModel changes shape.

Two-factor sign-in for an auth-only host ([L] Ops, moving off its Filament panel onto core, shell and session-ui with one operator and MFA required).

### Added

- **Security on an auth-only host.** session-ui now serves `/me/security` (the page, two-factor on, confirm and off, recovery codes, signed-in devices, passkeys) when workspace-ui isn't adopted, as its own root, behind `auth:web` (and `concierge.active` with workspaces). It is the same controllers, page and route name (`me.security`) that workspace-ui serves, from one definition (`SecurityRoutes`), so nothing is routed twice. Signing devices out no longer calls Concierge to cycle the remember-me token (it sets a new one itself, as Concierge did), so it works on a host without Concierge. The page is workspace-ui's stub: `php artisan kit:scaffold workspace-ui --only=resources/js/pages/Workspace/Account/Security`.
  Features affected: session-ui
- **`kit.two_factor.required`** (`KIT_TWO_FACTOR_REQUIRED`, off by default). On, session-ui's `RequireTwoFactor` middleware sends anyone signed in without a confirmed authenticator to Security first: a page visit redirects (a post with a 303) with the notice "Turn on two-factor authentication to continue.", and a JSON request gets a 403. Security's two-factor and recovery-code actions, signing out, switching account, password confirmation and Fortify's own two-factor and email routes still pass, so it can't loop. It fails closed on a value that isn't true or false (a `KIT_TWO_FACTOR_REQUIRED` that isn't a boolean reads as null, never as off), on Fortify's two-factor feature off, on a user model without `TwoFactorAuthenticatable`, and with no Security route.
  Features affected: session-ui

### Changed

- **workspace-ui's Security routes come from `SecurityRoutes`.** Same methods, paths, controllers, middleware and crumb (Account › Security) as in 0.136.0.
  Features affected: workspace-ui

Checked by `composer test:session-security` (new): on a core, shell and session-ui host, over HTTP, Security renders, enrolment asks for the password, confirmation takes the app's current code and shows eight recovery codes, and new codes replace them; with the setting on, an app page (plain, Inertia, post, JSON) and the welcome steps are held until the code is confirmed (a pending authenticator doesn't count, nor does a wrong code), then pass; signing out and switching account pass; off, nothing changes; `'yes'`, null and `KIT_TWO_FACTOR_REQUIRED=garbage` are refused; signing out other devices loads no Concierge class. `composer test:host-boot` checks that a workspace host's nine Security routes are as in 0.136.0, that an auth-only host has the same nine, and that neither routes a method and path twice. `composer test:auth-only` now expects the Security page. Each fails on v0.136.0, where `/me/security` is a 404 without workspace-ui and the setting does not exist. Not covered: a browser run of the page, and a consumer's own pages.

## v0.136.0

Features affected: none (library component `Kit/Form/SlotField.vue`; no resource pins change). No ViewModel changes shape.

SlotField gaps [L] Hubcommons found after replacing its SlotSlice with it.

### Changed

- **SlotField: `v-model:for` takes a numeric string as well as a number**, so a text For input binds to it directly with no wrapping computed. It writes back the type it holds: a string model gets `'105'`, a number model `105`. A string that isn't a number (`''`, `'abc'`) counts as no length, so the block shows the shortest length, nothing reads NaN, and the field keeps what was typed until the block moves or resizes. SlotField is now generic over `number | string`; a number model types as before.

### Fixed

- **SlotField: a short block's time is readable on a phone.** The time ("5:15 PM – 5:30 PM") moved out of the block onto its own line under the lane. It sits under the block and stays inside the lane at either end, so it is never cut off ("5:15…") or covered by a taken label. The block's `aria-valuetext` still reads the whole time. New hook: `data-slot-field-time`.
- **SlotField: the hint is one line at 390px**: "Drag it or its right edge. ← → move it, Shift resizes." It still describes the block through `aria-describedby`.

Checked in the browser job, each in light and dark at 1280 and 390px with axe contrast: `?slot-field&text` (`'90'` is 90 minutes and stays `'90'`, Shift+→ writes `'105'`, `'abc'` is the shortest block with no NaN and is kept until Shift+→ writes `'30'`); `&from=15:00&for=15` and `&from=19:45&for=15` (the whole time under the lane, inside it, under the block and clear of the taken labels, matching `aria-valuetext`); `?slot-field` (the hint one line and describing the block). And by `bin/typecheck-components.sh` (`SlotFieldFor.vue`: a number and a string model, and not a boolean). All fail on v0.135.0: `'90'` concatenates into "11:00 AM to 9:30 PM", there is no whole time to read, and the hint is two lines. Not covered: a host's own page and a screen-reader run.

## v0.135.0

Features affected: none (library component `Kit/Calendar/ResourceTimeline.vue` and its `resourceTimeline.ts`; the barrel adds `minutesOf` and `timeOf`, listed on adoption surface `calendar.timeline`; no resource pins change). No ViewModel changes shape.

### Fixed

- **ResourceTimeline: the click after a drop on another row is no longer swallowed** ([L] Hubcommons). A drag released over another row, whether the move went ahead, was refused or its warning was cancelled, left the drag flag set. Only a click on the dragged bar cleared it, so the next click-to-book on a lane or the next click on a bar that can't move did nothing. The flag now clears on the tick after release.
- **ResourceTimeline: the `#toolbar` slot shrinks and wraps**, as ResourceBoard's does, so a page's own controls no longer overflow a 390px screen.

### Added

- **ResourceTimeline: `hide-title`**, as Calendar's, for a page whose own toolbar already names the day. `caption` still names the grid, and the floor headings become `h2`.
- **ResourceTimeline: a drag scrolls near an edge.** Held near the lanes' left or right edge it scrolls to the hours out of view, and near the window's top or bottom to the rooms out of view. "Move to…" and the step keys stay the keyboard path.
- **ResourceTimeline: a `primary` tone**, the theme's `--primary` filled with `--primary-foreground` (a primary no-show is outlined in it). Held stripes on it keep 4.5:1, as `test:token-contrast` already checks.
- **ResourceTimeline: a bar past `day-starts` or `day-ends` shows that it continues.** The clipped edge is square with a chevron, and its text, tooltip, accessible name and the phone list give its real times. A drag or step key keeps the part outside the day.
- **`minutesOf` and `timeOf` from the barrel**, ResourceTimeline's `'HH:mm'` arithmetic.

Checked in the browser job (`?resource-timeline`: a click on a lane books after a refused drop on another row and after a cancelled warning, and a lease opens after an accepted one; held at the lanes' right edge at 800px the lanes scroll and the drop reaches 5 pm, and at the window's bottom the page scrolls and the drop lands in a row that was out of view; `&clipped&toolbar&hide-title` light and dark at 1280 and 390px: no day heading but the caption, every toolbar control in view and no sideways scroll, a primary bar on the primary colour, chevrons on the clipped edges, real times in label, tooltip, text and phone list, and axe with contrast; `&clipped`: a step key moves a clipped bar from its real times) and `bin/typecheck-components.sh` (`TimelineExports.vue`: the exports and a `primary` event). All fail on v0.134.1; the drop check fails as Hubcommons saw it, the click booking nothing.

## v0.134.1

Features affected: none (adoption surface `form.blade` names its components as tey/standards reads them; no resource pins change). No ViewModel changes shape.

Blade components now count as adopted (standards ^0.33); this lifts v0.134.0's caveat.

### Fixed

- **An app's Blade pages on `<x-kit::form-card>`, field, input and button read as adopted for `form.blade`.** tey/standards v0.33.0 counts a Blade view under `resources/views` that renders `<x-kit::kebab-name>` as using a component (`<x-kit::button>` for `Button`; a longer tag such as `<x-kit::button-group>` doesn't count). The surface now names `Button`, `Input`, `Field` and `FormCard`, so standards reads them; the `x-kit::…` names it carried matched nothing. Kit's dev floor for tey/standards is `^0.33` (was `^0.14.2`, which held it on 0.14.x). A Vue app that renders the kit's Vue `FormCard`, `Field`, `Input` or `Button` also reads as adopted for `form.blade`, where it read missing.

Checked by `composer test:adoption-fixtures`, which now covers `blade-no-js-adopted`: the two email-link pages of `blade-no-js-hand-rolled` rebuilt on the components, with no raw `<button>` or `<label>` left. It fails on tey/standards 0.14.5, without the fixture, and with the old `x-kit::…` names. Not covered: a run against a real app.

## v0.134.0

Features affected: none (new Blade components in `resources/views/components`, registered under `kit`; adoption surface `form.blade`; no resource pins change). No ViewModel changes shape.

### Added

- **Blade components for pages that must work with JavaScript off:** `<x-kit::button>`, `<x-kit::input>`, `<x-kit::field>` and `<x-kit::form-card>` (docs/blade.md). They suit a link opened from an email, such as a customer's sign-in or a one-tap approval ([L] Hubcommons).
  - The form card is a plain `<form>` with `@csrf`, and spoofs `put`, `patch` and `delete`. Without `action` it is only the card.
  - The field shows its label, description and error as the Vue Field does, and its input reads that error. Only rendered lines are named in `aria-describedby`.
  - Buttons are primary, outline, ghost or destructive, at least 44px tall. `href` makes one a link styled as a button.
  - An app adds `@source '../../vendor/tey/kit/resources/views/components';` to its `app.css`.

Checked by `composer test:blade` (the renders on a synthetic app, against the snapshots in `browser/blade/`) and in the browser job with JavaScript off: Enter and the buttons post the token and the spoofed `PUT`, and the label focuses the input. axe with contrast runs light and dark at 1280 and 390px. `composer test:adoption-fixtures` covers `blade-no-js-hand-rolled`. All fail on v0.133.0. An app's use of the components can't show as adopted until tey/standards reads Blade component tags.

### Changed

- **Calendar and ResourceTimeline: a held event's hatch is easier to see.** Its stripes take 18% of the text colour, up from 10% on Calendar and 12% on ResourceTimeline. 18% is the strongest share that keeps the event's text at 4.5:1 on a stripe in every tone and the primary colour, light and dark ([L] Hubcommons).
- **Calendar on a phone: a list row's time wraps instead of being cut off**, so "9:00AM – 12:00PM" is never "9:00AM – 1…". Its digits are tabular.

Checked by `composer test:token-contrast` (the held share read from both sources: text at 4.5:1 or better on a stripe and a stripe at 1.3:1 or better off its fill, every tone, light and dark) and in the browser job (Calendar at 390px: every list time wraps and none is clipped). Both fail on v0.133.0.

## v0.133.0

Features affected: none (new library component `Kit/Form/SlotField.vue`, exported from the barrel; adoption surface `form.slot`, and the fact `takes-times` also reads `SlotField`; no resource pins change). No ViewModel changes shape.

### Added

- **SlotField: a booking's time on a slice of the day.** It replaces an app's hand-rolled booking slice ([L] Hubcommons). It is two-way bound to the form's From (`'HH:mm'`) and For (minutes) fields, over a few hours of one room's day that follow From.
  - A drag moves From and the right edge changes For, on `step-minutes`. ← and → step From, and Shift with them steps For, within the day and `min-minutes`/`max-minutes`.
  - `taken` and `blocked` time is hatched. A block over it turns red, is `aria-invalid`, and names the clash in text.
  - Inside a Field it takes the Field's label and error. Labels follow the viewer's 12- or 24-hour clock.
- **ResourceTimeline: Enter books from the keyboard.** With `can-create`, each room's lane is a focus stop. It offers its first free slot as the ghost, ← and → move it a step and skip taken time, and Enter asks to book it, as a click does. Before this, Book existed only in the phone list.

### Changed

- **ResourceTimeline: a bar's "Move to…" button is centred inside the bar**, instead of sitting at its top edge and spilling over the row line.
- **ResourceTimeline: every bar has its whole title, room, time and state as a tooltip**, so a short bar that truncates to "Mis…" can still be read. It was already the bar's accessible name.

Checked in the browser job (`?resource-timeline`: a focused lane's ghost, ← and → past taken time, Enter emitting `create`, the menu centred in its bar, a short bar's tooltip, and no lane stop when read-only; `?slot-field` light and dark at 1280 and 390px: both bindings, the keys and their limits, drag and resize on the step, the view following a typed From, a named clash on taken and on blocked time, the Field's label and `&error`, axe with contrast at both widths) and `composer test:adoption-fixtures` (`slot-field-hand-rolled`: a bookings module's own SlotSlice.vue; `slot-field-adopted`). Both fail on v0.132.0.

## v0.132.0

Features affected: none (new library components `Kit/Calendar/ResourceTimeline.vue` and `Kit/Calendar/resourceTimeline.ts`, exported from the barrel; adoption surface `calendar.timeline`, and the fact `has-calendars` also reads `ResourceTimeline`; no resource pins change). No ViewModel changes shape.

### Added

- **ResourceTimeline: one day, rooms down and hours across.** It replaces an app's hand-rolled room timeline ([L] Hubcommons). Rooms are grouped under collapsible headings such as floors. A bar sits at its start and end, and every edit snaps to `step-minutes`.
  - A drag moves a bar to another time or room, and its right edge resizes it. From the keyboard, ← and → step the time, Shift+← and Shift+→ the length, and "Move to…" picks another room. Every move asks `before-move` (go, warn or refuse, as for ResourceBoard), then emits `move`. Nothing is saved.
  - A click on a free stretch emits `create` (with `can-create`), with a ghost of the slot first. A click on a bar emits `open` with the click, so ctrl, cmd and the middle button reach the page.
  - `blocked` spans (a combined space's booking on its parts) are hatched and read. A now-line marks the time in the location's `time-zone`. `held` and `noShow` bars are drawn and read as on Calendar.
  - The room column and hour header stay put over the sideways scroll. Below `md`, a room picker and that room's day as a list, with a free stretch tapped to book.

Checked in the browser job (`?resource-timeline` light and dark at 1280 and 390px: bars placed by start and end, held, no-show and blocked read, the now-line at 2:30 pm Toronto on a fixed clock, a floor collapsed and reopened, the ghost and create, open with ctrl and the middle button, drag across time, rooms and floors, resize, refuse, warn with Cancel and Move anyway, the arrow keys and "Move to…", the sticky room column and header over a sideways scroll, the phone picker and list with Book, axe with contrast at both widths; `&read-only`: no keys, menu, resize or booking) and `composer test:adoption-fixtures` (`resource-timeline-hand-rolled`: a bookings module's own RoomSchedule.vue is hand-rolled; `resource-timeline-adopted`). Both fail on v0.131.0.

## v0.131.0

Features affected: none (library components `Kit/Calendar/ResourceBoard.vue` and `Kit/Calendar/ResourceBoardCell.vue`; no resource pins change). No ViewModel changes shape.

### Added

- **ResourceBoard: a `#toolbar` slot** beside FullCalendar's title, for the page's own controls such as week links. On a narrow screen it wraps under the title.

### Changed

- **ResourceBoard reads more quietly.** This is a Refactoring UI pass from an app on v0.130.0.
  - Today is an info "Today" badge beside a semibold weekday, on the column head and the phone list's day. The phone day is `aria-current="date"` too. The " · Today" suffix is gone.
  - A card's colour edge shows only when there is more than one resource, since one resource has nothing to tell apart. ResourceBoardCell's `colour` prop is now `string | null`.
  - Cards are opaque and raised: `bg-card` with a small shadow, and the full `muted` fill in dark.
  - On a phone, an empty day is one line, with a muted "Nothing booked" or "Day off" on the right. Days are ruled apart.
  - The resource column's heading sits at the top.

Checked in the browser job (`?resource-board` light and dark at 1280 and 390px: the Today badge and semibold weekday, opaque raised cards with their edge, `#toolbar` level with the title, the phone list's one-line empty days, rules and `aria-current`, and axe with contrast at both widths; `&one`: no edge on the grid or the phone). It fails on v0.130.0.

## v0.130.0

Features affected: none (library component `Kit/Calendar/Calendar.vue` and `Kit/Calendar/calendar.ts`; the type `CalendarEventVariant` is exported; the adoption row `calendar.events` drops a signal; no resource pins change). No ViewModel changes shape.

### Added

- **Calendar: `hide-title`, `held` and `noShow` events, and the click with `open`.** Four asks from an app that adopted v0.128.0 ([L] Hubcommons).
  - `hide-title` drops the visible heading for a page whose own toolbar already names the period. `title` still names the calendar for a screen reader, and with no `nav` and no `#actions` the toolbar row isn't drawn.
  - An event's `variant`: `held` is hatched in the event's own text colour, and `noShow` is a dashed outline in its tone with the title struck through. Its text keeps full contrast, so it isn't dimmed. A screen reader hears the state after the title ("Pending wedding, Held"). The phone list draws both.
  - `open` now carries `jsEvent`, the click itself, and a middle click opens too (FullCalendar only reports a left click). So the page can open a new tab on ctrl, cmd or the middle button. A right click opens nothing.

### Changed

- **The adoption row `calendar.events` no longer reads any `*Schedule*.vue` as a hand-rolled calendar.** That glob caught files that aren't calendars, such as an opening-hours form. `*Calendar*.vue` and a page's own `<FullCalendar>` still count.

Checked in the browser job (`?calendar&hide-title`, `&no-nav`, and the variants light and dark at 1280 and 390px: no heading but the calendar's name, no empty toolbar row, held hatched and read "Held", no-show outlined, struck and read "No-show" with nothing dimmed, axe with contrast over both, and `open` with ctrl, cmd and a middle click but not a right click; the existing Calendar test now reads the click's keys too) and `composer test:adoption-fixtures` (`calendar-schedule-not-calendar`: a kit Calendar app with an `OpeningSchedule.vue` form stays adopted). Both fail on v0.129.0.

## v0.129.0

Features affected: none (new library components `Kit/Calendar/ResourceBoard.vue` and `Kit/Calendar/ResourceBoardCell.vue`, and `Kit/Calendar/resourceBoard.ts`, exported from the barrel; adoption surface `calendar.resources`; no resource pins change). No ViewModel changes shape.

### Added

- **ResourceBoard: resources down, days across, on the app's own FullCalendar.** A trades app drew its own crew schedule. The kit now has it, harvested from that app. `<ResourceBoard :full-calendar="FullCalendar" caption :resources :days :events :before-move @move />` shows each event as a card in its resource's day. A card moves by drag or by its "Move to…" menu, the keyboard and touch path. Every move asks `before-move` first: nothing goes ahead, `{ warn }` asks in a Dialog, and `{ refuse }` puts the card back with the reason in an alert. Then the board emits `move` and never saves. `slot-badge` notes a cell (the weather, say) and the same day in "Move to…". Every cell is labelled ("North crew, Tue Dec 8"), today is `aria-current`, a day off reads its reason, and `read-only` has no drag or menu. Below `md` the period is a day-by-day list.
- FullCalendar is the app's dependency, as for Calendar: the page passes the component in and imports `skeleton.css`. FullCalendar only names the period. Docs in docs/calendar.md › ResourceBoard. The adoption row `calendar.resources` counts it, and reads an app's own `*ResourceBoard*` or `*ResourceCalendar*` component as hand-rolled.

Checked in the browser job (`?resource-board`, light and dark, 1280 and 390px: the period's name, labelled cells, today, the day off, slot badges, "Move to…" by keyboard going ahead, refused with its alert, and warned in the Dialog (Cancel emits nothing, Move anyway emits), a drag onto the quiet row and a refused drop, cards never moved by the board, `read-only`, axe with contrast, and the day-by-day list at 390px) and `composer test:adoption-fixtures` (`resource-board-hand-rolled`, `resource-board-adopted`). Both fail on v0.128.0, which has no ResourceBoard.

## v0.128.0

Features affected: none (new library component `Kit/Calendar/Calendar.vue` and `Kit/Calendar/calendar.ts`, exported from the barrel; adoption fact `has-calendars` and surface `calendar.events`; no resource pins change). No ViewModel changes shape.

### Added

- **Calendar: a route-driven day, week or month calendar on the app's own FullCalendar.** Apps drew their own wrapper around FullCalendar (a hub's room bookings) with FullCalendar's theme stylesheets. `<Calendar :full-calendar="FullCalendar" :plugins="plugins" view="week" :date :title :events :nav />` puts the kit's toolbar over the grid. Its previous, next, today and view buttons are links to the server's `nav` URLs, the current view is `aria-current`, and the server names the period. It only emits: `select` for an empty slot, `open` for an event, and with `editable`, `change` for an event dragged or resized, already put back so the page saves and the server redraws. Times are the location's wall clock, shown as given, in the viewer's 12h or 24h clock. Events take a kit `tone`. Below `md` a week or a month is a list of its days.
- FullCalendar (`@fullcalendar/vue3` 7.x, free and MIT) is the app's dependency. The kit neither installs it nor imports it, so an app without a calendar builds as before. The app imports `skeleton.css` only. The look is Tailwind on the kit's tokens, as FullCalendar's class-name options (`calendarClasses`, forked from FullCalendar's MIT Shadcn classic flavour), so no theme stylesheet loads and dark mode follows the tokens. Docs in docs/calendar.md.
- The adoption row `calendar.events` counts it, and reads a page's own `<FullCalendar>` or a `*Calendar*` or `*Schedule*` component of the app's own as hand-rolled.

Checked in the browser job (`?calendar`, light and dark, 1280 and 390px: the toolbar's links and `aria-current`, no theme stylesheet, every grid line on the border token, tone and primary colours, axe with contrast, an event click's `open`, an empty slot's `select` with its wall-clock start, a drag an hour later handed back as `change` with the event still in place, and a list with the whole period name at 390px) and `composer test:adoption-fixtures` (`calendar-hand-rolled`, `calendar-adopted`). Both fail on v0.127.0, which has no Calendar.

## v0.127.0

Features affected: workspace-ui (re-pinned `sha256:0d7681ec…8f10` → `sha256:7472a8a8…77ca`: `Dashboard/Partials/WidgetGrid.vue` and `Dashboard/Partials/types.ts`), and session-ui's `Widget` gains `lead()`. Every widget frame gains `lead` (false by default); `types/kit.d.ts` regenerated.

### Added

- **A main widget can lead the dashboard on a phone: `Widget::lead()`.** Below `md`, the dashboard's aside (You, the counts and the status cards) stacks before the main column, so a main card a page should open with (a demo's welcome, [L] Bluecone) sat under all of them. A widget whose `lead()` returns true (false by default, sent as the frame's `lead`) makes the main column come first on a phone when it is in `main`. From `md` nothing changes, a phone with no lead widget is unchanged, and `lead()` on an aside widget does nothing. docs/dashboard.md says so.

**To adopt it, run `kit:update` for the workspace-ui stubs.** Since 0.18 a stub fix never reaches the files an app already has, so an app's `WidgetGrid.vue` keeps the aside first until it takes the new stub. An older grid ignores the `lead` prop.

Checked in the browser job (`dashboard.html?setup&lead`, at 390 and 1280px: a lead card in main is the first card and main sits above the aside at 390; with no lead, and with `lead` only on the You card, the aside stays first; at 1280 main and aside sit side by side as before) and `composer test:dashboard` (`lead` false by default in every frame, true where a widget returns it). Both fail on v0.126.0.

## v0.126.0

Features affected: none (library component `Kit/Table/LineItems.vue`, and core's `ReportTable::column()` gains `href`; no resource pins change). No ViewModel changes shape.

### Added

- **LineItems links a row's name: a column's `href`.** A LineItems cell had no link option, so apps hand-styled one ([L] Hubcommons). A column now takes the same `href` DataTable's columns got in v0.122.0: the row key holding the URL, or a function of the row. The cell renders a real `<a>` (an Inertia Link) in the ink tone from v0.123.1, the text's own colour with an underline. A row with no URL and an empty cell keep their text, and the cell slot gets `href`. On the server, `ReportTable`'s `->column(..., href: 'url')` sends it and keeps each row's URL field, which rows otherwise drop. Guide in docs/line-items.md.

Checked in the browser job (`?line-items`, light and dark, 1280 and 390px: a row key and a function link their cells, no URL and an empty cell stay text, the slot gets `href`, the ink tone, focus, axe with contrast) and `composer test:report-table` (`column(href:)` and the kept URL field). Both fail on v0.125.0.

## v0.125.0

Features affected: mcp's PHP (`AssistantClients` gains an `amp` card; `kit.mcp.assistants` lists it by default). No resource pins change. No ViewModel changes shape.

### Added

- **An Amp card on the AI assistants page.** The "add an agent" cards covered Claude, ChatGPT, Claude Code, Cursor and VS Code, so a workspace whose people use Amp had no steps for it. `kit.mcp.assistants` now lists `amp` after `claude-code`. Its card is a command to copy, `amp mcp remote --personal add <workspace-slug> <address>`. That makes a remote definition ampcode.com keeps for every Amp client, orbs included, which signs in through ampcode.com's OAuth the first time a thread uses it, or with `amp mcp remote --personal login <workspace-slug>`. Then the person comes back to approve it, as with the others. **An app that published `config/kit.php` keeps its own list;** add `'amp'` to `kit.mcp.assistants` to offer the card. Docs in docs/mcp-consent.md.

Checked in `composer test:mcp-server-config` (the default cards in order, the Amp card's command and steps, and an app's own list picking Amp; fails on v0.124.1) and the browser job (`auth.html?auth=Workspace/Settings/Connections`, at 1280 and 390px: the cards in order, the Amp card's command copied by its Copy command button, axe with contrast).

## v0.124.1

Features affected: none (library component `Kit/Form/FormActions.vue`; no resource pins change). No ViewModel changes shape.

### Fixed

- **A stale save shows one red message in the form bar, not two.** Since v0.121.0, when FormActions shows its form error line (a stale `lock_version`, `_form`, or an error no field claims), it also showed its errors status, "There are errors in your submission.", in red beside it. The status, and its screen-reader copy, now stay empty while the line or its `form-error` slot shows. Field errors alone keep the status. At 390px this also drops a row from the pinned bar ([L] Hubcommons measured it at 145px over three rows). A Workbench with `:form` already showed one message (its summary reads `errors._form` first, and a conflict replaces it), so it is unchanged.
- **The pinned Save bar's ground is opaque.** It was `bg-background/95`, so page text showed through it while pinned. It is now `bg-background`.

Checked in the browser job: `?form-error` asserts a stale save leaves exactly one red message in the bar and an empty status for screen readers, while field errors alone still show "There are errors in your submission." The 390px pinned-bar test (`?sticky-toast&form-card`) reads the bar's ground once its fade-in ends and asserts it is opaque. Both fail on v0.124.0. docs/form-fields.md says so.

## v0.124.0

Features affected: none (new library component `Kit/Feedback/ProgressBar.vue`, exported from the barrel; adoption surface `feedback.progress`; no resource pins change). No ViewModel changes shape.

### Added

- **ProgressBar: how far a task that finishes has got.** Meter is for usage against a cap, so an upload's progress had no kit component, and apps drew their own bar (a front desk's photo uploads, for one). `<ProgressBar label="Uploading 3 photos" :value="loaded" :max="total" />` shows the label and the percentage on one line with a bar under them. It is read as one `role="progressbar"` named by the label, with `aria-valuenow`, `aria-valuemax` and `aria-valuetext`. The percentage rounds down, so it never reads 100% early. `:value="null"` is indeterminate while the task starts: it has no `aria-valuenow`, the whole track pulses (and holds still where motion is reduced), and the text is "Starting…". `value-text` words the amount ("2 of 3 files"). It is `aria-busy` until `value` reaches `max`, then `data-state="done"`. Docs in docs/text.md › ProgressBar. The adoption row `feedback.progress` counts it, and reads a page's own `role="progressbar"` or `<progress>`, or a `*ProgressBar*` or `*UploadProgress*` component, as hand-rolled.

Checked in the browser job (`?progress`, light and dark, 1280 and 390px: indeterminate, then 99% one byte short of the end, a quarter filling a quarter of the track, value text, done at max, axe with contrast) and `composer test:adoption-fixtures` (`progress-hand-rolled`, `progress-adopted`). Both fail on v0.123.1, which has no ProgressBar.

## v0.123.1

Features affected: none (library component `Kit/Table/DataTable.vue`; no resource pins change). No ViewModel changes shape.

### Fixed

- **A DataTable row-name link no longer trips `ui.quiet-links`.** Since v0.122.0 a column's `href` link was `text-primary`, which standards' `ui.quiet-links` (RUI T6) flags on every text link, so an app that adopted it failed its lint. The link now takes the ink tone: the text's own colour with an underline at 40% that turns solid on hover. Its focus outline, weight and markup are unchanged. docs/data-table.md says so.

Checked in the browser job (`?row-link`, light and dark, 1280 and 390px): the link's colour is the text's, it is underlined, and it has no `text-primary`; axe with contrast. That check fails on v0.123.0.

## v0.123.0

Features affected: none (new `Tey\Kit\Honeypot\Honeypot` and `HoneypotField`, config `kit.honeypot.min_seconds` and `max_seconds`, the `kit::validation.honeypot` message, and new library component `Kit/Form/Honeypot.vue`; adoption surface `form.honeypot`; `types/kit.d.ts` regenerated; no resource pins change). No ViewModel changes shape.

### Added

- **Honeypot: a bot trap for public forms with no session.** Apps hand-rolled a trap and a fill-time check in each public form (seven in one app). The page passes `Honeypot::field()`, which holds the page's build time encrypted with the app key. `<Honeypot :field="honeypot" />` renders a trap field (`website`) that people never see or reach (visually hidden, `aria-hidden`, `tabindex="-1"`, autofill off) and the hidden start time (`form_started`). Both post by name, and `v-model` binds the trap for a `useForm()`. A bot is told nothing: `Honeypot::caught($request)` is true for a filled trap, a missing or tampered start time, or a form sent sooner than `kit.honeypot.min_seconds` (3), and the controller answers with its usual success and keeps nothing. A person whose form was open longer than `kit.honeypot.max_seconds` (a day) gets a real error from `'website' => [new Honeypot]`. The error is one plain message on the trap's key, so FormActions' form error line shows it, and the rule passes everything else, bots included. Field names and both limits are configurable. Guide in docs/honeypot.md. The adoption row `form.honeypot` counts the component and reads a form's own `<input tabindex="-1" autocomplete="off">` as hand-rolled.

Checked in `composer test:honeypot` (new, in CI: `caught()` and the rule on Laravel's real validator and encrypter with a frozen clock, 21 cases), the browser job (`?honeypot`, light and dark, 1280 and 390px: hidden, out of the tab order and the accessibility tree, posted by name, `v-model`, axe with contrast) and `composer test:adoption-fixtures` (`honeypot-hand-rolled`, `honeypot-adopted`). Each fails on v0.122.0, which has no Honeypot.

## v0.122.0

Features affected: core's PHP (`TableColumn` gains `href`, `TableQuery::column()` takes `href:`), and library components `Kit/Table/DataTable.vue` and `localTable.ts`; `types/kit.d.ts` regenerated. No resource pins change. `TableColumn` changes shape by one nullable field (`href`, null by default); no ViewModel changes shape.

### Added

- **DataTable links the row's name: a column's `href`.** An index whose name opens the row needed a `cell-<key>` slot with its own Link on every page (45 times in one app). A column with `href` now links each cell itself: a real `<a>` (an Inertia Link) in the kit's link style, in that cell only, never a clickable row, since rows already carry selection and row actions. On the server, `->column('name', 'Client', 'name', href: 'url')` names the row key holding the URL; in `useLocalTable` (or columns a page builds) `href` is a row key or a function of the row. A row with an empty or null URL keeps its name as text. A `cell-<key>` slot still replaces the cell and now gets `href` beside `row` and `value`. Recipe in docs/data-table.md › Link the row's name.

Checked in the browser job (`?row-link`, light and dark, 1280 and 390px: the server key and the local function each link the names with an Inertia `<a>` in that cell only, a row with no URL keeps its text, a cell slot gets `href`, no row is a link, axe with contrast), `composer test:tables` (`column(href:)` sends the key; other columns send null) and the components type-check (`typecheck/fixtures/LocalTable.vue` with an `href` function). The browser and PHP checks fail on v0.121.0.

## v0.121.0

Features affected: none (library components `Kit/Form/FormActions.vue`, `FormCard.vue`, `Field.vue` and `Kit/Comment/CommentForm.vue`, and `contract.ts`'s `FormActionsProps`; no resource pins change). No ViewModel changes shape.

### Added

- **FormActions shows the form error line.** An error that names no field on the form (`_form`, a stale `lock_version` or `version`, or a key such as `venue_id` with no control) showed nowhere, so a refused save looked like nothing happened. FormActions now shows one such error on a line above the buttons, `role="alert"` and `data-form-error`. `formErrorKeys` (default `['_form', 'lock_version', 'version']`) come first, in order; otherwise the line shows the first error that no field on the form claims. A kit Field with a `name` now renders `data-field-name`, and FormActions reads those inside the closest `<form>`; a bracket name (`items[0][name]`) claims Laravel's dot key (`items.0.name`). The `form-error` slot (`{ message, key }`) replaces the line, and an empty one turns it off. FormCard passes `form-error-keys` and the slot through, and its own `_form` line (shown only for a useSubmitForm card) moves into the bar, so a FormCard with its own `actions` slot no longer shows it. CommentForm, which lists every error in its box, turns the line off. Recipe in docs/form-fields.md › The form error line.

**A Field given `:error` with no `name` claims nothing,** so its error now also shows on the line. Give such a Field its `name` (`<Field id="title" name="title" label="Title" :error="form.errors.title">`); docs/submit-form.md's example now does. Every kit page already names its Fields.

Checked in the browser job (`?form-error`, light and dark, 1280 and 390px: `lock_version`, then `_form` before `version`, on one alert line; nothing for errors its Fields claim, a dot key against a bracket name included; an unclaimed `venue_id` once; a bare FormActions with `form-error-keys` `['stale']` and its own slot; the line above the buttons; axe with contrast). It fails on v0.120.1, which has no `data-field-name` and no line.

## v0.120.1

Features affected: none (library component `Kit/Form/Textarea.vue`; no resource pins change). No ViewModel changes shape.

### Fixed

- **A Textarea bound one way keeps the person's text again.** Since v0.117.0 (#1438) a bound Textarea always showed its `modelValue`, so one bound with `:model-value` and saved on `@change` put the old value back on its next re-render (an error flag appearing, say) and lost what the person typed. Two apps hit this. Textarea is back on Vue's own model (`useModel`, what `defineModel` compiles to), as before v0.117.0: with no update listener it keeps its own text until the parent passes a new value. The #1438 null contract is unchanged: a `null` model shows empty and stays `null` until the person types, an edit emits the text, never `null`, and `defaultValue` fills only an unbound model. `v-model` behaves as before. Apps need no change. Checked in the browser job (`?textarea`: a one-way Textarea and a one-way `null` one are typed into, blurred and re-rendered, and keep the text; fails on v0.120.0); the `?nullable-models` and `?textarea` tests pass unchanged.

### Docs

- **Textarea: v-model, one way or unbound.** docs/form-fields.md recommends `v-model` whenever the page reads the text back, says a one-way bind keeps the typed text (lost from v0.117.0 to v0.120.0), and shows the unbound form for an Inertia `<Form>` that posts by name: `<Textarea name="notes" :default-value="page.notes ?? ''" />`.

## v0.120.0

Features affected: core (re-pinned `sha256:c171a115…d1fe` → `sha256:f18bb26b…bd2b`: `requires.npm`), and library component `Kit/Table/DataTable.vue`. No ViewModel changes shape.

### Changed

- **DataTable runs on `@tanstack/vue-table` 9; core's `requires.npm` asks for `^9.3.1` (was `^8.0.0`).** Version 9 removes what DataTable called on 8: `useVueTable` is now `useTable`, `getCoreRowModel()` is gone (the core row model is built in), `ColumnDef` takes the table's features as its first type argument, and a table gets only the features it registers. That last change would have broken hideable columns silently: without `columnVisibilityFeature`, version 9 ignores the `columnVisibility` state and renders every column. DataTable now registers that feature and nothing else. Search, sort, filters and pages are already applied by the server or `useLocalTable`, so the `manual*` flags go with the row models they switched off. Rendering, the `cell-<key>` slots, `apply` and the query DataTable sends are unchanged.

**Apps must bump the npm package. They need no re-scaffold.** DataTable loads from the package, and on this release it imports names that 8 lacks, so an app's build fails until its `package.json` asks for `"@tanstack/vue-table": "^9.3.1"` and `npm install` has run. Apps held on 8.21.3 by v0.2.0's "9 breaks `DataTable`" can move now. The re-pin changes only core's manifest; no stub changes. An app that imports `@tanstack/vue-table` in its own code has to port that code to 9 itself. An app that bridges its own query keys onto DataTable through `table.apply` (such as `filter[q]` and `page` in place of `filter[search]`) keeps that bridge unchanged.

Checked in the components type-check on 9.3.1 (vue-tsc 3 and 2, Inertia 3.11 and 3.7). The unported DataTable fails it with TS2724 on `useVueTable` and `getCoreRowModel`, and its browser build fails with `MISSING_EXPORT`. The browser job runs on 9.3.1 and adds 2 tests. `?local-table`'s Status column now starts hidden: the Columns menu shows its header and cells in place and hides them again, and this fails on a port that registers no visibility feature. `?local-table&bridge` checks that search, a page button, a sort and a filter each send the app's own GET with `filter[q]` and `page` and never `filter[search]`; it fails when the table carries no `apply`. The existing server and local DataTable tests pass unchanged.

## v0.119.2

Features affected: none (library component `Kit/Layout/Page.vue`; no resource pins change). No ViewModel changes shape.

### Fixed

- **A Page whose title the shell already shows starts its header actions at the header's top on a phone.** Since v0.111.0, when the settings frame shows the page title on a phone, Page's heading is read but not shown (`sr-only`). Its title block still took an empty row of the wrapping header, so below `sm` the actions sat a row gap (8px) lower, as the starter app's People › "Invite member" did. With the heading hidden and no `meta` slot, the title block now drops out of the layout below `sm` (`display: contents`), and the heading stays in the accessibility tree. A visible title is unchanged. Checked in the browser job (`?page-title&people`, with `&shell-title` at 390px: the actions' top is the header's top and the h1 is still read; the visible title at 390 and 1280px; fails on v0.119.1).

## v0.119.1

Features affected: none (library components `Kit/Overlay/Modal.vue` and `Kit/Layout/Page.vue`; no resource pins change). No ViewModel changes shape.

### Fixed

- **A Popover in a server-driven modal no longer opens its phone sheet on render (#1442).** Since v0.104.0 the kit Modal took itself for a server-driven modal whenever `useModal()` returned a context, and the package's context reaches every component inside a modal page. Below 640px a Popover renders as a local Modal sheet, so inside any server-driven modal that sheet skipped its `open` state and showed at once: an InputRichText showed "Link settings" open under the modal and the sheet took the editor's typing. A Modal is now server-driven only as the root of a modal page: a Modal nested in one (a Popover's sheet, a local `v-model:open` Modal) stays local and opens only when `open` is true. Apps need no change. Checked in the browser job (select-modal.html's `Note/Modal`, at 375px in the native `<dialog>` and the role=dialog panel: no sheet before the link button is pressed, typing reaches the editor, the button opens the sheet and Cancel closes it; fails on v0.119.0).
- **Page's header actions wrap below `sm`.** The `page-header-actions` row was a flex row with no wrap, so four buttons in the `actions` slot ran off a 390px screen. Below `sm` the row now wraps onto more lines; from `sm` up it is unchanged. Checked in the browser job (`?page-title&four` at 390 and 1280px; fails without the change).

## v0.119.0

Features affected: none (library component `Kit/Table/DataTable.vue`, new `Kit/Table/localTable.ts` and `useLocalTable.ts`; adoption surface `data.table` counts `useLocalTable`; no resource pins change). No ViewModel changes shape.

### Added

- **DataTable from browser data: `useLocalTable`.** DataTable took only a server-built `TableData` and ran every search, sort, filter and page as an Inertia visit, so an app rendering an index from local rows kept its own table. `const { table, query } = useLocalTable(() => rows, { columns, filters, searchIn, perPage, noun })` builds the same `TableData` in the browser: accent- and case-folding search, numeric-aware stable sort with empty values last, single-value select filters (`match` and `default`), pages, and the `first-use` and `no-results` empty states. A table carrying `apply` (as `useLocalTable`'s does) makes DataTable call it instead of visiting: page links become buttons, and the phone's Filters popover gives way to the toolbar's selects. `localTable(rows, options, query)` is the same build as a plain function. Server tables are unchanged. Recipe in docs/data-table.md.

Checked in `composer test:js` (`local-table.test.mjs`), the browser job (`?local-table`, 2 tests: no visit, sort, search, filter, pages, new rows, phone width, axe light and dark; both fail without the DataTable change) and the components type-check (`typecheck/fixtures/LocalTable.vue`).

## v0.118.0

Features affected: mcp (`ConsentGate::refusal()`), and new library component `Kit/Form/InputMoney.vue`; adoption surface `form.money-percent` and `has-money-inputs` count it. No resource pins change. No ViewModel changes shape.

### Added

- **InputMoney: a money amount bound with `v-model` in integer minor units.** `InputNumber kind="money"` renders its own labelled Field and posts a canonical string, so an invoice line's amount column had no kit control. `<InputMoney v-model="line.amount_cents" aria-label="Amount" currency="CAD" />` is a bare input whose model is an integer of minor units or `null`, named by `aria-label` or a Field with `label-hidden`. Typed text is the source of truth while it parses to the model (no reformatting under the cursor); on blur a valid amount shows in the locale's form, and a new model from outside rewrites it. Text it can't read exactly (letters, extra decimals, a negative without `signed`, past a safe integer) stays on screen, `aria-invalid` with the reason as its validity message, and is never committed or rounded. `empty` (default `null`) is what an empty field writes; `name` posts the minor units. It uses InputNumber's codec, so `currency`, `locale`, `kitNumber` and `signed` behave the same. `InputNumber` is unchanged.

Checked in the browser job (`?input-money`, 2 tests) and the components type-check (`typecheck/fixtures/InputMoney.vue`).

### Fixed

- **A capability tool's `abort(404)` is `not_found`.** `ConsentGate::refusal()` mapped only `ModelNotFoundException` to `not_found`, so a kit Action that called `abort(404)` for another workspace's record came back from `operate()` (and the MCP path) as `operation_failed`, and was reported. Any HTTP exception with status 404 (`NotFoundHttpException` included) is now refused with the tool's not-found code, unreported; other statuses stay `operation_failed`. Checked in `test:capability-tool` (abort(404) through MCP and `operate()` is `not_found`, abort(403) stays `operation_failed`; fails without the change).

## v0.117.1

Features affected: none (library component `Kit/Form/Input.vue`; no resource pins change). No ViewModel changes shape.

### Fixed

- **Input no longer hands null to the app's base input.** v0.117.0's nullable `v-model` passed a `null` model straight to the app's own shadcn-vue `Input` (`resources/js/components/ui/input`), whose `modelValue` is `string | number`, so vue-tsc failed in every app on 0.117.0. Input now gives the base input `''` for a `null` model and keeps its own model `null` until the person types, as before. Apps need no re-scaffold and no change to their copy. `Textarea` and the date inputs render their own elements and were not affected.

Checked in the components type-check, which now resolves `@/components/ui/input` to shadcn-vue's Input as Laravel's Vue starter kit writes it into an app (`typecheck/host/ui/input`) instead of the `any` shim; it fails on v0.117.0 with that app's TS2322. The browser job's `?nullable-models` still passes.

## v0.117.0

Features affected: none (library components `Kit/Form/Input.vue`, `Textarea.vue`, `InputDate.vue`, `InputDateRange.vue` and `dateInput.ts`; no resource pins change). No ViewModel changes shape.

### Added

- **Nullable models on Input, Textarea and the date inputs.** A record's nullable column had to be bound by hand (`:model-value="form.issue_date ?? undefined"` plus an `@update:model-value` writer), as the models were typed without `null`. `Input` (`string | number | null`), `Textarea` (`string | null`), `InputDate` and `InputCalendarDate` (`string | null`) and `InputDateRange` (`NullableDateRange | null`, exported from `@kit/ui`) now take `v-model` on a nullable value. A stored `null` shows empty and stays `null` until the person edits: mounting, focus, blur, a form reset and a new server value emit nothing. An edit emits the text, the date or `''`, or `{ start, end }`. `InputDate` and `InputDateRange` gain `v-model` (it wins over `defaultValue`; a reset puts back the mounted value through the model). A Textarea's `defaultValue` fills only an unbound one, never a `null` model. Additive: unbound controls and existing string models behave as before.

Checked in the components type-check (`typecheck/fixtures/NullableModels.vue`, which fails on v0.116.1) and the browser job (`?nullable-models`: nulls kept through mount, focus, blur and reset; edits written; a server half range not rewritten; axe).

## v0.116.1

Features affected: early-access (no resource pins change). No ViewModel changes shape.

### Fixed

- **A blank Turnstile token is `missing`, not a reported kit error.** A visitor whose widget never solved posts no token; both verifiers (`Tey\\Kit\\Turnstile` and EarlyAccess's) sent it anyway, teylabs.com answered 422 "The token field is required.", and the kit reported it as a malformed request. A blank token now returns `Verdict(false, 'missing')` with no call and no report; it counts as unverified, not refused. Checked in `test:turnstile` and `test:early-access`.

## v0.116.0

Features affected: mcp (no resource pins change). No ViewModel changes shape.

### Added

- **Run a capability tool outside MCP.** A host's own agent (a chat bot) had to re-wrap every operation, as `CapabilityTool::handle()` admits only through an MCP connection. `$tool->operate(Principal, int $workspace, array $arguments, bool $approved = false)` runs the tool for a signed-in person: the same unknown-argument refusal, `rules()`, `unavailable()` and `call()`, with `ToolCalled` (confirmation `'approval'`). The host does the consent: `$tool->confirmation($arguments)` is the summary to approve, or null, and a destructive call without `approved` is `confirmation_required`. `CapabilityTool::availableTo(Principal, int $workspace)` lists the tools the person may run there. Refusals are `ConsentGate::refusal()`'s array. It fails closed with the MCP path's admission: a principal with a connection, a tool that is unregistered, turned off in `kit.mcp.tools` or names no ability, a person Access would not admit (membership, account, verification, admission, deletion), an explicit-scope tool and a queued tool are refused, and `intent_key` is not replayed without a connection. `confirmation_required` joins the refusal codes. The MCP path is unchanged.

Checked in `test:capability-tool` (operate() runs and fires ToolCalled; refuses unknown and invalid arguments, a missing record, an unapproved destructive call, a role lacking the ability, a non-member, an unverified person, an unadmitted or turned-off tool, a connection principal and an unknown workspace; confirmation() follows per-call destructive(); availableTo() matches), `test:mcp-explicit-grants` (scope_required, not offered) and `test:mcp-queued` (connection_denied, no run stored, not offered). The approval, admission and registration checks fail with their guard removed.

## v0.115.0

Features affected: none (library components `Kit/Media/MediaCollection.vue` and `Kit/Data/SortableList.vue`; no resource pins change). No ViewModel changes shape.

### Added

- **MediaCollection tiles: an instant preview and a fresh ring for host uploads.** With `host-upload`, a picked photo showed nothing until the host's upload and reload came back, so it looked like the tap did nothing. Each picked image now shows at once as a dimmed local preview tile before the add tile, named "Uploading <file>" (`labels.uploading`). A preview goes when its item arrives in the collection, or all go when `busy` turns off. A new item rings for 1.5s (`data-fresh`). Kit-run direct uploads are unchanged.
- **SortableList `after-cells`.** The `#after` slot may render several grid cells instead of one.

Browser check on `?media` (the preview shows before the host answers, previews and the add tile are tile-sized cells, the item replaces its preview, and only the new item rings, then stops).

## v0.114.0

Features affected: none (library component `Kit/Media/MediaCollection.vue`; no resource pins change). No ViewModel changes shape.

### Added

- **MediaItem carries its own tile state.** A host had to split each photo's state into `selected-ids`, `dim-ids`, `badges` and `tile-actions`. A `MediaItem` may now set `selected`, `dim`, `badge` and `actions` (beside the existing `label` and `caption`); each wins over the collection-wide prop for that photo, and a photo without one falls back to it. `actions` replaces `tile-actions` for that photo, toggles included. Nothing changes for hosts that set none.

Browser check on `?media` (own `selected: false` and `dim: false` beat the id lists, own badge and actions replace the shared ones, and a photo without them falls back).

## v0.113.0

Features affected: none (library component `Kit/Media/MediaCollection.vue`; no resource pins change). No ViewModel changes shape.

### Added

- **MediaCollection tiles: `selected-mark="eye"`.** A tile marked by `selected-ids` showed a check, which reads as "picked" rather than "the customer sees it". `selected-mark="eye"` draws an eye in the same corner chip, named by `labels.selected` (e.g. "Customer sees it"); the ring and `aria-pressed` stay as they are. The default stays `check`.

Browser check on `?media` (the eye fixture draws one eye named by its label; the default collection still draws a check).

## v0.112.0

Features affected: none (library component `Kit/Media/MediaCollection.vue`; no resource pins change). No ViewModel changes shape.

### Added

- **MediaCollection tiles: one-tap toggles and a `#tile-footer` slot.** A per-photo switch ("Customer sees it") had to sit in the ⋯ menu, two taps away and with no visible state. A `tile-actions` entry with `kind: 'toggle'` and `pressed` now draws as a pressed or plain button on a second footer row, under the name and menu, and stays out of the menu; it still emits `action(key, item)`. Its accessible name is the label and the photo ("Customer sees it: Photo 2 (Kitchen)"). `#tile-footer="{ item, index }"` puts the host's own content on that row. With neither, tiles render as before.

Browser check on `?media` (each tile has its toggle with the right `aria-pressed`, a click emits the action, the menu holds no toggle row, and the slot renders in the footer).

## v0.111.0

Features affected: none (library components `Kit/Layout/Page.vue` and `Kit/Comment/CommentThread.vue`; no resource pins change). No ViewModel changes shape.

### Added

- **Page `meta` slot: one line under the heading, inside the head.** A record's meta strip (customer, phone, address under "#318 Rose back deck") had to be the first content child, a full `gap-6` below the title, as far as the tabs below it, so it read as content rather than header. `<template #meta>` renders in the heading's own column, `gap-1` under it, in muted small text; on a phone the header actions wrap below both. The heading now sits in a `page-title-block` column with the meta; with no meta it renders as before.
- **CommentThread `:empty="null"` shows no empty state.** For a quiet notes field, where the "No comments yet." icon block outweighs the page's content. A string still sets the line, and the default is unchanged.

Browser checks on `?page-title` (the meta is in the head, under the title and nearer it than the content, at 1280, 768 and 390) and the comments harness (a thread with `empty: null` draws no empty state).

## v0.110.0

Features affected: settings (no resource pins change). No ViewModel changes shape.

### Added

- **A setup fix form can name its props' type.** A fix form (`Registry::fix`) got the props closure's array plus the kit's `title` and `return`, so its page had no ViewModel to name in `defineProps`. The closure may now return a `SettingFixViewModel` (`Tey\Kit\Features\Settings\ViewModels`): extend it with `#[TypeScript]` and the form's props, override `action()`, and the kit sets `title` and `return` before rendering. The generated type then carries all of them. An array still works as before. Checked in `test:dashboard` (the fix route renders exactly the ViewModel's props with the kit's title and return; fails without the change) and `test:typescript-literals` (a subclass generates `title`, `action` and `return` before its own props).

## v0.109.0

Features affected: none (the kit's TypeScript transformer; no resource pins change). No ViewModel changes shape.

### Added

- **A ViewModel prop can name its TypeScript type.** A prop whose payload is another package's type (a feed's rows, a chat's props) generated as `Record<string, any>[]` or `unknown`, so the page kept an inline type. `ViewModelTransformer` now honours Spatie's `#[LiteralTypeScriptType('…')]` on a prop method, over its return type and docblock: `#[LiteralTypeScriptType('import("@/components/feed/types").FeedNode[]')]`. An `@return OptionalProp<T>` (or `DeferProp<T>`) still makes the prop optional. Checked in `test:typescript-literals`: a plain prop and an optional one, each failing without the change.

## v0.108.1

Features affected: core (adoption inventory only; no resource pins change). No ViewModel changes shape.

### Fixed

- **The adoption inventory counts `@inertiaui/notifications-vue` as the kit's.** The kit's default toast driver (`kit.toasts.driver` `inertiaui`, wired as docs/toasts.md says) needs it, but no surface's `replaces` named it, so `standards:adoption` reported `gap npm:@inertiaui/notifications-vue` for every app on the default driver. The toast surface (`feedback.toast`) now claims it, as the modal surface claims `@inertiaui/modal-vue`. Core's own npm list is unchanged: the package is needed only by the `inertiaui` driver, not by the `kit` one. Not covered here: a run of `standards:adoption` against an app (that check lives in tey/standards).

## v0.108.0

Features affected: settings (no resource changes, so no re-pin). No ViewModel changes shape.

### Added

- **Workspace mail says which address it chose, and can use a shared sending domain.** `WorkspaceMailIdentity::resolve()` now returns `mode`: `domain` (the workspace's own verified domain), `shared` or `platform`. An app no longer compares `from.address` with `mail.from` to tell them apart. New `kit.mail_identity.shared_domain` (`KIT_MAIL_SHARED_DOMAIN`): a domain the platform verified once at the mail provider. When it is set, a workspace without a verified domain of its own sends from `<slug>@<shared domain>` in place of `mail.from`, and Settings › Email shows that as the effective address. The kit does not verify or re-check the shared domain; verify it at the provider before setting it. Checked in `test:mail-identity`: platform by default, shared with the config set (per workspace), and an own verified domain still wins.

## v0.107.0

Features affected: core (new data classes), early-access (`EarlyAccessForm::view()`). No ViewModel changes shape; `types/kit.d.ts` gains types and one narrows.

### Added

- **Typed data for the kit's comment and early-access components.** A ViewModel that returned a discussion generated `Record<string, any>`, since CommentThread's types existed only in TypeScript. `CommentData`, `CommentComposerData`, `CommentAuthor`, `CommentColour` and `CommentAttachment` (`Tey\Kit\Features\Core\Data`, `#[TypeScript]`) mirror `comments.ts`, so a ViewModel returning them generates types CommentThread takes. `EarlyAccessForm::view()` returns `EarlyAccessFormView`, with each field an `EarlyAccessFieldData`, for a ViewModel prop whose generated type EarlyAccessForm takes. `props()` is unchanged, and `view()` holds the same values. `props()`'s docblock now gives each field's shape.
- **README: register Spatie's `EnumTransformer`.** Without it, a kit enum that a ViewModel returns (`PageWidth`, `ShellKind`) generates as `undefined`.

### Changed

- **`ActivityEntryData::$kind` generates as `'activity' | 'group'`**, the two values its constructor accepts, so the generated entry is assignable to ActivityStream's `ActivityEntry`.

Checked by a type-check fixture (`typecheck/fixtures/KitDataProps.vue`) that hands the generated types to the feed, CommentThread and EarlyAccessForm with no cast. With `kind: string` it fails with TS2322. `test:early-access` checks that `view()` matches `props()`.

## v0.106.0

Features affected: none (a library component, `Kit/Form/Field.vue`; no resource pins change). No ViewModel changes shape.

### Added

- **Field `labelHidden`: a label for assistive technology only, from a width up.** A grid with a column header row (a live line editor) wants each cell in a Field, so Field owns the error and the `aria-*`, but its label shown only on phones. Hiding it from app code meant reaching into Field's markup and also hid labels inside the control (InputCheckbox's). `labelHidden` makes Field's own label `sr-only`. `true` hides it always, `'lg'` from the viewport's `lg` up, and `'@lg'` from the nearest container's `@lg` up, as Repeater's table layout does. The label still names the control. Browser check on `?field-paths` at 1440 and 390, with `@lg` in a narrow and a wide container.

## v0.105.9

Features affected: session-ui (no resource changes, so no re-pin). No ViewModel changes shape.

### Fixed

- **A modal opened directly names the tab.** A modal's props are its own ViewModel, with no `layout`, so a refresh or a shared link to a modal URL (`/@{workspace}/settings/people/invitations`) left the tab showing only the product name. `Inertia::modal()` is now the kit's `ModalPage`, registered after every provider boots. When a modal is opened without the modal request header and has no `layout` of its own, it gets a `layout` that holds only `documentTitle`. The title comes from `PageTitle::name()`, else the modal's string `title` prop, else its breadcrumbs: `Invite member · {Product}`. A modal opened from a page is unchanged, and the page beneath keeps its title. Checked in `test:people-forms`: a direct visit has the title, a modal request adds no `layout`.
  Features affected: session-ui

## v0.105.8

Features affected: settings (re-pinned `sha256:00b3a478…6b46` → `sha256:3c1e24b1…faf7`: Settings › Email, Settings › Setup). No ViewModel changes shape.

### Fixed

- **New-tab links say so.** Settings › Setup's off-site row links (new-tab since v0.105.3) and Settings › Email's "Where do I add DNS records?" link now carry the kit's external-link arrow and a screen-reader "(opens in new tab)", as a kit Button does. The DNS link's `rel` is now `noopener noreferrer`. Browser checks on the Setup row (`?setting-blockers=surfaces`) and the guided Email setup's DNS help link.
  Features affected: settings

## v0.105.7

Features affected: none (no re-pin). No ViewModel changes shape.

### Fixed

- **No "ResizeObserver loop" errors from TextTruncate, MiddleTruncate or WorkbenchStage.** v0.105.5 moved DataTable and the sticky bars off measuring inside their ResizeObserver callback; these three did the same (TextTruncate writes `title` and `data-truncated`, MiddleTruncate rewrites its text), which raised loop errors inside a floating select's options. They now measure once in the next animation frame, and cancel a pending frame on unmount. The fake-ResizeObserver browser check now covers `?text`, `?middle-truncate` and `?workbench` too, and asserts repeated notifications schedule at most one frame per observer.
  Features affected: none

## v0.105.6

Features affected: none (no re-pin). No ViewModel changes shape.

### Fixed

- **InputRichText's link field takes focus again on reka-ui 2.12.** reka-ui 2.12 mounts a popover's content a frame or more after it opens, so the field `openLink()` focused one tick later didn't exist yet and focus stayed on the panel. It now focuses the field once it has mounted (within a few frames). InputMonth and InputYear (PeriodPicker) had the same one-tick focus on their grid and get the same wait. The kit's browser and typecheck harnesses move to reka-ui 2.12.0, and the link popover's browser check asserts the field has focus; it fails on 2.12 without this fix.
  Features affected: none

## v0.105.5

Features affected: none (no re-pin). No ViewModel changes shape.

### Fixed

- **No "ResizeObserver loop" errors from DataTable or sticky bars.** DataTable's sideways-scroll check, the sticky-bar inset (`stickyBars`) and `useStickyWhenFits` measured inside their ResizeObserver callback, and each measure can restyle the element being observed, so Chromium could report "ResizeObserver loop completed with undelivered notifications" as a window error (pest-plugin-browser 5.3 counts those). They now measure once in the next animation frame, as their window listeners and the shell's top bar already did. Plain Playwright doesn't reproduce the error itself; a browser check with a fake ResizeObserver asserts that no layout is read inside an observer callback on DataTable and its sticky bars.
  Features affected: none

## v0.105.4

Features affected: core (re-pinned `sha256:b1430d12…de00` → `sha256:c171a115…d1fe`: `requires.npm`). No ViewModel changes shape.

### Security

- **DOMPurify `^3.5.1`.** Core's `requires.npm` now asks for `dompurify` `^3.5.1` (was `^3.4.17`), because releases up to 3.4.18 have a high-severity advisory. DOMPurify sanitises TextMarkdown's and EmailMessage's HTML. Run `npm update dompurify` (or `npm install dompurify@^3.5.1`) in an app on an older lock. The kit's browser and typecheck harnesses are pinned to 3.5.1, and the renderMarkdown XSS corpus passes on it.
  Features affected: core

## v0.105.3

Features affected: settings (re-pinned `sha256:e2c8b2e9…0a50` → `sha256:00b3a478…6b46`: Settings › Setup). No ViewModel changes shape.

### Fixed

- **Settings › Setup's row links to another site open in a new tab.** A row's link (`link.url`) on another origin, such as a provider's dashboard or a guide, gets `target="_blank"` and `rel="noopener noreferrer"`, as a kit Button does since v0.104.1. A link on the app's own origin is unchanged. Browser check: `a form fix opens its modal from Settings → Setup's row…` (`?setting-blockers=surfaces`).
  Features affected: settings

### Docs

- **docs/catalog.md** lists every npm package InputRichText imports: `@tiptap/extension-highlight`, `-subscript`, `-superscript`, `-table`, `-text-align` and `-text-style` were missing from core's row.
- **Notes for tests on Inertia Modal v4 (v0.104.0).** A test that opens a modal URL directly gets the modal's own page, not the page underneath: read the base page's URL from `props._inertiaui_modal.baseUrl`. On a direct visit v4 fades the modal in late, so an accessibility check should wait for the panel to settle before it runs.

## v0.105.2

Features affected: none (no re-pin). No ViewModel changes shape.

### Fixed

- **A short class name in a docblock means the import.** The kit's TypeScript transpiler (both ViewModelTransformer and AttributedDataTransformer) now resolves an unqualified name as PHP does, through the file's `use` imports and then its namespace. Before, a global class of the same name won: in an app with laravel-actions, whose `Action` facade alias is global, `array{add: Action|null}` with `use Tey\Kit\Features\Core\Data\Action;` came out as `undefined | null`, and Pint's `fully_qualified_strict_types` turns the long form back into the short name.
  Features affected: none

## v0.105.1

Features affected: none (no re-pin). No ViewModel changes shape.

### Fixed

- **Optional and deferred props have a type.** The kit's ViewModelTransformer reads a generic `@return` on an Inertia prop object: `OptionalProp<T>` and `DeferProp<T>` become an optional property `name?: T` (Inertia sends them only when asked), and `MergeProp<T>`, `ScrollProp<T>`, `AlwaysProp<T>`, `OnceProp<T>` and `LiveProp<T>` a required `T`. Before, such a prop came out as `unknown` or `undefined`, so a page could not name its generated ViewModel truthfully.
  Features affected: none

## v0.105.0

Features affected: shell (re-pinned `sha256:47882a7a…b07a4` → `sha256:71153133…3f14aa`: PublicShell). No ViewModel changes shape.

### Added

- **An app's own workspace setup in the setup banner.** `Registry::workspaceSetupUsing($steps, $continueUrl)`: `$steps` is `fn (Principal, int $workspaceId): list<ChecklistItem>` and `$continueUrl` a string or `fn (int $workspaceId): string`. They replace the welcome flow's workspace steps in the banner's count and in a manager's Continue setup; the person's own steps still come from the welcome flow, and the banner shows even with the `welcome` route group off. An app that forked the dashboard to show its own setup can use the kit's banner instead (docs/dashboard.md).
  Features affected: none
- **Meter.** `<Meter label :value :max tone value-text />`: an amount against a cap (usage, storage, seats) as one `role="meter"`, with a kit tone for the fill (docs/text.md).
  Features affected: none
- **PageTabs counts.** A tab may carry `count`, drawn small and muted after its label ("Photos 12"), 0 included, and shown in the phone select (docs/shell.md).
  Features affected: none
- **MediaGallery `#item-actions`.** Controls under each tile, given the item, such as a per-photo "Show the customer" switch (docs/media.md).
  Features affected: none
- **PublicShell `footer-layout="split"`.** The © line and credit stacked at the start, the links at the end, over a top rule, stacked on phones (docs/public-shell.md).
  Features affected: shell

### Changed

- **PublicShell clips sideways overflow.** Its root is `overflow-x: clip`, so a full-bleed section (`w-screen`, which counts a classic scrollbar) never scrolls the page sideways. An app can drop its own `overflow-x` rule for this.
  Features affected: shell

## v0.104.2

Features affected: none (no re-pin). No ViewModel changes shape.

### Fixed

- **Deleting a workspace keeps an "every workspace" agent connection working elsewhere.** When the deleted workspace was the connection's default and no other workspace had its own row, the whole connection was deleted, though it still covered the person's other workspaces by membership. Its default now moves to the oldest of those it hasn't been revoked in, chosen under the same workspace and connection locks a revoke takes.
  Features affected: none
- **`kit.mcp.allowed` fails closed.** A rule that throws, or a rule class whose construction throws, now denies the workspace (403 on /mcp, refused consent), as the workspace-create rule does, instead of a 500.
  Features affected: none

## v0.104.1

Features affected: none (no re-pin). No ViewModel changes shape.

### Fixed

- **A link to another site opens it.** Button with an `href` to another origin (an `http(s)` URL), such as a setup row's guide in the dashboard alert's "Fix it", on Settings → Setup or as a fix's link, made an Inertia visit, which can't leave the app, so the click did nothing. It is now a plain link that opens in a new tab (`rel="noopener noreferrer"`), unless `target` says otherwise. Links inside the app are unchanged.
  Features affected: none

### Note for apps with their own setup banner

App rows (the queue, mail, media, RLS and by-hand checks) describe the deployment and are for operators only. Settings → Setup shows them only to an operator, and the kit's dashboard banner never shows them (`Setup::read($principal, appRows: false)`). An app banner that calls `Setup::read($principal)` shows them to operators on the dashboard: pass `appRows: false`, or use the kit's `SetupBanner`.

## v0.104.0

Features affected: core (re-pinned `sha256:a37a48c6…228c7c` → `sha256:b1430d12…fede00`: `kit.css`, and the `@inertiaui/modal-vue` `^4.0.1` and `@inertiajs/vue3` `^3.11` npm ranges). No ViewModel changes shape.

### Changed

- **Modals run on Inertia Modal v4.** The kit now requires `inertiaui/modal` `^4.0.1` and `inertiajs/inertia-laravel` `^3.8`, and its core feature `@inertiaui/modal-vue` `^4.0.1` and `@inertiajs/vue3` `^3.11`. The kit Modal keeps its props, slots and behaviour:
  - On phones a centred `sm`/`md` modal is the package's bottom sheet (`sheet-below="sm"`, with swipe to close); `lg`, `xl`, `full` and slideovers go fullscreen below `sm`. The kit's own matchMedia code for this is gone.
  - A drawer is the package's bottom slideover.
  - Back, a link away and a sheet's swipe now ask before discarding unsaved changes, with the kit's own "Discard your changes?" dialog (Keep editing / Discard & close), as Escape, Close and Cancel already did. A reload gets the browser's prompt (the package's `guard()`). Once the person discards, nothing asks twice.
  - Menus, selects, popovers and confirmations inside a modal render into its panel, which v4's focus trap holds. A select's list in a role=dialog panel (`useNativeDialog: false`) would otherwise lose the pick on click.
  - The backdrop is the package's `--color-iui-modal-backdrop`, set to `--kit-scrim`. Modals sit at z-index 50, level with `--z-dialog`.
  Features affected: core

### Upgrading an app

1. `composer require tey/kit:^0.104 inertiaui/modal:^4.0.1 inertiajs/inertia-laravel:^3.8 -W`, then `npm install @inertiaui/modal-vue@^4.0.1 @inertiajs/vue3@^3.11`.
2. `resources/css/app.css`: after `@import 'tailwindcss';`, add `@import '@inertiaui/modal-vue/theme.css';` and `@import '@inertiaui/modal-vue/shadcn.css';`. Remove the `@source` line for `@inertiaui/modal-vue` (the theme scans the package).
3. `resources/js/app.ts`: replace `withInertiaModal(app)` with `withApp: withModal` in `createInertiaApp()`. An app with its own `setup` wraps its App in `ModalRoot` instead: `h(ModalRoot, null, { default: () => h(App, props) })`. Remove `appElement` from `putConfig()`.
4. A redirect back to the page under a modal now keeps the modal open. A controller action that should close it (a non-form action, such as "Collect all") returns `back()->closeModal()`. Form saves through the kit Modal already close it.
5. `panelClasses`, `paddingClasses` and `back_from_modal` are gone in v4. Use `partClasses` (`{ panel: '…' }`) on a package Modal of your own.

## v0.103.0

Features affected: none (no re-pin). No ViewModel changes shape.

### Added

- **Turnstile for any form** (also in v0.50.6). `Tey\Kit\Turnstile`: `TurnstileVerifier` (bound to `HttpTurnstileVerifier`), `FakeTurnstileVerifier` and `Verdict`, checking a token through teylabs.com's verify endpoint with a per-form `action` and no app secret. `HttpTurnstileVerifier::request($request, $action)` reads the posted token, host and IP. The `Turnstile` Vue component renders the shared widget. Config: `kit.turnstile`. EarlyAccess keeps its own verifier, which also sends the subscribe payload. See docs/turnstile.md.
  Features affected: none

## v0.102.2

Features affected: none (no re-pin). No ViewModel changes shape.

### Fixed

- **A settings page shows its title once on a phone.** Below md, SettingsFrame draws the page title above its section list, and Page now hides its own h1 (still read by screen readers) whenever that h1 has the same text, also inside a nested Page. Before, a nested Page's h1 stayed visible, so the title showed twice.
  Features affected: none

## v0.102.1

Features affected: none (no re-pin). No ViewModel changes shape.

### Fixed

- **Opening an invitation no longer uses up one sent to another address.** With `concierge.invitations.match_email` false, a member who opened an invitation addressed to a different email had it closed as "already a member" on a plain GET. It now stays pending. Accepting it by POST is refused as `wrong_account`: the kit now requires concierge `^0.14.1`.
  Features affected: none

## v0.102.0

Features affected: settings (re-pinned: a new migration and the Email sending page). `MailIdentityView` gains `guide`.

- To adopt it: run the new settings migration (`add_domain_added_at_to_workspace_mail_identities`), republish `Workspace/Settings/Email/Page`, and make sure the scheduler runs. Listen for `SendingDomainVerified` to tell someone a domain verified. Drop any app-registered fix on `mail.domain`; the kit registers it.

### Added

- **Guided sending-domain setup** on Settings → Email sending. The page names the domain's DNS host from its NS records (Cloudflare, GoDaddy, Wix, Squarespace Domains, Namecheap, else a generic guide) with numbered steps and a help link, lists each record as that host wants it typed with its own status and copy buttons, and recommends an optional DMARC record.
  Features affected: settings
- **Background re-check.** `kit:mail-domains:recheck` (scheduled every 10 minutes) checks a pending domain every 10 minutes for 72 hours after it was saved, then daily, and dispatches `SendingDomainVerified` once when it verifies. Sending still switches only once the provider says verified.
  Features affected: settings
- **Setup fix.** The `mail.domain` setup row has a suggestion-level fix, "Finish your email domain", opening Email sending.
  Features affected: settings
- **MCP.** `workspace_mail_identity_read` returns `guide`: the detected host and each record's status.
  Features affected: settings

## v0.101.0

Features affected: none (mail views; no re-pin). No ViewModel changes shape.

- To adopt it: pass `powered_by` (and optionally `url`) in the brand you give `FluentMailMessage::as()`, and call `external()` for mail to people without an account.

### Added

- **Tenant mail leads with the tenant.** In `as($brand)`, `powered_by => ['name' => …, 'url' => …]` makes the footer the tenant's name (no ©, no credit line), then its `postal_address` · `support_email`, then a small "Powered by {name}" linking to `url`; the text part matches. The header links to the brand's `url`, else nowhere, instead of `app.url`. Platform mail is unchanged.
  Features affected: none

## v0.100.0

Features affected: early-access (new migration; no re-pin). No ViewModel changes shape.

- To adopt it: run `php artisan migrate` (adds `early_access_requests.last_contacted_at`, backfilled from `created_at`). To turn retention on, set `kit.early_access.retention_months` (env `KIT_EARLY_ACCESS_RETENTION_MONTHS`) and make sure the scheduler runs.

### Added

- **Early-access retention.** `kit:early-access:prune` deletes the requests of an email whose latest contact is older than `retention_months`, unless that email has a user account (matched case-insensitively, through the user model's own connection); an email's rows go together, and rows with no email or no date are kept. Off by default; when set, it is scheduled daily at 03:30. `--dry-run` only counts.
  Features affected: early-access
- **`last_contacted_at`** (not dropped on rollback, since an app's own table may already have it), set when a request comes in and by `EarlyAccessRequest::recordContact()` when an operator records contact.
  Features affected: early-access

## v0.99.1

Features affected: none (core UI component; no re-pin). No ViewModel changes shape.

### Fixed

- **Breadcrumbs no longer cut short crumbs (v0.99.0 regression).** The crumb link sized to its own content, so a cut narrowed the box and cut again, down to the first letter; a short crumb in a narrow row also got an end ellipsis on top of a middle cut. Now only a long label (over 24 characters, a record name) is cut in the middle, in a link held at the whole label's width by a hidden sizer, with its kept tail capped at half the label. Short labels and the current crumb are end-cut only when they must be, as in v0.98.
  Features affected: none

## v0.99.0

Features affected: none (core UI component; no re-pin). No ViewModel changes shape.

### Changed

- **Breadcrumbs cut a long crumb in the middle.** A non-current crumb renders through MiddleTruncate (at least 12 characters of tail), so "#441 Rose Apothecary bathroom" keeps its end. The max width, the `title` and the link's whole-label name stay; inside the link it is plain text, with no tap to reveal.
  Features affected: none

## v0.98.0

Features affected: none (core UI component; no re-pin). No ViewModel changes shape; `value`, `kind` and `minTail` are unchanged.

### Added

- **MiddleTruncate: tap to reveal.** While cut, a tap, click, Enter or Space shows the whole value inline, wrapped, on touch screens too; another tap, Escape or a tap elsewhere cuts it again. It is a button with `aria-expanded` only while cut, and never inside a link, button, menu, option or tab.
  Features affected: none

## v0.97.0

Features affected: none (core UI component; no re-pin). No ViewModel changes shape.

- To adopt it: replace a hand-made thanks or "done" page with `<DoneState>` (docs/done-state.md).

### Added

- **`DoneState`**: a finished step as a page of its own. A success tick, the page's h1 in the display face, one next-step line, an optional info Alert notice and one secondary action. Covers the done-page pattern: success colour for the tick, the kit's Alert for the notice, a kit Button for the way on, no outer margins, and device-neutral wording.
  Features affected: none
- **EmptyState `size="page"` and `tone="success"`**, which DoneState uses. Defaults are unchanged.
  Features affected: none

## v0.96.0

Features affected: session-ui (no re-pin). No ViewModel changes shape.

- To adopt it: nothing to run. An app that added its own flash-keeping middleware (KeepFlashForThePage) can remove it.

### Fixed

- **A visit's toast waits for its page.** Laravel's flash lives for one more request, so a background request on the same session (polling, a heartbeat, another tab) between a write's redirect and the page's GET used it up, and the toast never showed. `KeepFlashForThePage`, appended to `web` after the Inertia middleware, reflashes on a browser fetch or XHR (`Sec-Fetch-Dest: empty` without `X-Inertia`). An Inertia visit (partial reloads included) or a document load uses the flash; a request without `Sec-Fetch-Dest` behaves as before.
  Features affected: session-ui

## v0.95.2

Features affected: settings (re-pinned `sha256:6f042824…6954` → `sha256:2d8d77ed…02cf`). No ViewModel changes shape.

- To adopt it: run `kit:update plan|apply` for `settings`. An app that framed the reply-to form in its own Modal page can register the kit's page directly again.

### Fixed

- **The reply-to fix form opens as a dialog.** The settings fix route renders its form page as the modal itself, so `Workspace/Settings/Email/ReplyTo/Page` now draws the kit's `<Modal>` (the fix's verb as its title, Cancel and Save in the footer) instead of a bare form appended below the page.
  Features affected: settings
- docs/settings-blockers.md says a fix form page renders `<Modal>` itself, like People's modals.
  Features affected: none

## v0.95.1

Features affected: settings (no re-pin). No ViewModel changes shape.

### Fixed

- **`Suggestions::for` keeps `info` rows again**: v0.95.0 left them out of both lists, but only `Blockers::for` should. Suggestions leave out `ok` and `na`; blockers leave out `ok`, `info` and `na`.
  Features affected: settings

## v0.95.0

Features affected: settings (re-pinned `sha256:1c0305b7…3b74` → `sha256:6f042824…6954`). No ViewModel changes shape.

- To adopt it: run `kit:update plan|apply` for `settings` to publish `Workspace/Settings/Email/ReplyTo/Page`. An app that nulled a link-only fix's `link`, or filtered `Blockers::for` by state, can drop that.

### Added

- **A reply-to fix form.** `Workspace/Settings/Email/ReplyTo/Page` renders Email sending's reply-to without a Card, for a settings fix modal; `MailIdentityController::replyToFix` builds its props. It posts the identity as stored with the new reply-to, so only the reply-to changes.
  Features affected: settings
- **Saving Email sending returns to the page a fix came from** (`FixReturn::to`), else to Settings → Email sending as before.
  Features affected: settings

### Changed

- **A link-only fix has no second "Open settings"**: its verb is the link, so `link` is null.
  Features affected: settings
- **`Blockers::for` and `Suggestions::for` leave out `info` and `na` rows** as well as `ok` ones; those never stop or slow work.
  Features affected: settings

## v0.94.1

Features affected: settings (no re-pin). No ViewModel changes shape.

- To adopt it: name a fix's form after a page your app's page glob finds (`Settings/Email/Key/Page`), and drop any test exclusion added for `SettingFixController`.

### Fixed

- **A suggestion's Dismiss and verb stay on the right** when they wrap below the text on a phone.
  Features affected: none (SettingSuggestion)
- **The fix route's controller is `SettingFixModalController`**, so app tests that skip modal routes by a `ModalController` action name skip it as they do People and Transfer. Only the class name changes.
  Features affected: settings

### Added

- **A page's own wording:** `SettingBlocker` and `SettingSuggestion` take an optional `detail` that replaces the row's text on that page.
  Features affected: none
- docs/settings-blockers.md says a fix's form must be a page the app's page glob resolves, since Inertia's modal renders a page.
  Features affected: none

## v0.94.0

Features affected: settings (Setup Page, Setup, SetupRow, routes), workspace-ui (SetupWidget), session-ui (SetupBanner); re-pinned `settings` `sha256:85d9a3c0…a5ae5c` → `sha256:1c0305b7…0b3b74` and `workspace-ui` `sha256:12e46cb7…0270b7` → `sha256:0d7681ec…2a8f10`. `SetupRow` gains `fixAction`; the banner's `alert` gains `fix`.

- To adopt it: run `kit:update` for the settings and workspace-ui stubs. Register `->fix()` on the setup rows whose missing setting stops work, put `Blockers::for` / `Suggestions::for` in the ViewModels where it matters and draw `<SettingBlockers>`; have each section's save redirect through `FixReturn::to($request, $default)`.

### Added

- **Settings blockers and suggestions.** `Registry::fix($key, $label, $form, $props, $ability, $level)` on a setup row: a verb, a frameless form opened in a modal at `GET /@{workspace}/settings/fix/{key}` (404 unknown or fixless, 403 refused) with props built per request and a same-origin `return`, who may fix it, and `blocker` or `suggestion`. `Blockers::for` and `Suggestions::for` give the rows not ok now, with the fix only for those who may and otherwise who can. `DELETE /@{workspace}/settings/suggestions/{key}` dismisses a suggestion per person, workspace and key. Kit components `SettingBlocker`, `SettingSuggestion` and `SettingBlockers`. Settings → Setup shows the verb on each row with a fix; the dashboard banner's alert carries a blocker's fix, and suggestion rows never raise it. docs/settings-blockers.md.
  Features affected: settings, workspace-ui, session-ui
- **A dismissed suggestion is confirmed by a toast** saying where it still lives (Settings → Setup). `docs/settings-blockers.md` records Jasper's patterns: where a suggestion shows, Dismiss placement and feedback, who sees the fix, and short labels.
  Features affected: settings

## v0.93.0

Features affected: workspace-ui (Dashboard Page, SetupWidget, YouWidget); re-pinned `workspace-ui` `sha256:d85fe4ce…44434f` → `sha256:12e46cb7…0270b7`. session-ui and settings change without a re-pin. `SetupWidget` drops `checklist` and gains `banner`.

- To adopt it: run `kit:update` for the workspace-ui stubs. An app that replaced `kit.setup` or draws `widget.checklist` from it reads `widget.banner` instead; an app's own dashboard component should draw `kit.setup` above its `<WidgetGrid>` (as the kit's Page does) rather than in it.

### Added

- **One dashboard setup banner.** "N of M set up · next: X" with a progress ring, Dismiss directly left of Continue setup, above the widget grid. It counts the workspace's onboarding steps for managers (`settings.write` on the principal's own grant) and the viewer's own steps for everyone. `DELETE /@{workspace}/setup/banner` dismisses it per person per workspace (`user_state` `setup.banner.dismissed`, with the workspace setup rows failing then). After that it returns only as an alert, for managers, when a new row starts failing. The MCP dashboard read carries it.
  Features affected: workspace-ui, session-ui

### Changed

- **`kit.setup` is gated on `dashboard.read`**, not `settings.write`. It is headless and carries `banner`, not `checklist`. The "Set up this workspace" card and the You card's "Finish setting up" section are gone.
  Features affected: workspace-ui
- **`Setup::read()` takes `appRows: false`** to leave out the app's rows even for an operator.
  Features affected: settings

## v0.92.1

Features affected: none (FormActions, a kit component). No ViewModel changes shape.

### Fixed

- **A form's status no longer wraps beside the buttons on a phone.** Below `sm`, FormActions puts a non-empty status ("Unsaved changes", "Saved", an error line) on its own row above Cancel and Save, always on one line (truncated if it must be). Wider screens are unchanged.
  Features affected: none

## v0.92.0

Features affected: none (EmailMessage, a kit component). No ViewModel changes shape.

- To adopt it: nothing to change. An EmailMessage without `limit` now reads as prose; pass `variant="code"` to keep the monospace Message box for machine mail.

### Added

- **EmailMessage reads like a mail client.** A reply's quoted tail (`On … wrote:` and its `> ` lines) folds into a collapsed "Earlier message"; `html` shows the HTML part in a sandboxed frame (no script, nothing remote) with an HTML / Text switch; `from` takes `{name, email}` and shows the name, then the address muted (a `Name <email>` string splits too); attachments take `{name, url, size, type}` alongside plain names, linking out with their size. `splitQuotes()` is in `Kit/Text/emailQuotes.ts`.
  Features affected: none

### Changed

- **EmailMessage's body is prose by default** (`variant="prose"`), text as written. `variant="code"` keeps the TextCode Message box.
  Features affected: none

## v0.91.0

Features affected: shell (WorkspaceSwitcher); re-pinned `shell` `sha256:1beab3a2…6cb86f` → `sha256:47882a7a…ab07a4`. workspaces, session-ui and the Toaster change without a re-pin. ShellData's `workspace` gains `create`.

- To adopt it: take the switcher with `php artisan kit:scaffold shell --diff --only=resources/js/pages/Workspace/Partials/WorkspaceSwitcher.vue`. To decide who may start a workspace at runtime, call `Registry::workspaceCreateUsing(fn (Request $request): bool => ...)`. An app that set `kit.toasts.position` to `bottom-right` to get this default can drop it.

### Added

- **New workspace in the workspace switcher.** The switcher shows the same "New workspace" action as the workspace list (Plus icon), under the same rule: `kit.workspaces.provisioning` = `self_serve` and the host's `/me/workspaces/create` route.
  Features affected: shell, session-ui
- **`Registry::workspaceCreateUsing()`**, a runtime rule on top of that config for the list, the no-workspace page and the switcher alike. A rule that throws is a no. Without one, the config rule alone decides, as before.
  Features affected: workspaces

### Changed

- **Toasts no longer cover page content on desktop.** `auto` resolves to `bottom-right`, above any sticky bar, instead of `top-center`, which could sit over a settings page's first card. Phones stay bottom-centre. An explicit position is unchanged.
  Features affected: none (Toaster)

### Fixed

- **A one-workspace person's dashboard links straight to `/@{workspace}`.** Since v0.90.0, `/` only redirects, so the dashboard's nav link, its breadcrumb and links built with `WorkspaceUrl::to()` or `localise()` for the workspace's root now keep the full form instead of `/`. Other pages keep the short form.
  Features affected: workspaces

## v0.90.0

Features affected: workspace-ui (no re-pin). No ViewModel changes shape.

- To adopt it: set `kit.home_guest` to your marketing page's invokable class (an app that serves `/` itself, such as a SiteHomeController, can drop its own guest branch). A one-workspace person's dashboard now lives at `/@{workspace}`, not `/`.

### Changed

- **The kit's home follows the house's app addresses.** A guest at `/` gets `kit.home_guest` (new; null sends them to sign in, no longer through `/me/workspaces`). Anyone signed in is redirected with a 302 marked `no-store` and `Vary: Cookie`: a person with one workspace to `/@{workspace}` (no longer its dashboard rendered at `/`), else to their last-used workspace, else to `/me` (was `/me/workspaces`).
  Features affected: workspace-ui

## v0.89.0

Features affected: early-access (no re-pin). No ViewModel changes shape.

### Added

- **`kit.early_access.thanks_url`, a thanks page of the app's own.** When set, every outcome a guest sees as thanks (a kept request, a bot, a refused or unreachable check) redirects there with `kit_early_access_sent` flashed, plus `kit_early_access_updates` for a ticked updates box (a bot's tick too). `EarlyAccessForm::thanks()` gives the page `{heading, body, sent, updates}` from the same config. Null keeps the thanks in place of the form.
  Features affected: early-access

## v0.88.2

Features affected: early-access (no re-pin). No ViewModel changes shape.

### Fixed

- **An app's own `early_access` block no longer drops the kit's defaults.** Laravel merges package config one level deep, so a published `config/kit.php` with an `early_access` block lost the shared site key, the verify URL and the kit's wording. Keys the app leaves out or sets to null now take the kit's, at every keyed level; a list the app gives (`fields`, `mail.paragraphs`) still replaces the kit's.
  Features affected: early-access

## v0.88.1

Features affected: session-ui (no re-pin). No ViewModel changes shape.

### Fixed

- **A guest's logo links home.** The guest shell linked the product and `home` to `/me/workspaces`, so a guest clicking the logo on a public page was sent to sign in. Both now use `kit.home`, as the signed-in shell does; the switcher link is unchanged.
  Features affected: session-ui

## v0.88.0

New features: early-access. Features affected: none re-pinned (early-access is new, `sha256:1331a3f6…2b784634`; the catalog base moves `sha256:596e1701…5b79e39` → `sha256:a46257db…3925b47` for its migration block). No ViewModel changes shape.

- To adopt it: add `early-access` to `kit.features`, migrate, run `kit:early-access:hostname` once with `CLOUDFLARE_API_TOKEN` and `CLOUDFLARE_ACCOUNT_ID`, have the teylabs.com lead add the app to `config/notify.php`, then place `EarlyAccessForm` with `EarlyAccessForm::props()` on a public page (docs/early-access.md).

### Added

- **Early access, as a kit feature.** A public form whose extra fields, rules and messages come from `kit.early_access.fields`, with a hidden bot trap (`website`), an unticked "send me updates" box and the thanks shown in place of the form. Each request is checked through teylabs.com's shared Turnstile widget (`verify_url`; the app holds no secret), kept in `early_access_requests` (answers as json, the page's path, `verified`), told to every operator one send at a time and answered with a branded thank-you whose wording, signature and Reply-To are config. A failed mail never loses a request. An unreachable check keeps it unverified; a refused token is treated as a bot; a rate-limited check asks the guest to try again.
  Features affected: early-access
- **`kit:early-access:hostname`** adds the app's hostname to the shared Turnstile widget through Cloudflare's API, keeping every other field and hostname.
  Features affected: early-access
- **An existing `early_access_requests` table is widened, never narrowed.** Missing columns are added, `company`, `trade`, `crew_size`, `phone` and `notes` are copied into `answers`, and `notify_id` is dropped only when it is null on every row.
  Features affected: early-access
- `early_access_requests` is in the shipped `kit.tenancy.rls.except` (no `workspace_id`).
  Features affected: none

## v0.87.1

Features affected: none re-pinned (InlineBrandImages is library code, not a stub). No ViewModel changes shape.

### Fixed

- **Branded mail names its images after the brand.** A client that lists an inline image as an attachment (Gmail on iPhone, sometimes) showed "kit-lockup" with no extension. The lockup is now `{brand name} logo.png` and the mark `{brand name} mark.png` (the extension follows the file's type), from the brand's name, else `app.name`, with characters that break a MIME header stripped. The Content-ID (`kit-lockup@{host}`) and the html's `cid:` reference are unchanged.

## v0.87.0

Features affected: none re-pinned (InlineBrandImages and the kit's mail views are library code, not stubs). No ViewModel changes shape.

- An app that rewrote the lockup's `cid:` in a `MessageSending` listener, or blanked the text header with its own `resources/views/vendor/mail/text/header.blade.php`, can drop either.

### Fixed

- **Branded mail references its inline images on every transport.** The lockup was embedded as `kit-lockup` with `src="cid:kit-lockup"`, which Symfony rewrites to the part's generated Content-ID only when it builds the MIME (SMTP). An API transport such as Resend sends the html as written with the generated Content-ID, so the reference never matched and Gmail showed a "kit-lockup" attachment. The part now carries a fixed Content-ID, `kit-lockup@{app.url's host}`, and the html references it, so both agree on any transport.
- **The plain-text part no longer opens with "{name}: {url}".** The kit's text header prints nothing, so inbox previews start with the message. HTML mail is unchanged.

## v0.86.0

Features affected: `shell` re-pinned `sha256:d8cebc43…052d80f5` → `sha256:1beab3a2…6cb86f` (`pages/Workspace/Partials/Wordmark.vue`, `pages/Workspace/Partials/PublicShell.vue`, `pages/Workspace/Partials/GuestShell.vue`). No ViewModel changes shape.

- Run `kit:update plan|apply` for `shell`. A host that forced the lockup on a phone with its own CSS (`[data-public-header] [data-shell-lockup] { display: flex; }`) can drop it.

### Changed

- **The public header shows the wordmark on a phone.** With the brand lockup on, the lockup's wordmark (or the product's name) showed only from `sm` up, so on a phone the PublicShell and the GuestShell showed the logomark alone. Wordmark takes `every-width`, and both shells pass it: the wordmark now shows at every width. A long name truncates beside Sign in and the appearance switch at 320px instead of overflowing or pushing them onto a second row, and the mark keeps its size. The signed-in Workspace bar is unchanged: it still shows the wordmark from `sm` up.

## v0.85.1

Features affected: none re-pinned (ListRow is a shared component, not a stub). No ViewModel changes shape.

### Fixed

- **ListRow gives its text the full line on a phone.** Below `sm` a row with `#meta`, a switch, `#control` or a `menu` kept them on the text's line, so at 390px a title and description were about two words wide. The text now takes at least 85% of the line, and meta, switch and menu wrap onto a line under it, at the end. A `#leading` grip stays on the title's first line. At `sm` and up, and for plain rows at every width, nothing changes.

## v0.85.0

Features affected: none re-pinned (ListRow is a shared component, not a stub). No ViewModel changes shape.

### Added

- **ListRow menus take page-local actions.** `intercept` names `menu` actions the page performs itself and is passed to RowActions; choosing one emits `act` with the action (RowActions' own event and payload) and makes no visit. Other menu actions visit as before.
- **ListRow's `#leading` slot.** Before the text: a SortableList grip (`grip-in-slot`) or an icon, on the text's first line when the row wraps.

### Fixed

- **ListRow `as="div"` drops its side padding.** Inside a SortableList the row kept the `px-4` it uses on the page ground, beside the list's grip and Move buttons, so at 390px its text column was about 90px wide and titles wrapped to three or four lines. A `div` row now has no side padding; it keeps its `py-3` and its alignment with the grip and buttons. `li` rows are unchanged.

## v0.84.0

Features affected: none re-pinned (ListRow is a shared component, not a stub). No ViewModel changes shape.

### Added

- **ListRow inside a SortableList.** ListRow takes `as` (`li`, the default, or `div`). A SortableList draws each row's `<li>` itself, so a ListRow there was a list item inside a list item, which axe flags; with `as="div"` the markup is valid and the row keeps its switch and menu while the grip, its keys and the Move buttons reorder as before. Every existing ListRow is unchanged (docs/list.md, docs/sortable.md).

## v0.83.0

Features affected: none re-pinned (ListRow is a shared component, not a stub). No ViewModel changes shape.

### Added

- **ListRow takes a switch.** `v-model:on` draws an InputSwitch between the row's text and its actions, keeping its visible On/Off and named by the row's `title`; `switch-disabled` leaves it unchangeable. A `#control` slot puts any other control there instead, and `menu` takes the row's server actions as a RowActions ⋮ menu, drawn last (`noun` names the record in a confirmation). A setting row (a title, a meta line, a switch and a menu) no longer needs a hand-rolled `<li>`. In a card and on the ground it keeps a ListRow's spacing, and at 390px the switch and menu stay on one line. A row without `on`, `#control` or `menu` is unchanged (docs/list.md).

## v0.82.0

Features affected: none re-pinned (the Connections page stub is unchanged). `ConnectionsViewModel`'s table rows gain an optional `createdAt`: additive.

- Run `php artisan migrate`: the package migration `2026_12_03_000609_add_timestamps_to_mcp_connections` adds two nullable columns to `mcp_connections`.

### Added

- **MCP connections record when they were made.** `mcp_connections` gains nullable `created_at` and `updated_at`, set when a connection is approved (consent page or Approve) and `updated_at` when it is refreshed, rebound, narrowed, moved or revoked. Existing connections take `created_at` from their earliest `workspace.connection.approved` audit entry, written in the same transaction as the connection; with none they stay null. Not from `mcp_connection_workspaces.created_at`: 0.76 backfilled those rows with the migration's time. Migration safety: expand-only, nothing dropped or renamed, no lock beyond adding nullable columns; the backfill reads audit entries in chunks and only fills nulls. Rolling back drops both columns.
- **`WorkspaceConnection::live(Builder $query): Builder`.** Limits a query on `mcp_connections` to live connections: unrevoked, with an unrevoked unexpired access token or an unrevoked unexpired refresh token (docs/mcp-consent.md).

### Changed

- **The Agent Integration page lists live connections only.** One whose access and refresh tokens have all lapsed no longer shows as connected; it is left out, as a revoked one is. Connected shows the connection's own `created_at` (the token's before, which a refresh reset), and each row carries `createdAt`.
## v0.81.0

Features affected: none re-pinned. No ViewModel changes shape.

### Fixed

- **SettingsSection follows the card variant.** It always drew a 1px rule between its header, body and footer, so a theme set to the `open` card look (`--kit-card-rule: 0px`) still saw rules on every settings page. Its rules now take `--kit-card-rule` and its title `--kit-card-title`, as a Card's parts do, and it takes the same `variant` prop (`ruled` or `open`) to pick one for a single section. Unset, it looks as before.

## v0.80.0

Features affected: `mcp` re-pinned `sha256:14c2f6d1…55076fbe` → `sha256:f94e9057…ad80e048` (`pages/Mcp/Authorize/Page.vue`); `workspace-ui` re-pinned `sha256:ca57d045…5093844b` → `sha256:d85fe4ce…7e44434f` (`pages/Welcome/WorkspaceTimezone/Page.vue`). No ViewModel changes shape.

- Run `kit:update plan|apply` for `mcp` and `workspace-ui`.

### Changed

- **The consent and welcome timezone headings use the display face.** The agent consent page's "Connect …" and the welcome timezone step's heading drew `text-xl font-medium` with no `font-display`, so a theme that sets its heading face on `.font-display` left them in the body face. They now match the other guest and welcome headings: `font-display text-2xl font-semibold tracking-tight`.

## v0.79.0

Features affected: `workspace-ui` re-pinned `sha256:b330e9ec…2a421e11` → `sha256:ca57d045…5093844b` (`pages/Workspace/Dashboard/Partials/YouWidget.vue`, `pages/Workspace/Dashboard/Partials/SetupWidget.vue`). No ViewModel changes shape; `ChecklistItem` is unchanged.

- Run `kit:update plan|apply` for `workspace-ui`: the dashboard's setup steps draw as one link per step.

### Added

- **`Checklist variant="setup"`, a setup list of whole-row links.** A progress line ("1 of 2 done" on a labelled progress bar), then each open step as one link with its name, its detail and a chevron, so no step carries a "Set up" button. The first required open step is marked as the next one (`aria-current="step"`). Optional steps follow the required ones with a dashed marker and count only once done. Skipped steps come last. Done steps fold into one "Done:" line. A failed step keeps its place in the destructive colour, with its reason. New `labels` keys: `next` and `doneList`. The `list` and `steps` variants are unchanged.

### Changed

- **The dashboard's You card ("Finish setting up") and "Set up this workspace" card use the setup list.** Before, each step was a circle, a title, a sentence and a "Set up" button. The setup card's header now links "Step by step" to the guided welcome flow (`SetupWidget::actions()`).

## v0.78.1

Features affected: none re-pinned. No ViewModel changes shape.

### Fixed

- **A form that submits to another page no longer throws.** With `applyFormDefaults()` (which `bridgeInertiaUIToasts()` runs), a `<Form>` whose successful submit lands on another page, such as sign-in, made Inertia take the new defaults from the unmounted form: `new FormData(null)` rejected with "Failed to construct 'FormData'". Users saw nothing, but browser tests that record unhandled rejections failed. A `<Form>` now turns its own `setDefaultsOnSuccess` off as it unmounts. The bug is in Inertia's `<Form>` (3.x, up to 3.11.0).

## v0.78.0

Features affected: `shell` re-pinned `sha256:a9ed46a7…266dfc80` → `sha256:d8cebc43…052d80f5` (`pages/Workspace/Layout.vue`). No ViewModel changes shape.

- Run `kit:update plan|apply` for `shell`: printing a page leaves out the shell's chrome.

### Changed

- **The Workspace shell prints only the page.** In print, the header (with the environment edge), the breadcrumb bar, the `subNav="strip"` module strip (now `data-shell-strip`), the "Back" strip, the `footer` slot and the skip link are hidden, and the content column drops its width cap and side padding, so the page prints full width. A `fill` page no longer clips to one screen height when printed. `<Page>`'s module tabs are hidden in print too; tabs a page draws itself with its own `<PageTabs>` still print.

## v0.77.1

Features affected: none re-pinned. No ViewModel changes shape.

### Fixed

- **Confirm dialogs say "Cancel".** `DropdownConfirm` and `DropdownDelete` labelled their dismiss button "Nevermind"; it now says "Cancel", as every other kit dialog does.

## v0.77.0

Features affected: `mcp` re-pinned `sha256:70cc9690…a3dbdcf` → `sha256:14c2f6d1…076fbe` (`pages/Mcp/Authorize/Page.vue`). `AuthorizeViewModel` does not change shape. One new package migration (`mcp`): run `php artisan migrate`.

- Run `kit:update plan|apply` for `mcp`: the consent page offers workspace checkboxes to a person with several workspaces. With one workspace it is unchanged.

### Added

- **Choose workspaces when connecting an agent** ([docs/mcp-workspaces.md › Choosing workspaces at consent](docs/mcp-workspaces.md#choosing-workspaces-at-consent)). The consent page lists each workspace the person may connect an agent to (active member, connection ability, `kit.mcp.allowed`), the current one ticked. Each chosen workspace gets a row with the consented scopes, audited there. A forged or unusable workspace id refuses the whole approval (403).
- **Every workspace, including new ones.** `mcp_connections.all_workspaces` (new migration) holds the consented non-explicit scopes; a workspace joined later is covered while the person is an active member, checked at call time with their role and `kit.mcp.allowed`, and revocable there like any other.

### Changed

- The consent page no longer offers a workspace `kit.mcp.allowed` keeps agents out of.
- A queued run re-checks `kit.mcp.allowed` for its workspace when it starts: one queued before agents were kept out fails with `connection_denied`.
- The AI assistants page and skipped consent find an every-workspace connection in a workspace its person joined later, so its owners can revoke it there.
- **Tests.** `test:mcp-authorize`: two workspaces approved, every workspace, a forged id beside a real one, a non-numeric id, the older single-`workspace` post, a disallowed workspace not offered. `test:mcp-workspaces`: a workspace joined later is covered under its own role, `allowed` and per-workspace revoke apply, a lapsed membership ends it.

## v0.76.0

Features affected: none re-pinned. No ViewModel changes shape. One new package migration (`mcp`): run `php artisan migrate`.

### Added

- **One MCP connection across several workspaces** ([docs/mcp-workspaces.md](docs/mcp-workspaces.md)). A connection now covers its default workspace (the one picked at consent, as before) and any workspace added to it. A new table, `mcp_connection_workspaces`, holds one row per workspace with that workspace's scopes and its own revocation. The migration backfills one row for every existing connection, and `mcp_intents` gains `workspace_id`.
- **A `workspace` argument on every tool call.** A slug names the workspace the call runs in, through `Workspaces::run()` (tenant context and RLS), as the person under their role there. Calls that name none run in the default. A workspace the connection does not cover (live), where the person is not an active member allowed the connection ability, or that `kit.mcp.allowed` keeps agents out of, is `not_found`, and nothing is entered. `WorkspaceServer` strips the argument before tools see it, so tools need no change.
- **`workspaces_list`**: the covered workspaces with slug, name, the person's role there and which is the default. Listed only while the connection covers more than one workspace.
- **tools/list is the union** for a multi-workspace connection: each tool usable in at least one covered workspace, with `_meta.workspaces`, a "Usable in:" note on its description and the optional `workspace` property. `kit.mcp.max_workspaces` (25) caps the workspaces gated for one list. The cached list is dropped when a workspace is added, revoked or narrowed.
- **`WorkspaceConnection::extend($principal, $workspaceId)`** for a host tool that opens a workspace over MCP. Call it from inside the already-confirmed tool call, after the host's action. It never revives a workspace an owner revoked and never carries an explicit grant. It is audited as `workspace.connection.extended`.

### Changed

- **Revoke, remove grant and workspace deletion are per workspace.** Revoking in one workspace leaves the connection and its token working in the others, and moves the default when needed. Revoking the last workspace revokes the connection and its token, as before. Deleting a workspace keeps a connection that still covers another one.
- **Confirmation and intents are per workspace.** A multi-workspace connection's summary names the workspace ("(in Beta)"). A `confirm_token` is bound to the workspace it was minted in. The same `intent_key` is its own in each workspace.
- **Single-workspace connections are unchanged**: same list, calls, summaries and tokens.
- `mcp_connection_workspaces` is added to the shipped `kit.tenancy.rls.except`; an app with its own `except` must list it ([docs/rls.md](docs/rls.md#shared-tables-except)).
- **Tests.** New `test:mcp-workspaces`: cross-workspace isolation (another person's slug, an uncovered workspace, a deleted one, an unknown one), viewer in one workspace and owner in another through list notes and calls, `allowed` off in one workspace only and in the default only, revoke in one workspace and in the last one, deletion of the default (and the cached list dropping it), a default whose own row is revoked, a refused slug entering nothing, confirm tokens and intents per workspace, `extend()`, and the migration's backfill. `test:migrations` checks the backfill on an upgraded app and accepts tables in the shipped `rls.except`.

## v0.75.1

Features affected: none re-pinned. No ViewModel changes shape.

### Fixed

- **A reused tools/list keeps every tool usable.** `kit.mcp.list_cache_seconds` cached the PHP result, whose input schemas hold objects (an empty `properties` is a `stdClass`). On a cache store that unserializes without allowed classes (`cache.serializable_classes` false, the starter's default), the reused list came back with `__PHP_Incomplete_Class`, and clients refused every tool after the first list. The list is now cached as the JSON the client receives and decoded with objects kept, so an empty `properties` stays `{}`. An app that set `list_cache_seconds` to 0 to work around it can turn the cache back on.

## v0.75.0

Features affected: none re-pinned. No ViewModel changes shape.

### Fixed

- **The runtime role is granted the tables again after every migrate** ([docs/rls.md › Grants after every migrate](docs/rls.md#setup)). With RLS on, the runtime role was granted only when `kit:rls:role` ran, and later tables relied on that login's default privileges. A table created by another login, or before those default privileges were in place, answered "permission denied" to the app. Each `migrate` (also one with nothing to run) now calls the new `Rls::grantExisting()` on the migrating connection: schema usage, DML on every table, `USAGE, SELECT, UPDATE` on the sequences, and default privileges `FOR ROLE current_user` for both. It never creates or alters the role, is idempotent, and is skipped when the runtime connection logs in as the migrating login or the role does not exist. Unit tests skip it unless `kit.deploy.sync_in_tests` is on, as the catalog sync. A refused grant fails the migrate.
- **`kit:rls:role` sets the default privileges of every table owner it may.** It also sets them `FOR ROLE` each other login that owns tables in the schema, and prints a warning, without failing, where it may not. `Rls::grantRuntimeRole()` returns those warnings (it returned nothing).
- **`kit:preflight` names the tables and sequences the runtime role cannot use**: a table missing any of `SELECT, INSERT, UPDATE, DELETE`, or a sequence without `USAGE`, up to five named with the count.
  - **Tests.** `test:rls`: a table a second owner login creates is refused to the runtime role and named by the preflight with its sequence; that login's next migrate, with nothing to run and then with a new table, grants both and its later tables; `grantExisting()` skips the migrating login and a missing role; `kit:rls:role` sets the other owner's default privileges, and warns, inside a transaction too, where it may not.

## v0.74.0

Features affected: `workspace-ui` re-pinned `sha256:0de7fd8b…39a33b` → `sha256:b330e9ec…421e11` (`pages/Workspace/Sections/Index/Page.vue`). `SectionsViewModel` sections gain `keywords`.

- Run `kit:update plan|apply` for `workspace-ui`: the settings home's search box also finds a section by its search words, as the header palette does.

### Added

- **Search words on settings sections** ([docs/settings-section.md › Search words](docs/settings-section.md#search-words)). `Registry::settingsSection(…, keywords: [...])` gives a section extra words its search finds it by, beyond its label, description and group; `placeSettingsSection(…, keywords: [...])` adds an app's words to any section, the kit's included. Both are lower-cased and de-duplicated, and every word of a search must still match. `SettingsSections::matches()` (the header palette's `kit.settings` provider) and the settings home's box both read them, so typing "mcp" finds Agent Integration.
- The kit's own sections carry search words: Agent Integration (`mcp`, `api`, `agent`, `agents`, `token`, `oauth`, `claude`, `chatgpt`, `assistant`, `integration`), General, Email sending, Setup, People, Profile, Password, Security, Workspaces and both deletions.

## v0.73.0

Features affected: `workspace-ui` re-pinned `sha256:450e0a80…52283` → `sha256:0de7fd8b…a33b` (`pages/Workspace/Sections/Index/Page.vue`). No ViewModel changes shape.

- Run `kit:update plan|apply` for `workspace-ui` where `kit.settings.home` is on: the home's no-match and nothing-opened states change, and its sidebar folds on phones. The landing without the home is unchanged.

### Changed

- **The settings home on a phone puts the page first** ([docs/settings-section.md › Settings home](docs/settings-section.md#settings-home)). `SettingsFrame` takes `collapse`: below md its section list sits behind an "All sections" button (closed at first, `aria-expanded`), so the home's search and shortcuts are no longer two screens down under a long sidebar. The home sets it; settings pages and module sidebars are unchanged (found in HC's QA at 390px).
- **The home's empty states are EmptyStates.** A search with no match shows a compact EmptyState ("No settings match"), and "Recently opened" always shows, with "Nothing opened yet" until a settings page has been opened on this device.

## v0.72.0

Features affected: none re-pinned. No ViewModel changes shape.

### Changed

- **Saved forms stop being dirty in every app** ([docs/submit-form.md](docs/submit-form.md#saved-forms-are-no-longer-dirty-applyformdefaults)). `bridgeInertiaUIToasts()`, which every app entry on the default `inertiaui` toasts driver already calls, now applies `applyFormDefaults()` too, so every Inertia `<Form>` takes `set-defaults-on-success` by default: after a successful save the form is no longer dirty, and "Unsaved changes" and the leave-page prompt stop. It used to be an opt-in line in each app's entry, and most apps had missed it. A form can still opt out with `:set-defaults-on-success="false"`; an entry that still calls `applyFormDefaults()` changes nothing. An app on `kit.toasts.driver` `kit` still calls `applyFormDefaults()` itself.

## v0.70.0

Features affected: `mcp` re-pinned `sha256:392587b2…52f2c6` → `sha256:70cc9690…3dbdcf` (`pages/Workspace/Settings/Connections/Page.vue`). `ConnectionsViewModel` gains `cards`.

- Run `kit:update plan|apply` for `mcp`: the connections page leaves out the address and the cards when `kit.mcp.page.cards` is false, and is unchanged otherwise.

### Added

- **A list-only connections page** ([docs/mcp-consent.md › Placing the page](docs/mcp-consent.md#placing-the-page)). `kit.mcp.page.cards` (default true) false shows only the connections, with revoke, and no address or "add an agent" cards, for a page placed under an app's own connect page so the steps don't show twice (found in Bluecone's agent-connect port).

## v0.69.0

Features affected: none re-pinned. No ViewModel changes shape.

### Added

- **Confirmation by elicitation** ([docs/mcp-tools.md › Confirmation](docs/mcp-tools.md#confirmation)). A destructive tool called by a client that declares form elicitation in the call's `_meta` client capabilities (`elicitation: {}` or `elicitation.form`, MCP 2026-07-28) answers `resultType: "input_required"` with an `elicitation/create` yes/no form showing its summary, and a `requestState` encrypted with the app key, good for one retry within 300 seconds. The retry runs only on `accept` with yes. A decline, a cancel, a no, or a missing, expired, reused or tampered state is `confirmation_declined` (new in `ConsentGate::CODES`). Legacy calls (no `_meta`, as from clients that still send `initialize`), clients without form elicitation, and tools served by another server class keep the `confirm_token` flow. `WorkspaceServer` carries the round trip: it hands a call's `inputResponses` and `requestState` to the gate and sends the gate's `input_required` in place of laravel/mcp's `complete` result.
- `ToolCalled` gains `confirmation`: `'elicitation'`, `'token'`, or null when none was asked. A queued tool's job-time `ToolCalled` carries the confirmation given when it was queued.

### Changed

- A `confirm_token` is now also bound to its summary: a summary that changes between the two calls is `confirmation_invalid`. `CONFIRM_TTL` stays 300.

## v0.68.0

Features affected: `mcp` re-pinned `sha256:d2a355b7…7dbe5a` → `sha256:392587b2…52f2c6` (`pages/Workspace/Settings/Connections/Page.vue`). `ConnectionsViewModel` gains `allowed`.

- Run `kit:update plan|apply` for `mcp`: the Agent Integration page hides the address and the cards when agents may not connect to the workspace, and draws as before otherwise.

### Added

- **Which workspaces agents may use** ([docs/mcp-consent.md › Which workspaces agents may use](docs/mcp-consent.md#which-workspaces-agents-may-use)). `kit.mcp.allowed`, null by default (every workspace, as before), or a callable or invokable class-string `fn (int $workspaceId): bool`, asked on every request. Refused, consent and approval answer `connection_denied` (403), every `/mcp` request answers 403 before the call runs (in host consent mode too), and the Agent Integration page still lists connections to revoke, saying agents can't connect.
- **Placing the page** ([docs/mcp-consent.md › Placing the page](docs/mcp-consent.md#placing-the-page)). `kit.mcp.page`: `section` false leaves the page out of the settings sections, `parent` names its breadcrumb parent's route and `title` its heading. The defaults keep today's page.

## v0.67.0

Features affected: `workspace-ui` re-pinned `sha256:9475d817…6214f7` → `sha256:450e0a80…952283` (`pages/Workspace/Sections/Index/Page.vue`). `SectionsViewModel` gains `home` and `shortcuts`.

- Run `kit:update plan|apply` for `workspace-ui`: the landing page draws the settings home when it is on, and the card grid as before when it is off.

### Added

- **A settings home** ([docs/settings-section.md › Settings home](docs/settings-section.md#settings-home)). With `kit.settings.home` on, the workspace settings landing draws the settings sidebar, led by a home item of its own (`house`), with a search over the sections, the sections recently opened on this device and `kit.settings.shortcuts`. `kit.settings.title` names the landing, its crumb and its home item (an app that calls its settings Admin). Off by default: the landing stays the card grid.
- **One settings search.** While the home is on, `kit.settings` is a search provider: the header palette finds the sections the viewer may open by every word of the term in their label, description or group (`SettingsSections::matches()`), the rule the home's own box applies to the same list.
- **Link sections.** `settingsSection(…, link: 'billing')` lists a page that lives in its own layout (a module such as Billing) among the workspace's settings; the landing, the sidebar and search open it there, and no settings route is registered for it.
- `house` joins the section icons.

## v0.66.0

Features affected: none re-pinned. No ViewModel changes shape.

### Added

- **Month names in date fields** ([docs/date-pickers.md](docs/date-pickers.md#showing-the-month-by-name-format)): `InputDate`, `InputDateRange` and `InputCalendarDate` take `format`: `numeric` (the default, unchanged), `short` ("1 Oct 2026") or `long` ("1 October 2026"). `short` and `long` are the viewer's locale's date styles, the same text `DateTime` shows, so the segments follow that order (day, month, year in en-GB and fr-CA; "Oct 1, 2026" in en-US and en-CA) instead of the numeric one, which read ambiguously for Canadians (found in the ops port). The segments stay reka-ui's spinbuttons: digits and the arrows work as before, the start of a month's name picks it, and the month still announces "10 - October". The hidden input still submits `YYYY-MM-DD`. The default stays `numeric`, since the kit has no app-wide date format to follow and a new default would change every date field at once. A browser check (`?date-format`) types a date and reads the field and the hidden input.

## v0.65.0

Features affected: none re-pinned. No ViewModel changes shape.

### Added

- **An app places the kit's own settings sections.** `Registry::placeSettingsSection($scope, $key, label:, description:, group:, order:, icon:)` gives a section another provider registers (General, Email sending, People, Setup) a new label, description, group, order or icon; a null argument keeps what was registered, and its key, address and ability never change. It applies wherever the section is read: the landing page, the settings sidebar, and the kit page's own title and breadcrumb (`Registry::settingsSectionLabel()`), so the sidebar and the page never disagree. It can be called before or after the section registers. Placing a section twice refuses; a placement nothing registers is ignored and warned about by `checkIcons()`, as is a placed icon outside `ICONS`. Without a placement, nothing changes. Docs: settings-section.md.

## v0.64.0

Features affected: `core` re-pinned `sha256:392b935b…a0eba0` → `sha256:a37a48c6…228c7c`. No ViewModel changes shape.

- Run `kit:update plan|apply` for `core`: `Kit/Form/InputRichText.vue` and `Kit/Form/richText.ts` take more `allow` values (below). Core now also lists `@tiptap/extension-table`, `@tiptap/extension-highlight`, `@tiptap/extension-subscript` and `@tiptap/extension-superscript` (`^3.32.0`) under `requires.npm`, so add them to `package.json`.

### Added

- **Fuller notes in `InputRichText`** ([docs/input-rich-text.md](docs/input-rich-text.md)): `allow` takes `headings` (levels 1 and 4–6), `underline`, `codeBlock` (an optional `language`, checked by `isSafeCodeLanguage`), `horizontalRule`, `table` (cells with `colspan` and `rowspan` 1–20, `isSafeCellSpan`; no widths or styles), `highlight` (no colour, or one `isSafeColor` accepts) and `subscript` and `superscript` (never together). Each adds its node or mark, its rule in both directions, and a toolbar control (`RICH_TEXT_TOOLS` gains `heading1`, `heading4`–`heading6`, `underline`, `subscript`, `superscript`, `highlight`, `codeBlock`, `horizontalRule` and `table`, a menu to insert a table, add or delete a row or column and delete it). A document outside the field's allowance still locks the field with `content-error`. Off by default: a field without them keeps the same schema, validation and toolbar. Your server must allow the same set. A browser check (`?rich-text-full`) inserts a table and a code block through the toolbar.

## v0.63.4

Features affected: none re-pinned. No ViewModel changes shape.

### Fixed

- **Row and section actions run when the page doesn't listen.** `ListRow`, `DetailSection`, `PageSection`, `SectionHeader`, `SettingsSection`, `ConnectionCard`, `EmptyState`, `WorkbenchActions` and the Workbench's action bar always listened to their ActionBar and re-emitted `action`. ActionBar runs an action itself only when nobody listens, so on a page without an `@action` handler (or `useActionRunner` and `ActionDialogs`) those buttons did nothing: no visit, no confirmation, and feature tests still passed (found in the ops port: Stop follow-ups did nothing). Each now forwards `action` only when its own host listens (`forwardAction`, as `Page` already did), so an unlistened button visits, asks its confirmation or opens its form as a header action does. A page that listens still gets every action and runs it itself. DataTable's row actions (`RowActions`) ran their own visits already and are unchanged. A browser check (`?handoff`) clicks each wrapper with and without a listener.

## v0.63.3

Features affected: none re-pinned. No ViewModel changes shape.

### Fixed

- **`kit:permissions:sync` creates permissions without reloading spatie's cache.** It created each missing permission with spatie's static `Permission::create()`, whose duplicate check reads the permission cache that the previous create's save had just cleared, so a fresh sync reloaded every permission once per create (HubCommons counted 73 full loads for 71 permissions, about 1.4 s of PHP). `run()` already holds the existing permissions, so it now creates through the model's query. The report, the grants and the recorded defaults are unchanged.

## v0.63.2

Features affected: none re-pinned. No ViewModel changes shape.

### Fixed

- **`kit:permissions:sync` is fast on a fresh database.** `PermissionSync::run()` checked each default grant with spatie's `hasPermissionTo()`, which reloads the whole permission cache after every create or grant, so a fresh sync slowed with the square of the permission count (HubCommons measured 2.9 s and about 1,050 queries for 71 permissions, run in 160 test files' setup). It now reads the permissions, the recorded defaults and each role's grants once, writes grants straight to `role_has_permissions`, and forgets the cache once at the end, as before. With 71 synthetic permissions on SQLite: 942 → 410 queries and 853 → 48 ms fresh, 245 → 13 queries on a re-run. The report, the grants and the recorded defaults are unchanged.

## v0.63.1

Features affected: none re-pinned. No ViewModel changes shape.

### Fixed

- **Under `inertiaui`, a toast is announced once.** inertiaui/notifications has its own polite and assertive regions and announces every toast in them, so the kit's regions read each kit toast a second time (found by Bluecone). The kit now hands the package its level as the toast's `politeness` (flashed and `kit:toast:show` toasts alike) and announces only under Sonner. The level still follows the type, and `->politeness()` still overrides it.

## v0.63.0

Features affected: none re-pinned. No ViewModel changes shape. The toast payload gains `politeness`.

### Added

- **Toasts are announced at their aria-live level.** Success and info toasts are polite (read at the next pause). Warning and error are assertive (read at once). Until now every toast was polite, so an error was announced as quietly as "Saved". `Toast::...->politeness('polite'|'assertive')` overrides the type for one toast. The Toaster announces each kit toast from its own two screen-reader regions (`aria-live` polite and assertive, with no role, so a page's `getByRole('alert')` is unaffected), and mutes Sonner's always-polite region so nothing is read twice. Under `inertiaui`, the level travels as `data.kit.politeness`. See docs/toasts.md#how-a-screen-reader-hears-it.

### Changed

- **An assertive toast is never cut short.** A warning or error with a configured timeout, or a toast made assertive, stays at least 8 seconds (`Toast::ACTION_DURATION`). Persistent ones stay persistent. An app's test that compares a toast's whole payload, or `data.kit` exactly, now sees `politeness` too.
- **The anchored "✓" bubble is hidden from screen readers.** The polite region announces its message instead, so it isn't read twice.

## v0.62.3

Features affected: workspace-ui re-pinned (`sha256:69736abf…` → `sha256:9475d817…`). No ViewModel changes shape.

### Changed

- **The dashboard You widget's Edit link is quiet.** It takes the muted tone, turning to the ink colour and underlining on hover, instead of `text-primary`, so it passes standards' `ui.quiet-links` and an app no longer edits the stub (and fails Kit parity) to fix it. The other kit stubs carry no primary-coloured text links.

## v0.62.2

Features affected: none re-pinned. No ViewModel changes shape.

### Fixed

- **Top toasts clear the page title and a public layout's header.** A top toast now starts below whatever sits at the top of the screen as it shows: the shell's pinned top, a layout's own header bar (a public layout sets no `--shell-top`, so toasts sat over its bar) and the page's title row, so a long title such as "Page not found" no longer runs under it. Only boxes in the top third count, so a tall hero never pushes toasts down. Both drivers.

## v0.62.1

Features affected: none re-pinned. No ViewModel changes shape.

### Changed

- **The new-version notice is an info toast.** "A new version is available." now uses the info treatment instead of the default grey dot, and with `kit.toasts.driver` `inertiaui` it opens at the kit's resolved position under the shell's pinned top, like every other kit toast, so it no longer sits over the page title.

## v0.62.0

Features affected: none re-pinned. No ViewModel changes shape.

### Added

- **Dashboard widget parts.** `WidgetRow`: a widget's list row in two lines at most, its badges capped at two with "+N" (named for screen readers), one ghost action and a ⋯ menu. `StatusBar` (a stacked bar and a linked legend) and `StatPair` (two figures with comparison lines) for the aside's summary cards. docs/widgets.md gains "Dashboard rules": one filled button per dashboard, a capped first page with its see-all in the footer, pill tabs and an InlineDropdown sort, an inline Alert for a state the viewer can fix.

## v0.61.0

Features affected: none re-pinned. No ViewModel changes shape.

### Changed

- **The app schedules `kit:deliver-sweep`, not the kit.** The kit no longer adds it to the scheduler, and `kit.deliver.sweep` (0.60.0) is gone. An app that schedules sends adds `Schedule::command('kit:deliver-sweep')` at its own frequency in `routes/console.php`; an app that doesn't needs nothing. A new Setup row (`deliver.sweep`) fails while scheduled sends wait and nothing schedules it (docs/deliver.md, "The sweep's schedule").

## v0.60.1

Features affected: none re-pinned. No ViewModel changes shape.

### Fixed

- **InputSelect follows its form's reset.** A reset (Cancel on a kit form, or a native `reset`) returns it to the value its parent last gave it, at mount or set since, not to a person's choice, as `InputNumber` returns to its `defaultValue`. Since 0.57.5 the field kept showing the old pick while its hidden input was emptied.

## v0.60.0

Features affected: none re-pinned. No ViewModel changes shape.

### Added

- **`kit.deliver.sweep` sets or turns off the deliver sweep's schedule.** A cron expression (every minute by default), or `false` (`KIT_DELIVER_SWEEP=false`) to leave `kit:deliver-sweep` off the schedule, so an app that scales to zero can sleep (docs/deliver.md).

### Fixed

- **`kit:rls:role` is re-runnable where the owner is not a superuser** (Neon, Laravel Cloud). On an existing role it alters only the attributes that differ from the runtime shape. A re-run used to issue `ALTER ROLE ... NOSUPERUSER NOBYPASSRLS` regardless, which such an owner may not run, and failed with "permission denied to alter role".
- docs/deploy.md: Laravel Cloud's probes hit `/up` with the pod IP as `Host`, which an app pinning `trustHosts()` answers 400; use TCP probes.

## v0.59.0

Features affected: none re-pinned. No ViewModel changes shape.

### Added

- **`Toast::position()` places one toast.** `top-center`, `top-right`, `bottom-right` or `bottom-center` on desktop, over the app's `kit.toasts.position`; anything else is refused. Toasts with different positions show as separate stacks at once, each offset below the shell's header or above the sticky bars. On phones every toast stays in one bottom-center stack. The `inertiaui` driver passes it to the package's per-toast position (docs/toasts.md, "One toast elsewhere").

### Fixed

- **Bottom toasts clear an open Modal's footer** when it sits at the viewport's foot (a full-screen modal on a phone). ModalPanel's footer carries `data-modal-footer`.

## v0.58.0

Features affected: none re-pinned. No ViewModel changes shape.

### Changed

- **Toasts default to top-centre on desktop.** `kit.toasts.position` `auto` now resolves to `top-center` (below the shell's header) at every desktop width, instead of bottom-right, top-right or top-centre depending on the page's pinned bars and header actions. Phones stay at bottom-centre, above the pinned bars. An app that set `KIT_TOASTS_POSITION` keeps its position.

## v0.57.5

Features affected: none re-pinned. No ViewModel changes shape.

### Fixed

- **InputSelect keeps its own value.** It now uses `defineModel`, as `InputCheckbox` does. A select bound one way (`:model-value` without `@update:model-value`) used to drop every choice: the field kept showing the old value and posted it. It now shows and posts the choice, and still takes a new value from the parent. `v-model` behaves as before.
- **InputSelect leaves out an option whose value is `''`.** Such an option threw inside the list. It is now left out, and in development a console warning names the field and the option, pointing to `placeholder` and `clearable` (docs/form-fields.md).
- **A clearable InputSelect on a `''` model shows no Clear.** `''` counts as no value, so the placeholder shows and there is nothing to clear.

## v0.57.4

Features affected: none re-pinned. No ViewModel changes shape.

### Fixed

- **kit-imagick strips metadata on the pipelines it hands on.** A pipeline the driver doesn't encode itself, such as `cover()`, `contain()` or a WebP or AVIF output, went to the framework's Imagick driver, whose Intervention manager is built with `strip` off. Those outputs kept the source's EXIF, GPS included, even with `kit.images.strip_metadata` on. The hand-off now builds the manager with `strip` set from `strip_metadata`. Images stored before this release keep whatever metadata they were written with; regenerate their conversions to clean them.

### Changed

- `intervention/image` `^4.2` is a dev dependency, so the kit's image check runs the hand-off path.

## v0.57.3

Features affected: settings re-pinned (`sha256:ea5e22e0…` → `sha256:85d9a3c0…`). No ViewModel changes shape.

### Fixed

- **Settings › Setup passes a host's lint and standards gates as scaffolded.** The page's region is the kit's `PageSection` (title and description), not a hand-rolled section with its own h2, which `standards:check` flagged as `ui.primitive-pointers`. Its grouping loop is an if/else instead of a ternary statement (`@typescript-eslint/no-unused-expressions`), with a blank line before it. On a tinted page ground the section's header now sits above its card, as on the other settings pages, and its groups stack at the section's rhythm.

## v0.57.2

Features affected: session-ui re-pinned (`sha256:2c035f05…` → `sha256:3fd2fcbd…`). No ViewModel changes shape.

### Fixed

- **Register renders when its payload has no `legal` key.** The page checks `legal?.length`, so a host still on a bundle or view model from before 0.57.0 shows the form with no legal line instead of a blank page.

## v0.57.1

Features affected: none re-pinned. No ViewModel changes shape.

### Fixed

- **RLS leaves Concierge's support-session tables alone.** `support_grants` and `support_sessions` (Concierge 0.14's support sessions) join `kit.tenancy.rls.except`, beside the membership tables: an operator starts and ends a session from outside the workspace. Without them, an app with RLS on and support sessions on failed the preflight's unprotected-tables check. An app that published `config/kit.php` adds both to its own `except` (docs/rls.md, "Shared tables").

### Changed

- The kit's own checks run on Concierge 0.14 (dev dependency `^0.12` → `^0.14`). The request-memo check now starts each simulated request with fresh scoped bindings, as the HTTP kernel does, and expects the account to be read once with the kit's memo off too, since Concierge 0.13+ memoizes it itself.

## v0.57.0

Features affected: session-ui (Auth/Register page stub), re-pinned sha256:079257818cd8f457a4ae630208bc0dfdc042e85fc2a112b1ee3aa7455218675c → sha256:2c035f0571e5f2bd81f848b0dbd998c6a1925fec6149d7619a0a0365d3c7c371. RegisterViewModel gains `legal`.

### Added

- **Create an account can link the terms a sign-up accepts.** `RegisterViewModel`'s new `legal` (a list of `{label, url}`, empty by default) shows one line under the button: "Creating an account accepts the terms of service and privacy policy.", each document linked. An app passes it from its own `Fortify::registerView`. Without it the page is unchanged. A host that published the Register page republishes it to get the line.

## v0.56.0

Features affected: none re-pinned. No ViewModel changes shape.

### Added

- **`kit.brand.bar_marker`: the ink header's current-page marker colour.** A #rrggbb sets the marker on an ink header alone, so an app can mark the current page in a colour other than its accent; the bar's focus ring stays the bar accent. Unset (the default), nothing changes: the marker is the first of accent, accent_dark and accent_strong with 3:1 on the ink. `Brand::contrastProblems()` reports a `bar_marker` below 3:1 on the ink.

## v0.55.0

Features affected: none re-pinned. No ViewModel changes shape.

### Added

- **Audit entries made during a support session say so.** With Concierge's support sessions (0.14+, off by default), `Audit::write` records a write made while support is signed in as the person with `details.via = {kind: 'support', session_id, operator_id}`. A caller's own `via` and the assistant marker still win; on a Concierge without support sessions nothing changes.

## v0.54.0

Features affected: workspace-ui (People page stub), re-pinned sha256:a7c5d817aa7cc32de45b90a0aa187751f15e307cdfeae624af2d342f5598d603 → sha256:69736abfe35122f3bbca8dd79e9506074faae68715faee67a40850e610eeca6a. No ViewModel changes shape.

### Added

- **People shows whether an invitation went out.** The Invitations tab's Sent column reads "Sent 3 days ago", "Not sent yet", or "Couldn't send" when its last delivery failed (Resend stays in the row's actions). Each invitation row carries `delivery` (`not_sent`, `sent`, `failed`), from concierge 0.14's `deliveryState`; on an older concierge it is `sent` or `not_sent` from the send time. A host that published the People page republishes it to get the column.

## v0.53.1

Features affected: none re-pinned. No ViewModel changes shape.

### Fixed

- **A toast no longer covers a form's pinned Save bar.** FormActions (FormCard's footer) now registers with `useStickyBars()` while it is pinned, so the shell's Toaster lifts bottom toasts above Save, as it already did for StickyBar and the Workbench's actions bar. The bar registers only while it sits at the viewport's foot. The browser job checks a long FormCard at 390px.
- **A kit toast keeps the position it was shown at.** On a wide screen, a sticky bar that registers or leaves while a toast is arriving (a form that reflows on save) flips `auto` between bottom-right and top-right. The toast could be lost in that switch; it now stays where it appeared.

## v0.53.0

Features affected: none re-pinned; core's toast driver default changes. No ViewModel changes shape.

### Changed

- **inertiaui/notifications is the default toasts driver.** `kit.toasts.driver` (`KIT_TOASTS_DRIVER`) now defaults to `inertiaui`, and inertiaui/notifications moves from require-dev to require. Call sites don't change. Before an app does the client setup (docs/toasts.md, "Moving an app", steps 2–3: the package's CSS, `initNotifications()` and `bridgeInertiaUIToasts()`), the shell's Toaster no longer throws: it warns once in the console and renders kit toasts with the kit's Toaster. Toasts the package makes itself need the setup. `KIT_TOASTS_DRIVER=kit` keeps the old path and silences the warning. `kit` stays supported.

## v0.52.0

Features affected: deliver (customer actions, a new guest route); pins unchanged. No ViewModel changes shape.

### Added

- **Customer actions on a delivered link** (docs/deliver.md, "Customer actions"). `Delivery::customerAction('accept', fn (Model $subject, $delivery, Request $request): Response, perMinute: 10)` lets the customer act on the link: accept or decline a quote, say. The page posts to `DeliveryDesk::actionUrl('accept')`, a one-hour signed `POST d/{delivery}/{token}/{action}` (`kit.deliver.act`), outside the CSRF check. It refuses as a view does (404 for a bad signature, delivery, token or undeclared action; 410 expired or revoked), throttles per delivery and address (429), runs the handler in a transaction inside the delivery's workspace with the subject locked, and dispatches `CustomerActed` after commit. `DeliveryDesk::act()` lets an app's own short link post through the same checks. The kit stores nothing of the decision; the handler does.

## v0.51.10

Features affected: settings (provisioning), session-ui (the welcome step); pins unchanged. No ViewModel changes shape.

### Added

- **`kit.workspaces.timezone` (`KIT_WORKSPACES_TIMEZONE`)**: the zone a new workspace starts on until an owner sets its own in Settings → General or the welcome step. It defaults to UTC, so nothing changes unless you set it. `app.timezone` stays UTC for storage. The welcome step still offers the owner's own zone while the workspace is on this default (or UTC).

## v0.51.9

Features affected: core (Registry::ICONS, Kit/Layout/SectionIcon, loaded from the package); pins unchanged. No ViewModel changes shape.

### Added

- **Three more section icons:** `cloud-rain`, `message-square` and `target`. A settings section or module using one drew the generic gear before.

## v0.51.8

Features affected: core (Kit/Form/CheckboxCardGroup, Kit/Form/InputSelect, loaded from the package); pins unchanged. No ViewModel changes shape.

### Fixed

- **A group's `name` ending in `[]` is no longer doubled.** CheckboxCardGroup and a `multiple` InputSelect add `[]` to `name` themselves, so `name="members[]"` posted `members[][]`: Laravel read nested arrays and a `members.*` rule failed or the values were dropped, often with no error. A trailing `[]` is now stripped first, so `members` and `members[]` both post `members[]`.

## v0.51.7

Features affected: session-ui (module tabs, server side); pins unchanged. No ViewModel changes shape.

### Changed

- **No tab row for a module with one page.** A module whose only page the viewer may open (and no nested module) no longer draws a row holding that single tab under the breadcrumb, repeating the heading. `layout.navigation` is empty there; the module's declared width still applies.

## v0.51.6

Features affected: core (Kit/Overlay/Dialog, loaded from the package) and settings (Setup); pins unchanged. No ViewModel changes shape.

### Fixed

- **Dialog's Confirm emits before it closes.** Confirm was Reka's AlertDialogAction, which closed the dialog (`update:open` false) before `confirm` fired, so a host that kept state on `v-model:open` had lost it in its confirm handler. Confirm now emits while the dialog is open, then closes it: at once, or with `action` once the visit succeeds, so a failed visit leaves the dialog open. Cancel, Escape and the backdrop are unchanged.
- **One failing Setup row no longer fails the rows after it on Postgres.** Each row's check now runs in its own transaction (a savepoint inside the request's), so a check whose query fails, such as one reading a missing table, is rolled back and shows failing on its own row. Before, Postgres aborted the page's transaction and every later row showed "The check failed (QueryException)" (25P02).

## v0.51.5

Features affected: shell (PrimaryNav, Layout); re-pinned `shell` `sha256:2a78630a…4724` → `sha256:a9ed46a7…fc80`. No ViewModel changes shape.

### Changed

- **The current top-nav page has one marker.** PrimaryNav's current page is full-strength text with its 3px underline; the tinted pill behind it is gone. The underline holds 3:1 on the bar (`Brand::barAccent`, v0.51.1).
- **No trail bar for a home-only trail.** On a page whose trail is only the home crumb (a module's home, the workspace dashboard), the shell no longer draws a breadcrumb bar holding just the home icon. A trail with any page in it draws the bar as before.

### Upgrading

- Take the shell's files with `php artisan kit:scaffold shell --diff --only=resources/js/pages/Workspace/Layout.vue --only=resources/js/pages/Workspace/Partials/PrimaryNav.vue`, then `--force` those paths.

## v0.51.4

Features affected: core (css/kit.css); re-pinned `core` `sha256:110b3565…dc81` → `sha256:392b935b…eba0`. No ViewModel changes shape.

### Changed

- **The kit's default palette is warm grey.** With no theme of its own, an app's surfaces, text, borders, fields and focus ring now take a warm-grey palette instead of the Laravel starter kit's neutral: ink `#28231f` on a `#fafafa` ground with white cards in light mode, and `#24201b` cards on `#1a1612` with a gold (`#deb100`) primary and focus ring in dark mode. The light focus ring is dark amber `#8a6a00` (5.07:1 on a card). The destructive and status-text tokens are unchanged. A host that sets its own `:root` and `.dark` tokens sees no change. Every text token still meets 4.5:1 on its surface, and fields hold 3:1 against the card (`composer test:token-contrast`).

### Upgrading

- Run `kit:update plan|apply` for `core` to take the new `css/kit.css`.

## v0.51.3

Features affected: settings (Setup queue rows); pins unchanged. No ViewModel changes shape.

### Changed

- **The queue rows come from tey/standards when it is installed.** Setup now calls standards' `StarterCheck::queue()->queueReport()` (v0.14), the same method as its preflight `queue.config`, so the page and the preflight agree. The Timeout row follows its `queue.retry-after` and `queue.cloud-tier` checks, the Prune failed jobs row its `queue.prune-failed` check, and a new Worker and jobs row its `queue.worker-command`, `queue.job-timeouts` and `queue.job-tries` checks. Locally the Cloud-tier and worker-command checks are not applicable. Without standards (it is often a dev dependency, so a production install may not have it), or with `kit.setup.queue.standards` set to false, the kit's own rules and `KIT_QUEUE_*` answer as before. The kit now requires tey/standards ^0.14 for its own checks.

- **The queue rows assume the documented worker.** With `KIT_QUEUE_WORKER_TIMEOUT` and `KIT_QUEUE_FLEX` unset, Setup now reads the worker as `--timeout=85` on a Flex queue, as docs/deploy.md documents, instead of 60 on a non-Flex queue. Set both if your worker differs.
- **The Last job row says what it reads.** It comes from a cache mark each finished job leaves, and the row now says this is not yet confirmed on Laravel Cloud's managed queue.

## v0.51.2

Features affected: core (kitImports); pins unchanged. No ViewModel changes shape.

### Fixed

- **kitImports runs in builds too.** The plugin no longer sets `apply: 'serve'`. A build tree-shakes the `@kit/ui` barrel, but Rolldown then puts every kit component any page uses into one shared chunk that every page loads. On a sign-in page that pulled in the rich-text editor and the data table, about 335 KB. With the rewrite each page loads only its own components: the starter's sign-in page went from Lighthouse mobile 66 to 93, with blocking time from 1,770 to 250 ms. An app that already calls `kitImports()` in vite.config gets this on its next build, with nothing to change. docs/kit-imports.md no longer says build output is unchanged.

## v0.51.1

Features affected: core (Brand); pins unchanged. No ViewModel changes shape.

### Fixed

- **The ink bar's focus ring and marker hold 3:1.** When the brand accent is below 3:1 on the ink header (a dark orange on near-black, say), the bar's `--ring` and `--brand-marker` now take `accent_dark`, else `accent_strong`, whichever first holds 3:1 there. The light page and its primary buttons keep the accent. `Brand::barAccent()` returns the colour, and `contrastProblems()` checks it instead of the raw accent.

## v0.51.0

Features affected: access (workspace_entitlements), mcp (mcp_connections), workspaces (Concierge's tables), core (health checks, Registry), settings (settings registry, workspace secrets, Setup page, `workspace_setup_read`). settings re-pinned: `sha256:222aa233…4757` → `sha256:ea5e22e0…bf2a` (the Setup page stub, the workspace_secrets migration stub and the manifest). A new ViewModel, `SetupViewModel`, and Data class, `SetupRow`. session-ui re-pinned: `sha256:ec07b4f1…5e67` → `sha256:07925781…675c` and workspace-ui re-pinned: `sha256:472e3ef0…57ab` → `sha256:a7c5d817…d603` (the Refactoring UI pass: auth headings, the error, search, security, people, dashboard, invitation and no-workspace pages); core gains CheckboxCardGroup and EmptyState fallbacks.

### Added

- **A settings registry.** `Registry::setting(key, scope, type, default, encrypted, env, check)` declares an `app` or `workspace` setting; `SettingValues::get()`, `resolve()`, `put()` and `forget()` read and write it. A value resolves as its environment variable, then the stored value, then the default, so an app that only ever set the variable behaves as before.
- **Workspace secrets.** A new `workspace_secrets` table (`workspace_id`, `key`, `value`, unique per workspace and key) holds workspace settings, encrypted with the app key, under row-level security in its own migration.
- **Settings → Setup.** A page for owners and admins (operators also see the app-wide rows) listing Mail, Media, RLS, Queue, Telescope (when installed), registered settings and the steps done by hand, each OK, info, warning, failing, missing, held back, set by env, by hand or not applicable, with its fix and a link. A Send a test mail button mails the viewer. `Registry::setupRow()` adds an app's own rows. A fresh local app (local mail and disk, no Cloud or bucket keys) shows nothing missing or failing: production-only rows are not applicable while `APP_ENV=local` or `APP_PROFILE=iterating`.
- **`workspace_setup_read`,** the MCP read of the same rows and states.
- **docs/deploy.md › Queues**, the queue rules the Setup page checks. New config: `kit.setup.queue` (`worker_timeout`, `flex`, `failed_count`, `failed_url`).
- **Tests.** `test:setup` (resolution order, the secret unreadable raw, every row's states and thresholds, the local and production runs, the page and the MCP read); `test:rls` covers `workspace_secrets` under RLS.
- **`CheckboxCardGroup`**, RadioCardGroup's many-choice twin: a card around each native checkbox, submitted as `name[]`, with a `badge` slot. RadioCardGroup gains the same `badge` slot.
- **`composer test:rui`** (`tests/RuiCheck.php`) fails on a Tailwind palette colour or an arbitrary px size in a Kit component or feature stub, `variant="destructive"` outside a confirm (`data-confirm-action`) or the primary action (`data-primary-action`), a text-only empty state, and `text-destructive` as text. Exceptions are listed with a reason in `tests/fixtures/rui-allowlist.json`; a stale entry fails too. It runs in CI.
- **The browser job checks every first-deploy page's contrast.** `rui.html` renders the error page (guest and member), No workspace, Search (blank and no results), People with only the owner, Security, the invitation, Sign in, the empty dashboard and a planned settings section, and axe's `color-contrast` runs on each in light and dark, at 1280 and 390px.

### Changed

- **Concierge 0.12, with plain table names.** The kit requires `tey/concierge` `^0.12`, whose migrations rename its tables: `concierge_memberships` to `memberships`, `concierge_membership_scopes` to `membership_scopes`, `concierge_ownerships` to `ownerships`, `concierge_invitations` to `invitations`, `concierge_accounts` to `account_statuses` and `concierge_tenant_invitations` to `owner_invitations`. The default `kit.tenancy.rls.except` list and `/up`'s table check use the new names.
- **Generic nouns take their feature's prefix.** mcp's `connections` is now `mcp_connections` (`2026_11_27_000606_rename_connections_table`) and access's `entitlements` is now `workspace_entitlements` (`2026_11_27_000305_rename_entitlements_table`, and the default of `Kit::table('entitlement')`). Each rename keeps every row, key and id sequence, refuses before renaming anything when both names exist, and has a down(). An app that names its entitlements table in `kit.tables.entitlement` keeps it; a host table the kit adopted in place is not renamed. `kit:scaffold access --adopt` now writes `workspace_entitlements`.
- **The table-naming rule is checked.** `composer test:table-names` fails a fresh install with a new `kit_*` table or a generic one-word table outside a frozen list (docs/domain-tables.md, Table names).
- **Empty states are designed.** The error page, Search, Security's passkeys, People ("It's only you so far"), the dashboard ("No widgets yet") and the settings Placeholder now use EmptyState, as do DataTable's, SearchBox's, DeliveryHistory's, CommentThread's, MediaCollection's, WorkbenchInspector's and Page's default empty states.
- **The error page has a real button**, and a guest outside the app shell gets guest copy with Sign in and the home page.
- **Destructive buttons are quiet until the dialog.** Security's and Profile's row buttons and PhotoField's Remove are secondary; the danger dialog's confirm stays red. InertiaAction's danger default is secondary unless the action's `priority` is `primary`.
- **Stronger headings and primary steps.** The session-ui and welcome headings, No workspace and the invitation page use the display face at `text-2xl font-semibold`; each page's next step is a Button.
- **Layout fixes.** SettingsFrame shows the title above the section list on phones; the dashboard's top row is pills, a select on phones (PageTabs `phone-select`); ListRow's actions wrap below the text at phone width; DescriptionList labels are normal weight; Avatar `xs` is `text-xs`; CollectionSection's chips are `min-h-8`; Widget drops its shadow and keeps its border.

### Upgrading

For apps on 0.50:

1. `composer require tey/concierge:^0.12 tey/kit:^0.51`, then `php artisan migrate` (with RLS, on the admin connection). Concierge renames its tables, and the kit renames `connections` and `entitlements`; rows are kept.
2. Search your app for the old names and update each: your own RLS policies and migrations, `kit.tenancy.rls.except` in config/kit.php if you publish it, raw SQL and `DB::table()` calls, validation rules (`exists:concierge_memberships,id`, `unique:connections,...`) and any subclassed model that sets `$table`. The old names are `concierge_memberships`, `concierge_membership_scopes`, `concierge_ownerships`, `concierge_invitations`, `concierge_accounts`, `concierge_tenant_invitations`, `connections` and `entitlements`.
3. If a migration refuses, a table under the new name already exists (often one of your own). Nothing was renamed. Keep the table that holds the data, rename or drop the other, then migrate again. If your `entitlements` table is the host's own, adopted in place, the kit refuses to rename it: set `'tables' => ['entitlement' => 'entitlements']` in config/kit.php to keep its name, then migrate again.
4. Run `php artisan migrate` for `workspace_secrets`, then `php artisan kit:scaffold settings` for the Setup page, and `php artisan types:generate` for the new `SetupViewModel` and `SetupRow` types.
5. Re-take the re-pinned pages with `php artisan kit:scaffold plan|apply` for `session-ui` and `workspace-ui`. A page you forked keeps its old look; compare it with the new stub.
6. If you replaced `@kit/ui`, export `CheckboxCardGroup` too, or leave it to `export * from '@/components/Kit'`. A test that read the old empty-state text (`[data-search-none]`, `[data-comment-empty]` and so on) now finds an EmptyState with the same data attribute.

## v0.50.4

Features affected: core (Select, InputDate, InputTime, InputTimeRange, InputDateRange, InputNumber, FormActions, ButtonGroup, Badge tones), mcp (ConnectionCard); pins unchanged. No ViewModel changes shape.

### Fixed

- **Dark-mode error rings match Textarea's.** An invalid Select, InputDate, InputTime, InputTimeRange, InputDateRange or InputNumber now draws its ring at 40% destructive in dark mode, as Textarea does, instead of a faint 20%.
- **ConnectionCard's error text meets AA.** It uses `text-destructive-text` (4.5:1) instead of `text-destructive` (3.76:1 on white).
- **ButtonGroup's ⌄ trigger meets 3:1.** The icon-only trigger is `text-muted-foreground` instead of `text-outline-muted` (about 2.5:1).
- **FormActions' pinned shadow shows in dark mode.** The shadow above the sticky bar is stronger on a dark ground; light mode is unchanged.
- **An unknown tone warns in development.** Badge and ColourDot still fall back to neutral, and now say so in the console during development.

## v0.50.3

Features affected: mcp (GatedByCapability); pins unchanged. No ViewModel changes shape.

### Fixed

- **A bound MCP request reads its connection's scopes once.** GatedByCapability read the connection's scopes from `connections` again for every registered tool it weighed, even with the request's memos started; it now reads them through RequestMemo, once per request. A revoke is a write, which empties the memo (Hubcommons, query tuning round 2).

## v0.50.2

Features affected: core (StartKitRequest on MCP, `concierge.active`), mcp (routes); pins unchanged. No ViewModel changes shape.

### Fixed

- **An MCP call reads its checks once.** `/mcp` and `/mcp/connections/{connection}` run `auth:api` without the `web` group, so the request's memos (RequestMemo, Permissions, Capabilities, Entitlements) never started, and each registered tool re-read the connection's scopes, the membership, capability overrides, roles and permissions: Hubcommons measured 750 queries on one tools/call. Both routes now run StartKitRequest before `auth:api` (Hubcommons, query tuning round 2).
- **The account is read once per request.** `concierge.active` is now the kit's subclass of Concierge's middleware, reading the account through `RequestMemo::account`, so the shell's and Operators' later reads reuse it instead of querying `concierge_accounts` again. It refuses exactly as Concierge's does, and is aliased only where Concierge registered `concierge.active`.

## v0.50.1

Features affected: workspaces (Rls), core (FileInput); pins unchanged. No ViewModel changes shape.

### Fixed

- **The tenant setting is asked once per transaction.** Under row-level security, `Rls` now remembers `kit.workspace_id` for the open transaction, so Workspaces::current(), the page's layout and nested `within()` calls no longer each run `current_setting`, and a `set_config` to the value already set is skipped. The memory is dropped on a new outermost transaction, the outermost commit, any rollback (a savepoint's restores the old value) and any other statement that could change the setting (Hubcommons, query tuning round 2). The kit's switcher page under RLS goes from 23 to 22 queries; SwitcherRlsCheck now fails if a page sets or reads the setting more than once.
- **A dropzone FileInput names the chosen file once.** With `dropzone`, BulkDrop already shows "name · ready", and FileInput no longer repeats the name under it. A saved file (`current`), which the zone doesn't show, is still named (Hubcommons, Jasper's report).

## v0.50.0

Features affected: core (Toast, Toaster); pins unchanged. No ViewModel changes shape. `kitToasts` gains `driver`.

### Added

- **Toast assertions for an app's tests.** `assertToast('Changes saved', 'success')`, `assertToast(fn (array $toast) => ...)` and `assertNoToasts()` on the test response, named and shaped like inertiaui/notifications' own, under either driver. They replace reading `session(...)['toast']` by hand (docs/toasts.md, "Testing").
- **`kit.toasts.driver`: toasts through inertiaui/notifications.** With `inertiaui`, kit toasts flash into the package's list and its Toaster renders them, mounted by the shell's `<Toaster />` at the kit's position and offsets. Call sites, triggers (pulse, fly-out, anchored), `kit:toast`, `kit:toast:show` and the new-version notice stay. An app hands over the package's Toaster once with `bridgeInertiaUIToasts()`. The default stays `kit`; nothing changes until an app opts in (docs/toasts.md, "Inertia Notifications", including what the shim can't keep).
## v0.49.8

Features affected: core (DataTable, IndexToolbar); pins unchanged. No ViewModel changes shape.

### Fixed

- **On a phone a DataTable's search has its own row.** Below `sm` the search box takes the toolbar's full width, with Filters and Columns side by side under it, so a long placeholder no longer clips at a quarter of the row (Hubcommons #2194). Columns stays its own button rather than folding into Filters: it shows and hides columns, a different job from narrowing rows. From `sm` up nothing changes.

## v0.49.7

Features affected: core (ButtonGroup, DataTable, IndexToolbar); pins unchanged. No ViewModel changes shape.

### Fixed

- **A focused segment in a ButtonGroup shows its focus ring.** The group strips its segments' own rings and clips, so a keyboard-focused outline or ghost Button showed no focus indicator at all (WCAG 2.4.7). Each segment now draws an inset `outline: 2px solid var(--ring)` at offset -2px, inside the clip, in every appearance (AppraisalBench #2109). With the kit's default `--ring` it measures 19.8:1 (light) and 3.82:1 (dark) on an outline segment, and 13.4:1 on a ghost one in dark. An app that added its own inset outline to buttons in a group can drop it.

### Changed

- **On a phone a DataTable's filters sit behind one Filters button.** Below `sm`, the toolbar no longer stacks one select per filter. A single Filters button (the kit's FilterPopover, with a count of the filters set) opens them and writes the same `filter[key]` params. From `sm` up the selects show as before (Hubcommons #2100 item 16, approved with the Schedule plan). IndexToolbar gains `phoneFilters` (default false) for an owner that does the same.

## v0.49.6

Features affected: session-ui (Registry::dashboardActions(), DashboardViewModel), workspace-ui (the dashboard's Page and WidgetGrid, re-pinned `sha256:fe33abcd294f` → `sha256:472e3ef070d8`). Run `kit:scaffold plan|apply` for `workspace-ui` to re-take the dashboard pages. The dashboard ViewModel gains `actions`: regenerate types (Upgrading).

### Added

- **The dashboard can carry header actions.** `Registry::dashboardActions(fn (Request $request): array => [...])` gives the kit dashboard's heading its actions, drawn as any page's: one primary, up to two secondaries, the rest under More (ui-page.header-actions; Hubcommons #2100). They reach the page as `actions` on `WorkspaceDashboardViewModel`. docs/dashboard.md, "Header actions".

### Changed

- **On a phone the dashboard shows the aside first.** Below `md`, WidgetGrid now stacks the aside's cards (You, then the status and count cards) before the main column's feed, which put them several screens down (Hubcommons #2100, as approved). From `md` up the layout is unchanged.

### Upgrading

- `WorkspaceDashboardViewModel` gained `actions`, so the generated types changed: run `php artisan types:generate` after bumping, or a ViewModel type check (such as ViewModelStandardTest) fails.

## v0.49.5

Features affected: core (DataTable); pins unchanged. No ViewModel changes shape.

### Fixed

- **A DataTable scrolls with the page.** With `stickyHeader` (the default), the table no longer scrolls inside a box capped at 70svh within a clipped card, which gave a page two scrolls and pinned the header to the card. The card and table now clip rather than scroll, so the window is the only scroll, and the header sticks just under the app bar at `top: var(--kit-sticky-top, var(--shell-top, 0px))` (AppraisalBench #2092). Set `--kit-sticky-top` to pin it elsewhere, for example under a page's own sticky toolbar.
- **A table wider than its column still scrolls sideways.** From `sm` up the table scrolls horizontally only while it is wider than its column, checked as it resizes (`data-table-scroll="x"`). While it does, its header stays at the top of the table rather than sticking to the window: a sideways scroll box can't also let the header stick to the page. Phones stack rows as before.

## v0.49.4

Features affected: core (PageTabs); pins unchanged. No ViewModel changes shape.

### Fixed

- **A pill row opens with its current pill in view.** On a phone, a pill row wider than the screen (Hubcommons's Home row with icons, `Registry::moduleVariant(..., 'secondary')`) now scrolls its current pill wholly into the row on mount and when the current page changes; only the row scrolls, not the page. Its fifth pill (Sales) was off-screen at 390 on its own page (Hubcommons #2016). An app that dropped its row's icons to work around it can restore them.

## v0.49.3

Features affected: core (Registry::moduleVariant(), NavGroup, Page), session-ui (PageShell, Auth/Register, re-pinned `sha256:99ac1823af2e` → `sha256:ec07b4f15174`), workspace-ui (People, the dashboard's WidgetCard and WidgetGrid, re-pinned `sha256:1b23b8729b95` → `sha256:fe33abcd294f`). Run `kit:scaffold plan|apply` for `session-ui` and `workspace-ui` to re-take the pages. NavGroup gains `variant`: regenerate types (Upgrading).

### Added

- **A top-level module can draw its own row as pills.** `Registry::moduleVariant('home', 'secondary')` makes every page of that module, the kit dashboard included, draw the module's row as pills (`PageTabs variant="secondary"`) instead of underline tabs; `layout.navigation`'s group carries `variant`. The default stays underline tabs, and a nested module's row stays pills (Jasper's option B, Hubcommons #1942; docs/shell.md). An app that wrapped its rows in its own pill component, or overrode the dashboard component only for this, can drop that.

### Fixed

- **Register's invited address is a kit Field.** The read-only email was a bare `<label>` and Input; it is now `<Field id="register-email" label="Email address">` with the same read-only Input, accessible name and hint (`register-email-description`), so a no-raw-controls guard passes (AppraisalBench #1931). The Notes composer's colour swatches remain the one labelled radio group in the scaffolded pages; a browser check lists them.
- **People's identity cell is capped on desktop.** It is at most 288px from `sm` up, so a long email truncates instead of widening the table past its card and clipping the row actions (starter review; L5).
- **A headless widget has no frame.** A `headless()` widget other than the kit's You card is drawn with no card: no border, padding or fill, only a section named by its title, so a Composer widget is no longer a card inside a card (Hubcommons #1942; the seamless-composer ruling). The You card keeps its frame.

### Upgrading

- `NavGroup` gained `variant` (null or `secondary`), so the generated types changed: run `php artisan types:generate` after bumping, or a ViewModel type check (such as ViewModelStandardTest) fails.

## v0.49.2

Features affected: core (Brand::css's ink bar block); pins unchanged.

Released notes corrected: v0.49.1

Its Upgrading notes now name the regenerated LoginViewModel type.

### Fixed

- **The ink bar reads on the neutral accent.** With `header => 'ink'` and no accent of its own, the bar block no longer sets `--brand-marker` or `--ring` to #52525b (2.57:1 on the bar): the current page's underline falls back to the bar's foreground (#ffffff), and the bar's focus ring is #d4d4d8 (14:1 on #09090b, 10:1 on the bar's field). A real accent keeps its marker and ring as before (starter review).
- **The phone search button follows the ink bar.** The bar block sets `--secondary` (#27272a) and `--secondary-foreground` (#ffffff), so the button is the bar's own wash instead of a light chip, in light and dark (starter review).

## v0.49.1

Features affected: session-ui (Auth/Login, re-pinned `sha256:bb7a6db1db38` → `sha256:99ac1823af2e`), workspace-ui (People, re-pinned `sha256:b1c9acb0ea15` → `sha256:1b23b8729b95`), core (DataTable, Brand::css, kit.css `--input`, the form fields' dark fill; re-pinned `sha256:8ea7c266355a` → `sha256:110b3565abeb`). Run `kit:scaffold plan|apply` for `session-ui` and `workspace-ui`.

### Changed

- **Field edge (c): the lightest full edge that holds 3:1.** `--input` is `hsl(60 1.3% 55.5%)` (#8f8f8c; 3.24:1 on the card, 3.10:1 on the #fafaf9 ground) in light and `hsl(60 1% 40.4%)` (#686866; 3.21:1 on the card, 3.55:1 on the ground) in dark, in the ground's hue (WCAG 1.4.11, C6).
- **Dark fields fill with the card, as light ones do.** Input, Textarea, Select, InputSelect, InputNumber, the date and time inputs and PeriodPicker drop `dark:bg-input/30`, so a dark field is `--kit-field` (the card) and its edge is 3.21:1 against the fill too (was 2.39:1). A theme's `.dark{--kit-field:…}` now reaches every field; every field carries `bg-[var(--kit-field,var(--card))] dark:bg-[var(--kit-field,var(--card))]`, which also overrides a host input's own `dark:bg-input/30` (Hubcommons #1914).

### Fixed

- **"Forgot your password?" only where password reset is on.** LoginViewModel carries `forgot` (`/forgot-password`, or null while Fortify's resetPasswords feature is off), and the sign-in page draws the link from it, so it no longer links to a 404 (starter review).
- **A long email no longer pushes a People row off a phone.** DataTable's phone cards are `minmax(0, 1fr)` and their cells `min-w-0`, so the person's email truncates and Role and Joined stay on screen; a date column never wraps (starter review; L5).
- **Brand::css: an ink header alone leaves the buttons alone.** `header => 'ink'` on the neutral accent prints only the bar block; primary buttons, ring and marker stay the theme's (they turned #52525b).
- **Brand::css: mono keeps the theme's primary in dark.** Its ink primary is scoped to light mode (`:root:not(.dark)`), so dark primary buttons are no longer #09090b on the dark card (1.11:1); on the neutral accent, dark mode keeps the theme's ring too (was #52525b, 2.32:1).

### Upgrading

- LoginViewModel gained `forgot` (the reset link, or null), so its generated type changed: run `php artisan types:generate` after bumping, or a ViewModel type check (such as ViewModelStandardTest) fails.
- An app that renders the sign-in page itself (its own `Fortify::loginView` with `new LoginViewModel(...)`) passes the new last argument, `forgot` (`Features::enabled(Features::resetPasswords()) ? '/forgot-password' : null`); without it "Forgot your password?" stays hidden even with reset on.
- A brand or theme that sets its own `--input` (or `input`/`input_dark` in config/brand.php) keeps its value: only the kit's defaults move. A theme that relied on the dark fields' `--input` wash sets `--kit-field` in `.dark` to keep it.

## v0.49.0

Features affected: core (Composer), session-ui (PageShell's current primary link); pins unchanged. No default look changes.

### Added

- **`Composer` takes `rows`.** The open field's height in lines, 3 by default as before; `rows=1` keeps it a single line with no empty space below the text, for a one-line check-in field (Hubcommons #1878).

### Fixed

- **A sibling pill makes its primary link current.** When the dashboard is one pill of a module with no primary link of its own (Home, Front desk, Guests, Sales), the top bar's Dashboard link is current on every one of those pills, not only on the dashboard: the rule of #1215, matched by the link's URL in the module's row (Hubcommons #1878; L4).

### Notes

- **Pills on the kit's own dashboard need nothing new.** With the dashboard registered as a page of that module (`modulePage('desk', …, 'Home', '', active: '')`) and no module of its own, the kit's dashboard page already draws the module's row with Home current, so an app can drop a `Registry::dashboardComponent()` override it kept only for that. ModuleTabsCheck now pins it.

## v0.48.2

Features affected: none re-pinned; PackageMigrator (the package's migration order and pre-0.43 adopt migrations).

### Fixed

- **A fresh database migrates with stamped workspaces copies.** A package baseline the app has no copy of now runs just after the app's stamped copy with the highest order below it, so workspaces' 000211 and 000212 follow the app's `…_000210_` copy instead of running before the workspaces table exists (a consumer app, 0.25 → 0.48).
- **A pre-0.43 adopt migration runs after the kit_meta rename.** An `*_adopt_*_tables.php` that kit:scaffold --adopt wrote before 0.43 still names kit_meta; where only app_meta exists, it now runs with app_meta named kit_meta for its run, so its records land in app_meta. A database that still has kit_meta runs it unchanged (a consumer app, 0.25 → 0.48).

### Upgrading

- Apps that worked around either trap (stamped copies of 000211 and 000212, or an adopt migration edited to name app_meta) can keep them: a copy defers the package's twin, and an adopt migration that names app_meta runs as written.

## v0.48.1

Features affected: core (Field, InputSelect, InputSwitch); pins unchanged. Brand::css output changes for brands that set `outline` or `outline_dark`.

### Fixed

- **A long chosen option stays inside a narrow column.** Field's grid is `min-w-0`, and InputSelect's input shrinks and truncates, so a span-2 Field no longer spills into the gutter (AppraisalBench #1846; L6).
- **An unchecked InputSwitch track reaches 3:1 in dark.** It was 2.60:1 against the card; it now uses the full `--input` edge colour (WCAG 1.4.11; C6).
- **Outline buttons follow a brand's greys.** With `outline` set, Brand::css also prints `--kit-outline-foreground`, `--kit-outline-muted` and `--kit-outline-wash` from the brand's own tokens (C5).
- **The shell bar's search field is checked against its own fill too.** Its edge measures 3.08:1 on the fill, and 4.22:1 (ink) and 3.65:1 (ink-gold) against the bar (HC #1858).

## v0.48.0

Features affected: core (kit.css tokens, about 35 components on the elevation scale, re-pinned `sha256:23188284a86e` → `sha256:8ea7c266355a`), shell (GuestShell's card, re-pinned `sha256:eac4d0ccb0c8` → `sha256:2a78630af4a8`) and notes (NoteCard, re-pinned `sha256:24e4da893152` → `sha256:9c1c18a6c967`). Take the new `kit.css` with `php artisan kit:scaffold core --diff --only=resources/css/kit.css`, then `--force` it; until you do, fields fall back to the card and `--input`, and the elevation tokens are missing (no shadows). Take GuestShell and NoteCard the same way from `shell` and `notes`. Jasper approved every look change here (Fleet Space, 21:59Z and 22:00Z, kit audit items 1–5).

Released notes corrected: v0.47.1, v0.26.0

Those two named `kit:update`, which 0.18 removed; the command is `kit:scaffold`.

### Changed

- **The default page ground is near-white, with lifted white cards.** `--background` is `#fafaf9` and the kit declares `--kit-ground: tinted` itself, so DataTable, EmptyState, Workbench and PageSection draw their own card on it (README, "Tinted page grounds"). A white card is 1.04:1 on the ground and stands off it by its edge and elevation level 1 (Refactoring UI D1, D5, F5). The washes move with the ground: `--muted` `#f2f2f0`, `--accent` `#ededeb`, `--secondary` `#e9e9e6`, `--border` `#e4e4e1` (1.27:1 on a card). In dark mode the cards are lighter than the page: card `hsl(0 0% 9%)`, popover `hsl(0 0% 11%)` and border `hsl(0 0% 18%)` on the `hsl(0 0% 3.9%)` page. **To keep the white ground**, set `--kit-ground: white` and `--background: #fff` in your theme. An app that sets its own tint is unaffected beyond the items below.
- **One elevation scale.** `--kit-elevation-1` to `-5`, each a tight layer and a soft one (Refactoring UI D3, D4), replace the components' `shadow-xs`, `shadow-sm`, `shadow-md` and `shadow-lg`: 1 for cards, buttons and fields, 2 for raised controls (InputSwitch's thumb, SegmentedToggle, AppearanceChoice, PaneTabs, a chosen RadioCardGroup card), 3 for menus, popovers, selects, the date and period pickers, SearchBox's results and ButtonGroup's menu, 4 for Toaster, StageNotice and FloatingToolbar, and 5 for Modal and Dialog. `--kit-card-shadow` defaults to level 1 and `--kit-modal-shadow` to level 5. Dark mode has its own, stronger values. The sticky bars' upward shadows are unchanged.
- **Field edges are 3:1 in both modes, from `--input`.** `--input` is `hsl(0 0% 56%)` in light (3.24:1 on a card, 3.10:1 on the ground) and `hsl(0 0% 40%)` in dark (3.47:1 on a card), and `--kit-field-edge` defaults to it, so a theme's own `--input` reaches every field again. Outline buttons and other `border-input` edges darken with it (WCAG 1.4.11).
- **`--kit-outline` follows `--border`** (ButtonGroup's ring and the outline tier), so it takes a warm or tinted brand's border instead of a cool grey.

### Fixed

- **A field in the shell bar has the bar's own fill and edge** (AppraisalBench #1817). The global search took the page's field tokens, so on a dark bar it drew the card's white with the bar's light placeholder (2.6:1) and, in an app whose `kit.css` copy predates v0.47.0, no fill at all and a `currentColor` edge. The bar now sets `--kit-field` and `--kit-field-edge` from `--shell-bar-field` and `--shell-bar-field-edge` (the card and `--input` by default), an ink header prints `#27272a` and `#71717a` for them in `Brand::css` (the edge 3.4:1 or more against the ink, the placeholder 5.7:1), and every field's classes fall back to `--card` and `--input` when the tokens are missing. SearchBox fills with `--kit-field` in dark mode too. A browser check measures the search field under neutral, ink and ink-gold and an ink bar over a stale `kit.css`, light and dark: filled, an edge at 3:1 against the bar, a placeholder at 4.5:1.

### Added

- `test:token-contrast` checks the kit's own near-white defaults (card on ground, lifted border, field edge on card and ground), and a browser check covers the ground, the card's level-1 shadow, a menu's level-3 shadow, dark cards lighter than the ground and `--kit-outline` following `--border`, light and dark. The browser harness takes `?white` for checks written against the white ground.

## v0.47.1

Features affected: core (Page, PageTabs, Breadcrumbs, Collapsible) and shell (SubNav, re-pinned `sha256:060a565931df` → `sha256:eac4d0ccb0c8`). To take the SubNav change, run `php artisan kit:scaffold shell --diff --only=resources/js/pages/Workspace/Partials/SubNav.vue`, then `--force` that path (or apply the one-class change by hand).

### Changed

- **Five pills or fewer stay pills on a phone.** A `PageTabs` pill row (`variant="secondary"`) with up to five pages draws its pills below `sm` too, scrolling sideways if it must, instead of turning into a select; the tab row above it, and a longer pill row, are still a select there. Approved for Hubcommons' Home pills.
- **The page title is 24px on a phone.** The `Page` heading is `text-2xl` below `sm` and `text-3xl` (30px) from `sm` up (Refactoring UI L6).
- **Header actions take the full width under the title on a phone**, so a picker in the `actions` slot (a location select, say) can fill the row. From `sm` up they stay beside the title.

### Fixed

- **No reduced-opacity grey text in the trail and the strip.** The breadcrumb bar (`text-foreground/80`), the shell's SubNav strip (`text-foreground/70`) and Collapsible's hover (`text-foreground/80`) now use `text-muted-foreground`, a picked grey that meets AA on every ground (Refactoring UI H3).

## v0.47.0

Features affected: core (kit.css tokens, Brand, re-pinned), kit components (cards, fields, Modal, Dialog). The default theme draws what it drew before, except the two changes Jasper approved: Modal and Dialog take the top elevation level, and fields are always white-filled with a 3:1 edge.

### Added

- **One card shadow token.** `--kit-card-shadow` is now every card's shadow: Surface, FormCard, Section, a dashboard widget, SettingsSection, ConnectionCard, Composer, Repeater, PasskeyOffer and the ground card. It defaults to Tailwind's `shadow-xs`, so cards look the same. A tinted theme's ground cards now draw it too (before, they had none); a theme that sets its own still counts as lifting its cards (1.04:1 on the ground, 1.25:1 border).
- **Fields are always filled.** In light mode, Input, Select, InputSelect, Textarea, InputRichText, the date, time and number inputs, PeriodPicker and SearchBox fill with `--kit-field` (default `--card`, white) and draw their edge in `--kit-field-edge` (default `hsl(0 0% 56%)`, 3.2:1 on white, WCAG 1.4.11) with `shadow-xs`, on a card or on the bare ground. Before, they were transparent with a 1.3:1 edge. A brand's `input` also prints as `--kit-field-edge`. Dark mode keeps its input wash and edge.
- **Brand washes and outline.** A brand prints `accent_surface` as `--accent`, `secondary` as `--secondary` and `outline` as `--kit-outline`, each with a `_dark` twin. `--kit-outline` follows the brand's `border` when `outline` is unset, so ButtonGroup's ring matches a warm or tinted brand.

### Changed

- **Modal and Dialog sit on the card surface** (`bg-card`), not the page ground, so on a tinted ground they're white like cards, menus and popovers. They take `--kit-modal-shadow`, the top elevation level (Refactoring UI D3, D4): `0 15px 35px rgb(0 0 0 / 0.2), 0 5px 15px rgb(0 0 0 / 0.07)`, replacing `shadow-lg`. On the default theme the fill is unchanged; the shadow is larger. (Fleet #1726)
- **Tinted-ground border minimum.** A lifted card's border needs 1.25:1 on the card, a flat card's still 1.5:1 (Refactoring UI D5, F5, H7). README, Tinted page grounds.

## v0.46.4

Features affected: core (Brand).

### Fixed

- **The search's ⌘K hint is readable under an ink header.** An ink header set the bar's muted text to `#a1a1aa` but left `--muted` at the page's `#f5f5f5`, so the hint (and anything else on `bg-muted` in the bar) was 2.35:1. The bar now sets its own `--muted` (`#27272a`): 5.81:1. A browser check runs axe contrast on the bar under neutral, fill, mono-ink and ink-with-gold brands, light and dark. (HC #1721)

## v0.46.3

Features affected: core (kit.css, re-pinned), kit components (ground card).

### Added

- **Near-white grounds with lifted cards.** A new token, `--kit-card-shadow` (none by default), is drawn by the ground card (DataTable, EmptyState, PageSection, Workbench, Widget on a tinted ground). A tinted theme that sets it may put its cards as close as 1.04:1 to the ground (such as `#fafaf9` under white); flat cards keep 1.1:1. `test:token-contrast` checks a near-white sample. No look change for an app that doesn't set it. Docs: README, Tinted page grounds.

## v0.46.2

Features affected: core (Registry boot check), kit components (SectionIcon).

### Fixed

- **An app with a settings section icon outside the list boots again.** v0.46.1's boot check also threw for `settingsSection()` icons, so an app that booted on v0.46.0 failed in local and testing. A settings section's unknown icon now logs a warning and draws the gear, as before; only a module page's unknown icon (new in v0.46.1) fails the boot. `globe` and `store` join the allow-list. Every name SectionIcon drew in v0.46.0 is still listed.

## v0.46.1

Features affected: core (Registry, boot check), session-ui (module navigation, dashboard widgets), kit components (SectionIcon, PageTabs, Page, SettingsFrame), workspace-ui (re-pinned).

### Added

- **Module page icons.** `Registry::modulePage()` takes an optional `icon`, a SectionIcon name, drawn in the page's sidebar item, tab and pill (16px in tabs and pills). A page without one draws no icon instead of the gear; tab and pill rows without icons are unchanged. Docs: shell.md. (#1226)
- **A wider SectionIcon allow-list.** 52 lucide names, still one import each, now also `Registry::ICONS`: the kit's 18 plus `badge-check`, `book-user`, `building`, `calendar-check`, `calendar-clock`, `calendar-days`, `chart-pie`, `clipboard-list`, `clock`, `coffee`, `contact`, `door-open`, `files`, `frame`, `gauge`, `inbox`, `landmark`, `layout-grid`, `mailbox`, `map-pin`, `message-circle-question`, `package-plus`, `percent`, `repeat`, `router`, `shopping-cart`, `sparkles`, `tablet-smartphone`, `tags`, `ticket`, `timer`, `trending-up`, `user-check` and `user-plus`. Docs: settings-section.md.
- **An unknown icon fails at boot.** In local and testing, a module page or settings section whose `icon` is outside the list stops the boot (`Registry::checkIcons()`), naming the page or section and the icon. Elsewhere a settings section still draws the gear.
- **A seamless Composer widget.** `Widget::headless()` (default false; the You card's is true) draws a widget's card with no title bar or heading, so a widget whose body is the kit Composer looks like the seamless composer: no title above it. The title stays the card's accessible name. WidgetGrid reads it from the frame. Docs: composer.md, dashboard.md.

### Fixed

- **A one-group section landing no longer repeats its title.** When a landing's only group is labelled like the page (Admin, People, Community), its group heading is left out. Multi-group landings are unchanged. workspace-ui re-pinned. (#1226)

## v0.46.0

Features affected: core (NavGroup, PageLayout, Registry), session-ui, shell (re-pinned), kit components (Page, PageTabs, SettingsFrame).

### Added

- **Pills, the secondary navigation tier.** `PageTabs` takes `variant="secondary"`, a pill row under the page tabs, and `<Page>` draws a nested module's row with it. On phones it's a select. It's never a third row. Docs: shell.md (Levels). (#1219)
- **Sidebar modules.** A `group` on `Registry::modulePage()` makes the module a sidebar module: `<Page>` frames it with SettingsFrame's grouped sidebar instead of tabs, a select with option groups on phones, and grouped pages in the drawer below `lg`. A nested module's groups are ignored, with a boot warning. Docs: shell.md (Levels). (#1219)
- **`Registry::moduleWidth()`.** A module declares its page width once. Its tab pages' `<Page>` takes it through `layout.width` unless the page sets its own width. Docs: shell.md (Module width). (#1219)

### Changed

- **A nested module's row is now pills, not a second row of tabs.** For example, HC's Admin › Billing second row changes look; its pages, order and current state are unchanged. This follows the nested-navigation rule (tabs, then pills, then a sidebar). (#1219)
- **SettingsFrame** takes a `label` and `select`, spaces its content column like a page, and draws a section icon only for items that carry one. Settings pages look the same. (#1219)

### Fixed

- **A module still draws its row under a current primary link that has no pages of its own.** A primary link whose `active` covers another module's pages (Admin over `billing/*`) left that module, tabs or sidebar, with no row; it now falls through to the module's own. Also released in v0.45.1. (#1222)


## v0.45.0

Features affected: core (Breakout, NavigationHeader, Card, CollectionCard, Composer, kit.css; re-pinned), session-ui, shell (re-pinned), notes (composer; re-pinned), kit components (SectionIcon).

### Added

- **Module tabs for a module with no primary link.** When no primary link is current, the shell resolves the module from the route (its prefix or a page's own `active`) and draws that module's row, ability-filtered, with the most specific page current. A breakout page keeps its strip as well. One-level and nested apps are unchanged. Docs: shell.md (Module navigation). (#1217)
- **`kit.breakout` `'with-trail'`.** A breakout declared `'with-trail'` (route default or `breaksOut()`) draws the banded "Back to" strip under the whole trail instead of in place of it. `NavigationHeader` gains `trail`; plain `kit.breakout` is unchanged. Docs: shell.md (Breakout pages). (#1217)
- **Six more section icons.** `SectionIcon` adds `receipt`, `chart-column`, `calendar`, `newspaper`, `file-signature` and `hand-heart` to its allow-list. Docs: settings-section.md (Section icons). (#1217)
- **Card variants.** Every card takes the standard `variant` prop: `ruled` (today's look, the default) or `open` (no rule under the header, between parts or over the footer, and a 16px title over the 14px body). An app picks its default in its theme with two tokens on `:root` (`--kit-card-rule: 0px; --kit-card-title: 1rem;`); `variant` on one card overrides it. Unset, nothing changes. Docs: cards.md (Variants). (#1216)
- **`Composer`, a seamless composer.** One quiet line that opens in place to write, with its tools, Cancel and Post (modelled on AppraisalBench's). Docs: composer.md. (#1216)

### Changed

- **A breakout strip on a module's tab page goes to the landing above the module.** On `/billing` and `/billing/invoices` it reads "Back to Admin", not "Back to Billing"; a record under a tab still goes back to its tab. The app's trail is untouched. (#1217)
- **The "Back to" strip is a labelled `nav` landmark** (`aria-label="Back"`), so axe no longer flags its link as outside any region. Shell re-pinned. (#1217)
- **The notes composer is the seamless `Composer`.** Closed it is one line; open, "Attach a file" (or drop or paste onto it), the colours as dots (a named radio group, no longer a select), Pin, then Add note. The posted fields are unchanged (`body`, `colour`, `pinned`, `files`, `intent_key`). An app that hosts `@kit/ui` itself exports `Composer` too. (#1216)

### Fixed

- **A section's primary link is current whenever one of its pages is.** That includes a page matched only through its own `active` outside the section's prefix (Admin › Settings with `active: ['settings', 'settings/*']`), so an app no longer repeats those patterns in the primary link's `active`. (#1214)

## v0.44.1

Features affected: session-ui.

### Added

- **`kit.shell.settings_link`.** Where the bar shows the workspace's Settings link: `'primary'` (the default, unchanged), `'menu'` (the account menu) or `false` (hidden, for an app with its own Settings tab). Only the link moves; the settings pages, the landing and the switcher's "Workspace settings" stay. Docs: shell.md (The Settings link). (#1211)

## v0.44.0

Features affected: kit components (Layout), core (Registry, kit.css re-pinned), session-ui, shell (re-pinned); workspaces (migration `000212`, already released in v0.43.3).

### Added

- **Section shapes for settings, connection and detail pages.** `SettingsSection`, `ConnectionCard` (connected, not connected, checking, failed), `DetailSection`, and `List` with `ListRow`, which draws only dividers inside a kit card and its own card on the page ground, in place of a hand-bordered list. Docs: settings-section.md, connection-card.md, detail-section.md, list.md. (#1203)
- **Two-level module navigation.** A module page whose suffix is another module's id nests that module: its pages show as a second row of tabs (and a second SubNav strip) while one of them is current, and the drawer expands it in place. A section's row can mix plain pages and nested modules, with one current tab (the most specific match). A section's ability gates everything under it. At boot in local and testing, each nesting logs a warning naming both modules, and a third level or a cycle throws. A page outside its module's prefix no longer warns when it gives its own `active`. One-level apps are unchanged. Docs: shell.md (Module navigation). (#1207)

### Fixed

- **The shell's current-tab mark no longer disappears without a host token.** `kit.css` now defaults `--shell-bar-foreground` to the theme's foreground, at the lowest precedence, so a host that never set it still sees PrimaryNav's current tint and underline; a host's own value still wins. Core re-pinned. (#1208)
- **`000212` migrates tag tables that already carry a policy.** On PostgreSQL with RLS on, it drops every policy on `tags`, `taggables` and `flag_dismissals` (any name, such as an app's own `kit_workspace`) before changing `workspace_id`, then protects them as `workspace_isolation`. Before, an app that had protected them itself failed with "cannot alter type of a column used in a policy definition" and rolled back. `down()` mirrors the order. (#1204; already released in v0.43.3)

## v0.43.2

Features affected: mcp (Connections page). Take it with `php artisan kit:scaffold mcp --diff --only=resources/js/pages/Workspace/Settings/Connections`.

### Changed

- **Neutral agent wording on the MCP pages.** The Connections page, its nav and its settings section are "Agent Integration" (was "AI assistants"). "Connect an AI assistant" is "Connect an agent", and "Assistant" or "an assistant" is "Agent" or "an agent" on Connections, the consent page, the Revoke confirm and the cookie-session refusal. Provider names (Claude, ChatGPT, Cursor, VS Code) stay on the add-an-agent cards. (#1198)

## v0.43.1

Features affected: core (migration `000102`).

### Fixed

- **The 0.43 alias rewrite leaves detached features alone.** `000102` rewrites a stored `kit-` morph alias only when its feature (notes, finalize, deliver, session-ui) is on at migrate time, in `up()` and `down()`. Rows under a feature that is off keep their `kit-` value, and the migration prints how many it left. (#1195)

### Upgrading

- An app that detached a feature (deliver or finalize, say) and registers the `kit-` aliases itself keeps them: its rows are not rewritten, and nothing orphans. Rename them yourself only if you change your own morph map.

## v0.43.0

Features affected: core (bookkeeping tables, morph aliases), workspaces (flags and tags), media (uploads table), mail (tests only). Run `php artisan migrate`; with `kit.tenancy.rls` on, run it as the admin connection.

### Changed

- **No `kit` in the schema.** `kit_meta` becomes `app_meta`, `kit_adoptions` becomes `app_adoptions` (where an adoption made it), `kit_media_uploads` becomes `media_uploads` (the new default of `kit.media.uploads_table`), and `kit_tags`, `kit_taggables` and `kit_flag_dismissals` become `tags`, `taggables` and `flag_dismissals`. The migrations refuse, naming the table, when the app already has one of the new names. Raw queries on the old names need updating. (#1190)
- **Plain morph aliases.** `kit-note`, `kit-delivery`, `kit-user-avatar` and the rest are stored as `note`, `delivery`, `user-avatar`, …; the migration rewrites stored `*_type` values, and the `kit-` aliases still resolve. (#1190)

### Fixed

- **Kit mail keeps Laravel's fallback line, once.** Tests now cover the generic, `action()`, invite, reset and verify mails: one "having trouble clicking" line in each part, and no hand-rolled fallback paragraph. (#1192)

### Security

- **Row-level security for the flag and tag tables.** `tags`, `taggables` and `flag_dismissals` get the `workspace_isolation` policy. `tags` reads its own workspace's rows plus the shared flags, and writes a null workspace only for a flag. The migration is idempotent and replaces a `kit_workspace` policy an app already added to these tables. (#1190)
- **`taggables` and `flag_dismissals` require a workspace.** The migration fills a missing `workspace_id` from the record, and refuses, naming the rows, when the record has none. (#1190)
- **A tag that isn't a flag needs a workspace.** Created with no current workspace (a job, command or seeder) it now throws `tag_workspace_required` instead of saving as shared vocabulary every workspace reads. (#1190)

## v0.42.3

Features affected: Avatar (Layout), workspace-ui (Dashboard You widget). Take the widget with `php artisan kit:scaffold workspace-ui --diff --only=resources/js/pages/Workspace/Dashboard`.

### Fixed

- **Avatar: a photo that fails to load shows the initials.** No more broken-image icon in the disc on a stale page or a lost file; a new `src` tries again. Applies to the header, the user menu and the dashboard. (#1187)
- **Dashboard You card: the avatar matches its text.** It uses the `lg` step (40px) instead of `xl`, in every state. (#1187)

## v0.42.2

Features affected: session-ui (avatar images).

### Fixed

- **A missing avatar file is a 404, not a 500.** When an avatar's original or conversion is gone from its disk, `/avatars/{token}` answers 404 and deletes that one avatar, so the UI shows initials. (#1184)

## v0.42.1

Features affected: shell (Workspace Layout), session-ui (mail; Login, Register and ResetPassword pages), workspace-ui (Invitation page), PasswordRules. Take the layout with `php artisan kit:scaffold shell --diff --only=resources/js/pages/Workspace/Layout.vue`.

### Fixed

- **Shell bar: a long workspace name gives way before search.** At lg and up the switcher now shrinks first (down to `min-w-24`), so the name ellipsizes, with the full name in `title`, while search keeps its width. Short names render as before. (#1177)
- **Invite, password reset and verification mail show the fallback link once.** The kit's own "If the button does not work, open this link" paragraph is gone; the layout's standard subcopy already carries the link in the HTML and text parts. (#1179)
- **Invitation mail: a neutral "Accept invitation" button.** A long workspace name no longer fills the fixed-width button; the name stays in the heading and paragraph. (#1182)
- **Password managers save the right username.** Sign-in, register, reset and invitation forms expose the email as a real input with `autocomplete="username"` (read-only, never disabled, where the address is fixed) beside `current-password` or `new-password` fields. (#1182)
- **The breach check is a neutral note.** PasswordRules shows "Checked against known breaches when you submit" with an info icon instead of a checklist circle that never ticks; the server checks on submit. (#1182)
- **A long workspace name in the invitation heading wraps** with no overflow. (#1182)

## v0.42.0

Features affected: ItemStack (Media).

### Changed

- **ItemStack: the "k of N" chip hides when something else shows the position.** A new `badge` prop defaults to `'auto'`: the chip on the face shows from two items only when there's no thumbnail strip and no `#footer-label`. `:badge="true"` or `false` forces it either way. A stack with a strip or a host footer label loses its chip; set `:badge="true"` to keep it.

## v0.41.1

Features affected: ItemStack (Media).

### Fixed

- **ItemStack: the thumbnail strip no longer touches the tile's edge.** With `thumbnails`, the face and the strip share one inset from the tile's edge (`p-2`, the footer's own padding) with a `gap-2` between them. Stacks without the strip are unchanged.

## v0.41.0

Features affected: ItemStack (Media).

### Added

- **ItemStack: an opt-in thumbnail strip.** `:thumbnails="2"` (or `true`) puts a vertical strip of N thumbnail slots beside the face from two items, constrained to the face's height (`data-item-stack-thumbnails`). A thumbnail sets `v-model:index` and the current one carries `aria-current`; past N items the last slot is "+K", which opens the fanout through `v-model:fanout-open`. Every slot is a button in the tab order. The "k of N" chip and the added pulse still apply.

## v0.40.0

Features affected: workspace-ui (People: Invite and Change role), mcp (Settings: Connections), deliver (DeliverPanel), ItemStack (Media), .agents/setup. Take the pages with `php artisan kit:scaffold workspace-ui --diff --only=resources/js/pages/Workspace/Settings/People` and `php artisan kit:scaffold mcp --diff --only=resources/js/pages/Workspace/Settings/Connections`.

### Changed

- **ItemStack: a stack reads as a stack.** The layers behind the face are bordered cards with a shadow, each 8px below and narrower than the one above. A third layer shows from four items. The face carries a "k of N" chip from two items, and an added item pulses a ring over the face for a moment (`data-item-stack-added`, its own overlay, so the picture stays still; reduced motion keeps the ring without the pulse). A host that set `v-model:index` to bring the new item to the top gets the pulse with it, and can drop its own ring.

- **Scaffolded choice fields use InputSelect, the standard select.** Invite and Change role (People) and the assistant picker (Connections) move from the plain Select to InputSelect. Each page holds the chosen value in a ref with `v-model`, because InputSelect is controlled, and its hidden input still submits `role` / `token_id`. DeliverPanel's role and "When" fields switch too. See docs/form-fields.md, "Choosing a select".

### Upgrading

- An app whose People or Connections pages are still the kit's own takes them with the two `kit:scaffold <feature> --diff --only=<path>` commands above. An app that edited them keeps its copy, and `--diff` shows the change to bring across.

### Fixed

- **.agents/setup: Node 24 stays first in later shells on an image that ships its own node.** After nodesource's install, setup links node, npm and npx into `~/.local/share/kit-node24/bin` and puts that dir first through one marked line in `~/.profile`, `~/.bashrc` and any existing `~/.bash_profile` or `~/.bash_login`. All three tools are required, or setup fails closed. The image's other `/usr/local` tools keep their place, so an Amp orb's browser suite and component typecheck run on Node 24. tests/AgentsSetupNodeCheck.php covers the pin, later login and interactive shells, a rerun (one line each) and the fail-closed cases.

## v0.39.3

Features affected: Select (Form). Nothing to re-scaffold.

### Fixed

- **Select: an option whose value is `''` shows its label and can be chosen back.** Reka reserves the empty string for "no value", so such an option rendered as a blank box (or the placeholder) and picking it did nothing visible. Select now carries `''` internally as a private value; the model, the hidden input and the submitted value are still `''`. The browser job checks the label shows, and that choosing another option and then the empty one returns the model to `""` with the label back.

### Docs

- **docs/form-fields.md: "Choosing a select: InputSelect or Select".** InputSelect is the default; the section names the cases where a plain Select is right and the four questions to ask at build time (list from data or can grow, needs search, optional or clearable, a labelled empty choice). Judgement only, no check.

## v0.39.2

Features affected: none (docs and a check; nothing to re-scaffold).

### Fixed

- **docs/images.md: register custom image transformations in `callAfterResolving('image')`.** Laravel binds `image` as scoped, so a queue worker builds a new ImageManager for every job. A `transformUsing()` call made once in `boot()` works on the worker's first job and is refused on every later one. The docs show the pattern the kit uses for `kit-imagick`, and a two-run test with `forgetScopedInstances()`. ImageDriverCheck now covers the kit driver and a callback-registered transformation surviving a scoped reset.

## v0.39.1

Features affected: core (`PasswordInput`, from the package; nothing to re-scaffold).

### Added

- **`PasswordInput secret`** is for a value pasted in rather than remembered: an API key, a token or a signing secret. It tells password managers to leave the field alone with `autocomplete="new-password"`, `data-1p-ignore`, `data-lpignore="true"` and `data-bwignore`. A saved login is no longer filled into it, so the form doesn't turn unsaved on load. Its toggle reads "Show value". An attribute the page passes, such as its own `autocomplete`, wins.

### Fixed

- No kit change was needed for two related form checks, now covered by a browser test. A kit form isn't marked unsaved when autofill leaves the loaded value, since `isDirty` deep-compares against the defaults. It also clears its unsaved state after a successful save: `useSubmitForm` moves its defaults to the submitted data, and Inertia's `useForm` (3.x) sets its defaults on success unless `onSuccess` calls `defaults()` itself.

## v0.39.0

Features affected: workspaces (a new migration and the HasFlags API, from the package; run `php artisan migrate`), core (`TagList`, from the package; nothing to re-scaffold). Requires spatie/laravel-tags ^4.12.

### Added

- **Flags and tags** (docs/flags.md). A flag is a fact the system raises on a record ("Possible duplicate", "Unpaid", "Stalled"), stored as a spatie/laravel-tags tag of type `flag` on the kit's own tables, so adding one needs no column, scope or migration.
  - `HasFlags` gives `flag($key, reason:, link:, when:, force:)`, `unflag()`, `flagged()`, `flags()`, `dismissFlag()`, and the scopes `flagged()` and `notFlagged()`.
  - `Flags::define()` sets a flag's label, tone and whether it is dismissible. An undefined flag shows neutral.
  - `Tags::for($records)` builds a page's tags in one query: flags first, most severe first, then people's tags.
  - `Flags::filter($table)` adds a "Flags" filter to a `TableQuery`.
  - A dismissed flag ("Not a duplicate") is not raised again unless forced.
  - Flags and tags carry their record's workspace and are deleted with it. People's tags belong to their workspace.
  - New tables: `kit_tags`, `kit_taggables` and `kit_flag_dismissals`. With RLS on, protect them or list them in `kit.tenancy.rls.except`.
- **`TagList`** (`@kit/ui`) shows a record's flags and tags everywhere. It wraps freely and folds into "+N more" (a popover) only past `max` (default 8), with flags never folded before tags. A flag's link and reason are kept: the reason is its hover text and is read out after the label. The `shownTags()` helper and the `TagItem` type are exported alongside it.

## v0.38.0

### Upgrading

Queues are no longer tenant-aware by default: the kit's `multitenancy.queues_are_tenant_aware_by_default` is now `false`. A queued job, notification, mailable or listener gets the dispatching workspace only when it declares spatie's `TenantAware` (or is listed in `multitenancy.tenant_aware_jobs`). Before, every undeclared queued class carried the workspace, and one dispatched with no workspace (a webhook, a scheduled task, a central notification) was dropped by spatie with `CurrentTenantCouldNotBeDeterminedInTenantAwareJob`.

Before upgrading, audit the app's queued classes:

1. List every `ShouldQueue` job, queued notification, mailable and listener.
2. Mark each one that needs its workspace (it reads or writes workspace models, or calls `Workspaces::current()`) `implements TenantAware`.
3. Mark the central ones `NotTenantAware`, so the choice is written down.

A class you miss fails loudly, not silently: the kit's workspace models throw `workspace_required` outside a workspace, and with RLS on, protected tables show it nothing and refuse its inserts. An app that publishes its own `config/multitenancy.php` keeps its own value. An app that needs time can set `'queues_are_tenant_aware_by_default' => true` there and flip it after the audit.

Features affected: workspaces (config defaults and `RlsQueuedHandler`, from the package; and new make stubs: run `php artisan kit:scaffold workspaces --diff --only=stubs` to see them, then without `--diff` to write them).

### Added

- **Make stubs that declare tenancy.** workspaces scaffolds Laravel's make stubs into `stubs/`: `job.queued`, `job.batched.queued`, `listener.queued`, `listener.typed.queued`, `notification`, `mail`, `markdown-mail`, `markdown-notification` and `view-mail`. So `make:job`, `make:listener --queued`, `make:notification` and `make:mail` start explicit. A queued job or listener `implements ShouldQueue, TenantAware`, with a note to keep TenantAware (it runs in the dispatching workspace) or swap in `NotTenantAware` (it runs centrally). Notifications and mail import both and say to choose when they are queued. tey/standards v0.11.106's `tenant.queued-declared` warns on a queued class that declares neither.

### Changed

- **Queues are tenant-aware only by opt-in.** The kit's multitenancy default `queues_are_tenant_aware_by_default` is `false`. Concierge's `DeliverInvitation` (workspace invitations) is listed in `tenant_aware_jobs`, so it still carries its workspace; `DeliverTenantInvitation` stays not tenant-aware. The kit's own queued classes already declare one or the other (`AdoptChunk`, `PerformConversions`: `TenantAware`; `RunQueuedTool`: `NotTenantAware`).
- **`RlsQueuedHandler` follows spatie's tenant-awareness rule** (the interfaces, then the lists, then the default) through the new `RlsQueuedHandler::tenantAware()`. A tenant-aware job with no current workspace still fails closed (`rls_workspace_required`). Any other job runs with no workspace id, where before an undeclared job failed closed when the default was off.

## v0.37.5

Features affected: session-ui, workspace-ui (the home controller moves between them, inside the package; nothing to re-scaffold).

### Fixed

- **The kit's home controller moved to workspace-ui**, the feature that routes `kit.home` and owns `HomeDestination`: `Tey\Kit\Features\SessionUi\Http\HomeController` is now `Tey\Kit\Features\WorkspaceUi\Http\HomeController`. session-ui used `WorkspaceUi\HomeDestination` since v0.36.0 without requiring workspace-ui (which requires session-ui), breaking a host's feature-graph check. Behaviour is unchanged; an app that names the old class in its own routes updates the import.

## v0.37.4

Features affected: workspace-ui (passkey sign-in response, from the package; nothing to re-scaffold).

### Changed

- **Passkey sign-in goes straight to the workspace, in one redirect**, like the password and two-factor sign-in since v0.36.0. With workspace-ui and laravel/passkeys, the kit replaces Laravel Passkeys' own `PasskeyLoginResponse` with `PasskeySignedInResponse`, which sends the person to `HomeDestination` (the JSON answer to the login page's passkey request names it as `redirect`) instead of `kit.home`, which redirected again. An intended URL still wins; an app that binds its own response, or sets another Fortify home, keeps it.
- The shell's `Toaster` places a top toast with the shell's live `--shell-top` (`calc(var(--shell-top, 0px) + 16px)`) instead of measuring `[data-shell-top]` when a toast shows, so it follows the bar as it resizes. Toasts sit where they did. `toastPlacement`'s `ShellState` drops `headerHeight` (internal).

## v0.37.3

Features affected: none (kit components only).

### Fixed

- A local `Modal` (and so `MediaGallery`'s lightbox) reopened soon after a close, from another opener, returns focus to that new opener. Before, the earlier close's return could still be watching: it read focus in the new panel as the modal holding it, waited, and when the new panel closed sent focus back to the previous opener. Each open now cancels every earlier return, across all Modals, including one since unmounted. Verified in an adopting app's browser spec (Escape, settled Close, mid-enter Close, reopen from a second tile) with its own restore off. The kit's own browser case for the reopen doesn't reproduce that app's timing.

## v0.37.2

Features affected: none (kit components only).

### Fixed

- A local `Modal` (and so `MediaGallery`'s lightbox) returns focus to its opener after a pointer click on Close in Chromium too, including a close while the panel is still entering. 0.37.1 refocused while the panel was still mounted, and the package's focus trap took focus straight back. The Modal now waits until the leaving panel is gone and no modal layer holds focus, refocuses the opener, and re-checks for up to 5 s. Focus a viewer moved elsewhere is left alone. Browser tests on the real `@inertiaui/modal-vue` cover the slow-leave, held-trap and mid-enter cases.

## v0.37.1

Features affected: none (kit components only).

### Fixed

- **A local Modal returns focus to its opener however it closes.** A Modal opened with `v-model:open` (MediaGallery's lightbox through `show(id)`, or any button) gave focus back after Escape, but a pointer click on Close in Safari left it on the page: WebKit drops focus to the page as the button is pressed, the Modal returned it to the opener while the panel was still leaving, and the package's focus trap (its role=dialog panel) pulled it back in before the panel went. The Modal now keeps the opener focused until the panel has left (up to 1.5s), counts the package's `<dialog>` itself as part of the leaving modal, and still leaves focus alone when the viewer moved it elsewhere. A browser check on the real `@inertiaui/modal-vue` closes by Escape, a click, WebKit's click and Enter on Close, with the native `<dialog>` and the role=dialog panel.

## v0.37.0

Features affected: none (kit components only; no stub or pin changes).

### Changed

- **InputCalendarDate's Clear is a × inside the field.** The Clear text button used to sit on its own row under the field. It is now a small icon-only × (a 24px target) inside the field, after the segments and before the calendar trigger, shown only while the field has a value and may be emptied (not `required`, `disabled` or locked). Its name and tooltip are still "Clear <label>" (`clearLabel`), and clearing submits the same empty value, emits the same `''`, dirties the form and focuses the first segment as before. "Not set" still shows under an empty field.
- **Date and time literals are evenly spaced.** InputDate, InputCalendarDate, InputDateRange, InputTime and InputTimeRange used to centre each segment in its 24px box, so a one-digit month sat further from its "/" than a four-digit year ("9 / 5 /2026"). Segments now pad their text evenly and each literal ("/", "-", ":") sits the same distance from the glyphs either side, in every locale. The segments keep their 24×24 targets, keys and values; the fields keep their height and their text inset.
- InputDate takes an `#end` slot: a control inside the field box, after the segments and before the calendar trigger.

### Upgrading

- Nothing to do for most apps. `[data-date-clear]` is now the × button inside the field (it was a ghost Button on a row under it); a test or style that looked for the Clear by its visible "Clear" text should use its name, "Clear <label>". The row wrapper under a filled field is gone; `[data-date-not-set]` still marks "Not set" under an empty one.

## v0.36.0

Features affected: workspace-ui (code only; no stub or pin changes).

### Changed

- **Sign-in goes straight to the workspace, in one redirect.** Signing in used to land on `kit.home` ("/"), which redirected to the last-used workspace or to `/me/workspaces`, which could redirect again to the one workspace the person can reach. One rule, `HomeDestination`, now decides the destination for sign-in, `kit.home` and the workspace list alike: one workspace is `kit.home` (its dashboard); else the last-used workspace while the person is an active member and may open its dashboard (verified email, admission, `dashboard.read`); else the one workspace they can reach; else the list. With workspace-ui, the kit's `LoginResponse` and `TwoFactorLoginResponse` redirect there directly; an intended URL still wins. Anything uncertain (no workspaces, several without a pick, a failed check or an exception) is the list, never a workspace the person may not open. `kit.home` likewise goes straight to that destination rather than through the list. What each page finally shows is unchanged.

### Upgrading

- Nothing to do for most apps. The kit replaces only Fortify's own `LoginResponse` and `TwoFactorLoginResponse`: an app that binds its own keeps it.
- An app whose `config/fortify.php` sets `home` (or `redirects.login`) to `kit.home` or `/me/workspaces` gets the single hop; keep that setting, or drop the published key to use the kit's default (`kit.home`). An app that sets another `fortify.home` keeps landing there, unchanged; point it at `kit.home` to get the single hop.

## v0.35.2

Features affected: none (kit PHP support).

### Added

- **`MiddleTruncate::cut()` and `Str::middleTruncate()`**: the server's twin of MiddleTruncate, cutting a label to a character count in the middle so its start and end stay, for a model's own label (`Str::middleTruncate("{$code} · {$title}", 40)`). `MiddleTruncate::parts()` returns the same parts as `middleTruncate()`, and a parity check holds the two to each other.

## v0.35.1

Features affected: none (kit components only).

### Fixed

- **ItemStack takes more than one drop, and several files at once.** Its drop zone kept the files it had taken and allowed one file, so dropping two shots, or dropping again in the same open dialog, was refused with "Only 1 file at once". ItemStack now takes up to `maxFiles` (20 by default) per drop and hands each drop off.

### Added

- **BulkDrop `handOff`**: for a host that sends the files itself, the input empties after each `files` emit, so the next drop or paste counts on its own.

## v0.35.0

Features affected: none (kit components only).

### Changed

- **ItemStack's fanout adds through the kit's standard drop zone.** With `actions.add` and `accept`, the add is no longer a dashed list row after the last item: a full BulkDrop sits in its own section below the list, with the upload icon, "Drop <items> here, or browse" and the accepted types and size. Drop, paste and browse emit `files` as before. Without `accept`, the add is a secondary Button ("Add <item>") in that section that emits `add`. The #after slot now ends the list, above the add section. BulkDrop takes `lead`, the words before "browse".

### Upgrading

- The `data-item-stack-add-row` and `data-item-stack-add-icon` hooks are gone. Target the drop zone with `data-item-stack-drop` (or `data-item-stack-add-cell`, now the section below the list) and the plain add with `data-item-stack-add`.
- A host whose #after content was meant to follow the add cell now sits above it; move it out of the slot if it should come after the drop zone.

## v0.34.0

Features affected: none (kit components only).

### Changed

- **A Page heading stays on one line.** The `<h1>` is clamped to one line with an ellipsis, and its whole text is its `title` tooltip, so a long record title no longer pushes the page down over two or three lines. The text stays whole in the DOM, so screen readers and the document title read all of it.

### Upgrading

- A page that relied on its heading wrapping now shows one line and a tooltip. To keep a long heading readable on its own, put the detail in the page's description or status.

## v0.33.12

Features affected: none (kit components only).

### Fixed

- **A settings section with no section navigation takes the whole width.** SettingsFrame always laid out a 13rem sidebar column beside the content, so with no `layout.navigation` the page fell into that column and rendered about 208px wide, squeezing FormCard fields over each other. The two columns now apply only when the sidebar is drawn.

## v0.33.11

Features affected: none (kit components only).

### Added

- **InputNumber takes `span`**, a FormCard's columns as on Field and InputCalendarDate, so a row of counts or amounts can sit side by side instead of one per row.

## v0.33.10

Features affected: none (kit components and the `Action` and `ReportTable` classes; no stub changed).

### Added

- **LineItems as a report table** (docs/line-items.md): a `percent` kind (end-aligned, tabular, formatted in percentage points in the kit's locale); a numeric `money` cell formatted in its row's currency (`currencyKey`), else the column's `currency`, else the kit's default (a preformatted string still renders as given); a `null` or missing cell shows an em dash read as "none"; an `#empty` slot beside the `empty` prop; and `sortable` columns, sorted in the browser from a header button with `aria-sort` on the `<th>`: number, money and percent numerically, empty cells last in either direction, totals in place.
- **`ReportTable`** (`Tey\Kit\Features\Core\Tables\ReportTable`): declares a report's columns, computed rows and totals in the controller and serialises them as LineItems' props (`<LineItems v-bind="report" />`). Rows keep only the declared columns and their currency fields; an unknown kind, a duplicate key or a currency on a non-money column is refused.
- **Action `download`** (`->download()`, or `download: true`): every place that renders actions (InertiaAction, DropdownAction, a page or section header's ActionBar and its More menu, RowActions inline, split and menu, CollectionSection) draws a plain `<a href download>` with the Download icon: no `target`, no new-tab arrow, no Inertia visit. A download action is never folded into a see-all link. `Button` takes `download` too.

## v0.33.9

Features affected: none (kit components and TableQuery).

### Added

- **FilterPopover, a page toolbar's filters as one control** (`Kit/Table/FilterPopover.vue`, docs/filter-popover.md): a "Filters" button with an info badge counting the filters off their default; selects apply at once, a multi filter's ticks (grouped, sticky headings, "All …") apply in one visit when the popover closes (Escape included), a search narrows a multi's options in the browser, and an optional Reset. The URL is the state; other params are kept. **TableFilter gains optional `kind`, `default` and `narrows`, and options an optional `group`**; `TableQuery::filter()` takes `multiple`, `groups` and `default`. DataTable's toolbar shows only single-value choices, as before. The kit Popover takes `stayOnVisit`.

## v0.33.8

Features affected: core (re-pinned `sha256:bdc1717e…f276` → `sha256:50d7c9a7…a9c`: kit.css scroll margin), shell (re-pinned `sha256:4d65d619…44db` → `sha256:a21554be…c47a`: the Workspace Layout publishes `--shell-top`).

### Added

- **`--shell-top`, the app shell's pinned height as a live CSS variable** (docs/shell.md): the Workspace Layout measures its pinned top stack (environment edge, bar, trail bar) with one ResizeObserver and writes it on the root in whole pixels, only on a change, `0px` with nothing pinned, removed on unmount. Use `sticky top-(--shell-top)` instead of measuring `[data-shell-top]`.
- **Scroll targets clear the bar**: kit.css gives `:target`, `[id]:focus-visible` and focused form controls `scroll-margin-top: calc(var(--shell-top, 0px) + 0.5rem)`, so a #hash link, a skip link or the scroll to the first invalid field lands below the bar.

## v0.33.7

Features affected: core (re-pinned `sha256:1f8dee2d…c37d` → `sha256:bdc1717e…f276`: new npm requirements).

### Added

- **TextMarkdown and renderMarkdown, user-authored Markdown rendered safely** (`Kit/Text/TextMarkdown.vue`, `Kit/Text/markdown.ts`, docs/markdown.md): GFM (tables, strikethrough, autolink literals, task lists, footnotes); raw HTML escaped, never passed through; the output sanitized against an allowlist (no script, style, iframe, object, embed or form, no `on*` or `style` attribute, no `javascript:`, `vbscript:` or `data:` URL); links carry `rel="noopener noreferrer nofollow"` and `target="_blank"` only with `newTab`; headings start at h3 (`headingLevel`). Styled as TextProse. **Core now lists `micromark` `^4.0.3`, `micromark-extension-gfm` `^3.0.0` and `dompurify` `^3.4.17` under `requires.npm`**: add them to `package.json`, or your build fails on the new component. The plan flags any that are missing, as attention.

## v0.33.6

Features affected: none (kit components and the adoption inventory).

### Added

- **LineItems column `nowrap`**: a short text column (a tax label such as "HST (13 %)") stays on one line.

### Changed

- **LineItems' first text column keeps a 7rem minimum** (was 10rem), so a 24rem card fits four columns with a one-line tax label.
- **Adoption: a slot grid is not a hand-rolled data table.** data.table's tag signal now skips `<th scope="row">`: a `<table>` whose only headers are row labels (a pigeonhole grid, with no `<thead>` or column headers) no longer reads as a hand-rolled table. Any `<thead>` or column header still counts.

## v0.33.5

Features affected: none (kit components only).

### Fixed

- **LineItems fits a narrow card**: only the first text column (the sticky one that names the row) keeps a minimum width; other text columns, such as a short tax label, shrink to their content. In 0.33.3 every text column held 10rem, so a 24rem card pushed the amount and totals behind the side-scroll.
- **LineItems' sticky first column takes its surface's colour** (a card, a popover, a dialog), so a card host no longer needs `[&_td:first-child]:bg-card`.

## v0.33.4

Features affected: none (kit components only).

### Added

- **LineItems `#total-value="{ total, index }"`**: a host renders each total like the cells above it (e.g. integer minor units through Amount, in the viewer's locale); without the slot the value shows as given.

## v0.33.3

Features affected: none (kit components only).

### Added

- **LineItems, a table for frozen documents** (`Kit/Table/LineItems.vue`, docs/line-items.md): an invoice's lines, the same lines on a public share page, a statement with a running balance. `columns` (`kind` money and number end-aligned in tabular figures), `rows`, a `caption` (or `captionHidden`), `rowHeader` for `<th scope=row>`, `totals` in a `<tfoot>` under the last end-aligned column, `#cell-<key>` and `#footer` slots and `empty`. On a phone it scrolls inside its own box with the first column kept in view.

## v0.33.2

Features affected: none (kit components only).

### Added

- **Button `chevron`**: a trailing, decorative down chevron for a button that opens a menu or a popover (a DropdownMenuTrigger's or PopoverTrigger's as-child), so it reads as "opens something" rather than an action. A link never draws one.

## v0.33.1

Features affected: none (kit components only).

### Fixed

- **The overflow menu trigger (⋮ / ⋯) is centred on its siblings**: Dropdown and DropdownMenu's wrapper was `inline-block`, which sits on the text baseline and kept descender room under the trigger, so the icon rode a few pixels above a Button or QuickAction beside it (row actions, card headers, tile footers). It is `inline-flex` now.

## v0.33.0

Features affected: **core** (kit.css sets the ring on the host's shadcn-vue surfaces) and **shell** (the bar sets the ring's colour; UserAvatar drops `ring`). After `composer update tey/kit`:

- `php artisan kit:scaffold core --diff --only=resources/css`
- `php artisan kit:scaffold shell --diff --only=resources/js/pages/Workspace`

then `--force=<path>` for each file you never edited. Without them, the kit's own surfaces (cards, notes, comments, its menus, popovers, dialogs and modals) already set the ring; the shell's bar and the host's shadcn-vue menus fall back to the page background.

core re-pinned: `sha256:0833d8d5…72eb` → `sha256:1f8dee2d…c37d`. shell re-pinned: `sha256:bb110778…8c56` → `sha256:4d65d619…44db`.

### Changed

- **Every Avatar has a gap ring in the colour of the surface it sits on**, replacing 0.32.0's white ring: `--avatar-ring`, set by the shell's bar, cards, notes and comments, menus, popovers, dialogs and modals, falling back to the page background (docs/avatars.md). On by default; `:ring="false"` leaves it off. A box-shadow, so no layout moves.
- **Avatar initials are white or black, whichever contrasts more** with the colour (`avatarInk()`, `AvatarColor::ink()`), so a light stored colour such as amber passes WCAG AA (4.5:1). Every palette colour keeps white.

## v0.32.0

Features affected: **shell** (its UserAvatar stub draws the ring). After `composer update tey/kit`:

- `php artisan kit:scaffold shell --diff --only=resources/js/pages/Workspace/Partials`

then `--force=<path>` for each partial you never edited. A shell whose UserAvatar or UserMenu predates 0.31 also gains the person's colour (it passes `avatar_color`).

### Changed

- **The shell's account avatar is the person's colour with a white ring** (on the bar, in the account menu and in the drawer), so every palette colour and a photo read on a dark bar as well as a light page.

### Added

- **Avatar `ring`**: a white ring around the avatar.

## v0.31.7

Features affected: none (kit components only).

### Added

- **PhotoField tile `:footer-label="false"`**: hides the footer's visible label when a badge already names the photo; Change and ⋯ stay right-aligned, and `label` still names the controls.

## v0.31.6

Features affected: none (kit components only).

### Changed

- **NoteCard's header wraps instead of cutting off**: on a narrow card the author wraps beside the avatar and the full date goes beneath it (never an ellipsis); the actions keep the top right and never shrink. Replaces 0.31.4's ellipsis.

## v0.31.5

Features affected: none (kit components only).

### Added

- **PhotoField `variant="tile"`** (docs/media.md): the standard photo tile, the same Card as a MediaCollection `tiles` tile and sized by its photo, with `badge` drawn on the photo and a footer holding the label, Change and a ⋯ menu (the host's `tile-actions`, emitted as `action(key)`, and a confirmed Remove). Clicking the photo still opens Change; an empty slot stays the dashed camera tile. The default look is unchanged.

### Fixed

- **PhotoField** no longer stretches in a taller grid row: the root is `content-start self-start`, so Change sits right under the photo.

## v0.31.4

Features affected: none (kit components only).

### Added

- **QuickAction** (Comment): a comment's quick action, a small ghost button with an icon and its label, for CommentItem's `quick` slot or NoteCard's `actions`. On a narrow card only the icon shows; the label stays its accessible name and its tooltip.

### Fixed

- **NoteCard on a narrow card**: the author, the time and the colour's meaning shrink and cut off with an ellipsis instead of running under the actions (an absolute date beside a quick action overflowed). The card is now a size container.

## v0.31.3

Features affected: none (kit components only).

### Added

- **Dialog `size="lg"` and `#footer-start`**: `lg` widens the panel to 36rem; `#footer-start` puts secondary actions (ghost Buttons, the other ways out such as "Decline…") at the footer's start, with Cancel and the action at its end. On a phone the end group wraps onto its own right-aligned line, inside the panel.

## v0.31.2

Features affected: none (kit components only).

### Added

- **ItemStack fanout**: `title` and `description` props (defaults keep "Arrange <label>" and the count) and a `#fanout-header` slot; one dashed full-width add row after the last item (a drop zone emitting `files` when `accept` is given, else a click emitting `add`) and an `#after` slot (docs/media.md).

### Changed

- **ItemStack footer**: the label, + and the ⋯ trigger share one centred 32px line with equal padding both sides, and the footer's controls are the kit's ghost Button, with a visible hover fill and focus-visible ring. The fanout's bare "Add <item>" link is replaced by the add cell.

## v0.31.1

Features affected: none (kit components only).

### Added

- **PageTabs `#actions`**: right-aligned at the end of the tab row (beside the select on phones). A `<Page>` with no visible heading (`:heading="false"`, or no title) that draws its tabs (`layout.navigation`) puts its header actions, status and `#actions` there instead of on a header row of their own; with a heading, nothing changes.

## v0.31.0

Features affected: **shell** and **workspace-ui** (their avatar pages pass the person's colour). After `composer update tey/kit`, take each page you never edited:

- `php artisan kit:scaffold shell --diff --only=resources/js/pages/Workspace/Partials` (UserAvatar, UserMenu, ShellDrawer, focusShell)
- `php artisan kit:scaffold workspace-ui --diff --only=resources/js/pages/Workspace/Dashboard/Partials/YouWidget.vue`
- `php artisan kit:scaffold workspace-ui --diff --only=resources/js/pages/Workspace/Settings/People/Page.vue`

then `--force=<path>` for each. An edited page keeps its neutral avatar until you add `:color` yourself.

### Added

- MediaCollection tiles: the footer shows the host's `item.label` (or the `#tile-label="{ item, index }"` slot) in place of the file name; the default stays the name. The ⋯ menu opens with the file name as its subject header (cut in the middle, the extension kept) and `item.caption` under it.
- docs/media.md shows ItemStack's `#menu` with the same file-name subject header as a MediaCollection tile.
- **EmailMessage forwards**: forwarded-message blocks (Gmail, Apple Mail, Outlook; nested ones in order) fold into collapsed "Forwarded from <sender>, <date>" disclosures holding their header lines, while every message's text stays visible. On by default; a body with no forward is unchanged; `:forwarded="false"` opts out. `splitForwards()` in `Kit/Text/emailForwards.ts` (docs/text.md).
- **One avatar colour per person** (docs/avatars.md): `AvatarColor::of($user)` derives a stable colour from the user's key (or uses a stored `avatar_color`), from a palette that carries white initials in both themes. Avatar takes `color` (or `identity`, derived in the browser by the matching `avatarColor()`) and draws it instead of the neutral disc. The shell user, People members, the You widget and comment authors carry `avatar_color`, so the header, notes, comments and an activity feed (pass it on the feed's actor as `media.color` or `avatar_color`) show one colour for one person.
- **InlineDropdown**: a link-styled trigger (optional icon, the current choice in medium weight, a chevron) that opens a menu of `menuitemradio` choices, the current one checked, under an optional subject header and in labelled sections. Items with `href` are links; any other choice emits `select` and `update:modelValue` (docs/inline-dropdown.md). Built generic: sort orders first, breadcrumb sibling menus later.
- **touched_at pattern** (docs/touched-at.md): the `Touches` concern (`protected array $touchesParents = ['assignment'];`), separate from Eloquent's `$touches`: a child's create, update or delete touches its parents' `touched_at`, and theirs, by a quiet update (no events, `updated_at` unchanged), only on tables with a `touched_at` column, once per request or job, cycle-safe. `Touch::without(fn)`, `kit.touch.console`, `$model->touchTree()`, an `alsoTouch()` hook, the `$table->touchedAt()` migration macro, and `TouchesAssertions` (`assertTouchesParent`, `assertCovered`/`uncovered`). UI convention: "Touched 3 days ago".
- **PhotoField** fills four gaps (docs/media.md). (1) `actions.replace` takes a plain `{ url, method }`, which the kit posts as multipart with `version`, or `true`, where the host posts the emitted `files`. Without direct routes, the modal keeps its drop zone and an empty slot keeps its camera tile. (2) `size`: `sm`, `md`, `lg`, or `fill` for its container's width and height. (3) `title` for the modal. (4) `actions.remove.confirm` words the Remove confirmation. Fixed: the Remove confirmation now renders inside the Change modal's `<dialog>`. Before, it rendered under the modal, and the drop zone painted over it.

### Changed

- **MediaCollection `tiles` renders one drop zone**: the grid's add tile. 0.30.1 also left a hidden, empty BulkDrop after the list, whose grid gap added 12px under the tiles.
- **A menu's trailing destructive rows get their divider** even with no labelled sections: Delete after Duplicate now sits below a separator in every action menu (ActionBar, ButtonGroup, RowActions).
- **A disabled InertiaAction is dimmed** and described by its `reason` (a visually hidden element on aria-describedby, as RowActions does); the tooltip stays.
- **InertiaAction keeps the host's class and data-\***: they land on its button or link instead of being dropped on a fragment.
- **DataTable's sticky header is desktop-only**: at phone width (below `sm`) the row cards flow with the page instead of scrolling inside a 70svh box.
- **ItemStack on a narrow tile**: with a host `#footer-label` (e.g. "Listing · 1 of 3"), the arrows join the footer and the separate "k / N" row goes (the position is still announced); the label keeps at least 6rem, and Add and Arrange go icon-only (names kept) when the footer is under 18rem. Without `#footer-label` the position row stays, now padded like the footer. New `:arrange="false"` hides the footer's Arrange… for a host that opens its own arrange view.
- **FloatingToolbar phone layout**: below `sm` the pill is one full-width row instead of wrapping into a tall balloon. The status truncates, the primary page action stays, and one ⋯ "More actions" menu holds the other page actions and then the client `items`. Before, three page actions shrank to one letter each. Desktop is unchanged. A slotted button still can't move into the menu, so pass `actions` and `items`. HeaderActions gains a `menu` slot (rows after its overflow) and always splits on the pill at phone width.
- **Menu rows line up across parts**: in the phone ⋯ menu the client items use the same row as the page actions (icon or icon-sized spacer, then label), and `ActionMenuItems` takes `iconSpacer` (HeaderActions `menuIcons`) so a page-action row keeps the spacer when only the items have icons.
- **CollectionSection Sort by** (and CollectionCard's and dashboard widgets'): an InlineDropdown (sort icon, current order, chevron) in place of the bordered InputSelect. Its menu is headed by the descriptor's label over the section's title. Tests that drove it as a `combobox` now find a button named "Sort by: <order>" and `menuitemradio` items.
- **InputSelect, not searchable**: the field reads as a button: a pointer cursor, no text caret, no text selection and no on-screen keyboard (`inputmode="none"`); only a searchable select shows a text cursor. Searchable stays off by default for up to 8 local options (`SEARCH_THRESHOLD`), on above it and for `filter="remote"`.

## v0.30.1

Features affected: none; `composer update tey/kit` is enough.

### Fixed

- **MediaCollection `tiles` is the proven photo strip again**: each photo is one square (or 4/3) kit Card, its picture above a compact CardFooter holding the drag grip, the middle-truncated name and the ⋯ menu, so every tile shares one baseline and is exactly a PhotoTile's size (the add tile is the grid's last cell). The grip and Move ←/→ row above each tile is gone: Move earlier and Move later are in the ⋯ menu, and the grip still moves a tile with the arrow keys, Home and End. Tiles take the width they're given (`minmax(min(7rem,100%),1fr)`).
- **Page header**: from `sm` up a long title wraps in its own column and the header actions stay on its row; below `sm` the actions still drop under it.

### Added

- **SortableList `gripInSlot`** (the slot gets `grip`, `move`, `first`, `last`, for an item that draws its own grip and moves) and an **`#after`** slot: one trailing cell in the same grid, not sortable. New MediaCollection labels: `selected`, `earlier`, `later`.

## v0.30.0

Features affected: none; `composer update tey/kit` is enough. Menus look wider, and new-tab arrows in menu rows move to the trailing edge.

### Changed

- **Menus are at least 14rem wide** (`min-w-56`, was 8rem), whatever their trigger's width, so a filename or a captioned row no longer wraps in a tile's or a split button's menu. A row's icons keep their size.
- **No icons inside a menu row's label.** A row that opens a new tab shows its arrow at the row's trailing edge, small and muted like a shortcut hint, and screen readers still hear "(opens in new tab)". In bars and buttons the arrow stays after the label.
- **ItemStack's footer** is padded like the rest of the tile.

### Added

- **ItemStack `#footer-label`** (`{ index, count }`): the host writes the footer, such as "Listing · 1 of 3", and it follows the arrows; the kit still announces the position.

## v0.29.2

Features affected: none; `composer update tey/kit` is enough.

### Added

- **PhotoTile `aspect="fill"`**: no aspect ratio; the empty tile fills the height its host gives it, to match a sibling tile (as ItemStack `fill`).

## v0.29.1

Features affected: none; `composer update tey/kit` is enough.

### Added

- **ItemStack `fill`**: the stack fills its container's height and the picture (contained, not cropped) takes the space above the counter and footer, so it matches a sibling tile's height.

### Fixed

- **CardHeader**: a long title truncates and leaves `#status` and `#actions` on its row; before, it took the row's full width and pushed the actions onto a second line.

## v0.29.0

Features affected: none; `composer update tey/kit` is enough. New parts are opt-in; tables that declare no row primary keep their layout.

### Added

- **Row actions, declared shapes.** `rowActions: { primary: 'edit' }` (DataTable prop or `TableQuery::rowActions(primary: 'edit')`, or `primary: true` on an action) makes every row the same shape: the primary as its icon (named and titled by its label), joined to a chevron menu of the rest; a row without that action shows its menu alone. `variant: 'menu'` puts every action in the "…" menu, a lone Delete included. `trigger: 'vertical'` draws ⋮ for compact places. Tables that declare nothing keep the earlier inferred layout.
- **ActionDialogs and `useActionRunner`**, exported: a page runs descriptors from its own buttons, rows or menus (`runner.run(action)`) with their dialogs hosted once. A confirm can carry a `prompt` (a labelled textarea posted as `reason` or its `name`; `required` keeps Confirm disabled until it has text), with the server's error under it and other errors listed. An action's `form` names a `form-<name>` slot drawn in a Modal with `submit(data)`, `errors`, `busy` and `close`. An action's `payload` posts with its visit, under the dialog's fields. A refused visit keeps the dialog open. `ActionMenuItems` is exported too.
- **Dialog `confirmDisabled`.**
- **EmailMessage**: one email as a mail client shows it (header rows with empty ones left out, the body as a TextCode card or a TextLong with `limit`, attachments). docs/text.md.
- **BusyIndicator**, also exported as **Spinner**: an inline spinning circle (still under reduced motion) with a label slot. docs/text.md.
- **`reveal(target, { duration, block })`**: scrolls a just-changed item into view (smooth unless reduced motion) and flashes a ring with `data-highlighted`. docs/text.md.
- **`applyFormDefaults()`**: call it once in the app's entry and every Inertia `<Form>` defaults to `setDefaultsOnSuccess: true`, so a saved form is no longer dirty and the leave prompt stops. docs/submit-form.md.
- **The media family** (kit#1043). `MediaGallery`: a read-only row of mixed files with a lightbox (Previous/Next, arrow keys), a placeholder until the generated thumbnail exists, `maxThumbnails` with "+N", `small|medium` and `filenames`. `MediaThumbnail`: a square `{thumb, card}` picture, `sm|md|lg`, a muted tile when there is none. `PhotoTile`: the dashed camera tile for an empty photo slot (drop, paste or click). `ItemStack`: a stack with "k / N", Previous/Next and an Arrange fanout on SortableList, whose reorder sends the version and rolls back on a 409. `PhotoField`: one photo slot whose Change modal shows the current photo, replaces it by drop or paste (directUpload), picks from `sources`, and removes it after a confirmation, each write carrying `version`; it emits `replaced`, `chosen` and `removed`.
- **MediaCollection `layout="tiles"`**: square or 4/3 tiles with `badges`, `selected-ids`, `dim-ids`, per-tile `tile-actions` (emitted as `action`), `show`, a placeholder until `thumb` exists, and a camera add tile; `empty="photo-tile"` in any layout. `MediaItem`'s `size`, `width`, `height` and `srcset` are now optional, and it takes `thumb` and `pending`.
- **Media family, second round.** MediaGallery `thumbnails` (false: a lightbox only) and an exposed `show(item or id)`. MediaTileAction `icon` (an actionIcons name or a component) and `attrs` (bound on the menu row). MediaCollection tiles: `busy` (disables the add tile and shows progress), `maxFiles`, `sortable` without a reorder url (emits `reordered(from, to)`; `move` stays the move to another collection), and `indexOffset`. ItemStack and SortableList `persist(order, version)`: the host's own save in place of the reorder request, with the same version and rollback rules. `saved` now also carries the parsed response body, and SortableList emits `moved(from, to)` alongside `update`.
- **`directUpload(file, { ticket, register, maxBytes })`**, exported with `tooLarge`, `DirectUploadError` and `UploadTooLargeError`: a file over the cap is refused before any request with "<name> is larger than N MB".
- **Widget and WidgetHeader** (docs/widgets.md): a dashboard widget frame on its own card (`bg-card`, drawn on a tinted ground too) with a header of title, avatar, meta, count badge and actions; `loading` (a busy skeleton), an `empty` state drawn by EmptyState, a `planned` dashed frame, `action-placement` header or footer, and `bare`. Slots `title`, `avatar`, `meta`, `badge`, `actions` and default.
- **SegmentLinks** (docs/widgets.md): in-place filter segments that are links (`{key, label, href, count?, tone?}`), the `current` one marked `aria-current`, `appearance` link or neutral, and a `navigate` emit that lets a page take over the visit (a partial reload).

- **MediaCollection tiles**: a dimmed tile dims only its picture (its name keeps full contrast), and each tile's ⋯ trigger carries `data-media-menu`.
- **SortableList** shows a failed or stale save inline (`role="alert"`, `data-sortable-error`) until the next save succeeds, which shows a quiet "Saved" (`data-sortable-saved`); before, it was only announced.
- **SortableList `settle`** (ms): moves show at once and one request goes once they stop, with the final order; ItemStack's fanout settles for 400ms. Closing the list sends pending moves at once.
- **MediaCollection `hostUpload`**: the add tile or drop shows without `direct` and only emits `files`, for a host that runs its own uploads.

### Fixed

- **FileInput `dropzone`** keeps `autofocus`: the generated Welcome photo step focuses its field on load again.

## v0.28.1

Features affected: none; `composer update tey/kit` is enough.

### Fixed

- **CommentForm** posts the colour once, as `colour`; the radios' own per-form field no longer posts beside it, which a strict FormRequest refused.
- **CommentForm** collapses after a press elsewhere has clicked, not on the blur before it: a press on Done or Show more below an open, empty composer used to miss as the composer shrank.
- **CommentItem's Delete** is destructive (red text) and named for what it deletes ("Delete comment by Ana Lopez"), as in the kit's row menus. DropdownItem has a `destructive` prop for this, and DropdownConfirm `variant="danger"` uses it.

### Added

- **CommentItem / CommentThread `onViewImage(image, images)`**: a gallery tile opens in the host's own viewer instead of a new tab (a modified click still opens the tab).

## v0.28.0

Features affected: session-ui and workspace-ui (the photo pages). After `composer update tey/kit`, take them with:

- `php artisan kit:scaffold session-ui --diff --only=resources/js/pages/Welcome/Photo`
- `php artisan kit:scaffold workspace-ui --diff --only=resources/js/pages/Workspace/Account/Profile`

A minor: row menu items now show icons, and the generated photo pages use FileInput's dropzone. Menus gain labelled sections and subject actions (opt-in).

### Changed

- **Profile and Welcome photo pages** (session-ui, workspace-ui) use FileInput's dropzone: a photo can be dropped, pasted or browsed, and one over the server's `max_kb` is refused in the browser before upload. Generated pages are the app's, so take it with `php artisan kit:scaffold session-ui --diff --only=resources/js/pages/Welcome/Photo` and `php artisan kit:scaffold workspace-ui --diff --only=resources/js/pages/Workspace/Account/Profile`.
- **Row menu icons:** each RowActions menu item shows its icon: the action's `icon`, else the common intent's (Edit, Delete, Merge, Download…), as other kit menus do. README, "Row menu icons".

### Added

- **Menu sections** (opt-in): an action's `section` puts it in a labelled section of its menu (role group, named by its label, skipped by the arrows), separated from the next. ActionBar, ButtonGroup and row menus. README, "Menu sections".
- **Menu subject actions** (opt-in): `subject.actions`, up to three icon menu items on the caption line, first in the arrow-key order. README, "Menu subject actions".

### Fixed

- **FileInput `dropzone`** puts the field's id on its file input (BulkDrop's new `inputId`), so the field's label names it and a click on the label opens the picker. It was on the zone's wrapper.

## v0.27.3

Features affected: none. No lineage needs kit:update; `composer update tey/kit` is enough.

### Fixed

- **RowActions split menu** opens 4px below its trigger, like the ⋯ menu. It used ButtonGroup's page-level 10px gap, which put a table row's menu over the next row.

## v0.27.2

Features affected: none. No lineage needs kit:update; `composer update tey/kit` is enough.

### Added

- **Comments** (opt-in, for adopting apps): CommentItem and CommentThread take `time-format` `absolute`, `attachment-layout` `gallery` (images as thumbnails, other files listed) and `menu-icons`, and a `meta` slot in the header line and an `attachments` slot. CommentForm takes `before` and `after` slots whose inputs post with the form. NoteCard has a `meta` slot. docs/comments.md.

## v0.27.1

Features affected: none. No lineage needs kit:update; `composer update tey/kit` is enough.

Upgrading: if you encrypted a value by hand before passing it to `updateIfCurrent()`, pass the plain value now, or it is encrypted twice.

### Fixed

- **GuardsStaleWrites::updateIfCurrent()** now runs the model's casts and mutators, as `save()` does. Before, it wrote through the query builder: an `encrypted` column was stored as plain text (and its next read threw "The payload is invalid"), and enum, datetime and array casts were skipped. If you encrypted a value by hand before passing it, pass the plain value now, or it is encrypted twice.

## v0.27.0

Features affected: none. No lineage needs kit:update; `composer update tey/kit` is enough.

A minor: every kit menu shows an action's description under its label, wrapping, and a menu can name what it acts on in a subject header (opt-in). With them, the components that were missing for one app's adoption: EmptyState align and first-use, Textarea defaultValue, hasFocus and autosize, DescriptionList grid and compact, a controlled SearchBox, a FileInput dropzone, and a page-wide drop guard.

### Added

- **Menu subject** (opt-in): a header row naming what a menu acts on, a one-line title (cut in the middle for `kind` `file`, `path` or `url`) and a muted, wrapping caption, above the items. `subject` on DropdownMenu and ButtonDropdown, `menuSubject` on ButtonGroup and ActionBar, `subject` on RowActions (`true` uses the row's name) and `rowSubject` on DataTable. It is not an item and describes the menu (aria-describedby). README, "Menu subject".
- `FileInput` `dropzone`: the kit's dropzone in place of the native picker, taking one file by drop, paste or browse, with `maxBytes` (10 MB by default) checked in the browser and `label` naming the field (#1044).
- `DescriptionList` `layout` `grid` (the term over its value, in `columns` 1 to 3 from `sm` up) and `compact` (the pairs in one wrapping row), and `highlight` on an item (the success tint, a check and a spoken "(matches)"). The default `inline` layout is unchanged (#1044).
- `SearchBox` controlled mode: pass `results` (with `busy`, `failed` and `partial`) and bind `v-model:query`, and the box never fetches; choosing a result emits `select` (and still visits its `url` when it has one), and Enter with none active emits `submit`. `url` is now optional. The fetching mode is unchanged (#1044).
- `EmptyState` `align` (`center`, the default, or `start` for a widget's body), `variant` `first-use` (a dashed border, for a place that has never had anything in it), and `icon` as a name from a server descriptor (the empty states' own icons, then the action icons; an unknown name draws no icon). Existing empty states render as before (#1044).
- `Textarea` `defaultValue` (the starting text without a v-model), `hasFocus` (focus on mount), `autosize` (grows with its content from 4rem up to 20rem, then scrolls) and an exposed `focus()`. Existing textareas render as before (#1044).

### Fixed

- **A file dropped just outside a dropzone no longer opens in the browser and leaves the app** (#1044). While any dropzone (BulkDrop) is mounted, a page-wide guard keeps a file released outside every zone from the browser, and every zone shows its ring while files are dragged over the page.

### Changed

- **Menu items show their description, wrapping, in every kit menu** (Jasper's request). An action descriptor's `description` now shows under its label in header More menus, ActionBar and ButtonGroup menus and split buttons, as RowActions already did; RowActions no longer truncates it to one line. A `DropdownItem` `#caption` and an action's description are hidden from the item's name and read as its description (aria-describedby), so the name stays the label. Menus whose actions already carry a description now show it. README, "Menu descriptions", says when to add one.

## v0.26.0

Features affected: core. Run `php artisan kit:scaffold core --diff --only=resources/css/kit.css` for the new tone tokens in kit.css, then `--force` that path.

A minor: the kit has one fixed set of ten named tones. Badge takes the five new ones and a `dot`, and ColourDot and ToneLabel are new. Existing badges look the same. The new tone tokens live in `kit.css`, so run `php artisan kit:update core` to use them (#1042).

### Added

- Five category tones, `purple`, `teal`, `pink`, `orange` and `slate`, beside neutral, info, success, warning and danger, as `--kit-tone-*` tokens with a background, foreground, border and dot, AA in light and dark. `TONES`, `toneOf()` and the `Tone` type are exported (#1042).
- `Badge` `dot`: the tone's dot before the text (#1042).
- `ColourDot`: a tone's dot, decorative unless `label` names it, and `ToneLabel`: muted text after a tone's dot (#1042).

## v0.25.8

Features affected: none.

Features affected: core.

A patch: a page that outlived a deploy reloads, or says a new version is available, through two documented hooks the shell's Toaster installs once, and the missing file's own request is a plain 404 before the session starts. Apps get both by updating the kit.

### Fixed

- **After a deploy, a failed lazy chunk reloads the page, or shows "A new version is available." while a form is unsaved** (#1059, [docs/toasts.md](docs/toasts.md#after-a-deploy-a-new-version)). A page loaded before a deploy asks for chunks the deploy removed, so a lazy page or component failed with a 404 and nothing happened. The Toaster now installs, once, a listener for Vite's `vite:preloadError`: it handles the error (`preventDefault()`) and reloads with `window.location.reload()`, unless a form frame on the page with warn-on-leave on is unsaved (its form dirty, or pending work such as an upload: the leave guard's own state, `pageUnsaved()` in `Form/formFrame.ts`). Then it shows the notice instead, and the edit is kept. It also listens to Inertia's `location` event: a version change shows the same notice, and Inertia's own handling is left unchanged (on a background request, such as `router.reload()` or a poll, Inertia keeps the page). The notice is one quiet, persistent toast with a Reload action, shown once per page load whichever hook fires first.
  Features affected: core
  - **The missing chunk's own request is a plain 404** ([docs/deploy.md](docs/deploy.md#a-missing-build-file)). A request under the Vite build directory (`build` by default, or the app's `Vite::useBuildDirectory()`) that names no file in `public/` fell through to Laravel: it started a session, set an XSRF cookie and rendered the full HTML error page. Global middleware the kit's service provider prepends (`Tey\Kit\Http\MissingBuildAsset`) now answers it with a `text/plain` 404, before routing and the `web` group, so no session or cookie. A file that exists and any path outside the directory go through as before. The web server serving the build directory itself is still the cheapest answer.
  - **Inertia version.** The `location` event needs `@inertiajs/vue3` 3.6 or later; the kit's floor stays `^3.0`. Below 3.6 Inertia fires no `location` event and reloads the page itself on a version change, so there is no notice for it there; the `vite:preloadError` reload works on every version. The listener is registered without Inertia's event types, so the Toaster still type-checks against 3.0–3.5, whose types don't name `location`.
  - **Tests.** `test:js` (`tests/js/new-version.test.mjs`): the decision for each hook, clean and unsaved; the handled error; one persistent notice across both hooks, with Reload reloading; a location visit that isn't a version change left alone; one install. The browser job (`leave.html`, on the real `@inertiajs/vue3` 3.7.1, 3 new tests; the floor is 395): `vite:preloadError` with a clean form reloads the page; with a dirty form the page and edit are kept and one notice shows, and Reload asks through the leave guard, then reloads; a background `router.reload()` answered 409 with a new `X-Inertia-Version` keeps the page and shows the notice. Without the change all three fail, and with the unsaved check stubbed out the dirty-form test fails.
  - **Tests, the 404.** `composer test:build-miss` (new), on a synthetic host through the real HTTP kernel with a `web` route and a `web` fallback: a missing `/build/x.js` and `/build/assets/…` answer a `text/plain` 404 with no Set-Cookie and never reach the fallback; a normal route still gets its session and XSRF cookies; an existing file, `/buildings/x.js` and `/build` go through; after `Vite::useBuildDirectory('assets/dist')` a missing `/assets/dist/…` is the 404 and `/build/x.js` goes through. Without the middleware the missing file reaches the fallback with both cookies.
  - **Not covered:** a real deploy and a real missing chunk (the browser test dispatches the event as Vite's preload helper does), Inertia below 3.6, a web server in front of the app, a consumer app, and browsers other than Chromium.

## v0.25.7

Features affected: none.

Features affected: core.

A patch: three InputSelect fixes. In a modal, Escape on a closed select now closes the modal; the trigger takes Input's background; and the chevron sits at the field's 12px end inset.

### Fixed

- **Escape on a closed InputSelect closes the modal around it** (#1060). Escape on an open list closed only the list (correct), but the field then kept every later Escape to itself, so the modal stayed open until focus left the field. The field now keeps Escape only when it has something to close, drop or clear: an open list, typed text, or a value in a clearable field. Otherwise the key goes on, and a ModalPanel closes as it does from any other field. A read-only select, which opens nothing, passes Escape on too.
  Features affected: core
- **InputSelect's trigger has Input's background** (#1060). It was `bg-background`, so on a white card over a grey page it showed the page's grey where an Input beside it showed the card. It is now Input's `bg-transparent` with `dark:bg-input/30`. The read-only fill (`bg-muted`) and the invalid border and ring are unchanged.
  Features affected: core
- **InputSelect's chevron ends 12px in from the field's end border, the field's start padding mirrored** (#1060). It sat 10px in at sm and up and 18px in below sm, where its 32px hit area centred it. The chevron's button now runs to the border and ends its icon at 12px, at every width; below sm it keeps its 32px by 44px hit area. A field showing Clear reserves 68px of end padding below sm (it was 56px), so text no longer runs under Clear there. The trigger stays 36px tall.
  Features affected: core
  - **Tests.** The browser job (`select-modal.html`, 3 new tests; the floor is 392). In a ModalLink modal, with the native `<dialog>` and with the role=dialog panel: the list opens, Escape closes only the list with focus kept in the field, and a second Escape closes the modal; Escape on a read-only select closes it too. On a white card over a grey ground, the trigger's computed background equals the Input's beside it, in light and dark. At 390 and 1280px, the chevron's inset is measured at 12px on a one-value, a clearable and a one-chip select, each 36px tall, with Clear clear of the chevron and the text. On main, all three fail: the second Escape leaves the modal open, the trigger is `rgb(245, 245, 245)` against the Input's transparent, and the chevron is 18px in at 390px.
  - **Not covered:** a consumer app's own modals and forms, and browsers other than Chromium.

## v0.25.6

Features affected: none.

Features affected: core.

A patch: InputSelect's trigger is 36px at every width, as the other inputs are, and a select picks in a server-driven modal whose panel is the package's role=dialog one. Below sm the trigger is 8px shorter than before (44px to 36px), by the owner's ruling on #1048.

### Fixed

- **InputSelect's trigger is 36px at every width, the height of Input, InputDate, InputTime and InputNumber** (#1048). It was `min-h-11` (44px) below sm, and at sm and up its padding and line box made it about 38px, so a form with an Input beside it was uneven and every page with a select grew. It is now 36px below sm too (it was 44px), matching the other inputs, as ruled on #1048, and exactly 36px at sm and up. A multiple select grows only when its chips wrap to a second line. The clear and chevron buttons keep their 44px hit area below sm (they sit outside the field's flow, so the field stays 36px), as do a chip's remove buttons and the option rows.
  Features affected: core
- **A pick in an InputSelect inside a server-driven modal sets the value when the modal's panel is the package's role=dialog one** (#1048). With `@inertiaui/modal-vue`'s `useNativeDialog` off, the panel is a `role="dialog"` element with the package's focus trap, but the kit's overlays only rendered into a native `<dialog>`, so a select's list went to `<body>`. Pressing a result moved focus to the list, outside the trap; the trap took focus back, the field blurred and the list closed before the click landed, so the model never changed (a remote result and a local option alike). `ModalPanel` now gives its overlays the role=dialog panel too, so the list, and every kit menu, popover and confirmation in that modal, renders inside it. A native `<dialog>` (the package's default) is unchanged.
  Features affected: core
  - **Tests.** The browser job (`select-modal.html`, on the real `@inertiajs/vue3` and `@inertiaui/modal-vue`, 3 new tests; the floor is 389): a one-value, a clearable and a one-chip InputSelect measured at the Input's 36px beside it, at 390 and 1280px, and chips that wrap taller; in a ModalLink modal, with the native `<dialog>` and with the role=dialog panel, a `filter="remote"` result picked by click and by keyboard, then a local option in the same modal, each read from the model and from the posted Save. On main the height fails (44px at 390) and the click pick fails in the role=dialog panel; the keyboard picks already passed there.
  - **Not covered:** a consumer app's own remote search or modal; a native `<dialog>` pick that fails was not reproduced here, and browsers other than Chromium.

## v0.25.5

Features affected: none.

Features affected: core.

A patch: comment and note components join `@kit/ui`, Avatar takes a new prop, and a menu item's `@chosen` now fires. No existing default look changes.

### Added

- **Comments and notes: `NoteCard`, `CommentItem`, `CommentForm` and `CommentThread`** ([docs/comments.md](docs/comments.md)), with their data types (`CommentData`, `CommentComposerData`, `CommentAuthor`, `CommentColour`, `CommentAttachment`, `CommentGroup`, `CommentTone`) and `COMMENT_TONES`. They are presentational: the server sends each comment, composer and action, a save is the Inertia `<Form>` its composer names, a delete is an Inertia visit, and nothing is fetched as JSON.
  Features affected: core
  - `NoteCard` is the card a comment or note sits on: a colour accent on its left or top edge (thin, medium or wide; the status tones on the kit's text tokens, the four note colours, anything else muted), a header with the avatar, author, time slot and the colour's meaning, an `actions` slot, and `compact` (one line) and `flush` (a tile) forms. The colour's label is read with the author, so a colour never carries meaning alone.
  - `CommentItem` is one comment with its relative time, body (Show more with `collapsible`), files (FileList; a pending thumbnail shows its type, never the original), subject link and replies. Its menu offers the server's Edit (the editor in place), Reply (a composer below) and Delete (confirmed with the action's `confirm`, then a DELETE with `expected_version` and an `intent_key`; a refusal shows inline; one that needs a typed confirmation, which a menu can't ask, shows disabled with that reason, as `DropdownAction` does). Slots: `quick` (the host's buttons before the menu) and `footer`.
  - `CommentForm` is the composer for a new comment, a reply or an edit. A new one rests as one line beside the writer's avatar and opens on focus into the box with Attach a file, the colours, Cancel and the submit. It saves on Cmd/Ctrl+Enter (Enter with `enter-saves`) and posts `body`, `colour`, a fresh `intent_key`, the composer's `fields` and the chosen `files`; an edit adds `expected_version` and `remove_attachments`, and a PUT or PATCH is posted with `_method`, so its files arrive as multipart. Files come by drop, paste or the Attach button (BulkDrop). After a save it clears and keeps focus in the box.
  - `CommentThread` is a titled PageSection with the composer, then the comments or `groups` of them, or `empty`.
  - **Tests.** The browser job (`comments.html`, on the real `@inertiajs/vue3`, 9 new test runs): axe in light and dark at rest and with the composer open; each accent width on each edge, the tones on their tokens, an unknown tone muted and the flush tile; the article's accessible name; compact as one line; no request for a pending thumbnail; the composer resting, opening, closing on Escape and saving on Ctrl+Enter (not Enter) with its colour, fields, file and intent key, then cleared (its native file input too) with focus kept and a new key on the next save; an edit's `_method`, `expected_version` and removed file, with focus back on the menu; an editor kept mounted after a save goes back to its comment with its Remove boxes unticked, so the next save resends no removal; a delete's confirmation, its DELETE and a refusal shown inline; a delete that needs typing shown disabled, asking and sending nothing; a reply posting its own fields. `typecheck/fixtures/Comments.vue` compiles the props, types and exposed methods.
  - **Not covered:** a consumer app's own server, real file uploads to a disk, and browsers other than Chromium. The notes feature's page partials don't use these components yet.
- **`Avatar`'s `size`**: `xs` (20px), `sm` (28px), `md` (32px, the default), `lg` (40px) or `xl` (80px, as `large`). Without it, an avatar draws as before.
  Features affected: core

### Fixed

- **A menu item's `@chosen` fires, after the menu has closed and returned focus.** `DropdownItem` emitted `chosen` once the menu had closed, by which time the closed menu had unmounted the item, and Vue drops an unmounted component's emits, so the handler never ran. It is now a prop (`onChosen`), which `@chosen` still sets. The queued work also waited one timer too few: Reka returned focus to the trigger after it ran, so work that moved focus (into a form it opened) lost it. Nothing in the kit used `@chosen` before CommentItem's Edit and Reply, which cover both.
  Features affected: core

## v0.25.4

Features affected: none.

Features affected: none.

A patch: a Field reads errors by bracket or dot path and in a Repeater row, `InputCalendarDate` is new, and FormActions gains a compact density. Each is an addition; no default look changes.

### Added

- **A Field finds its error by bracket or dot path, and in a Repeater row** ([docs/form-fields.md](docs/form-fields.md), #1039). `<Field name>` read only `errors[name]`, so a Field named with a native bracket path (`items[0][name]`, or `items[0].name`) never showed Laravel's dot-keyed error (`items.0.name`). It now finds it whichever way either is written; an exact key still wins. Inside a Repeater row, a Field named under that row (the row slot's `name('amount')`) reads the row's errors, re-keyed from where the row was when the server answered, so an error follows its row when the rows move; a host no longer passes `errors[name('amount')]` itself. A Field's markup, look and aria are unchanged. `fieldError(errors, name)` (`Form/repeaterState.ts`) is the lookup.
  Features affected: core
- **`InputCalendarDate`: a date that may be empty says "Not set" and can be cleared** ([docs/date-pickers.md](docs/date-pickers.md#a-date-that-may-be-empty-inputcalendardate), #1039). InputDate with `emptyLabel` ("Not set") under the field while it has no date, and a Clear button (`clearLabel`, named "Clear <label>") while it has one, except when `required`, `disabled` or locked. Clear submits `''`, emits it through `v-model` and `canonical`, fires the form's `input` event and focuses the field; a form reset restores the starting value (with `v-model`, the value it mounted with, through the model). `name` defaults to `id`; `span` is a FormCard's columns, as on Field. Exported from `@kit/ui`, in the contract (`InputCalendarDateProps`) and the date pickers' adoption row. InputDate is unchanged.
  Features affected: core
- **FormActions `density="compact"`** ([docs/form-fields.md](docs/form-fields.md#formactions-density), #1039). For a bar inside something small with its own edge (a comment composer): no top border or padding of its own and an 8px gap, with `data-density="compact"`. The default bar keeps its border, 24px by 12px padding and 12px gap. `FormCardProps` leaves `density` out: a FormCard's footer is the default bar.
  Features affected: core
  - **Tests.** `test:js` (`tests/js/number.test.mjs`): `fieldError` with bracket, mixed and dot names against dot-keyed and bracket-keyed errors, another field of the row, `2` against `20`, and an exact key first. The browser job (`?field-paths`, three tests; the floor is 379): Fields named `title`, `contacts[0][email]`, `contacts[0].email` and `contacts.1.name` show Laravel's errors and are `aria-invalid` and described by them, a clean Field is described by its description only, and the default Field's classes are unchanged; a Repeater row's error shows on its Field and follows the row when it moves up (on main the row's Field shows nothing); InputCalendarDate's "Not set", Clear (absent when required, disabled or locked), the empty submitted value, `v-model`, the form's input event and focus after Clear, a date chosen from the calendar and a form reset (a cleared `v-model` date comes back through the model); the default and compact FormActions measured for border, padding and gap; axe with contrast, light and dark. `bin/typecheck-components.sh`: InputCalendarDate's props (`id` required, `span` 1 to 6) and FormActions' `density`.
  - **Not covered:** a host's real Inertia `<Form>` (the fixture provides the context Inertia does), a consumer app, and a screen-reader run.

## v0.25.3

Features affected: none.

Features affected: none.

A patch: `kit:query-report`, a new on-demand command that shows what each page costs in queries (see Added), and two changes an app's own tests need when it comes from below 0.24, found by an adopting app (see Upgrading). No default changes.

### Added

- **`kit:query-report`: an on-demand per-page query report.** `php artisan kit:query-report` requests every page the app declares (`WorkspaceRoutes::page`'s full form and `PersonalPages::page`), plus any GET route `--route=<name|pattern>` matches, in-process through the HTTP kernel. It signs in as `--user=<id|email>` in `--workspace=<id|slug>`, by default the first active member and their workspace. For each page it prints the status, the total queries, the exact duplicates (the same SQL with the same bindings), the most repeated statements with their counts, and the time. A summary line ends the report: the number of pages, the median and worst query counts over the pages that answered 200, the per-page duplicate floor and the worst page. `--json` prints it as JSON, `--only-duplicates` lists only the pages with duplicates, and `--repeat=N` reports the median of N runs, after one warm-up request that is not counted. A page whose route parameters it can't fill is listed as skipped, with the reason; a non-200 page is reported, not fatal. Information, not a gate: run it locally to see what a page costs ([docs/query-report.md](docs/query-report.md)).
  Features affected: core, workspaces
  - **It writes nothing.** It seeds nothing and runs against the configured database. Each request runs in a transaction on each connection it writes to, opened just before the page's first statement that is not a plain read (so reads run as they do in production) and rolled back after the request, terminating callbacks included. The session and every cache store are array stores, and mail, notifications and the queue are faked. It refuses to run in production without `--force`. If a page commits its transaction, it rolls back every other connection, then stops with a non-zero exit. It is not a sandbox: a page that writes a file or calls an external API directly still does so.
  - **Page declarations.** `WorkspaceRoutes::page` (the full form) and `PersonalPages::page` now mark the route as a page (`kit_page` in its action). That is how the command finds pages, cached routes included.
  - **Tests.** `composer test:query-report` (new) tests the command, not any app's counts. It finds the kit's declared pages and fixture pages, in the full form only, and adds an undeclared route only when `--route` matches it. On a fixture page it reports 6 queries more than an empty page and 2 exact duplicates (one row read three times, three rows read once each), with each repeated statement and its count. `--repeat=3` gives the median, not the mean, after a warm-up. Writes roll back: inserts, an update in the page's own transaction, a delete on a second connection and a terminating callback's insert, with no cache entry (database or file store), job or session file written. The dashboard counts the same in the report as in a request outside it (an open transaction alone would add 12 duplicates through the widgets' savepoints). A page that commits the report's transaction on one connection stops the run, with the other connection it wrote to still rolled back. It refuses production without `--force` and requests nothing; it skips a page with an unfilled parameter, with the reason, and reports a page that fails, or whose terminating callback throws, as a 500 while the run carries on. `--route` matches by name and by URI pattern. The summary is checked against the pages it reports. It also covers `--only-duplicates`, `--user`, `--workspace` and the refusals, and the text output.
  - **Not covered:** PostgreSQL (with or without RLS), MySQL, a real artisan process, and consumer apps' own pages.

## v0.25.2

Features affected: none.

Features affected: none.

Allows tey/mod 0.14, and adds two changes an app's own tests need when it comes from below 0.24, found by an adopting app (see Upgrading).

### Changed

- **tey/mod 0.14 is allowed.** The constraint is now `^0.11.6 || ^0.12 || ^0.13 || ^0.14`, so an app can take mod 0.14's automatic dev discovery cache. No kit code changed.

### Upgrading

- **From below 0.24: call `withCredentials()` in your base TestCase.** Laravel's test client sends no cookies on a JSON request (`postJson`, `putJson`, `getJson` and so on) unless the test calls `withCredentials()`. From 0.24, each such request after a sign-in therefore runs under a fresh session id. `TrackSignedInDevice` treats that as a regenerate and moves the device row to the new id, so the test's next cookie request, still on the old id, is signed out (a 302 to the login page, or Unauthenticated). The fix is one line in the app's base `TestCase::setUp()`:

  ```php
  protected function setUp(): void
  {
      parent::setUp();

      $this->withCredentials();
  }
  ```

- **From below 0.24: adopt a `sessions` row before expecting it listed.** The signed-in devices list (`OtherSessions::list`, the Security page's `sessions`) now comes from the `signed_in_devices` table on every driver but `array`, not from the rows in `sessions`. A test that inserts a `sessions` row and expects that device listed must give it a row first with `SignedInDevices::adopt($sessionId, $userId, $agent, $ip, $lastActive)`, as `kit:devices:backfill` does. The item then shows the parsed browser and platform ("Firefox on Windows") and the network's prefix (`198.51.100.0/24`), not the raw user agent and IP:

  ```php
  use Illuminate\Support\Facades\DB;
  use Illuminate\Support\Str;
  use Tey\Kit\Features\SessionUi\Account\SignedInDevices;

  $id = Str::random(40);
  $agent = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64; rv:128.0) Gecko/20100101 Firefox/128.0';
  DB::table('sessions')->insert(['id' => $id, 'user_id' => $user->id, 'ip_address' => '198.51.100.7', 'user_agent' => $agent, 'payload' => '', 'last_activity' => now()->timestamp]);
  SignedInDevices::adopt($id, $user->id, $agent, '198.51.100.7', now());
  ```

  `adopt()` returns false, and adds nothing, when the session already has a row, the person is gone, or every other session of theirs was ended since the upgrade. The `array` driver (Laravel's default in `phpunit.xml`) lists no devices at all, adopted or not: run such a test on the `database` driver (`config(['session.driver' => 'database'])`, with a `sessions` table).

## v0.25.1

Features affected: none.

Features affected: core, workspaces, settings, session-ui

A patch release: the lookups a page's shell, layout and widgets each repeat run once per request. No API is removed and no default changes.

### Changed

- **Request memos for shared lookups, on Laravel's `once()` (#978).** `RequestMemo`, the request's memo, now keeps each answer with `once()`, keyed on a scope object the request-scoped instance owns, and covers more of the lookups a page repeats. Each runs once per request: the current workspace by id (`Workspaces::find()`, which `Workspaces::run()` with an id, the deprecated `TenantBoundary`, `ResolveWorkspace`'s remembered workspace, `WorkspaceUrl` outside a session and the settings navigation use), every `user_state` key a person has in one workspace or their own (one query, which `UserState::get()`, `has()` and `many()` answer from), the workspace's settings (`WorkspaceSettings::current()`: each caller gets its own copy, so an unsaved change reaches no other), the avatar (`Avatars::urls()`), ownership (`RequestMemo::owns()`, for the onboarding step and the shell's Leave action), the workspace's confirmed timezone, and the membership and account it already covered.
  Features affected: core, workspaces, settings, session-ui
  - **Never stale, never carried over.** The memo empties on any write statement or locking read (`for update`, `for share`, `lock in share mode`) on any connection, by any path, including a raw query or a package's pivot; on an Eloquent write, as before; on a rollback; on SQLite, which compiles no lock, when the outermost transaction begins; and when a queued job starts or ends, so a job run in the request (the sync queue) reads afresh and the request after it does not keep the job's answers. `UserState::set()`, `forget()` and `forgetAll()` and `WorkspaceSettings::save()` empty it too. It answers only for the request object that began it (held weakly, so a later request PHP gives the same object id is not taken for it), and the instance is scoped, so Octane's flushes after each request (`Once::flush()`, forgetting scoped instances) and the queue worker's reset each empty it on their own.
  - **RLS.** A nested `Rls::within()` (and so `Workspaces::run()`) for the workspace the transaction already carries reads the setting and changes nothing: no `set_config` going in or coming out. Decided from the transaction's own value each time, never a copy kept in PHP. One for another workspace still switches and restores, also when it throws.
  - **Measured** on the check's pages (the kit's widgets, an owner of two workspaces with a photo and a saved timezone): on SQLite the dashboard went from 30 queries (12 of them exact duplicates) to 18 (2), its deferred people list from 27 to 19, and General settings from 17 (3) to 15 (1). On PostgreSQL with RLS on (a scratch run of the same pages, not a check), the dashboard went from 37 queries and 5 `set_config` to 21 and 1, and General settings from 27 and 7 to 19 and 1. The duplicates left: Concierge reads the account itself before the kit's memo does (concierge#164), the roles pivot is read again inside each Concierge context run (the You card's role and the permission set), and each nested run reads the RLS setting once.
  - **Tests.** `composer test:request-memos` (new): query budgets for the dashboard, its deferred people list and General settings, where with `once()` off every covered lookup repeats and on each runs once and the only exact duplicates are the documented ones; a write and then a read in one request for user_state, settings, avatar, workspace, ownership and membership, by the kit's writers and by raw queries, plus a rollback and a read after a transaction begins; two requests in turn as different people and workspaces with nothing shared, also with no write seen in between; Octane's `Once::flush()` and `forgetScopedInstances()` each emptying a live memo on its own; and a job, run in the request (sync) and after it by the worker's `runNextJob` (which resets nothing), reading afresh. `composer test:rls` covers the `set_config` skip. `composer test:inertia-shares`' clock probe now counts every `user_state` read (the clock is one key of that one read), still once per page.
  - **Not covered:** a connection pooler, a real Octane worker, and consumer apps' own pages.

## v0.25.0

Features affected: none.

Features affected: core

A minor release: every action in an Alert is now a soft button tinted with the alert's tone, including the secondary ones that were tone links, so alerts with a second action change look (see Changed and Upgrading).

### Changed

- **Every action in an Alert is a soft button by default.** In 0.22 to 0.24 only an Alert's main action (a `primary`, `success` or `destructive` Button, or one with no variant) was a soft button; a `secondary`, `ghost` or `link` Button beside it (Review, Retry, Dismiss) was a normal-weight tone link. Now every kit Button in `#actions` is the same compact 32px button tinted with the tone (`bg-current/8`, 12% on hover), medium weight, whatever its variant: `secondary` and `ghost` included ([docs/alert-actions.md](docs/alert-actions.md)). An action is a link only when the caller asks: `variant="link"` on that Button keeps it a tone link in either style, and the alert's other actions stay soft. `actions-style="link"` on the alert still makes every action in it a link, as before (#1011): there a `primary`, `success` or `destructive` Button is medium weight and the rest normal weight. A plain `<a>` or `<button>` in `#actions` and a Button in the alert's body are unchanged. Colour, focus ring and every contrast ratio are unchanged: a secondary soft action paints exactly as the main one.
  Features affected: core
  - **Tests.** Browser (`?alert-actions`, light and dark): each alert now holds a primary, a `secondary` and a `variant="link"` Button. Every tone in both tiers: in a soft alert the primary and the secondary are both soft (tinted, 32px, medium weight, deeper on hover) and the `variant="link"` one is a normal-weight link with no background that underlines on hover; in a link alert all three are links. All three are the alert's tone and keep 4.5:1 at rest and on hover, and each shows the 2px focus outline in the tone. A `ghost` Button beside a Button with `href` is soft. The secondary and ghost checks fail on main (a link there). Screenshots in `docs/shots/alert-actions` regenerated. Floor unchanged at 376.
  - **Not covered:** a consumer app, a host theme with its own semantic tokens, and browsers other than Chromium.

### Upgrading

- Comes with `composer update tey/kit`: every Alert with a `secondary` or `ghost` Button in `#actions` changes look at once (a `variant="link"` Button stays a link). That action becomes a soft button like the alert's main one, where it was a tone link. To keep one action a link, mark that action as a link explicitly with `variant="link"`:

  ```vue
  <template #actions>
      <Button @click="retry">Retry sync</Button>
      <Button variant="link" href="/sync/errors">View errors</Button>
  </template>
  ```

  To make every action in an alert a link, keep or add `actions-style="link"` on the Alert.

## v0.24.0

Features affected: workspace-ui

Features affected: core, session-ui, workspace-ui

A minor release: a new infrastructure table, `signed_in_devices`, and new middleware in `web`. Run `php artisan migrate` (see Upgrading).

workspace-ui re-pinned: `sha256:df4bc2b0…3a26` → `sha256:25e62940…5b68` (the Security page signs out one device at a time, with the password and a confirm dialog; its copy no longer asks for `SESSION_DRIVER=database`). In `history.json` only the `current` block changed.

### Added

- **Signed-in devices on every session driver, and signing out one device (#1010).** `/me/security` listed devices and "Sign out other sessions" ended them only with `SESSION_DRIVER=database`. On Redis, Valkey, file or cookie sessions the page asked you to switch drivers, and other sessions stayed signed in until they expired. Now every driver but `array` lists them and ends them, and each device but this one has its own Sign out ([docs/signed-in-devices.md](docs/signed-in-devices.md)).
  Features affected: core, session-ui, workspace-ui
  - **The table.** `signed_in_devices` is infrastructure: the kit's own, loaded from the package, with no adopt step. It has one row per signed-in session: the person, the session id encrypted (`Crypt`) and its HMAC with the app key, the browser and platform (never the user agent), the IPv4 /24 or IPv6 /48 (never the full address), an optional country, whether it was remembered, the sign-in time and when it was last seen. It has no workspace column and is never shown in a workspace. Its user foreign key cascades. Its create migration refuses, naming the table, when an app already has a `signed_in_devices` table. `/up` lists it while session-ui is on. Account deletion fails closed without it (#967).
  - **The middleware.** `TrackSignedInDevice` joins `web` after the session. It writes the row once, at the end of the sign-in request, keyed by the session's final id (Fortify regenerates after `Login`).
    - Every signed-in request reads one revocation mark from the cache store, so a device signed out elsewhere is cut off on its next request. It runs no database query and never loads the user.
    - Every `kit.devices.touch_minutes` (5) one request updates `last_seen_at`, conditioned on the row's id, person and session hash. `last_seen_at` only moves forward.
    - A regenerate moves the row by compare-and-swap. In the same transaction the old id keeps a retired row (its HMAC alone), and it is marked revoked, so a request on the old id is signed out and never given a row again.
    - A sign-in over a signed-in session (an invitation, the demo sign-in) retires the session's old row in the transaction that writes the new one, and marks the old id revoked. A request in flight that writes the old id back is signed out, never carried on as the previous account.
    - After an `APP_KEY` rotation, a row's first request adopts it and each touch rewrites it with the current key: its HMAC and its encrypted session id. Once every live device has been touched, the previous key can be retired and a sign-out still destroys the session.
    - A session whose row is gone, or belongs to another account, is signed out (a login redirect, or a 401 for JSON). It is never given a new row.
    - Sign out on this device retires its row and marks the session revoked, so a request in flight that writes the session back is signed out too.
    - A session gets a row only while its person's user row exists, locked for the insert. A session left over from a deleted account is signed out on its next request, and given none.
    - A session from before 0.23 (or backfilled) gets its row on its next request, until every other session of the person is ended ("Sign out other sessions", a password change, an account deletion). That can't reach a session with no row yet, so from then on such a session keeps only a row that still holds it, and is otherwise signed out on its next request. The mark is kept in `user_state`, so a cache flush can't undo it.
    - If the cache store can't be read, the row in the database decides on that request. The failure is reported scrubbed.
  - **One device.** `DELETE /me/security/devices/{id}` (numeric, `throttle:10,1`) asks for the password. It retires the row first, marks the session revoked and destroys it through the configured handler (skipped for cookie sessions, which it can't reach). The page says "Signed out Safari on iOS.", or "That device will be signed out within 5 minutes." if neither the mark nor the handler reached the store.
    - A retired row keeps only the session's HMAC (no person, session id, device or network) until that session would have expired, and is pruned on the same rule. The unique HMAC refuses that session a new row, so a signed-out session from before 0.23, which carries no `kit.device`, can't be adopted again even with its mark gone.
    - Another person's device, a missing one and a non-numeric id are each a 404, and a device already signed out shows "That device was already signed out." on the reload. This device is a 422.
    - A remembered device cycles the remember-me token. Laravel keeps one per person, so the page and the dialog say the person's other devices will ask them to sign in again next time.
    - The security log records the new `device_signed_out` ("Signed out a device") with that device's browser, platform and network, and a SecurityNotice is mailed (`kit.security_mail`) that never names the device.
  - **Ending every other device.** "Sign out other sessions", a password change, account deletion (immediate and deferred) and `AnonymiseAccountRow` end every other device's session through the same path on any driver, retiring each row. On the database driver they also keep the `sessions` sweep, for sessions from before tracking.
    - **One transaction.** Each runs in one transaction with the new password, the cycled remember-me token or the deletion, and so does signing out one device. The sessions are marked revoked and destroyed only after the commit, and both steps are idempotent. With session-ui on, a missing `signed_in_devices` or `user_state` table throws and rolls the whole change back (#967).
    - **Races.** Giving a session a row (sign-in, a legacy session's first request, the backfill) and ending a person's sessions each lock the person's user row first, so they never interleave.
  - **The list.** `OtherSessions::list` reads the table on every driver: the 50 most recently seen within `session.lifetime` plus `touch_minutes`. `supported()` is false only for `array`. Each item keeps `agent`, `ip`, `last_active` and `current` (`ip` is now the prefix), so an app's 0.22 Security page renders unchanged. Each item adds `id`, `signed_in_at`, `country`, `remembered` and `url` (null for this device). `SecurityViewModel`'s `sessions` type and `kit.d.ts` say so.
  - **Pruning.** `SignedInDevice` is `Prunable` on the same rule. Schedule `model:prune --model=Tey\Kit\Features\SessionUi\Models\SignedInDevice` to keep the table short; the page is right without it.
  - **Backfill.** `php artisan kit:devices:backfill`, for the database driver: one row for each signed-in session in the `sessions` table, its agent parsed and its IP cut to a prefix. It skips expired sessions, guests and deleted accounts, and the sessions of a person whose other sessions were ended since the upgrade. It leaves the sessions table unchanged, and a second run adds nothing. On any other driver it refuses, nonzero.
  - **Config.** `kit.devices`: `touch_minutes` (5), `country_header` (null, or `CF-IPCountry` behind Cloudflare: only a two-letter code is kept, never `XX`) and `store` (the cache store for the revocation marks; null is the default store). Any other key or value stops the boot. A `store` that is empty or names no store in `cache.stores` stops the boot in `local` and `testing`; elsewhere it is reported and the default store holds the marks, never no check.
  - **Tests.** `composer test:signed-in-devices` (new; SQLite files, and PostgreSQL 17 in CI) runs a synthetic app through the router with real Fortify and Concierge, each request fresh in one process as a long-lived worker runs them:
    - **Sign-in:** one row for the final session id. The sign-in request runs one insert and one select on the table and no update (it fails with the row written in the `Login` listener). Chrome on macOS and Safari on iOS are parsed, and the /24 and /48 are right. No column holds the raw IP, user agent or session id. Only a valid country code is kept, and a bad `kit.devices` stops the boot.
    - **Zero queries:** 20 page loads run no query on the table. The page runs the same queries as with the middleware off (`DB::listen`). At 5 minutes less a second there is no update, and at 5 minutes exactly one, by time travel. A guest's page reads neither the table nor `users`. `last_seen_at` never moves back.
    - **Regenerate:** the row moves with no second row. The old id is signed out, also with the cache store down.
    - **Per driver:** on `database`, `file` and `memcached` over a file cache store (the `CacheBasedSessionHandler` Redis and Valkey use), B's session leaves the store and its row goes. B's next request is a guest's, and A stays signed in. On `cookie`, B is cut off on its next request. With the store down at the sign-out, B is still signed in before 5 minutes and out at the first touch after.
    - **Already gone:** B's session already gone from the store still signs out with nothing reported. A second try is a 404, then the notice.
    - **Ownership:** another person's id is a 404 with their row and session intact, and so are a missing and a non-numeric id. This device is a 422. A wrong or missing password is refused. A guest gets 401, and the eleventh try in a minute 429. A workspace owner lists only their own devices and gets a 404 for a member's. The only device route is the person's own. A session whose row belongs to another account signs out.
    - **Resurrection race:** a session written back after its destroy is signed out on its next request. With its mark flushed too, it is signed out at its touch. A backfilled session from before 0.23, signed out before its first request since, written back with its mark flushed, is signed out on its next request. None is given a new row, and the retired row keeps only the HMAC. The same holds after this device's own Sign out: written back, the session is signed out on its next request, at its touch with its mark gone, and at once with no `kit.device` either. And after a sign-in over a signed-in session: the old row is retired (not deleted) in the same transaction as the insert of the new one, and the old id, written back, is signed out on its next request, at its touch with its mark gone, and at once with no `kit.device` either. After a regenerate, the old id keeps a retired row, and written back with no `kit.device` and no mark it is signed out and given none. Each fails without its fix.
    - **Concurrency:** two first requests of one session make one row. On PostgreSQL, with the person's user row locked by another transaction, `track`, `adopt` and `endAll` each wait on that lock before they read or write anything, and write nothing.
    - **Ends everywhere:** Sign out retires the row. Sign out other sessions, a password change, immediate, deferred and anonymised deletion each destroy every other session on `file` and `memcached` and retire their rows. The foreign key cascades on a hard delete. `/up` names the table when it is missing.
    - **Remember-me:** the token is cycled, the page says so, and B's recaller cookie no longer signs in (it did before).
    - **Adoption:** a session from before 0.23 gets its row on its next request. The backfill and its second run are as above. A backfilled session signed out with the cache store down, then written back by a request in flight, is signed out on its next request and on the same cookie again, with no new row; the person's other backfilled session keeps its row. After "Sign out other sessions", a file session from before 0.23 with no row is signed out on its next request, and given none. A database session from before 0.23 that the sweep deleted, written back, isn't adopted by a later backfill and is signed out on its next request. Each fails without the fix.
    - **Deleted accounts:** after a hard deletion, and after a deletion whose app `DeletesAccountRow` keeps the row, a session left over with no `kit.device` is signed out on its next request (a 401, not a 500 on the foreign key), and given no row.
    - **Missing tables:** with `signed_in_devices` or `user_state` renamed away, "Sign out other sessions" and a password change each fail on that table. The password and the remember-me token are unchanged, and the other device keeps its row and its session. Each fails without the transaction.
    - **Config:** an empty or unknown `store` stops the boot in `local` and `testing`. In production it is reported, and a sign-out's mark then lands in the default store and signs the device out. Each fails without the fix.
    - **Store down:** the down store's factory is static and takes the app, and from the CLI it resolves to the down store, whose read is reported and left to the row. After the production fallback, a CLI read finds the mark in the default store. Each request with the store down (the regenerate, the cookie sign-out, the backfilled sign-out) must reach the down store and report its refusal. A factory that errors first (`$this` in a static closure) fails them, where the old checks passed because the error was caught as a store failure.
    - **Retention:** a row just past `session.lifetime` plus 5 minutes is hidden and pruned by `model:prune`, and one just inside is kept. Items keep their keys and never carry a session id or hash.
    - **Encryption:** after an `APP_PREVIOUS_KEYS` rotation, devices stay signed in and a sign-out still destroys. A device signed out before the rotation stays out before any touch (the revocation read covers the previous keys' markers in the same single read). A session backfilled under the previous key keeps its one row: its first request adopts it, rewritten with the current key (its HMAC and its encrypted id), and the backfill adds no second. A device's touch after the rotation re-encrypts its session id with the current key, and with the previous key then retired, signing it out destroys its session with nothing reported. Each fails without its fix. A row that won't decrypt is still retired and signed out, and reported without the id.
    - **Octane:** no static state, and two people's alternating requests keep their own `kit.device`.
    - Each of the sign-in, regenerate and touch checks fails with its fix undone.
  - **Other checks.** `test:migrations`: the pair runs fresh (columns, indexes, cascading key) and on an upgraded app, rolls back and runs again, and an app's own `signed_in_devices` table is refused, named and left as it was. `test:lifecycle-pages`: with session-ui on and the table missing, account deletion fails closed (SQLite and PostgreSQL). `test:security-mail`: `device_signed_out` is logged with the device's details and mailed without them. `test:account-form-payloads`: the page lists another device with the keys the 0.22 page reads, and the recorded payload signs it out on the real route. Browser (`forms.html?form=Security`, at 1280 and 390px): each other device has its own Sign out with the password and this device none. The confirm dialog names the device, and for a remembered one the sign-in-again copy. Signing out posts only the password to the device's url, the notice shows, the list keeps the rest after a reload, and a wrong password is refused on that device's field. axe passes with contrast on the rows and on the dialog. Floor 375 → 376.
  - **Not covered:** a real Redis, Valkey, Memcached or DynamoDB server (only the shared handler class is exercised), MySQL and SQL Server, file sessions on several servers, a consumer app, and browsers other than Chromium.

### Not in this release

- The security log still stores full IP addresses and raw user agents. Cutting them to the same prefix and parsed browser and platform comes in a later release.

### Upgrading

- Run `php artisan migrate`: it creates `signed_in_devices` and its user foreign key. If your app already has a table by that name, the migration refuses, naming it. Rename yours, then migrate again.
- On the database session driver, run `php artisan kit:devices:backfill` once, so the devices signed in before the upgrade are listed. Other drivers need nothing: each device gets its row on its next request.
- Each signed-in request now reads one key from the cache store. If your default cache store is `database`, or isn't shared across your servers, set `kit.devices.store` to one that is (Redis, say).
- Optionally, schedule `model:prune` for `Tey\Kit\Features\SessionUi\Models\SignedInDevice` to keep the table short.
- Since 0.18 an app owns its Security page, so the per-device Sign out comes only with the new one. Run `php artisan kit:scaffold workspace-ui --diff --only=resources/js/pages/Workspace/Account/Security` (or `--force` that file if you never edited it). Until then the old page lists every device on every driver, and its "Sign out other sessions" works everywhere.

## v0.23.0

Features affected: shell, workspace-ui

A minor release: the workspace switcher loads the page each workspace opens on when it is opened, so a page costs the same queries with one workspace or many. The shell's `switcher.choices` no longer carry a `url` (see Changed and Upgrading).

shell re-pinned: `sha256:c0588ed4…55a2` → `sha256:865203d0…3823` (the switcher and the drawer load each workspace's page from `switcher.landings` through the new `workspaceLandings.ts`, which `index.ts` exports). workspace-ui re-pinned: `sha256:f372bde6…a03b` → `sha256:df4bc2b0…3a26` (the workspace list loads its links the same way). In `history.json` only the `current` block changed.

### Added

- **`UserState::many($userId, $keys, $workspaceId = 0)` reads several keys in one query (#1009).** It returns key => value for each key the person set in that workspace (a value set to null stays null), in the order asked; a key not set is left out, so `array_key_exists()` answers `has()` and `?? null` answers `get()`. An app no longer reads `user_state` directly to fetch several keys at once.
  Features affected: session-ui
  - **Tests.** `test:dashboard`: three keys asked, one of them only another person's, come back as the two set (one null), in the order asked, in one query; another workspace's value is that workspace's alone, and no keys read nothing.

### Changed

- **The workspace switcher loads each workspace's page when it opens (#1009).** The shell found the page each switcher entry opens on by entering every one of the viewer's workspaces and checking each navigation link's ability there, on every page: about six queries for each extra workspace (its row, the membership, the capability overrides, the plan rows and the permission set). The shell now sends only the list (`switcher.choices`: id, name, slug and whether it is current, what the viewer already sees) and decides the pages of the one workspace the bar names (the current one, else the last used or the only one), as before. The others come from `GET /me/switcher` (`switcher.landings`, JSON; the session's auth and `concierge.active`, throttled), which the switcher asks when it opens or its caret is hovered or focused, the drawer when it opens, and the workspace list as it opens: once per page, and again on the next visit. It answers each of the person's active memberships through the same per-workspace path as before, unchanged: `Workspaces::run()` into that workspace, then `Access::authorize()` for each link (`PageShell::landings()`). Nothing is read across workspaces in one batch. Until the answer a workspace is its name alone (busy); a workspace with nothing to open, or a failed load, is unavailable, never a guessed link. The workspace list's redirect to a person's one reachable workspace asks `PageShell::landings()` too.
  Features affected: shell, session-ui, workspace-ui
  - **Tests.** `test:workspace-chooser`: a person with one workspace, then five (a member with a direct members.manage grant, an admin, a member, a member off the plan, and an admin with the workspace's settings capability off and the dashboard off for her alone), opens the same workspace page. The shell lists each by id, name and slug only, the page's navigation is unchanged, and the page costs the same queries both times (28 and 28; on the old code 30 and 57, so it fails). The switcher's links land each on the first page she may open there (People, People, Dashboard, Settings, none: unavailable); a guest gets 401. One person holding, across five workspaces, a global role, a direct permission, one workspace's own role and a role's granted permission, plus a pivot row naming another workspace's role: each workspace opens the page its kind allows, the other workspace's role grants nothing, and the links equal the shell read without the request memo (spatie's own check in each workspace).
  - **Tests.** `test:switcher-rls` (PostgreSQL, CI's PostgreSQL job): the same five workspaces with RLS on, as a NOBYPASSRLS runtime role, the overrides and plan rows protected, through the router. The page lists the five with no link, reads protected rows only in the workspace it shows, and costs the same queries with one workspace and five (31 and 31). The links decide each workspace as above; every read of a protected table names the workspace the transaction carries, in each of her five and never one she is not in, and nothing of that workspace reaches the page or the links; with the protected tables also listed in `except`, or a permission pivot protected, they decide the same and Switch Off's own gate still refuses its settings. Built inside a page, the shell and the links leave the tenant, Concierge context, permission team, RLS setting, transaction depth and memo as they were, also when a check throws inside another workspace; the links' own request, throwing inside a workspace, fails and leaves none of them set.
  - **Tests.** Browser (`workspaces.html`, `shell.html?switch`): the page asks nothing until the switcher's caret is hovered (not the workspace's name) or focused, then once; opened before the answer, the bar's workspace links from the shell and the others are their names, busy; then each links its page and one with none is unavailable; reopening asks nothing more. A failed load shows the others unavailable and the next open asks again. The drawer asks as it opens. The workspace list shows names alone while it loads, then the links, and every workspace unavailable when the load fails. Floor 372 → 375.
  - **Not covered:** With RLS on, opening the switcher still sets each workspace's id (`Rls::within`) and reads its protected rows. A host on Pennant's database store reads its flags per workspace when the switcher opens. The browser checks answer `/me/switcher` themselves; the endpoint is covered by the PHP checks. No pooler, Octane or consumer app.

### Fixed

- **`Workspaces::run()` is passed the workspace a caller already holds.** It takes a model or an id; the shell's switcher and module tabs, the settings sidebar and `ManageCapabilities` passed the id of a model they held, so the row was read again for each call. They pass the model now.
  Features affected: access, session-ui
- **The workspace column checks expire after a day, a missing column is cached too, and each request keeps its own answers (#1009).** `IsKitWorkspace` cached the columns it found with no TTL (`Cache::forever`), so a cache under a `volatile-*` eviction policy never evicted the key, and it asked the database again on every request (and every model) about a column the table lacks: a schema query on every page of a host whose table predates `admitted` or `deleting_at`. The checks now live in `WorkspaceColumns`, in two layers. The request's answers are kept in a scoped instance (a new request, an Octane request or a queue worker's next job starts empty), so a request reads the cache once per column. The shared cache holds only the schema fact: one key per column, true or false, for a day (`WorkspaceColumns::TTL`), so concurrent requests that learn different columns never overwrite each other's (the single shared array before lost entries, last writer wins). The keys carry a generation that `migrate` forgets (`WorkspaceColumns::KEY`, also `IsKitWorkspace::KIT_COLUMNS_KEY`), together with the request's answers, so a column a migration adds is seen at once; one added any other way is seen within the day. A table that does not exist yet caches nothing, so its columns are seen as soon as it is created.
  Features affected: workspaces
  - **Tests.** `test:workspace-models`: on a stand-in workspace table without `admitted` and `deleting_at`, both are cached as absent; the next request (scoped instances forgotten) asks the database nothing about either and reads the cache once per column and once for the generation, then answers from memory (3 cache reads, then none); two requests learning different columns of one table both keep their answer, so a third asks nothing; a table not there yet caches nothing and its column is seen once created; the answers are gone a day later and asked again; a migration forgets them and the same request asks again. On the old code the absent columns are never cached, so it fails.
- **A role or grant written mid-request is answered afresh.** The request's permission memo kept a workspace's permission set once read, so a role removed or a grant given later in the same request (by spatie, Concierge, the kit or a raw query) was answered from the old set. Any write to spatie's role and permission tables now empties the request's sets: insert (also `insert or ignore`, an upsert), replace, update, delete (also with a join or an alias), truncate and merge, also behind a CTE, under the names the grammar writes (the configured name with the connection's table prefix, quoted or not, schema-qualified or not). `Permissions::writes($sql, $prefix)` decides it. It only ever makes the next check read again; it never grants.
  Features affected: access
  - **Tests.** `test:workspace-chooser`: every write form each grammar compiles for each of spatie's five tables, on the SQLite, MySQL, PostgreSQL and SQL Server grammars, with and without a `kit_` connection prefix, unqualified and schema-qualified (620 statements), is matched as a write; a read (also `for update`), a write of another table, or of `roles_archive` or `permissions_log`, is not. On a real SQLite connection prefixed `kit_`, a write to `kit_model_has_roles` makes the next check read afresh and a read of it does not. `test:switcher-rls`: switching workspace mid-request answers from each workspace's own roles, also after a role is removed in one not asked yet and a grant is given in one already asked, also with spatie's tables configured schema-qualified.

### Upgrading

- Since 0.18 an app owns its scaffolded pages, and the shell no longer sends `choice.url`: until the app takes the new files, its switcher, drawer and workspace list show every workspace but the bar's as unavailable (no wrong link, but no way to switch there). Run `php artisan kit:scaffold shell --diff --only=resources/js/pages/Workspace/Partials` and `php artisan kit:scaffold workspace-ui --diff --only=resources/js/pages/Workspace/Index`, then take `workspaceLandings.ts` (new), `index.ts`, `WorkspaceSwitcher.vue`, `ShellDrawer.vue` and the list's `Page.vue` (or `--force` them if they are unchanged).
- A switcher of your own (the Layout's `workspace-switcher` slot, or `WorkspaceSwitcher` through `@kit/shell`) that read `choice.url`: call `loadWorkspaceLandings(switcher.landings)` when it opens and read `workspaceLanding(choice.id)` (both exported from the Partials' `index.ts`), or fetch `switcher.landings` yourself. PHP that read `url` from `PageShell::choices()` reads `PageShell::landings($request)` (id => URL, null for unavailable) instead.
- A host that regenerates its TypeScript from the kit's classes gets `ShellData`'s new `switcher` shape (`slug` and `landings` in, `url` out); `types/kit.d.ts` has it.

## v0.22.1

Features affected: session-ui, workspace-ui

Features affected: session-ui, workspace-ui

session-ui re-pinned: `sha256:dda4c842…744b` → `sha256:f9aafc30…4a8d` (ConfirmPassword, ForgotPassword, ResetPassword, TwoFactor and VerifyEmail put their heading in a `<Stack class="gap-2">`). workspace-ui re-pinned: `sha256:7d96253d…0ca4` → `sha256:f372bde6…a03b` (the invitation page's heading is a `<Stack class="gap-2">`). In `history.json` only the `current` block changed.

### Fixed

- **The kit's auth pages pass tey/standards' `ui.no-outer-margins` (#1015).** ConfirmPassword, ForgotPassword, ResetPassword, TwoFactor, VerifyEmail and the invitation page each put a `<div class="space-y-2">` heading block directly in `<Page>`, which the rule flags, so an app running standards over its scaffolded pages had to allowlist the kit's own. The heading block is a `<Stack class="gap-2">` now: the same 8px between the heading and its lines, the page's 24px under it. The invitation's note from the inviter is `my-1` where it was `my-3`, so it keeps its 12px above and below (a flex gap adds to a margin where a block's margins collapsed). Nothing looks different. Login and Register already held the heading in a Stack and are unchanged. Run over all 59 `.vue` files the kit's features ship, tey/standards 0.11.101's `ui.no-outer-margins` finds nothing (6 findings before). docs/page-rhythm.md lists the heading block with the compact cards' tighter groups.
  Features affected: session-ui, workspace-ui
  - **Tests.** Browser (`auth.html`, at 1280 and 390px, which now gives the invitation a note from the inviter with `&note`): on ConfirmPassword, ForgotPassword, ResetPassword, TwoFactor, VerifyEmail, the invitation and the invitation with a note, the heading block is a Stack directly in `<Page>` with no `space-y-*`; its lines are 8px apart (12px around the note) and the page gap is 24px under it; with the block put back to the 0.22 markup in the same tab, every element's box in the card is where it was, and the card's screenshot is the same but for antialiasing. It fails on the old pages (the block is not a Stack), and with the note left at `my-3` (20px around it). Floor 371 → 372.
  - **Not covered:** a consumer app, the dark scheme (only spacing changed), and browsers other than Chromium.

### Upgrading

- Since 0.18 an app owns its scaffolded pages, so this reaches them only with the new pages, and nothing changes until then. An app that allowlists the kit's auth pages for `ui.no-outer-margins` can run `php artisan kit:scaffold session-ui --diff --only=resources/js/pages/Auth` and `php artisan kit:scaffold workspace-ui --diff --only=resources/js/pages/Auth/Invitation`, then swap each heading's `<div class="space-y-2">` for `<Stack class="gap-2">` (importing `Stack` from `@kit/ui`) and the invitation note's `my-3` for `my-1` (or `--force` those pages if it never edited them), and drop the allowlist entries.

## v0.22.0

Features affected: none.

Features affected: core

A minor release: a kit Button in an Alert's `#actions` is now a soft button tinted with the alert's tone instead of the host's grey secondary, so alerts with actions change look (see Changed and Upgrading).

### Changed

- **An Alert's actions take its tone.** A kit `Button` in `#actions` is drawn in the alert's colour, never the host's grey, with no class from the caller: `Alert` gives its actions row the alert's tone and style as a surface (as `Surface` and `SurfaceReset` do), and `Button` reads it. `actionsStyle` (new) is `soft`, the default (a compact 32px button tinted with the tone, `bg-current/8`, 12% on hover), or `link`, chosen per alert (tone text, medium weight, underlined on hover, no background). The Button's variant now says how loud the action is: `primary`, `success` or `destructive` is the main action in the chosen style; `secondary`, `ghost` or `link` a quiet, normal-weight tone link (Dismiss, Learn more). A plain link or button in `#actions` takes the tone's colour too, and the focus ring is a 2px outline in the tone. The tone is the pale tier's semantic text token (the icon's; the alert's foreground for `muted`, `primary` and `brand`) and the solid tier's white. Every tone and tier keeps 4.5:1 in light and dark, at rest and on hover ([docs/alert-actions.md](docs/alert-actions.md)). A Button in the alert's body is unchanged. `contract.ts`'s `AlertProps` gains `actionsStyle`; `SurfaceContext` gains an optional `alert`.
  Features affected: core
  - ScrollList's error alert: Retry is the alert's main action (a `primary` Button, so a soft warning-tinted button) where it was a grey secondary button.
  - **Tests.** Browser (`?alert-actions`, light and dark): every tone (info, success, warning, danger, muted, primary, brand) in both tiers and both styles (soft by leaving `actionsStyle` out), read as painted with translucent backgrounds composited: both actions are the alert's tone; a link has no background, is not underlined at rest, underlines on hover and is at least 24px tall; a soft action is tinted, 32px tall and deepens on hover; the quiet action is a normal-weight link; every ratio is at least 4.5:1 at rest and on hover; the keyboard focus is a 2px outline in the tone, 2px out, with no host ring; a plain link and a Button with `href` take the tone, the Button soft by default and the plain link still a link; a Button in the body keeps `bg-secondary`; nothing overflows at 390 or 1280px; axe with contrast passes. They fail on main (the grey secondary). Floor 367 → 371.
  - **Not covered:** a consumer app, a host theme with its own semantic tokens (only the kit's defaults are measured), and browsers other than Chromium.

### Upgrading

- Comes with `composer update tey/kit`: the components load from the package, so every Alert with a kit Button in `#actions` changes look at once. Its main action (`primary`, `success`, `destructive`, or no variant) becomes a soft 32px button tinted with the alert's tone where it was the host's filled button, and a `secondary`, `ghost` or `link` Button a normal-weight tone link where it was a grey secondary button. An alert whose action should blend into the message instead takes `actions-style="link"`. An app that wants the old grey button moves it into the alert's body. A plain link or button in `#actions` keeps its shape and takes the tone's colour.
- A host that points `@kit/ui` at its own `Alert` keeps its own look until it adds `actionsStyle`.

## v0.21.0

Features affected: session-ui, workspace-ui

Features affected: core, session-ui, workspace-ui

A minor release: the kit's own Login (with a passkey), TwoFactor and invitation pages now put 12px between their stacked actions where they had 16px (see Changed and Upgrading).

session-ui re-pinned: `sha256:0a7ba812…9e87` → `sha256:dda4c842…744b` (Login, TwoFactor and VerifyEmail stack their actions in an `ActionGroup` column). workspace-ui re-pinned: `sha256:0e0eef83…ea80` → `sha256:7d96253d…0ca4` (the invitation page's join and wrong-account actions are an `ActionGroup` column). In `history.json` only the `current` block changed.

### Added

- **ActionGroup: a form's own actions in a row, or stacked full-width for an auth-style card (#1005).** `<ActionGroup>` (new in `@kit/ui`, and in the README's list of names a replacement module exports) holds Buttons and links styled as buttons with one gap, 12px. `direction` is `row`, the default (one row that wraps, in the order written), or `column`: stacked, every action the group's full width, in the order written so the primary goes first, and the same at every breakpoint (no `sm:` switch back to a row). It is layout only: no role, no restyling of its children, nothing run. `contract.ts` gains `ActionGroupProps`; the adoption inventory lists it with the layout blocks ([docs/action-group.md](docs/action-group.md)).
  Features affected: core
  - **Tests.** `test:js` (`tests/js/action-group.test.mjs`): `direction` is `row` or `column`, `row` by default, in the component and the contract; both directions share `gap-3`, a column stretches each child to its width, and no class changes at a breakpoint; the barrel exports it. Browser (`?action-group`, at 1280 and 390px): a column's three actions (a primary Button, a secondary one and a quiet link with its own `w-auto self-start`) are in the order written, only the first filled with the primary, each the group's full width from its left edge, 12px apart, the group the card's width (384px, or the phone less the page's padding); the default row keeps three short Buttons on one line from its left edge, each its own width, 12px apart; axe with contrast. It fails without the column's `*:w-full` (the link keeps its own width). Floor 363 → 367 (with the pages below).
  - **Not covered:** a consumer app, and browsers other than Chromium.

### Changed

- **Login, TwoFactor, VerifyEmail and the invitation page stack their actions in `<ActionGroup direction="column">`.** The primary action is first and every action is the card's full width, 12px apart, at every width: Login's Sign in, then Sign in with a passkey (where the browser can; its failure alert now sits under the group); TwoFactor's Verify, then the code toggle; VerifyEmail's Send the link again, then Sign out; the invitation's Accept (or Join as), then Switch account and Cancel, and for the wrong account Switch account, then Cancel. Login with a passkey, TwoFactor and the invitation's join actions were 16px apart (the form's gap) and are 12px now, the gap of the consent page's Approve and Deny; VerifyEmail and the wrong-account actions look as before. The buttons drop their own `w-full`: the group owns the width. The invitation page's single "… →" next-step links are one action each and stay as they were. No field, route or payload changes.
  Features affected: session-ui, workspace-ui
  - **Tests.** `test:js`: each of the four pages imports `ActionGroup` from `@kit/ui` and stacks its actions in a column whose first control is the primary (the form's submit, or the wrong account's filled Switch account), with no `w-full` of their own. Browser (`auth.html`, at 1280 and 390px, which now also builds workspace-ui's invitation page as `?auth=Auth/Invitation/Show` with `&other` or `&state=wrong_account`, and gives Login a passkey with `&passkey`): on Login with a passkey, TwoFactor, VerifyEmail, the invitation joined as another account and the wrong account, one group, its actions in order with only the first the primary, each as wide as the card's heading, from its left edge, 12px apart. It fails on the old pages.
  - **Not covered:** a consumer app, a real passkey (only the button's place is read), and browsers other than Chromium.

### Upgrading

- Since 0.18 an app owns its scaffolded pages, so the stacked actions reach them only with the new pages. Until then nothing changes. Run `php artisan kit:scaffold session-ui --diff --only=resources/js/pages/Auth` and `php artisan kit:scaffold workspace-ui --diff --only=resources/js/pages/Auth/Invitation`, then wrap each page's stacked actions in `<ActionGroup direction="column">`, primary first, and drop their `w-full` (or `--force` the Login, TwoFactor, VerifyEmail and invitation pages if you never edited them).
- A host that points `@kit/ui` at its own module exports `ActionGroup` (`export * from '@/components/Kit'` does) before it takes the new pages.

## v0.20.1

Features affected: workspace-ui

Released notes corrected: v0.20.0

Features affected: core, workspace-ui

workspace-ui re-pinned: `sha256:1f468f64…4561` → `sha256:0e0eef83…ea80` (the Security page's log is a `size="section"` CollectionCard). In `history.json` only the `current` block changed.

### Fixed

- **The Security log looks as it did in 0.19 again (#1001).** 0.20 moved it onto a CollectionCard, which drew a dashboard widget's card: a smaller title and description, and 16px of padding where the cards above it have 24px, so its edges no longer lined up with theirs, and on a phone each event's date sat beside it instead of wrapping below it. CollectionCard gains `size`: `compact`, the default and a dashboard widget's card, unchanged, or `section`, the padding (24px, the header 16px by 24px) and title and description sizes of a form `Section` and a `FormCard`. The Security page uses `section`. No other card changes: every dashboard widget keeps `compact`. `contract.ts`'s `CollectionCardProps` gains `size`.
  Features affected: core, workspace-ui
  - **Tests.** Browser (`forms.html?form=Security&shell`, the Account page in the app's layouts, with three events, at 1280 and 390px): the log card is as wide as the Signed-in devices Section above it; its header and body padding, title and description are that Section's (and the title the two-factor FormCard's); the title, the description and the first event start on the Section's and the FormCard's left edge; each event row is as wide as the Section's content; at 390px each date sits under its event, at its left edge. It fails without `size="section"`.
- **A CollectionSection's header actions shrink on a narrow card.** The header's right side (Sort by, the `#actions` slot, the descriptor's actions and a header see-all) no longer refuses to shrink, so a long item in `#actions` wraps, or truncates with its own `truncate`, inside the header instead of overflowing the card on a phone.
  Features affected: core
  - **Tests.** Browser (`?collection-section&long`, 390px): a long link label in `#actions` wraps onto more lines and a long file name with `truncate` stays on one line, cut; both end inside the header's padding, the header does not overflow and the page does not scroll sideways. It fails with the old `shrink-0`. Floor 360 → 362.
- **docs/upgrading-0.5-to-0.7.md names `kit:scaffold --force`, not `kit:update`,** which 0.18 removed: the procedure takes each feature's pages with `kit:scaffold <feature> --diff`, then `--force=<path>` for the files the app never edited, as the 0.20 Upgrading notes do.
- **The v0.20.0 notes had two "Features affected" lines.** The shorter one is gone; the fuller `core, session-ui, workspace-ui, notes` stays. The changelog guard (`bin/changelog-check.php`) lets a released section change only when `## Unreleased` names it on a `Released notes corrected:` line, as above; any other change to released notes still fails.
  - **Tests.** `test:changelog-guard`: a released section named on the line may change; one it does not name, the same change without the line, and the line spliced into the released section it names all fail.

### Upgrading

- Since 0.18 an app owns its Security page, so the log's 0.19 look comes back only with the new one: run `php artisan kit:scaffold workspace-ui --diff --only=resources/js/pages/Workspace/Account/Security`, then add `size="section"` to the log's `<CollectionCard>` (or `--force` that file if you never edited it). An app's own CollectionCard keeps the widget look unless it passes `size="section"`.
- The header actions fix comes with `composer update tey/kit`: the components load from the package.

## v0.20.0

Features affected: core, session-ui, workspace-ui, notes

A minor release: the kit's own dashboard widgets and the Security page's log now render through the new CollectionCard, so they look a little different (see Changed and Upgrading).

workspace-ui re-pinned: `sha256:b66e1af6…9388` → `sha256:1f468f64…4561` (WidgetCard is a CollectionCard over the widget's frame, which gains `seeAll` and a `sortBy.token`; the Security page's log is a CollectionCard, and its passkey reload asks for `log`). notes re-pinned: `sha256:44c7588a…31bd` → `sha256:6905800e…f7ef` (the notes widget's comment names its see-all). In `history.json` only the `current` block changed.

### Added

- **One "see all" link for list sections and widgets, decided on the server.** A view model or widget returns a `SeeAll` descriptor (`SeeAll::to('All cases', route('cases.index'))`) and the kit draws every one the same way, the noun and an arrow: "All cases →", or "All cases (42) →" with a count. An app never writes the link ([docs/see-all.md](docs/see-all.md)).
  Features affected: core, session-ui, workspace-ui
  - **The descriptor.** `Tey\Kit\Features\Core\Data\SeeAll` (`#[TypeScript]`): `label`, `url`, an optional `count` and `placement`, `footer` (the default) or `header`. `withCount()` and `inHeader()` return a new one. A blank label or URL, a negative count or another placement throws `see_all_invalid`. On the client it is the `SeeAll` type from `@kit/ui`.
  - **Placement.** Lists put it in a card footer at the bottom right, after the list's end and outside its scroll, so it stays in view while the list scrolls. A summary, stat or chart puts it last in its header with `->inHeader()`, with the same label and arrow. The count is always in brackets after the label, never a badge. The arrow is hidden from assistive tech, so the accessible name is "All cases" or "All cases (42)".
  - **Dashboard widgets.** `Widget::seeAll(): ?SeeAll`, sent in the frame as `seeAll` (null by default). `WidgetCard` draws a footer one under the body and a header one after the header's actions, and none on an error card.
  - **Components.** `SeeAllLink` and `seeAllPlacement()` (new in `@kit/ui`, and in the README's list of names a replacement module exports), drawn by CollectionSection and CollectionCard (below) and SearchBox. `contract.ts` gains `SeeAllLinkProps`.
  - **The title links there too.** With a see-all, the section's title (CollectionSection and CollectionCard, and so every dashboard widget) links to the same URL: `SeeAllLink variant="title"` inside the heading, in the heading's own colour (never a body link's), underlined on hover, with an inset focus ring. `->withoutTitleLink()` (sent as `linkTitle: false`) keeps it plain text. The docs say the URL lands on the index filtered to match the card: an "Ongoing cases" card links to the cases index filtered to ongoing, not the whole list.
  - **The deprecated way still works.** A widget with no `seeAll()` whose header actions include a plain link labelled "All …", "View all …", "See all …" or "Show all …" (a GET, enabled, unconfirmed, not destructive, not in a menu, with no intent and not opening a new tab) gets the first as its `seeAll`, as "All <noun>" in the footer. A bare "View all" names no noun and stays an action. The other way round, a widget's `seeAll()` is also sent as a GET header action (key `see-all`) unless one of its GET actions already has that URL, so a `WidgetCard` copied into an app before this release still draws it, in its header. The current `WidgetCard` leaves out the GET action with the see-all's URL, so the link is drawn once.
  - **Tests.** `test:dashboard`: `SeeAll::to()` serializes to `label`, `url`, a null `count` and `footer` (array and JSON); `withCount(42)->inHeader()` gives the count and `header` and leaves the original as it was, and a count of zero is kept; the four refusals; the alias maps "View all cases", "See all results", "Show all open cases" and "All notes" onto "All <noun>" in the footer, and leaves "Manage people", "Allocate cases", a bare "View all", a POST and a disabled, confirmed or menu action alone; in the frame, a widget with none sends a null `seeAll` and no extra action, a list widget's is in the footer and also a `see-all` action, a stat widget's is in the header with its count after its own action, and a widget on the alias keeps its action with no second one. `test:notes`: the notes widget's `seeAll` and its action twin. Browser (`dashboard.html?see-all`, a 30-row list card and a stat card): one link named "All cases" in the list card (none in its header), in the footer, the card's last part, at its bottom right after the list's end and outside its scroll, its arrow `aria-hidden`, no "View all" or "See all" link on the page, axe in light and dark; the link in the same place, on top and in view after the list scrolls part way and to its end, with the page not scrolling; the stat card's "All cases (42)" in its header at the right on the title's row, with no footer; the keyboard order: the list is the first Tab stop, its see-all the next, the last in its card, with a focus ring, the stat card's header link after the aside's cards before it, and Shift+Tab from the link back to its list. Browser (`?collection-section`): CollectionSection's footer and header placements, at the right and after the content, axe in light and dark; SearchBox's "All results" (below). The title: `test:dashboard` checks `withoutTitleLink()` serializes `linkTitle` false and survives `withCount()` and `inHeader()`; in the browser, the title is a link inside the heading with the see-all's href on the dashboard and on CollectionSection, and plain text with `linkTitle: false`; the focus order is the title, the list and its 30 rows, then the see-all, and Shift+Tab from the see-all reaches the last row; with a host rule colouring every `a` and `--primary` set apart, the title link's computed colour is the heading's, not the host's link colour or `text-primary`'s, at rest and focused, underlined only on hover, with a focus ring that stays inside the heading, light and dark (it fails without `text-inherit`, and with a ring that overhangs the heading).
  - **Not covered:** a consumer app, and browsers other than Chromium.

- **CollectionSection and CollectionCard: the section a collection of items sits in, bare or on a card, driven by one descriptor** ([docs/collection-section.md](docs/collection-section.md)). A list, grid, feed or table rows go in the default slot; the server's `CollectionSectionData` decides everything around them. CollectionSection is the real component and draws no card, for a bare grid or list (a grid of note cards). CollectionCard renders the same CollectionSection inside a kit `Card`, for a collection inside a card (a list of ongoing items), and adds only the card: its surface, its padding, rules under the header and over the footer, and a body that fills it. Both take the same descriptor, props and slots, so switching is only the name. They are the dashboard's `WidgetCard` made general, not a parallel component: `WidgetCard` is now a thin adapter over CollectionCard.
  Features affected: core, session-ui, workspace-ui
  - **The descriptor.** `Tey\Kit\Features\Core\Data\CollectionSectionData` (`#[TypeScript]`): `title`, `description`, `state` (`ready`, `empty`, `error`), `empty` (`ListEmptyData`), `error` (`ListErrorData`), header `actions`, `segments` (`CollectionSegment`: `key`, `label`, `url`, `current`, `count`), `sortBy` (`CollectionSortData`, the shape of a widget's `sortBy`), `seeAll` and `maxHeight`. A blank title, an unknown state, more than one current segment, or a `maxHeight` that is not a plain `px`, `rem` or `em` length throws `collection_section_invalid`. On the client: `CollectionSection`, `CollectionCard` and the `CollectionSectionData`, `CollectionSegment`, `CollectionSort` and `CollectionAction` types from `@kit/ui` (and in the README's list of names a replacement module exports); `contract.ts` gains `CollectionSectionProps` and `CollectionCardProps` (the same).
  - **Its parts.** The title at `level`, linked to the see-all's URL (as above), with `description` under it; on the header's right the Sort by menu, the `#actions` slot and the descriptor's actions (plain GET navigation as a compact link; every other action, confirmed, disabled, with a `dialog`, `panel` or `document` intent, new-tab or non-GET, in one `ActionBar` that keeps its meaning, or emitted as `action` when the host listens); below it the segment tabs (a navigation named "<title> views", the current one `aria-current`, a count in the name: "New (4)") and the `#filters` slot; the items, or the empty state (the descriptor's, its action kept like a header action, or the `#empty` slot; an empty section never shows its items) or the error with Retry (with no see-all, no header actions, tabs or `#filters`, whether the descriptor's or the slots', and a plain title); with `maxHeight`, the items scroll inside the section in a focusable region named "<title> items"; and the footer, with `#footer` and the see-all at the bottom right, outside the scroll. `headless` drops the title bar and `minHeight` holds the body's height while it loads.
  - **Kit's own adopt it.** Every dashboard widget renders through CollectionCard (`WidgetCard`), and so does the Security page's log, from `SecurityViewModel::log()`.
  - **Tests.** `test:dashboard`: the descriptor serializes its title, state, segments (one current, counts kept or null), sort menu (a GET by default), see-all and max height, and its five refusals. `test:passkeys`: the Security page's `log` (title, state by its events, empty state). `test:js`: `CollectionSection` and `CollectionCard` have surfaces entries, and the section binds only custom properties inline. Browser (`?collection-section`, light and dark), on CollectionCards: the segment tabs as a named navigation with one link each to the filtered index, only the current one `aria-current`, named with their counts, between the header and the items; Sort by by keyboard makes one visit with the chosen order; the descriptor's empty state and the `#empty` slot in place of the items, with the see-all still in the footer; with `maxHeight` 12rem, the items scroll in a named, focusable region and the footer's see-all stays in view, on top and in place part way and at the end, with the page not scrolling; the see-all in the footer for a list, in the header with its count for a stat card; the title link, its plain opt-out and its colour; axe in light and dark. A bare CollectionSection (light and dark): no border, fill or shadow and no rules, a grid of six project cards three to a row, the title linked and the header action above it, one link named "All active projects" under the grid, after it, outside every card and flush with its right edge, the keyboard order title, header action, each card, then the see-all, and axe; an empty one shows its empty state in place of the grid with its see-all under it. One descriptor in both (`&twin=section` and `&twin=card`, light and dark): inside the card the section has the same elements, attributes, roles, names, links and text, and the same accessibility tree, as the bare one; the card holds the section and nothing else, with a border, fill and rounded corners; the bare section has no border, fill, padding or rules, and on the card its header, body and footer take 16px of padding with rules under the header and over the footer; both pass axe. It fails when CollectionCard changes the section's heading level. On `&edge`: a confirmed POST header action opens its Dialog and sends nothing until confirmed, then one POST; a plain GET header action is a link named by its `ariaLabel`; a disabled one is `aria-disabled` with its reason and sends nothing; a new-tab action to the see-all's URL is kept, not folded into the see-all; an empty state's POST action is a button that makes its POST; an error card's title is plain text with no see-all, and what its `#actions` and `#filters` slots hold is hidden; an empty card with no copy or slot shows none of its items. Each fails with its fix undone. Floor 341 → 356.
  - **Not covered:** a consumer app, and browsers other than Chromium.

### Changed

- **Dashboard widgets and the Security log render through CollectionCard.** A widget's card is the same parts as before (title, header actions, Sort by, body, empty state, error with Retry, see-all footer), but it is now the kit's `Card`, with its lighter shadow (`shadow-xs`, was `shadow-sm`) and its content clipped to the rounded corners, and its header wraps on a narrow card instead of squeezing the title. Two fixes come with it: a header or empty-state action with a confirmation, `disabled`, an intent, a new tab or another method used to be drawn as a plain link that navigated at once; it now asks first, shows its reason, opens its dialog or new tab, or sends its method. And a widget whose state is `empty` with no `empty()` copy used to show its body; it now shows none. The Security page's log moves from a form `Section` card to a CollectionCard, so it matches the dashboard's cards: a compact header (a smaller title, the description under it) and tighter padding, and its empty state is "Nothing yet" with a line under it instead of one muted line. The card reads its empty or ready state from the page's `log` (SecurityViewModel::log()), so the page's reload after a passkey is added asks for `log` along with `passkeys` and `events`; otherwise the card would keep showing "Nothing yet" over the new "Passkey added" event.
  Features affected: session-ui, workspace-ui
  - **Tests.** Browser (`auth.html?auth=Workspace/Account/Security`, whose mock now answers a partial reload with only the props it names, as Inertia's server does): on a page with no events, the log shows its empty state; adding a passkey reloads `passkeys`, `events` and `log`, and the card then shows the "Passkey added" event with no empty state. With the old reload (`passkeys`, `events`) the event never shows. Floor 359 → 360.
- **The notes widget's "All notes" moved from its header to its footer.** It is the widget's see-all now (`NotesWidget::seeAll()`), drawn at the card's bottom right after the last note. Its header action, which the server still sends for an older `WidgetCard`, has the key `see-all` instead of `notes`.
  Features affected: workspace-ui, notes
- **SearchBox's "See all results" is now "All results →".** The same link to the full results page, drawn as the kit's see-all at the right under the results, and kept in view at the bottom while they scroll. It now sits outside the results' listbox (which owns only the result options), where the old link sat inside it. Enter with no result chosen still goes there.
  Features affected: core
  - **Tests.** Browser (`?collection-section`, 30 results in a 700px window): one link named "All results" to `/search?q=case` and no "See all results"; the link is outside the listbox and its scroll, and the listbox's groups hold only options; the results scroll and the link stays in view and on top before and after they scroll; a click makes one visit to that page, clears the field and closes the results.

- **A dashboard widget whose `state()` is not `ready`, `empty` or `error` is now an error card.** Its frame's `state` is CollectionSectionData's, and WidgetCard hands it to CollectionCard, so `Widgets` refuses any other value (`dashboard_widget_state`), as it already refused an unknown region or kind: the widget renders as the error card with Retry and the failure is logged. Before, the value reached the page and the card drew the widget's body as if ready.
  Features affected: session-ui
  - **Tests.** `test:dashboard`: a widget whose state is `loading` becomes an error card (fails without the check). vue-tsc (`typecheck/fixtures/DashboardWidgetFrame.vue`): the scaffolded `WidgetFrame['state']` is exactly CollectionSectionData's state union, and `'loading'` is a type error; widening the scaffold's `state` to `string` fails it, as it fails the scaffolded `WidgetCard.vue`.

- **A dashboard widget's Sort by reloads only that widget.** For a widget without a list (whose `sortBy.reload` is `widgets`), the partial reload after a choice now builds only the sorted widget and sends its frame as a merge prop matched on `key`, and the page swaps it in where it was: every other card keeps its own frame, scroll and loaded rows, where before every widget was rebuilt and every frame replaced. The request says which choice it follows, so nothing is kept between requests: `Widgets` gives each sortable frame a `sortBy.token` (its key and a digest of the widgets the viewer sees), CollectionSection sends it with the order as `X-Kit-Sort` on the choice's visit, and the PUT's redirect carries the header to the dashboard. The dashboard merges only while the viewer still sees the widgets the page was drawn with and the widget shows that order. Otherwise every widget is sent and replaced, so a card hidden since goes away, and so does any stale order after another tab's later choice on the same widget. A full page load, a reload with no `X-Kit-Sort` (an app's older WidgetCard) or one that resets `widgets` builds every widget as before. CollectionSection's Sort by resets only the scroll lists among `reload` (so `widgets` is never reset, which would stop the merge), and a widget's list is still reset to its first page. `CollectionSortData`, `WidgetSortData` and the scaffolded `WidgetFrame.sortBy` (`Partials/types.ts`) gain `token` (optional), `Widgets::resolve()` gains `only` (build one widget) and returns `set`, and `DashboardViewModel` gains `mergeWidgets`.
  Features affected: core, session-ui
  - **Tests.** `test:dashboard`: each sortable frame's token names it and the widgets drawn. The reload after a choice sends only that widget, in its new order, with `mergeProps: ['widgets']` and `matchPropsOn: ['widgets.key']`. Two choices on different widgets, each reloaded in turn, each get their own widget. Every widget is sent, with no merge, for a reload whose order the widget no longer shows, for one with no choice, for a full load, for another component, for one that resets `widgets`, for a malformed choice and for one drawn with other widgets. After another widget is hidden, a choice gets every widget without it and a new token, and the next choice merges again. A sorted widget hidden before its reload is left out. Each fails with its check undone. Browser (`dashboard.html?sorted`, with the server's answer mirrored): changing "Ongoing items" to *Due soonest* makes one partial visit for `widgets` that resets nothing, with `X-Kit-Sort: widget=app.ongoing&set=drawn&sort=due`; the other widgets keep their frames (the same objects), and the lists keep their props, elements, rows and scroll. In two tabs, with the first tab's answer held back until the second's, each tab's choice on a different widget comes back as its own widget, and only that frame changes. After People is hidden on the server, sorting Ongoing items takes the People card away, and sorting Follow-ups next merges only its frame. Without the header, each fails. vue-tsc (`typecheck/fixtures/DashboardWidgetFrame.vue`): the scaffolded frame's `sortBy.token` is CollectionSectionData's (fails without it). Floor 356 → 359.

### Upgrading

- Since 0.18 an app owns its scaffolded pages, so CollectionCard and the see-all footer reach the dashboard and the Security page only with the new `WidgetCard.vue` and Security `Page.vue`. Until then nothing breaks: the server still sends "All notes", and any widget's see-all, as a header action, which an older `WidgetCard` draws in the header as before. To move it to the footer, run `php artisan kit:scaffold workspace-ui --diff --only=resources/js/pages/Workspace/Dashboard/Partials`, then take the changes to `WidgetCard.vue` and `types.ts` (or `--force` those two files if you never edited them), and likewise `--only=resources/js/pages/Workspace/Account/Security` for the log. A host that points `@kit/ui` at its own module exports `SeeAllLink`, `seeAllPlacement`, `CollectionSection` and `CollectionCard` (`export * from '@/components/Kit'` does). Replace a widget's "View all …" or "All …" header action with `seeAll()` when you next touch it; the alias will be removed in a later release.
- An app that builds its own dashboard Sort by control keeps a full reload of `widgets`, as before. To merge only the sorted widget, send `X-Kit-Sort: <sortBy.token>&sort=<order>` with the choice and leave `widgets` out of `reset` (the kit's CollectionSection does both).
- A widget whose `state()` returns anything but `ready`, `empty` or `error` now shows as an error card: return one of the three.
- A widget's own Vue body needs no change: it is still the card's default slot, and its frame still carries the same fields. A list section an app draws itself can move over: return a `CollectionSectionData` from its view model and wrap the items in `<CollectionCard :section>` for a collection inside a card, or `<CollectionSection :section>` for a bare grid or list of cards ([docs/collection-section.md](docs/collection-section.md)).

## v0.19.2

Features affected: none.

### Added

- **The Text family: read-only text in `@kit/ui`, every name starting `Text`** ([docs/text.md](docs/text.md)). `TextProse` (plain text with its line breaks, or the app's own markup styled from the kit's tokens, no typography plugin, never HTML from a string), `TextCode` (raw text in a `<pre>` kept as written, bounded by `max-height` and scrolling inside as a focusable region named by `title`; `card` frames it in a Card with Copy and a Wrap toggle, for an email body or a raw log), `TextTable` (a plain table styled for reading, scrolling sideways in its own focusable box), `TextLong` (cut to `limit` graphemes with a Show more button carrying `aria-expanded`), `TextTruncate` (an end ellipsis or a 2 to 6 line clamp, the whole text in `title` only once it is cut, measured with MiddleTruncate's `contentWidth`, now exported from `middleTruncate.ts` for both), `TextCopy` (inline text that copies its value on a press, Enter and Space included, or with `button` or `icon` a copy button), `CopyField` (a labelled read-only field with a Copy button named for its label), `TextNumeric` (the locale's grouping and decimal in tabular figures, `decimals`, `notation="compact"`, `negative="parentheses"` read as "negative", nothing for a value that is not a number), `TextAddress` (a kit `Address` or lines already written, in an `<address>`), `TextChips` and `TextTags` (lists of kit `Badge`s). Every copy in the kit, `CopyButton` and `CopyField` included, now goes through one helper, `copyText()`, with a hidden-textarea fallback where the browser has no async clipboard, and one state, `useCopy()`: copied only once the write resolved. Additive: every existing export stays. `AddressText` is now `TextAddress` itself in the barrel (its `Form/AddressText.vue` renders it), and `CopyButton` renders `TextCopy`'s button form; both keep their props and markup. The old names from apps moving to the kit are deprecated aliases for one release: `ProseCode` (`TextCode`), `ProseTable` (`TextTable`), `LongText` (`TextLong`), `ClickToCopy` (`TextCopy`), `RawOutputCard` (`<TextCode card>`) and `TextDollars` (`TextNumeric` with two places and a symbol; use `Amount` for money).
  Features affected: core
  - **Tests.** `test:js` (`tests/js/text.test.mjs`): `copyText` uses the Clipboard API and never falls back after a refusal; without the API it copies the exact text through a hidden textarea, removes it and restores focus and the selection, and rejects when that fails or there is no DOM; `useCopy` is not copied before the write resolves, ignores a second press in flight, also after the value changed (no overlapping write), ends the old write in idle and then writes the new value, and fails on a refusal; numbers in en-CA, fr-CA and de-DE, rounding, compact, a string past 2^53, accounting negatives, the sign and its bidi mark kept in ar-EG, fa-IR and Devanagari digits, and a value rounding to zero never shown as negative, and nothing for eleven non-numbers; address lines split on line breaks before commas; the long-text cut never splits an emoji; badge items drop blanks and keep repeats apart; and one markup check per component, plus the barrel's aliases. The browser job (`?text`, 10 tests, floor 331 → 341): copy by click and Enter for inline text, CopyButton and CopyField, with the clipboard read back; the `execCommand` fallback with the clipboard API removed; a refused write selecting CopyField's value; TextTruncate's title only while cut, a two-line clamp, a resize measuring again, and the title and text kept verbatim with their leading, trailing and repeated whitespace; TextLong expanding and collapsing by pointer and keyboard; a 60-line code card bounded at 20rem, scrolled by End, `<b>` shown as text, unwrapped to scroll sideways, and Copy copying every line; a code block's slot changed during a copy, by the page and by a child writing its own DOM, ending that copy in idle (never copied, not even before the next frame) and the next press copying the new text, also after a change while idle; number and address formats as seen and as heard; axe in light and dark; and Vue's server renderer with no DOM.
  - **Not covered:** a consumer app, a real SSR host (the server render runs through Vite's `ssrLoadModule`), and browsers other than Chromium.

## v0.19.1

Features affected: settings, workspace-ui

Features affected: core, settings, session-ui, workspace-ui

settings re-pinned: `sha256:587275c4…1b48` → `sha256:222aa233…4757` (General's Date & time section). workspace-ui re-pinned: `sha256:34e11cec…ada9` → `sha256:b66e1af6…9388` (Profile's Date & time card, in place of the Clock card). In `history.json` only the `current` block changed.

### Added

- **A workspace's time format on Settings › General.** Under a new *Date & time* heading, *Time zone* (the workspace's timezone, as before) then *Time format*: *12-hour*, *24-hour* or *Automatic* (no choice of its own: each person's language decides). Time format shows only when the app wires `Registry::workspaceClockUsing()`; without it the section holds Time zone alone and the page is as before. General reads it through the getter and saves it through the setter, inside the workspace and the save's transaction, as the acting person (*Automatic* passes null). `SettingsView` gains `clock` (`auto`, `12h`, `24h`, or null when the app keeps none). A save without `clock` leaves the workspace's alone; a `clock` sent with no wiring, or any value other than `auto`, `12h` or `24h`, is refused on the field ([docs/date-time.md](docs/date-time.md#where-its-set-date--time)).
  Features affected: settings
- **A person's time zone on Account › Profile.** *Time zone* sits first in the new *Date & time* card, before *Time format*. It saves with the clock through the existing `PUT /me/profile/clock` (`timezone` optional, a zone identifier) and counts as confirmed, so the welcome step doesn't ask again. The save also sets the `tz` cookie to the saved zone, so the pages that follow show dates and times in it at once (the viewer's zone reads that cookie first), until a full page load's `syncTimezoneCookie()` writes the browser's own zone back. `ProfileViewModel` gains `timezone` (the saved zone, else the browser's, else UTC).
  Features affected: session-ui, workspace-ui

### Changed

- **The 12/24-hour clock moves beside the time zone, under *Date & time*.** It's a regional preference, not an appearance one. Account › Profile's Clock card is now the *Date & time* card: *Time zone*, then *Time format* (*Use workspace setting*, *12-hour*, *24-hour*), saved with *Save date & time* ("Date & time saved."); the save path and its values are unchanged. Settings › General's *Timezone* field is now *Time zone* under *Date & time*.
  Features affected: settings, session-ui, workspace-ui
  - **Tests.** Browser: General without the wiring shows *Date & time* with *Time zone* only and posts the same payload as before (fixture `general` unchanged); with it, the heading, then Time zone, then Time format, *Automatic* chosen for a workspace with none, 24-hour saved and kept after a reload (fixture `general-clock`); Profile shows *Date & time*, Time zone before Time format and no Clock card, and *Save date & time* posts only `{ timezone, clock }` (fixture `profile-clock`, gaining `timezone`), toasts and keeps both after a reload. `test:form-payloads`: `general-clock` refused on the field with no `workspaceClockUsing`, then saved through the setter inside the workspace as the admin and read back; *Automatic* passes null; `25h` refused without calling the setter; a save without `clock` leaves it alone. `test:account-form-payloads`: `profile-clock` stores the zone (confirmed) and 24h; with a London `tz` cookie, the save sets `tz` to Amsterdam (unencrypted, readable by the page's script, path `/`, SameSite=Lax, a year) and the next page's `kitTimezone` is Amsterdam, where it was London before (fails without the cookie); a save without a zone leaves the cookie alone; an unknown zone is refused on its field with neither value changed; `workspace` keeps the zone. Floor 330 → 331.
  - **Not covered:** a consumer app, a real app setting behind `workspaceClockUsing` (a synthetic getter and setter), and browsers other than Chromium.

### Fixed

- **The clock is resolved once per request, not once per formatted time (regressed in v0.18.4).** `Clock::preference()` read the person's choice from `user_state` and called the workspace getter on every call, so a 30-row list formatted with `Clock::time()` made 30 `user_state` reads and 30 getter calls, and the `kitClock` share one more of each. Within a web request the resolved preference is now remembered per person and workspace (`RequestMemo`, a scoped instance, so nothing carries over between requests under Octane or between queued jobs), and the share uses the same entry: one `user_state` read and one getter call per request. `ClientClock::save()` and the workspace setter registered with `Registry::workspaceClockUsing()` forget it, so the next read in the same request sees the change; `Clock::forget()` (new) does the same for an app that changes its own setting another way. Outside a request (a job, a command) nothing is remembered, as before.
  Features affected: core, session-ui
  - **Tests.** `test:inertia-shares`: a page that formats 30 times with `Clock::time()` and shares `kitClock` reads the person's clock from `user_state` once and calls the workspace getter once (31 and 31 before); the next request reads afresh; within one request, `ClientClock::save()` (24h → 12h) and the workspace setter (12h → 24h) are each seen by the next call. Without the forgets the changes read stale. The checks that stand in for a job now end the last dispatched request first (`forgetScopedInstances()`), as Octane and the queue worker do.
  - **Not covered:** a real Octane worker and a consumer app.

## v0.19.0

Features affected: none.

Features affected: deliver, finalize, notes, access, session-ui, workspaces

No lineage pin changed: `composer update` is enough. Nothing changes until an app adopts a feature: without `kit.models` entries the kit's own classes run on the kit's tables, as before.

### Added

- **The domain tables become the app's (#957).** When you inspect the database, the schema reads like the app: `deliveries`, `notes`, `security_events`. The kit ships each domain model's behaviour as a trait and a contract (`Deliver\Concerns\IsDelivery` and `Deliver\Contracts\Delivery`, and likewise for the delivery recipient and event, the finalization and its confirmation, the note, the security event and the media upload), and the app owns the table and the model once it adopts the feature. The ownership tiers, the keys and the tables are in [docs/domain-tables.md](docs/domain-tables.md).
  Features affected: deliver, finalize, notes, access, session-ui
  - **The registry.** `kit.models` extends `kit.models.user` with `workspace`, `delivery`, `delivery_recipient`, `delivery_event`, `finalization`, `finalization_confirmation`, `note`, `security_event` and `media_upload`. A new `kit.tables` covers what the kit reads without a model: `note_intent`, `entitlement` and `complimentary_grant`. Unset or null keeps the kit's own class or table; any other value that isn't a non-empty string (`false`, `''`) refuses where it is read rather than fall back to the kit's table. `Tey\Kit\Media\MediaUploads::model()` reads `kit.models.media_upload` the same way. `Tey\Kit\Features\Core\Kit::model('delivery')` and `Kit::table('note_intent')` resolve them, and every `new`, `::query()` and `DB::table()` of these tables in the kit goes through them. Each feature's provider registers its own defaults, and the kit's service provider registers the media upload's. `kit.models.workspace` stays Concierge's binding (`concierge.models.workspace`); the media upload keeps `kit.media.uploads_table`.
  - **The boot check.** In `local` and `testing`, the app refuses to boot when a class in `kit.models` doesn't exist, isn't an Eloquent model or doesn't implement its key's contract, doesn't use its key's trait (directly, through a parent or through another trait; most contracts only mark the model, and the behaviour is the trait's), when `kit.models.workspace` names another model than `concierge.models.workspace`, or when a feature is adopted in part. Elsewhere it logs the problem. A feature adopted in part counts as not adopted, so its kit migrations still run, and `--adopt` refuses it.
  - **Stable morph aliases.** `kit-note` (as before), `kit-delivery`, `kit-delivery-recipient`, `kit-delivery-event`, `kit-finalization`, `kit-finalization-confirmation` and `kit-security-event` are registered against whichever class config names, so media rows and an app's own morphs follow the model to the app. Once adopted, a row stored under the kit's class name also resolves to the app's model.
  - **`php artisan kit:scaffold <feature> --adopt`** for `deliver`, `finalize`, `notes`, `access` and `session-ui`. It writes the app's models in `app/Models` (each extends `Model`, uses the kit's trait, implements its contract and sets `$table`), the `kit.models` and `kit.tables` entries in `config/kit.php` (published first when the app has none), and ONE migration, `<date>_adopt_<feature>_tables.php`. Where the kit's tables exist the migration renames them with every row, along with the indexes named after them and, on PostgreSQL, their foreign keys and id sequence. On a fresh database it creates them under the app's names, and the kit's migrations for them don't run (`PackageMigrator` leaves an adopted feature's domain migrations out where the first of them never ran). It runs on the migration's own connection and checks every pair before renaming any table: with both names of a table present it refuses, naming both, and changes nothing. It also checks every index, foreign key and sequence name it would give: when one is already taken, by another table's index for example, it refuses, naming it, before renaming anything. On PostgreSQL `up()` and `down()` each run in one transaction with their `kit_meta` records, so a failure part way through puts every table back and records nothing, even outside the migrator. `up()` records in `kit_meta`, keyed by the migration and the table, what it did to each table: `renamed`, `created` or `left`. `down()` renames back what it renamed, after checking every pair, and drops only what it created. A table it left, or has no record of, stays as it is, so a rollback never drops a table the migration didn't create. Access's tables keep their names (`entitlements`, `complimentary_grants`), so its migration only creates them on a fresh database.
  - **Refusals.** Nothing is written for a feature without domain tables (workspaces says to bind its own model), a feature already adopted or whose adopt migration exists, a model file that exists (`--force=<path>` overwrites it), both names of a table in the database, or a `config/kit.php` whose entries it can't set exactly. It loads the edited file and compares each entry; on a mismatch it prints the entries to set by hand.
  - **`kit:scaffold <feature> --check`** is read-only. It compares each table the kit reads for the feature (the app's once adopted, the kit's before) with the columns the kit relies on (`DomainModels::COLUMNS`), names each missing one and exits 1.
  - The adopt migrations and models are under `resources/adopt`, outside the features, so no feature is re-pinned. `test:pint-stubs` and `test:phpstan-stubs` now cover them too.
  - **Tests.** `test:domain-adopt` (new; SQLite, and PostgreSQL 17 in CI's PostgreSQL job):
    - An app that doesn't adopt migrates the kit's names only, with `Kit::model()`, `Kit::table()` and the aliases naming the kit's own.
    - With three synthetic rows in each of the ten domain tables, adopting all five features writes seven models, five migrations and only the config lines it names. `migrate` then runs the five migrations and nothing else. Every row is there under the app's name, column for column, with no kit name left.
    - After the adopt: index (and, on PostgreSQL, foreign key and sequence) names take the app's name, and foreign keys still point at the renamed parents and at `users`. Media rows stored under `kit-note` and under the kit's class name both resolve to the app's note, and `--check` passes.
    - Rollback restores the kit's names, rows and key names, and migrating again renames them again.
    - `--check` names a dropped column and exits 1.
    - A fresh database with the adopted app's files runs none of the kit's migrations for those tables and creates them with the kit's columns exactly. Rolling those migrations back drops them.
    - The `kit_meta` records: `renamed` for each renamed table, `left` for the access tables the kit created, and `created` on a fresh database. A rollback removes them.
    - A `notes` and an `entitlements` table the app already had, with a row each, are recorded as `left` and survive the rollback, while the tables `up()` created are dropped. Without a record, a table survives the rollback even if `up()` created it. With `kit_deliveries` in the way, the rollback refuses before renaming any deliver table back.
    - With a unique index name the deliver rename needs already on an unrelated table, `migrate` refuses, naming it: no table or key is renamed and no record is written. On PostgreSQL, when `up()` fails after renaming (its record refused, run outside the migrator), every table is back under the kit's name with no record.
    - `--adopt` refuses a linked model file even with `--force`, a linked `app/Models` folder, and a linked `config/kit.php`, and writes nothing through them.
    - `kit.models.note` set to `false` refuses to boot, and `kit.tables.note_intent` set to `''` refuses in `Kit::table()`, each naming the key. A feature adopted in part, outside local and testing, still runs the kit's deliver migrations, and `--adopt` refuses it. With a read-only `config/kit.php`, `--adopt` refuses and removes the models and migration it wrote first; under a file size limit that cuts the deliver migration short, it removes the partial migration too. `MediaUploads::model()` refuses `false` and `''`.
    - An app without session-ui deletes an account. This runs in a process of its own, so the security log's model was never registered.
    - With both names present, the command refuses and writes nothing, and the migration refuses on the second pair before renaming the first. A pre-0.19 one-line `models` config is edited correctly, and a computed one is refused.
    - A non-contract class, a class that implements the contract without the trait, and a part-adopted feature stop the boot; a class that inherits the trait from the kit's own passes; the kit's own class named explicitly does not.

    Each fails when its part is removed: the pre-check, the key renames, the class-name alias, the boot check, the migrator's exclusion, the config read-back, each rollback path (renamed, created, left, no record, the pair check), the key-name check, the PostgreSQL transaction, the link refusals, the strict config entries, the whole-feature `adopted()`, the write rollback, and the session-ui check in `DeleteAccount`. `DeliverCheck`, `FinalizeCheck`, `NotesCheck`, `SecurityMailCheck`, the media checks and `LifecyclePagesCheck` pass unchanged on the kit's names through the registry.
  - **Not covered:** MySQL and SQL Server (indexes are renamed there, foreign key names are kept), a consumer app, and the kit's pages on adopted tables.

### Changed

- **Signatures follow the contracts.** The deliver events (`DeliverySent`, `DeliveryCancelled`, `DeliveryBounced`, `DeliveryDelivered`, `DeliveryOpened`, `DeliveryLinkRevoked`) type `delivery` as `Model&Contracts\Delivery` and `recipient` as `Model&Contracts\DeliveryRecipient` (were `Models\DeliveryRecord` and `Models\DeliveryRecipient`). Likewise `Delivery::customerResponse()` and `expiredResponse()`, `Finalized` and `Unfinalized` (`Model&Contracts\Finalization`), `Flow::applyExtras()`, and the media operations, `UploadTicket` and `UploadSigning` (`Model&Contracts\MediaUpload`). Also `WorkspaceNotes::canChange()`, `visible()` and `records()` (`Model&Contracts\Note`). An app that hasn't adopted still gets the kit's own classes, so a listener or closure typed against them keeps working. `FinalizesWithinTransaction` keeps `Models\Finalization` in its signature until a major release: an app that adopts finalize widens its implementation's parameter to `Contracts\Finalization`. A subclass of `WorkspaceNotes` that overrides `canChange()` with the kit's `Note` must widen it to `Model&Contracts\Note`.
  Features affected: deliver, finalize, notes, session-ui
- The kit's models keep their classes and tables; their behaviour moved into the traits, which set the timestamps, `$guarded` and casts the kit relies on.

### Fixed

- **Account and workspace deletion fail closed on a missing table (#967).** `DeleteAccount`, `DeleteWorkspace` (and `FinishWorkspaceDeletion`) and `UserState::forgetAll()` skipped a table that didn't exist. A rename that never ran, or a table that was never migrated, could leave that feature's personal data behind while the deletion reported success. A table is now skipped only when its feature is off. For a feature that is on, a missing table throws, the deletion's transaction rolls back, and nothing is deleted. So does a workspace deletion when a feature's own table lacks `workspace_id`; the permission tables must have their team column when teams are on; only a table no feature owns, such as the permission tables with teams off, may lack its column. `Kit::enabled()` reads the Registry's features (else `kit.features`).
  Features affected: session-ui, workspaces
  - **Tests.** `test:lifecycle-pages` (SQLite, and PostgreSQL in CI): with notes on and `kit_notes` renamed away, a workspace deletion is a 500 and keeps the workspace, its memberships and its note intents. With notes off, the same deletion succeeds. With notes on and `kit_notes` swapped for a table without `workspace_id`, the deletion is a 500 and keeps the same rows, and it succeeds once the table is whole again. With teams on and `model_has_roles` without its team column, a workspace's `deleteRows()` throws and keeps its role rows, memberships and workspace; restored, the deletion succeeds. With session-ui on and `kit_security_events` renamed away, an account deletion is a 500 and keeps the user and their memberships. Each fails when the missing table is skipped silently, as before.

### Deprecated

- The kit's concrete domain models, for new code: `Deliver\Models\DeliveryRecord`, `DeliveryRecipient` and `DeliveryEvent`, `Finalize\Models\Finalization` and `Confirmation`, `Notes\Models\Note`, `SessionUi\Models\SecurityEvent` and `Media\Models\MediaUpload`. They stay, as the default for an app that hasn't adopted. Reach the model through `Kit::model()`.

### Upgrading

Nothing is required: `composer update` and the app runs as before. To make a feature's tables the app's, one feature at a time:

1. **Run `php artisan kit:scaffold <feature> --adopt`** for each of the affected features you use: `deliver`, `finalize`, `notes`, `access` and `session-ui`. It writes the models, one migration and the `config/kit.php` entries, or refuses with the reason and writes nothing. A legacy `notes` table beside `kit_notes` is a conflict: import it first (`kit:notes:import --from=notes`), then drop or rename it.
2. **Review the migration** it wrote, and the models. Commit them with `config/kit.php`.
3. **Run `php artisan migrate`.** It renames the feature's tables (and creates them on a fresh database). Then `php artisan kit:scaffold <feature> --check` should report every table ok.
4. Update your own code that names a renamed table (`Kit::table('delivery')`), types a closure, listener or `FinalizesWithinTransaction` implementation against the kit's class (`Contracts\...`), or overrides `WorkspaceNotes::canChange()`.

To undo an adoption, roll its migration back, then remove its `kit.models` and `kit.tables` entries.

## v0.18.4

Features affected: settings, workspace-ui

Features affected: core, workspaces, session-ui, workspace-ui, settings

settings re-pinned: `sha256:3f397272…d5be` → `sha256:587275c4…1b48` (Email sending's page passes the viewer's clock to `checkedAtLabel()`). workspace-ui re-pinned: `sha256:74d1cd5e…863d` → `sha256:34e11cec…ada9` (Account › Profile's Clock card). In `history.json` only the `current` block changed.

### Added

- **A 12- or 24-hour clock for times of day, per person and per workspace.** Like the timezone, it's resolved on the server and shared to pages: the person's own choice, then the workspace's, then `kit.clock.default`, then `auto`, the locale's own. The default is `auto`, so an app that sets nothing sees no change. No new table, column or dependency ([docs/date-time.md](docs/date-time.md#the-viewers-clock-12--or-24-hour)).
  Features affected: core, workspaces, session-ui, workspace-ui, settings
  - **Per person.** Account › Profile has a Clock card: *Use workspace setting* (the default), *12-hour* or *24-hour*, saved with `PUT /me/profile/clock` (`clock`: `workspace`, `12h` or `24h`) into `user_state` as `clock`. *Use workspace setting* deletes the row. `ProfileViewModel` gains `clock` and `clock_url`.
  - **Per workspace.** `Registry::workspaceClockUsing(get, set)`, like `workspaceTimezoneUsing`: the getter runs inside the tenant and returns `12h`, `24h` or null. The kit ships no workspace field of its own; the docs show an app wiring one up.
  - **`kit.clock.default`** (env `KIT_CLOCK`): `12h`, `24h` or `auto` (the default).
  - **`kitClock` share** (core, `Clock::shared()`, beside `kitNumber`): always `12h`, `24h` or `auto`, on every Inertia page the kit shares to (signed-in, guest, public and portal pages, and on a host without session-ui). Any other stored or returned value counts as no choice, and a workspace getter that throws falls back instead of failing the page.
  - **Client.** `useClock()`, `hourCycle(clock)` and the `Clock` type (new in `@kit/ui`). `formatDateTime()` and `fullDateTime()` take `clock`; `DateTime` takes a `clock` prop and otherwise reads `kitClock`; `InputTime` and `InputTimeRange` read `kitClock`; `checkedAtLabel()` takes `clock` as a fifth argument. 12h is `Intl`'s `h12` and 24h is `h23` (12:30 AM and 00:30, never 0:30 or 24:30); auto sets no `hourCycle`. An explicit option wins (`clock="12h"`, `:hour-cycle="12"`): `DateTime`'s `clock` and the time inputs' `hourCycle` (12 or 24) are declared props and in `contract.ts` (`DateTimeProps`, `InputTimeProps`, `InputTimeRangeProps`), so a replacement `@kit/ui` module types them too. A time input still submits a 24-hour `HH:MM`.
  - **Server-built times, with no request.** `Tey\Kit\Features\Core\Clock`: `current()` is `12h` or `24h` for the signed-in person in the current workspace; `for(?$user, ?$workspace)` is the same for any person and workspace, for queued mail, digests and chat messages; `auto` resolves through the app's locale (en 12h, en_GB 24h). `preference()` returns the unresolved `12h`, `24h` or `auto`. `time($at, ?$user, ?$workspace)` and `range($start, $end, ?$user, ?$workspace)` use `current()`, or `for()` when given a person or workspace; a range shares its date (`Tue 2 Jun, 10:00 to 12:00`, `Tue 2 Jun, 10:00 AM to 12:00 PM`) and names both days across midnight. A given workspace is read inside it through the new `Registry::workspaceRunnerUsing()` / `inWorkspace()`, which the workspaces feature fills with `Workspaces::run()`. session-ui hands core the person's choice through `Registry::userClockUsing()`. So core depends on neither feature.
  - **Tests.** `test:js`: `formatDateTime()` and `fullDateTime()` on 24h in en-US and 12h in en-GB, midnight on each, and `auto` byte for byte the same as no clock; `checkedAtLabel()` likewise. `test:inertia-shares`: `kitClock` is `auto` with nothing set, then `kit.clock.default`, then the workspace's over it, then the person's own over that (only for that person), an unknown value at each level ignored, a throwing workspace getter falling back, the setter never called; `kitClock` on a public page of a core and shell host (no session-ui), after a flush too, and on a portal page signed in on another guard (both fail with the share in session-ui); `Clock::for()` resolving `auto` through six locales, `current()` the signed-in person's, `for(null, $workspace)` entering that workspace by id or model; `time()` and `range()` in the Carbon's zone, a shared date and both days across midnight, ko keeping its own pattern; four queued mails rendered by the queue (the sync driver serializes and runs the job) with a 12h person signed in, each on its own person's, workspace's or mail locale's clock. `test:workspace-run`: `inWorkspace()` is `Workspaces::run()`, and `Clock::for(null, $workspace)` reads each workspace's own clock inside it. `test:account-form-payloads`: the recorded Profile clock payload saves through the real route, the page then shows it and `Clock::for()` is 24h, `auto` is refused on the field, and `workspace` deletes the row. Browser (`?clock`): DateTime and InputTime/InputTimeRange on 24h in en-US and 12h in en-GB, the AM/PM segment only on 12h, explicit overrides winning, the submitted values still `HH:MM`; `auto` and no share render identically to the locale's own in en-US and en-GB, and a changed share re-renders, axe clean; Profile: choosing 24-hour and pressing Save clock posts only `{ clock: '24h' }` (fixture `profile-clock`), toasts, and keeps the choice after a reload. Both `?clock` tests fail with DateTime and the time inputs as on main. Floor 327 → 330.
  - **Not covered:** a consumer app, a real workspace setting (only a synthetic getter, read inside real workspaces in `test:workspace-run`), a real queue worker process, and browsers other than Chromium.

## v0.18.3

Features affected: none.

### Added

- **`MiddleTruncate`: a long file name, path or URL cut in the middle** ([docs/middle-truncate.md](docs/middle-truncate.md)). It keeps the start and the tail (`paraframe-brand…final.pdf`, not `paraframe-brand-guidel…`): a file name keeps its whole extension (up to 16 letters and digits after the last dot, so `.webmanifest`), a path its root (`/`, a drive's `C:\` or a UNC `\\server\share\`, each one unit) and its last segment, a URL its scheme, the start of its host and its last path segment, with a query or fragment cut first. `kind` is `file`, `path`, `url` or `auto` (the default, read from the value); `min-tail` keeps at least that many characters at the end. It fits the width it is given, measured with a canvas in its own font and again on every resize, not a fixed number of characters. Graphemes are never split (emoji, flags, accented letters), with or without `Intl.Segmenter`, and right-to-left text is cut in logical order under `dir="auto"`. On the server and until it mounts it is the whole value with a CSS end ellipsis, and it starts no observer or timer before `onMounted`. The cut text stays in the element at zero size, so the accessible name, a selection and a copy are the whole value; `title` shows it on hover. `middleTruncate()` and `truncationKind()` are exported for a table cell or a title. Additive: no kit component renders file names or URLs with it yet.
  Features affected: core
  - **Tests.** `test:js` (`tests/js/middle-truncate.test.mjs`): at every width from one under the value's to the floor, a file name keeps its extension (`.pdf`, `.tar.gz`, `.xlsx`) and what is shown fits; a wider box never shows less; a URL keeps `https://cd…` and its last segment, its query cut to `?…`; a path keeps its root and last segment; `minTail` holds; `.webmanifest` stays whole and a 17-letter suffix is part of the name; `C:\` and `\\fileserver\design\` stay whole at every width, down to `C:\….docx`; an emoji family, a flag and stacked accents are never split (re-segmenting the parts gives the same graphemes), and with `Intl.Segmenter` deleted the fallback returns the same graphemes for those, a tag-sequence flag and a text-style heart, and puts no boundary inside a grapheme for a ZWJ conjunct or a trailing ZWJ; an Arabic name keeps its first letters and `.pdf`. The browser job (`?middle-truncate`): a box resized from 320 to 900 to 140px and back refits each time and fills the box; every row from 120 to 400px fits without the CSS end ellipsis, an Arabic name included (at 220 and 240px its parts, shaped one by one, overflowed by under a pixel before the after-paint correction); a new value at the same width drops the correction measured for the old one (a canvas stub under-reports the first value by 40px); the link's accessible name, `title` and a copied selection are the whole value, the URL's cut query included; axe passes in light and dark; and Vue's server renderer outputs the whole value with `truncate`, with no DOM in Node.
  - **Not covered:** a consumer app, a real SSR host (the server render runs through Vite's `ssrLoadModule`), and browsers other than Chromium.

## v0.18.2

Features affected: none.

Features affected: core

No lineage pin changed: `composer update` is enough.

### Fixed

- **InputSelect: typing on a chosen label searches for what was typed, never the label plus the keystroke (#972).** On a searchable single select, typing anywhere but after the end of the shown label (the caret before it or inside it) made the label itself part of the query: a `For` field showing "Not a member (a public booking)" answered `f` with "No results for “fNot a member (a public booking)”". A press on the list (its padding or that message) then moved focus into the list, where Escape did nothing (InputSelect prevented Reka's dismissal and only the field handled Escape), so the list and the query stayed until a click outside or a reload. Now:
  Features affected: core
  - **The label is never the query.** While the chosen label shows, the first edit replaces it whole, wherever the caret was: typing, a paste or a drop is read from its `beforeinput` event (whose default, editing the label, is prevented) and becomes the field's whole value, a deletion starts an empty search, and an IME composition starts with the label selected, so what it commits replaces it. The query is the field's value, never worked out from the label, so a paste or IME text that repeats the label's letters ("Nnamdi" before "Not a member") is taken as typed (`labelEdit()`, new in `inputSelect.ts`). Focusing the field starts a fresh one too.
  - **Escape and a click outside** close the list, drop the typed text and show the chosen label again, also with focus in the list (focus then returns to the field), and inside the kit Modal, which stays open.
  - **Focus leaving the field**, a choice and choosing the current option again each drop the typed text. A window that loses focus keeps it.
  - **Clear stays opt-in, and is now reachable by keyboard.** `clearable` is unchanged: on with `multiple`, off for a single select unless you pass `clearable`, so no select gains or loses a Clear button. Where there is one, it is now in the tab order, after the field, with a focus ring, and Enter or Space press it (it was `tabindex="-1"`, reachable only by pointer, or Escape on a closed field, which still clears).
  - **Tests.** `composer test:input-select`: `labelEdit()`: typing, a paste and a drop replace the label with what they insert, a deletion empties it, undo and formatting are refused. Browser (`?select-query`, `&modal`): the exact repro on a default select (Home, `f`: the query is `f` and the list shows Frances Allen), typing inside and after the label, a real paste (Ctrl+V) of `Nnamdi` before it, and an IME composition inside it (Chrome's IME input); Escape, Escape with focus in the list after a press on its message, and a click outside, each restoring the label with the value unchanged; the same in the kit Modal, which stays open; a default single select has no Clear button and Escape does not clear it, a `clearable` one has one, reached by Tab and pressed with Enter and Space, axe clean; a choice, the current option chosen again, Tab away and focus moving to another field each leaving no query. All five fail on v0.18.1. Floor 316 → 321.
  - **Not covered:** a consumer app; checked only in the kit's browser harness (Chromium).

## v0.18.1

Features affected: none.

No lineage pin changed: `composer update` is enough.

### Changed

- **The kit accepts tey/mod 0.12 and 0.13** (`^0.11.6 || ^0.12 || ^0.13`, was `^0.11.6`). Since 0.18 the kit uses no class of tey/mod's maintenance API (`Tey\Mod\Maintenance`), which tey/mod 0.13 removes, so an app can move to mod 0.13 with the kit. tey/concierge 0.11.1 still requires tey/mod `^0.11`, so an app with the workspaces feature stays on mod 0.11 until Concierge accepts a newer one.
  Features affected: none
  - **Tests.** Every `composer test:*` script in CI's `tests` job (130) and in its PostgreSQL job (7, on PostgreSQL 17) passes against tey/mod 0.11.6, 0.11.7, 0.12.0, 0.12.6 and the 0.13 branch (teylabs/mod#240, from a path repository). Concierge's constraint keeps CI on mod 0.11, so the 0.12 and 0.13 runs were local, with mod installed under an inline alias (`as 0.11.99`) that Concierge accepts. CI's "Show installed Mod" step now accepts 0.11, 0.12 and 0.13.
  - **Not covered:** the browser and components jobs, and a consumer app.

## v0.18.0

Features affected: core

core re-pinned: `sha256:c05cf9ee…3019` → `sha256:c89c790d…fdfd` (the 236 `components/Kit` stubs leave the feature; `css/kit.css` and the migrations are unchanged). In `history.json` only the `current` block changed.

### Added

- **`php artisan kit:scaffold <feature>`: a feature's pages, written once (#959).** It writes the files the feature's `feature.json` lists (pages, page partials, widgets, types and `resources/css/kit.css`), at the paths kit:add used, and from then on the app owns them. Migrations and the shared components are not written.
  Features affected: none (a new command)
  - **Never overwrites.** An existing file is skipped and named (`skipped <path> (exists; --force=<path> overwrites it)`). `--force=<path>` overwrites that path, or the files under that folder, and nothing else; a `--force` that names no file this run writes refuses before writing anything. A linked folder on the way to any file it would write (`resources/js/widgets` linked elsewhere, say) refuses before writing anything, so no write leaves the app. Only the folders from the app root down are checked: the app root itself, or a folder above it, may be a link, so Forge and Envoyer-style `current` deploys keep working.
  - **`--only=<path>`** writes only the named files or folders (repeat it, or separate with commas). One that names no file of the feature refuses.
  - **`--diff`** writes nothing: for each file, a unified diff from the app's file to the kit's current version, `unchanged <path>`, or a diff from `/dev/null` for a file the app doesn't have. It takes `--only`.
  - **No records.** Plain filesystem writes: nothing under `.mod-maintenance`, and it runs in an app that has none. It prints each file it wrote or skipped and the totals.
  - **Tests.** `test:scaffold` (`tests/KitScaffoldCheck.php`) on a synthetic app: the first run writes exactly the listed files with the kit's bytes, a second overwrites nothing and lists each skip, `--diff` shows the app's edit and writes nothing, `--force` overwrites only the named path, `--only` takes files and folders, core writes only its CSS, an access-only feature has nothing to scaffold, an unknown or path-like feature refuses, a folder linked outside the app refuses even under `--force` and leaves both sides untouched, an app booted through a `current` link scaffolds into the release it points to, and no `.mod-maintenance` appears.

### Changed

- **An app's features come only from `config/kit.php` (#959).** `FeaturesServiceProvider` registers exactly the features `kit.features` lists, in catalog order, and takes `kit.workspaces.adopt` and `kit.access.adopt` from config alone. Nothing on the request path reads install history any more: no installed lineage record, no `kit.app_id` or `LifecycleHost` app id, no `.mod-maintenance` file, and no `Tey\Mod\Maintenance` class is loaded. `kit.features` unset or empty registers no feature and logs an error once per process (fail closed). A list naming `session-ui` without `shell` still gets `shell`; a list naming `session-ui` without `workspace-ui` no longer gets `workspace-ui` from the record: list it.
  - **Tests.** `test:host-boot`: an unset list beside install history and an app id registers nothing and logs the error once; an empty list does the same; a list registers only its features; the adopt flags are what config sets. `test:session-ui-core`: a request loads no `Tey\Mod\Maintenance` class (it fails when the provider loads one).
- **`kit:cache` and `kit:clear` do nothing.** They stay registered and hooked into `optimize` and `optimize:clear`, so deploys that run them keep working, and print "nothing to cache since 0.18". `bootstrap/cache/kit-features.php` is no longer written or read; an old one can be deleted.
  - **Tests.** `test:host-boot`: both succeed, write nothing and are still `optimize`'s and `optimize:clear`'s.
- **Migrations load from the package.** Each listed feature's migrations load from `database/migrations/<feature>` in the kit, under the names kit:add gave the copies it wrote into apps, byte for byte. An app's own copies under `database/migrations/kit/<feature>` still load and win: the package skips each migration the app has a copy of under any stamp, matching the name after the timestamp prefix: kit:add's own name (`0001_01_02_<order>_<name>.php`), or the stamped name it used for a host that adopted its own workspaces table (`<stamp>_<order>_<name>.php`). Laravel keys migrations by name, so an upgraded app runs none of them again, and an edited copy stays the one that runs. The kit binds its own migrator for this, `Tey\Kit\Features\PackageMigrator`, a subclass of Laravel's: each feature's package directory is registered as a migration path, and its file list (which `migrate`, `migrate:status` and the rollbacks all read) drops the package files the app has a copy of. An app that binds its own `migrator` subclass loses it to the kit's when a feature is listed. Nothing is read from disk on a request: the paths are registered when the migrator is resolved. A released migration is never edited; a fix is a new migration.
  - **Tests.** `test:migrations` (SQLite, and PostgreSQL in CI): every package baseline is the catalog stub of the same feature, name and bytes; a fresh app runs each once; an app that ran its 0.17 copies runs only the renames; the migrator registers directories, never single files, and lists the app's edited copy under its name; an edited copy runs instead of its package twin; a stamped app keeps every baseline out, runs only the renames after the upgrade with its rows intact, and an edited stamped copy wins.
- **Infrastructure tables lose the `kit_` prefix.** New package migrations, one per feature, rename `kit_user_state` → `user_state`, `kit_account_deletions` → `account_deletions` (session-ui), `kit_entitlements` → `plan_entitlements`, `kit_permission_defaults` → `permission_defaults`, `kit_capability_overrides` → `capability_overrides` (access), and `kit_mcp_intents` → `mcp_intents`, `kit_mcp_registrations` → `mcp_registrations`, `kit_mcp_runs` → `mcp_runs` (mcp). Each rename runs only while the old table exists and the new one does not; with both names of any of its tables present, `migrate` refuses before renaming any of them, naming both, and merges nothing, so a database without transactional DDL is never left half renamed. Their order does not matter. An app's migration copy dated after its feature's rename, such as one kit:add stamped with a later day for a host that adopted its own tables, was written for the old names: once the rename has run, the kit's migrator undoes it just before that copy runs, up or down, and redoes it right after, on the migration's own connection. So a fresh database still ends with the new names, and rolling such a copy back and migrating it again works too. The baselines keep their released names and bytes, so a fresh install creates the old names and the renames move them. The kit reads and writes the new names. Indexes, keys and sequences keep the names they were created with. Not renamed: the domain tables (`kit_deliveries*`, `kit_finalizations`, `kit_finalize_confirmations`, `kit_notes*`, `kit_security_events`, `entitlements`, `complimentary_grants`, `workspaces`), which become app-owned in 0.19, and `kit_meta` and `kit_adoptions`.
  - **Tests.** `test:migrations`: three synthetic rows in each old table come through the rename column for column, a renamed table still numbers new rows, rolling back restores the old names and rows, and with both `kit_user_state` and `user_state` present `migrate` refuses and changes neither, and a conflict on a migration's second table refuses before its first is renamed, in `up()` and `down()`, with no transaction around them. Copies stamped after the renames run after them on a fresh database, and `migrate` still ends with every table under its new name only, on the default connection and under `--database`; rolling the last of them back drops its table under the new name, migrating it again recreates it, and rolling back every late copy of access, session-ui and mcp leaves no renamed table under either name.
- **The release notes name the features affected.** `bin/release-lineages.php` prints `Features affected: <features>` (and `New features:`) instead of the `kit:update` and `kit:add` lines.
- **The shared components load from the package.** `resources/js/components/Kit` (the `@kit/ui` barrel, `contract.ts`, `kitImports.js` and every component, 236 files) moves from core's stubs to `vendor/tey/kit/resources/js/components/Kit`, and the app resolves it through a Vite alias and tsconfig paths ([docs/kit-components.md](docs/kit-components.md)). `composer update tey/kit` updates them; nothing is copied into the app. Pages keep their imports (`@kit/ui` and `@/components/Kit/...`), so no page changes.
  Features affected: core
  - **The kit's own checks build through the alias.** The browser suite puts the package at `.kit/vendor/tey/kit` and aliases `@/components/Kit` to it, and the vue-tsc job resolves `@/components/Kit/*` and `@kit/ui` through the documented tsconfig paths into a `vendor/tey/kit` copy. `test:scaffold` checks that every folder the snippets name exists in the package and that each of the 809 kit imports in the scaffolded pages and the components resolves to a file (it fails on a page importing a component that isn't there).
  - **Measured on the starter** (this branch as `vendor/tey/kit`, its copied folder deleted, the aliases and `@source` added): `vite build` output is byte-identical to the build with the copied folder, `vue-tsc --noEmit` passes, and in dev `kitImports()` rewrites the dashboard's `@kit/ui` import into files under `/vendor/tey/kit/`. Without the `@source` line `app.css` drops from 130 KB to 65 KB.
  - **Not covered:** a consumer app other than the starter, and a production deploy.

### Removed

- **The lifecycle tooling.** The commands `kit:install`, `kit:add`, `kit:adopt`, `kit:update`, `kit:remove`, `kit:status`, `kit:list` and `kit:foundation`, and `KitServiceProvider` no longer builds a blueprint or registers a tey/mod scaffold on boot. Removed classes:
  - `Tey\Kit\Lineages`, `Tey\Kit\Lifecycle`, `Tey\Kit\LifecycleHost`, `Tey\Kit\CatalogHost`, `Tey\Kit\HostRequirements`, `Tey\Kit\HostCase`, `Tey\Kit\FeatureSwitch`
  - `Tey\Kit\Console\InstallCommand`, `AddCommand`, `AdoptCommand`, `LifecycleCommand`, `RemoveCommand`, `StatusCommand`, `ListCommand`, `FoundationCommand`, and the `Tey\Kit\Console\FailsClosed` trait
  - `Tey\Kit\Features\DiscoveryCache`
  - `Tey\Kit\Console\DetachCommand` (`kit:detach`): the 0.17.8 one-off reads the install records 0.18 no longer reads. Run it on 0.17.8, before upgrading.
- Also removed: `FeaturesServiceProvider::adopted()`, `discover()` and `carried()`; `KitServiceProvider::FOUNDATION_LAYOUT`; kit:install's stubs (`resources/install`); the `kit.host.vite_global_types` config key, and the `kit.app_id`, `kit.release`, `kit.scaffold_features` and `kit-lifecycle.*` settings, which nothing reads. `Blueprint` and `Catalog` stay, for the catalog: `Blueprint` validates feature manifests itself, and `ThemeAdvisory::themeStylesheets()` reads the theme for `kit:brand`. The kit still uses tey/mod's layout and discovery.
- Checks for the tooling: `test:install`, `test:adopt`, `test:adopt-fresh`, `test:adopt-in-place`, `test:add-refused`, `test:plan-steps`, `test:remove-feature`, `test:status`, `test:starter-case`, `test:lifecycle`, `test:layout`, `test:host-contract`, and `test:detach` with `kit:detach`. `test:scaffold` no longer runs the `kit:foundation` check (`tests/ScaffoldCheck.php`); it runs kit:scaffold's. The checks that covered runtime behaviour beside the tooling keep those assertions.

### Upgrading

1. **On 0.17.8, run `php artisan kit:detach`** and commit `config/kit.php`: it writes `kit.features` and the adopt flags from your install record. Without `kit.features`, 0.18 registers no feature.
2. **Bump** `tey/kit` to 0.18 and run `composer update`.
3. **Run `php artisan migrate`.** It runs the three renames and nothing else. If it refuses because both names of a table exist, keep the one that holds your data, drop or rename the other, and migrate again.
4. **Delete what `kit:detach` listed.** Keep any migration copy under `database/migrations/kit/` you edited, and every stamped copy (`<date>_<order>_<name>.php`, written for a host that adopted its own workspaces table): the package skips each migration you have a copy of, under any stamp, and your copies carry the names your migrations table recorded. Deleting a stamped copy would let the package's file of that migration run again under its own name.
5. **Remove `kit:status` and `kit:update` from CI and deploy scripts.** `kit:cache` and `kit:clear` may stay.
6. Update any query or migration of your own that names a renamed table.

**The shared components (#960).** Once per app, after `composer update tey/kit`:

1. **Add the aliases.** In `vite.config.ts`:

   ```ts
   import { kitImports } from './vendor/tey/kit/resources/js/components/Kit/kitImports.js';

   const kitComponents = decodeURIComponent(new URL('./vendor/tey/kit/resources/js/components/Kit', import.meta.url).pathname);
   // resolve.alias
   '@/components/Kit': kitComponents,
   '@kit/ui': `${kitComponents}/index.ts`,
   ```

   A `server.warmup` entry for `./resources/js/components/Kit/index.ts` becomes `./vendor/tey/kit/resources/js/components/Kit/index.ts`. In `tsconfig.json`, `compilerOptions.paths`:

   ```json
   "@/components/Kit": ["./vendor/tey/kit/resources/js/components/Kit/index.ts"],
   "@/components/Kit/*": ["./vendor/tey/kit/resources/js/components/Kit/*"],
   "@kit/ui": ["./vendor/tey/kit/resources/js/components/Kit/index.ts"]
   ```

2. **Let Tailwind scan the package.** In `resources/css/app.css`, beside your other `@source` lines: `@source '../../vendor/tey/kit/resources/js/components/Kit';`. Tailwind skips the git-ignored `vendor/` otherwise, and every class only a kit component uses goes missing.
3. **Delete the copied folder:** `git rm -r resources/js/components/Kit`. An edit you made there is lost: compare first (`git diff` against the package's copy), and move a real change into your own component behind your own `@kit/ui` module (README, "Use your own components").
4. **Build:** `npm run build`, `npx vue-tsc --noEmit`, then `npm run dev` and load a page.

An app that installs `tey/kit` from a Composer path repository (a symlink) also sets `resolve.preserveSymlinks: true`, or Vite fails with `Failed to resolve import source "reka-ui"`.

## v0.17.8

No lineage pin changed: `composer update` is enough.

No lineage pin changed: `composer update` is enough.

### Added

- **`php artisan kit:detach`, the one-off before 0.18 (#959).** 0.18 reads the features only from `kit.features` and retires the installed records. Run `kit:detach` once, on a branch, before moving to 0.18. It deletes nothing.
  Features affected: none
  - **config/kit.php.** It writes `'features' => [...]`, in catalog order: what the app boots from its records today, read the way the composition root reads them (`FeaturesServiceProvider::discover()`), so session-ui's carried workspace-ui and implied shell are listed. When the workspaces lineage recorded adopted host tables, `env('KIT_WORKSPACES_ADOPT')` and `env('KIT_ACCESS_ADOPT')` become `env('KIT_WORKSPACES_ADOPT', true)` and `env('KIT_ACCESS_ADOPT', true)`: a variable set in an environment still wins, as it does over the record today. Each edit is an anchored replacement; the rest of the file stays byte for byte. With no config/kit.php, the kit-config stub is published first.
  - **Refusals.** A `kit.features` list that boots other features than the records is printed beside the records' list, and nothing is written (exit 1); `--force` writes the records' list. A list that boots the same features (session-ui without shell) is made explicit without `--force`. An entry that is not a literal list or null, an unreadable record, an unfinished update or no app id exits 1 with the reason, writing nothing. `--dry-run` prints and writes nothing.
  - **Reports.** Each file the records list, per lineage: `unchanged`, `edited`, `kept` (kit:update keep, or kit:adopt's edited files) or `missing`. A file handed back with `kit:update claim` is owned again at its claimed bytes, so it reads `unchanged` until edited. Each copy under `database/migrations/kit/<feature>/`: `identical` to the kit's stub of the same name, rendered as kit:add rendered it (an adopting host's stamped copy is compared under its catalog name), or `edited`. `--json` prints the whole report.
  - **Deletion checklist.** `.mod-maintenance/`, the `kit:install` files (`app/Kit/KitHost.php`, `app/Kit/operations.php`, `config/kit-lifecycle.php`, `config/kit-executor.json`, `app/Providers/KitHostServiceProvider.php`) and its `bootstrap/providers.php` line, the `.gitignore` lines for `.mod-maintenance`, and the identical migration copies. It also lists each `kit:status`, `kit:update` and `kit:cache` in `.github/workflows`, `composer.json`'s scripts and the usual deploy files (Envoy, Deployer, Docker, Fly, Nixpacks, Procfile, Render, Vapor, GitLab, Bitbucket and CircleCI configs, `scripts/`, `Makefile`).
  - **Upgrading.** `kit:detach` prepares an app for 0.18 and changes nothing at runtime: the written list and flags are what the app already boots. Commit the config/kit.php it writes; delete the checklist's files only when you move to 0.18.
  - **Tests.** `test:detach`: synthetic hosts with real installed records. An adopting host whose session-ui still owns a workspace page: the written features and flags equal `FeaturesServiceProvider`'s live and cached answer (workspace-ui carried, both flags on); the published file differs from the stub only in its features entry and the two adopt defaults; the statuses (kept, missing, edited, unchanged, and a claimed file); identical and edited stamped migrations; the checklist and references; a second run changes nothing; a corrupt record, a record that is not JSON and no app id each exit 1 and write nothing. A host with no adopted tables and no carry: an app's own config/kit.php whose list differs is refused with both lists, `--force --dry-run` writes nothing, `--force` changes only the list; a list that boots the same features is completed without `--force`; a computed entry is never rewritten.

## v0.17.7

No lineage pin changed: `composer update` is enough.

### Fixed

- **kit:cache hits after a build image is extracted (Laravel Cloud).** `bootstrap/cache/kit-features.php` missed on every request on a host that runs `optimize` in its build and then extracts or copies the image, so `FeaturesServiceProvider::register()` read the installed record live: 73 ms per request instead of about 0.3 ms. Extraction keeps every file's mtime, size and contents but gives it a new ctime (31 to 38 s after the cache was written, on the adopter's host), and can give it a new inode; the fingerprint held both. It now holds neither: the kit's sources and `vendor/composer/installed.json` are fingerprinted by link, size, mtime and mode, the app root and its parents by link, directory and mode (no device or inode), and every entry of the `.mod-maintenance` tree by link, size, mtime, mode and name. The files the live read takes bytes from (each installed record, the 0.8 record and `owner.json`) also get an xxh128 hash of their contents on every request, so a same-size rewrite that keeps its mtime, which ctime used to catch, still misses. Journals and the lock are not hashed. `kit:cache` waits out mtimes only. `register()` now looks up the cache once, not twice (the adoption flags and the features share the entry). The cache format is version 5, so a cache written by an earlier release misses once, until the next `optimize`. No public signature changed.
  - **Numbers.** A synthetic host on a Linux VM, 1,000 runs, 3 rounds: 3 installed records of about 750 KB each (a core record's size), `owner.json`, 3 journals and a lock. One fingerprint takes 0.52 to 0.82 ms here, against 0.05 to 0.09 ms for v0.17.6's, which never hit after an extraction. Hashing the records is almost all of it. A cached `register()` takes one fingerprint, where it used to take two, and stays far below the live read (73 ms on the adopter's host). Not measured on Laravel Cloud.
  - **Tests.** `test:adopt-fresh`: after `kit:cache`, the app root is replaced by a new directory and every fingerprinted file (15) by a copy with the same mtime, size, mode and contents and a new inode and ctime, as an image extraction does; the cache still hits with the same answers, and `register()` reads no record file. Fails on v0.17.6. A cached `register()` hashes each installed record and `owner.json` once, and never a journal or the lock. Fails with two lookups, or with every file hashed. A same-size rewrite of a record that keeps its mtime misses, and restoring its bytes and mtime hits again. Fails without the per-request hash. The existing cache checks pass, with the session-ui `feature.json` change now made by a new mtime (a `touch` that only changed ctime is no longer a change).

## v0.17.6

No lineage pin changed: `composer update` is enough.

### Changed

- **Capabilities are defined in Pennant when Pennant is first used, not on every request (#949).** `AccessProvider::boot()` built the Registry, resolved Pennant's manager and defined every workspace capability on every request, then repeated the pass once every provider had booted, including on `/up`, which never checks a capability. Capabilities are now defined when Pennant's `FeatureManager` is first resolved, and again once every provider has booted only if it was resolved before then, so a capability declared in an app provider's `register()` or `boot()` is still defined, an app's own `Feature::define` is still kept (#943), and a capability checked before boot is still off. `SessionUiProvider` also no longer builds the Registry at boot when config is cached; it only needs it to set uncached Concierge defaults.
  - **Numbers.** Starter on this release (all features adopted, 3 workspace capabilities), production, `optimize`, opcache on, `php -S`, `/up`, median of 30 requests in each of 3 rounds: `AccessProvider`'s boot and booted work went from 0.33 ms to 0.005 ms, and Pennant's manager is no longer resolved. Before, the Registry build was about 0.25 ms of that 0.33 ms. With `mcp` adopted, `McpProvider` still builds the Registry at boot for Passport's token scopes (`Passport::tokensCan` is static), so the net saving on this host is about 0.08 ms per request. Without `mcp`, `/up` builds no Registry. We did not reproduce the adopter's 9.8 ms under PHP-FPM, and 404s still build the Registry, because the kit's error page comes from it.
  - **Tests.** `test:capability-lazy`: after `optimize` (route and config caches), `/up` through the HTTP kernel resolves no Pennant manager, with and without `mcp`, and builds no Registry without `mcp`. The first use of Pennant after boot defines the kit's capabilities and those a host declares in `register()` and `boot()`. With Pennant first used during boot, a host's own definition is kept. A capability checked in a host's `register()`, before boot, is off, and every declared capability is defined once booted. Fails without the change (Pennant resolved on `/up`).

## v0.17.5

No lineage pin changed: `composer update` is enough.

### Fixed

- **`kit:brand:migrate` reads the brand in a published `config/kit.php` (#943).** An app that set its brand in `config/kit.php` (`'brand' => [...]`) rather than in `KIT_BRAND_*` values got "No KIT_BRAND_* values are set. Nothing written", and 0.17 then ignored that `kit.brand` (logged only). A key with no `KIT_BRAND_*` variable now takes its value from that file's `brand` array, which is what `kit.brand` merged to before 0.17. It is written to `config/brand.php` when it differs from the kit's default, and an invalid colour, or an invalid `icon_colours` or `icon_padding`, is flagged and written as null, so the next boot does not refuse it (`BrandConfig::valid()`, new on the final class, is the check). A key with a variable still comes from env, including one set only in the process environment (a cached config's `kit.brand_env` is the snapshot from the build) and one set to a literal `null`, and one `config/brand.php` already sets is still kept. The command says the `brand` array can be deleted, even when every key in it is the kit's default and nothing is written from it. It also says, every run, that it reads only the environment it runs in, so a value set only in another one (production's) must be copied by hand. A `config/kit.php` that cannot be read fails the command (exit 1), with nothing written.
  - **Tests.** `test:brand-config`: a pre-0.17 `config/kit.php` brand with a key at its default, an empty one, a mixed-case colour, an invalid colour, a nested `mail.button`, a key that also has a `KIT_BRAND_*` variable, an invalid `icon_colours`, a `copyright => false`, and `KIT_BRAND_LEGAL_NAME` and `KIT_BRAND_POSTAL_ADDRESS=null` set only in the process after the config loaded. Migrate writes the changed keys (the colour normalised, the invalid colour and icon choice as null with a FLAGGED line, `false` kept), takes the env keys from env, the process-only one included, lists only the env line to delete, and names the `brand` array and the other environments. The app then boots in local from `config/brand.php`. With nothing to migrate it still names other environments, and a `brand` array of only defaults is still named for deletion, and a `config/kit.php` that throws fails with nothing written. Fails without the fix.
- **A capability the app re-defines in its own `boot()` keeps that definition (#943).** Since v0.15.1, `AccessProvider` defined every declared capability again once every provider had booted, so a capability declared in an app provider's `boot()` was defined. That pass also replaced a definition the app had made itself, for example a Pennant feature that follows the workspace's own features, with the `kit.capabilities` default, so the capability, and the MCP tools behind it, silently went off. Both passes now define only a capability that is not defined yet. A capability declared in `boot()` and never defined by the app is still defined, as before.
  - **Tests.** `test:capability-declared`: a host provider declares `workspace.followed` in `register()` and defines it on in `boot()`, with no `kit.capabilities` entry. It resolves on. Fails without the fix (off, the kit default).
- **No per-user state outlives a request in a long-lived worker (#941).** Two values about one person were kept in static properties, which Octane keeps from one request to the next:
  - **Onboarding's person and workspace.** The Dashboard, Welcome and WelcomeSkip controllers set them with `Onboarding::context()` and nothing reset them, so code that read `Onboarding::workspaceId()` without calling `context()` first got the previous request's workspace. They are now held by a scoped binding of `Onboarding` (session-ui registers it), which Octane and the queue worker forget between requests and jobs. Until `context()` runs, `workspaceId()` is null. Fails closed: without the binding, `Onboarding` refuses (`LogicException`) rather than asking its steps about nobody.
  - **SecurityLog's first-password flag.** It was set on `eloquent.updating` by user id and cleared only by `PasswordReset` or `PasswordUpdatedViaController`. A first password set without either event left it in the worker, so that user's next real change was logged as `password_set` and the security mail was skipped. The flag is now kept on the model instance the password was saved on (a `WeakMap`) and is read from the instance the event carries, so it goes with that model. Fails closed: when the flag is missing, the change is logged as `password_changed` and mailed.

  No public signature changed. PHP-FPM was never affected. Not changed: Deliver's `SentMessages` singleton, which the issue notes as lower risk (its map grows if a message is recorded and never pulled).
  - **Upgrading.** A host that sets an account's first password and then dispatches `PasswordReset` or `PasswordUpdatedViaController` with a model fetched again, not the one it saved, now gets "Password changed" and the mail. Dispatch the event with the model you saved, as Fortify does, or mark the account with `SecurityLog::awaitFirstPassword()` before the password is set. Nothing else to do. Only `src/`, docs, tests and the changelog changed, so nothing to re-pin.
  - A real password change also clears a first-password mark left on the same model object by an earlier save that dispatched no password event, so reusing one model can't turn a change into a silent `password_set`.
  - **Tests.** Each check runs two requests in one process and forgets scoped instances between them, as Octane does. `test:dashboard`: after a dashboard request sets the onboarding context, the next request's `Onboarding::workspaceId()` is null. `test:security-mail`: one request sets an account's first password with no password event, and the next request's real change, made on its own model of the user, is logged as `password_changed` and mailed. Both fail against v0.17.4.

### Upgrading

- **Brand (from before 0.17).** If your brand was set in a published `config/kit.php` rather than `KIT_BRAND_*` values, run `php artisan kit:brand:migrate` (with `--force` if you already have a `config/brand.php`), check the written keys, then delete the `brand` array from `config/kit.php`. `kit:brand:migrate` reads only the environment it runs in: copy any brand value set only in another environment (production's environment, CI or deploy settings) into `config/brand.php` by hand. docs/upgrading-brand-config.md, which the 0.17.0 Upgrading note links, now says the same (released notes stay as released).
- **Capabilities.** Nothing to do. An app that worked around the reset by re-defining its capabilities in its own `$this->app->booted()` callback can keep it, or move the definition back into its provider's `boot()`.
- A patch: no public signature changed (`BrandConfig::valid()` is additive), and only `src/`, tests and docs changed, so nothing to re-pin.

## v0.17.4

No lineage pin changed: `composer update` is enough.

### Fixed

- **`kit:cache` now hits in production.** v0.17.3's fingerprint included the modified and changed times of the app root and every parent directory. Those change whenever anything in them does (a log, a session file, the home directory), so most requests missed the cache and read the installed record live again (68 ms instead of 1.5 ms, measured under PHP-FPM; 25 of 40 requests missed right after a fresh `kit:cache`). The root and its parents are now fingerprinted by identity only (a link or not, device, inode and mode), which is all the live read checks of them. The `.mod-maintenance` tree, the records and the kit's own files keep their full fingerprint. The cache format version is bumped, so a v0.17.3 cache file is a miss until `optimize` (or `kit:cache`) runs again.
  - **Tests.** `test:adopt-fresh`: a new file in the app root and a touched parent directory still hit the cache. The check fails against v0.17.3.
- **The kit's mails set Laravel's `actionUrl`.** Kit mails (verify email, password reset, invitations, security notices) build their button with `FluentMailMessage::button()`, which left `MailMessage::$actionText` and `$actionUrl` empty. Anything that asks a notification for its link (a test reading `actionUrl`, a channel or a log) got nothing. The first filled `button()` now sets both, as `action()` does. Later buttons and plain-link (`secondary`) ones don't replace it, and an `action()` set earlier is kept. The rendered mail is unchanged.
  - **Tests.** `test:mail`: the first filled button is the action, later ones don't replace it, and a secondary link isn't the action.

## v0.17.3

No lineage pin changed: `composer update` is enough.

### Fixed

- **The composition root no longer reads the installed lineage record on every request (#939).** `FeaturesServiceProvider` read and verified every `.mod-maintenance/installed` record on each request: once in `register()` for the kit's `adopt` flags, and twice more (register and boot) to find the adopted features when `kit.features` is unset. `php artisan optimize` now runs `kit:cache`, which stores those answers per app id in `bootstrap/cache/kit-features.php`, and `optimize:clear` runs `kit:clear`, which removes it. Measured in the starter (`APP_ENV=production`, `optimize` run, opcache on, `php -S` loop, median of 30 requests to `/up`):

  | `register()` + `boot()` | before | after |
  | --- | --- | --- |
  | `kit.features` set (the starter's default) | 62.0 ms + 0.1 ms | 0.4 ms + 0.1 ms |
  | `kit.features` unset (features read from the lineages) | 149.9 ms + 88.3 ms | 0.5 ms + 0.1 ms |
  | `kit.features` unset, no `optimize` run | 149.9 ms + 88.3 ms | 151.2 ms + 0.1 ms (boot reuses register's read) |

  Everything else in `register()` (brand, gretel, the feature providers, the bindings, `Event::listen`) measured under 0.1 ms each, so it is unchanged: no provider was made deferred.
  - **Fails closed.** Each entry keeps a fingerprint (name, inode, size, mtime, ctime) of everything the live read checks or reads, and of the kit files the answers come from (the catalog, `Lineages`, the composition root, session-ui's `feature.json`, the kit's composer.json) and of the host's `vendor/composer/installed.json`. What the live read covers: the checkout root and each parent (it refuses a linked one), and the whole `.mod-maintenance` tree, walked recursively. That includes `owner.json`, the records and the 0.8 record, and any other entry, since the live read refuses a linked, special or case-colliding one anywhere in the tree. It is re-taken with a few `lstat` calls per request, and no file is opened. Any change (kit:add, kit:update, kit:remove, a hand edit, a `composer install` or `update`) misses, and the request reads the record live, with its verification and errors, exactly as before. A missing, unreadable or older-format cache file is a miss, and so is an entry not in its exact shape (lists of strings, a bool, a null `tables` kept as null). When the record does not verify, `kit:cache` writes nothing and exits 1, so `optimize` fails and the deploy sees it. Around its read it takes a before and an after state: the lstat fingerprint plus a hash of every fingerprinted file's contents. It takes the after state only once the clock has passed every fingerprinted file's ctime, stores it, and reads again when the two states differ. A write during the read changes the contents hash, even a same-second, same-size rewrite that keeps the lstat fingerprint. A write after the after state lands in a later second, so its ctime differs and requests miss. Contents are hashed only when the cache is built: requests check the lstat fingerprint alone. `kit.features`, `kit.app_id` and the `adopt` flags in config still win and are read on every request.
  - **Upgrading.** Nothing to do: deploys that run `php artisan optimize` get the cache. A deploy that runs only `config:cache` keeps the live read, and still saves boot's second read. A patch: additive, no public signature changed, and only `src/`, tests and the changelog changed, so nothing to re-pin.
  - **Tests.** `test:adopt-fresh` builds a real installed record. Without the cache, `register()` opens its files, which a recording `file://` wrapper sees. After `kit:cache`, it opens none and sets the same `adopt` flags, and the lineage features match the live answer. Any change to a record misses, and an unreadable record leaves the flags null, as without a cache. Restoring the record's bytes still misses until `kit:cache` runs again. `optimize`/`optimize:clear` run `kit:cache`/`kit:clear`, and `kit:clear` removes the file. A record changed during kit:cache's read is read again. A same-second, same-size rewrite during the read keeps the lstat fingerprint, and the contents hash still catches it, so the first read's answers are never published. A record that does not verify fails kit:cache with nothing written. Malformed entries miss. A changed session-ui `feature.json`, `installed.json` or `.mod-maintenance/owner.json` misses, and so does a new entry deeper in the `.mod-maintenance` tree. A cached null `tables` is kept, with no record file opened. Each check fails when its fix is reverted, and the no-files check fails when the cache lookup is disabled.

## v0.17.2

No lineage pin changed: `composer update` is enough.

### Added

- **Deliver: events for delivered, first opened and link revoked (#936).** Deliver already recorded each of these but dispatched no event, so an app mirroring delivery activity into its own feed had nothing to listen to. Three events join `DeliverySent`, `DeliveryCancelled` and `DeliveryBounced` in `Tey\Kit\Features\Deliver\Events`. Each carries the definition and the `DeliveryRecord` (its `subject_key` is the subject), fires exactly once, and is dispatched after commit (`DB::afterCommit`), so a listener never sees a rolled-back change.
  - `DeliveryDelivered`: once per address, on the first `delivered` that `recordEvent()` records, with the `DeliveryRecipient`. Never for a replayed webhook, a second `delivered`, or after a bounce or complaint. The status moves by a conditional update, so two webhooks at once dispatch one event.
  - `DeliveryOpened`: once per delivery, only when the conditional update sets `first_opened_at`. Its `recipient` is null, since the link is per delivery and names no address.
  - `DeliveryLinkRevoked`: whenever `token_revoked_at` is set, by Revoke link (`resent` false) or by a resend with `revokePrevious` (`resent` true; the event's delivery is the original), with `actorId`, who did it (null for a revoke by the kit).
  - `DeliverySent::resent()` says whether the sent delivery is a resend (`$delivery->resent_from_id`, now documented on the event).

  The events are documented in docs/deliver.md. A patch: additive, no public signature changed, and only `src/` and docs changed, so nothing to re-pin.
  - **Tests.** DeliverCheck: one `DeliveryDelivered` for a first `delivered`, held until the caller's transaction commits; none for the same webhook replayed, a second `delivered` (which still moves `last_event_at`) or a `delivered` after a bounce. One `DeliveryOpened` for two opens of the same link. One `DeliveryLinkRevoked` for Revoke link (the owner, not a resend), none for a resend of an already revoked link, and one for a resend with `revokePrevious` (the original, the admin, a resend). Revoking it again, by a resend or by Revoke link, dispatches nothing. Every listener records transaction level 0, and `DeliverySent::resent()` is false for a send and true for a resend. Each check fails when its dispatch is moved inside the transaction, dropped, or made unconditional.

## v0.17.1

No lineage pin changed: `composer update` is enough.

### Fixed

- **`.agents/setup` never creates a hooks folder outside the checkout.** A configured `core.hooksPath` is resolved (the nearest existing parent, realpath-ed) and checked before anything is created; one outside the checkout or git dir is left alone. Development tooling only.
  - **Tests.** `test:agents-setup` (`tests/AgentsSetupHookCheck.php`) runs the block in throwaway repositories: no hooksPath, an inside path created, an absolute, `../` and `missing/../..` outside path and a dangling symlink each falling back with nothing created, an existing hook chained, and the trailer filter (bot lines gone, people kept, idempotent). Fails on the previous block.

### Added

- **`.agents/setup` for cloud agents.** A fresh checkout gets PHP 8.5 with CI's extensions, Composer, PostgreSQL (the `kit` role and `kit_adopt_check` database the PostgreSQL checks use, a password-only superuser as in CI), Node 24, `composer update`, the browser and typecheck `npm ci`, and Playwright Chromium. It also installs a repo-local commit-msg hook that strips AI attribution trailers. Development tooling only; nothing a host installs changes.
- **Release notes name the lineages to update.** `php bin/release-lineages.php [<from-ref> [<to-ref>]]` compares the feature pins in `src/Catalog.php` between two refs (by default the newest `vX.Y.Z` tag before HEAD, and HEAD) and prints the line for the release notes: ``Run `php artisan kit:update` for: core, shell``, or that no pin changed (`composer update` is enough). A feature new at the later ref gets a `kit:add` line instead. docs/releasing.md makes it part of the release step (#918). Release tooling only: no stub, pin or public API changed.
  - **Tests.** `test:release-lineages` (`tests/ReleaseLineagesCheck.php`): unchanged, one changed and several changed pins (named in catalog order, unchanged ones left out), a new feature, a catalog with no pins refused, and the command on a made-up repository (default base, a tag on HEAD itself skipped, two named refs, an unknown ref failing).
- **`kit:brand`: a full-colour mode for a multi-colour mark.** `'icon_colours' => 'full'` in `config/brand.php` keeps the mark's own fills and strokes in `favicon.svg`, `favicon.ico`, `apple-touch-icon.png`, `mail-mark.png` and `og-image.png`, instead of repainting it white on the accent (which turned a multi-colour mark into a blank tile, a flat mail mark and a solid social image) (#931). Only `currentColor` still takes the one colour. Two optional keys set the favicon and touch-icon tile: `icon_padding`, the space on each side as a fraction of the tile (0 up to 0.5; unset is the usual 14/64), and `icon_background`, a `#rgb` or `#rrggbb` (unset is the accent; `none` leaves the favicons transparent, and the touch icon keeps the accent, as iOS shows transparency as black). All three are config-only and validated as they resolve, like the colours: a bad value throws in local and testing and takes the default, logged, anywhere else. The default, `mono`, renders every file byte for byte as before. No pin changes: `resources/stubs/brand.php` lists the three keys but is not a catalog stub. A patch: no public signature changed.
  - **Tests.** BrandAssetsCheck: a two-colour mark (one fill an attribute, one a style). In mono, the SVG sources of all five files equal the ones drawn before this change, and mono set or left out renders identical bytes. In full mode, both colours are in `favicon.svg` and sampled in the 48px ICO image, the touch icon, the mail mark and the social image, on the accent. Padding 0 brings the mark edge to edge, a background colour fills the tile, and `none` leaves the favicons transparent while the touch icon keeps the accent. Passes with Imagick and with `rsvg-convert`. BrandConfigCheck: valid values resolve (a padding of `0` as `0.0`, `#FFF` widened); a bad `icon_colours`, an out-of-range or string `icon_padding` and `icon_background => 'transparent'` throw in local, naming what each takes; in production they take the default, and `none` is refused for any key but `icon_background`. `kit:status` names what a bad icon key takes (`BrandConfig::takes()`, new on the final class) instead of calling it a colour; a bad colour reads as before.

## v0.17.0

A minor release (v0.17.0): it removes the `KIT_BRAND_*` env brand fallback and the dashboard welcome card, both deprecated since 0.15.

### Removed

- **The `KIT_BRAND_*` env fallback.** `config/brand.php` is the brand's only source: each key is its value there, else the kit's default. A `KIT_BRAND_*` variable still set is ignored, logged once at boot, and named by `kit:status` (`brand_env_ignored` in `--json`). `kit:brand:migrate` still writes `config/brand.php` from the values still set (run it before `config:cache`). A `kit.brand` value set anywhere else (a published pre-0.17 `config/kit.php`, or a config cache built before the upgrade) is ignored too, and logged once naming the key, so it is moved rather than silently lost. `kit:status` lists sources as `config` or `default`; `env (deprecated)` and `empty in env (theme)` are gone.
  - **Tests.** BrandConfigCheck: a stale `kit.brand` value takes the default and is logged once, while `config/brand.php` still wins. StatusCheck: `brand_env_ignored` appears in the no-adoption JSON too, and the 0.17 step finds `.env.production` and `phpunit.xml.ci`.
- **The dashboard welcome card.** The `welcome` prop on the dashboard Page, `WelcomeCardData` (and its TypeScript type), `WelcomeCardController` and the `me.welcome.dismiss` route are removed. An app that still sends `welcome` gets nothing rendered for it. Onboarding stays: `/welcome`, its steps and the dashboard checklist are unchanged.
  - **Tests.** HostBootCheck asserts `me.welcome.dismiss` is gone in auth-only and full adoption while `/welcome` stays. Browser (`dashboard.html?legacy`): a Page sent a `welcome` prop renders no `[data-welcome-card]`, checklist or Dismiss, light and dark, axe clean (it replaces the old card test, so the count and its floor stay at 315).

### Added

- **A 0.17 attention step (`HostRequirements::removedIn017`).** `kit:status` and `kit:update plan` name the host files that still use what 0.17 removed: `KIT_BRAND_` in any root-level `.env*` or `phpunit.xml*` file, `.github`, `bin/` and `tests`; `WelcomeCardData`, `WelcomeCardController` or `me.welcome.dismiss` in `app`, `routes` and `tests` (with session-ui). It is never blocking, and appears only when something is found.

### Upgrading

Both removals land together. Onboarding, `/welcome`, its steps and the checklist stay; only the standalone card goes.

- **Brand.** Before updating, run `php artisan kit:brand:migrate` (it needs the old values still set) and commit `config/brand.php`. Then grep `.github`, `.env.example`, `bin/` and `tests` for `KIT_BRAND_`, and move anything that sets one, and any `brand` key in a published `config/kit.php`, into `config/brand.php` (or a generated one in CI): a CI job or test that sets `KIT_BRAND_*` now changes nothing. Remove the variables from `.env` and your platform's environment. See [docs/upgrading-brand-config.md](docs/upgrading-brand-config.md).
- **Welcome card.** Delete any `WelcomeCardData`, `welcome` prop or `me.welcome.dismiss` use in the app; the 0.17 attention step names the files.
- Run `kit:update plan|apply` for `workspace-ui`, then `composer types:generate` so the app's generated types drop `WelcomeCardData`, then `php artisan kit:status`: no ignored `KIT_BRAND_*` variable and no 0.17 attention step should remain.
- Re-pins `workspace-ui` (`sha256:dd0ddbf0…24ae` → `sha256:74d1cd5e…863d`: pages/Workspace/Dashboard/Page.vue). `shell`, `session-ui` and every other lineage are unchanged by this release (after v0.16.16). `history.json`: only `current` changes.

## v0.16.16

### Fixed

- **Error page: one h1 outside the app shell.** A guest's error page (a 404 for an invitation link that matches no token, say) drew no heading outside the app shell: in the app shell `<Page>` draws the layout's title as the h1, but outside it `<Page>` draws none, and the PublicShell has no title of its own. The error page now draws its title as the h1 itself when it is outside the app shell and its shell draws none. The GuestShell tells the page whether it was given a title (and so already draws the h1), so a host that passes the error's title to the GuestShell still gets one h1, not two. In the app shell nothing changes. No public prop, slot or default changed.
  - **Tests.** Browser (`error.html?shell=public|guest|guest-titled|app`): exactly one h1, "Page not found", in the PublicShell, a GuestShell without and with the title, and the Workspace Layout. Fails on v0.16.15 (no h1 in the PublicShell). Floor 315 → 316.
  - Re-pins `shell` (`sha256:bbca60c7…ee00f` → `sha256:c0588ed4…55a2`: Workspace/Partials/GuestShell) and `workspace-ui` (`sha256:155ea22c…48f3` → `sha256:dd0ddbf0…24ae`: Workspace/Error/Page). Run `kit:update plan|apply` for `shell` and `workspace-ui`. A host that drew the error title as an h1 in its own layout as a stopgap can drop it. `history.json`: only `current` changes.

## v0.16.15

### Fixed

- **directUpload: a failed multipart `complete` aborts the upload.** A part that failed, or a cancel, sent the multipart upload to `abort`, but a `complete` request that was refused (a non-2xx answer) or threw on the network did not, so the incomplete multipart upload stayed on storage. Both now send `{ id }` to `abort` when the host gives one, then fail as before (`confirm` step for a refused answer, the original error for a thrown one). A successful complete never aborts. No public prop, signature or default changed.
  - **Tests.** `tests/js/direct-upload-multipart.test.mjs`: a 422 complete and a throwing complete each end with the abort call; a successful one sends none. Fails on v0.16.14.
  - Re-pins `core` (`sha256:231a22e3…da5a` → `sha256:c05cf9ee…3019`: Kit/Form/directUpload). Run `kit:update plan|apply` for `core`. `history.json`: only `current` changes.

## v0.16.14

### Fixed

- **Modal: the panel's opening focus is guarded against a late or closed modal.** ModalPanel's opening focus work ran on timers, frames and observers that could fire after the panel had started closing (its leave animation keeps it on the page), after content had mounted late, or with nothing tabbable in the modal. So a modal closed in the trap's own frames could pull focus back to a field of the leaving panel, a field that mounted after the trap had fired never got focus (it stayed on Close), and a modal with no field and no Close button left focus on the page. Every step now checks that the panel is still open and on the page first. Closing (Close, Cancel, Escape, Discard), unmounting, or any close Modal starts itself (a successful submit, `open` set to false, its exposed `close`) ends the opening window and removes its listeners. With no field yet, the panel waits up to five seconds for one and ends the wait on any key or pointer press. With nothing tabbable, the panel itself takes focus (`tabindex="-1"`, only then). No public prop, slot or default changed.
  - **Tests.** Browser (`?modal-focus`): late content (`&late=900`, after the trap) ends on the first field; nothing tabbable (`&nofield&noclose`) puts focus on the panel; Close pressed in the trap's frame during a 500ms leave (`&leave&closeontrap`) leaves focus off the earlier field and leaves no listeners. All three fail on v0.16.13. Floor 312 → 315.
  - Re-pins `core` (`sha256:f9792a2f…1403` → `sha256:231a22e3…da5a`: Kit/Overlay/ModalPanel, Kit/Overlay/Modal). Run `kit:update plan|apply` for `core`. `history.json`: only `current` changes.

## v0.16.13

### Fixed

- **Shell: the shell writes the document title itself, so Inertia's `<Head>` cannot leave an older page's title.** v0.16.12 set `document.title` in the page's flush, but Inertia's `<Head>` still rendered the title too. Its head manager collects every provider's head and writes it on a debounced timer, and one adopter's full browser suite still saw "Profile" after Back to Password (1 run in 123; the spec alone passed). On the client the Workspace Layout now writes `layout.documentTitle` into its own `<title data-kit-title>` (`Partials/documentTitle.ts`, new). The write happens in the page's flush, from the first render, and Inertia neither renders that element nor compares against it. `<Head :title>` now renders only on the server, for the first HTML; the first client head update removes that server title, and a host's static `<title>` goes too. `documentTitle` false (or a layout with no title) still leaves the title to the pages' own `<Head>`: the shell's element is removed then, and when the shell unmounts. The GuestShell is unchanged: guest pages render their own `<Head>` title, which wins over the shell's, and owning it there would briefly show the shell's title over theirs.
  - **Not reproduced.** In the browser harness, with the CPU throttled 6x, code-split (async) page resolution, a busy main thread and rapid Back/Forward, 50 rounds (200 moves) on v0.16.12 never left a stale title. So no write stack names the late writer; with Inertia rendering no title in the shell, any such write is ruled out at the source.
  - **Tests.** Browser (`forms.html?form=Password&shell&lazy`): ten rounds of a click, Back, Forward and Back under 6x CPU throttling (`KIT_TITLE_ROUNDS` for more). Every head write is recorded. At the moment the section turns current, and after Inertia's head timer, the title names that section, no write names another, and Inertia renders no `<title>` in the shell. `test:shell` checks the server-only `<Head>` and the shell's own title element. Floor 311 → 312.
  - Re-pins `shell` (`sha256:6b56e0a7…a240` → `sha256:bbca60c7…e00f`); adds `resources/js/pages/Workspace/Partials/documentTitle.ts` to the feature. `history.json`: only `current` changes.

## v0.16.12

### Fixed

- **Shell: the document title follows Back and Forward in the same render as the page.** The Workspace Layout's `<Head>` gives Inertia the page's `layout.documentTitle`, and Inertia writes the `<title>` on a timer after the page has rendered. So after every visit, and most visibly after Back (a history restore with no request), the heading, the current sidebar item and the address showed the new page while `document.title` still named the one left, for a moment. A browser test that reads the title as soon as the heading shows could land there, and failed either intermittently or every time, depending on timing. The kit's stubs did not change between v0.16.9 and v0.16.11 in this path: the race was there before. The Layout now also sets `document.title` in the same flush as the page, and on the first render (only while `documentTitle` is on, and never on the server), and `<Head>` then finds the title already equal. No public prop or slot changed.
  - **Tests.** Browser (`forms.html?form=Password&shell`, Account › Profile and Password inside the Workspace Layout and the Account `SettingsFrame` on the real `@inertiajs/vue3`): a click, Back and Forward, each read from a MutationObserver the moment the sidebar marks the section current, with the frame kept mounted and the title already the section's. It fails without the fix on the first visit. Floor 310 → 311.
  - Re-pins `shell` (`sha256:4a3a03a3…af9513` → `sha256:6b56e0a7…a240`). `history.json`: only `current` changes.

## v0.16.11

### Added

- **Finalize: an in-transaction hook on the subject, `FinalizesWithinTransaction`.** A subject model that implements `Tey\Kit\Features\Finalize\FinalizesWithinTransaction` gets `onFinalizing(string $flow, Finalization $finalization, Principal $principal, array $extras)` and `onUnfinalizing(string $flow, Finalization $finalization, Principal $principal)`, called inside the gate's finalize and un-finalize transactions, after the subject's row lock, the kit's own writes and the `lockColumn()` bump, and before the commit (on finalize, before the flow's extras `apply`). So an app can bump its own stale-write guard atomically with the finalization: before, `Finalized` and `Unfinalized` fire only after the commit, and a write carrying the old version could land in between. An exception in the hook rolls the whole operation back and neither event fires. A subject that does not implement it behaves exactly as before. Additive only: a new interface, no public signature changed and no method added to a non-final class. Documented in the `Flow` docblock.
  - **Tests.** `test:finalize`: the hook runs inside the transaction (an extras `apply` failing after it rolls its write back, with no finalization and no event); an exception in it rolls finalize and un-finalize back with no event; a write carrying the lock_version from before finalize (and before un-finalize) is rejected once the hook bumps it; it receives the flow, finalization, actor and extras; subjects without it run no hook. The tenant, ownership, grant and stale-write checks are unchanged.
  - No stub changed, so no feature is re-pinned and `history.json` is unchanged.

## v0.16.10

### Added

- **Workbench: keep my edits after a conflict, and turn off the kit's conflict alert** (#703). An app with its own Compare / Keep my edits flow no longer needs to know the conflict's error code. Additive only.
  - **`useWorkbench(key).keepMine(form)`** clears the form's conflict, keeps its values and puts the bar back to Unsaved changes, so Save is enabled and the re-save sends the kept values. On a `useForm()` it clears each conflict-coded error (`stale_write`, `stale_*`, `*conflict*`). On a `useSubmitForm()` it calls the form's new **`keepMine()`**, which clears `conflict` and its `_form` line and leaves other errors alone. Without a conflict both do nothing. Before, calling `form.clearErrors(<code>)` alone left Save blocked, because the Workbench's save state stayed `conflict`.
  - **`conflict-alert`** (`true` by default) on Workbench and WorkbenchActions: `false` drops only the kit's conflict alert, for a page that shows its own. The status still says "Changed elsewhere" and Save stays blocked until the conflict is resolved.
  - docs/workbench.md documents the stale-write flow: the conflict arrives, the person compares, then keeps theirs and re-saves, or reloads for the server's version.
  - **Tests.** `tests/js/submit-form.test.mjs`: `keepMine()` clears the conflict and its `_form` line, keeps the edits and other errors, unblocks Save and re-saves the kept values; it does nothing without a conflict. Browser (`?workbench-form=submit|inertia&own-alert`): with `conflict-alert` false only the page's alert shows, and `keepMine(form)` enables Save and the re-save sends the kept values, on both transports. The stale-write regression tests are unchanged.
  - Re-pins `core` (`sha256:9e719c61…c610a` → `sha256:f9792a2f…71403`). `history.json`: only `current` changes.

## v0.16.9

### Added

- **`kit-imagick`, a size-aware Imagick driver for Laravel's image API, is the kit's default image driver.** Registered with `Image::extend()` when the framework has the image API and ext-imagick is loaded. It becomes `images.default` while that is still the framework's `gd`; a host that chose another driver keeps it, and `kit.images.default` false (env `KIT_IMAGE_DEFAULT`) keeps gd. docs/images.md.
  - **Why.** The framework's Imagick driver decodes every image at full size first. This one reads the pipeline before the bytes, so a `DecodeAtLeast` step sets libjpeg's shrink-on-load hint (`jpeg:size`) before the read, and only a multi-frame image (an animated GIF) is coalesced. Peaks on a 63 MP JPEG: always coalescing, about 3.3 GB without the hint and about 0.9 GB with it; with the hint and the single-frame skip, 421 to 490 MB, with the same output bytes.
  - **Built in.** Orient, Scale (never enlarges), JPEG on white or PNG output, the `DecodeAtLeast` marker and `KeepTransparency` (an image with transparent pixels stays PNG when JPEG was asked for). Any other transformation or format goes to the framework's Imagick driver with the kit's markers removed; that needs `intervention/image` (suggested), and without it the driver throws `ImageException`.
  - **Options** (`kit.images`, every key read with a default): `memory_limit` (Imagick pixel-cache bytes, 256 MiB; null for Imagick's own; ImageMagick's limit is process-wide, so it is set for each `process()` and `dominantColor()` and the previous one is restored after), `strip_metadata` (true), `progressive` (null keeps the source's interlace; a `Progressive` step overrides it), `crop_to_ratio` (true: honour the `CropToRatio` transformation). `CropToRatio` and `DecodeAtLeast` refuse non-positive sizes (and a non-finite ratio) in their constructors.
  - **Caveat.** A handler registered with `transformUsing()` for this driver receives the raw `Imagick` object, not an Intervention image, and returns it. Handlers match by `instanceof`.
  - New final classes in `Tey\Kit\Media\Images`: `SizedImagickDriver`, and `Transformations\DecodeAtLeast`, `KeepTransparency`, `Progressive`, `CropToRatio`. Additive: no public signature changed and no method added to a non-final class. No catalog stub changed, so no feature is re-pinned and `history.json` is unchanged.
  - **Tests.** `test:images` (new, in CI; CI now installs ext-imagick): the hint shrinks the decode, a single frame skips coalesce with the same bytes, an animated GIF is coalesced onto its canvas, transparency, every option, the refusal without intervention/image, and the default-driver rule. Small synthetic images only. It skips cleanly without ext-imagick or on a framework without the image API (the lowest-deps leg may).
## v0.16.8

### Fixed

- **Unset brand values are null, so `config()` defaults apply.** A brand key that resolves unset (null in config/brand.php, an empty `KIT_BRAND_*` value, or an empty string in a non-colour key of an older config/brand.php) is now left out of `kit.brand` instead of being written back as `""`: `config('kit.brand.accent')` is null and `config('kit.brand.accent', '#2f6b5e')` returns `'#2f6b5e'`. Before, a null accent resolved to `""`, so a fallback never applied and code drew black. This holds for every brand key (accent, the colours, the logos, wordmarks and the rest). kit:brand still draws a null accent in the theme's `--primary`, and the page head still uses the neutral default. `kit:brand:migrate --force` writes a kept `""` back as null. An empty colour in config/brand.php is still refused, as before. **Already-migrated apps need do nothing:** the normalising happens at boot, so a config/brand.php holding `''` or null works as is; re-run `php artisan config:cache` if you cache config. Code that tested `config('kit.brand.accent') === ''` for "use the theme" should test for null (or empty) instead. No feature resource changed, so nothing to re-pin.

## v0.16.7

### Fixed

- **ButtonGroup's `itemClass` no longer pads DropdownItem and DropdownLink rows twice.** It now lands on each row's own control (button, anchor or Inertia link), merged last so its padding replaces the control's `px-4 py-2` instead of adding to it; `item-class="gap-2 px-4 py-2"` gives the same row height as none. DropdownModalLink puts it on its ModalLink the same way. A caller's own `wrapper` slot on DropdownItem still takes it on the row. Re-pins core.

## v0.16.6

### Fixed

- **Date and time segments meet WCAG 2.2 target size.** Each typed segment of InputDate, InputDateRange, InputTime and InputTimeRange (reka-ui's `role="spinbutton"` parts) is now at least 24×24 CSS px (`min-h-6 min-w-6`, text centred), so axe's `target-size` passes in light and dark. The fields keep their `h-9` height and fit at 390px. Re-pins core.

## v0.16.5

### Added

- **`triggerClass` reaches ButtonGroup's menu trigger.** ActionBar now passes it to its ButtonGroups too (full and compact layouts), not only to the `fillAll` trigger, and ButtonGroup gains `triggerClass?: string`, added last to its trigger's classes (for example `-ml-px rounded-l-none`). `ButtonGroupProps` gains the optional prop.

### Changed

- **`menuTriggerLabel={null}` names the icon-only trigger "More actions"**, ButtonGroup's default, instead of "Actions". Unset and a string are unchanged.

## v0.16.4

### Added

- **ActionBar gains `menuTriggerLabel?: string | null`.** A menu-only group (no inline segment) shows "Actions ⌄"; unset keeps that, a string replaces the text, and `null` leaves the ⌄ alone, still named "Actions" for assistive tech. `ActionBarProps` gains the optional prop.

### Changed

- **The `fillAll` divider follows the outline token.** It is `border-outline`, with the pill setting `--kit-outline` the way the inverse FloatingToolbar does (the current colour, here the primary text, at 20%; it was a fixed 25%). `dividerClass` still overrides it.

## v0.16.3

### Added

- **ActionBar gains `triggerClass?: string`** (with `fillAll`). Its classes go last on the ⌄ menu-trigger segment, so they can set its padding, the chevron's size (`[&>svg]:size-5`) or a ring. `ActionBarProps` gains the optional prop.

### Fixed

- **`dividerClass` can drop the `fillAll` divider.** The default divider rule now has no specificity, so `dividerClass="border-r-0"` removes it (an adopter can draw the divider as the trigger's own inset ring instead). Unset, the divider is unchanged.

## v0.16.2

### Added

- **ActionBar gains `dividerClass?: string`** (with `fillAll`). Its classes colour the divider between the filled pill's segments in place of the default primary text at 25%; the divider stays 1px and the last segment draws none. Unset, nothing changes. `ActionBarProps` gains the optional prop.

## v0.16.1

### Fixed

- **ActionBar `fillAll` keeps ButtonGroup's segment labels and divider.** Its segments are semibold again (they were medium, so the pill was 4px narrower than a ButtonGroup), and a 1px divider sits between segments in the primary text colour at 25%, so it reads on the primary fill in light and dark. Disabled segments still dim. The default and `filled` paths are unchanged.

## v0.16.0

A minor release (v0.16.0): it renames two public components.

### Breaking

- **`ActionCard` and `SummaryCard` swap names** to match the apps they came from. `ActionCard` is now the plain panel (title, `#description`, `#actions`, default slot below), which was `SummaryCard`. `SummaryCard` is now the header-band card (muted header, `#icon`, `#actions`, `#body`, sticky `#footer`), which was `ActionCard`. Each card keeps its props, slots and look under its new name.

  | Before v0.16 | From v0.16 |
  | --- | --- |
  | `ActionCard` (header band) | `SummaryCard` |
  | `SummaryCard` (panel) | `ActionCard` |

### Upgrading

- Run `kit:update plan|apply` for `core`, then `php artisan kit:status`. A new attention step, **card names**, lists each `.vue` file under `resources/js` that still uses an old name, with the rename to make. It flags an `<ActionCard>` with `#icon`, `#body`, `#footer` or an `editUrl`, and a `<SummaryCard>` with `#description`. It is never blocking. A card that uses only `title` and the default slot can't be told apart, so check those by eye. Steps: [docs/cards.md › Upgrading to 0.16](docs/cards.md#upgrading-to-016).
- An app that already called the panel ActionCard keeps its markup.

### Added

- **The panel (`ActionCard`) gains `tone="danger"`, `align` and a `description` prop.** `align="top"` pins the actions top-right, and `center` stays the default. On a phone the actions stack under the text. `tone="danger"` gives a red edge and a red title and keeps the card background (no tint), so the description and the actions keep their contrast in light and dark. Slots that render nothing (an empty `#actions`, a false `v-if`) leave no wrapper.
- **`CardHeader` gains `actionsAlign`** (`center`, the default and the old layout, or `start`) **and `stackActions`** (actions on their own line below `sm`; off by default).
- **ActionBar and ButtonGroup gain `itemClass?: string`.** It is added to every menu row after the row's own classes, so an adopter can set its own row height. Destructive and disabled rows keep their look. ActionBar passes it to its menus. ButtonGroup provides it to the rows in its `#menu` (ActionMenuItems, DropdownItem, DropdownLink and the components built on them). `ActionBarProps` and `ButtonGroupProps` gain the optional prop.

- **ActionBar `fillAll`: one primary pill.** On a pill surface, `fill-all` makes the whole group the primary fill with the primary text, rounded-full. Every segment is `py-2`, the first `pl-3.5` and the rest `px-3`, and a disabled segment still dims. It is a new optional boolean, so `filled` keeps its type. Off a pill surface it does nothing, and the default pill padding is unchanged. `ActionBarProps` gains `fillAll?: boolean`.

### Changed

- **`KIT_BRAND_*` env values are now removed in 0.17, not 0.16.** They still work, deprecated, in this release. The deprecation log, `kit:status`, the `config/brand.php` that `kit:brand:migrate` writes, the published brand stub and the docs now say 0.17.
- **The deprecated `welcome` card and `WelcomeCardData` are now removed in 0.17, not 0.16.** They still work in this release. The notes in the dashboard view model, the data class, the workspace-ui Dashboard page and docs/dashboard.md now say 0.17. Re-pins `workspace-ui` (comment only): `sha256:996b8585…04db` → `sha256:155ea22c…48f3`.
- **A GET action with intent `panel` is a button, not a link.** `isNavigation` and `rendersAsLink` now treat `panel` like `dialog`: the action renders as a button that emits `@action` (or, with no listener, runs as an operation), even with a GET href. Before, it rendered as an anchor that navigated.

### Fixed

- **The header-band card (now `SummaryCard`) no longer renders an empty body.** With no default slot, or one that renders nothing, and no `#body`, it leaves out its CardBody, so there is no empty band or rule under the header.

New internal helpers: `Card/slotContent.ts` (`hasSlotContent`) and `Action/menuItemClass.ts`. Neither is exported from the barrel. Covered by `tests/js/card-names.test.mjs`, `tests/js/menu-item-class.test.mjs`, `tests/js/actionbar-fill-all.test.mjs` and new `test:status` cases (the old-name check). There are also five new browser checks. `?card-names`, light and dark, at 1280 and 390px, checks the panel's layout, the phone stack, empty slots and SummaryCard's empty body, and runs axe with colour contrast on the danger cards' title, description and buttons, quiet and filled. `?item-class` checks 48px rows with Cancel still red and the disabled row dimmed. `?fill-all`, light and dark, checks the filled pill's colour, radius and padding, disabled dimming on it, the unchanged default pill, and a panel-intent GET rendering as a button that emits. The browser floor goes from 299 to 304. core is re-pinned (see the PR body).

## v0.15.88

### Added

- **ActionBar `wrap`: an opt-in wrapping mode for a phone header.** With `wrap`, the bar never compacts into a More menu: every action stays visible and the row wraps onto as many rows as it needs. Without declared groups each action is its own button (only the first takes `primary`/`filled`); declared groups and their `menu` actions are kept as declared. Nothing is measured and the compact copy is not rendered in wrap mode. The default (no `wrap`) is unchanged. `wrap?: boolean` is added to `ActionBarProps`.
- **Menu icon defaults for common intents.** In a menu, an action with no `icon` now gets one by key, else by label: `reopen`/`re-open` → `lock-open`, `cancel`/`decline` → `x`, `merge` → `merge`, `delete`/`remove` → `trash`, `download` → `download`, and `edit` → `pencil` by label too (by key it already had it). An explicit `icon` always wins; inline segments keep only the `plus` default. `lock-open`, `x`, `merge` and `download` are new known icon names in `actionIcons`.
- **A dev-only warning for menus that mix icons.** In a dev build (`import.meta.env.DEV`), an ActionBar menu or a ButtonGroup menu whose rows mix items with and without an icon logs one `console.warn` per menu. Production builds never warn.

### Fixed

- **ActionBar menu rows without an icon line up with rows that have one.** A row with no icon, in a menu where another row has one, now keeps an icon-sized spacer, so the labels share one left edge. The destructive (red) style of a Cancel-type row is unchanged and now pinned by a test.

Covered by `tests/js/actionbar-wrap.test.mjs` and two new browser checks (`?wrap-bar`, light and dark, at 390px: all six actions visible on more than one row, no compact copy or More menu in wrap mode; in the default mode's More menu, Cancel is in the destructive colour and labels line up with and without an icon; no mixed-icons warning in the production build). The browser floor goes from 297 to 299. core re-pinned (see the PR body).

## v0.15.87

### Added

- **ActionBar `filled`: an opt-in filled primary segment on the outline path.** Before, the leading segment on the ButtonGroup (outline) path was only semibold; a host wanting the primary fill there styled it itself. With `filled` the leading segment of each group takes `bg-primary` with the primary foreground (and `bg-primary/90` on hover); it implies `primary`, so a pill surface fills it as before. Without it nothing changes: `primary` alone stays semibold on the outline. `ActionBarProps` gains the optional `filled`.
- **Two more action icons, `history` and `mail`.** `actionIcons` (and so `actionIconName`'s names) now covers them; an unknown name still renders no icon. The key-based fallback (`edit` → pencil, `payment` → credit card, in a menu) and `plus` for an Add, New or Create label were already in `actionIconName` and are now pinned by tests.

### Fixed

- **A disabled ButtonGroup segment reads as disabled, hover included.** A segment with the `disabled` attribute (an ActionBar segment blocked while another action runs) had no dimming of its own, and a server-disabled one (`aria-disabled`) lost its dimming on hover, where the group's hover opacity outranked it. ButtonGroup now dims both (opacity 50%, not-allowed cursor) at rest and on hover, on either appearance, including a filled leading segment; the action in flight (`aria-busy`) is left undimmed.
  - **API.** Additive only: one optional prop (`filled`) on ActionBar and `ActionBarProps`, two icon names. No public signature or prop type changed. `core` is re-pinned (`ActionBar.vue`, `ButtonGroup.vue`, `actionIcons.ts`, `contract.ts`).
  - **Tests.** `tests/js/actionbar-filled.test.mjs` (the prop, its default and both ButtonGroup layouts; the disabled rule; the icon names) and new `actionIconName` cases in `tests/js/actions.test.mjs`. Browser: `?filled-bar`, light and dark, reads computed styles: `primary` alone unfilled, `filled` on the primary token, disabled segments at 50% at rest and on hover.

## v0.15.86

### Fixed

- **Multipart uploads are joined at a staging key, never at the content-addressed key.** Before, the parts were joined at the final key under the default `full` signing, so another upload's complete for the same SHA-256 could replace the object after the re-hash (before or after the record was ready). Now `RequestMultipartUpload`, `CompleteMultipartUpload` and `AbortMultipartUpload` use a per-record staging key (`<dir>/.staging/<record id>`, `MultipartUploads::stagingKey()`). Complete re-hashes the staged object and only then places it on the final key. If an object is already there it is re-hashed and reused when it matches (an upload from before this release may have left unverified bytes there). Otherwise it is copied server-side with `CopyObject` and `If-None-Match: *`, so it never overwrites. The staged object is deleted afterwards. A mismatch deletes only the staged object; the final key is never touched. The multipart id stays set until the object is in place, so no ordinary confirm runs first. `content_type` takes the same path to its random key.
  - **Fallback.** A store without the new `ConditionalCopyStore`, and S3 objects over the 5 GiB `CopyObject` limit, get HEAD-then-copy, which can't rule out a write landing between the two.
  - **Prune.** `kit:uploads:prune` deletes a stale row's staging object after aborting its upload; a delete that fails keeps the row. It also aborts the upload of a ready row that still holds a multipart id (a replay's upload whose abort failed during complete) and clears the id; a failed abort keeps it and fails the run.
  - **Upgrading.** A multipart upload still in flight at deploy was started at the final key, so its complete is refused (`media.upload.incomplete`) and the client starts again; `AbortMultipartUpload` (and so the pruner) falls back to aborting at the final key, so such uploads are still cleaned up.
  - **API.** New `ConditionalCopyStore` interface, implemented by `S3MultipartStore` (final); `MultipartStore` is unchanged. New `MultipartUploads::stagingKey()` (final class). No column and no public signature changed; `ConfirmUpload` and the single PUT are unchanged. No catalog stub changed, so no feature is re-pinned.
  - **Tests.** `test:media-multipart`: other bytes for a ready key refused at staging with the ready object untouched, the same bytes reusing the existing object, an object that appears first never overwritten, same-size wrong bytes at the key refused by the re-hash, both copy paths, and the CopyObject call over a mocked client. `test:media-prune`: stale staging objects deleted, recent ones kept.

## v0.15.85

### Added

- **Opt-in `kit.media.signing` for direct uploads.** `full` (the default, env `KIT_UPLOADS_SIGNING`) is today's behaviour, byte-identical: the same tickets, signed options, keys, dedupe query and confirm. `content_type`, for a bucket or client that rejects the extra signed headers, signs only Content-Type on the presigned PUT, uses a random key (`<prefix>/<ulid>.<ext>`, the extension from the collection's rules), keeps the declared SHA-256 as advisory metadata only, and never dedupes by it (no lookup, no reuse of rows or objects). Read with a `config()` default, so a published config without it is unaffected; an unknown value is refused.
  - **Integrity, fail closed.** With no signed checksum, `ConfirmUpload` re-hashes the whole object as a stream before marking it ready, on any disk; a mismatch deletes the object and leaves the record pending (`media.upload.mismatch`). The record's key decides (a key not named after its SHA-256 is always re-hashed), so a setting changed between request and confirm can't skip it. That includes the POST fallback: the stored object is re-hashed after it is written. An unknown value is refused before any replay lookup. Cost: one full read per confirmed upload in this mode.
  - **With multipart.** Independent of `multipart.part_checksums`: a multipart upload under `content_type` gets a random key and no dedupe, part checksums follow their own setting, and `CompleteMultipartUpload` re-hashes, and `ConfirmUpload` re-hashes again at the ready transition (two full reads in this mode, so a replacement in between is caught). For R2 or MinIO, `content_type` plus `part_checksums: false` leaves integrity to the re-hash. docs/media.md › Signing.
  - New final `Tey\Kit\Media\UploadSigning`; `MediaRules` (final) gains `randomKey()`. Additive: no public signature changed and no method added to a non-final class (`RequestUpload` and `ConfirmUpload` change only inside `handle()`/`ticket()`). No catalog stub changed, so no feature is re-pinned.
  - **Tests.** `test:media-signing` (new, in CI).

## v0.15.84

### Added

- **Opt-in S3 multipart for large direct uploads.** Off by default. With the flag off, uploads behave exactly as before: the same tickets, the same request body and the same keys. `kit.media.multipart` (`enabled`, env `KIT_UPLOADS_MULTIPART`, default false; `threshold_bytes`, default 100 MiB, as configured; `part_bytes`, default 16 MiB and never under 5 MiB; `part_checksums`, default true) is read with `config()` defaults, so a published config without it is unaffected. A file over the threshold uses multipart only when all of these hold: the disk is an `AwsS3V3Adapter`, the client offered it (`direct.complete`), and the uploads table has the new column. Otherwise it is the single PUT, and other disks ignore the flag.
  - **New final operations:** `RequestMultipartUpload` (it runs `RequestUpload` unchanged, then turns an eligible PUT ticket into `MULTIPART`), `CompleteMultipartUpload` and `AbortMultipartUpload`. Supporting classes: `MultipartUploads`, the `MultipartStore` interface and `S3MultipartStore`. `UploadTicket` (final) gains optional `uploadId` and `parts`, serialised only on a `MULTIPART` ticket. `MediaUploads::addMultipart()` adds a nullable `multipart_upload_id`. `schema()` includes it, and an existing table needs one additive migration. `league/flysystem-aws-s3-v3` is suggested, not required.
  - **`ConfirmUpload` refuses a record with an open multipart upload** (`media.upload.multipart_pending`). Only `CompleteMultipartUpload` confirms it, after the re-hash, and it keeps the id until the re-hash has run. With the flag off the id is always null, so nothing changes.
  - **Integrity, fail closed.** S3 has no whole-object SHA-256 for multipart, only a composite. So complete always re-hashes the joined object as a stream and compares its size and SHA-256 with the declaration before `ConfirmUpload` marks it ready. Per-part signed SHA-256 adds a transit check, and `part_checksums: false` turns it off for R2 or MinIO. Dedupe and content-addressed keys are unchanged. The cost is one full read of the object per completed upload. Failures:
    - Bad or missing parts, ETags or checksums are refused before S3 is called (`media.upload.bad_parts`).
    - If S3 refuses the complete, the upload is aborted (`media.upload.incomplete`).
    - If the re-hash doesn't match, the object is deleted unless a ready record shares it (`media.upload.mismatch`).
  - **Client.** `directUpload.ts`: `DirectRoutes` gains optional `complete` and `abort`, `DirectTransport` an optional `putPart`, and `directUpload()` an optional `signal`. The request body gains `multipart: true` and later `part_sha256`, and only when `complete` is given. The complete body carries `file_name` like confirm does. Parts upload four at a time with up to three tries each. A missing ETag, a part that keeps failing, or a cancel aborts, and no complete is sent. New exports: `partSlices`, `PART_CONCURRENCY` and `PART_ATTEMPTS`. The bucket's CORS must expose `ETag`.
  - **Docs.** docs/media.md › Large files: S3 multipart has the host's `store`, `complete` and `abort` routes and the migration.
  - **`kit:uploads:prune` aborts stale multipart uploads.** It aborts a stale pending row's open multipart upload before it deletes the row, so S3 drops the parts. An abort that fails (S3 refuses, or the disk has no store) keeps the key's rows and object, is reported and fails the run. `--dry-run` reports the count, and a run with none prints exactly as before. `AbortMultipartUpload` keeps the row's `updated_at`, so an aborted row is still pruned in the same run.
  - **Tests.** `test:media-multipart` (new, in CI), `tests/js/direct-upload-multipart.test.mjs`, and `test:media-prune` (it now also covers the dry-run count, an abort that fails, aborting then pruning, a recent upload left open, and a disk with no store). No real S3, R2 or MinIO is exercised.
  - Additive: no public signature changed, and no method added to a non-final class. core re-pinned: `sha256:205bf582…e26a` → `sha256:cb785640…f04b` (over v0.15.83's). In `history.json` only the `current` block changed: `Kit/Form/directUpload.ts` re-hashed.

## v0.15.83

### Added

- **Direct uploads keep the browser's file name.** `directUpload` now sends the File's own name as `file_name` in the request body and in every confirm body (JSON and multipart). New final `Tey\Kit\Media\ClientFileName`: `ClientFileName::attach($upload, $owner, $collection, $clientName, $name = null)` runs `AttachUpload` with the name for that one upload, cleared in a `finally`, so it never carries into another attach, a queued job or another request. The name is sanitised on the server: only the last path segment is kept (`../../x.pdf` is `x.pdf`), control and format characters are removed, invalid UTF-8 is refused, it is capped at 200 bytes, and its extension is replaced with the storage key's. A missing or unusable name falls back to the generated one. It is stored in the new `client_file_name` custom property, and `MediaDelivery` serves the original under it (`Content-Disposition` with an RFC 6266 `filename*` and an ASCII `filename` fallback, proxied or redirected; conversions keep theirs). `ClientFileName::disposition()` gives the same header to a route of your own. The storage key, the MIME type and Spatie's `file_name` stay the server's: medialibrary finds the object by `file_name`, so it remains the key's last part. Additive: `AttachUpload::handle()` keeps its signature and gains no method. The confirm example in docs/media.md passes `file_name`. Covered by `test:media-uploads` (round trip, path traversal, a 500-character name, control and bidi characters, fallback, a host name winning, a throwing attach leaving no name set) and `test:media-delivery` (the download name for a document and an image, proxied and redirected, and a stored name sanitised again).
- **`UploadLimit::message($kilobytes)`: the size limit in binary units.** "Files can be up to 10 MiB" for 10240 KB, "Files can be up to 1.5 MiB" for 1536 KB. MiB is 1024² bytes, rounded down to one decimal place where needed, so it never promises more. The wording is the new `kit::ui.upload.limit` key (`:size`), overridden in `lang/vendor/kit/{locale}/ui.php` (documented in docs/media.md). Covered by `test:upload-limits` (10240 KB, 1536 KB, rounding down, the kit's own lang file, an override).
- core re-pinned (Kit/Form/directUpload.ts, Kit/Form/captureFiles.ts): `sha256:f93a66d9…ecb8` → `sha256:205bf582…e26a`; in `history.json` only the `current` block changed. Run `kit:update plan|apply` for `core`.

### Changed

- **Behaviour change: `RequestUpload`'s size refusal is in MiB.** It reads "Files can be up to 1.5 MiB." (`UploadLimit::message()`), not "The file may be at most 1536 KB.".
- **Behaviour change: BulkDrop's limit is in MiB.** The fallback hint and the size refusal use 1024² bytes: "Up to 10 MiB each" and "plan.pdf is over 10 MiB", where the same limit read "Up to 10.5 MB each" before. Covered by `tests/js/split-drop.test.mjs`.
- **Behaviour change: the default `name` from `ClientFileName::attach()`.** With no `$name`, the item's `name` is the client file name's stem, not the key's. `AttachUpload::run()` alone is unchanged.

## v0.15.82

### Added

- **`kit:uploads:prune` clears abandoned direct uploads.** It deletes upload rows still `pending` after `--older-than` hours (default `kit.media.prune_older_than`, 24), and their objects only when no other upload row (any status or scope) and no Media item over the key remain; otherwise the object stays and only the stale rows go. Ready rows are never pruned. `--dry-run` reports the rows, objects, bytes and sample keys and changes nothing; `--chunk` (500) sets the read size. Fail closed: a key whose references can't be checked (a missing table, a disk error) keeps its rows and object, is reported and fails the run. References are matched across scopes because content-addressed keys aren't unique to a tenant; with separate tenant databases objects are always kept. Opt-in scheduling with `kit.media.prune_schedule` (`true` for daily, or a cron expression), off by default. Documented in `docs/media.md`. Additive: a new command and config keys, no signature changed. Covered by the new `test:media-prune`.

## v0.15.81

### Changed

- **Settings › Email sending recommends sending from the workspace's domain itself, with a live preview of what mail will show.** Every behaviour change:
  - **Root-domain sending.** `WorkspaceMailIdentity::update()` (and the page's PUT) accepts a new input value `from_mode: 'root'`: mail goes from `<local>@<domain>` with no `send.` prefix, and the domain is created at the provider as typed (lowercased). It is **stored** as `from_mode: 'domain'` with the bare domain, so the stored modes stay `platform` and `domain`, `MailIdentityView::$from_mode` keeps its `'platform' | 'domain'` type, and no data migration is needed: a row's choice is read from its domain's prefix. `root` with a `send.` domain is refused on `domain` (it would read back as the subdomain). Until the domain is verified, mail keeps the platform address, as before.
  - **Existing `send.` setups are unchanged.** No row is migrated and no default flips: a stored `send.<domain>` row shows as the send. subdomain choice and stays on it until someone explicitly picks another; `from_mode: 'domain'` posted with a bare domain still stores `send.<domain>` (the server-side default is unchanged); a workspace with no row still defaults to the platform address.
  - **The page now recommends root.** The From address choices are "Your own domain (recommended)", "Platform address", and, under a new "Advanced" disclosure (open when the send. subdomain is the saved choice), "A send. subdomain of your domain". The Domain and Address name fields sit inline under the chosen radio, and the custom reply-to field is indented under its radio; the form is a single column with no `:span` grid. The Domain field's label is now "Domain" (was "Your domain").
  - **"Mail will show as"**: the From line and Replies-to, computed from the form as it is typed (`fromPreview`, `fromLine`). Below it, "Right now, mail goes from …" or "Until <domain> is verified, mail goes from …", from the server-resolved `effective_from` only, never the form. The domain section no longer repeats its own "Mail goes from" paragraph.
  - **DNS records are a list, not a table.** Each record shows what it is for (`recordKind`: DKIM, SPF, MX, Return path), its status badge, a Name row with the full name in its title (`fullRecordName`) and a copy button, and a Value row with a copy button.
  - **"Last checked"** is a human time in the viewer's timezone ("Today 4:37 PM", "Yesterday …", "Nov 3, …"), via `checkedAtLabel` and `useTimezone`; a stored timestamp without an offset is read as UTC. v0.15.75's refusal Alert stays above Check now.
  - **Known gap:** switching back to a domain the workspace created earlier creates it at the provider again (no per-workspace memory of provider domains).

### Added

- **`CopyButton` and the Email sending helpers in `@/components/Kit`.** `CopyButton` (`Kit/Action/CopyButton.vue`, `CopyButtonProps` in `contract.ts`) copies `value` and claims success only after the clipboard write resolves, spoken through a polite status; a refused clipboard shows the value read-only to copy by hand. `fromLine`, `fromPreview`, `recordKind`, `fullRecordName` and `checkedAtLabel` (`Kit/Data/mailSending.ts`, with the `MailDnsRecord` type) are plain functions over strings and Intl, covered by `tests/js/mail-sending.test.mjs`. A host whose own `@kit/ui` does not `export * from '@/components/Kit'` must now also export `CopyButton`, `checkedAtLabel`, `fromLine`, `fromPreview`, `fullRecordName`, `recordKind` and `useTimezone` (the README's list). Additive: no prop, event, export or signature removed or changed, and no method added to a class hosts extend.

  Run `kit:update plan|apply` for `core` and `settings`. Covered by `test:mail-identity` (root stores the bare domain; an existing send. row is not migrated and a bare domain posted as `domain` still gets send.; root refuses a send. domain; `effective_from` is the platform address until verified, then `<local>@<domain>`; a member's or stale root save changes nothing; switching root, send. subdomain and platform), `test:form-payloads` (the recorded root payload saves as `domain` with no send.), and the browser checks (the summary updating live, the Advanced disclosure, the DNS list with its copy buttons and full names, Last checked in the viewer's timezone); the browser floor goes up by four (to 295 after the BulkDrop merge). Re-pinned: core `sha256:c347355a…de5a` → `sha256:f93a66d9…ecb8` (over the BulkDrop re-pin), settings `sha256:cf0b8c90…d271` → `sha256:3f397272…d5be`; in `history.json` only the `current` block changed (`Kit/Action/CopyButton.vue` and `Kit/Data/mailSending.ts` added; `Kit/index.ts`, `Kit/contract.ts` and `Workspace/Settings/Email/Page.vue` re-hashed).

## v0.15.80

### Added

- **BulkDrop can leave out its size limit.** New optional `showLimit` prop (default `true`): with no `hint`, BulkDrop shows `sizeHint(maxBytes)` as before; with `:show-limit="false"` and no `hint`, no hint element is rendered at all. A given `hint` always shows. `BulkDropProps` in the contract gains `showLimit?: boolean`. Covered by `tests/js/bulk-drop-hint.test.mjs` and a new browser check (`?bulk-drop`, the `no-limit` and `own-hint` states: no hint element and no `aria-describedby`, or the given hint). The browser floor goes up by 1. core re-pinned: `sha256:76ab8d94…d482` → `sha256:c347355a…de5a`; in `history.json` only the `current` block changed.
- **`KIT_NOTES_MAX_KB` sets the notes attachment cap.** `kit.notes.media.max_kb` is now `env('KIT_NOTES_MAX_KB', 10240)`, so an app raises it from `.env` instead of copying the whole `kit.notes` block (the config merge is shallow). Default unchanged. Covered by `test:upload-limits`.
- **`UploadLimit::fake()` and `PreflightCommand::uploadShortfalls()`.** A seam for checks to read faked `upload_max_filesize` / `post_max_size` instead of PHP's (null restores the real ini), and the configured caps kit:preflight warns about, as a public method. kit:preflight's warning is unchanged: each configured cap above PHP's or medialibrary's limit, naming the setting and both values. `cap()`'s return value is unchanged. Covered by `test:upload-limits` (through the seam, with the real ini checked untouched).

## v0.15.79

### Added

- **Deliver: copy every real send with `CopiesSends`.** A new opt-in interface `Tey\Kit\Features\Deliver\CopiesSends` (`copyTo(mixed $subject): list<string>`), registered with `Delivery::define(…)->copySends(…)`. DeliveryDesk Bccs those addresses on every send now, resend and scheduled send, never on a test send or a preview, and records each as a recipient with the new role `copy`, so the history shows it. They are deduped case-insensitively against the To, Cc and Bcc entered and against each other; an empty or invalid address is skipped and a `copyTo()` that throws copies no one, so a send never fails on it. A definition without it is unchanged. Documented in `docs/deliver.md`. Additive: `Delivery` (final) gains `copySends()` and `copiesFor()`; no public signature changed. `DeliveryRecipientView::$role` and the `deliver.ts` `DeliveryRecipient` type now include `'copy'`. Run `kit:update plan|apply` for `core` (re-pinned: Kit/Deliver/deliver.ts); core `sha256:ef996aa6…50d1` → `sha256:20e29a9e…a566`, and in `history.json` only the `current` block changed. Covered by `test:deliver` (a test send and a preview carry no copy; a send, a resend and a scheduled send Bcc and record them; dedupe against To, Cc, Bcc and each other; invalid and empty skipped; a throwing hook still sends; a definition without it records no copy).

## v0.15.78

### Fixed

- **A delivery from an app that finalizes through its own model no longer reads "Sent without finalizing."** The delivery desk only read `kit_finalizations`, so a host that finalizes through its own model (a `finalized_at` column) recorded `finalization_id = null` on every real send and the history labelled each one "Sent without finalizing.". New, opt-in interface `Tey\Kit\Features\Deliver\ResolvesFinalization` (`finalizationRef(Model $subject): ?string`, a stable token for what is final now, such as the id and `finalized_at`), passed to a new `Delivery::finalizationRef(ResolvesFinalization|callable)`. A send, a resend and a scheduled send store it in the new nullable `finalization_ref` column; the history's "no longer final" compares the stored ref with the current one, and "Sent without finalizing." shows only when a row has neither a `finalization_id` nor a `finalization_ref`. Additive: `Delivery` is final, so no host class gains a method, no public signature changes, and a definition without `finalizationRef()` keeps today's `kit_finalizations` behaviour exactly. Hosts may backfill `finalization_ref` to correct existing rows (docs/deliver.md, "Finalizing through your own model", has an example).
- **Migration:** `add_finalization_ref_to_kit_deliveries` adds the nullable `finalization_ref` string column to `kit_deliveries`. Run `php artisan migrate` after updating. Covered by `test:deliver` (the ref stored on send, resend and scheduled send; a changed ref is no longer final; a ref with no `kit_finalizations` row is not "without finalizing"; neither is; a backfilled ref corrects the label; a definition without the interface records no ref). deliver re-pinned: `sha256:5004ea8e…032d` → `sha256:261e3298…b6ea`; in `history.json` only the `current` block gains the new migration's hash.

## v0.15.77

### Added

- **`PageAside`, a page's aside column that sticks only while it fits.** An `<aside>` named by its required `label`, usually the last cell of a `main-aside` PageGrid. It puts the page's gap (`gap-6`) between its sections, so two stacked feeds never touch; each section takes its heading from a `PageSection` (docs/page-rhythm.md). From `md` it sticks below the shell header (`7.5rem`) while all of it fits the viewport, and stays in the flow and scrolls with the page when taller, re-measured on resize (the existing `useStickyWhenFits`); `:sticky="false"` never sticks, and the prop may change after mount. It renders `data-slot="page-aside"` with `data-sticky`, true only while it actually sticks (from `md`). Exported from `@/components/Kit`, with `PageAsideProps` in `contract.ts` for a host's own `@kit/ui`, and listed in the layout blocks surface. Additive: no prop, event, export or signature changes. Run `kit:update plan|apply` for `core`. Covered by a new browser test (`?page-aside`, `&tall`: two stacked sections 24px apart; short, it stays 7.5rem from the top as the page scrolls; taller than the viewport, it scrolls with the page and is not sticky; turning `sticky` off and on after mount unsticks and re-sticks it; at 390px it stacks under the main column with no sideways scroll); the browser floor goes from 289 to 290. core re-pinned: `sha256:ef996aa6…50d1` → `sha256:6c585acd…75d2`; in `history.json` only the `current` block changed (`Kit/Layout/PageAside.vue` added, `Kit/index.ts` and `Kit/contract.ts` re-hashed over v0.15.76).

## v0.15.76

### Added

- **Alert `actionsPlacement="inline"` and LockedForm `hideLockFooter`.** Alert gains an optional `actionsPlacement`: `below` (the default, today's layout and markup, unchanged) or `inline`, which puts the actions, from sm up, on the right, vertically centred beside the title and body, and stacks them below on a phone. LockedForm gains an optional `hideLockFooter` (default `false`): the area stays locked and read-only, but its notice (the FormCard footer such as "Read-only while … finalized", or a lone fieldset's notice) is not rendered and the root is not described by it, for a page that already shows a lock alert. Both are in `contract.ts` (`AlertProps`, `LockedFormProps`). Additive: no prop, event or export removed or changed. Run `kit:update plan|apply` for `core` (re-pinned: Kit/Feedback/Alert, Kit/Form/LockedForm, Kit/Form/useLocked, Kit/Form/FormCard, Kit/Form/FormFieldset, Kit/contract); core `sha256:ca8fe6ce…bb64` → `sha256:ef996aa6…50d1`, and in `history.json` only the `current` block changed. Covered by new browser tests (`?alert-layout`: the default actions under the body in the text column at 1280 and 390px, inline actions right of and centred on the text at 1280px and below it at 390px, the notice shown by default and hidden with `hideLockFooter` while still locked); the browser floor goes from 286 to 289.
## v0.15.75

### Fixed

- **Check now verifies a custom mail domain again, and shows the provider's refusal.** `ResendSendingDomains::check()` posted Resend's `POST /domains/{id}/verify` with Laravel's default empty data, which encodes as `[]`; Resend refuses it with 422 "expected object, received array", so a domain never left not_started. Verify now posts a `{}` JSON body, on a clone of the client so the follow-up `GET /domains/{id}` stays bodiless. Settings › Email sending already turned a refused verify or get into `errors.domain`, but the Check now form never rendered it, so the press looked like nothing happened; the page now shows the refusal (the provider's reason when it gave one) in a danger Alert above Check now, with no success toast and the status and Last checked left as they were. No public class or signature changed. Covered by `test:mail-identity` (verify's recorded body is `{}` with a JSON content type, and the old `[]` fails it; the GET after verify carries no body or JSON content type; a 422 from get after verify carries Resend's reason; Last checked moves forward after a check; an Inertia Check now refused by the provider goes back with the reason in `errors.domain`, claims no success and records nothing) and a new browser check (the refusal shows by Check now, no toast, still Waiting for DNS). The browser floor is raised by one (to 286 after the v0.15.74 merge). settings re-pinned: `sha256:27a85269…bfc4` → `sha256:cf0b8c90…d271`; in `history.json` only the `current` block's `Workspace/Settings/Email/Page.vue` hash changed.

## v0.15.74

### Added

- **`ScriptForm`, a form the page posts by script.** For a ceremony the page runs itself, such as Add a passkey (confirm the password with Fortify, then WebAuthn), which no Inertia visit can make. It renders a `<form>` marked `data-script-form` with the default always prevented, so Enter, the submit button and `required` work as in any form and the browser never posts it; `@submit` is emitted with the event and not at all while `busy` (no second ceremony on a double press), `busy` sets `aria-busy`, and the slot gets `busy`. Errors stay the page's own. Exported from `@/components/Kit`, with `ScriptFormProps` in `contract.ts` for a host's own `@kit/ui`, and listed in the form-frame surface; see docs/script-form.md. Security's Add a passkey and the post-sign-up `PasskeyOffer` now use it instead of a raw `<form>` (their markup, attributes and behaviour are unchanged), so a form guard that allows only Inertia's `<Form>` and `role="search"` filters no longer reads them as a plain post. Additive: no prop, event or export changes. Run `kit:update plan|apply` for `core` (re-pinned: Kit/Form/ScriptForm, Kit/Feedback/PasskeyOffer, Kit/index, Kit/contract) and `workspace-ui` (re-pinned: Workspace/Account/Security/Page). Covered by a new browser test (`?script-form`: Enter and the button submit with a prevented SubmitEvent, `required` is checked, no browser post, one ceremony at a time while busy); the browser floor goes from 284 to 285.

## v0.15.73

### Added

- **A finalize flow can declare extra fields for the certify request, on the web and over MCP.** New, optional `Flow::extras(rules, schema, apply)`: each field's validation rules, its JSON schema type, and an optional `apply(Model $subject, Finalization $finalization, array $extras, Principal $principal)` that runs inside the finalize transaction after the finalization is written (a failure rolls it back). The validated extras also ride on `Finalized::$extras` (a new trailing constructor argument, default `[]`). The kit stores none of them. Field names are top-level snake_case and never one the request already carries (`certified`, `revision`, `flow`, `subject`, `intent_key`, `confirm_token`, `extra`, `_token`, `_method`). `FinalizeGate::finalize()` gains a trailing `array $extra = []`: a name the flow does not declare, or any extra on a flow without extras, is `unknown_arguments` (fail closed), and the rules run after the gate's own workspace, permission, per-subject and finalized checks. The web route follows OperationForm: a page visit passes only the declared fields (a stray one is dropped) and shows a field's error inline, and a JSON caller passes its whole body, so an undeclared field is still a 422 `unknown_arguments`. The MCP `finalize_certify` tool gains an optional `extra` object, described by the declared schemas and validated by the same rules, only while some registered flow declares extras. `FinalizeControl` gains an `extra` prop (merged into its post; `certified` stays its own) and an `extra` slot between the checkbox and the button, given `errors` (the page's) and `disabled`. `Flows::all()` lists the registered flows. Registering a flow refuses an extras schema that does not describe exactly its declared fields, and an extra name another flow already declares with a different schema (the MCP tool publishes one `extra` object for all flows). Additive: `Flow` and `Flows` are final, so no host class gains a method, and a flow with no extras behaves exactly as before (the controller reads nothing beyond `certified`, and the MCP tool's arguments, rules and description are unchanged). Covered by `test:finalize` (declaration refusals, including a schema missing a field and a name declared twice with different schemas; an extra on a flow without extras refused; undeclared refused and invalid validated, with nothing written; the gate's checks before the rules; JSON strictness; a page visit's inline error and dropped stray field; `apply` inside the transaction; `Finalized::$extras` after the commit; the MCP tool's schema, rules and `call()` with valid, invalid and undeclared extras; finalizing without the optional extra) and the finalize browser check (the slot's inline error and the extra on the one certify post). The browser floor is unchanged. core re-pinned: `sha256:572eaf60…d0df` → `sha256:f30e7fa5…20b1`; in `history.json` only the `current` block's `Kit/Feedback/FinalizeControl.vue` hash changed.

## v0.15.72

### Fixed

- **A pending note thumbnail never falls back to the original.** Since v0.15.70, while a note image's queued `thumb` did not exist yet, its attachment's `thumb_url` was the original file's URL, so the wall, the dashboard feed and every other list showed and downloaded the full original. `thumb_url` is now null until the thumb exists, and a new `thumb_pending` is true for an image whose thumb is on its way (false once it exists, and always false for a file that never gets one, such as a PDF). The card keeps its existing placeholder icon while `thumb_url` is null. A replayed write (same `intent_key`) keeps its stored result but takes each attachment's `thumb_url` and `thumb_pending` from the file as it is now, so a retry shows a thumb made since, and a result stored by v0.15.70 never replays the original as `thumb_url`. Originals load only from the attachment's explicit open/download `url`. `NoteRecord`'s attachment shape and `types/kit.d.ts` gain `thumb_pending`. The media controller's auth, tenant and ETag logic is unchanged. No stub changed, so nothing is re-pinned. Covered by `test:notes` (with the conversion held on a null queue: no `thumb_url`, `thumb_pending` true, and no original URL in the listing or the dashboard feed outside `url`; after the conversion runs: the thumb URL, `thumb_pending` false, and the thumb served; a replay after the conversion, and a replay of a stored v0.15.70-style result).

## v0.15.71

### Changed

- **The shell's bars no longer composite a zero blur on every scroll frame.** `Workspace/Layout` applied `backdrop-blur-(--shell-bar-blur)` and `backdrop-blur-(--shell-subbar-blur)` unconditionally, so even an unset or `0` token gave the header and the breadcrumb bar a `backdrop-filter` layer that is repainted while scrolling (costly on older Macs). Each bar now reads its token off the element after mount, and again when the root's attributes change (a theme switch), and applies the blur class only when the token is a non-zero length (resolved on a hidden probe, so `calc(0px)` is zero too); unset, empty, `0`, `0px` or `calc(0px)` means no `backdrop-filter` at all. A configured blur renders as before (after mount). The bars carry `data-shell-bar-blur` / `data-shell-subbar-blur` while blurred. Covered by a new browser check (`shell.html?blur=…&subblur=…`: unset, `0`, `0px`/`0rem` and empty are `none`; `12px` and `6px` blur; each bar reads its own token; setting the token on the root later turns the blur on, and `0` off again). shell re-pinned: `sha256:d2a515a5…f2ea` → `sha256:4a3a03a3…9513`.

### Added

- **A dashboard widget can declare its loading height.** New, opt-in interface `Tey\Kit\Features\SessionUi\Dashboard\DeclaresLoadingHeight` (`loadingHeight(): ?string`); a widget that implements it sends `loadingHeight` in its frame (`WidgetFrame.loadingHeight?: string | null`, `types/kit.d.ts`). When set, `WidgetCard` gives the ready body that minimum height, so the space a deferred list or chart will fill is held and the cards below do not shift; an app no longer needs its own height table to avoid layout shift. A plain `px`, `rem` or `em` length only (`'18rem'`, `'.5rem'`, up to 32 characters); any other value turns the widget into an error card (fail closed, as an unknown region or kind does). Empty and error cards keep their natural height. Additive: the `Widget` base class gains no method, so existing host widgets are unaffected, and only a widget that implements the interface is asked for it; every other widget sends `loadingHeight: null`, even one with a `loadingHeight()` of its own. Covered by `test:dashboard` (declared, not opted in, a host's own `loadingHeight()` never read and sent as null, invalid, and no method on the base class) and a new browser check (`dashboard.html?tall`). The browser floor goes up by 2. workspace-ui re-pinned: `sha256:ce2456bc…2ca4` → `sha256:d1a8d048…202f`; in `history.json` only the `current` block's `Workspace/Layout.vue`, `Dashboard/Partials/WidgetCard.vue` and `Dashboard/Partials/types.ts` hashes changed.

## v0.15.70

### Fixed

- **Note thumbnails are cached, and made on the queue.** `NoteMediaController` sent every `?conversion=thumb` with `Cache-Control: private, no-store`, so each visit downloaded and decoded the thumbnails again. A thumb now goes out with `private, max-age=86400` and an ETag (a hash of the media id, its `updated_at` and the conversion name), and a matching `If-None-Match` (weak comparison, so `W/"…"` and `*` match too) is a 304 with no body. The ETag and the 304 come only after the reader is authorised and the note and file are found, so another workspace, a deleted note or an unknown file is still a 404 and carries no ETag. Originals keep `private, no-store`, with no ETag. The note `thumb` conversion (320×240) is now queued instead of `nonQueued`, and always dispatched after the note's transaction commits, whatever `media-library.queue_conversions_after_database_commit` says; hosts with an async queue need a worker running; on a sync queue it exists straight away, as before. Until it exists, a note's image attachment gets its original as `thumb_url` and anything else keeps the placeholder icon (`thumb_url` null), and the thumb URL is a 404. No resource changed, so nothing is re-pinned. Covered by `test:notes` (the thumb's and the original's headers, the 304, an outsider and another note sending the ETag, and the fallback with the conversion held on a null queue).
## v0.15.69

### Fixed

- **The post-sign-up passkey offer works on a default Fortify setup.** v0.15.66 (#829) taught Security's Add a passkey to confirm the password first, but the shared `PasskeyOffer` shown after an invited sign-up still went straight to `/user/passkeys/options`, which Fortify's `password.confirm` answers with a 423, so a newly invited person could not add the passkey they were offered. The offer now asks for the password and confirms it with Fortify before registering, as Security does; a wrong password is an error on that field and the browser is not asked for a passkey. With `fortify-options.passkeys.confirmPassword` false, no password is asked for. New, additive: `confirm_url` (null when the confirmation is off) on the shared `passkeyOffer`, from `PasskeyOffer::confirmUrl()`, which Security's `passkeys.confirm_url` now uses too.
- **`confirmPasskeyPassword()` fails closed on a client that resolves refusals.** It only read the status of a rejected request, so a client that resolves non-2xx answers (a host's own, through `@kit/ui`; Inertia v3's XHR client rejects 4xx and 5xx) carried a 422 on to the WebAuthn prompt. A resolved answer's status is now checked: a 2xx is confirmed, a 422 is the field's message, and anything else (or no status) throws, so registration never starts.
- Run `kit:update plan|apply` for `core` (re-pinned: Kit/Feedback/PasskeyOffer, Kit/Feedback/passkeyOffer). Covered by three new browser tests (the browser floor goes up by 3: the offer confirms then registers; a wrong password is inline with no WebAuthn call; with the confirmation off, no password), `test:onboarding` (the offer's `confirm_url`, and null with the confirmation off) and `test:onboarding-js` (resolved 422, other non-2xx and statusless answers).

## v0.15.68

### Fixed

- **A locked `InputSwitch` cancels Space as well as Enter.** Inside a locked `LockedForm`, its keydown guard let every key but Enter through, so Space reached Reka's `SwitchRoot`; Chromium's click guard happened to catch the click Space makes, but nothing stopped Space itself. The guard now cancels Space and Enter on keydown and keyup (`preventDefault`, no toggle), and clicks on the switch and its label as before; Tab and other keys pass. A new browser check presses a click, the label, Space and Enter one at a time, reading the value after each so two toggles cannot cancel out, and dispatches Space and Enter to confirm they are cancelled. The browser floor goes from 278 to 279. core re-pinned: `sha256:7c547459…123f` → `sha256:9fb53b6a…952f`; in `history.json` only the `current` block's `Kit/Form/InputSwitch.vue` hash changed.

## v0.15.67

### Fixed

- **A DataTable with row actions no longer adds blank scroll past the page on a phone.** The card (`[data-table-card]`) and its scroll box are now `position: relative`, so the row actions' absolutely positioned visually hidden text (a disabled action's reason, the menu label) is clipped inside them. Before, with eight such rows, the page scrolled about 700px past its footer. Core is re-pinned.

## v0.15.66

### Fixed

- **Security › Add a passkey works on a default Fortify setup.** Fortify puts its passkey registration behind `password.confirm` (`fortify-options.passkeys.confirmPassword`, on by default), and the Security page never asked for the password, so unless it had been confirmed in the last few hours the options request was a 423 and the page said "No passkey was added". Add a passkey now asks for the password inline, as Remove and two-factor do, confirms it with Fortify's own password confirmation, then registers; a wrong password is an error on that field, and the browser is not asked for a passkey. New, additive: `confirmPasskeyPassword()` in the kit barrel, and `confirm_url` (null when the confirmation is off) on Security's `passkeys` prop (`types/kit.d.ts`). Run `kit:update plan|apply` for `core` and `workspace-ui` (re-pinned: Kit/Feedback/passkeyOffer, the Kit barrel, Workspace/Account/Security). A host that turns that confirmation off (`fortify-options.passkeys.confirmPassword` false, as Fortify reads it) gets a null `confirm_url`, and the page adds the passkey without asking for the password. Covered by three new browser tests (the browser floor goes up by 3; the account-forms passkey test now enters the password and expects the confirmation first), `test:passkeys` (unconfirmed is still a 423; a wrong password is a 422 on `password`; confirmed, the options are served; with the confirmation off, no `confirm_url`) and `test:onboarding-js`.

## v0.15.65

### Changed

- **An expired or revoked customer link is now a 410, not a 404.** `kit.deliver.view` checks the signature apart from its expiry (`URL::hasCorrectSignature()`), so a correctly signed link with the right token that has expired (its signed `expires`, or the delivery's `token_expires_at`) or been revoked (`token_revoked_at`) answers 410 Gone with a plain page ("This link has expired. Ask the sender for a new one.", or "This link is no longer available…" when revoked) that names neither the subject nor the recipient. A bad or missing signature, a tampered expiry, an unknown delivery and a wrong token stay the same bare 404: each does the same lookup and constant-time hash comparison, and throws the same empty exception. Every answer, 404 and 410 included, is `Cache-Control: no-store, private`. A signed-in member who may read the subject (the `deliver.read` permission and the definition's `can()`, failing closed) is redirected to its `url()` instead. Apps that relied on a 404 for expired or revoked links now get a 410.

### Added

- **`DeliveryDesk::open()` takes optional `$signed`, `$signatureExpired` and `$user` arguments.** `$signed` defaults to false, so a call that doesn't vouch for the signature is refused, and existing callers still compile.
- **`Delivery::expiredPage(fn (Model $subject, DeliveryRecord $delivery, string $why): Response)`**: the definition's own page for an expired or revoked link (`$why` is `'expired'` or `'revoked'`), in place of the default 410.
- **`Delivery::previewAttachment(fn (Model $subject): ?DeliveryAttachment)`**: the document Preview shows (the panel's Preview, its document link and the MCP preview), in place of `attachment()`. Sends always use `attachment()`.

### Fixed

- **Loading the deliver panel no longer builds the document.** The panel's state called `attachment()` on every load to decide whether to offer the document link; it now offers the link whenever the definition has an `attachment()` or `previewAttachment()`, and the document is built only for Preview and Send. What is sent is unchanged.

Covered by new checks in `test:deliver` (every 404 branch with identical bodies; expiry by signature and by token, and revocation, with the default page and with `expiredPage()`; no-store on all of them; the member redirect allowed and refused; the preview document and page load, with call counters). Documented in [docs/deliver.md](docs/deliver.md).

## v0.15.64

### Tests

- **A pull request that changes what a kit form submits fails until it is released as a minor.** The new `bin/form-payload-check.php <base-ref>` compares the field names (not values) of every `tests/fixtures/form-payloads/` fixture at the base ref with the working tree, and reports added, removed and renamed fields per form. A removed or renamed field, or a removed fixture, fails it; an added field is reported and passes, since the server drops undeclared fields. `--allow`, or a line naming the form-payload break under `## Unreleased`, lets a minor release through. A new `Form payloads` job runs it on every pull request against the merge base with main, and `test:form-payload-check` covers it (identical, added, removed, renamed, deleted fixture, override). The rule is in `docs/releasing.md` and the new pull request template. No feature resource changed, so nothing to re-pin.

## v0.15.63

### Added

- **`InputSwitch`, an on/off switch for `@kit/ui`.** It takes InputCheckbox's API: `id` (required), `name`, `value`, `disabled`, `invalid`, `description` and `v-model` (a boolean), with the label in the default slot, caller attributes on the switch itself and `class` on the row; inside a `Field` the Field's description and error join its `aria-describedby` and the error sets `aria-invalid`, and inside a locked `LockedForm` it is read-only. It is a `role="switch"` button with `aria-checked`, built on Reka UI's `SwitchRoot` (the Laravel Vue starter kit ships no shadcn-vue Switch); clicking the label toggles it, and so do Space and Enter, with a visible focus ring. With `name` inside a form it submits as a checkbox does (`name=on`, or its `value`, while on; nothing while off or disabled); without `name` it submits nothing. Disabled keeps its label and description at full contrast: the track is muted and the cursor `not-allowed`, with no opacity. Exported from `@/components/Kit` and listed in the form-controls surface. Covered by seven new browser checks (`?switch`, light and dark: click, label and Space, `aria-checked`, the locked state, FormData named and unnamed, a required switch blocking the submit, disabled, the description and a Field's error, axe with contrast measured on the disabled text). The browser floor goes from 267 to 274. core re-pinned (see the PR body).

## v0.15.62

### Fixed

- **BulkDrop's disabled text meets AA contrast.** A disabled BulkDrop (no upload action) drew its whole surface at `opacity-60`, so the prompt ("Save first to add files here") and the size hint fell below 4.5:1 and axe reported a serious color-contrast violation. Its text is now at full contrast (the prompt and a disabled browse in `text-muted-foreground`, no opacity), and disabled shows instead as a muted background, `cursor-not-allowed` and `aria-disabled="true"` on the drop region, with the file input disabled as before. The other states and MediaCollection, FileList and the notes composer had no opacity on text. Covered by a new browser check (`?bulk-drop`, light and dark: idle, error, busy and disabled, axe with contrast measured on the disabled text). The browser floor goes from 266 to 267. core re-pinned (see the PR body).

## v0.15.61

### Fixed

- **A server-driven modal is named by its title again.** `ModalPanel` named its dialog by looking for a `role="dialog"` ancestor, but `@inertiaui/modal-vue` 3 renders a native `<dialog>` by default, so Change role, Invite member, Transfer ownership and every other server-driven modal had no accessible name. It now names the nearest `<dialog>` or `role="dialog"`. Covered by a new browser check on the real package. core re-pinned (see the PR body).
- **People's row controls are named by the person.** People gave its DataTable no `row-label`, so each control was named by the row's number ("Change role row 2", "Actions for row 2"). It now passes the member's name, or the invitation's address ("Change role Ana Lopez", "Actions for Ana Lopez", "Resend sam@example.com"). Covered by a browser check. workspace-ui re-pinned (see the PR body).

### Tests

- **The browser job sends People's forms and Delete workspace.** On a new build (`browser/people.html`, `vite.people.config.js`) with the real `@inertiajs/vue3` and the real `@inertiaui/modal-vue` 3.1.2 (a new pinned browser dev dependency), mounted as an app mounts it: Change role, Invite member and Transfer ownership open over People as server-driven modals; Suspend, Reinstate, Remove, Resend and Revoke are People's row actions (confirmed where Concierge asks); Delete workspace is its own page. Each test checks the posted fields, the success state (modal closed, toast, link shown or landing page), the values after a reload, and, for the forms with fields, one inline error (a refused role on Change role and Invite member, a wrong password on Transfer ownership, a mismatched name on Delete workspace), with refusals answered as inertiaui/modal's server does (back to the modal's URL as its base page with the modal in `_inertiaui_modal`). Each payload is a committed fixture under `tests/fixtures/form-payloads/`, and the new `test:people-form-payloads` posts every one to the real routes as an owner of a synthetic workspace (SQLite memory): each must redirect with no errors and store the change, and the two refused-role payloads must come back on `errors.role` (#823). The browser floor goes from 251 to 266.

## v0.15.60

### Fixed

- **Security › Passkeys: Rename sent the old name.** The name field was bound with `:value`, which the kit's `Input` re-applied on every keystroke, so it could not be edited and Rename posted the name it already had. It is now `:model-value`. Re-pinned `workspace-ui`.
- **Notes: Edit could not change a note's colour.** The editor's colour select was bound one way to the note's, so a pick never stuck and Save posted the old colour (the composer already kept its own). The editor now keeps its own colour, started from the note's on each Edit. Re-pinned `notes`.

### Tests

- **The browser job submits the account and session forms.** Account › Profile (name and email, the photo upload, the inline "Choose a photo." when none is chosen, Remove photo), Password, Security (two-factor on, confirmed and off, recovery codes regenerated, a passkey added, renamed and removed, other sessions signed out), Delete account, the welcome flow's timezone (saved as it changes, then Continue) and photo steps (upload, an inline refusal, Skip for now) and the notes wall (add, edit, delete) are each filled through the kit's own controls on the real page and submitted, and read back: the exact posted fields, the notice, toast or page that follows, the values after a reload, and one inline error per form where the page can be refused. Two browser APIs are stubbed and nothing else: `navigator.credentials.create` (no authenticator in CI) and `crypto.randomUUID` (stable intent keys). Each recorded payload is a fixture in `tests/fixtures/form-payloads/`, and the new `test:account-form-payloads` posts each one to the real route as the signed-in person (SQLite memory, real Fortify, laravel/passkeys, medialibrary on a temp disk, database sessions): each must redirect with no validation errors and store its values. The TOTP code is swapped for a real one computed from the stored secret; a passkey's credential is checked as far as laravel/passkeys' validation, since only a real authenticator's attestation can complete the ceremony. The browser floor goes from 224 to 251.

## v0.15.59


### Tests

- **The browser job presses Save on the settings forms.** General settings, Email sending (the RadioCardGroup "from" and "replies" choices included), Email sending's Check now and the MCP consent page's Approve are each filled through the kit's own controls, submitted, and read back: the toast or the page the browser lands on, the posted values, the same values after a reload (the test's stand-in server keeps what was posted), and no error page. General and Email sending also show a refused value's error inline on its field; the consent page keeps Approve disabled until a workspace is chosen (a refused workspace is a 403 by design). `browser/forms.html` on the real `@inertiajs/vue3`; Each Save test's exact payload is a committed fixture (`tests/fixtures/form-payloads/`; the browser job fails when a payload drifts from it, `KIT_FORM_PAYLOADS_WRITE=1` rewrites them), and the new `test:form-payloads` posts the General and Email sending fixtures to the real routes as an Inertia visit by an admin of a synthetic workspace (SQLite memory, a fake sending-domain provider): each must redirect to its page with no validation errors and store every value. `test:mcp-explicit-grants` posts the consent fixture to Passport's real approve, with only the server-issued values swapped in, and expects a code and a connection holding the ticked grant. The browser floor goes from 216 to 224. No feature resource changed, so nothing to re-pin.

## v0.15.58

### Security

- **Deleting your account no longer leaves the user row behind.** `/me/delete` signed the person out with `logout()` after the user row was deleted; `logout()` cycles the remember-me token and saves the user, and on a deleted model that save inserts the row again. On a host whose users table has `remember_token` (Laravel's default), the row came back with its email and password hash, while the memberships, roles and Concierge account were gone. It now signs out with `logoutCurrentDevice()`; the deletion has already cycled the token and ended the sessions. Deferred and anonymised deletions are unchanged. `test:lifecycle-pages` now gives its users table a `remember_token` column, as a host's users table does, and expects the row to stay deleted. A host that deleted accounts on an earlier version should check for user rows with no Concierge account or memberships left by a deletion. No feature resource changed, so nothing to re-pin.

## v0.15.57

### Fixed

- **A refused role or a missing photo is now an inline field error, not a full error page.** An audit of every other web endpoint that writes (see the PR's table) found that most already validate their own fields, so a stray browser field is dropped, and that two kinds of refusal still replaced the page on a page visit. People's Invite and Change role answered a role the person may not give, one that does not exist, or a scoped one (Concierge's `not_grantable`, the kit's `role_not_grantable`) with the 403 error page; they now come back on the role field with the refusal's own message. Profile's photo upload and the welcome flow's photo step answered a missing photo with the 422 error page; they now come back on the avatar field. `OperationForm::run()` maps a Concierge denial to a field only when the form names its code (`ManagePeople::ROLE_REFUSALS`), so every other denial (a member who may not manage, the owner, rank) keeps its 403, nothing is saved either way, and a JSON caller is unchanged: still a 403 for a refused role, and a 422 for a missing photo, whose body now also carries `errors.avatar`. New, additive: `ManagePeople::ROLE_REFUSALS`. Covered by the new `test:people-forms` (a stray field dropped and saved; each refused role inline on Invite and Change role; JSON still refused; other denials still 403; a missing photo inline on both upload forms). No feature resource changed, so nothing to re-pin.

## v0.15.56

### Fixed

- **Email sending says why Resend refused a domain.** `ResendSendingDomains` used to turn every failed Resend response into a bare `RuntimeException('mail_domain_unavailable')`, so the page said "Try again later" and nobody could tell why. It now throws `MailDomainUnavailable` (extends `RuntimeException`, same message, so existing catches and mappings still work) with `->reason`: Resend's error `name` and `message` only, never the key, headers or request. A connection failure (timeout, DNS, refused), which used to escape as Laravel's `ConnectionException`, now throws `MailDomainUnavailable` with the fixed reason `connection failed` and no host or transport details. The reason is logged at warning, and the domain field shows it when present, the generic text otherwise.

### Added

- **`FindsSendingDomains::find(string $id)`: read a sending domain with a GET only.** `check()` always POSTs verify first, so re-reading an existing domain failed whenever verify failed. `find()` is a new, separate interface (not added to `SendingDomains`, so apps' decorators of it keep working); `ResendSendingDomains` implements both. `SendingDomainLookup::read()` uses `find()` when the bound implementation supports it and falls back to `check()`. docs/mail.md. Covered by `test:mail-identity` on faked HTTP (reason carried, logged and shown with no secrets; no verify POST from `find()`; a `SendingDomains`-only decorator still works). No feature resource changed, so nothing to re-pin.

## v0.15.55

### Fixed

- **A stray form field no longer breaks a save with the 422 error page.** Workspace settings (General), Email sending, the AI assistants Approve and the notes wall passed the whole request to their operations, which refuse any argument they do not name (`unknown_arguments`, 422). A field the form did not mean to send, such as an unnamed RadioCardGroup's, then replaced the page with the full error page. On a page visit, each of these web endpoints now keeps only the fields its form sends (`OperationForm::input()`, presence only; the operation still owns the rules), so an extra browser field is dropped and the save goes through, and a bad value comes back inline on its field. A new shared mapper, `OperationForm::run()`, turns a field-level operation error on a page visit into a validation error on its field (`slug_invalid` and `slug_taken` on `slug`, plus any a form names); every other refusal (`permission_denied`, `workspace_not_found`, a 409 conflict) keeps its status, and a JSON request is unchanged. The operations keep their `unknown_arguments` strictness, so MCP and API callers are unchanged, and authentication, tenant and permission checks run in the same order as before. A JSON request still passes its whole input, so an API client sending an argument the operation does not name (or an `id` in a note's body) is still refused with `unknown_arguments`. New, additive: `Tey\Kit\Features\Core\Http\OperationForm`. Covered by `test:mail-identity`, `test:permissions-http`, `test:notes` and `test:mcp-explicit-grants` (a stray field dropped and saved, a bad value inline on its field, a JSON caller and the operation still refusing an unknown argument; the mapper's field, refusal and JSON cases). No feature resource changed, so nothing to re-pin.

## v0.15.54

### Fixed

- **A RadioCardGroup without `name` no longer submits a field.** Since v0.5.5, where RadioCardGroup was added, its radios took `name ?? id`, so a `v-model`-only group inside a plain or Inertia `<Form>` submitted an extra field named after its `id` (in `commit="click"`, its hidden input did the same). An endpoint that refuses unknown keys, such as the kit's own `WorkspaceMailIdentity::update` (422 `unknown_arguments`), then refused the save. Reported on v0.15.53, though not new in it. An unnamed group now contributes no form field: its native radios share a private generated name (`useId`), so the browser still groups them (one tab stop, the arrows move a single selection), and a `form` attribute naming no element detaches them from any enclosing form, so they are left out of its FormData and its native validation (`required` on an unnamed group sets `aria-required` only, in effect); the click mode renders no hidden input. With `name`, nothing changes. No other `@kit/ui` component falls back from `name` to `id`. Covered by the browser job (a FormData without the unnamed groups' keys in either mode, a named group's value, one tab stop and the arrows selecting). Run `kit:update plan|apply` for `core` (re-pinned `sha256:fc33f867…f9c4` → `sha256:df6bb342…3810`: Kit/Form/RadioCardGroup).

## v0.15.53

### Added

- **A dashboard widget can offer a Sort by control.** A widget declares its orders with `sortOptions()` (`key => label`) and a default with `defaultSort()`, and its query reads `chosenSort()`. The card shows a labelled, keyboard-operable Sort by select (the kit's `InputSelect`) at the right of its header. A choice is saved per person, per workspace and per widget key in `kit_user_state` through `PUT widgets/{key}/sort` (`WidgetSortController`, authorised by the new `SaveWidgetSort`: `dashboard.read`, then the widget's own ability). The page then partially reloads only the widget's props: its own lists, else `widgets`. An order the widget doesn't declare is refused on save and ignored when stored; the default applies instead (fail closed). New, additive: `Widget::sortBy()` (the `sortBy` frame prop, null without orders), `Widget::offersSort()`, `Widget::sortStateKey()`, `WidgetSortData`. docs/dashboard.md has an example. Covered by `test:dashboard` (options and fallback; per person, per workspace and per widget; the ability gate, an unknown widget and an outsider) and the browser job (the control at 1280 and 1600, light and dark: placement, label, keyboard, the partial PUT, a refused choice reverting, axe). Run `kit:update plan|apply` for `workspace-ui` (re-pinned `sha256:80acd1df…554e` → `sha256:e2c973a7…1362`: Dashboard WidgetCard, types).

## v0.15.52

### Fixed

- **v0.15.49 regression: an empty KIT_BRAND_* colour stopped every boot in local and testing.** Since 0.15.49 an env colour that loaded as `''` (KIT_BRAND_ACCENT and the other colour keys) threw on every artisan command and request in local, `kit:update plan` included, so an app could not even upgrade past it. An empty env colour means "use the theme" again, as before 0.15.49: no throw anywhere. Besides the per-key deprecation, it logs a hint once per key per process: the empty value may be an unquoted `#hex` read as a comment, and `kit:brand:migrate` writes it to config/brand.php as null with a comment. `kit:status` notes such a key as "empty in env (theme)", never as invalid (`kit.brand_env_empty`). Still strict in local and testing: `''` or a non-colour in config/brand.php, and a non-empty invalid env value such as `KIT_BRAND_ACCENT=red`. A config cache built by 0.15.49 or 0.15.50 keeps its accent at the kit default and listed as invalid until `php artisan config:cache` (or `config:clear`) is run again. docs/mail.md and docs/upgrading-brand-config.md say the same. Covered by `test:brand-config` and `test:status`. No feature resource changed, so nothing to re-pin.

## v0.15.51

### Fixed

- **`kit:brand:migrate` and `kit:status` start in local and testing with an invalid brand colour.** An empty colour (an unquoted `#hex` in .env, read as a comment) or any other invalid one no longer stops these two commands at boot: they warn and take the kit's default, as production does, so the command that fixes the value can run without `APP_ENV=production`. The command is read as artisan does, the first non-option argument (`php artisan --ansi kit:brand:migrate` counts; `php artisan list kit:brand:migrate` does not). `kit:status` prints a line per invalid key: an env value names `kit:brand:migrate`, a `config/brand.php` value says to fix it in that file. Every other boot stays strict, `kit:brand` included, since it would bake the default into the icons. `BrandConfig::lenientCommand()` and `BrandConfig::LENIENT_COMMANDS`. Covered by `test:brand-config`. No feature resource changed, so nothing to re-pin.

## v0.15.50

### Fixed

- **The You card's clock turns with the minute.** It ticked every 60 seconds from when the card mounted, so it could show the previous minute for up to a minute. Its first tick now lands on the next minute boundary, then one every 60 seconds; both timers are cleared on unmount. Covered by the browser job on a fake clock (the time is New York's, between a read just before the card and one just after, turns at the boundary and again a minute later). Run `kit:update plan|apply` for `workspace-ui` (re-pinned `sha256:b4a8faf9…bd14` → `sha256:80acd1df…554e`: Dashboard YouWidget).

## v0.15.49

### Added

- **The brand lives in the app's own `config/brand.php`.** Same keys and nesting as `kit.brand`; every reader keeps reading `config('kit.brand.*')`. Each key resolves at boot: `config/brand.php` when the key is present (an explicit `null` included), else its `KIT_BRAND_*` env value, else the kit's default, and `config:cache` keeps working (the env answer is read as config/kit.php loads, as `kit.brand_env`). `vendor:publish --tag=kit-brand` publishes a commented stub with the kit's defaults. Colour keys are validated at boot: a `#rgb` (widened) or `#rrggbb`, or `null` for "use the theme"; an empty string or anything else throws in local and testing, naming the key, and elsewhere logs a warning and takes the kit's default, never an empty value. `php artisan kit:brand:migrate` writes `config/brand.php` with only the keys that come from env, at their loaded values, writes a key that loaded empty (an unquoted `#` read as a comment) as `null` with a comment instead of guessing, refuses to overwrite without `--force`, and prints the .env lines to delete without editing .env. `kit:status` lists each brand key's source (`config`, `env (deprecated)` or `default`; `brand_sources` in `--json`). README, docs/mail.md, docs/upgrading-brand-config.md. Covered by `test:brand-config` and `test:status`. No feature resource changed, so nothing to re-pin.

### Deprecated

- **`KIT_BRAND_*` env values**, removed in 0.16. A key that still resolves from env logs one deprecation per key per process, naming the key and `kit:brand:migrate`. An empty `KIT_BRAND_ACCENT` no longer means "use the theme" without complaint: it is the `#`-truncation symptom and now fails the boot in local and testing; set `'accent' => null` in config/brand.php instead.

## v0.15.48

### Added

- **The mail button takes the app's colour from config.** `KIT_BRAND_MAIL_BUTTON` (`kit.brand.mail.button`) and `KIT_BRAND_MAIL_BUTTON_DARK` (`kit.brand.mail.button_dark`), each a `#rrggbb`, set the button's fill in light mode and under `prefers-color-scheme: dark` (and Outlook's dark mode), with no published Blade or CSS. The label is white or near-black, whichever holds 4.5:1 on each fill. A dark fill under 3:1 on the dark mail card, set or derived, is lightened until it holds 3:1, so a near-black button no longer vanishes in dark mode. An invalid or empty value falls back to the default. `Brand::mailButton()` also returns `background_dark` and `foreground_dark`; the layout takes a `brand` prop. docs/mail.md.

### Changed

- **The default mail button is the brand's own button.** An app that sets neither key gets the accent (the theme's `--primary` when `KIT_BRAND_ACCENT` is empty), or `ink` when its button role is ink (`KIT_BRAND_STYLE=mono` or `KIT_BRAND_BUTTON=ink`). Before, the fill was the accent only when its foreground was white enough to hold 4.5:1, else the strong accent, else ink, always with light text; a light accent now fills the button with near-black text, and `accent_foreground` no longer sets the label. The neutral default is unchanged in light mode (white on `#52525b`); in dark mode it is lifted to `#6c6c74` to hold 3:1 on the card. The browser/mail snapshots are refreshed. No feature resource changed, so nothing to re-pin.

## v0.15.47

### Changed

- **The dashboard's You card no longer reads "You".** It has no title bar: the viewer's avatar and name, their local time and timezone (`America/New York`, ticking each minute), and an Edit link to their profile, then the "Finish setting up" checklist only while one of their steps is still open. The card keeps "You" as its accessible name (`aria-label`), so it is still the "You" region. `YouWidget::person()` adds `timezone` (the viewer's zone, as `kitTimezone`); its header action is now labelled `Edit` (was `Edit profile`); `email`, `role` and `workspace` are still sent for an app's own card. `WidgetCard` takes an optional `headless` prop, which `WidgetGrid` sets for the `you` component. Covered by `test:dashboard` (the timezone, a forged `tz` cookie refused, the Edit action) and the browser job (the You card at 1280 and 375, light and dark: no visible "You", name, time in the viewer's zone and timezone, Edit, the checklist with open steps and none once all are done, axe, nothing overflowing). Run `kit:update plan|apply` for `workspace-ui` (re-pinned `sha256:f9207b81…5c6c` → `sha256:b4a8faf9…bd14`: Dashboard WidgetCard, WidgetGrid, YouWidget).

## v0.15.46

### Changed

- **A suspended member's refusal is worded on the 403 page.** When Concierge refuses with its `not_active` code (changing the role of a member who is not active), the kit's error page shows Concierge's own message ("Reinstate this member before changing their role.") with the usual "Return to your workspaces" link, in place of the generic copy. Only allowlisted Concierge codes are worded; every other 403 keeps the generic message and never shows an exception's text. Nothing changes who is admitted. No resource changed, so nothing to re-pin. Covered by `test:workspace-refusal` (the not_active 403 with its message and link, and no role change; another Concierge 403 and a permission 403 with the generic message and no exception detail).

## v0.15.45

### Added

- **`kit.brand.own`: output files the app made by hand, which `kit:brand` never overwrites.** List names in `public/` (`favicon.svg`, `favicon.ico`, `apple-touch-icon.png`, `mail-mark.png`, `og-image.png`); kit:brand skips each one and prints `skipped public/<file>`, and `--check` skips them too. The default is an empty list, so nothing changes unless an app sets it. `BrandAssets::write()` takes the list as an optional second argument and reports `skipped`. README, brand.

### Changed

- **An empty `KIT_BRAND_ACCENT` makes `kit:brand` use the theme's accent.** The assets are drawn in the light `--primary` the host's stylesheets set (the app's own over a `kit.css` copy). With none it can read, kit:brand refuses, naming `KIT_BRAND_ACCENT`, and writes nothing; `BrandAssets` also refuses an empty colour outright. A set accent and the default are unchanged. New, additive: `BrandAssets::configuredAccent()`, `BrandAssets::owned()`, `ThemeAdvisory::primary()`, `HostRequirements::themeStylesheets()`. Covered by `test:brand-assets` (theme fallback, refusal, an owned file left untouched, defaults unchanged). No feature is re-pinned.

## v0.15.44

### Fixed

- **An app that still builds `WelcomeCardData` no longer gets a 500 on its dashboard.** 0.15.41 removed `WelcomeCardData`, the dashboard view model's `welcome` prop and the view model's old argument order, so an app constructing them failed for new members. They are back. `WorkspaceDashboardViewModel` takes both argument orders: up to 0.15.40's (…, `$greeting`, `?WelcomeCardData $welcome`, `$widgets`, `$lists`) and 0.15.41's (…, `$greeting`, `$widgets`, `$lists`, `$aside`); named arguments work with either. An app that passes `welcome` gets the old card above the widgets again, as before 0.15.41. The kit's own dashboard sends `welcome: null`; its steps stay in You and the setup card. Covered by `test:dashboard` (an app route passing `WelcomeCardData` in the old order answers 200 with its card, widgets and lists; the 0.15.41 order and named arguments still work) and the browser job (the dashboard Page with an app's welcome card: its checklist links, progress and Dismiss, above the widgets, axe, light and dark). Run `kit:update plan|apply` for `workspace-ui` (re-pinned `sha256:dce75ce1…b33f` → `sha256:f9207b81…5c6c`: Dashboard Page).

### Deprecated

- **`WelcomeCardData` and the dashboard's `welcome` prop**, to be removed in 0.16. Move an app's onboarding steps to `Onboarding::step()` (`scope: 'person'` shows in You, `scope: 'workspace'` in the setup card) and stop passing `welcome`. docs/dashboard.md, Onboarding steps.

## v0.15.43

### Fixed

- **The bar's search floor no longer outlives the lg breakpoint.** Since v0.15.39 the bar slot and global search got an inline 160px minimum at `lg` and up, which was removed only by the ResizeObserver a rendering step later. So in the frame right after a resize from desktop to phone width, the slot kept its minimum and the drawer's Menu button ran off the right edge (the page was about 30px too wide). The floor is now a custom property (`--shell-bar-gives-floor`) applied as `min-width` only under the `lg` media query, so crossing below `lg` drops it in the same frame. PrimaryNav also no longer writes the room's flex-basis or the floor inside its own ResizeObserver callback, which logged "ResizeObserver loop completed with undelivered notifications" when the pages' width changed (a font load, a text-size change): it measures and writes once in the next frame, as FloatingToolbar does. Covered in the browser job (resizes and text-size changes with no ResizeObserver loop error, then 1440 to 390 with the page width read right after the resize; ten runs). Run `kit:update plan|apply` for `shell` (re-pinned `sha256:f467b5ec…1470` → `sha256:d2a515a5…f2ea`: Layout, PrimaryNav).
## v0.15.42

### Fixed

- **A Modal's opening focus window no longer pulls focus back from scripts, tests or the page.** While a Modal opened, the panel moved any focus inside it that came without a key or pointer press back to the first field, for as long as 10 seconds when the modal package's `data-inertiaui-modal-entered` marker wasn't found, so a script's `focus()` (or a browser test's) followed by typing went to the wrong field. The panel now moves focus back only from the trap's own pick (the modal's first focusable, normally Close); any key or pointer press anywhere ends the window and removes its document listeners at once; the window ends after a second with no marker (five with one); and closing or unmounting the panel ends it. A viewer who moved focus before the trap fired still gets it back. Covered by the browser job (no listeners left after closing mid-opening, a script's focus and the page's own input typing right away with no marker, the window closing within a second with no marker). Run `kit:update plan|apply` for `core` (re-pinned `sha256:31864437…b704` → `sha256:fc33f867…f9c4`: Kit/Overlay/ModalPanel).

## v0.15.41

### Changed

- **The dashboard's welcome card is gone; its steps sit where they belong.** The standalone `max-w-xl` card above the widgets (with its greeting and Dismiss) is removed, and the page heading always greets by name. Each onboarding step now has a `scope` (`Onboarding::step(..., scope: 'person'|'workspace')`, default `person`; anything else is refused). Personal steps (your timezone, your photo) are a "Finish setting up" Checklist in the **You** card (its new `checklist` prop). Workspace steps (the workspace timezone) are a new **Set up this workspace** card, `kit.setup` (`SetupWidget`, kind `setup`, region `aside`, always the aside's last card), shown only to people with the existing `settings.write` ability (owner and admin; `members.manage` without the settings feature). Each is hidden once every one of its steps is done, and neither shows with the `welcome` route group off. When it is the only widget the setup card takes the full width. `Widget::visible()` (default true) lets a widget leave itself out after its ability passed. docs/dashboard.md, Onboarding steps. Covered by `test:dashboard` and the browser job (1280 and 375, light and dark, axe).

### Fixed

- **A dashboard checklist link to a workspace step opens it for that workspace.** The dashboard hands its workspace to the welcome flow, which before learned it only from an invitation, so the workspace timezone row answered 404 from the dashboard. A skipped workspace step is now skipped for that workspace only (`onboarding.skipped.{id}` under the workspace); a personal step's skip stays account-wide. Covered by `test:dashboard`.

### Added

- **PageGrid preset `main-aside-wide`**: the first cell 7 columns, the rest 5 (about 58/42), beside `main-aside` (8 and 4). **`kit.dashboard.aside`** (`narrow`, the default, or `wide`; env `KIT_DASHBOARD_ASIDE`) makes the dashboard's WidgetGrid use it; it reaches the page as the `aside` prop, and any other value is `narrow`. docs/page-rhythm.md, docs/dashboard.md. Covered by `test:dashboard` and the browser job (the wide preset measured at about 58/42 at 1280, stacked at 375).

### Upgrade

- Run `kit:update plan|apply` for `core` (re-pinned `sha256:7ed4c081…4918` → `sha256:31864437…b704`: Layout/PageGrid, contract.ts) and `workspace-ui` (`sha256:666f8a85…5f58` → `sha256:dce75ce1…b33f`: Dashboard Page, WidgetGrid, YouWidget, and the new Partials/SetupWidget.vue). Copy the new `types/kit.d.ts` if you keep a copy.
- **`WorkspaceDashboardViewModel` drops `welcome` and adds `aside`; `WelcomeCardData` is removed.** An app's own dashboard component that read `welcome` should render `<WidgetGrid :widgets :aside>`, which now carries the steps. The `DELETE /me/welcome/{workspace}` dismiss route still answers but nothing on the kit's dashboard calls it.
- **A host that points `@kit/ui` at a module of its own must also export `Checklist`** (the You and setup cards import it); `export * from '@/components/Kit'` already does.
- **An app that lists `kit.dashboard.widgets` itself** gets no setup card until it adds `'setup'` to the list. Register workspace-level onboarding steps with `scope: 'workspace'`; a step registered without one stays personal and shows in You.
## v0.15.40

### Fixed

- **A Modal already marked entered when its panel mounts no longer holds focus for 10 seconds.** With a zero-length or reduced-motion enter, the package sets `data-inertiaui-modal-entered` before the panel starts watching the opening, so the panel kept its focus listeners until their 10-second cap and could pull later programmatic focus back to the first field. The panel now checks the marker as soon as it starts watching. Covered by the browser job (a modal entered at mount whose trap takes no focus keeps a later programmatic focus on Close). Run `kit:update plan|apply` for `core` (re-pinned `sha256:8d092a03…d156` → `sha256:7ed4c081…4918`: Kit/Overlay/ModalPanel).

## v0.15.39

### Fixed

- **Search shrinks first.** In the signed-in bar, an app's own search (the `bar` slot) or the kit's global search kept its full width while pages went into "More", so a bar a few pixels short at the `lg` edge (1024px) showed "More" for pages that fit once the field gave a little. Now the pages' room asks for every page's width and the search gives way first: it narrows inside its slot (its content is capped at the slot's width, so it never spills into the actions' gap) down to its minimum, and only then do pages move into More. The minimum is the control's own width or `--shell-bar-control-min` (10rem by default, room for a search field's placeholder), whichever is smaller, so a compact control such as a search opener never grows. Nothing changes when the pages already fit. Covered in the browser job (an app-style bar with four pages and its own 13rem field at 1024: fresh load, and resized from 1000 and 1280; and More once even the shrunk field can't make room). Run `kit:update plan|apply` for `shell` (re-pinned `sha256:189a3b40…bcdb` → `sha256:f467b5ec…1470`: Layout, PrimaryNav).
## v0.15.38

### Fixed

- **A Modal's first field gets focus however slowly the modal opens.** The panel focused its first field on fixed timers (60ms and 400ms), but the modal package's focus trap takes focus to the Close button a frame after the enter animation ends; on a slow machine or a busy CI runner that came after 400ms and focus stayed on Close. The panel now focuses its first field at once and, until the package marks the modal entered and the trap has had its frame, moves focus back once if it lands elsewhere without the viewer's doing. A viewer who moved focus with a key or the pointer before the trap fired keeps it; a modal with no field leaves focus where the trap put it. Covered by the browser job (a 2s enter under 6x CPU throttling, a 300ms enter, no field, and a Tab before the trap). Run `kit:update plan|apply` for `core` (re-pinned `sha256:1f4b20b5…12ad` → `sha256:8d092a03…d156`: Kit/Overlay/ModalPanel).

## v0.15.37

### Added

- **`kit.brand.icon` (`KIT_BRAND_ICON`): the source for the favicons, touch icon and mail mark.** A logomark cropped tight or wide for the lockup no longer has to double as the icon. `kit:brand` draws `favicon.svg`, `favicon.ico`, `apple-touch-icon.png` and `mail-mark.png` from the icon (falling back to `logomark` when unset), and `kit:brand --check` compares against it. `og-image.png` keeps `logomark`: it is a wide canvas with the mark beside the name, so a wide mark suits it. Whichever source is used, a mark whose viewBox isn't square is padded to a centred square before rasterising, so no asset is stretched; a square mark renders byte for byte as before. Covered by `test:brand-assets` (icon set, unset, a 4:1 mark kept at 4:1 and centred, and `--check` against the icon).

## v0.15.36

### Fixed

- **The lockup's mark is the wordmark's height.** With `kit.brand.lockup` on, the mark's box was sized apart from the wordmark, so a mark drawn on a square canvas with empty padding showed as a small square beside a large wordmark. The mark and the wordmark now share one height, `--shell-lockup-height` (falling back to `--shell-mark-height`, then 2rem), and a mark with a tight viewBox fills it. `kit.brand.lockup` (`KIT_BRAND_LOCKUP`) also takes a path to a full lockup image, which is shown as it is, with the product's name as its alt text, in place of the mark and the wordmark; the shell's `product` carries it as `lockup_image`. Covered by the browser job (a padded mark, a cropped mark and a lockup image, light and dark). Run `kit:update plan|apply` for `shell` (re-pinned `sha256:5ca9a2a3…370a` → `sha256:189a3b40…bcdb`: Workspace/Partials/Wordmark, GuestShell, PublicShell, focusShell).

## v0.15.35

### Changed

- **The workspaces feature accepts `tey/concierge` 0.11.1 and later** (`^0.8.4 || ^0.9 || ^0.11.1`, was `^0.8.4 || ^0.9`). 0.10.x and 0.11.0 stay excluded: they lack `MembersIndex::scopeMembersUsing()`, which `kit.people.hide_grants` needs. The boot refusal for hidden grants on such a Concierge now reads "kit.people.hide_grants needs tey/concierge 0.9.3+ or 0.11.1+". A role change on a suspended member, which Concierge 0.11 refuses with a 403 (`not_active`), is refused the same way through People; People offers no role change on a suspended row there.
- **The kit's Concierge defaults mark Concierge as set up** (`'setup' => true` in `config/defaults/concierge.php`), so an app without its own `config/concierge.php` keeps working on Concierge 0.11.1, which registers nothing until it is set up. As before, these defaults apply only when the app has no `config/concierge.php`; an app with the file counts as set up already. Run `kit:update plan|apply` for `workspaces` (re-pinned `sha256:56912cc3…eafd` → `sha256:bbf33a40…99f4`; the manifest only, no stub changes).

- **The kit configures Concierge whenever it is resolved**, not once in its own boot (`Tey\Kit\Features\Core\Resolved::configure()`): workspace provisioning, the invitation link and the tenant invitation link stay set whichever of the kit and Concierge boots first, since Concierge 0.11.1 binds itself at boot. Covered by `test:resolved` (resolved before, bound after, and re-bound).

### Upgrading

- **On Concierge 0.11, use 0.11.1 or later** (`composer update tey/concierge`). 0.10.x and 0.11.0 are not supported.

## v0.15.34

### Fixed

- **PageTabs no longer shows a vertical scrollbar.** On a wide window the tab row (from `sm` up) drew a scrollbar at its right end even when every tab fit: the links overlapped the row's bottom border with `-mb-px`, which overflowed it by a pixel, and `overflow-x: auto` makes the other axis scroll too. The baseline is now an inset shadow the underline paints over, the row is `overflow-y: hidden`, and the focus ring is drawn inset, so neither the underline nor the ring is clipped. The row scrolls sideways only when the tabs don't fit, with no visible scrollbar (touch, trackpad and keyboard still scroll it), and a tab focused by keyboard is scrolled wholly into view. Covered by the browser job (seven tabs at 1920, 1280 and 640, light and dark, axe). Run `kit:update plan|apply` for `core` (re-pinned `sha256:d37fa8b7…cfda` → `sha256:1f4b20b5…12ad`: Layout/PageTabs).

## v0.15.33

### Upgrading

- **`/me/workspaces` no longer redirects a person with no workspace to `/no-workspace`.** It renders its own EmptyState (with New workspace when offered, and their open invitations). `/no-workspace` is still where Concierge sends someone with no workspace; a host or test that expected the redirect from the list should expect a 200 with an empty `workspaces` prop.
- **Create a workspace / New workspace needs your route.** With `self_serve`, the action now shows only while a GET route is registered at `/me/workspaces/create`; register your creation page there to offer it.
- **A host's own `@kit/ui` module must also export `EmptyState`, `PageSection` and `Surface`**, which the workspace list now imports (README, the `@kit/ui` list).

### Changed

- **The workspace list (`/me/workspaces`) is a page of cards.** Each workspace you belong to sits on its own card with its initials mark, your role there, the active member count and a Current marker on the one you are in or used last; the whole card is the workspace's link, keyboard-focusable with a ring on the card. New workspace is a header action, sent only while `kit.workspaces.provisioning` is `self_serve` and the host registers a GET route at `/me/workspaces/create` (the kit ships no creation flow). The no-workspace page's Create a workspace follows the same rule, so it no longer links to a 404. Open invitations to your verified email get their own section above the list; they are still accepted from the link in the email, as the kit has no accept or decline by id. Role, member count and ownership are read in one query each for the whole list, only for your active memberships (the Leave action no longer reads one membership per workspace). `IndexWorkspaceViewModel` gains `invitations` and `create`, and each workspace `initials`, `role`, `members` and `current`. Covered by `composer test:workspace-chooser` and the browser job (1280 and 375, light and dark, axe). Run `kit:update plan|apply` for `workspace-ui` (re-pinned `sha256:c0952b1e…5bb9` → `sha256:666f8a85…5f58`: Workspace/Index/Page).

## v0.15.32

### Changed

- **The SubNav strip is a supported option, not deprecated.** `<Layout sub-nav="strip">` and `ShellData::$subNavigation`, marked deprecated in v0.15.28, stay supported. Nothing else changes: breadcrumbs default to the bar, a module's pages show as PageTabs from `layout().navigation`, and the strip is opt-in. Run `kit:update plan|apply` for `core` (Page) and `shell` (Layout); the stubs change only in comments.

## v0.15.31

### Fixed

- **A PageTabs that goes away gives the tab row back.** A `<PageTabs>` inside a `<Page>` claimed the page's tabs for good, so turning it off with `v-if` (or otherwise unmounting it) left the page with no tabs at all. The claim now lasts while the PageTabs is mounted, and `<Page>` draws `layout.navigation` again once it unmounts. A new Inertia page mounts a fresh `<Page>`, so no claim carries across visits. Covered in the browser job (record frame with its PageTabs turned off and on). Run `kit:update plan|apply` for `core` (re-pinned `sha256:2faa51a6…d869` → `sha256:850e46e0…dbe8`: Page, PageTabs).

## v0.15.30

### Upgrading

- **Pages must be `PageViewModel` subclasses, or the breadcrumb bar and module tabs don't appear.** Both read the page's `layout()`, which only `PageViewModel` provides; a page rendered from a plain `ViewModel` silently got neither (and, since v0.15.28, no SubNav strip either). Extend `Tey\Kit\Features\Core\ViewModels\PageViewModel` and keep its `title()`.

### Added

- **A plain-ViewModel page warns in development.** In local and testing, `Inertia::render()` with a ViewModel that isn't a `PageViewModel` logs a warning naming the class and saying to extend `PageViewModel`. Child, widget and component ViewModels, a modal's or JSON response's `toArray()`, and a page that sets `protected bool $standalone = true` (the kit's public markdown page) stay silent; production stays silent and nothing throws. Covered by `test:page-view-model-warning`. No feature is re-pinned: `ViewModel` ships in the package.

## v0.15.29

### Added

- **The brand can set a control's edge.** `kit.brand.input` (`KIT_BRAND_INPUT`) and `input_dark` (`KIT_BRAND_INPUT_DARK`) print `--input` next to `--border`, light and dark, so an app on a tinted ground no longer prints it in its own CSS to meet the 3:1 minimum. `Brand::contrastProblems()` reads a configured edge against the brand's card (else its page) at 3:1. Unset, the brand CSS is byte for byte what it was. README, Tinted page grounds. No feature is re-pinned: `Brand` and its config ship in the package.
## v0.15.28

### Upgrading

- **The navigation defaults changed.** Breadcrumbs now default to the full-width bar under the header (`breadcrumbs="bar"`), and a module's sibling pages (`Registry::modulePage()`) show as PageTabs at the top of the page instead of the SubNav strip. Apps register nothing new. To keep the old look, pass `breadcrumbs="page"` and `sub-nav="strip"` to the Workspace Layout from your layout wrapper. A record frame that already renders its own `<PageTabs>` inside its `<Page>` keeps one row: its PageTabs claims the page's tabs. Run `kit:update plan|apply` for `core` (re-pinned `sha256:49ebcb75…a8e4` → `sha256:2faa51a6…d869`: Page, PageTabs, SettingsFrame) and `shell` (`sha256:3cddc48c…ccea` → `sha256:9fa2de58…b02b`: Layout).

### Changed

- **Module tabs come from the page's typed layout.** `SessionUiPageLayouts` fills `PageLayout::$navigation` on a page outside a settings section with the active module's pages, one `NavGroup` named for the module, ability-filtered on the server (a page the viewer may not open is not in the props at all), while one of them is current. A top-level `<Page>` in the shell draws `layout.navigation` as PageTabs above its heading; it draws none when nested, inside SettingsFrame, when the page renders its own `<PageTabs>`, or under `sub-nav="strip"`. No component reads the Registry or the shell for them. A ViewModel that sets its own navigation (a record's sections) replaces them.
- **Breadcrumbs default to the bar.** The whole trail, current page last, so a module's top page shows a trail (home › module). A page with no trail gets no empty bar. `breadcrumbs="page"` stays as an opt-in.
- **PageTabs' row scrolls sideways** when its tabs are wider than the column (at `sm` and up; a phone keeps the picker).

- **Module URL nesting.** A module owns its prefix (its primary link's suffix) and its pages sit under it. In local and testing, `Registry::modulePage()` logs a warning for a page outside it, suggesting the nested suffix (`calendar` → `bookings/calendar`); production stays silent and nothing throws. Covered by `test:module-tabs`.

### Deprecated

- `ShellData::$subNavigation` and the SubNav strip: only the Layout's `sub-nav="strip"` reads them.

Covered by `test:module-tabs` (new: the tabs are `layout.navigation`, ability-filtered, the forbidden page absent from the props), `test:shell` and the browser checks on `shell.html?module=` at 1280 and 375 (trail bar on a module's top page and a sub-page, the right tab current, no strip by default, no overflow, axe) and `&record` / `&strip`.

## v0.15.27

### Added

- **Tinted page grounds.** A theme whose page ground is tinted rather than white declares it with one token in its own CSS, `--kit-ground: tinted` (on `:root`). On it the kit's content components draw their own card (`bg-card text-card-foreground border rounded-xl`, as a dashboard widget): DataTable (one card around its tabs, toolbar, filters, rows and pages), EmptyState, Workbench, and a PageSection's content, below its header (new `surface` prop: `card` by default, `none` opts out). FormCard and the form Section were cards already. A card is never drawn inside another: Surface, Card, FormCard, Section, a dashboard widget, Dialog and Modal provide a card context (`provideCard`), and a component inside one draws none; a DataTable's rows are flat inside a card on a tinted ground. Page, PageGrid and the page chrome (header, breadcrumbs, SubNav, tabs, section headings) stay on the ground. With no declaration (the default, a white ground) nothing renders differently. `test:token-contrast` now checks the grounds' minimums for every shipped theme and a sample tinted theme (ground `#f3f5e7`), light and dark; the browser check `?tinted` renders them at 1280px with axe. README, Tinted page grounds. Re-pins `core` and `workspace-ui`.

### Upgrade

- Nothing changes until a theme declares `--kit-ground: tinted`. Run `kit:update plan|apply` for `core` (re-pinned `sha256:ce66e2ff…315a` → `sha256:49ebcb75…a8e4`) and `workspace-ui` (`sha256:29abaeef…a370` → `sha256:c0952b1e…5bb9`). To opt in, add `--kit-ground: tinted` to your theme's `:root`, set the ground (`--background`, or `--shell-ground` for the shell alone) and keep `--card` lighter, then check your `--border`, `--input`, `--foreground` and `--muted-foreground` against the minimums in the README. A page whose own markup draws a card around a kit DataTable, EmptyState or PageSection content should use a kit Card (or `PageSection surface="none"`) so the kit doesn't draw a second one.
- A host that points `@kit/ui` at a module of its own must also export `provideCard` (WidgetCard imports it); `export * from '@/components/Kit'` already does.

### Fixed

- **The notes-composer keyboard browser check no longer flakes.** It waited for Playwright's `filechooser` event, which Playwright starts catching only once the first listener is set up, asynchronously; under CPU load the dropzone's click could land first, and the chooser went uncaught though the kit had opened it (reproduced at 6x CPU throttling). The check now asserts that Enter on the focused browse button calls the hidden file input's `click()` once, as a user gesture, and adds the files with `setInputFiles`. 30 of 30 runs pass at 6x throttling.

## v0.15.26

### Fixed

- **The branded mail works in dark mode.** In a dark-mode client the lockup's dark ink sat on a dark header, a long button label broke mid-word (the theme's `.inner-body a { word-break: break-all }`, meant for URLs, applied to the button), and a light accent with dark text lost contrast once the client recoloured it.
  - **The lockup goes on its own light plate**, baked into the PNG the message embeds (`Brand::plateMailLockup()`, GD): a white rounded rectangle with a margin of a quarter of the lockup's height, made once per lockup next to Laravel's cache. The Gmail apps ignore `prefers-color-scheme` and Outlook's `[data-ogsc]` and recolour backgrounds and text, never an image's pixels, so a plate inside the image is the one thing that reads in every client. The header image is a little shorter for it (a 1152x208 lockup shows at 220x55 with its plate). Without GD, or for a PNG GD can't read, the lockup goes as before.
  - **The button is light text on a fill that holds 4.5:1**, the same in light and dark (`Brand::mailButton()`): the accent with its foreground when that is the lighter colour, else the strong accent, else ink, with white. A brand whose accent carries dark text (a light orange, say) now gets its strong accent in mail. Its label wraps only between words (`word-break: keep-all`), and the button stays inside a 320px screen. Keep labels to a short verb phrase ("Sign in again") and name the account or provider in the body copy.
  - **The layout declares `light dark`**, the kit's own copy of Laravel's base layout: `prefers-color-scheme: dark` rules for Apple Mail and iOS Mail and the same colours for Outlook's `[data-ogsc]`/`[data-ogsb]`. The footer text is `#71717a`, which holds 4.5:1 on the light page where the theme's `#a1a1aa` did not.
  - **`test:mail-render`** renders the reset mail, a sign-in-again mail and a long label, checks the plate and the button colours, and compares the render with snapshots in `browser/mail/` (`--write` refreshes them). Three browser checks open the snapshots in Chromium: axe contrast in light and dark, no label broken inside a word from 320 to 640px, and the plated lockup's ink on the dark header. The browser floor rises by three. Not covered: real Gmail, Outlook or Apple Mail clients, whose dark modes are approximated by Chromium's `prefers-color-scheme` only.
  - No feature is re-pinned: the mail views and `Brand` ship in the package.

## v0.15.25

### Fixed

- **The primary nav no longer moves pages into More when they fit.** Deciding whether every page fits, it counted a gap after the last page as well as between them, and it read the room's width rounded to a whole pixel, so a bar whose pages fit by under 2px (four pages beside search at 1024) showed More. It now counts only the gaps between the pages and reads the room's fractional width; More still appears as soon as they really overflow. Re-pins `shell`. Covered by a browser check at 1024 with four pages and an app's own search in the `bar` slot, the room set 1px wider than the pages and then 2px narrower.
- **The primary nav keeps measuring when its pages arrive after it mounts.** Its resize observer was attached once, at mount, to elements that exist only while there are pages, so a bar that mounted with no navigation and got it later never re-split on a resize. The observer now follows those elements, attaching when they appear. Covered by a browser check that hands the bar its pages after mount, then narrows the window from 1920 to 1024 and widens it again.

## v0.15.24

### Fixed

- **ButtonGroup draws its divider between segments again.** The segments' `[&>*]:border-0` reset beat Tailwind v4's `divide-x`, whose width sits under `:where()`, so two grouped page actions ("+ New booking", "Repeat a booking") read as one pill. Each segment but the last now draws a 1px right border in the outline colour, after the reset; `appearance="text"` keeps no dividers and the segment heights are unchanged. Browser checks `ButtonGroup (light)` and `ButtonGroup (dark)` (`?button-group`). Re-pins core.

## v0.15.23

### Added

- **Page purpose first: `@purpose <who>: <main job>` on every kit page ViewModel.** Each page's class docblock now states who opens it and their main job, in one line (`@purpose Returning person: sign in.`), so the kit's pages are the example. The README documents the tag beside the ViewModel standard, and docs/dashboard.md starts from the dashboard's own purpose. Docblocks only: no props, types, stubs or runtime change.

## v0.15.22

### Added

- **`kitImports()`, a dev-server plugin that loads `@kit/ui` names one file at a time.** The barrel names every kit component, and Vite can't pre-bundle an app's own files, so any page that imported from `@kit/ui` made the browser fetch all of them. On the starter's dashboard that was 216 of 320 requests. `core` now installs `resources/js/components/Kit/kitImports.js` (with `kitImports.d.ts`). In dev it rewrites `import { Button, Page } from '@kit/ui'` into imports of the files the barrel names. It reads whichever module `@kit/ui` resolves to, follows `export *`, and leaves anything it can't place on the barrel. App code doesn't change. It applies to `vite serve` only, and the starter's `vite build` output is byte-identical with it. The starter dashboard went from 320 requests and 22.07 MB to 149 and 15.56 MB. A new check fails when a kit component imports the barrel, and a browser check (`kitImports`) serves the dashboard grid in dev over the real barrel without requesting `index.ts`. docs/kit-imports.md, README. Re-pins `core`.
  **Migration:** run `kit:update` for `core`, then add the plugin after `vue()` in `vite.config.ts`: `import { kitImports } from './resources/js/components/Kit/kitImports.js'` and `plugins: [..., vue(...), kitImports()]`. The exact steps are in docs/kit-imports.md, "Migrating an app".

## v0.15.21

### Changed

- **The dashboard is two columns, main and aside, instead of a 12-column grid of spans.** `Widget::region()` (`main` or `aside`, default `main`) places each card; `WidgetGrid` renders a PageGrid `main-aside` (8 and 4 of 12 from `md`, one column below it, main first) with a Stack of cards in each column, in order, every card its column's full width. Recent activity and Notes are in main; You and People are in aside; their orders are unchanged. A region other than `main` or `aside` makes the widget an error card. Re-pins `workspace-ui`. Covered by `test:dashboard` and the browser checks at 1440, 768 and 767.

### Added

- **`Widget::kind()`: `task`, `feed`, `status` (the default) or `setup`.** Carried in the frame and `WidgetFrame`. Recent activity is the feed; Notes is a task; You and People are status. Kind never sets the region: by convention task and feed go in main, status and setup in aside, setup last, and a dashboard has one feed. Any other kind makes the widget an error card. Covered by `test:dashboard`.

### Deprecated

- **`Widget::span()` and `WidgetSpanData`.** They no longer drive the layout and are still accepted and sent, so existing widgets compile. Migrating: drop `span()` and set `region()` instead: a wide widget (`lg: 8` or more) usually returns `main`, a narrow one (`lg: 4`) `aside`. docs/dashboard.md.

## v0.15.20

### Added

- **`kit:remove <feature>`.** Lists the feature's recorded files: unchanged from the kit's copy (would delete), changed by the app (kept) or already gone. With `--force` it drops the lineage record and its finished journals and deletes only the unchanged files. It refuses a feature `kit.features` still names, one another installed lineage requires, or any unfinished update. docs/catalog.md, "Removing a feature". Covered by `test:remove-feature`.

### Fixed

- **`kit:update` no longer re-creates a removed feature.** A lineage whose feature an app took out of its `kit.features` list kept its record, and `kit:update` re-created the feature's pages, widget and migration from it. Now `kit:update plan --lineage=<feature>` refuses it and the update order skips it with a warning, both naming `kit:remove`. Covered by `test:remove-feature`.
- **The notes-composer keyboard browser check no longer flakes.** It moved focus to the dropzone while the colour select could still hand focus back to its own trigger, so Enter sometimes missed the dropzone and the file chooser never opened. It now waits for the listbox to close and for the dropzone to hold focus before pressing Enter.

## v0.15.19

### Fixed

- **The signed-in bar's pages give way to a More menu.** With many top-level pages (ten, say) the nav never collapsed above `lg`, so global search pushed the appearance toggle and the account menu out of the bar at 1440px. PrimaryNav now measures the room it has and moves the pages that don't fit into a "More" menu (the kit's dropdown menu: keyboard and ARIA as in the account menu), in their order; the current page always stays in the bar. Below `lg` the drawer is unchanged. A browser check (`shell.html`) renders the Workspace Layout with ten pages, search, the appearance toggle and the account menu at 1440 and 1024: nothing overflows, the avatar opens its menu, every page is in the bar or under More, and axe passes. Re-pins shell.

## v0.15.18

### Added

- **`kit.brand.logomark_bar` (`KIT_BRAND_LOGOMARK_BAR`), the signed-in bar's own mark.** Set, the bar (the Wordmark's `bar` tone) shows that image unfiltered instead of painting the logomark with the brightness/invert filters; unset, the bar is unchanged. Carried as `product.logomark_bar` in the shell, guest and focus shell data. README, Brand. Re-pins `shell`. Covered by `test:shell`, `test:home` and the browser check `?logomark-bar`.

## v0.15.17

### Fixed

- **kit:status finds an app's own types file when the Vite config builds its path.** The own-types check (v0.15.16) now also reads `const globalTypeFiles = [...]` handed to plugin-vue as the shorthand, and takes the file name from a string literal inside an entry's expression, as in `[decodeURIComponent(new URL('./resources/js/types.generated.d.ts', import.meta.url).pathname)]`. The `vite_global_types` step for the kit's own `kit.d.ts` reads that shorthand const too, so a config that lists the kit's types there is no longer reported as having no `globalTypeFiles`. Covered by `test:status`.

## v0.15.16

### Fixed

- **kit:status no longer reports the shell's types steps as unmet when an app types the kit itself.** An app whose own generated `.d.ts`, listed in plugin-vue's `script.globalTypeFiles`, declares the `Tey.Kit` namespaces now meets both the tsconfig types step and the `vite_global_types` step; a listed file without them, or one that is missing, meets neither. README, kit's types. Covered by `test:status`.

## v0.15.15

### Added

- **`TableQuery::noun()`, the table's record noun.** A row action confirmation without a title of its own asks "<Label> this <noun>?" ("Remove this member?"); without a noun it stays "<Label> this item?". Carried as `TableData` `noun` and passed by DataTable to RowActions' new `noun` prop. Re-pins `core`.

## v0.15.14

### Added

- **Per-message mail identity: `FluentMailMessage::as(array $brand, ?Address $from, ?Address $replyTo)`.** A mail sent on behalf of a tenant renders with the tenant's brand (header lockup or name, button colour, HTML and text footers, inline lockup from its own file) and goes from its own sender, with no global config changed. Swapping `mail.from` or `kit.brand` per tenant leaked, as Laravel's mailer keeps the configured sender for the life of the process. Replies go only to the given or brand address; the configured `mail.reply_to`, which the mailer adds to every message, is removed from that message. `Brand::mailFor($brand)` builds the per-message `mail.brand`, and `mail.brand` now carries `name` (the lockup's alt text). The mail views take an optional `brand` prop and fall back to `mail.brand`. docs/mail.md, "One message's own identity". Covered by `test:mail-message-identity`.

### Fixed

- **A workspace's mail no longer also replies to the product's support address.** With an identity resolver (`FluentMailMessage::resolveIdentityUsing`, used by the settings feature's workspace mail identity), Laravel's mailer still added the configured `mail.reply_to` beside the workspace's reply-to. That message now replies only to the workspace's reply-to, or to no one when the workspace has none. Covered by `test:mail-message-identity`.

## v0.15.13

### Added

- **`kit.brand.lockup_scope`** (`KIT_BRAND_LOCKUP_SCOPE`): `guest` (the default) shows the lockup on guest and focus pages only, `everywhere` in the signed-in bar too. Covered by `test:home`.
- **`test:brand-assets`**: kit:brand's stroke detection and renderer choice, and a render with whatever renderer the machine has.

### Changed

- **The lockup no longer goes in the signed-in bar by default.** With `KIT_BRAND_LOCKUP` on, the bar showed the lockup at full width (`max-w-none`), so a long workspace name overflowed the row, the page and the breadcrumbs. The bar now keeps the mark unless `lockup_scope` is `everywhere`, and there the lockup is capped (16rem, 45vw on a narrow screen) and truncates, so the switcher still shrinks. The bar keeps `[data-shell-product-name]` with the lockup on (visually hidden), where it used to drop it. A browser check (`?lockup-bar`) holds a 120-character product and workspace name at 1440 and 768 with no overflow. Re-pins shell.
- **kit:brand handles a stroked logomark.** ImageMagick's own SVG renderer draws no strokes, so a stroked mark came out as a dot. kit:brand now detects strokes (attributes, `style` and `<style>`), renders a stroked mark with `rsvg-convert` when Imagick has no librsvg, and otherwise stops with how to outline the strokes or what to install. README, "kit:brand".

## v0.15.12

### Added

- **`Action::$description`, a line under a row action's label in its menu.** RowActions shows it under the item's label, muted, on one line truncated with an ellipsis, and makes it the item's accessible description (`aria-describedby`). For rows that share a label: mcp Connections' grant removals all read "Remove", each described by its grant. Also on the TypeScript `Action` and `ActionDescriptor` types. Re-pins `core`.

### Changed

- **Confirm titles are short.** A row action's confirmation title is "<Label> <noun>?" ("Remove permission?"); the record's name goes in the confirm body, where it wraps, never in the bold title. This reverses v0.15.10's "<Label> <record>?". A `confirm` without a `title` now asks "<Label> this item?" and RowActions names the record in the Dialog's body. mcp Connections' grant removal confirms "Remove permission?" with the grant and the assistant in its body. Re-pins `core`.

### Fixed

- **Split button: both segments line up.** The primary segment's label sat 2px above the menu segment's chevron (a small Button's fixed `h-8` against the trigger's padding). ButtonGroup's segments now share one height, `items-center`, a 20px line and `py-2`. Re-pins `core`.

- **PageEnd sits 32px below the content again.** Since v0.15.6 it took only the Page's 24px gap; inside a Page (not `flush`) it now adds 8px on top, as its old `mt-8`. Re-pins `core`.

## v0.15.11

### Added

- **`Registry::replaceWidget()` and `Registry::withoutWidget()`.** An app puts its own widget in a registered widget's slot by key (such as its own activity feed in place of `kit.activity`), keeping the slot's order and ability unless it sets them, or leaves a widget out. Either works whichever registers first; replacing a key nobody registers fails when the widgets are read. `kit.activity` doesn't step aside on its own when an activity-feed package is installed. See docs/dashboard.md. Covered by `test:dashboard`.
- **`kit.brand.copyright`** (`KIT_BRAND_COPYRIGHT`, default true). Both footers' identity line now reads `© {year} {identity}`, so the web footer reads "© 2026 Product · Built by Tey Labs Inc."; false leaves the © and year out. The mail header keeps the plain identity (`mail.brand.identity`); the mail footer reads the new `mail.brand.footer_identity`. Covered by `test:brand`.
- **`test:token-contrast`** computes every text/surface pair of the kit's default tokens in `kit.css` (light, `.kit-theme-light` and dark) and fails below 4.5:1.

### Changed

- **The default credit organisation is "Tey Labs Inc."** (`KIT_BRAND_CREDIT_ORG`), where it was "Tey Labs".
- **The kit's default tokens meet WCAG AA.** `--muted-foreground` is `hsl(0 0% 41%)` (was 45.1%) in the light defaults and `.kit-theme-light`: 5.07:1 on `--muted` (was 4.35:1), 5.53:1 on the background. `--destructive` is `hsl(0 74% 42%)` light (was `hsl(0 84.2% 60.2%)`, 3.8:1) and `hsl(0 72% 51%)` dark (was `hsl(0 84% 60%)`): 6.13:1 and 4.59:1 with the `--destructive-foreground` text. Re-pins core: an app's published `kit.css` reports as changed and needs re-publishing with `kit:update`.
- **The People widget's list is named "People list".** Its ScrollList region shared the card's name, "People", so the page had two landmarks with one name (axe `landmark-unique`). A new browser check (`dashboard.html`) runs axe (WCAG 2.2 AA, color-contrast) over the grid with every kit widget on, light and dark. Re-pins workspace-ui.
- **The Delete workspace warning mentions notes only with the notes feature installed.** `DeleteWorkspaceViewModel` carries `removes` (settings, notes when adopted, invitations), which the page joins. Covered by `test:lifecycle-pages`.
- **The dashboard's welcome card names the workspace.** It reads "Welcome to {workspace}, {first name}." and "Your workspace is ready.", where it said "Welcome to {APP_NAME}", so a white-label host no longer shows the platform's name. `APP_NAME` is the fallback when the workspace has no name.
- **The notes composer attaches files through BulkDrop.** The kit's dropzone (drop, paste or browse) replaces `FileInput`'s native file chooser, with the same per-file list, Remove buttons, file limit and request. Choosing files with browse replaces the selection rather than adding to it; drop and paste add. The colour select was already `InputSelect`, but it was bound one way to the default, so picking another colour (mouse or keyboard) never stuck; it now keeps the choice. A new browser check (`notes.html`) runs axe with WCAG 2.2 AA tags and color-contrast on the composer, light and dark, and drives the select and the dropzone by keyboard. Re-pins notes.

## v0.15.10

### Added

- **Row actions come in two variants, `split` and `overflow`** ([docs/data-table.md](docs/data-table.md)). `split` is the split button: the primary action joined to a chevron menu in a ButtonGroup. `overflow` is the previous layout: quiet inline actions plus a "…" menu. Choose per use with `<RowActions variant>`, `<DataTable :row-actions="{ variant }">` or `TableQuery::rowActions(variant: ...)` (`TableData` `rowActions`). Without a choice, a row with exactly one primary action plus menu items is split and any other row overflow; an explicit variant always wins. Both keep the trigger's "Actions for <row>" name, the in-flight guard and `aria-busy`, the disabled `reason` and the red-only-on-confirm rule. Browser tests (`?row-variants`) cover both. Re-pins `core`.
- **`Action::$ariaLabel`, an optional accessible name.** RowActions, ActionBar and BulkBar render it as `aria-label`. Without it, RowActions names each action "<Label> <row>" from the trigger's row label.

### Changed

- **Row action labels are verbs.** A confirmation without a `title` asks "<Label> <record>?", and the Dialog wraps the title and body in full (never truncated). A visible row action label over 24 characters or 3 words is clamped with an ellipsis and its full `title`, and warns once in development: "row action labels are verbs; put the record in the confirm". ScrollListRow's trigger now reads "Actions for <title>". Re-pins `core`.
- **mcp Connections: grant removals are labelled "Remove".** Each is named "Remove <grant>" and confirms "Remove the '<grant>' permission from <assistant>?". Revoke stays "Revoke". The controller is PHP, so no catalog byte changes.

### Fixed

- **Error page: no gap between the message and its recovery link.** v0.15.9's `Stack` used `gap-2`, 8px more than v0.15.4; it is `gap-0`, so the link sits directly under the message as before. Re-pins `workspace-ui`.

## v0.15.9

### Fixed

- **Error page: the recovery link sits under its message again.** Since v0.15.5 the Page gap put 24px between the message and its link; they are one group, now a `Stack` (`gap-2`, items at the start).

## v0.15.8

### Fixed

- **`kit:update claim` no longer refuses beside a sibling already at its new catalog bytes** (#717). The claim plan compared each owned file of the lineage with its recorded bytes, while the update plan compares it with the catalog, so a file the app had already moved to the new release blocked the claim of another, and that sibling then blocked the update. The claim now treats an owned file whose bytes equal its target catalog bytes as converged and records it at those bytes; a file that differs from both still blocks the claim. The adopt-in-place check covers both. No catalog bytes change, so nothing is re-pinned.

## v0.15.7

### Added

- **Row and bulk actions guard against a second activation while their request is in flight** (#720). In RowActions, once an action's visit starts, every action of the row (inline, lone or in the menu) does nothing until the visit finishes, and the running control is `aria-busy`. In BulkBar, a second activation (a click or a Confirm) during the visit sends nothing, and the bar is `aria-busy`. ActionBar already guarded its own visits.
- **A disabled action shows its `reason`** (#720). The descriptor's existing `reason` field is the "disabled reason" asked for in #720; no new field is added. In RowActions, ActionBar, BulkBar and their menus, a `disabled` action with a `reason` uses `aria-disabled` instead of the `disabled` attribute, so it keeps hover and keyboard focus. It shows the reason as a tooltip (`title`) and is described by it (a visually hidden element on `aria-describedby`). Choosing it does nothing, and its menu stays open. RowActions now honours `disabled`, which it ignored before. Browser tests (`?inflight`) cover both. Re-pins `core`.

## v0.15.6

### Changed

- **A destructive action is never a danger button in a row or action bar.** RowActions drew a lone destructive action (Revoke, when it is the row's only action) as a filled red button. It is now the same quiet ghost `sm` button as the other inline row actions. Red appears only on the confirm Dialog's commit and as the text of a destructive item in an overflow menu; ActionBar and BulkBar already followed this. A destructive action still asks in the danger Dialog. A browser test covers the lone Revoke and its Dialog. Re-pins `core`.
- **Compact auth cards keep their tight groupings under the page gap.** v0.15.5's `<Page>` gap (`gap-6`) moved a few blocks inside the guest and consent cards apart: a flashed status under the Login and Register heading (16px to 24px), the consent page's scopes under its request (16px to 24px), and Deny away from Approve (12px to 24px). Those pairs now group in a `<Stack>` (`gap-4`, and `gap-3` for Approve and Deny), so the cards render as in v0.15.4 with no margins back ([docs/page-rhythm.md](docs/page-rhythm.md), "Compact auth cards"). Re-pins `session-ui` and `mcp`.
- **A flashed status spans the Login and Register card again.** Since v0.15.5 `<Page>` is a flex column, and Alert's `self-start` (there so an Alert keeps its own height in a stretching row) made the status hug its text. The two auth statuses take `self-stretch`; Alert itself is unchanged. Re-pins `session-ui`.

## v0.15.5

### Added

- **Page rhythm: `<Page>` gaps its visible direct children (`gap-6`), and components carry no outer margins** ([docs/page-rhythm.md](docs/page-rhythm.md)). The trail and the header are one head block (`data-slot="page-head"`, `gap-2` inside it). Out-of-flow children (absolute, fixed, hidden, a closed dialog, a portal) take no gap. `<Page flush>` turns the gap off, for one full-bleed child (a Workbench, a SplitPane).
- **`Stack`**, the vertical rhythm primitive (`flex flex-col gap-4`), and **`PageSection`**, one titled region of a page (a `<section>` with a SectionHeader above its stacked content).
- **`PageGrid` and `PageGridItem`**: 12 columns from `md`, stacked below it, with the presets `main-aside` (8 and 4), `halves` and `thirds`, and a cell's `span` (1 to 12).
- A browser check (`?rhythm`) that guards the gap: equal gaps between a Page's in-flow children, none for absolute, fixed, hidden, dialog and teleported ones, none under `flush`, and the PageGrid's columns at 1280px and its single column at phone width.

### Changed

- **`BlockStack` is renamed `Stack`.** `BlockStack` stays for one release as a deprecated alias that renders a Stack (with a development warning); it is removed in the next release. The kit's pages import `Stack`.
- The header no longer has `mb-6`, the trail no longer has `mb-2`, PageEnd no longer has `mt-8` (its marker is out of flow while hidden, and it measures the content's end from the last in-flow sibling before it, past hidden, absolute and fixed helpers), and PasskeyOffer no longer has `mb-4`: the shell's content column (Workspace/Layout) now gaps the offer and the page (`flex flex-col gap-6`).
- The kit's own pages carry no outer margins on a Page's children (the guest and invitation pages, Search, the Dashboard's welcome card, settings Email, the mcp consent page), and the redundant `<Stack class="gap-6">` wrappers under a Page are gone.

### Migration

- Replace `BlockStack` with `Stack` (same props and markup): `import { Stack } from '@kit/ui'`. A host that points `@kit/ui` at its own module exports `Stack` (BlockStack is no longer imported by the kit's pages).
- Remove outer margins (`mt-*`, `mb-*`, `my-*`, `space-y-*`) from a Page's direct children: the Page's gap now adds to them. A wrapper `<Stack class="gap-6">` that was a Page's only child can go; keep it where it sets a different rhythm.
- A page whose content is one full-bleed child that must sit flush under the header (a Workbench, a SplitPane) passes `flush`.
- A child that is in flow but empty (a zero-height mount point) now takes a gap: render it with `v-if`, or position it out of flow.

## v0.15.4

### Fixed

- **Row actions are quiet in every DataTable and ScrollList.** RowActions drew inline actions as filled secondary buttons and its menu trigger as a "…" text button. Inline actions are now ghost `sm` buttons and the trigger is a ghost ellipsis icon, still named "Actions for <row>".
- **The danger tone follows `destructive` alone.** RowActions and BulkBar opened every confirmation in a danger Dialog, so a confirm-gated but harmless action (Suspend, Make owner) looked like a delete. They now use the neutral Dialog unless the action is destructive, as ActionBar already did.
- **People: Make owner is no longer destructive.** Concierge flags Transfer ownership as destructive, so the People menu coloured Make owner red beside Remove. The kit's PeopleTable now sends it as a plain action; it is a role change, and the page's own dialog still asks for the workspace's name and a password. `test:people-suspend` checks the flags, and three browser tests cover the quiet styling, the menu tones and the Dialog tones.

## v0.15.3

### Fixed

- **A failing dashboard widget no longer aborts the request under row-level security.** With RLS on (PostgreSQL), a workspace request is one transaction, and a failed statement aborts it. A widget whose query failed became its error card, but every later query in the request then failed with `25P02` (current transaction is aborted). Since 0.15.1 defines capabilities declared in an app provider's `boot()`, widgets that were silently hidden before now run, which exposed this. Each widget, and its visibility check, now runs in a savepoint (`Core\Savepoint::run`), which is rolled back on failure. Outside a transaction nothing changes. `test:rls` covers a caught failure mid-request with and without the savepoint.

## v0.15.2

### Fixed

- **`kit:preflight` runs `standards:preflight` without `--strict` again; `kit:preflight --strict` opts in.** 0.15.1 made every failed standards check fail the deploy, which promoted host-dependent advisories (`queue.failed-store` on Laravel Cloud's managed queue passes locally and fails only on the host) into deploy failures nobody could see before deploying. Blocking checks and row-level security problems still fail closed.

## v0.15.1

### Fixed

- **`kit:preflight` fails closed on any problem.** A row-level security problem, an RLS probe that throws, and any failed tey/standards check (it now runs `standards:preflight --strict`, so a non-blocking failed check fails the deploy too; groups not opted into enforcement still don't) each exit non-zero. New check: `test:preflight-exit`.
- **A capability declared in a provider's `boot()` is defined.** The kit defined Pennant features during its own boot, before an app's providers booted, so a capability an app declared in `boot()` stayed undefined (off) and every route behind it was a 404. Features are now defined once the app has booted. Declare in `register()` all the same.

### Documented

- Pennant stores each workspace's resolved capability default: after changing `kit.capabilities`, run `pennant:purge` (README, Capabilities and Pennant).

## v0.15.0

### Added

- **PostgreSQL row-level security as a second tenant lock (opt-in, minor).** `kit.tenancy.rls.enabled` (`KIT_RLS`) is off by default. It applies to PostgreSQL only; on other drivers it is a no-op and the database enforces nothing. See docs/rls.md.
  - `Rls::protect('table')` (in a migration, as the owner) enables and forces RLS and creates the `kit_workspace` policy. `Rls::unprotect()` reverses it.
  - `Workspaces::run()`, and so every workspace request through `ResolveWorkspace`, runs in one transaction that carries the workspace id with `set_config(..., true)` (SET LOCAL). The kit never issues a session-level SET, and a nested run restores the outer id.
  - Queued jobs run through `RlsQueuedHandler`, in one transaction carrying the workspace spatie restored. A job with no workspace fails closed (`rls_workspace_required`) before `handle()`. `NotTenantAware` jobs run with no workspace id.
  - `php artisan kit:rls:role <role>` creates or reshapes the runtime role on the admin connection: NOBYPASSRLS, NOSUPERUSER, NOINHERIT, DML grants (no TRUNCATE) and default privileges. The password comes from an environment variable. `Rls::grantRuntimeRole()` does the same from a migration.
  - `kit:preflight` fails when the runtime role is a superuser, has BYPASSRLS or owns a table, when it is the admin connection, or when a table with `workspace_id` lacks the policy and isn't in `kit.tenancy.rls.except`.
  - New check: `test:rls`, PostgreSQL only, in CI's PostgreSQL job. Not covered: a real pooler, Octane, Horizon, Laravel Cloud, and the kit's own feature tables under RLS.

## v0.14.1

### Fixed

- **`runs_read` is served exactly when it is listed.**
  - **Before:** `Registry::mcpTools()` always included it, so the kit's call path, consent and an app's own index (`/llms.txt`) disagreed with the server's tool list, which hid it while no queued tool was served.
  - **Now:** `mcpTools()` leaves out a tool that implements the new core `ServedBeside` contract unless its static `served()` says yes. `runs_read` is served only beside a queued tool, and everything reading `mcpTools()` agrees.
  - **New:** `configuredMcpTools()` gives the list before that step (what `kit.mcp.tools` leaves on).

## v0.14.0

### Added

- **Extendable General settings ViewModel (#679).** `EditSettingsViewModel` is no longer `final`.
  - An app subclasses it with its own prop methods and registers it with `EditSettingsViewModel::extendWith(AppSettingsViewModel::class)`. The settings page then gets the app's class.
  - The generated type is one type for the page: the kit's props plus the app's.
  - A class that isn't a subclass is refused, and `null` restores the kit's own.
  - The constructor is now `final`, so the kit can always build the subclass.
  - New check: `test:settings-view-model`.

## v0.13.0

### Added

- **Nested ViewModels (#676).** The new `ComponentViewModel` is a ViewModel for a child component rather than a page.
  - The parent returns it from a prop method, and the page passes it on with `v-bind`.
  - The component declares the child's generated type.
  - Children, nullable children and `list<Child>` are typed as references to the child type, and the payload nests them. `TypeScriptLiteralCheck` now pins this.

## v0.12.0

### Added

- **Marked tweaks: tweak in the app, graduate when proven.** An edited kit file whose first five lines carry `kit: tweaked <reason>` is a deliberate app tweak, not drift.
  - `kit:status` shows it as `tweaked` with its reason (`tweaks` in `--json`).
  - The new `kit:status --check` exits 1 on any unmarked edit and passes marked tweaks.
  - `kit:update` keeps a marked tweak the way `kit:update keep` does: it is released to the app untouched, flagged under `tweaked` in the plan, and later upstream changes are reported under `held`. Hand it back with `kit:update claim`.


## v0.11.2

### Fixed

- **No "your password was changed" mail for a first password.**
  - **What changed:** an account's first password is logged as `password_set` ("Password set") and mails nobody. Every later change is still mailed as `password_changed`.
  - **Before:** since v0.10.0, a brand-new owner or an invitee setting their first password through the reset link was told their password had changed.
  - **What counts as first:** an account with no password before (null or empty), or one marked with `SecurityLog::awaitFirstPassword($user)`. Use the mark for an owner provisioned with a random password and sent a reset link; the first set clears it.
- **No bare "#" in the fallback line.** The "If you're having trouble clicking…" line under a mail's button now appears only when the button has a real `http(s)` link. A Deliver preview or "Send me a test", whose button has no link yet, shows no fallback line instead of a bare `#`.


## v0.11.1

### Added

- **Deliver: history as headless data, for an aside feed.** `Kit/Deliver/deliveryEvents` turns `state.deliveries` into one feed event per delivery, newest first.
  - **Kind:** scheduled, sending, sent, bounced, failed, unconfirmed or cancelled. A delivery with a bounced or complained address is `bounced`, and its `bounced` field lists those addresses.
  - **`at`:** when it was sent, else when it is due or was created. No cancel or bounce time is invented.
  - **Also carried:** the entry itself and its actions.
  - **Feed library:** it renders nothing and depends on none, so an app composes it into its own feed (an activity feed, say).
  - **Resend from the aside:** `DeliverPanel` now exposes `resend(entry, action)`, which fills the form as the built-in Resend does.

### Changed

- **Deliver: the form is on a card, and the history is optional.** `DeliverPanel` draws its form on a kit `Card`. A new `history` prop (default `true`) leaves the built-in `DeliveryHistory` out (`:history="false"`) for an app that shows the history beside the form instead. `DeliveryHistory` stays as the fallback for apps without a feed.

## v0.11.0

### Added

- **Queued runs for slow MCP tools** (`mcp.queued`).
  - **`QueuedCapabilityTool`:** a `CapabilityTool` that, after the usual consent, arguments, confirmation and replay, stores a run and answers at once: `{status: "queued", run, poll_after_seconds, expires_at}`.
  - **The job:** `call()` runs on the queue in the run's workspace. It can report `progress(step, done, total)`.
  - **`runs_read`:** returns the run's status, progress, result, failure code or expiry. It reads only the person's, connection's and workspace's own runs (anything else is `not_found`) and is re-admitted under the run's ability.
  - **Re-check:** the job re-checks the live connection before it runs.
  - **Replay:** a retry with the same `intent_key` gets the same run.
  - **New:** the `kit_mcp_runs` table (migration stub), `kit.mcp.run_ttl` (24 hours), `kit.mcp.run_poll_after` (5 seconds), and the `ToolRunFinished` event. `runs_read` is listed only while a queued tool is registered. See docs/mcp-tools.md.

### Changed

- `CapabilityTool`'s admitted call is now the `admitted()` hook, which runs `call()` through `perform()`. Tools that only implement `call()` are unchanged.

## v0.10.0

### Added

- **Security mail** (session-ui). The account owner is mailed when their password changes, their email address changes (sent to the old address, naming the new one), two-factor is confirmed or turned off, recovery codes are regenerated, or a passkey is added or removed. It's one `SecurityNotice`, sent from `SecurityLog`. It's security mail with no manage link, says when and from where, and offers Reset password. `kit.security_mail` (`KIT_SECURITY_MAIL`) turns it all off, and a failed send never stops the change. New-device sign-in alerts aren't included (see docs/mail.md).

### Upgrading

- **Apps on session-ui start sending these mails.** Set `KIT_SECURITY_MAIL=false` to keep the old behaviour. An app that already mails these events itself should turn one of the two off.

## v0.9.2

### Fixed

- **Docblock literal types come out as literals, not `unknown`.** Spatie's transpiler writes `@return 'queued'|'running'`, `@param 1|2 $level` and an array shape's literal field as `unknown`. The kit's `ViewModelTransformer` and the new `AttributedDataTransformer` (in place of Spatie's `AttributedClassTransformer`) use `LiteralTypesTranspiler`, which emits the literal union. Register both in your app's `typescript-transformer` config to get the same. The kit's own `kit-types --check` now also fails on any property generated as bare `unknown`. The kit's shipped types are unchanged.

## v0.9.1

### Fixed

- **Public/Markdown has a typed ViewModel.** `PublicMarkdown::page()` renders `Tey\Kit\Features\Shell\ViewModels\PublicMarkdownViewModel`, and the page declares `defineProps<Tey.Kit.Features.Shell.ViewModels.PublicMarkdownViewModel>()`, so the standards rule `vm.typed-pages` no longer flags a kit file in every app. The props are unchanged. Re-publish the page (`kit:add` refreshes it) and regenerate your TypeScript types.

## v0.9.0

### Added

- **Workspace mail identity** (settings feature). The new Settings → Email sending section has these parts:
  - a sender name (by default the workspace's name);
  - the from address: the platform address, or the workspace's own domain on a `send.` subdomain, created at Resend with its DNS records shown, a Check now button and a pending/verified/failed status;
  - Reply-To: the sending member (`->sentBy($user)`), the platform's fixed address, or a custom address.

  Every `FluentMailMessage` built in a workspace resolves it in one place, `FluentMailMessage::resolveIdentityUsing()`, which the settings feature registers. Until a domain is verified, mail falls back to the platform address with the custom sender name. MCP gets `workspace_mail_identity_read`. See docs/mail.md.

### Upgrading

- **Workspace mail now goes out under the workspace's name.** With the settings feature, mail built inside a workspace is from "<workspace name>" at the platform address. Replies go to the member set with `->sentBy()`, or else to `mail.reply_to`. An explicit `->from()` or `->replyTo()` still wins.
- **Migration and page.** Run the new migration `0001_01_02_000403_create_workspace_mail_identities_table` and publish `Workspace/Settings/Email/Page`.
- **Custom domains** need `RESEND_DOMAINS_KEY` (or `services.resend.key`) set to a Resend key that can manage domains.

## v0.8.1

### Fixed

- **Mail with a button has Laravel's standard fallback line again.** `FluentMailMessage` now fills the layout's subcopy slot like Laravel's own notification template: "If you're having trouble clicking the "…" button, copy and paste the URL below into your web browser:" with the link, in both the HTML and text parts. The primary action is `action()`, or else the first filled button (secondary links don't count). It uses Laravel's lang key, so an app's translation applies. Unlike Laravel's `@lang` replacement, the button label is escaped like every other block.

## v0.8.0

### Changed

- **A conflict on an Inertia visit is a validation-style error, not JSON (breaking).** Any registered refusal code that answers 409 (`stale_write`, `stale_settings`, `deliver_stale`, `connection_*`, …) now answers an Inertia visit with a redirect back and `errors[<code>]` = its registered message, in the visit's error bag (`X-Inertia-Error-Bag` is respected). A `useForm` keeps the person's edits and reads the conflict from `form.errors.<code>`. Before, `stale_write` came back as raw JSON, which a plain `useForm` showed as Inertia's error modal, and every other 409 code replaced the page with the error page, losing the edits. JSON requests (`useHttp`, `fetch`, the API) and MCP still get the 409 JSON, so `useSubmitForm`, `httpSubmit`, row autosave and the Workbench layout and reorder endpoints are unchanged.
- **`FormActions`, `FormCard` and the Workbench read the conflict from `form.errors`.** A conflict code in a `useForm`'s errors blocks Save ("Reload to see the latest version before you save"), the status line shows its message, and the Workbench shows its conflict alert with the edits kept. New helpers in `formFrame`: `isConflictCode()` and `formConflict()`.

### Documentation

- **ViewModels are eager by design.** `only` trims what a partial reload sends, not what it computes. A prop that is expensive, or only needed on a partial reload, returns `Inertia::optional()`, `defer()`, `merge()` or `scroll()` from its method (the ViewModel docblock).
- **`useForm` first.** `docs/submit-form.md` and the `submitForm` header: your own UI saves through a visit; `useSubmitForm` and `httpSubmit` are for the allowed non-Inertia targets (a third-party or public API, upload signing, a socket or run transport, typeahead), with a one-line reason at the call.

### Upgrading

- Code that caught the stale write on an Inertia visit in `onHttpException` (reading `{ error: 'stale_write' }` with `errorJson`) moves to `onError` and reads `errors.stale_write`.
- A shared visit helper that turns `onHttpException`'s status into a failure (for example `failureFromStatus(response.status)`) no longer sees a 409 on a visit: it arrives in `onError` as `errors.<code>`. If the helper shows conflicts differently from field errors, check for a conflict code there (`isConflictCode()` / `formConflict()` from `formFrame`). Code that rendered `stale_settings` or another 409 code's error page now gets the error on the form.
## v0.7.66

### Fixed

- **A `Button` with a `mailto:`, `tel:` or `sms:` href is a plain link.** Without `external` it went through Inertia's Link, which turned `mailto:sam@example.test` into a broken relative URL. These schemes now always render a plain `<a>`, as `external` does.

## v0.7.65

### Changed

- **`DeliverPanel` confirms before a real send.** Send, Schedule and Resend open the kit Dialog: "Send to Robin Vale and Sam Lee?", with the recipient count (and how many are Bcc), the time when scheduled, and every address. Nothing posts until it is confirmed; Cancel sends nothing. "Send me a test" and Preview stay one click.

### Added

- **Typed To addresses for a delivery**, for a customer whose contact has no email on file. The panel has "Other recipients (To)", posted as `to_other`; `cc_other` is accepted too, over HTTP and MCP. A typed address must be a valid email. Contacts picked as To or Cc must still be live contacts, so a deactivated contact is still refused, not sent. Resend puts an earlier typed To back in the field.

### Fixed

- **`deliver_send` and `deliver_resend` over MCP failed every time** with `operation_failed`: they read `intent_key` from their arguments, which the gate strips before `call()`. Nothing was sent. They now read it from the new `CapabilityTool::intentKey()`, which returns the running call's intent_key (null without one) while the operation's arguments still never carry it. A check now refuses any tool that reads `$validated['intent_key']`. (#660)

## v0.7.64

### Added

- **Deliver's Vue pieces**, in core under `Kit/Deliver/` (they need the `deliver` feature's server):
  - `DeliverPanel`: pass it the `DeliverState` as `state`. It offers the subject's live contacts as To, Cc or "Not on this send"; the workspace's internal copies ticked as Bcc, plus other Bcc addresses; the default subject and message, editable for this send; and When: now, tomorrow at 8:00 (the person's time) or a chosen date and time, never in the past. It has Send or Schedule, Preview, and "Send me a test". While the server sends Send disabled, its reason shows instead. Every post carries the revision (in the action's URL) and one claim key per intended send.
  - `DeliveryPreview`: the email the server rendered, in a fully sandboxed iframe (no scripts, forms, navigation or same-origin access), with the subject and whether the document is attached or linked.
  - `DeliveryHistory`: each delivery's state ("Not confirmed" for `unknown`), who sent it and when, the channel, every address with its provider status, and its note. Cancel and Revoke link post directly; Resend fills the panel from that delivery and offers to turn off the earlier link.
  - `deliver.ts`: the types and the headless helpers (`buildDraft`, `tomorrowMorning`, `requestPreview`, `claimKey`).

## v0.7.63

### Added

- **`deliver`, an opt-in feature: email a finalized subject to its customer.** Server, routes and MCP tools; the Vue pieces follow in the next release. Requires `finalize`. Register a definition with `app(Deliveries::class)->register(Delivery::define('report.deliver')->…)`:
  - `notification(fn ($subject, DeliveryMail $mail) => new YourNotification($mail))`: your own Notification, whose `toMail()` must return a FluentMailMessage (anything else is refused). The preview and the send both call its `toMail()`, so what is previewed is what is sent; the kit adds Cc, Bcc, the attachment and the test marker.
  - `attachment(fn) => DeliveryAttachment`: the document. Over `maxAttachmentBytes()` (10 MB by default) it is linked, not attached.
  - `recipients(fn)`: the subject's LIVE contacts. To and Cc must be among them, so a contact who left is refused, not dropped. `internalCopies(fn)` and `defaults(fn)` are your workspace settings, editable per send.
  - `finalizeFlow('report.finalize')` gates sending on it and records the finalization sent. Or pass `gate(fn): true|string` for subjects that never finalize; a gate that throws refuses.
  - `version(fn)`, `can(fn)`, `url(fn)`, `linkDays(30)` and `customerPage(fn)` complete it.
- **`DeliveryDesk`** has the operations, the same for HTTP and MCP:
  - `state`, `preview` (nothing written; its button goes nowhere) and `attachment` (inline, never cached);
  - `send`, now or at `send_at`;
  - a test `send` to the sender only, marked `[Test]`, with no link;
  - `resend` (a new row; it may revoke the previous link), `cancel` and `revoke`;
  - `recordEvent` for your provider's webhooks (delivered, bounced or complained, per address; duplicates are ignored);
  - `open` for the customer link.
- **At most once.** Every send carries a claim key, unique per workspace; the same key again answers the same delivery. A send the provider never confirmed is `unknown` and is never sent again. Every write carries a revision, and a stale one is refused with `deliver_stale` (409).
- **Scheduled sends are rows**, swept every minute by `kit:deliver-sweep`, which the kit schedules; your scheduler must run. A due row is claimed atomically, so only one worker sends it. The sweep then re-checks the gate, the version, the sender's access and the recipients, and sends or cancels with a reason. A row stuck mid-send for 10 minutes becomes `unknown`. Un-finalizing a subject cancels its scheduled sends.
- **The customer link** is a temporary signed route with a per-delivery token, stored only as a sha256 and revocable. It answers 404 when expired, revoked, tampered or unsigned; it is never cached, never indexed and sends no referrer. The first open is recorded, and nothing tracks the email itself.
- **Events:** `DeliverySent`, `DeliveryCancelled` (reason, and whether the kit did it) and `DeliveryBounced`. Your app tells the owner, the creator or the sender from these.
- **Permissions:** `deliver.read`, `deliver.send` (send, schedule, cancel) and `deliver.resend` (resend, revoke a link) on `workspace.deliver`; owner and admin send, viewers read. MCP tools: `deliver_read`, `deliver_preview`, and the destructive `deliver_send`, `deliver_resend`, `deliver_cancel` and `deliver_revoke_link`.
- **Migration:** `create_kit_deliver_tables` (block 9). Run `php artisan migrate` after adopting `deliver`.

## v0.7.62

### Added

- **`Checklist` `#body="{ item }"` slot**: a step's own content, such as an inline editor, under its label and errors and above its fixes, in both variants. Map step keys to components in an object (`<component :is="editors[item.key]" v-if="editors[item.key]" v-bind="steps[item.key]" />`) rather than branching on the key. It renders for every step, done ones included; hide it there yourself if you want to.
- **Finalize step warnings**: `Step::…->warnings(fn ($subject) => ['No subject photos.'])` adds non-blocking notes, sent as `GateStep.warnings` and drawn by `Checklist` (`ChecklistItem.warnings`) in the warning colour. They never block Confirm or completion.

## v0.7.61

### Added

- **`Checklist variant="steps"`**: the same server rows drawn as a numbered vertical stepper for a page given over to a gate. Each step has a 32px marker (filled with a check when done, ringed in the primary colour when current, outlined with its number otherwise), joined by a rail that fills from the top while every step so far is settled. Titles are `text-lg` semibold with the detail beneath, and each step body has room for its fixes. The `actions` slot becomes the rail's last step, titled with the new `finalLabel` (a finalize gate's "Finalize", holding `FinalizeControl`). `variant="list"`, the compact list, stays the default.

### Fixed

- **`ButtonGroup` segments have the paper fill again.** Default-appearance segments were transparent, so over an off-white page header they looked unfilled beside the menu trigger. The segment wrapper now has `bg-paper`, like the trigger. `appearance="text"` stays transparent.

## v0.7.60

### Added

- **Finalize keeps the printed fields of related records.** A flow declares them with `->snapshot(fn ($subject) => ['customer.name' => …, 'customer.address' => …])`: named, normalised scalars (integers, strings, booleans, null; amounts in minor units), at most 50. Finalizing stores a frozen copy of exactly those values on the finalization, with a hash per key, so a finalized invoice prints what was certified after the customer is edited. Everything else about a finalization stays hashes only.
- **`FinalizeGate::snapshot($flow, $subject)`** returns those values while the subject is finalized (null otherwise) for the app to print, and **`FinalizeGate::drift($flow, $subject)`** names the keys whose live value has changed since, for "details changed since finalizing". Taking the new values means un-finalizing and certifying again; an un-finalized row keeps its snapshot as history.
- **Migration:** `add_snapshot_to_kit_finalizations` adds the nullable `snapshot` and `snapshot_hashes` JSON columns. Run `php artisan migrate` after updating. Flows without a snapshot are unchanged.

## v0.7.59

### Changed

- **`Checklist` fixes look the same and can be selected.** An item's `action` now renders as a small button, the same as its descriptor `actions`, instead of an underlined link. **If an app relied on the link look**, use the `#item` slot. Every fix sits in a wrapper with `data-step-action="<item key>:<action key>"`, so tests and pages can find "Confirm" without matching its text.

### Added

- **`Checklist active="turn"`** draws the active step as a still primary ring, not a spinner, for a step a person does next ("Summary reviewed", "Certify and finalize"). The default, `running`, still spins for work in progress.

## v0.7.58

### Added

- **The finalize gate's Vue pieces.** `Checklist` items may carry `errors` (each with an optional `field` and fix `url`, drawn under the label until the step is done) and `actions` (server action descriptors, drawn as small buttons). Pass the server's `progress` and it decides `complete`; without it the list computes its own, as before. `FinalizeControl` shows the statement, a checkbox to agree, and the server's Finalize action (disabled with its reason until the gate is complete), and posts `certified`. `FinalizedBanner` reads "Finalized by {by} on {date}" (adding "through an assistant" for the mcp channel) and offers Un-finalize, which asks for a reason, when the server sends the action.
- **Finalize descriptors carry the revision in their URL**, so the Confirm, Finalize and Un-finalize actions post as they are and a changed gate refuses them.

## v0.7.57

### Added

- **The `finalize` feature** (opt in with `kit:add finalize`): a checklist that ends in a certified, recorded commit. An app registers a `Flow` with `Step::check` and `Step::confirmation` steps, a statement resolver (so each workspace can edit its certify wording; its version and a hash of its text are recorded) and an optional per-subject check. The kit computes every step on the server; a confirmation holds only while the fingerprint of what was confirmed (normalised values, never timestamps) is unchanged. Finalize and every other write carry the gate's `revision` and are refused with 409 when it changed. Finalizing locks the subject, recomputes, records who, the channel (`web` or `mcp`), the statement and a snapshot hash, bumps `lock_version` if the flow names one, and dispatches `Finalized` after the commit. Un-finalize is its own ability, needs a reason, keeps the history, and can take an optional extra rule (a second person, say; off by default). `FinalizeGate::isFinalized()` lets the app's own policies lock what was certified and nothing else. JSON routes under `finalize/{flow}/{subject}` and four MCP tools (`finalize_read`, `finalize_confirm`, and `finalize_certify` and `finalize_unfinalize`, which ask in the chat first).
- **Not in this release:** the Vue side (`Checklist` taking the server's progress and errors, `FinalizedBanner`, the Finalize control). The `GateState` Data is shaped for them; they follow in a patch.

## v0.7.56

### Changed

- **`InertiaAction` defaults to Button's size** (`default`, 36px, the height of a ButtonGroup segment) instead of `sm` (32px), so it lines up beside a Button or ButtonGroup without a per-use prop. **If an app relied on the old default** (an InertiaAction beside a small Button, or in a dense row), pass `size="sm"`. The kit's own FileList row actions now say `size="sm"` and look the same.

## v0.7.55

### Fixed

- **An overlay opened from a pill or inverse container no longer inherits its look.** A Dialog, Popover or Modal opened from a FloatingToolbar (or any `Surface` with `shape="pill"` or `tone="inverse"`) rendered its own buttons as pills. The portalled content now resets to the default surface through the new `SurfaceReset`; the trigger keeps the container's look, and Modal (with Popover's phone sheet) is a default surface throughout.

## v0.7.54

### Fixed

- **`StickyBar` no longer hides the focused control (WCAG 2.4.11).** While pinned, a control that takes focus under the bar is scrolled just clear of it; focus never moves, and nothing happens in flow or for controls inside the bar.

## v0.7.53

### Fixed

- **`ButtonGroup` has its pre-0.7.41 look again**: segments are 40px tall (`py-2`), in the outline's text colour, with the label weight set by the container: semibold in an `ActionBar` (a header's actions), medium in a toolbar's own group (the new `weight` prop, `medium` by default); the menu trigger's label is normal weight, and dim on hover instead of filling. A one-segment group keeps its outline and shadow. The menu trigger is its own outlined segment beside the others, with the larger muted chevron, and the menu panel is borderless on the deeper shadow, with no extra inset. `ButtonDropdown`'s panel is the same. The menu lines up with the trigger's start again and swaps to its end when it would not fit (`flip-align`), as before 0.7.41, 10px below it (the default `offset` is `[0, 10]` again).  Everything still comes from the `paper` and `outline` tokens.

## v0.7.52

### Added

- **`CardHeader` `align`**: `center` (default, unchanged), `start` or `baseline` places `#leading`, `#avatar` and the title column against each other. With `start` or `baseline`, an index in `#avatar` (such as "5.") and a grip in `#leading` sit on the title's first line instead of being centred across the title and meta.

## v0.7.51

### Fixed

- **`InputNumber` no longer vanishes on a non-canonical `defaultValue`**: a value not in canonical form (money in integer minor units, a decimal at its scale), such as `'12250.00'` for money, made the field throw while rendering and disappear. It is now read as typed text: `'12250.00'` holds `1225000`, and a value that can't be read shows the field's usual error. Dev builds log a warning naming the field.

## v0.7.50

### Fixed

- **Focus moves into a menu reopened by click**: reopening a menu from a trigger that already had focus (for example after Escape) left focus on the trigger, so arrow keys did nothing. Focus now moves into the menu, with no item highlighted, as on the first open.

## v0.7.49

### Fixed

- **Menus stay open behind an item's dialog**: choosing a `DropdownConfirm` or `DropdownDelete` item no longer closes the menu before its dialog finishes. The item's after-close work waits for the dialog and runs when the menu closes, as MenuPanel.md describes.
- **PageUp and PageDown** in an open menu go to the first and last item, as Home and End do.

## v0.7.48

### Added

- **`FaintBackdrop`**: a mark as a faint ground behind content, a flat colour seen through a mask of single-colour artwork, so one asset serves light and dark. It has four placements (`bleed`, `corner`, `inset`, `tile`) and is decoration only: hidden from assistive tech, no pointer or selection, never printed. Its artwork, ink, opacity and tile size are CSS variables (`--faint-backdrop-image`, `-ink`, `-opacity`, `-tile`) that the app defines, so its contrast over text can be tested as arithmetic.

## v0.7.47

### Added

- **`FileList`**: a record's files as a read-only attachment list. Each row shows a thumbnail or an extension badge, the name as a link, and the size and type, followed by the server's named `actions` for that file (each an `InertiaAction`, so Delete confirms first). With no files it shows an `EmptyState`. `fileSize` puts a byte count into words, and `fileExtension` gives the badge text. Use `MediaCollection` for uploading, reordering or moving files.

## v0.7.46

### Added

- **`SectionHeader` takes `size="page"`**: the title at the page heading's scale (wrapping, not truncated), for a page that heads itself outside the shell's `Page`. Default `section`, unchanged.

## v0.7.45

### Changed

- **Component stubs are formatted with the house Prettier** (4-space indent, single quotes, 80 columns, `htmlWhitespaceSensitivity: css`, so inline text renders as written, Tailwind class order). Formatting only: no behaviour or class changes. Kit CI now fails an unformatted stub. Re-pins every feature whose stubs changed.

## v0.7.44

### Changed

- **`InputCheckbox`'s own description id is now `<id>-hint`** (was `<id>-description`). A described checkbox inside a described `Field` rendered two elements with the same id, so its `aria-describedby` could not tell them apart. A test or style that selects `#<id>-description` for the checkbox's own text should select `#<id>-hint`.

## v0.7.43

### Added

- **`SortableList` grid and row layouts, and a cut divider.** `layout="grid"` lays rows out as wrapping tiles and `layout="row"` as one scrolling strip; their move buttons point back and forward (the arrow keys already moved either way). `cut-after="N"` draws a labelled divider after N items (`cut-label`, else "Only the first N are shown"), for a set where only the first few are shown. The divider is a separator, not a row: moving items across it is what changes which ones are shown.
- **`MediaCollection` takes `layout`, `cut-after` and `cut-label`** and passes them to its SortableList; in a grid each photo is a square tile with its name and menu beneath.

## v0.7.42

### Added

- **`PageTabs`**: tabs that are pages. Each is a route link in a `<nav>` landmark, the current one marked `aria-current="page"`; phones get the kit's `InputSelect`, which visits the chosen page. `PaneTabs` stays for panes inside one page.
- **Menu items that run after the menu closes.** `DropdownItem` emits `@chosen` once the menu has closed, and the menu context (`useMenuPanel()`, now exported with `menuPanelKey`) gains `afterClose(fn)`. Use either for work that moves or re-renders the item's own row: running it in `@click` could leave the menu stuck open. App-built items can also `hold()`/`release()` the menu around their own confirm.

## v0.7.41

### Changed

- **`ButtonGroup` rebuilt clean-room** on the kit's paper and outline tokens; its old menu panel carried a class string flagged as derived from a commercial catalogue. Same API (default slot, `#menu`, `#label`, `#menuheader`, `label`, `offset`), plus `appearance="text"` for link-style actions in a quiet header and `menuLabel` to name the chevron trigger ("More actions" by default). Children sit flush (one outline, a divider between segments, no border or radius of their own), so a link and its chevron no longer look nested.

## v0.7.40

### Added

- **Cards** (docs/cards.md), written clean-room from a slot API (title, meta, avatar, actions, tone, unstyled) on the kit's tokens: `Card` (a Surface in parts), `CardHeader` (a real heading at `level`, `#meta`, `#avatar`, `#leading`, `#status`, `#actions`, `tone`, `unstyled`), `CardBody`, `CardFooter` (`sticky`), `CardBanner` (`tone`), and `RecordCard`, `SummaryCard` and `ActionCard` built from them. Actions go in `#actions` as a `ButtonGroup` of named actions.

### Fixed

- **The dashboard's People widget has no inline `style=`.** It set ScrollList's height with a static `style` attribute, which tripped the standards Tailwind-only check in every app that installed it; it's a Tailwind custom-property class now.

## v0.7.39

### Fixed

- **`InertiaAction` and `DropdownAction` take the kit's own `Action`.** They read only the older keyed-link shape (`confirmationMessage`, `variant`, `target`), so a kit `Action` lost its confirmation: a destructive action with `confirm` ran without asking. Both now take either shape: `confirm` asks first in the kit's Dialog (typed when it has `typed`, sent as `confirmation`), `destructive` styles it as danger, `disabled` shows it unusable with its `reason`, and `newTab` opens a plain link with `rel="noopener noreferrer"`. A typed confirmation can't be asked from a menu, so `DropdownAction` shows such an action disabled instead of running it.

## v0.7.38

### Added

- **`InertiaAction`, one server action as a button** (docs/single-actions.md), the twin of `DropdownAction`: it confirms in the kit's Dialog when the action has a `confirmationMessage`, else it is an Inertia link with the action's method; a `target` opens a plain link. The default slot replaces the label, and a null action renders nothing. `DropdownAction` gains the same label slot and null handling. Place them yourself in a `ButtonGroup` (default slot for buttons, `#menu` for items) when a toolbar is explicit markup rather than an `ActionBar`.

## v0.7.37

### Changed

- **Repeater `row-actions` is the host's toolbar.** A filled `row-actions` slot renders bare (no bordered wrapper), and the Repeater draws none of its own move, menu or remove controls beside it. The slot gets them as props: `moveUp`/`moveDown` (null when the row can't move), `first`/`last`, `remove` (asks first, as the kit's button does; null when the row can't be removed), `canRemove`, `row`, `index` and `label`. The grip still leads the row. Hosts that put plain buttons in `row-actions` and relied on the frame or the kit's ⋯ menu now draw those themselves.

## v0.7.36

### Fixed

- **No more "injection InertiaFormContext not found" warnings.** Kit fields, `Repeater`, `FormCard`, `FormActions` and `Button` called Inertia's `useFormContext()`, which injects without a default. Outside an Inertia `<Form>` they warned on every render: thousands per page on a bench of standalone rows. They now read the context through `useOptionalFormContext()`, which is null outside a Form, and they work standalone as before.

### Added

- **Repeater: grip only.** `:order-buttons="false"` hides Move up/down when the row has a drag grip (the grip still reorders with the arrow keys, announced); without `draggable` the buttons stay, so a row is never left unmovable. The `row-header` and `row-menu` slots get `moveUp`/`moveDown` (null when the row can't move) and `first`/`last`, so a host menu can offer the moves.
- **Card headers in a Repeater.** `Repeater` takes a `row-header` slot (`{ row, index, label }`) that replaces the row's title with the host's own header, such as a `SectionHeader` with title, meta and actions. The leading grip, Move up/down and remove stay Repeater's. `SectionHeader` takes a `#meta` slot for a meta line with links (a source and a seller), falling back to the `meta` prop. Re-pins core.

## v0.7.35

### Fixed

- **Repeater's drag grip leads the row,** as SortableList's does. It sat after the row title in cards and in the trailing actions cell in the table layout; it now comes first in a card's toolbar and is pinned to the leading edge in the table layout, with matching room on the rows and the header so the columns still line up. One grip per row, as before. Re-pins core.

## v0.7.34

### Added

- **A record's media collection.** `MediaCollection::for($owner, $collection, $url)` gives the page a record's items in order (delivery URLs only) with a version. `ReorderMedia`, `MoveMedia` (single-file targets, `replace`, type rules, no byte copy) and `RemoveMedia` act only on the owner's own items, fail closed on anything else, and refuse a stale version. `<MediaCollection>` renders a single file or an ordered set with BulkDrop direct uploads, SortableList reordering, and per-item move and remove. docs/media.md, "A record's collection". Re-pins core.

## v0.7.33

### Added

- **Workbench save state:** "Saved · 2 min ago" from a new `savedAt`; `syncSave(state)` and `rollupRowSaves()` roll row autosave up into the bar's state; and the actions bar goes `inert` while an InertiaUI modal is open, so its actions can't be clicked through the dialog.
- **Row autosave for editable tables.** `useRowAutosave({ url, version })` saves each row on its own as it's edited: debounced and on blur, one request per row at a time, with the row's version. A 409 or `stale_*` refusal marks the row stale and holds its edits ("Reload row"); a failure keeps them for "Retry"; unsaved rows hold the leave guard. The server's copy of a saved row comes back for server-owned totals. `<RowSaveStatus>` shows each row's state, and `createRowSaver` is the framework-free core. docs/row-autosave.md. Re-pins core.

## v0.7.32

### Added

- **Pending actions.** A kit action shows its request in flight and can't fire twice. A dialog action sends its `method` through `ModalLink` and shows its `loading` as a spinner with `aria-busy`, so a slow modal never stacks two dialogs. The action runner's visits mark the running action, and the bar blocks every action until the visit finishes. `useModalVisit()` does the same for a modal opened from code. docs/pending-actions.md covers it, and running work in a modal: one POST whose controller starts or reuses a background run and answers with the modal. Re-pins core.

## v0.7.31

### Fixed

- **A file dropped on BulkDrop without `handleDrops` no longer opens in the browser.** The zone accepted the drag (dragover) but only `handleDrops` prevented the drop's default, so a host that owned drops and missed one let the browser open the file and leave the page, unsaved work included. `drop()` now always prevents a file drop's default; propagation is unchanged, so the host's own handler still receives it. Re-pins core.

## v0.7.30

### Added

- **`Checklist`** ([docs/checklist.md](docs/checklist.md)): a server-computed checklist. The server sends `ChecklistItem` rows (`key`, `label`, `state` pending/active/done/failed/skipped, optional `detail`, `reason`, `required` and `action`), and the component draws them: a spinner on the active step with `aria-current`, a tick on done steps, a failed step's reason as an alert, and a polite status line. It has `item` and `actions` slots and an `action` event. Headless use goes through `checklistProgress()` and `useChecklist()`. An unknown state counts as pending, and an empty list is never complete. Re-pins core.

## v0.7.29

### Fixed

- **The role and permission syncs run after every `migrate` again.** The listener that forgets the cached workspace columns returned `Cache::forget()`'s result. With nothing cached that result is `false`, which stops the event, so `CatalogSync` (`concierge:sync-roles`, `kit:permissions:sync`) never ran, and a deploy on a cold cache silently skipped new roles and permissions. It is now a void closure, and `tests/HostBootCheck.php` checks that CatalogSync runs after a migrate with the key uncached.

### Added

- **Images in InputRichText** ([docs/rich-text-images.md](docs/rich-text-images.md)), opt-in: with `allow` naming `image`, an `image-sources` pattern and an `upload-image` callback, the toolbar gains an Insert image control and pasted or dropped image files are uploaded. Each becomes an `image` block whose `src` is the host's own reference. A `src` outside the pattern is refused both ways, SVG is never uploaded, and other files are still `file-intent`. `image` joins RICH_TEXT_TOOLS and RICH_TEXT_ALLOW; `isImageSource` and `splitImageFiles` are exported. Re-pins core.
- **A breadcrumb's tooltip** (`Breadcrumb::$title`): `SessionUiPageLayouts::crumbTitleUsing(fn ($crumb, $index, $request) => ?string)` lets a host give a crumb more on hover than its label, such as a case's reference under its subject. A crumb passed through `crumbs` can set `title` itself. Without one, or when it only repeats the label, the tooltip is the label as before. Re-pins core.
- **`listenerLiveTransport(connect, { events, onStatusChange })`** ([docs/live-props.md](docs/live-props.md)): a live props transport over a host's own realtime connector (`listen(channel, event, handler) => stop`), with the same lazy connect, allow-list and stop-before-connect guard. `echoLiveTransport` is now built on it, with unchanged behaviour. Re-pins core.

## v0.7.28

### Added

- **Live props** ([docs/live-props.md](docs/live-props.md)): opt-in helpers for Inertia's live props (inertia-laravel 3.7, Inertia client 3.11). `LiveProps::on($props, $keys, $notice, when:)` makes view-model props live on one notice, which must be `ShouldBroadcastNow`; with `when` false, or an older inertia-laravel, the props are unchanged. `echoLiveTransport()` is a lazy Echo transport for `configureLive`, sharing a channel between props and failing closed with no broadcaster or an unknown channel type, with a configurable event name. `useLiveFallbackPoll` is the slow-with-a-socket, fast-without, visible-tab poll. With `useIsLive(prop)`, a component's own realtime reader stands down while its prop is live. The kit never imports Inertia's live API, so hosts on older clients still build. Re-pins core.

## v0.7.27

### Added

- **`SwatchPicker`** ([docs/swatch-picker.md](docs/swatch-picker.md)): a colour picker with suggested swatches, a palette and a hex field in a Collapsible. It is one keyboard radiogroup (roving tabindex, the arrows, Home and End). A default swatch stands for an empty value, and the check mark is black or white by the swatch's luminance. A WCAG contrast hint shows against a background, and a hex that isn't a colour is posted as typed. The colour helpers `contrastRatio`, `luminance`, `markColour` and `normaliseHex` are exported too. Re-pins core.

## v0.7.26

### Added

- **`TenantInvites::landUsing()`** ([docs/onboarding.md](docs/onboarding.md#tenant-invitation-link)): the host decides where an accepted tenant invitation lands, given the new workspace and the user, for apps without workspace-ui that would otherwise land on `fortify.home`. Only a same-site path counts, and anything else keeps the default, which is unchanged.

## v0.7.25

### Added

- **Route invariants** ([docs/route-invariants.md](docs/route-invariants.md)): `Tey\Kit\Testing\RouteInvariants::all($namespaces)` checks the route table against four rules read from the routes themselves: short twins of workspace routes, the workspace middleware order, guarded workspace writes, and declared public routes. This replaces a stored copy of the route table. Two controller attributes back it: `#[AuthorizedBy(Operation::class)]` for a write its operation authorises, and `#[PublicRoute('why', open: false)]` for a route reached without signing in. The kit's own controllers now carry these declarations and keep all four rules (`composer test:route-invariants`).

## v0.7.24

### Added

- **Tenant invitation link** ([docs/onboarding.md](docs/onboarding.md#tenant-invitation-link)): `/invite/{token}`, behind a new opt-in session-ui route group, `tenant-invitations`. It shows the invitation with kit's invitation page, creates the invited account already verified, and accepts through `Concierge::provisionWorkspaceUsing()`. Responses are no-store and no-referrer, and Concierge's tenant invitation throttles apply, with the refusal in words. `TenantInvites::nameUsing()` shows the workspace's name before it exists.

### Security

- **Closing an account also revokes its unexchanged OAuth codes.** Passport authorization codes and approved device codes (`oauth_auth_codes`, `oauth_device_codes`, where the tables exist) are revoked with the access and refresh tokens, in both deletion modes. Before, a code issued just before the close could still be exchanged for a token within its lifetime.

## v0.7.23

### Added

- **`useSubmitForm().setError(field, message)`**, or `setError({ field: message, … })`, sets an error by hand, as Inertia's `useForm().setError` does. One example is a file picker refusing a photo before anything is sent. The message is plain text and capped like a server's. An empty message clears that field, and other fields keep theirs ([docs/submit-form.md](docs/submit-form.md#errors)).
- **Passkey sign-in** ([docs/onboarding.md](docs/onboarding.md#passkey-sign-in-and-management)). Where Fortify's passkeys feature is on, the sign-in page offers "Sign in with a passkey", on Fortify's own endpoints, with Remember me. The browser helpers `passkeySignInSupported` and `signInWithPasskey` are exported from `@kit/ui`, alongside `registerPasskey`, `passkeysSupported` and `passkeyName`.
- **Settings › Security › Passkeys** lists the person's own passkeys. They can add one, rename one, or remove one with their password. Another person's passkey is a 404. Adding and removing are recorded in the security log.

### Security

- **A passkey signs in only an active account.** Passkey login skips Laravel's `Validated` event, where Concierge refuses a deactivated account, so session-ui now registers the same refusal as passkeys' login check. An app with its own `Passkeys::authorizeLoginUsing` replaces it and must refuse inactive accounts too.

## v0.7.22

### Security

- **Immediate account deletion now closes the account like the deferred mode.** It revokes Passport tokens and their refresh tokens, deletes Sanctum tokens, ends database sessions and cycles the remember-me token. Before, only the deferred mode did this, so a hard-deleted user's Passport tokens stayed valid where `oauth_access_tokens` had no foreign key. When the user row is kept (`DeletesAccountRow`, or `KIT_ACCOUNT_USER_ROW=anonymise`), its Concierge account is kept deactivated instead of deleted, so the tombstone can never sign in.

## v0.7.21

### Added

- **Shared sortable lists** ([docs/sortable.md](docs/sortable.md)): `SortableList`, `SortableHandle` and `useSortable`, from `@kit/ui`.
  - A plain list, so rows may hold links and buttons. Each row has a drag grip (pointer drag; ↑/↓ and Home/End while it is focused) and Move up / Move down buttons.
  - A polite live region announces each move ("Slide Plan moved to position 2 of 4").
  - Either `update` with the new ids, or the app's `reorder` action with a `version` token: optimistic, rolled back on a 409 or stale code, with an `on-conflict` hook.
- **`<Repeater draggable>`** adds the grip to each reorderable row, through the Repeater's own move, so the announcement and `change` event are unchanged. Off by default.
- `Kit/Data/sortable` is the shared reorder model: it re-exports the Workbench's `moveItem`, `createReorder` and `isConflict`, and now holds `sendOrder` and `ReorderAction`, which `useWorkbench` re-exports, so existing imports keep working. The Workbench navigator's behaviour is unchanged.
- A `data.sortable` adoption surface (`has-sortable-lists`) reads lists reordered with `vuedraggable`, `sortablejs`, `vue-draggable-plus` or `@vueuse/integrations` `useSortable` as hand-rolled.

### Upgrading

- Run `kit:update plan|apply` for `core`: new `Kit/Data/sortable.ts`, `SortableList.vue` and `SortableHandle.vue`, and `Kit/Form/Repeater.vue` takes `draggable`.
- Core now requires the npm package `vue-draggable-plus` (`^0.6.1`, MIT). Run `npm install vue-draggable-plus@^0.6.1`; `kit:status` and `kit:preflight` flag it until you do.

## v0.7.20

### Added

- **Anonymise a deleted account instead of deleting it** ([docs/lifecycle-events.md › Keeping the user row](docs/lifecycle-events.md#keeping-the-user-row)). `KIT_ACCOUNT_USER_ROW=anonymise` (`kit.lifecycle.account_user_row`) keeps the user row as a "Deleted user" tombstone, so history on RESTRICT foreign keys survives.
  - Erased: the name and email (`deleted-{id}@deleted.invalid`), the password (a random hash), email verification, the remember-me token, the two-factor columns, passkeys, database sessions, and the avatar and other media on the user (files included). The Concierge account stays deactivated, so it never signs in.
  - Extend `Tey\Kit\Features\SessionUi\Account\AnonymiseAccountRow` and override `attributes()` to scrub your own columns, then bind it to `DeletesAccountRow`. A bound `DeletesAccountRow` wins over the setting.
  - The default stays `delete`, so nothing changes unless you opt in. It becomes `anonymise` in 0.8. An unknown value is a configuration error, and nothing is deleted.

## v0.7.19

### Fixed

- **People runs a fixed number of queries for the owner.** The workspace owner's People page asked Concierge who owns the workspace once per member, to decide where to offer Make owner. It now looks the owner up once per page.
  - `ManagePeople::transferable()` takes an optional owner membership id (from the new `ManagePeople::ownerMembershipId()`) for lists. Single checks leave it out, as before.
  - `composer test:people-suspend` now views People as a real Concierge owner, with Make owner offered, so the bounded-queries pin covers it.

## v0.7.18

### Added

- **Suspend and Reinstate on People.** A member's row offers Suspend while they're active and Reinstate while they're suspended. Each asks you to confirm first, and is offered only to someone who may manage that member under Concierge's rank rules (never on the owner).
  - Suspend posts to `settings/people/members/{id}/suspend` (optional `reason`, at most 500 characters). Their access ends and their roles are kept.
  - Reinstate posts to `.../reinstate`. Access returns with the roles they held.
  - Both go through Concierge's `SuspendMembership` and `ReinstateMembership`, so the rank, owner and removed-member rules stay Concierge's.
  - `composer test:people-suspend` also pins that People's members and invitations tabs run the same number of queries as rows are added.

## v0.7.17

### Added

- **Self-hosted fonts.** `KIT_FONTS_SOURCE=self` (`kit.fonts_source`) serves the font set from the app's own origin instead of fonts.bunny.net, so pages work offline and make no third-party request (README, "Self-hosted fonts").
  - The kit ships every set's faces as woff2 files, in bunny's subsets, with their SIL Open Font Licenses.
  - `php artisan vendor:publish --tag=kit-fonts --force` copies them to `public/vendor/kit/fonts`, and `<x-kit::fonts />` writes `@font-face` rules for the chosen set.
  - Files that haven't been published throw in local and testing; in production the page uses the system fonts, never the CDN, and `kit:preflight` warns.
  - The default stays `cdn`, so nothing changes unless you opt in.

## v0.7.16

### Fixed

- **A floating `FloatingToolbar` no longer paints over an open modal.** Float mode was z-40, the same layer as `@inertiaui/modal`'s container, and came later in the document, so it drew over a modal opened from its own slot.
  - It now floats at z-35: above `StickyBar` (z-30) and under the modal layer (z-40), sheets and the Toaster (z-50).
  - Run `kit:update plan|apply` for `core`; this updates `Kit/Layout/FloatingToolbar.vue`.
  - A host that hid the toolbar while a modal was open can drop that workaround.

## v0.7.15

### Added

- **`<FormLink>`, `submitHiddenForm()` and `useNewTabForm()`** (docs/form-link.md): downloads and new-tab submits sent through a native hidden form built on `<body>`. The form still goes out when the modal it was fired from unmounts.
  - GET, or POST with `_method` for PUT, PATCH and DELETE.
  - Nested data is sent with Laravel field names, and a GET keeps the URL's own query string.
  - `_self` is the default target for downloads; `_blank` opens a new tab and is submitted during the click, so popup blockers don't catch it.
  - `useNewTabForm` validates with an Inertia form first, then opens the result.
- Run `kit:update plan|apply` for `core`: this adds `Kit/Form/FormLink.vue`, `Kit/Form/hiddenForm.ts` and `Kit/Form/useNewTabForm.ts`, and updates `Kit/index.ts` and `Kit/contract.ts`.

## v0.7.14

### Upgrading

- **A page with a "Back to <parent>" strip no longer draws the breadcrumb trail** (`<Page>`'s line, or the `breadcrumbs="bar"` bar): the strip replaces it. This affects account pages (`/me/*`) and any page whose ViewModel returns a `navigationHeader()`. Nothing to change unless such a page relied on showing both.

### Added

- **Breakout pages.** A page that leaves its parent's shared layout (a full-screen bench, an editor) declares it with the route default `->defaults('kit.breakout', true)` or the ViewModel's `breaksOut()`. It then shows "Back to <parent>", derived from the trail's parent crumb, in place of the trail. A page's own `navigationHeader()` still wins.
  - Two mistakes, a breakout with no parent crumb and a breakout inside a settings section, throw in local and testing. In production they draw no strip and keep the trail.

## v0.7.13

### Fixed

- **An upload's limit is the lowest the stack accepts, on the page and in validation.** A note's attachment or an avatar passes the kit's cap (`kit.notes.media.max_kb`, `kit.avatar.max_kb`), PHP's `upload_max_filesize` and `post_max_size`, and medialibrary's `max_file_size`. When PHP's or medialibrary's limit was lower, the page still showed the kit's size, and a file between them failed when it was kept instead of up front.
  - Validation and the Notes composer's `media.max_kb` now use the lowest, so the hint is true and an oversized file is a 422.
  - Direct-to-bucket uploads (`MediaRules`) are unchanged: they never pass through PHP.

### Added

- **`Tey\Kit\Features\Core\UploadLimit`**: `cap($bytes)` and `capKb($kb)` give the effective limit, for a host's own upload rules and hints.
- **`kit:preflight` warns** about each kit upload cap that PHP or medialibrary would cut down, naming the setting to raise. It's a warning: the deploy isn't failed.

## v0.7.12

### Fixed

- **A signed-in person no longer sees "Sign in" on the error page for a URL that matches no route.** A 404 for an unknown URL, or a 405 for a method the URL doesn't take, fails during route matching, before the `web` group runs. So its error page had no session, the shared shell was a guest's, and `PublicShell` offered "Sign in" to someone already signed in. That page is now rendered through the host's `web` group, so the session and the shell know who is there.
  - Left out: the middleware that needs a matched route (`SubstituteBindings`) and the CSRF check. A POST with no token to a URL with no POST route is still its 405, never a 419.
  - Unchanged: a guest still gets the guest shell, a JSON request still gets its JSON error, and API, MCP and OAuth paths are untouched. If the `web` group itself fails, the page renders as before, without a session.

## v0.7.11

### Added

- **`FluentMailMessage::external()`** for mail to someone with no account here (an on-demand recipient, `Notification::route('mail', …)`): the footer leaves out the manage-notifications link, which points at an account page they can't open, and keeps the brand and the sender. It is the same switch as `security()`, so a host's published `message` and `footer` views that take the `manage` prop follow it too.

## v0.7.10

### Upgrading

- Run `kit:update plan|apply` for `core` (re-pinned `sha256:b69301a2…a839` → `sha256:bc140f10…e266`) and `shell` (`sha256:c7036fbf…8b21` → `sha256:0f6d2811…7602`). Page, Breadcrumbs and the shell's Layout take the changes below; nothing changes until a Layout opts in.

### Added

- **The shell's full-width trail bar, as an opt-in:** `<Layout breadcrumbs="bar">` draws the trail in a bar under the header, the whole trail with the current page as its last crumb (a link to itself, marked `aria-current`, in the foreground colour), as the shell did before v0.7.7. `<Page>` then draws no trail line. The default, `page`, is unchanged. `Breadcrumbs` takes `bar` for a host's own shell.

### Fixed

- **A `<Page>` nested in another no longer draws a second trail.** A record page that wraps each tab's `<Page>` in a tabbed frame's `<Page>` showed the trail twice. The outer `<Page>` draws it and the inner one doesn't. Browser-tested with both trail modes.

### Docs

- **[docs/upgrading-0.5-to-0.7.md](docs/upgrading-0.5-to-0.7.md) starts at v0.5.97:** a new section lists what an app on v0.5.97 to v0.5.115 also checks (the PaneTabs look, `httpSubmit` over `useHttp`, two npm packages, published mail views, and the password on deletion).

## v0.7.9

### Upgrading

- Run `kit:update plan|apply` for `core` (re-pinned `sha256:71423bf5…6132` → `sha256:e7e1aea7…c8ca`), `settings` (`sha256:37ad7378…6eba` → `sha256:698d91e7…25ac`), `session-ui` (`sha256:3ef412e3…ba7e` → `sha256:bfed3000…9810`) and `workspace-ui` (`sha256:866d8158…510c` → `sha256:5fc8bb26…1a41`). The Form controls and Field take the fix below, and the kit's pages (Register included) drop their hard-coded `aria-describedby`. core adds `Kit/Form/fieldAria.ts`.
- **A page of your own** that writes `aria-describedby="<id>-error"` (or `-description`) on a control inside a `<Field>` can drop it. The control now gets those ids from the Field, only while they're rendered. Other ids you name are kept.
- **`TenantBoundary` is deprecated in favour of `Workspaces::run()`** (removed in 0.8). It still works, as a delegate to `Workspaces::run()`. Inside a workspace request (`/@{slug}` or its short form) drop it: `ResolveWorkspace` has already made the workspace current. Anywhere else, pass `Workspaces::run()` the workspace or its id and a block closure (an arrow function returns what `dispatch()` returns, so that job would be queued after the tenant is restored):

  ```php
  // before
  app(TenantBoundary::class)->run($id, fn () => $operation->handle());
  // after
  Workspaces::run($id, function () use ($operation) {
      return $operation->handle();
  });
  ```
- **`kit:capability` takes `--tenant=<id>`, and a change is guarded.** `kit:capability --tenant=<id> [capability] [on|off|clear]` runs in that workspace (repeat `--tenant` for several). The slug as the first argument is a deprecated alias (removed in 0.8) that still selects that one workspace and prints a deprecation line. With neither, the overview lists every workspace under a heading, but a change refuses: pass `--all-tenants` to change every workspace, which states the count and asks first. `--force` skips the question, and a non-interactive run without it refuses.
- **A non-member gets a 404 on a workspace page.** A `/@{slug}` request from someone who is not an active member is refused (`workspace_not_found`, a 404) by `ResolveWorkspace` before any controller runs, on the kit's pages and a host's `WorkspaceRoutes` pages alike. People, its invite and change-role modals and removing a member answered a non-member 403 before. An active member without the permission still gets a 403. An old `/workspaces/{id or slug}/...` address now redirects only a member: anyone else gets a 404 instead of a redirect that named the workspace's slug.
- **Workspace test helpers** (test environment only, not autoloaded into production): `uses(Tey\Kit\Testing\InWorkspace::class)` in a Pest file, or `withCurrentWorkspace()` after `require`-ing `vendor/tey/kit/src/Testing/pest.php` from `tests/Pest.php`, gives each test a fresh current workspace and forgets it after. `withoutCurrentWorkspace()` opts a test out. `CurrentWorkspace::createUsing()` builds the test workspace your own way. For the factory of a `BelongsToWorkspace` model, `use Tey\Kit\Testing\CreatesInWorkspace;`: the workspace column defaults to the current workspace (it throws `workspace_required` with none), and each row is created, with its afterCreating callbacks, inside its own workspace.
- Run `kit:update plan|apply` for `core` (re-pinned `sha256:e7e1aea7…c8ca` → `sha256:b69301a2…a839`): FloatingToolbar, the Workbench's actions bar and navigator, and useWorkbench take the fixes below.
- **A host write that sends the Workbench's `version`** (New slide, a host-made duplicate) awaits `wb.whenIdle()` first, so it carries the token a reorder's reply set: `await wb.whenIdle(); send({ version: wb.version })`.

### Fixed

- **Concierge's context and the Pennant flush now come only from spatie's switch tasks.** `TenantBoundary` used to set Concierge's context and flush Pennant itself; `Workspaces::run()`, `ResolveWorkspace` and TenantAware jobs and commands rely on `ConciergeContextTask` and `FlushFeatureCacheTask` being listed in `multitenancy.switch_tenant_tasks`. The kit's default config lists both; a host that publishes its own `switch_tenant_tasks` must keep them.
- **Form fields no longer point screen readers at nodes that don't exist, and an error marks its control invalid.** `<Field>` now tells the control inside it which description and error it actually renders. Every Kit/Form control (`Input`, `PasswordInput`, `Textarea`, `InputSelect`, `TimezoneSelect`, `Select`, `InputCheckbox`, `FileInput`, `RadioCardGroup`, `InputRichText`) sets:
  - `aria-describedby` to only those ids, plus any the caller passes, with no attribute when there are none;
  - `aria-invalid="true"` while the field has an error (or the control's `invalid` is set), removed when it clears.

  `InputNumber` renders its own Field and already did both. Tested under Vue's server renderer with real provide/inject (`tests/js/field-aria.test.mjs`, run by the vue-tsc job).
- **A stage FloatingToolbar wider than its stage folds its overflow instead of running past the edge.** In `stage` mode the toolbar's absolute wrapper had no width, so it sized to its content and the pill's `max-w-full` and the item fit never applied (a toolbar 2px wider than its stage just overflowed). It's now capped at the stage's width less the anchor's 8px insets. Browser-tested at 1280 and 900px.
- **A write made while a reorder's reply is on its way no longer gets a stale-write refusal.** The reorder's in-flight flag wasn't reactive or exposed, so a click on another action mid-move sent the old version token. useWorkbench now has a reactive `reordering` and `whenIdle()`; the actions bar and the navigator's row menus are busy while a reorder is in flight, and `createReorder` takes a `busy` callback. Browser-tested with a slow reply.

### Added

- `Workspaces::run(Workspace|int $workspace, Closure $fn)`: runs `$fn` with the workspace as the current tenant through spatie's `execute()`, so the switch tasks run (Concierge's context, the permission team, the Pennant flush), and restores the tenant that was current before, also when `$fn` throws. An unknown id throws `ModelNotFoundException` before anything switches. If `$fn` returns a pending dispatch anyway (a `PendingDispatch`, `PendingChain` or `PendingBatch`, even from a block closure), the job is dispatched inside the workspace, `run()` returns null and one warning per call site names the job; it never throws there, as the job would still be queued while the exception unwinds.
- `Tey\Kit\Testing\InWorkspace`, `CurrentWorkspace`, `CreatesInWorkspace` and `src/Testing/pest.php` (`withCurrentWorkspace()`, `withoutCurrentWorkspace()`).
- `composer test:workspace-run`: `Workspaces::run()` restores the previous tenant on success, on a throw and when nested, and refuses an unknown id; a returned dispatch, chain or batch is queued inside the workspace on a database queue and run there; kit code passes it no arrow functions; the test helpers reset between tests and opt out cleanly; the factory concern refuses with no workspace and creates each row inside its own. Pest itself isn't installed in the kit, so the hooks are called the way Laravel's TestCase and Pest call them.
- `composer test:workspace-tenant`: a workspace request's tenant (current during the request, restored after a return or a throw, seen by Inertia's closure, optional and deferred props, terminating callbacks and queued jobs), a non-member refused before any switch, a TenantAware job with no tenant failing on a database queue, the deprecated `TenantBoundary` delegate, a guard that nothing under `src/` uses it, the `terminatingCallbacks` property guard and its logged fallback, and `kit:capability`'s `--tenant`, slug and `--all-tenants` forms. `composer test:workspace-route-scope`: every route to the 15 workspace controllers that no longer switch tenant themselves runs `ResolveWorkspace` and carries `{workspace}` (or is the short-form twin of one that does), and every `{workspace}` route to a kit controller runs it, bar three named personal and redirect controllers; a route registered without it is flagged. `composer test:workspace-refusal`: People, its two modals and removing a member answer a non-member 404 and an active member without the permission 403.

### Changed

- `ResolveWorkspace` runs the rest of a workspace request inside `Workspaces::run()` and restores the tenant that was current before, even when the request throws. Terminating callbacks the request registers run together with the workspace current again, and the tenant is restored after them even when one throws. This reaches Laravel's protected `Application::$terminatingCallbacks`: `composer test:workspace-tenant` fails if an upgrade renames it, and at runtime a missing property only leaves the callbacks to Laravel (outside the workspace) with one logged warning per process. The kit's workspace controllers no longer switch tenant themselves.
- Code that switches into a workspace other than the request's (the MCP connection binding and authorization view, the shell's and settings nav's per-workspace checks, onboarding, capability changes, moving a record between workspaces, the settings adapters and MCP tools) uses `Workspaces::run()`.
- `kit:capability` uses spatie's `TenantAware` command trait.

- **[docs/upgrading-0.5-to-0.7.md](docs/upgrading-0.5-to-0.7.md) takes in a first app's upgrade (0.5.116 → 0.7.8):** any late 0.5.x to the latest 0.7, the `order` line kit:update prints, how to judge a changed migration before `--accept-changed-migrations`, a host `@kit/ui` barrel, `kit.d.ts` from vendor, the Register page in lint and parity tests, CI timeouts, and the breadcrumbs change.

## v0.7.8

### Added

- **[docs/upgrading-0.5-to-0.7.md](docs/upgrading-0.5-to-0.7.md)**: one pass from v0.5.117 to v0.7.7, now that 0.5.x is frozen. It covers the order of the `--lineage` runs, the 0.6.0 ownership moves, and a checklist of the Upgrading steps that need a person.
### Upgrading

- Run `kit:update plan|apply` for `core` (re-pinned `sha256:dc02fc76…f634` → `sha256:71423bf5…6132`): `Kit/Layout/StickyBar.vue` takes the fix below. Ported from 0.5.x, which is frozen.

### Fixed

- A request no longer queries the database schema to learn whether the workspaces table has `admitted` and `deleting_at`. The kit asked once per request, since PHP-FPM drops `static` memos between requests, and asked again each time a column was missing. A column found is now cached (`kit-workspace-columns`, in the default cache store) until the next `migrate` forgets it. One not found yet is still asked again, so a table migrated later is seen at once.
- **A StickyBar at the viewport's foot counts as pinned, however it got there.** Until now a bar counted as pinned only when it was scrolled to the foot or held there with `pinned`. A host that lays the Workbench out itself (`:fill="false"` in its own full-height column) put the actions bar at the foot without either, so bottom toasts weren't lifted above it. A bar whose bottom is within 12px of the viewport's (room for its container's gap) now counts as pinned, re-checked on scroll, window resize and layout resize.
- **`auth.passkeys` counts the kit's own passkey offer.** The shell's `pages/Workspace/Layout.vue` renders `<PasskeyOffer />` on every signed-in page through `@kit/ui`, but the row counted only a host import of it, so an app using the kit shell read `missing`. The row now also counts the installed Layout; importing the offer again in the host would show it twice.

## v0.7.7

### Upgrading

- Run `kit:update plan|apply` for `core` (re-pinned `sha256:e238b630…7408` → `sha256:dc02fc76…f634`) and `shell` (`sha256:93780271…035d` → `sha256:c7036fbf…8b21`). The breadcrumb trail moves from the shell's row into `<Page>`, above the heading (see below). Three things for an app:
  - **Pages without `<Page>` lose their trail**, because the shell no longer draws one. Render `<Breadcrumbs />` (from `@kit/ui`) above the page's own heading.
  - **An edited `Partials/Breadcrumbs.vue`** conflicts on update. The shell's copy is now a thin wrapper around core's `Breadcrumbs`, kept for pages that import it; the trail itself is `Kit/Layout/Breadcrumbs.vue`, which you edit or replace through `@kit/ui`.
  - **Headings move up.** The 40px row under the header is gone, and a 20px trail line plus an 8px gap sits above the heading. So every page's H1 is about 30px higher than before, and at the same height on every page.
- Run `kit:update plan|apply` for `session-ui` (re-pinned `sha256:c5b8919e…e94e` → `sha256:d96afd41…1b7f`) and `workspace-ui` (re-pinned `sha256:5d746402…9202` → `sha256:749a17ac…5112`), then `php artisan migrate`: the new `0001_01_02_000505_add_finished_at_to_kit_account_deletions_table` migration, and `Workspace/Settings/Delete/Page.vue` and `Workspace/Account/Delete/Page.vue`, which show the password field while `confirms_password` is true. A host that edited those pages adds the field itself. Clients that call `DELETE /@{workspace}/settings/delete` must now send `password`, unless `kit.lifecycle.confirm_password` is `false`.
- Run `kit:update plan|apply` for `access` (re-pinned `sha256:a179066f…6d98` → `sha256:98af2e26…2de6`) and `settings` (re-pinned `sha256:fb83eb1d…5f1e` → `sha256:37ad7378…6eba`): their `000300` and `000400` migrations now adopt a compatible host table in place. A host that has already run them is unaffected (migrate doesn't re-run them). A host with its own `entitlements`, `complimentary_grants` or spatie settings table should run `kit:adopt --json` (or `kit:add`'s plan) first: an incompatible table now blocks with its columns named instead of failing in `migrate`.
- Run `kit:update plan|apply` for `core` (re-pinned `sha256:6e87fc26…fe56` → `sha256:e67b1978…efa5`): `kit.css` takes the change below. A host that defined its own `--container-2k` can drop it; its own value still wins if kept.
- Run `kit:update plan|apply` for `core` (re-pinned `sha256:b7a9b9ba…5e9d` → `sha256:6e87fc26…fe56`): `Kit/Form/Slider.vue` takes the fix below.
- No feature is re-pinned: the mail views and account mail ship in the package. To show the brand's lockup in mail, add a PNG of it for a light background (2x the 220px it shows at, or more) and set `KIT_BRAND_MAIL_LOCKUP` (`kit.brand.mail_lockup`) to its path in `public/` or an absolute file path. Without it, the mail header is the product's name, centred.
- A host that published its own `resources/views/vendor/mail` keeps its views. To leave the manage-notifications link off security mail there too, give its `message` and `footer` views the `manage` prop (see [docs/mail.md › Account mail](docs/mail.md#account-mail)).
- A host that set its own `ResetPassword::toMailUsing()` or `VerifyEmail::toMailUsing()` keeps it, and doesn't get the kit's account mail.
- Run `kit:update plan|apply` for `workspaces` (re-pinned `sha256:40fdd76c…81c4` → `sha256:56912cc3…eafd`) and `session-ui` (re-pinned `sha256:abbeb463…c64f` → `sha256:a4581c16…377d`), then `php artisan migrate`: the new `0001_01_02_000210_add_deleting_at_to_kit_workspaces_table` (nullable `deleting_at` and `deleting_by` on `workspaces`, recorded as kit-added on an adopted table) and `0001_01_02_000504_create_kit_account_deletions_table` migrations below. Existing workspaces stay open. Nothing changes for a host whose purge handler doesn't opt into deferral.
- Run `kit:update plan|apply` for `session-ui` (re-pinned `sha256:a4581c16…377d` → `sha256:c5b8919e…f94e`): `0001_01_02_000501_add_user_foreign_key_to_kit_security_events_table.php` and `0001_01_02_000503_add_user_foreign_key_to_kit_user_state_table.php` take the type fix below. It's a type-only change, so there's nothing to migrate: a host that already ran them keeps its schema, and `kit:update plan`'s note that a changed migration won't reach the database needs no action here.
- Run `kit:update plan|apply` for `workspace-ui` (re-pinned `sha256:2f226d38…39e7` → `sha256:5d746402…9202`): `Workspace/Placeholder/Page.vue`, `Workspace/Settings/Placeholder/Page.vue` and `Workspace/Settings/People/Page.vue` take the type fix below. No behaviour changes.
- The capability fix below is in the package and re-pins nothing. A host that adopted `settings` only so People would open, or so owners could manage others' MCP connections, no longer needs it for that. Keep it if you use its General section or its MCP settings tools, and for the AI assistants page while `kit.mcp.connection_ability` is the default `settings.read` (`kit:status` flags this).
- The kit now refuses to boot when an ability is gated on a capability no adopted feature declares, naming the ability, the capability and the feature. A host whose own provider calls `Registry::abilities()` keeps booting: the check covers what the kit's features contribute.
- `kit:status` now flags declared permissions missing from the database as a blocking step. `php artisan migrate --force` puts them back.
- Run `kit:update plan|apply` for `core` (re-pinned `sha256:e67b1978…efa5` → `sha256:145cf85d…412e`), `mcp` (re-pinned `sha256:e35e2879…7ae0` → `sha256:760d2e0a…d924`), `workspace-ui` (re-pinned `sha256:5d746402…9202` → `sha256:0e1a0d0e…3320`) and `notes` (re-pinned `sha256:1a0455e7…551b` → `sha256:cc6e2adb…bb95`): `DataTable.vue`, `ActivityEntryRow.vue`, the Connections, People and Security pages and `NoteCard.vue` take the table and date fixes below. A host that copies `types/kit.d.ts` re-copies it: `TableColumn` has `date`. Nothing to migrate.

### Tests

- The resources check (`composer test:resources`) no longer copies `vendor`, `node_modules`, `browser` or `typecheck` into each disposable package copy. It reads only `src` and `resources`. All 15 tamper cases still run, and the check goes from about 50s to about 6s locally. CI gives each test step its own `timeout-minutes` (4 for the composer checks, 6 for the browser run), so a hang fails its own step quickly instead of holding the job until its 10 to 15 minute limit.
- Run `kit:update plan|apply` for `session-ui` (re-pinned `sha256:c5b8919e…f94e` → `sha256:fae5ea29…bcb6`): this adds `Auth/Register/Page.vue`; hosts with their own register page can drop it. `Auth/Login/Page.vue` takes the "Create an account" link below. A host that copies `types/kit.d.ts` re-copies it: `LoginViewModel` has `register`, and `RegisterViewModel` is new. Registration stays closed by default, so nothing changes until an app opens it.

### Added

- **Deleting a workspace asks for your password** ([docs/lifecycle-events.md › Delete a workspace](docs/lifecycle-events.md#delete-a-workspace)). Settings › Delete workspace now requires the current `password` with the typed name. A missing or wrong one is a 422 and nothing changes. Account deletion already asked for it. Both are on by default. `kit.lifecycle.confirm_password` (`KIT_DELETE_CONFIRM_PASSWORD`) turns them off, but only when it is `false` exactly: any other value keeps the password required.
- **A host can keep the user row when an account is deleted** ([docs/lifecycle-events.md › Keeping the user row](docs/lifecycle-events.md#keeping-the-user-row)). Bind `Tey\Kit\Features\SessionUi\Contracts\DeletesAccountRow::delete(Model $user)` to anonymise the row instead of deleting it, for tables that keep history on RESTRICT foreign keys to users. Unbound, the user is hard-deleted as before. After the kit's rows go, an anonymised row keeps its Concierge account deactivated, so it never signs in. Its `kit_account_deletions` record is marked `finished_at`, and `FinishAccountDeletion` returns `false` on a retry instead of failing.
- **Adopt-in-place for the access and settings tables.** A host's own `entitlements` and `complimentary_grants` tables, and spatie/laravel-settings' table, are adopted when compatible (the columns the kit reads and writes in a compatible type, nullable where the kit writes null, an auto-incrementing `id`, the kit's unique index, and no other required host column on a table the kit inserts into): nothing is created or changed on them, and each is recorded in `kit_adoptions`. Settings then creates only `settings_intents`. Plans list each under `adoptions`, and `kit:adopt --json` with no feature lists each such table under `tables` as `adopted`, `adoptable` or `conflict`. See [Adopting existing access and settings tables](README.md#adopting-existing-access-and-settings-tables). `composer test:table-adopt` covers it on SQLite and PostgreSQL.
- **`max-w-2k` (160rem)**, the wide page measure the apps share, as a `--container-2k` token in `kit.css` under `@theme default`, so a host's own value wins.
- **/mcp storm guards** (`kit.mcp.limits`, `kit.mcp.list_cache_seconds`). An assistant that reconnects in a burst no longer fills every PHP worker. Each access token may have 4 requests in flight and 120 a minute; over either, the request gets a 429 with `Retry-After` (a JSON-RPC error body) before it does any work. An app-wide in-flight cap (`total`) is off by default: set it below your PHP worker count. Slots live in the cache store and free when the request ends, or after `hold_seconds` if the worker died. `tools/list` answers are reused per connection for 60 seconds; a call still checks its tool's gate, so a list stale by a permission change only lists. A host that published `config/kit.php` gets these defaults without adding the keys. `composer test:mcp-limits` covers both.

- **Deferred workspace and account deletion** ([docs/lifecycle-events.md › Deferred deletion](docs/lifecycle-events.md#deferred-deletion)). A purge handler that also implements `Tey\Kit\Features\Workspaces\Contracts\DefersWorkspacePurge` (or `Tey\Kit\Features\SessionUi\Contracts\DefersAccountPurge`) is no longer run inside the request's transaction. The kit closes the workspace at once (`deleting_at`), dispatches `WorkspaceDeleting`, writes a `workspace.deletion_started` audit row, and after the commit calls the handler's `begin()` to queue the host's job. That job purges in its own chunks and ends with `app(FinishWorkspaceDeletion::class)($workspaceId)`, which deletes the kit's and Concierge's rows in one short transaction and dispatches `WorkspaceDeleted`. The hook is idempotent (a second call returns false) and refuses a workspace that isn't being deleted (`workspace_not_deleting`). A closed workspace refuses every member's admission (`workspace_deleting`, 403), takes no invitation or people change, is hidden from the switcher and lists, and sends its members from its pages to the workspace list with a "being deleted" notice. It's never reopened. Accounts work the same way: the account is closed at once (workspaces left, Concierge account deactivated so sign-in is refused, database sessions ended, Passport tokens revoked and Sanctum tokens deleted), then `app(FinishAccountDeletion::class)($userId)` deletes it. The synchronous mode stays the default and is unchanged. `composer test:lifecycle-pages` covers both modes.
- **A Register page** (`Auth/Register`, session-ui; [README › session-ui](README.md)). While an app turns on Fortify's `registration` feature and Concierge's registration mode isn't closed, `/register` renders it (Fortify's `registerView`) and posts to Fortify, so the account is still the app's `CreatesNewUsers` action. It matches the other guest cards: `novalidate` with field errors in the card, name focused on load, FormStatus, both passwords cleared after every attempt, and a 429, an expired session (419) or a network failure shown in the card instead of Inertia's error modal. Sign in shows a "Create an account" link in Concierge's open mode, and Register links back to sign in. An app's own sign-up (an invited account, say) renders the same page from its own route with a `RegisterViewModel` of its own, so its copy stays the kit's: `action`, `heading`, `lead` and `submitLabel`, an address shown as text instead of the email input (`email`, `emailHint`), values posted that aren't inputs (`submit`), and its own 429 copy (`throttleMessage`). An error on a key with no input (`invitation`, or `email` shown as text) is one alert at the top of the card. `composer test:register` covers the page, its props, the gating, a registration and its validation errors; the browser job covers the card on the real `@inertiajs/vue3`; `bin/typecheck-components.sh` type-checks it on Inertia 3.7.1 and current.
- Run `kit:update plan|apply` for `core` (re-pinned `sha256:b7a9b9ba…5e9d` → `sha256:a8184211…bf3e`): `Kit/Form/submitForm.ts`, `Kit/Form/formFrame.ts`, `Kit/Form/FormActions.vue`, `Kit/Workbench/Workbench.vue` and `Kit/Workbench/workbench.ts` take the Save gate and the status fix below, and the kit's `ui` lang file gains `form.submit_blocked.*`. A host that disabled Save by hand during an upload, or watched its form to clear "Not saved", can drop that.

### Added

- **Save is disabled while it can't succeed** ([docs/submit-form.md › When Save is disabled](docs/submit-form.md#when-save-is-disabled)). `FormActions` and a Workbench with `:form` disable Save, and ignore Enter and ⌘S, while pending work is in flight (an upload), a 409 stale-write conflict is open, or the host's `canSubmit` is false. `canSubmit` is a new prop on both (`can-submit`) and a `useSubmitForm` option, a boolean, `Ref` or getter, `true` by default; while it's false `submit()` resolves `false` without calling the handler. The button carries `data-blocked` and an `aria-describedby` with the reason, from `kit::ui` `form.submit_blocked.*` ("Waiting for uploads to finish"). `submitBlock()` and `submitBlockMessages()` are exported. `tests/js/submit-form.test.mjs` and `workbench-form.test.mjs` cover each reason; the browser job checks a pending upload, `can-submit` false and an open 409 on the Workbench.

### Changed

- **The breadcrumb trail is a small line above the page's heading, not a row in the shell** (as GOV.UK and Polaris place it). `<Page>` draws it in the shell: the page's ancestors, with the current page left out because its heading names it. It's drawn whether or not the page has a heading.
  - **Home page.** With no ancestors, the line keeps its 20px as an `aria-hidden` spacer, never an empty landmark, so the heading sits at the same height on every page. Measured in a headless render: the H1 is at 113px at 1280 wide and 109px at 390, on both the dashboard and Settings › People.
  - **Pages without `<Page>`.** `Breadcrumbs` is exported from `@kit/ui` (with a `crumbs` prop) for pages that don't use `<Page>`.
- The web footer's docs now match the brand standard (2026-10-29): a © line is optional and never flagged. The accepted form is `© {year} {Product} · Built by Tey Labs Inc.`; kit's default footer still adds none. No behaviour change.
- **The mail header is the brand lockup, centred** ([docs/mail.md › The header: the brand lockup](docs/mail.md#the-header-the-brand-lockup)). The branded layout is now Laravel's base markdown layout with the lockup image centred above the message, linked to `app.url`: 220px wide, its height kept to the image's ratio, and the product's name as alt text. It's a local PNG embedded inline as a CID attachment, never a remote image. With no lockup, a missing file or a non-PNG, the header is the product's name, centred, and never a broken image. The left-aligned mark, bold name and accent rule are gone. Buttons and links keep the brand accent. `kit:status` reports a configured lockup that isn't a PNG as attention, not blocking.
- **Password reset and email check mail are the kit's** ([docs/mail.md › Account mail](docs/mail.md#account-mail)). With session-ui, Fortify's reset and verification mail use the kit's copy instead of Laravel's stock "Hello!", with sentence-case buttons ("Reset password", "Verify email address"). As security mail, they have no "Manage notifications" link. `FluentMailMessage::security()` does the same for a host's own security mail.

### Fixed

- **An existing access or settings table is never created over.** A plan meeting an incompatible one blocks with a conflict naming the missing, mistyped or non-nullable columns, the host's required columns and the missing unique index, and the migration refuses it before creating anything. A table whose schema can't be read is a refusal, not a create. Before, an existing `complimentary_grants` or `entitlements` was a bare collision, and a host's spatie settings table wasn't detected at all, so `migrate` failed on it.
- **DataTable sits on the card surface.** The table and its two empty states had no background, so rows showed the page ground. They now use `bg-card text-card-foreground`, the sticky first column matches, and column headers no longer wrap ("Connected by").
- **Dates show through DateTime, not as raw ISO values.** A `TableColumn` (and `TableQuery::column()`) takes `date`, a DateTime format, and DataTable renders that column through `DateTime`: the viewer's zone, the full value in `title`. AI assistants' Connected (a raw `2026-…T…+00:00`) and Expires, People's joined, sent and expiry dates, Security's sessions and log, Notes and activity entries now all use it.
- **Removing one MCP grant is no longer styled destructive.** On AI assistants only Revoke stays destructive; "Remove <grant>" is a plain row action.
- **Avatar upload and removal work on PostgreSQL with string or uuid morphs.** Avatars compared `media.model_id` (varchar there) with an integer, a 500 ("operator does not exist: character varying = integer"). The lookups and the avatar holder's media relation now bind the id as a string.
- **People opens, and owners manage MCP connections, without the `settings` feature.** workspace-ui gates `members.manage` and mcp gates managing connections on `workspace.settings`, but only `settings` declared that capability. A host without `settings` never defined it, so it read as off: People was a 404 for every owner, and so was managing another member's MCP connection, whatever `kit.capabilities` said. workspace-ui and mcp now declare `workspace.settings` themselves. A capability declared by more than one feature is kept once.
- **Workspace invites offer member roles only.** People, its Invite modal and Change role never offer a scoped Concierge role (such as `guest`), even when a host's `GrantPolicy` lists one, and an invite or role change posted with a scoped role is refused (403, `role_not_grantable`).
- **A missing declared permission comes back on the next migrate.** The deploy sync skipped whenever the catalog fingerprint was unchanged, even if the database had lost a declared permission. It now syncs again while any declared permission is missing.
- **`Slider` type-checks under vue-tsc.** `:aria-valuetext` tested the `valueText` function prop itself, which TypeScript reports as always true (TS2774) and fails a host's `vue-tsc`; it now tests whether the prop was given.
- **A failed save no longer stays "Not saved" after further edits** ([docs/workbench.md › Form frame](docs/workbench.md#form-frame)). A Workbench with `:form` whose form was already dirty kept "Not saved" through every later edit. The next edit now puts the bar back to "Unsaved changes" (`editedSaveState`), for a `useSubmitForm` and a `useForm` alike. The browser job checks both.
- **Security: asking for a reset link no longer tells whether an account exists** ([docs/onboarding.md › Password reset](docs/onboarding.md#password-reset)). Fortify answered an unknown address (or a throttled one) with an `email` error, a 422 for JSON, so the form could test addresses. session-ui now answers both of Fortify's reset-link responses the same: back with the `status` flash `kit::ui.auth.reset_link_sent` ("If an account exists for that email, we've sent a password reset link."), or `200 {"message"}` for JSON. A malformed address is still a 422 and throttling a 429. Only Fortify's defaults are replaced, so a host's own binding still wins; a host with its own neutral binding can drop it. `composer test:onboarding` checks an existing account, an unknown one and a well-formed address nobody has get byte-identical redirects, flashes and JSON.
- **Mail links are https on an https app.** The manage-notifications link and the password reset link were built from the current request, so behind a TLS-terminating proxy they could read `http://`. They're now built on `app.url`.
- **session-ui's user foreign key migrations pass a host's PHPStan.** `000501` and `000503` typed `user()` as a bare `array` (`missingType.iterableValue`) and built the user model with `new (config(...))`, an `object` without `getTable()` or `getKeyName()` (`method.notFound`): six errors at level 7 in a host that analyses `database/`. `user()` now returns `array{string, string}`, and the configured class is read as `class-string<Model>`. The model is built and read exactly as before. A new `composer test:phpstan-stubs` (`bin/phpstan-stubs.sh`, a CI step) analyses every PHP stub, with `.stub` dropped, at PHPStan level 8 against the kit's vendor.
- **workspace-ui's pages type-check on vue-tsc 2.** The Placeholder pages and Settings › People cast to an inline object type in the template (`as { label: string; url: string }[]`), which vue-tsc 2 can't parse (TS1005). Each page now names the type in `<script setup>` and casts to that name. The components type-check (`bin/typecheck-components.sh`, CI's vue-tsc job) now covers every Vue and TypeScript file a feature installs into `resources/js` (each `feature.json` `files` entry, at its installed path), not only core's components, the shell and the guest pages, and runs on vue-tsc 2.2.12 (installed as `vue-tsc-2`) as well as 3, each against Inertia 3.9.1 and 3.7.1.

## v0.7.6

### Upgrading

- Run `kit:update plan|apply` for `core` (re-pinned `sha256:5b4af9a6…b7df` → `sha256:b7a9b9ba…5e9d`): this adds `Kit/Form/pendingWork.ts`, and `Kit/Form/formFrame.ts`, `Kit/Form/FormActions.vue`, `Kit/Form/BulkDrop.vue`, `Kit/Workbench/Workbench.vue` and `Kit/index.ts` take the leave-guard changes below. A host with a hand-rolled Back/Forward or pending-upload guard beside a kit form frame can drop it, or keep it with `warnOnLeave: false`.

### Added

- **Pending work counts as unsaved** ([docs/submit-form.md › Pending work](docs/submit-form.md#pending-work)). `usePendingWork()` is the page's registry of work the form doesn't see yet: `track(promise)` holds it until it settles, `begin()` returns an idempotent `end()`, and `pending` and `count` are readable. While any is registered, the leave guard of `FormActions`, `FormCard` and a Workbench with `:form` treats the page as unsaved, even with a clean form. BulkDrop's `direct` uploads register themselves. `createPendingWork()` makes a separate registry. Both are exported from the kit barrel. `tests/js/pending-work.test.mjs` covers the registry.

### Fixed

- **The leave guard holds Back and Forward** ([docs/submit-form.md › Leaving the page](docs/submit-form.md#leaving-the-page)). It caught only Inertia GET visits and closing the tab, so Back from a dirty form left it without asking. Where the browser has the Navigation API, a same-document traverse is now cancelled and asked about, and made again on Leave. Elsewhere the guard keeps one extra history entry for the page while it's unsaved, so Back lands on the page itself and asks; the entry is taken off when the page is clean, when a save starts and before a confirmed visit, so no duplicate entry is left behind. Stay keeps the page and its edits; Leave always goes.
- **A save's own follow-up visit is no longer held.** The guard let a visit through only in the same task as the form's submit event, so a `router.visit()` in `onSuccess`, where Inertia's `useForm()` is still dirty, asked "Leave this page?" after a successful save. The guard is now saving from the submit (or `processing` turning on) until `processing` is off and every visit started meanwhile has finished. The browser job checks all of this on the real `@inertiajs/vue3` (`leave.html`): Back dirty and clean, with and without `window.navigation`, an upload in flight, and a save whose `onSuccess` visits another page.

## v0.7.5

### Upgrading

- Run `kit:update plan|apply` for `core` (re-pinned `sha256:9a290690…555b` → `sha256:bda1ecaa…c43e`) and `session-ui` (`sha256:c59375ef…dd74` → `sha256:287b46fe…d2ed`): `Kit/Form/PasswordInput.vue` follows its form's reset, and `Auth/Login`, `Auth/ForgotPassword`, `Auth/ResetPassword`, `Auth/ConfirmPassword` and `Auth/VerifyEmail` take the two fixes below.
- **tey/standards ^0.11.54 is required.** Earlier releases reject the adoption inventory's new `features.<id>.composer` key (exit 2), so kit raises its floor with it.
- Run `kit:update plan|apply` for `core` (re-pinned `sha256:bda1ecaa…c43e` → `sha256:87f1548e…8cde`): `Kit/Form/submitForm.ts` adds `httpSubmit`, and `Kit/index.ts` exports it. A handler that awaits Inertia's `useHttp` directly should move to `httpSubmit` (below).
- Run `kit:update plan|apply` for `core` (re-pinned `sha256:87f1548e…8cde` → `sha256:5b4af9a6…b7df`): `Kit/Form/Slider.vue` is new, `Kit/Form/RadioCardGroup.vue` gains the `option` slot, image tiles and `columns`, and `Kit/contract.ts` and `Kit/index.ts` export them. `RadioCardOption` now needs a `label` or an `image` (with `alt`); an option with a label is unchanged.
- Run `kit:update plan|apply` for `session-ui` (re-pinned `sha256:287b46fe…d2ed` → `sha256:abbeb463…c64f`): `Auth/Login`, `Auth/ForgotPassword`, `Auth/ResetPassword`, `Auth/ConfirmPassword` and `Auth/VerifyEmail` take the type fix below. No behaviour changes.

### Fixed

- **A rate-limited auth submit no longer opens Inertia's error modal.** The guest auth pages handed their 429 handler to `<Form>` as `@http-exception`, but `<Form>` before Inertia 3.8 has no `onHttpException` prop: the listener was never called, so Laravel's 429 page (from `throttle:`) still opened in Inertia's modal. The pages now pass it as the visit option (`:options="{ onHttpException }"`), which every Inertia 3 `<Form>` honours, and the in-card "Too many requests" alert shows. The browser checks now run these pages on the real `@inertiajs/vue3` (3.7.1) and shadcn-vue Input, answering each submit with Laravel's 429 HTML or an Inertia response with errors.
- **A failed sign-in, reset or confirmation really clears the password.** `reset-on-error` resets the input in the DOM only, and `PasswordInput` kept its own value, so the next re-render (showing the password, an error appearing) wrote the old password back. The pages now hold their password fields (`v-model`) and clear them on an error or a 429, and `PasswordInput` follows its form's `reset` event (a native reset, or Inertia's whole-form reset), so a host form's reset clears it too.
- **The adoption inventory lists each feature's composer dependencies.** `resources/adoption/surfaces.json` `features.<id>.composer` now carries every feature's `feature.json` `requires.packages` keys (less `php` and `laravel/framework`), and the schema allows the key. tey/standards read `spatie/laravel-multitenancy` in an app's composer.json as a hand-rolled `workspaces.tenancy` signal, because kit carries it only in `require-dev`; tey/standards 0.11.54 exempts a package an installed feature declares here. The drift test rebuilds the list from the feature.json files.
- **A `useSubmitForm` handler over Inertia's `useHttp` no longer reads a 422 as a success.** `useHttp` doesn't reject on a validation failure: it calls `onError` and resolves `undefined`, so a handler that awaited it returned normally and the form showed Saved for a refused save. The docs said a `useHttp` error is read from what it throws, which is only true of the other statuses; they now say to use `httpSubmit` ([docs/submit-form.md › With Inertia's useHttp](docs/submit-form.md#with-inertias-usehttp)).
- **The guest auth pages type-check on every Inertia 3.** They bound `:options="{ onHttpException: tooMany }"` inline, and `<Form>`'s `options` type (`FormComponentOptions`, a `Pick` of `VisitOptions` without `onHttpException`) failed vue-tsc's excess-property check (TS2353) in a host. Each page now types the handler as the visit's `onHttpException` and widens it to `<Form>`'s `options` type (`:options="formOptions"`), both read off `@inertiajs/vue3`'s own `Form` and `router.visit`, so no stub imports `@inertiajs/core`; at runtime `<Form>` still spreads it into the visit. The components type-check (`bin/typecheck-components.sh`, CI's vue-tsc job) now covers these five pages and runs a second time against `@inertiajs/vue3` 3.7.1 (installed as `@inertiajs/vue3-37`, `typecheck/tsconfig.inertia-3.7.json`) as well as the pinned current version.

### Added

- **`httpSubmit((data, hooks) => request)`**, a `useSubmitForm` handler over a `useHttp` request: pass it the hooks it gives you (`http.post(url, hooks)`). A 422 rejects with a `SubmitError` of the field errors; a 409 `stale_write` rejects as the conflict (`form.conflict`); any other status, a network failure, and a resolve of `undefined` with no `onError` reject with the generic message. Only a 2xx resolves, with the response data. Exported from the kit barrel. `node --test tests/js/submit-form.test.mjs` covers each outcome over a stand-in for `useHttp` 3.9.1, including a bare `useHttp` handler that reads a 422 as success.
- **`<RadioCardGroup>` tiles** ([docs/radio-card.md](docs/radio-card.md)). The `option` slot (`{ option, checked, disabled }`) replaces a card's body while the native radio, its label and the focus ring stay the kit's. An option with `image: { src, alt }` is an image tile: a lazy, async image in a square `object-cover` box, so ~100 tiles load without layout shift, named by its label or its image's `alt`. A checked image or slot tile shows the primary ring and an `aria-hidden` check mark, so the state isn't colour alone. `columns` (`2`, `3`, `4`, `6` or `auto`, at least 7rem a tile) lays the cards in a grid. A disabled option stays a native disabled radio the arrow keys skip.
- **`<Slider>`** ([docs/slider.md](docs/slider.md)), a native range input: `v-model` number, `min`, `max`, `step`, `disabled`, `invalid`, `valueText` for `aria-valuetext`, `input` emitted live and `change` on release, and `show-value` for a visible `<output>` linked by `for`. Caller attributes land on the input; in a Field it is described by the Field's description and error; in a locked LockedForm it is read-only.
- **The adoption inventory counts `Slider`** under `form.inputs`, and a raw `<input type="range">` in a Vue or Blade template as hand-rolled (it also marks the app `has-forms`).

## v0.7.4

### Upgrading

- Run `kit:update plan|apply` for `session-ui` (re-pinned `sha256:592e21c4…7353` → `sha256:c59375ef…dd74`): `Auth/Login`, `Auth/ForgotPassword`, `Auth/ResetPassword`, `Auth/ConfirmPassword` and `Auth/VerifyEmail` take the auth-state fixes below. `ResetPasswordViewModel` gains `status`; a host that hand-copies `types/kit.d.ts` copies it again. A host overriding `lang/vendor/kit/{locale}/ui.php` can add `form.throttled` and `form.throttled_retry`.
- **`kit.people.hide_grants` needs `tey/concierge` 0.9.3 or later**, for `MembersIndex::scopeMembersUsing()`. With no hidden grants nothing changes on any Concierge the workspaces feature allows (`^0.8.4 || ^0.9`); with some on an older one, the app refuses to boot ("kit.people.hide_grants needs tey/concierge 0.9.3 or later"), never a page. The kit's own checks now resolve Concierge `^0.8.4 || ^0.9` (was ^0.8.4), the range the workspaces feature already allows. No stub changes, no re-pin.

### Added

- **`kit.people.hide_grants`**: a list of Concierge grants (roles) whose holders the people lists leave out, such as a support role ([docs/dashboard.md › Hiding people by grant](docs/dashboard.md#hiding-people-by-grant)). A member holding one of them in the workspace is absent from Settings › People (rows and the Members count alike), the People widget and people search, and their own Change role and Transfer ownership pages, role change and removal by id are a 404. The default is `[]`; a value that isn't a list of names is refused at boot. `composer test:people-hide-grants` (new, in CI) covers each surface.

### Changed

- **The auth forms validate in the card, not in the browser.** `Auth/Login`, `Auth/ForgotPassword`, `Auth/ResetPassword` and `Auth/ConfirmPassword` carry `novalidate`, so the server's field errors render in the card (an address like "nobody" gets the "valid email address" error) instead of the browser's own bubble. The fields keep `type="email"`, `required` and `autocomplete`.

### Fixed

- **The guest auth pages keep a rate-limited submit in the card.** A 429 from a limiter (Fortify's login limiter, the verification resend, a reset or reset-link request) opened Inertia's error modal over the page. `Auth/Login`, `Auth/ForgotPassword`, `Auth/ResetPassword`, `Auth/ConfirmPassword` and `Auth/VerifyEmail` now refuse the modal for a 429 only (`onHttpException` returns false), clear the stale field errors and show an in-card alert (`role="alert"`): "Too many requests. Try again in N seconds." when the response carries `Retry-After`, else "Too many requests. Try again in a moment." The copy is in the kit's `ui` lang file (`form.throttled`, `form.throttled_retry`). Any other HTTP error still gets Inertia's modal; nothing the server allows or limits changes.
- **A failed sign-in, reset or confirmation clears the password and marks the field.** `Auth/Login`, `Auth/ResetPassword` and `Auth/ConfirmPassword` reset their password fields on error, set `aria-invalid` on the fields with an error, and move focus to the first one (the email after bad credentials).
- **A bad or expired reset token is visible.** Fortify reports it on `email`, a hidden field on `Auth/ResetPassword`, so nothing showed. It now shows as an in-card alert with a "Request a new link" link to `/forgot-password`.
- **The reset-password page's status comes from its view model.** `ResetPasswordViewModel` takes `status` (the flashed session status), so the `FormStatus` on that page shows the server's status without the host supplying it.
- **The sign-in page focuses the email field on load**, as `Auth/ConfirmPassword` already focuses the password.

## v0.7.3

### Upgrading

- Run `kit:update plan|apply` for `core` (re-pinned `sha256:909d632f…822e` → `sha256:9a290690…555b`): `feature.json` adds `class-variance-authority` and `tw-animate-css` to `requires.npm`. No stub changes.
- The dev floor for tey/standards is now `^0.11.52`, the first release that reads an inventory's `features` block.

### Added

- **CI guards the adoption inventory's completeness** (contributor-facing). `composer test:adoption-completeness` (`tests/AdoptionCompletenessCheck.php`, in the same CI job as the other adoption checks) fails when a page, layout or shell component a feature installs under `resources/js/pages` is named by no `surfaces.json` row's `uses.files`, `uses.components` or `uses.imports` and has no entry in the new `resources/adoption/internal.json`, and when a row with `handRolled` signals has no adoption fixture expecting it `hand-rolled` (or an `unproven` entry there). Stale `internal.json` entries fail too, and every entry needs a reason. Rows `adopted` in no fixture are listed as a note. To pass, `uses.files` now also names the shell partials (`UserMenu`, `WorkspaceSwitcher`, `Breadcrumbs`, `GlobalSearch`, `UserAvatar`, `Wordmark`, `FocusShell` under `shell.workspace`; `GuestShell` and `Public/Markdown` under `shell.public`), the remaining auth screens (`ResetPassword`, `ConfirmPassword`, `VerifyEmail`), the dashboard partials, `Sections/Index`, `Search`, the placeholder, error and no-workspace pages (`workspace.pages`), `Settings/Delete` (`workspace.settings`) and the People pages and invitation page (`access.members`); `internal.json` lists the sample notes pages and the welcome steps. New fixtures pin a hand-rolled outcome for the 19 rows that had none: `public-shell-hand-rolled`, `split-hand-rolled`, `search-hand-rolled`, `action-bar-hand-rolled`, `menu-hand-rolled`, `modal-hand-rolled`, `rich-text-hand-rolled`, `list-hand-rolled`, `badge-hand-rolled`, `avatar-hand-rolled`, `alert-hand-rolled`, `activity-hand-rolled`, `timezone-hand-rolled`, `auth-hand-rolled`, `passkeys-hand-rolled`, `teams-hand-rolled` (`workspace.pages`, `access.members`, `workspaces.tenancy`) and `mcp-hand-rolled`. No stub changes, no re-pin.

### Changed

- **A workspace without the dashboard opens its first navigation page.** With `workspace.dashboard` off, the workspace root (`/@{workspace}`, and `/` in the short form) was a 404. It now redirects (302) to the first primary navigation page the viewer may open, or to `/me/workspaces` when there is none. At the kit's home, a person with several workspaces still goes to the root of the one they last used, so with the dashboard off they land on its first page instead of the workspace list ([docs/dashboard.md › Without a dashboard](docs/dashboard.md#without-a-dashboard)). Give your page `order` < -10 to make it first. Only the capability being off redirects: a role that lacks `dashboard.read`, a non-member and a JSON client are refused as before. An accepted invitation's landing uses the same lookup, unchanged. No stub changes, no re-pin. `composer test:workspace-root` (new, in CI) covers it; `test:capability-guard` now expects the root's redirect.

### Fixed

- **standards:adoption no longer reads the kit's own dependencies and host UI as gaps.** `resources/adoption/surfaces.json` now carries a top-level `features` object: for each feature with `requires.npm` or `requires.host_ui`, its npm package names and its host UI primitives, exactly as its `feature.json` lists them. tey/standards 0.11.52 treats those packages as the kit's (never a package.json gap or a third-party import) and those `components/ui` files as kit-owned (never an app component, gap or hand-rolled hit) for each installed feature. The schema allows the field, and the inventory test fails when it drifts from the `feature.json` files.
- **core declares every npm package its components need.** `Kit/Feedback/alertVariants.ts` (like the shadcn `button` it pairs with) imports `class-variance-authority`, and the kit's menus, toasts and select animate with `tw-animate-css` utilities (`animate-in`, `fade-in-0`, `zoom-in-95`); neither was in `requires.npm`, so a host without them got no plan attention for it. Both are now required, at `^0.7.1` and `^1.4.0`.

- **The adoption inventory reads hand-rolled account and settings pages wherever they live.** `account.pages` and `workspace.settings` applied only when a route URI said `settings`, so an app serving its own account page at `/account`, or workspace settings at `/w/{workspace}/deletion`, read `n/a`. Two facts computed from file names close that: `has-account-pages` (pages under `Account/`, `Me/`, `Profile/`, `Security/`, `Preferences/`, `Settings/{Account,Profile,Security,Password,Preferences}/`, and `*AccountSettings*`, `*ProfileSettings*`, `*UserSettings*`, `*UserPreferences*` pages) and `has-workspace-settings-pages` (`Teams/Show.vue`, `Team*/Settings/`, `Workspace*/Edit`, `Workspace*/Deletion/`, `Organisation`/`Organization` settings, `Settings/Workspace*`, `Settings/Team*`, and `*TeamSettings*`, `*WorkspaceSettings*`, `*OrganizationSettings*` pages). Both read inside tey/mod module page folders too, and never flag the kit's own `Workspace/Account/**` and `Workspace/Settings/**` pages or `components/ui/**`. A domain component such as `SlideSettings.vue` matches none of them. `account.pages` also counts the kit's Password and Delete pages as adoption.
- **New surfaces: `settings.frame` and `mcp.connections`.** `settings.frame` is the account and workspace settings frame (`Workspace/Account/Layout.vue`, `Workspace/Settings/Layout.vue`); an app's own `Account/Layout.vue`, `Settings/Layout.vue`, `Settings/Index` or `layouts/settings/**` reads hand-rolled. `mcp.connections` is the AI assistants page (`Workspace/Settings/Connections/Page.vue`); `*Connection*`, `*ConnectedApp*`, `*Assistant*` and `*Token*` pages under `Settings/`, `Account/`, `Profile/` or `Me/`, `ConnectedApp*/`, `ApiTokens/` and Jetstream's `API/` pages, and an app controller, view model, action or Livewire class referencing Passport's `Token`/`TokenRepository` or Sanctum's `PersonalAccessToken` read hand-rolled.
- **`platform.timezone` flags an app's own timezone picker.** A `*Timezone*.vue` outside the kit's components and Welcome timezone pages reads hand-rolled. The kit ships no passkey management page (only the `PasskeyOffer`), so `auth.passkeys` is unchanged.

The fixtures `account-hand-rolled`, `account-kit-installed` and `slide-settings-domain` pin these outcomes. No stub changes, no re-pin.

## v0.7.2

### Changed

- **A person with several workspaces lands on the one they last used.** The kit's home (`kit.home`) sends a signed-in person with several workspaces to the workspace they last opened (the session's current one), while they are still an active member and may open its dashboard; with none, or a stale one (removed, suspended, not admitted, deleted), it is the workspace list as before. For a signed-in person the logo (`shell.product.url`) and `shell.links.home` now link to `kit.home` too, not `/me/workspaces`; the switcher and a guest's shell are unchanged. One workspace still shows its dashboard there, and a guest still signs in first. Sign-in lands on `kit.home` with workspace-ui too: the kit's `fortify.home` default is now `kit.home` with or without workspace-ui (it was `/workspaces`, the list). A host with its own `config/fortify.php` keeps its `home`; set it to your `kit.home` (`/` by default) to land on the last workspace. No stub changes, no re-pin.

## v0.7.1

### Upgrading

- `StartKitRequest` moved from `Tey\Kit\Features\SessionUi\Http\Middleware` to `Tey\Kit\Features\Core\Http\Middleware`, and core now registers it (see Fixed). The old name is a deprecated alias of the new class, to be removed in a later release: a host that names it (a route's `withoutMiddleware`) keeps working, but should switch to the new namespace. No stub changes, no re-pin.
- Run `kit:update plan|apply` for `core` (re-pinned `sha256:6537c1e1…3fa7` → `sha256:909d632f…822e`): `Kit/Form/submitForm.ts` and `Kit/Form/formFrame.ts` are new, and `Kit/Form/FormActions.vue`, `Kit/Form/FormCard.vue`, `Kit/Workbench/Workbench.vue`, `Kit/Workbench/WorkbenchActions.vue`, `Kit/Workbench/WorkbenchNavigator.vue`, `Kit/Workbench/workbench.ts`, `Kit/contract.ts` and `Kit/index.ts` change for `useSubmitForm` and the Workbench's `:form` (Added). Nothing changes for a page that doesn't use them: a Workbench without `:form` renders as before.
- **A stale write on an Inertia request is now a JSON 409, not the error page** (Changed). A host whose page or test expected the `Workspace/Error` page (or its own error page) when `updateIfCurrent()` refused a stale save from an Inertia visit now gets `{"error":"stale_write"}` with status 409, which Inertia hands to `onHttpException`. Handle it there (the Workbench's `:form` and `useSubmitForm` already do), or update the test. Every other error code still renders the error page.

### Added

- **`useSubmitForm(initial, handler, options?)`, a form saved by the app's own handler** ([docs/submit-form.md](docs/submit-form.md)): a `fetch`, `useHttp` or a socket, never an Inertia visit. It returns what `FormActions` reads from a `useForm()`, plus `data`, `errors`, `submit()`, `setDefaults()` and `conflict`. A `SubmitError`, a thrown fetch `Response` or `useHttp` error (422 Laravel errors to the fields, 409 `stale_write` to `conflict`, any other status a generic message) and a thrown Laravel 422 object are read in that order; anything else is the generic message. Messages are plain text capped at 300 characters. Options: `timeout`, `resetOnSuccess` (`true` or a list of fields), `transform` and `warnOnLeave`. A double submit is ignored.
- **`FormCard` with a `useSubmitForm()` is the `<form>` itself** (novalidate): Enter and Save submit with no visit, a failure focuses the first invalid field, and the `_form` message shows above the bar. `submit` stays the action descriptor.
- **The Workbench's form frame, `:form`** ([docs/workbench.md › Form frame](docs/workbench.md#form-frame)): an Inertia `useForm()` with `save` (the action descriptor it submits to), or a `useSubmitForm()`. One `<form novalidate>` around the grid, Save as the bar's primary submit (the app's actions go secondary), ⌘S / Ctrl+S, Saving… and Saved from the form, an errors summary that reveals and focuses the first invalid field, the conflict alert on a 409 with the edits kept, and the leave-page guard. `@submit` replaces the kit's submit.
- **`formFrame.ts`**: the form status and the leave-page guard, taken out of `FormActions` and shared with the Workbench. A frame inside one that is guarding registers no second guard.

### Changed

- **A stale write answers JSON on an Inertia request.** When kit's stale-write guard refuses a save (`RuntimeException('stale_write')`), an Inertia request now gets the same JSON 409 `{"error":"stale_write"}` as a JSON one, so the page keeps the person's edits and shows the conflict instead of being replaced by the error page. Only `stale_write`: every other error code, and a 404, on an Inertia request still renders the error page. A PHP check sends a stale save through the real kernel and compares the body to `tests/fixtures/stale-write-409.json`, the file the JS test feeds `useSubmitForm`.

### Fixed

- **The kit's props survive a flush on a host without session-ui.** The per-request start (`StartKitRequest`: the registry's `startRequestUsing` hooks, the request memo and access's memos, and `KitShares::restore()`) was session-ui's, so a core and shell host without it lost `kitUi`, `kitToasts` and `shell` after `Inertia::flushShared()` (pest-plugin-browser's, before each request, or an Octane-style reset), and its own early middleware read around the request memo. Core now prepends it to `web` and to the middleware priority list on every host that adopts core; session-ui keeps `PrepareKitRequest` (the late restore and the session-dependent brand switch) and no longer adds `StartKitRequest`, so it is registered once. The host still wins: restore only fills keys Inertia's factory doesn't hold. `composer test:core-request-start` (new, in CI) runs a core and shell host through the real HTTP kernel; `test:request-order` now counts `StartKitRequest` once in `web` and in the priority list with session-ui, under either name.
- **`kit:status` flags a request start that is off.** Core joins `StartKitRequest` to `web` only when the app defines that group as core boots, so an app that defines `web` later, or not at all, quietly ran without request memos and lost the kit's Inertia props after a flush. With core adopted, status now carries a `web StartKitRequest` host step: met when `web` holds it (the deprecated session-ui name counts), else attention with the fix. `test:status` covers all three cases.
- **Enter in the Workbench's navigator filter no longer submits a form around it.**

## v0.7.0

### Upgrading

- Run `kit:update plan|apply` for `mcp` (re-pinned `sha256:29d14952…750e` → `sha256:e35e2879…7ae0`): `Mcp/Authorize/Page.vue` takes the "Also allow" grant checkboxes below. Nothing to do for an app with no explicit tool: the fieldset renders only when there is a grant to offer.
- Run `kit:update plan|apply` for `shell` (re-pinned `sha256:6b2a9dac…5077` → `sha256:93780271…035d`): the manifest gains the `vite_global_types` host step below; no stub changes.
- The kit's runtime floors are now `tey/mod ^0.11.6`, `tey/standards ^0.11.51`, `spatie/image ^3.9` and `laravel/mcp ^1.0.2` (see Fixed). An app on an older version of any of them gets the new one on `composer update`; nothing else to do.
- Run `kit:update plan|apply` for `mcp` (re-pinned `sha256:7e095959…f01b` → `sha256:29d14952…750e`): `Mcp/Authorize/Page.vue` shows the redirect host and the unverified-app note below, and the migration `0001_01_02_000603_create_kit_mcp_registrations_table` is new. Then `php artisan migrate`.
- The `mcp` feature now serves its own `/.well-known/oauth-authorization-server` and `/.well-known/oauth-protected-resource` documents (root and path-suffixed) and no longer calls `Mcp::oauthRoutes()`. A host that re-declared those routes over laravel/mcp's (to advertise its scopes) can drop them: `scopes_supported` is the kit's token scopes, which include the host's. A host that re-declared `POST /oauth/register` over laravel/mcp's controller can drop that too and set `kit.mcp.registration` to true; its existing clients keep working. `token_endpoint_auth_methods_supported` is now `["none"]` only.
- A host's unregistered-`redirect_uri` test that expected Passport's 401 `invalid_client` JSON for a browser request now gets the kit's 400 page; JSON requests keep the 401. The `laravel/mcp` requirement is `^1.0.2`.
- **A client that registered `http://localhost/...` (or `http://127.0.0.1/...`, `http://[::1]/...`) now matches that redirect on any port** at authorize and token time (RFC 8252 §7.3), as Claude Code's per-session port needs. Only the port is free: the scheme, host, path and query still match exactly, and nothing changes for `https` redirects.
- New migration for `mcp`, `0001_01_02_000603_create_kit_mcp_registrations_table` (the `kit_mcp_registrations` table: which OAuth clients came from `POST /oauth/register`). Run `kit:update plan|apply` for `mcp`, then `php artisan migrate`. Until it is migrated, registration answers 500 `server_error` and `kit:mcp:clients` refuses. A client registered before (laravel/mcp's registration, or the kit's before this table) is not in it: `php artisan kit:mcp:clients --adopt=<client id>` records one by hand, so that `--revoke` and `--prune-unused` can touch it; the kit never guesses.
- Run `kit:update plan|apply` for `core` (re-pinned `sha256:ea1d2e42…3b8c` → `sha256:652e0756…7ac3`): `Kit/Form/Amount.vue` is new, and `Kit/Form/InputNumber.vue`, `Kit/Form/number.ts`, `Kit/contract.ts` and `Kit/index.ts` change for percent, symbols and the shared `kitNumber` defaults.
- **Money inputs no longer default to CAD.** Set `KIT_CURRENCY=CAD` (config `kit.currency`) to keep the old symbol, or pass `currency` per input.
- Run `kit:update plan|apply` for `core` (re-pinned `sha256:652e0756…7ac3` → `sha256:ca87cd7a…7242`): `Kit/Form/AddressFieldset.vue`, `Kit/Form/AddressText.vue`, `Kit/Form/RegionSelect.vue` and `Kit/Form/address.ts` are new, and `Kit/contract.ts` and `Kit/index.ts` export them.
- Run `kit:update plan|apply` for `core` (re-pinned `sha256:ca87cd7a…7242` → `sha256:bc488ba6…e150`): `Kit/Form/InputTags.vue` and `Kit/Form/tags.ts` are new, and `Kit/contract.ts` and `Kit/index.ts` export them. InputTags puts a caller's `aria-describedby`, `aria-invalid` and `required` on its input, as InputSelect does.
- Run `kit:update plan|apply` for `core` (re-pinned `sha256:bc488ba6…e150` → `sha256:a3439714…0e66`): this adds `Kit/Data/DateTime.vue`, `dateTime.ts` and `useTimezone.ts`.
- Run `kit:update plan|apply` for `core` (re-pinned `sha256:a3439714…0e66` → `sha256:962f4983…6ecb`): this adds the pickers (`Kit/Form/InputDate.vue`, `InputDateRange.vue`, `InputMonth.vue`, `InputYear.vue`, `InputTime.vue`, `InputTimeRange.vue`, `PeriodPicker.vue` and `dateInput.ts`), and `css/kit.css` gains their phone-sheet rule. `core` now declares `@internationalized/date` (`^3.5.0`, already installed with reka-ui) in its npm requirements.
- Run `kit:update plan|apply` for `core` (re-pinned `sha256:962f4983…6ecb` → `sha256:a04c162c…2dd6`): `Kit/Layout/stickyBars.ts` takes the fix below. A bar registered with `register(px)` keeps working: `px` now means its inset from the viewport's bottom, which for a bar flush with the bottom is its height.
- Run `kit:update plan|apply` for `core` (re-pinned `sha256:a04c162c…2dd6` → `sha256:81fceb81…95fd`) and `notes` (`sha256:d373d438…f1b2` → `sha256:1a0455e7…551b`): `css/kit.css` adds the `--success-text`, `--warning-text` and `--info-text` tokens, `Kit/Form/FormActions.vue` shows "Saved" in `text-success-text`, `Kit/Feedback/alertVariants.ts` gives a pale Alert the theme's foreground for its text and a `*-text` token for its icon, and the Notes page's `colours.ts` gives a coloured note the theme's foreground. No kit stub colours text with a raw palette colour any more.
- A host with its own theme (not importing `kit.css`) must define `--success-text`, `--warning-text` and `--info-text` for light and dark; the kit's AA values are a starting point: `hsl(142 76% 26%)`, `hsl(26 90% 33%)` and `hsl(201 90% 32%)` light, `hsl(142 69% 58%)`, `hsl(43 96% 56%)` and `hsl(199 89% 64%)` dark. Until it does, the kit's theme host step reads unmet. A host theme's value wins over the kit's, as for the other tokens.
- session-ui's confirm-password Cancel is now resolved by the bindable `Tey\Kit\Features\SessionUi\Contracts\ConfirmPasswordCancelUrl` (default `ConfirmPasswordCancel`). Nothing to do unless you want your own: bind it. No stub changes, no re-pin.
- Run `kit:update plan|apply` for `core` (re-pinned `sha256:81fceb81…95fd` → `sha256:4a94fc7c…105e`): `Kit/Appearance/useAppearance.ts` takes the storage fix below. No other stub changes.
- Run `kit:update plan|apply` for `core` (re-pinned `sha256:4a94fc7c…105e` → `sha256:6537c1e1…3fa7`): `Kit/Workbench/Workbench.vue` takes the phone-tabs fix below.
- Run `kit:update plan|apply` for `session-ui` (re-pinned `sha256:71617f5d…3108` → `sha256:592e21c4…7353`): `Auth/ResetPassword/Page.vue` gains a `FormStatus` (below).

### Added

- **`kit:status` and `kit:add` flag an undefined connection ability.** `kit.mcp.connection_ability` defaults to `settings.read`, which the settings feature declares; a host without it (or with its own value) had every MCP connection refused as `permission_denied`. With the `mcp` feature, the host requirements now carry a `kit.mcp.connection_ability` config step: met when a feature declares the ability through the Registry or the Gate defines it, else attention naming the key, the effect and the three fixes. `test:status` covers the default without settings, an undefined value, a Gate-defined one and a Registry-declared one.
- **Explicit grants for MCP tools** ([docs/mcp-consent.md › Explicit grants](docs/mcp-consent.md#explicit-grants)). `#[Capability(…, scope: 'x', explicit: true, explains: '…')]` marks a tool that a blanket acts-as-me connection never covers: it is listed and callable only under a connection whose consent named its scope, and a call anyway is refused `scope_required` (403), never reported as unknown. The kit's consent page offers each such scope the person may hold as an unticked "Also allow" checkbox showing the scope's label and `explains`; only the tick grants (the OAuth `scope` parameter never does), an existing connection never gains one (skipped consent and refresh keep its scopes), and the approval's audit entry records the grants. `scope` must be a registered token scope and `explains` is required; registration refuses otherwise. On the AI assistants page each grant has its own Remove action (`DELETE …/connections/{id}/grants/{scope}`, audited `workspace.connection.grant_removed`), leaving the connection and its token in place. `Registry::explicitScopes()`, `AuthorizeViewModel::grants()`, `WorkspaceConnection::explicit()` and `removeGrant()` are new. `composer test:mcp-explicit-grants` (34 checks).
- **`kit:status` and `kit:add` check that the Vite config gives @vitejs/plugin-vue the kit's types** (the `shell` feature's `vite_global_types` host step; [README › Types](README.md)). A page typed with `defineProps<Tey.Kit.…>()` is resolved at build time from `script.globalTypeFiles`, so a production build fails without `vendor/tey/kit/types/kit.d.ts` there; a tsconfig include alone serves the editor and vue-tsc. The Vite config (`vite.config.ts`, `.js` or `.mjs`) is read as text, never run: the step is met when an array literal under `globalTypeFiles` names the kit's types (a plain path or a `path.resolve(...)` of it), unmet with the exact snippet `vue({ script: { globalTypeFiles: ['vendor/tey/kit/types/kit.d.ts'] } })` when the key is missing or the list lacks it, and "can't verify" (unmet, never passed) when there is no Vite config, it can't be read, or `globalTypeFiles` is not an array literal. Attention, not blocking, like the other host steps. For a config the kit cannot read, `kit.host.vite_global_types = 'manual'` (`KIT_HOST_VITE_GLOBAL_TYPES=manual`) records that a person verified it; the step then reads "verified manually". `composer test:status` covers each case.
- **`kit.mcp.server.page_size`** ([docs/mcp-tools.md › The server's name and instructions](docs/mcp-tools.md#the-servers-name-and-instructions)). How many tools, resources or prompts one MCP list answer carries, 50 by default (laravel/mcp's maximum; larger values are clamped, a non-number falls back to 50). laravel/mcp's default of 15 hid every tool past the fifteenth from assistants that never follow `nextCursor`. `composer test:mcp-server-config` lists thirty tools in one page by default, pages at a host's 10, and clamps 500 to 50.
- **MCP resources from the host** ([docs/mcp-tools.md › Resources](docs/mcp-tools.md#resources)). `Registry::mcpResources([...])` takes laravel/mcp `Resource` classes or descriptors (`uri`, `name`, `read`, and optionally `mimeType`, `description`, `title`, `capability`), and the workspace server lists and serves them under the same admission as tools: a resource with `#[Capability]` (using `GatedByCapability`) or a descriptor's `capability` is absent while that capability is off or out of plan, and a read of it anyway is refused with the reason (the kit's `resources/read` method), not as unknown; a resource without one (docs) is always listed. A read runs inside the connection's workspace, and a descriptor's closure receives it. Refused at registration: a non-`Resource` class, a gated class without the trait, an undeclared capability, a descriptor missing its uri, name or read, a relative uri, a uri registered twice, or any of it without the `mcp` feature. `composer test:mcp-resources` covers the list, reads, the gate off and on, an unknown URI and each refusal.
- **MCP client registration and discovery, the kit's own** ([docs/mcp-registration.md](docs/mcp-registration.md)). Opt-in OAuth 2.0 Dynamic Client Registration (RFC 7591) at `POST /oauth/register`, `kit.mcp.registration` (`KIT_MCP_REGISTRATION`, off by default: the route does not exist), for public clients only: an assistant such as Claude registers itself with no secret issued and no management credentials. Redirect URIs are checked at registration: `https` with a host, `http` to a loopback host on any port (Claude Code's per-session port, RFC 8252), or a private-use scheme the host lists in `kit.mcp.redirect_schemes` (empty by default); never a wildcard, fragment, userinfo, plain `http` elsewhere, or `javascript`, `data`, `blob`, `file`. A per-IP rate limit (`kit.mcp.registration_per_minute`, 10) and an optional `kit.mcp.registration_policy` (a `RegistrationPolicy` class refusing with a reason, 403 `access_denied`). The client is the Passport row laravel/mcp's registration stored, so a client registered before keeps working, with no column added. The discovery documents (RFC 8414 and RFC 9728, root and `/mcp`) are now the kit's, under laravel/mcp's route names, advertising only what the kit implements: `code`, `authorization_code` and `refresh_token`, S256, public clients, the kit's token scopes, and `registration_endpoint` only when registration is on; `Mcp::oauthRoutes()` is no longer called. The 401 on `/mcp` adds `scope="mcp:use"` to laravel/mcp's challenge. Passport's client bridge matches a loopback `localhost` redirect without its port, as league already does for `127.0.0.1`. `kit:mcp:clients` lists registered clients, `--revoke=<id>` revokes one with its tokens, `--prune-unused=<days>` revokes those with no token in that time (`--dry-run` to look first). `composer test:mcp-registration` covers each RFC requirement, the refusals, the limit, the policy, the metadata shape, a pre-existing client and registration off.
- **The consent page names where the assistant sends you.** It shows the redirect host Passport verified for the request, and for a self-registered client (dynamic client registration, or an owner-less public client shaped like one) adds "Unverified app": the name is the client's own claim, so a person can tell a lookalike from the app they expect. `AuthorizeViewModel` gains `redirect_host` and `registered`; the `Mcp/Authorize/Page.vue` stub shows them.
- **PKCE S256 required at authorize.** Every authorization request must carry a `code_challenge` (43 to 128 unreserved characters) with `code_challenge_method=S256`; a missing challenge or the `plain` method is refused with 400 before league sees it, never redirected. Claude and every MCP client send S256 already.
- **The OAuth error page, brandable.** When an authorization request cannot go back to its app (unknown client, unregistered `redirect_uri`, bad PKCE), a browser now gets a readable 400 page instead of Passport's bare `invalid_client` JSON; JSON callers and errors sent back to a verified redirect URI are unchanged. The kit's `kit::oauth-error` view by default; a host sets `kit.mcp.oauth_error_view` to its own view, or `OAuthErrorPage::using(fn (Request, string $error, ?string $description): Response)` for its own page (an Inertia error page, say). A host that subclassed Passport's authorization controller for this can drop that.
- **Money and percent: `<InputNumber kind="percent">` and `<Amount>`** ([docs/money-percent.md](docs/money-percent.md)). Percentages are canonical in percentage points ("12.5" is 12.5 %). Money and percent inputs show the locale's symbol outside the editable text and name the unit in the label; `negative="parentheses"` gives the accounting form. `<Amount>` displays the same canonical strings in tabular figures. Locale and currency default to the new shared `kitNumber` (config `kit.currency`, the app locale), then the browser.
- **`<AddressFieldset>`, `<RegionSelect>` and `<AddressText>`** ([docs/address.md](docs/address.md)). A postal address as one named group, submitted as `address[line1]` … `address[country]`, with autocomplete tokens, labels that follow the country (Province or territory and Postal code, State and ZIP code), Canadian postal codes written A1A 1A1 on blur, and non-blocking hints for unlikely CA and US codes. Regions are the Canadian provinces and territories and the US states and DC, named in English or French; other countries take free text. `<AddressText>` shows an address in an `<address>` element, with a map link only when the app passes its own `mapUrl`. Labels come from the new `address.*` keys in the kit's `ui` lang file.
- **`<InputTags>`, free-text tags as chips** ([docs/input-tags.md](docs/input-tags.md)). Built on `InputSelect` (multiple and creatable), so the combobox, chips and announcements are the same. A separator (`,` or `;`) or Enter adds the typed tag, and Enter takes a suggestion only after the arrow keys move to it. A paste with separators or line breaks adds each piece. Duplicates (ignoring case in the locale), tags over `maxLength`, tags not matching `pattern` and tags past `max` are refused with the reason under the field, never trimmed. Submitted as `name[]`. Reasons come from the new `tags.*` keys in the kit's `ui` lang file.
- **`DateTime`, dates and times for the viewer** ([docs/date-time.md](docs/date-time.md)). It renders a `<time>` with the machine value and the full date in its `title`, in the formats `relative`, `local`, `date`, `time`, `ymd` and `datetime`. A **calendar date** (`YYYY-MM-DD`) is never converted between zones, so it never shifts across midnight or DST. An **instant** (RFC 3339 with its offset) shows in the viewer's timezone, and one without an offset is shown as given, never guessed. `live` re-renders relative times on one shared minute ticker. `formatDateTime()`, `fullDateTime()` and `useTimezone()` are exported too. It uses `Intl` only, with no date library.
- **session-ui shares `kitTimezone`**, the viewer's zone (the `tz` cookie, then the person's saved zone, then the workspace's, then UTC), through KitShares, so it survives a flush. `DateTime`, and the pickers to come, read it.
- **The adoption inventory knows `data.date-display`** (a new `shows-dates` fact). Hand-rolled timeago.js and moment components, and `TimeAgo`/`DateRelative`-style files, count against it.
- **Date and time pickers** ([docs/date-pickers.md](docs/date-pickers.md)): `InputDate`, `InputDateRange`, `InputMonth`, `InputYear`, `InputTime` and `InputTimeRange`, on reka-ui. Each submits plain ISO strings (`2026-11-01`, `2026-11`, `2026`, `09:30`; a range as `name[start]` and `name[end]`). A date, month, year or time is a wall value, never converted between zones; `kitTimezone` only decides today. The calendars use the APG date picker keys and the month and year grids the APG grid keys; on phones they open as a bottom sheet, and in a locked LockedForm they stay shut. A half-filled or reversed range blocks the native submit. `toInstant()` and `fromInstant()` join a date and time into an RFC 3339 instant with the viewer zone's offset (DST gaps move forward, repeated hours take the earlier moment).
- **`Tey\Kit\Validation\IsoDate` and `IsoRange`**, the server rules for those values: `IsoDate::date()`, `month()`, `year()`, `time()` and `instant()` (an offset required) with inclusive bounds, and `IsoRange::dates()` and `times()` for `{start, end}`.
- **Adoption surfaces `form.date-pickers` and `form.time-input`**, with the facts `takes-dates` and `takes-times`.
- **The adoption inventory reads Blade, Livewire and Filament apps** (tey/standards 0.11.51 or later). Every template-tag signal reads Blade views as well as Vue (`"in": ["vue", "blade"]`). Filament resources under `app/Filament/**` count as hand-rolled through class references: `TextInput`, `Select` and `Textarea` for `form.inputs`, `FileUpload` for `form.files`, `Table` and `TextColumn` for `data.table`, `DeleteAction` for `action.confirm` and `Notification` for `feedback.toast`, mirrored into the `has-forms`, `has-file-uploads` and `has-index-pages` facts. A new `has-filament-destructive-actions` fact lets `action.confirm` apply to a Filament app with no delete route. Blade views count for `shell.workspace` (the conventional app layout files), `layout.page` (`<x-app-layout>`, `<x-layouts.app>`), `action.button` (`<button>`, `<x-button>` and the Breeze button components), `feedback.toast` (toast, flash and action-message views) and `appearance.theme` (theme-toggle, dark-mode and appearance views). `platform.timezone` gains nothing: no signal kind expresses hand-rolled timezone handling in PHP or Blade without guessing.

### Changed

- **Money inputs no longer default to CAD.** Without `currency` or `kit.currency`, `<InputNumber kind="money">` shows no symbol (two decimals, the same canonical minor units) and warns in development. Set `KIT_CURRENCY=CAD` to keep the old symbol.

### Fixed

- **A workspace created in the same request is admitted.** `IsKitWorkspace` read `admitted` as null until the model was read back, so a workspace made and used in one request was refused `admission_required`. The trait now mirrors the column's default (true in the kit's migration) on an unsaved or just-created model whose table has the column, so it answers the way its row will; an explicit `admitted => false` stays false, and admission stays distinct from creation (a host whose adopted column defaults to false sets `admitted` to false in its model's `$attributes`). `test:workspace-guard` covers create-then-check.
- **Leaving a tenant no longer wipes Pennant's array store.** `TenantBoundary` and the `FlushFeatureCacheTask` switch task flushed Pennant's cache on every switch; under the `array` store (the kit's default, and tests) that cache is the store itself, so a flag deactivated earlier in the request came back on, and a test that deactivated a capability then called `/mcp` saw it on. Both now flush only for a store with a backend (`TenantBoundary::flushes()`: the default store's driver is not `array`), where the cache can go stale across tenants. `test:capability-guard` and `test:tenant-tasks` cover both stores.
- **A narrow connection no longer sees tools it cannot call.** `GatedByCapability` listed tools by capability and role ability only, so a connection whose scopes covered `settings.read` alone still saw the write tools and got `connection_denied` on the call. Presence now also requires that the calling connection covers the ability the tool is admitted under, the same `WorkspaceConnection::covers()` the call path applies, so `tools/list` exactly matches what is callable; the refusal codes for a call made anyway are unchanged (`connection_denied`, or `scope_required` for an explicit tool). Covered by `test:mcp-explicit-grants`.
- **A long footer or inspector scrolls inside its phone tab.** Below lg the Workbench's footer and inspector tabs rendered their slot straight into the tab's row, with no scroll container, so a long speaker note ran on behind the pinned actions bar and its end could not be reached. Both now sit in a `PaneScroll`, as their panes do at lg and up. The browser suite checks each at 390×844: the tab scrolls, and after scrolling to the end the last line is fully visible above the bar.
- **The reset-password page shows a form status like its siblings.** `Auth/ResetPassword` had no `FormStatus`, where `Auth/ForgotPassword`, `Auth/Login` and `Auth/VerifyEmail` do. It now has one, first inside the form as on ForgotPassword, showing the `status` page prop when a host app supplies one.
- **Dependency floors are tested.** CI's `tests` job gains a `lowest` entry (PHP 8.4, `composer update --prefer-lowest --prefer-stable`) running every check against the oldest versions `composer.json` allows, so a requirement whose floor predates an API the kit uses fails in CI rather than on a host. Its first run raises `tey/mod` to `^0.11.6` (0.11.0 to 0.11.5 lack the rollback fix `test:adopt` needs) alongside `laravel/mcp: ^1.0.2`, and adds `spatie/typescript-transformer: ^3.3` to require-dev (`bin/kit-types.php` uses `withoutManifest()`, new in 3.3.0, which laravel-typescript-transformer ^3.3 alone does not guarantee), `symfony/event-dispatcher-contracts: ^3.5` and `symfony/polyfill-php83: ^1.32` (older ones emit PHP 8.4 implicit-nullable deprecations at boot, which the checks that require a silent boot read as failures), and `spatie/image: ^3.9` in require (laravel-medialibrary ^11.13 allows 3.3, whose WebP fit does not keep the declared width `test:media-conversions` expects; 3.9.0 is the first that does).
- **FormActions' "Saved" meets WCAG AA.** It was `text-green-600`, about 3.3:1 on a white card (AA is 4.5:1), so axe's `color-contrast` failed on every FormCard just after a save. The new `--success-text` token, with `--warning-text` and `--info-text` beside it, is status text on a surface, as `--destructive-text` is: `hsl(142 76% 26%)` light (5.80:1 on background, card and popover, 5.32:1 on accent and muted) and `hsl(142 69% 58%)` dark (11.36:1, 8.68:1 on accent, 8.35:1 on muted); warning is 6.04:1 and 11.70:1, info 6.06:1 and 9.71:1, and at least 5.32:1 light and 7.13:1 dark on accent and muted. A pale Alert's icon takes these tokens (and `--destructive-text` for danger) instead of raw palette colours, and its text, like a coloured note's, takes the theme's foreground. `tests/js/semantic-text.test.mjs` computes the ratios from `kit.css` and refuses a raw palette text colour (`text-green-600`, `dark:text-sky-300`) in any kit resource, and the browser job's `?form-saved` page runs axe's `color-contrast` over a saved FormCard and the pale Alerts, light and dark.
- **A bottom toast clears a pinned bar that the layout holds above the viewport's bottom.** The sticky-bar registry recorded each bar's height, and the Toaster lifted bottom toasts by that much. A filling Workbench's actions bar sits wherever the layout puts it, which under a shell shorter than its 8rem allowance is above the bottom edge, so a bottom-right toast landed on its right-hand buttons (Present, Save). Each bar now registers its inset (the distance from the viewport's bottom to its top), re-measured on scroll and window resize, and toasts clear the largest one. A browser test asserts that no bar button is under a toast, checking each button's left, centre and right, at 1440×900 with bottom-right toasts and at a phone width.
- **`browser/` and `typecheck/` ignore a symlinked `node_modules`** (the pattern no longer ends in `/`, which matched directories only), so a contributor's linked install can't be committed. The resource checks refuse a tracked symlink.
- **session-ui's login page now shows Concierge's one-click local sign-in.** The login view passed no `localLogin`, so the button never appeared; it now carries `LocalLogin::offer()`, which stays the only gate (null outside `local`, and without Concierge).
- **Confirm-password Cancel falls through instead of jumping home.** A refused `cancel` query (off the app, protocol-relative, backslash, `javascript:`, credentials, encoded) now falls to the referer, then to the intended URL one level up when a real non-guest route answers there, then `kit.home`.
- **`kit:status` flags a missing `kit.home` route.** With session-ui and no workspace-ui, sign-in and Concierge's no-workspace redirect land on `kit.home`; with no route answering GET there it now reports attention instead of letting sign-in 404.
- **Blocked browser storage no longer leaves the page blank.** `useAppearance` read and wrote `localStorage` unguarded (in `initializeTheme`, on mount and in `updateAppearance`), so where storage throws on access (site data blocked, some private modes) the app never mounted. Every read and write is now guarded: a failed or unrecognised read falls back to `system`, and a failed write is ignored (the `appearance` cookie still carries the choice). The other core stubs that use storage (`ComputedValueScope.vue`, `SplitPane.vue`/`splitState.ts`, `DataTable.vue`, `Workbench.vue`/`workbenchLayout.ts`) were already guarded. The browser suite mounts the app with `localStorage` and `sessionStorage` throwing.

## v0.6.13

### Upgrading

- **kit v0.6.10–v0.6.12 shipped unresolved conflict markers in `Kit/Layout/Page.vue`; re-run `kit:update apply` for `core`** (re-pinned `sha256:ce15e8de…e8dd` → `sha256:c97858e5…41da`). The shipped file is a known prior version (history.json records it), so an untouched copy is replaced cleanly. A host that hand-resolved the markers sees its copy as edited: take the release bytes, or keep its resolution if it matches the one below.
- A host that re-shares the kit's props in its browser test case after pest-plugin-browser's flush (a `BrowserCase` workaround) can drop that re-share: the kit puts its props back on every web request.
- Run `kit:update plan|apply` for `core` (re-pinned `sha256:f3932382…7dbe` → `sha256:6111274d…1cc8`): `Kit/Workbench/WorkbenchNavigator.vue`, `Kit/Workbench/Workbench.vue` and `Kit/Workbench/workbench.ts` take the item menus below. An item without `actions` renders as before.
- Run `kit:update plan|apply` for `shell` (`sha256:56acbf30…3bb0` → `sha256:efd6116b…ba5e`): the Workspace Layout and its partials take the changes below, and FocusShell is new.
- Run `kit:update plan|apply` for `core` (re-pinned `sha256:6111274d…1cc8` → `sha256:2646246d…77fe`), `shell` (`sha256:efd6116b…ba5e` → `sha256:6b2a9dac…5077`), `session-ui` (`sha256:be81f458…6f4f` → `sha256:71617f5d…3108`) and `workspace-ui` (`sha256:93e9b61a…7bed` → `sha256:2f226d38…39e7`): `css/kit.css` adds the `--destructive-text` token, and every kit stub that coloured text with `text-destructive` now uses `text-destructive-text` (the menus' destructive items, `Kit/Form/Repeater.vue`'s Remove item, `Kit/Overlay/Dialog.vue`'s danger icon, the form and page error messages, `Kit/Action/HeaderStatus.vue`, `Kit/Search/SearchBox.vue`, `Kit/Workbench/WorkbenchActions.vue`, the login error, the workspace switcher's Leave item and the People page's expired date).
- A host with its own theme (not importing `kit.css`) must define `--destructive-text` for light and dark; the kit's AA values are a starting point: `hsl(0 72% 42%)` light and `hsl(0 91% 71%)` dark. Until it does, the kit's theme host step reads unmet. A host theme's value wins over the kit's, as for the other tokens.
- A host that builds navigator items on the server: send `actions` on the PHP `WorkbenchItem` (a list of `Action`) to get row menus, and regenerate or re-copy `types/kit.d.ts`, whose `WorkbenchItem` now has `actions`. A host that sends plain arrays can switch to `WorkbenchItem` unchanged.
- Run `kit:update plan|apply` for `core` (re-pinned `sha256:2646246d…77fe` → `sha256:e0090454…0845`): `Kit/Form/FormStatus.vue` and `Kit/contract.ts` take the FormStatus fix below, and `FormStatus` takes an optional `flashKey`. Pages that pass no `flashKey` keep reading the `status` page prop.
- **An app that flashes its own confirmation with `Inertia::flash()`** can show it with `<FormStatus flash-key="notice" />`: Inertia v3 keeps flash data at `usePage().flash`, not in `page.props`. Fortify's `status` stays a shared prop and needs no change.
- Run `kit:update plan|apply` for `core` (re-pinned `sha256:e0090454…0845` → `sha256:93b89e36…51e0`): `Kit/Workbench/Workbench.vue` takes the slot and the phone layout fix below.
- Run `kit:update plan|apply` for `core` (re-pinned `sha256:93b89e36…51e0` → `sha256:ca1f9248…7179`): `Kit/http.ts` is new, and `Kit/Workbench/useWorkbench.ts`, `Kit/Workbench/workbenchLayout.ts` and `Kit/Feedback/passkeyOffer.ts` take the fix below. A host whose own code reads `response.data.x` from Inertia v3's `http` client can read it through `responseJson(response)` from `@/components/Kit/http` instead.
- Run `kit:update plan|apply` for `core` (re-pinned `sha256:ca1f9248…7179` → `sha256:ce15e8de…e8dd`): `Kit/Action/actionPlacement.ts`, `Kit/Action/ActionMenuItems.vue`, `Kit/Workbench/Workbench.vue`, `Kit/Workbench/WorkbenchNavigator.vue` and `Kit/Workbench/workbench.ts` take the checkbox menu items and `#navigator-item` below. ActionMenuItems now imports `DropdownMenuCheckboxItem` from the host's shadcn-vue `dropdown-menu` (DataTable already did). A descriptor without `checked` and a Workbench without `#navigator-item` render as before.
- No changes needed. A host that relied on its `HandleInertiaRequests`' position for the request memo, or that wraps a kit prop in its own share, keeps working. A workaround that moved kit middleware earlier (such as `prependToPriorityList` for `PrepareKitRequest`) can be removed.
- Run `kit:update plan|apply` for `core` (re-pinned `sha256:c97858e5…41da` → `sha256:12a237c5…e9f8`): `Kit/Form/InputCheckbox.vue`, `Kit/Form/Select.vue`, `Kit/Form/FileInput.vue`, `Kit/Form/RadioCardGroup.vue`, `Kit/Form/InputRichText.vue`, `Kit/Form/InputSelect.vue`, `Kit/Form/InputNumber.vue` and `Kit/contract.ts` take the attribute fix below. InputCheckbox's row is now wrapped in a grid (for its `description`), so a host that styled its row by structure should check it.
- Run `kit:update plan|apply` for `core` (re-pinned `sha256:12a237c5…e9f8` → `sha256:da818a98…6ef1`): `Kit/Layout/StickyBar.vue`, `Kit/Layout/stickyBars.ts`, `Kit/Workbench/Workbench.vue` and `Kit/Workbench/WorkbenchActions.vue` take the fix below. `StickyBar` takes an optional `pinned`.
- **A host with its own `home` route or its own invitation flow** can now keep it. Set `kit.home_name` (for example `app.home`) to rename the kit's home route, and set `kit.routes.session-ui.invitations => false` to leave out the kit's invitation link (transitional; see [docs/catalog.md](docs/catalog.md)). Nothing changes by default.
- Run `kit:update plan|apply` for `core` (re-pinned `sha256:da818a98…6ef1` → `sha256:fa5d0296…4815`): `Kit/Workbench/WorkbenchNavigator.vue`, `Kit/Workbench/Workbench.vue` and `Kit/Workbench/workbench.ts` take the thumbnails and filmstrip layout below. An item without `thumbnail` in the default `list` layout renders as before. A host that copies `types/kit.d.ts` re-copies it: `WorkbenchItem` has `thumbnail`, and `WorkbenchThumbnail` is new.
- Run `kit:update plan|apply` for `core` (re-pinned `sha256:fa5d0296…4815` → `sha256:ea1d2e42…3b8c`): `Kit/Form/SegmentedToggle.vue` is new, and `Kit/index.ts`, `Kit/contract.ts` and `Kit/Layout/PaneTabs.vue` take the changes below. **PaneTabs looks different:** its pressed pane is no longer a primary-filled button but a neutral raised segment in a muted track. Its semantics, props and events are unchanged. A host that styled around the old primary button, or asserted its classes, should check its phone tabs.

### Added

- **Workbench navigator thumbnails and a filmstrip layout** ([docs/workbench.md › Thumbnails and filmstrip](docs/workbench.md#thumbnails-and-filmstrip)). A navigator item takes an optional `thumbnail` (`{ src, alt }`, exported as `WorkbenchThumbnail`; `alt` is required, `''` for a decorative image that repeats the label), rendered as a lazy, async-decoded `<img>` inside the item's `role="option"` row in a fixed-aspect box, so the row doesn't shift when it loads. `navigator-layout="filmstrip"` on the Workbench (`layout` on WorkbenchNavigator) lists the items as a Slides-like editor's left rail: the item's number, a 16:9 thumbnail (an empty placeholder box without one) and the label; `list` stays the default. `#navigator-thumbnail` (`{ item, index, selected }`, typed as `WorkbenchNavigatorThumbnailSlotProps`; `thumbnail` on WorkbenchNavigator) fills each filmstrip box with the host's own render, such as a scaled live slide, ahead of `thumbnail.src` and the placeholder. Its wrapper is `inert` and `aria-hidden`, and the box has `contain: strict` with overflow hidden, so the render can't take focus, change the option's name or move the layout. List rows take no thumbnail slot. The listbox semantics, keys, Alt+↑/↓ reorder, drag, filter, F6, `#navigator-item` (the label part) and the row menus beside the listbox are unchanged. The PHP `WorkbenchItem` takes `thumbnail` (a new `WorkbenchThumbnail` data class, default null) and `types/kit.d.ts` is regenerated; the MCP `WorkbenchReadTool` still gives exactly `{ id, label, type, description }`, leaving the thumbnail out. `composer test:workbench-item-parity` covers the new key through the Inertia round trip, and the browser job checks a filmstrip: images inside the options with their alt, nothing focusable in the listbox, Alt+↓ reorder, filter and F6, axe clean with color-contrast, each thumbnail box sized before its image loads, and a live `#navigator-thumbnail` holding a button and a link: inside the box at the image box's size, never focused or tabbed to, the option named by its label only, axe clean, and Alt+↓ working.
- **Checkbox menu items** ([docs/workbench.md › Item menus](docs/workbench.md#item-menus)). An action descriptor with `checked` (true or false) renders in ActionMenuItems, and so in every kit menu built on it including the Workbench row menu, as `role="menuitemcheckbox"` with `aria-checked` and the host's check indicator (shadcn-vue's DropdownMenuCheckboxItem). Choosing it emits the action as today; the host flips `checked`. Without `checked`, or with `null`, the row stays a plain menuitem. The PHP `Action` takes `checked` (nullable bool, default null), and `types/kit.d.ts` is regenerated. A row menu opened from the item focuses its first row, checkbox rows included.
- **Workbench `#navigator-item` slot** ([docs/workbench.md › Custom rows](docs/workbench.md#custom-rows)). The Workbench forwards WorkbenchNavigator's `item` slot as `#navigator-item` (`{ item, selected, index }`, typed as `WorkbenchNavigatorItemSlotProps`) in every layout: columns, the lg drawer layout, phone tabs and the overlay navigator. A host customises row content without replacing the navigator. The kit keeps the `role="option"` row, its keys and the row menus outside the listbox; the slot holds content only. WorkbenchNavigator now declares its `item` slot with `defineSlots`. The browser job checks a row menu with a checked and an unchecked item and a Workbench using `#navigator-item`, with axe clean on both.
- **SegmentedToggle, a neutral view switch** ([docs/segmented-toggle.md](docs/segmented-toggle.md)). `Kit/Form/SegmentedToggle.vue` picks one of a few views ("Slides | Outline", grid or list) with `v-model`, `options` (`{ value, label, icon?, disabled? }`), `label` and `size`. Its selected segment is a bordered `bg-background` surface in a `bg-muted` track, never brand-filled. It's a `role="radiogroup"` of `role="radio"` buttons with one tab stop: the arrows move and select, Home and End jump, and disabled options are skipped. The selected border keeps 3:1 against the track and the segment in light and dark. `tests/js/segmented-toggle.test.mjs` checks the source and the ratios; the browser job drives the keys, compares the selected background with the primary colour and runs axe with colour contrast, light and dark.
- **Workbench navigator item menus** ([docs/workbench.md › Item menus](docs/workbench.md#item-menus)). A navigator item can carry its own kit action descriptors in `actions` (Move up, Move down, Duplicate, Delete, as the host decides per item), and gets a row menu: a button named "Actions for <label>", shown on hover and focus and always on a touch pointer, plus right-click, Shift+F10 or the context-menu key on the item, which open the same menu anchored to the row. A chosen descriptor is emitted as the Workbench's `action` event with the item as its second argument. Escape returns focus to the item, or to the button the menu opened from. The buttons sit in a column beside the listbox, never inside it, since a listbox may own only options. The listbox's arrows, filter and F6 are unchanged, and so is Alt+↑/↓ reordering. An item without actions has no button and keeps the browser's context menu. The browser job (Playwright with axe-core) checks a three-item Workbench: no axe violations, no focusable element inside the listbox, and the Shift+F10, right-click and Escape paths.
- **Server-side item menus: `actions` on the PHP `WorkbenchItem`** ([docs/workbench.md › Item menus](docs/workbench.md#item-menus)). `WorkbenchItem` takes `actions`, a list of the kit's `Action` (default empty, no menu), and a WorkbenchViewModel sends them to the page unchanged; the generated type has `actions: Action[]`. The MCP `WorkbenchReadTool` still gives each item exactly `{ id, label, type, description }`: row-menu actions are UI affordances, and no MCP tool exposes action descriptors. `composer test:workbench-item-parity` pins the PHP keys to the TS `WorkbenchItem`, the generated type, the read tool's keys and the Inertia round trip of Move up, Duplicate and Delete.
- **`#navigator-actions` on the Workbench** ([docs/workbench.md › Navigator actions](docs/workbench.md#navigator-actions)). The app's own controls, such as "+ New slide", render first in the navigator, before its filter and list, at every width (columns, lg, phone tabs and the overlay sheet). So the visual and tab order match without `order-first`. With the slot empty, the navigator renders as before.
- **session-ui route groups and `kit.home_name`.** `kit.routes.session-ui.<group> => false` switches off one group of session-ui's routes, and their names, at a time: `invitations`, `welcome`, `passkey-offer` or `demo-login`. Every group is on by default, and the kit's own redirects and props for a group that is off are guarded. An unknown key or a non-boolean value stops the boot with an error that names the groups. `kit.home_name` (`KIT_HOME_NAME`, default `home`) names the kit's home route, so an app that already owns `home` keeps it; the kit's breadcrumbs follow the new name. Checked by `composer test:route-groups`.

### Fixed

- **`laravel/mcp` 1.0.0 and 1.0.1 broke every route load.** The kit calls `Mcp::oauthRoutes(registration: false)`, whose `registration` parameter arrived in laravel/mcp 1.0.2; on an older install every request failed with "Unknown named parameter $registration". The requirement is now `laravel/mcp: ^1.0.2`, the first release with every laravel/mcp API the kit uses.
- **The Workbench reorder kept a null version token after Inertia v3 returned a string body, so the next write got a 409.** Inertia v3's HTTP client resolves `data` as the raw response text, and `sendOrder` read `response.data.version` from it, so after every reorder the token was lost and the next stale-safe write (another move, an add, a duplicate, a delete) was refused as `stale_write`. Bodies now go through core's new `responseJson`, which returns an object `data` as it is and parses a string as JSON, and throws on an empty or non-JSON body instead of handing back null (`allowEmpty` returns null where a caller expects no body); `errorJson` reads a refused request's body, as null when it isn't JSON, since the status has already decided. The same string-body bug lost the stored layout and version on a 409 from the Workbench layout endpoint (`sendLayout`), and the creation options in the passkey offer (`registerPasskey`); both read through it now. A 2xx reorder answer that isn't JSON is a failed save, so the old order comes back. `tests/js/response-json.test.mjs` covers the helper, `workbench.test.mjs` and `onboarding.test.mjs` string bodies, and a browser check makes two moves and a Duplicate against a stand-in server that refuses a stale or null version.
- **The kit's Inertia props survive `Inertia::flushShared()`.** `kitUi`, `kitToasts`, `shell`, `environment`, `kitPassword` and `passkeyOffer` were shared once at provider boot, so anything that flushed Inertia's shared props afterwards dropped them: pest-plugin-browser flushes before each request, so a host's browser tests rendered blank pages, and an Octane-style reset or a host's own flush would too. Each provider now hands its closures to `KitShares`, which shares them at boot and again at the start of every web request (now first in `web`, see below). They stay lazy closures, one producer each. The host still wins: the kit puts back only the keys Inertia's factory doesn't already hold, and the host's own `HandleInertiaRequests` merges over them, so a key the host shares (in its middleware, or on the factory before the request) is never overwritten. The kit still never flushes. `test:inertia-shares` and `test:request-hooks` (through the real HTTP kernel) flush between requests and check every kit prop, the host's own `shell` and `environment`, and two people in turn.
- **`Kit/Layout/Page.vue` is a valid component again.** A merge in v0.6.10 left `<<<<<<<`, `=======` and `>>>>>>>` lines around the page header, and they shipped in v0.6.10, v0.6.11 and v0.6.12. The header is now the status and actions version (HeaderStatus, `status`, `actions`) with the `font-display` heading face, as both sides intended. A new CI check, `composer test:conflict-markers`, fails on any conflict marker (indented ones included) under `resources/` or `src/`.
- **The kit's request start now runs first in `web`.** `PrepareKitRequest` was appended, so it ran last: a host's own middleware earlier in `web` (a tenant resolver) read memberships before the request memo began, and repeated their queries; after an `Inertia::flushShared()` a host share wrapping a kit prop (`Inertia::getShared('shell')`) captured null, so the page fell back to the guest layout; and a route-model-binding 404 never reached it, so the 404 page had no kit props. session-ui now prepends a new `StartKitRequest` to `web` and to the middleware priority list. It begins the request's memos (the registry's new `startRequestUsing` hooks: the request memo and access's permission, capability and entitlement memos) and puts the kit's props back (`KitShares::restore()`), neither of which needs the session or the signed-in person. The session-dependent hook (the local brand switch) stays late in `PrepareKitRequest`, which also restores once more. The host still wins: restore only fills keys Inertia's factory doesn't hold, and the host's own `HandleInertiaRequests` merges over them. Each memo is scoped to its request, so nothing carries over. `composer test:request-order` (new, in CI) runs a host through the real HTTP kernel and checks that the host's second membership lookup adds no query, that the wrapped shell and a binding 404 after a flush both have the kit's shell, that a host `shell` share still wins, and that a membership removed between two requests isn't answered from the first's memo.
- **Kit form controls put your attributes on the control itself, not a wrapper.** `aria-describedby`, `aria-invalid`, `required`, `aria-label` and `data-*` passed to InputCheckbox landed on its wrapper `<div>`; on Select they went nowhere (Reka's SelectRoot renders no element); FileInput dropped them; RadioCardGroup and InputNumber replaced or ignored your `aria-describedby`; InputRichText put them on its frame; and InputSelect dropped a passed `required`. Each now forwards them to its focusable control (the checkbox button, the select trigger, the file input, the radiogroup, the editable textbox, the combobox input), joins your `aria-describedby` with its own ids, de-duplicated, and sets `aria-required` where a native `required` doesn't apply. `class` and a style's custom properties stay on the wrapper. InputCheckbox, FileInput, RadioCardGroup and InputRichText take `invalid` (`aria-invalid`), and InputCheckbox takes `description`, shown under the label as `<id>-description` and joined to its `aria-describedby`.
- **A toast no longer covers a filling Workbench's actions bar.** The bar is a StickyBar at the viewport's foot by layout, not by scroll, so it never counted as pinned and never registered with useStickyBars: a bottom toast sat on top of its buttons (Save) and took their clicks. `StickyBar` takes `pinned` for a bar the layout holds at the foot, and the Workbench passes it while it fills. `useStickyBars().track()` also re-measures when its `enabled` state changes, not only on resize, so a bar that becomes pinned by scrolling registers at once. FloatingToolbar (and BulkBar on it) already registered while floating.
- **Mail text is escaped exactly once.** `FluentMailMessage` HTML-encoded user text and the markdown render encoded it again, so an apostrophe showed as a literal `&#039;` ("Ada&#039;s talk") in the HTML part, and the text part showed the entities and markdown backslashes (`\*x\*`). `escape()` now only backslash-escapes markdown punctuation and leaves HTML encoding to the render, and each block carries its text as given for the text part. `<script>` and `<b>` still show as inert text in every builder (headline, paragraph, facts, table, panel, callout, note, bullets, quote, section, button labels) in both layouts. **A host that passed `FluentMailMessage::escape()` output to `markdown()`** gets the same HTML; its text part shows that block's backslashes, as before.

### Changed

- **`layout.page` reads hand-rolled pages in apps on the kit shell again.** The `ui.kit-shell` rule is back beside the PageHeader file-name signal: the rule reads an app that adopted the kit shell, the file name a legacy app. Where the rule can't run (no Pest beside standards), plain `standards adoption` reports it as `skipped` and the other signals decide the row; `--ci` and `--compliance` still fail closed. Kit's fixture check now asserts each case's expected skips, and fails on one it doesn't list.
- **PaneTabs' pressed pane is neutral.** The Workbench's phone tabs (`Kit/Layout/PaneTabs.vue`) took the primary button for the pressed pane, so it read as a second primary action. They now take SegmentedToggle's look: a bordered raised segment in a muted track. They stay a single-choice toggle group (`role="group"`, `aria-pressed`).
- **The adoption inventory is calibrated against legacy apps.** A `*Panel`, `*History` or `*Chip` file, a drag-and-drop library on its own, and a `<table>` with no header row no longer count as hand-rolled; cards count only outside public pages. `layout.page` reads hand-rolled from an app's own page header without the kit shell, `shell.workspace` from a starter-kit `AppLayout`, and page actions in an app layout's `#header` slot count. `overlay.modal` replaces `@inertiaui/modal-vue`. Each change has an adoption fixture, and the fixtures run on tey/standards 0.11.47.
- **The adoption inventory no longer reads the app's shadcn primitives or content renderers as hand-rolled.** Every `resources/js/**` file-name signal skips `resources/js/components/ui/**`, the primitives the kit builds on, so `ui/dropdown-menu/*` no longer marks `action.menu` hand-rolled. The `*Card.vue` signal for `layout.blocks` and `has-content-panels` also skips `body/`, `content/`, `render/` and `renderers/` folders, where a card draws content rather than framing a page. New fixtures `cards-content-renderer` and `ui-primitives-only` cover both. A `ui/button/Button.vue` still reads hand-rolled through standards' generic-name scan of `replaces.components`, which has no path filter yet.

### Fixed

- **The adoption schema accepts what tey/standards 0.11.50 accepts.** `resources/adoption/surfaces.schema.json` gains the `class-reference` signal kind (`classes`, optional `paths`, `min` and `scope`), file-name `except` and template-tag `in` (`vue`, `blade` or both; default `vue`), so packages that copy the schema can use them. A new CI check, `composer test:adoption-schema`, compares the schema with the installed standards' signal kinds, fields, required fields, groups and analyses, and fails on any drift. The kit's tey/standards dev dependency is now ^0.11.50.
From teylabs.com's adoption of the Workspace Layout:
- **A host without workspaces gets its navigation.** PageShell sent an empty navigation and account menu on a core and shell host. It now lists the pages registered with `Registry::navigation()` at root-relative URLs, current by the same `active` rules, each shown while the viewer passes its ability as a Laravel Gate ability. An undefined or denied ability hides the link (fail closed). `user-menu` links, such as a Settings item, join the account menu.
- **The Layout no longer crashes on a focus shell, and FocusShell ships.** For a `kind: 'focus'` shell (welcome steps, no workspace yet), the Workspace Layout renders the new FocusShell: the product, an optional "Step n of m", and the account cluster with Switch account and Sign out. It's also exported from `@kit/shell`, and takes `:toaster`.
- **The home crumb is recognised by path.** gretel's breadcrumb URLs are absolute (`https://host/@slug`), so the root crumb never matched and showed as text. It now shows as the house icon.
- **The `extra` slot says where it's rendered.** It's rendered in both the account dropdown and the phone drawer, now with a `place` slot prop (`menu` or `drawer`), so an app can render a DropdownMenuItem in one and a plain link in the other. A new `drawer-extra` slot replaces it in the drawer.
- **The current page stands out in PrimaryNav.** It now gets a tinted pill and a 3px marker beside full-strength text, not only an underline in the brand marker's colour.
- **Destructive menu items and error text meet WCAG AA.** They used `--destructive` as text, 3.76:1 on the white popover in light mode and 4.00:1 on a focused item in dark mode (AA is 4.5:1). The new `--destructive-text` token is destructive text on a surface; `--destructive-foreground` keeps its meaning, text on a destructive background, and solid destructive backgrounds are unchanged. Its defaults are `hsl(0 72% 42%)` light (6.48:1 on background, card and popover, 5.94:1 on accent and muted) and `hsl(0 91% 71%)` dark (7.20:1 on background, card and popover, 5.51:1 on accent, 5.29:1 on muted). `tests/js/destructive-text.test.mjs` computes those ratios from `kit.css` and refuses a raw `text-destructive` in any stub, and the browser job's open Workbench row menu now runs axe's `color-contrast` with the destructive Delete item showing ([browser/README.md](browser/README.md) says why contrast runs use a non-modal surface).
- **`FormStatus` mounted before a visit now shows the message the visit brings back.** It kept a `hidden` flag set by the router's `start` and by a watcher on `form.processing`, and cleared only by `finish`, so a form whose `processing` changed without a router visit left it hidden for good. Visibility is now derived from state: it shows when there is a message and no visit is in flight (the router between `start` and `finish`, or `form.processing`), so after each visit it shows exactly when the new page carries a message. The browser job mounts it before the visit and drives visits through the Inertia stub in v3's order (`start`, the page swap, `flash`, `success`, `finish`).
- **The Workbench's phone navigator is a flex column**, as on wider screens. It was only `min-h-0`, so a host's `order-first` child sat under the actions bar on phones.

## v0.6.12

### Changed

- **The adoption inventory's expected outcomes run in kit CI.** `composer test:adoption-fixtures` runs tey/standards' `standards adoption --json` (now a dev dependency, ^0.11.46) on each fixture app under `tests/fixtures/adoption` with this checkout's `surfaces.json`, and fails when a row or fact differs from `expected.json`.

### Upgrading

- Run `kit:update plan|apply` for `core` (re-pinned `sha256:703d8cdc…a15c` → `sha256:f3932382…7dbe`): `Kit/Workbench/Workbench.vue`, `Kit/Workbench/WorkbenchNavigator.vue`, `Kit/Workbench/useWorkbench.ts` and `Kit/Workbench/workbench.ts` take the empty state below.

### Added

- **A Workbench empty state** ([docs/workbench.md › Empty workspace](docs/workbench.md#empty-workspace)). While a workspace has no items (`useWorkbench(key).isEmpty`), the stage renders the host's new `#empty` slot in place of `#stage`, with `{ actions, act, label }`, so a host can offer "Create draft · Import · + New slide". It's opt-in: without an `#empty` slot the stage renders `#stage` as before and the kit adds no default, so a stage-only Workbench with no items (such as a presenter console) keeps its stage. The navigator shows a plain, focusable "Nothing here yet." message in place of an empty listbox, which fixes axe's `aria-required-children` and `scrollable-region-focusable` with zero items (or a filter that matches nothing); F6 and `focusRegion('navigator')` land on it.

## v0.6.11

### Upgrading

- Run `kit:update plan|apply` for `core` (re-pinned `sha256:debbdb0f…e62d` → `sha256:e95f0424…5afc`): `Kit/Overlay/ModalPanel.vue`, `Kit/Overlay/Dialog.vue`, `Kit/Overlay/Popover.vue`, `Kit/Form/Select.vue`, `Kit/Form/InputSelect.vue`, `Kit/Feedback/Toaster.vue` and the kit's menus (`Kit/Menu/MenuPanel.vue`, `Kit/Action/ActionBar.vue`, `Kit/Action/HeaderActions.vue`, `Kit/Table/RowActions.vue`, `Kit/Table/DataTable.vue`, `Kit/Form/Repeater.vue`, `Kit/Layout/FloatingToolbar.vue`) take the fix below; `Kit/Overlay/layer.ts` and `Kit/Menu/MenuContent.vue` are new.
- Run `kit:update plan|apply` for `shell` (re-pinned `sha256:04c61611…7379` → `sha256:554cfe94…56eb`): `Workspace/Layout.vue` takes the props below. Every default is unchanged.
- Run `kit:update plan|apply` for `core` (re-pinned `sha256:5e32938b…3328` → `sha256:debbdb0f…e62d`): `css/kit.css` defines the stacking scale below.
- Run `kit:update plan|apply` for `shell` (re-pinned `sha256:554cfe94…56eb` → `sha256:56acbf30…3bb0`): `Workspace/Partials/WorkspaceSwitcher.vue` takes the change below.
- Run `kit:update plan|apply` for `core` (re-pinned `sha256:e95f0424…5afc` → `sha256:703d8cdc…a15c`) and `session-ui` (`sha256:02200ec2…49b4` → `sha256:be81f458…6f4f`): `Kit/Form/FormStatus.vue` is new, and the ForgotPassword, VerifyEmail and Login pages use it. Hosts with their own `@kit/ui` module must export `FormStatus`.

### Added

- **The Workspace Layout can be used whole by a host with its own root shell** ([README › The shell](README.md#the-shell)). Three new props, each defaulting to today's behaviour:
  - **`:toaster="false"`** leaves the toasts to the host's single Toaster, as `GuestShell` and `PublicShell` allow, so toasts don't double and sticky ones survive a layout swap.
  - **`:document-title="false"`** leaves the `<title>` to the pages' own `<Head>`.
  - **`fill`** is for editor pages such as a Workbench. The shell takes the viewport's height with no page scroll, and the content area fills what the header leaves: unpadded, `min-h-0` and overflow hidden, and still capped by `widthClass` (the host's measure). The page scrolls its own panes.
- **Adoption inventory.** `resources/adoption/surfaces.json` lists what the kit offers an app (UI and backend surfaces, with the app facts that decide when each applies, the evidence of adoption, the signals of a hand-rolled equivalent and the libraries it replaces), in the format `resources/adoption/surfaces.schema.json` defines, for `standards:adoption`. Each fact says how standards computes it (one of its route and model analyses, or signals in app code), and a surface such as Dialog or Avatar applies only to an app that shows one. A test fails when a barrel export or feature has no entry.
- **`<FormStatus>`, a form's persistent confirmation** ([docs/form-status.md](docs/form-status.md)). It composes `Alert` with `live="status"` (polite) for a status that must stay visible after a submit, such as a reset link sent or a waitlist sign-up; it isn't a toast and never times out. It shows the flashed `status` page prop unless `message` is given, maps `tone` (`success` by default, `info`, `warning`) to Alert's variants, and hides on the next Inertia visit's start or while `form.processing`, showing again only if the next response still carries a status. session-ui's ForgotPassword, VerifyEmail and Login pages use it in place of their own markup.

### Changed

- **Passkeys are optional per app in the adoption inventory.** `auth.passkeys` applies only when the app opts in (the new `uses-passkeys` fact: its user model implements Fortify's `PasskeyUser`, or a page uses `PasskeyOffer`), so an app without passkeys reads n/a and never fails the zero-exemption gate for them.

### Fixed

- **Overlays stack above a host's sticky bars.** `Dialog` uses `z-(--z-dialog)` and the workspace header `z-(--z-header)`, but neither variable was defined, so their z-index was `auto` and a dialog could sit under a host's sticky bar. `kit.css` now defines the scale on `:where(:root)`, lowest first: `--z-sticky` 20, `--z-header` 30, `--z-dropdown` 40, `--z-dialog` 50, `--z-toast` 60. A host `:root` overrides any of them. `tests/js/z-scale.test.mjs` fails on any `--z-*` a stub uses that `kit.css` doesn't define.
- **Overlays inside a Modal open over it and take clicks.** The package opens a Modal as a native `<dialog>` in the browser's top layer, and the kit teleported the unsaved-edits confirmation, selects, popovers and menus to `<body>`, under it: "Discard your changes?" painted behind the Modal and could not be clicked. Inside a Modal they now render into its `<dialog>`; outside one, into `<body>` as before. Escape in one of them closes only that overlay, and the Modal stays open (the browser's own close of the `<dialog>` is held back). A toast raised while a Modal is open shows over it. A real-browser check (Playwright, `browser/`) covers the confirmation, a select and a menu inside a native `<dialog>`, including the Escape order.
- **The workspace switcher no longer repeats "Workspaces".** With no current workspace (the chooser, for someone with two or more), its label was "Workspaces", the same as the nav link beside it. It's now "Choose a workspace", and a host can word it with the switcher's new optional `placeholder` prop (through the Layout's `workspace-switcher` slot).

## v0.6.10

### Upgrading

- Hosts that own `config/multitenancy.php` must list `ConciergeContextTask` and `FlushFeatureCacheTask` in `switch_tenant_tasks`; `kit:status` now fails without them.
- `kit:status` now exits 1 when a host requirement fails; CI scripts that run it will fail on a misconfigured host.
- Run `kit:update plan|apply` for `core` (`sha256:35010308…2c02` → `sha256:5e32938b…3328`), `shell` (`sha256:93849b84…4a0d` → `sha256:04c61611…7379`): kit.css, the Page heading, GuestShell and the public Markdown page take `font-display`.

### Added

- **The theming policy, documented and advised** ([README › Theming](README.md#theming)).
  - **Surfaces.** An app may remap the surface tokens (`background`, `card`, `popover`, `muted`, `sidebar`, and `--shell-ground`) in `:root` and `.dark`, each with its foreground.
  - **Kit tokens.** The kit owns its `--kit-*` tokens, which an app sets only on the named shell surfaces.
  - **Advisory.** `kit:status` and every plan add "Theming (advisory)" lines for a surface without its foreground, a pair below 4.5:1 (hex, `rgb()` or `oklch()`), or a `--kit-*` override elsewhere. They are attention only and never block or fail.
- **`--font-display`, the kit's heading face.** The Page heading and the GuestShell and public Markdown page titles were hard-coded to `font-serif`; they now use `font-display`. Through `@theme default` in kit.css, it's the serif stack unless the host sets `--font-display` (a sans app: `--font-display: var(--font-sans)`), so nothing changes by default. It's listed in the README's Theming section.

### Fixed

- **A host-owned `config/multitenancy.php` without the workspaces switch tasks is caught.** The kit's `switch_tenant_tasks` default applies only when the app has no `config/multitenancy.php` of its own, and without `ConciergeContextTask` a tenant switch never enters the Concierge context. Every workspaces plan (`kit:add`, `kit:adopt`, `kit:update plan`) now carries a blocking `multitenancy.switch_tenant_tasks` host step naming each missing task and the exact `\Tey\Kit\Features\Workspaces\Tasks\…::class,` lines to add, and their applies refuse until both are listed, in any order beside the app's own tasks. `kit:status` fails too (exit 1, `FAILED:` and `requirements.failures` in JSON). A value that is unset, unreadable or not an array counts as missing. Apps that keep the kit's multitenancy defaults are unaffected.
- `bin/catalog-history.php` no longer records a newer line's releases on a maintenance branch, even when their tags are fetched: it lists the tags that are ancestors of `HEAD` and any older than the newest of them. Main still lists a maintenance line's patches, such as v0.5.56, so `kit:adopt` identifies an app installed from one. `composer test:catalog-history` checks both on a throwaway repository.

## v0.6.9

### Upgrading

- Run `kit:update plan|apply` for `core` (re-pinned `sha256:c2c5d46e…325f` → `sha256:35010308…2c02`): `Kit/Layout/Page.vue`, `Kit/Layout/FloatingToolbar.vue`, `Kit/Workbench/WorkbenchActions.vue`, `Kit/Action/actionPlacement.ts` and `Kit/Action/ActionBar.vue` take the page header actions, and `Kit/Action/headerSplit.ts`, `Kit/Action/actionRunner.ts`, `Kit/Action/HeaderActions.vue` and `Kit/Action/HeaderStatus.vue` are new. Copy `types/kit.d.ts` again if you keep a copy (`Action` gains `priority`).
- Pages with more than 3 header actions passed through `actions` now fold the extra ones into More; set `priority` to keep one visible. The same goes for a Workbench with more than 3 `actions`. Three or fewer with no `priority` render as before.

### Added

- **Page header actions.** `<Page :actions>` splits server action descriptors into one filled primary, up to two outline secondaries and a "More" menu, with one rule (`headerSplit`) shared by the FloatingToolbar's new `actions` prop and the Workbench's actions row. `Action` gains a trailing `priority` argument (`primary`, `secondary`, `overflow` or null): a declared priority wins; otherwise, past three actions, the first non-destructive one is primary and the next two are secondaries, and a destructive one is never promoted. Below `sm` only the primary stays and the rest move into More. The `#actions` slot stays as an escape hatch with no rule applied. See the README's "Page header actions".
- **Page header status.** A `#status` slot and a `status` prop (`{ state, label }`) on `<Page>` and FloatingToolbar, before the actions, in a muted polite live region (`role="status"`).

## v0.6.8

### Upgrading

- session-ui no longer needs an Inertia middleware of its own. A host that shared `kitPassword`, `passkeyOffer` or `environment` from its own `HandleInertiaRequests` to work around the fix below can drop them. A host that listed `Tey\Kit\Features\SessionUi\Http\Middleware\HandleInertiaRequests` in `web` can keep it (it's now a plain Inertia middleware) or remove it when it has its own. Gretel's `breadcrumbs` prop is no longer cleared, so it now reaches pages, which don't read it.

### Fixed

- **session-ui's Inertia props reach the page, and the host's own shares survive them.** session-ui pushed its `HandleInertiaRequests` onto the router's `web` group, and the next `appendMiddlewareToGroup` rebuilt the router's groups from the kernel's and dropped it, so a host never got `kitPassword`, `passkeyOffer` or `environment`, nor the registry's request hooks (the local `?brand=` switch, and forgetting the last request's memo). Had it run after the host's own middleware, its `flushShared()` would have dropped the host's shares. session-ui now shares those props from its provider as closures, evaluated when a page renders, so they sit beside the host's `HandleInertiaRequests` in any order and nothing outlives its request under Octane. Nothing in the kit flushes shared props, and `shell` keeps its one producer. The request hooks run in a new `PrepareKitRequest`, added to `web` through the HTTP kernel so a re-sync can't drop it. The kit's `HandleInertiaRequests` is now a plain Inertia middleware, added only when the host's `web` group has no Inertia middleware. `composer test:inertia-shares` covers the props, a host share, order, the re-sync, a host with no Inertia middleware, no `flushShared` in src, and sequential requests as two people. `composer test:request-hooks` sends two requests through the real HTTP kernel after a host's late `appendMiddlewareToGroup` and checks the hooks ran on each and the request, permission, capability and entitlement memos started afresh. Both run in CI.

## v0.6.7

### Upgrading

- A host that relied on session-ui branding mail with placeholders still unresolved: fill in `kit.brand.*`, or set `kit.brand_mail` to `true` to brand regardless (and keep the `/up` placeholder check).

### Fixed

- **`kit.brand_mail` no longer turns on silently with session-ui, and a default never takes `/up` red.** Unset (`null`), session-ui now brands mail only once the brand is filled in (no `brand.*` placeholders left), and `/up` fails on unresolved placeholders only when the host set `brand_mail` to `true`. Before, adopting session-ui turned branded mail and the production placeholder health check on by default, so a host with its own branding got a red `/up`.

## v0.6.6

### Upgrading

- Run `kit:update plan|apply` for `core` (re-pinned `sha256:b1715a1c…7496` → `sha256:c2c5d46e…325f`): `css/kit.css`, `Kit/Overlay/Dialog.vue`, the `Kit/Menu` dropdowns and `Kit/Action/ButtonDropdown.vue` take the theming below. In light mode, the Modal and drawer backdrop goes from 75% to 50% black.

### Fixed

- **Overlays take the host's theme and dark mode.** Every scrim is now one kit token, `--kit-scrim` (50% black, 70% in dark mode, mapped to `bg-scrim`). That covers the kit's Dialog, the modal package's backdrop behind Modal sheets and drawers (the package hard-codes black, so kit.css restyles it; a stacked modal's transparent backdrop is kept), and the host's shadcn Sheet overlay (`[data-slot='sheet-overlay']`). The panels, headers and footers were already on the semantic tokens (`bg-background`, `text-foreground`, `border-border`), and a test now keeps them there.
- **Menus follow the theme too, so a dropdown opened inside a themed or dark sheet matches it.** The Dropdown family (`Dropdown`, `DropdownMenu`, `DropdownItem`, `DropdownLink`, `DropdownModalLink`, `MenuPanel`) and `ButtonDropdown` hard-coded white and grey in light mode, with `dark:` patches. They're now on `bg-popover`, `text-popover-foreground`, `text-muted-foreground`, `divide-border` and `ring-border`, with `bg-accent` for the highlighted item.

## v0.6.5

### Upgrading

- Run `kit:update plan|apply` for `core` (re-pinned `sha256:e45e114a…6eba` → `sha256:b1715a1c…7496`): `Kit/Form/Button.vue` takes the fix below.

### Fixed

- **The destructive Button's hover now passes WCAG AA.** The host button's `hover:bg-destructive/90` is translucent, so on a light page white text fell to about 4.3:1. Kit's Button now sets a solid hover, `--color-destructive-hover` or red-700 (6.5:1), in light and dark, as the `success` variant does.

## v0.6.4

### Upgrading

- Run `kit:update plan|apply` for `core` (re-pinned `sha256:e7f64947…bac5` → `sha256:e45e114a…6eba`): `Kit/Overlay/Dialog.vue`, `Kit/Feedback/Alert.vue` and `Kit/contract.ts` take the changes below. An app that styled the alert's corner dismiss button with its own classes should check it.

### Added

- **Dialog `icon` prop** (boolean, default `true`). `:icon="false"` hides the icon circle on any variant, and the title, description, typed confirmation, `body` fields and buttons sit flush, with no gutter. `variant="danger"` keeps its destructive action. By default the Dialog renders as before. `DialogProps` in `contract.ts` declares it.

### Fixed

- **An Alert's icon and dismiss × line up with its first line of text.** Each sits in a box one line tall, centred in it, on an `items-start` row, so both stay level with the first line in every variant and tier, for one line or many, with a title, with actions, and in a slim banner with its own padding. They were 2px (icon) and 4px (×) off. The × is in the row now, not pinned to the corner, and keeps its 44px target. The title, body and actions share the text column.
- **An Alert holds its own height in a stretching row.** The root is `self-start`, so an alert in a host's grid or flex row beside a taller one no longer grows and leaves empty space below its text.

## v0.6.3

### Upgrading

- Run `kit:update plan|apply` for `shell` (re-pinned `sha256:a6a3ea4f…9739` → `sha256:93849b84…4a0d`): `GuestShell.vue` takes the change below.
- Run `kit:update plan|apply` for `core` (re-pinned `sha256:e18eab84…3f90` → `sha256:e7f64947…bac5`): `Kit/Form/Button.vue` takes the `success` variant below.

### Added

- **Button `variant="success"`**, a positive or go action (Start, Publish): filled green on the host's default button. A host themes it with `--color-success`, `--color-success-foreground` and `--color-success-hover`; the fallbacks are green-700 on white (5.0:1, AA) and green-800 on hover (7.1:1), in light and dark.
- **`GuestShell` takes `:toaster="false"`**, as `PublicShell` does. A host whose own app shell already mounts the persistent Toaster keeps one, so toasts aren't shown twice. Defaults to `true`, so nothing changes without it.

## v0.6.2

### Upgrading

- Run `kit:update plan|apply` for `shell` (re-pinned `sha256:5caaf5d8…ca94` → `sha256:a6a3ea4f…9739`).

### Added

- **Shell Layout opt-ins** ([README](README.md#the-shell)). Every default is unchanged.
  - `wordmarkLabel` names the wordmark link in place of the product's name.
  - `guestHeader` draws the header for a guest, with no user menu.
  - The page ground is the `--shell-ground` token, which falls back to the theme's background.

### Fixed

- **No empty drawer.** For a signed-in user with no pages to list (no `nav` or `drawer-nav` slot and no navigation), the Layout draws no drawer or Menu button. The account menu stays in the bar at every width, so Sign out is still reachable on a phone.
- **No false @inertiajs/core warning when core is pinned to exactly vue3's version.** Before, a checkout without `node_modules` (a production `kit:status`) warned if `@inertiajs/vue3` was declared as a range. Now the check reads vue3's pin from `package-lock.json`, or from the base of vue3's declared range. It warns only when core is a range or a different version.

## v0.6.1

### Upgrading

- Run `kit:update plan|apply` for `core` (re-pinned `sha256:d9875358…0a11` → `sha256:e18eab84…3f90`): `Kit/Form/richText.ts` takes the fix below.

### Fixed

- **InputRichText no longer locks a document with a unitless font size like 2.03.** `isSafeFontSize` checked three decimals with `Math.round(value * 1000) === value * 1000`, which floating point breaks (2.03 × 1000 is 2029.9999999999998), so a valid mirrored-deck size refused the whole field as an unsafe text style. It now checks `Number(value.toFixed(3)) === value`. A test sweeps 28 real deck sizes.

## v0.6.0

### Upgrading

- **0.6.0: session-ui needs only core and shell.** It keeps the sign-in: `Auth/Login`, `Auth/ForgotPassword`, `Auth/ResetPassword`, `Auth/TwoFactor`, `Auth/VerifyEmail` and `Auth/ConfirmPassword`, the `Welcome/Timezone` and `Welcome/Photo` steps, and its security-events and user-state migrations. It no longer requires workspaces or access, and loads no workspace, access or Concierge class. Re-pinned: `session-ui` `sha256:bfeb3751…b94c` → `sha256:02200ec2…49b4`, `workspace-ui` `sha256:ff1f114d…1c06` → `sha256:93e9b61a…5bed`.
- **Moved to workspace-ui:** the invitation page `Auth/Invitation/Show` (with its routes `invitations.show` and the acceptance and account posts, the branded invitation email and Concierge's invitation URL), the owner's `Welcome/WorkspaceTimezone` step, and the first-run demo's sign-in route `demo.login`. Each file moves byte for byte. Route names and `kit.routes.session-ui` options stay as they were.
- **An app with session-ui and workspace-ui both installed re-pins once, and nothing is deleted.** The two files change owner, not disk:
  1. `php artisan kit:update plan --lineage=session-ui`, then its `apply`. The plan shows the move: both files are `release`, and none is written or deleted.
  2. `php artisan kit:update plan --lineage=workspace-ui`, then its `apply`. workspace-ui claims both files, without a write, when they are exactly the bytes session-ui released. A file you have edited, even by one byte, is not claimed: the plan shows it as a conflict and isn't executable until you review it.
- **An app with session-ui alone (no workspace-ui) updates in one run, and nothing is deleted or rewritten.** `php artisan kit:update plan --lineage=session-ui` reports each moved file as "no longer owned by session-ui; kept as the host's" (state `release`, listed under `kept`), then its `apply`. Afterwards both files are byte-identical to before and session-ui's installed record no longer lists them: they're yours to keep or remove. No `--lineage=workspace-ui` step follows. workspace-ui is needed only if the app uses invitations: then add it with `kit:add workspace-ui`. Only the 0.5 split's workspace pages carry workspace-ui on for an older install; these two don't.
- **Workspace and account deletion come with workspace-ui.** Their routes (and `kit.lifecycle.workspace_delete` / `kit.lifecycle.account_delete`, off by default, with their purge handlers) are workspace-ui's; account deletion needs Concierge to refuse while you own a workspace. An app with session-ui alone has no deletion route.
- **The shell feature shares the `shell` Inertia prop itself.** A core and shell host gets it without session-ui, so the PublicShell's footer and CTA have their data. It's built by the bound `Tey\Kit\Features\Shell\ShellSource`: `PlainShell` by default, session-ui's `PageShell` when that is adopted. session-ui's middleware keeps the shell's share across its flush, so the prop has one producer and is never shared twice. A host that shared its own `shell` prop for a core and shell site can drop it, or bind its own `ShellSource`.

### Added

- `composer test:session-ui-core`: a core and shell host with no workspaces, access, Concierge, Pennant or multitenancy runs `kit:add session-ui`, boots from its lineages, renders `Auth/Login`, signs a user in with an authenticated session, and loads no workspace, access or Concierge class.
- `Tey\Kit\Features\Shell\ShellSource` and `PlainShell`, and `Tey\Kit\Features\Core\PersonalPages` (a personal page's breadcrumb, which `WorkspaceRoutes::personalPage()` now calls).

### Changed

- `docs/public-site.md` adopts core, shell and session-ui only: no workspaces or access.
- `kit:update --lineage=<receiver>` claims, with no write, a file another installed feature's `moved` entry released to it while both were installed, only when the bytes on disk are exactly the target's. Before, the receiver's plan listed such a file as `claimable` and stopped.
- A `moved` file whose receiver the app neither has nor carries is released and kept as the host's (never deleted), and the update waits on no receiver. `kit:update plan --lineage=<id>` lists such files under `kept`, with `kept_note`.
- Without workspaces, `PageShell` builds the app shell with no workspace, switcher or navigation, and `PageTitle` adds no workspace name.

## v0.5.52

### Upgrading

- **Workspace and account deletion are now off by default.** If your app has relied on either since 0.5.40, it must now do two things: set `kit.lifecycle.workspace_delete` / `kit.lifecycle.account_delete` (`KIT_WORKSPACE_DELETE=true` / `KIT_ACCOUNT_DELETE=true`), AND bind its purge handler, `Tey\Kit\Features\Workspaces\Contracts\PurgesWorkspaceData` / `Tey\Kit\Features\SessionUi\Contracts\PurgesAccountData`. A handler that does nothing must be bound explicitly. Without the flag, the pages are 404 and hidden. With the flag but no handler, the deletion refuses and deletes nothing ([docs/lifecycle-events.md](docs/lifecycle-events.md)).

### Fixed

- **Deletion no longer runs without the app's own data purged first.** The bound purge handler runs inside the deletion's transaction, before the kit's own rows go. If it throws, everything rolls back. While deletion is off, its routes return 404 and the settings pages hide it. On without a handler, it refuses with a configuration error. `kit:status` and the workspace-ui / session-ui plans report both flags and their contracts: off, on, or on without a handler. Tested with foreign keys enforced, on SQLite and PostgreSQL.

## v0.5.51

### Upgrading

- Run `kit:update plan|apply` for `shell` (re-pinned `sha256:265de09b…fa4b` → `sha256:5caaf5d8…ca94`): the kit-types host step is also met by `vendor/tey/kit/types/kit.d.ts` in plugin-vue's `script.globalTypeFiles` (your Vite config), not only a `tsconfig.json` include.

### Fixed

- **Plans recommend `kit.mcp.consent=host` for more hosts that run their own consent.** The check now also reads the app's Composer PSR-4 roots (`src/`, say) beside `app/`, `bootstrap/`, `routes/` and `config/`. It recognises `Passport::authorizationView(…)` and a bind or subclass of Passport's `AuthorizationController` or `ApproveAuthorizationController`, as well as `AuthorizationViewResponse` and approve middleware. `kit:update plan --lineage=mcp` carries the same non-blocking step as `kit:add` and `kit:adopt` (tested).
- **`kit:permissions:sync` says when the app has no role a default names.** It printed "Default role not configured, skipped: admin", which read like a misconfiguration. It now says "No 'admin' role in this app (concierge.roles does not name it), so nothing to grant it: …" and lists the grants that role would have had. Owners still get theirs. The report gains `skipped_grants` (role → permissions).
- **A `mention` host step may name an `or_file`**, a second place the same text may be. The shell's kit-types step uses it to accept the Vite config.
- **Documented: in `consent=host` mode, the mcp lineage's `Mcp/Authorize/Page.vue` stays generated and inert** ([docs/mcp-consent.md](docs/mcp-consent.md)). The kit sets no authorization view, so nothing renders it. It isn't conditional on config, because that would change the plan's identity with the config value.

## v0.5.50

### Added

- **`MoveToWorkspace` honours a model's own, row-aware move ability** ([docs/models.md](docs/models.md)). A model may define `workspaceMoveAbility(): string`, a Gate ability or policy method checked in each workspace with the row, `Gate::allows($ability, [$row, $workspace])`. That lets an app's policy allow an owner to self-move their own row without `members.manage`. The actor must still be an active member of both workspaces, and an ability nobody defines is refused (`ability_unknown`). Models without the method keep `kit.workspaces.move_ability`.

## v0.5.49

### Added

- **`MoveToWorkspace`** (`Tey\Kit\Features\Access\Operations`, [docs/models.md](docs/models.md)) moves one `BelongsToWorkspace` row from the current workspace to another and keeps its id, so rows that reference it stay attached. Use it, for example, to re-bind an app to a new workspace instead of deleting and re-creating it. It's refused for:
  - another workspace's row, or a row changed concurrently (`workspace_mismatch`);
  - the same or a missing target (`workspace_same`, `workspace_not_found`);
  - an actor without the move ability in both workspaces (a 403). The ability is `kit.workspaces.move_ability`, by default `members.manage`.

  It rewrites the column through one guarded query (`where` the source, so a concurrent move changes nothing), with no bypass of the updating guard, and audits `workspace.row.moved`, in one transaction. CI runs this check on PostgreSQL too.

## v0.5.48

### Upgrading

- Run `kit:update plan|apply` for `core` (re-pinned `sha256:3286f349…6f3e` → `sha256:d9875358…0a11`): `kit.css` gains `.kit-theme-light` (below).
- Run `kit:update plan|apply` for `shell` (re-pinned `sha256:cb8d242c…3409` → `sha256:265de09b…fa4b`): `Partials/PublicShell.vue` takes the opt-in branded-site props below. Its defaults are unchanged.

### Added

- **PublicShell can host a branded site** ([docs/public-shell.md](docs/public-shell.md#a-branded-site)). Every option is opt-in:
  - `width="site"` (`max-w-6xl`), with `align-bars` putting the header and footer rows on the same measure;
  - `tone="bar"`, a header in the shell's `--shell-bar` tokens rather than `--primary`;
  - `:pin-footer="false"` for a footer that flows after the content, and `:padded="false"` for an unpadded main;
  - `footer-links` and `footer-note`, with a `footer-mark` slot, for a footer without session-ui's shared shell;
  - a `mark` slot that links to `home-url` (named by `home-label`) when there's no product;
  - `theme="light"`, which keeps a page with no dark styling light under `.dark` by restating the neutral surface tokens, not the brand's primary (kit.css's `.kit-theme-light`).

## v0.5.47

### Upgrading

- Run `kit:update plan|apply` for `core` (re-pinned `sha256:b45f675f…5b7b` → `sha256:3286f349…6f3e`): `Kit/Form/InputRichText.vue` and `Kit/Form/richText.ts` take `families` (below).

### Added

- **InputRichText `families`** ([docs/input-rich-text.md](docs/input-rich-text.md)): with `allow` naming `textStyle`, `:families="['sans', 'display']"` limits a style's font family to the app's own names. Every name must be in the list, or the document gives `content-error`. Without it, the character-class rule stands, unchanged. `isSafeFontFamily(value, allowed?)` takes the same list.

## v0.5.46

### Added

- **`BelongsToWorkspace::SCOPE`** (`'workspace'`), the global scope's name, pinned by a test: `withoutGlobalScope(BelongsToWorkspace::SCOPE)` is the stable opt-out for code that must cross workspaces.

### Fixed

- **A route that binds a workspace model outside any workspace is a 404, not a 500.** `BelongsToWorkspace` now answers `resolveRouteBinding` and `resolveChildRouteBinding` with nothing when there's no current workspace, instead of throwing `workspace_required`. Inside a workspace, another workspace's row is still a 404 through the scope, and every other query outside a workspace still throws, so it stays fail-closed.

## v0.5.45

### Upgrading

- Run `kit:update plan|apply` for `core` (re-pinned `sha256:371e614a…b004` → `sha256:b45f675f…5b7b`): `Kit/Form/InputRichText.vue` and `Kit/Form/richText.ts` take `allow` (below). Core now also lists `@tiptap/extension-text-align` and `@tiptap/extension-text-style` (`^3.32.0`) under `requires.npm`, so add them to `package.json`.

### Added

- **InputRichText `allow`, for mirrored content** ([docs/input-rich-text.md](docs/input-rich-text.md)): `:allow="['textAlign', 'textStyle']"` preserves and round-trips a paragraph's or heading's alignment (`left`, `center`, `right`, `justify`) and the `textStyle` mark (`color`, `fontFamily`, `fontSize`). Each value is checked strictly (`isSafeColor`, `isSafeFontSize`, `isSafeFontFamily`) and never passed through as CSS. A font size may also be a bare number, a scale the app resolves (kept a number), and a family name may be quoted. Anything else is still refused with `content-error`. The default is none, so the strict subset is unchanged, and there are no new toolbar controls.

## v0.5.44

### Upgrading

- Run `kit:update plan|apply` for `shell` (re-pinned `sha256:0e3e40c2…b16c` → `sha256:cb8d242c…3409`): new host steps for the `@kit/ui` alias (`vite.config.ts`, `tsconfig.json`) and for the kit's types. The types step asks for `"vendor/tey/kit/types/kit.d.ts"` in `tsconfig.json`'s `include` and replaces the step that asked your transformer to read `vendor/tey/kit/src`. If your transformer already writes the `Tey.Kit` namespaces, leave the include out: both would declare each type twice.
- Run `kit:update plan|apply` for `workspace-ui` (re-pinned `sha256:715b4511…8b49` → `sha256:ff1f114d…1c06`): the dashboard page is typed `Tey.Kit.Features.SessionUi.ViewModels.WorkspaceDashboardViewModel`. **A page of your own typed with the kit's `DashboardViewModel` TypeScript name moves to `WorkspaceDashboardViewModel`.** The PHP class is unchanged.
- **Defining kit page props from the shipped types (`defineProps<Tey.Kit.…>()`):** list `vendor/tey/kit/types/kit.d.ts` in `@vitejs/plugin-vue`'s `script.globalTypeFiles` as well as in `tsconfig.json`, so Vue's compiler resolves the props.
- **A host that points `@kit/ui` at its own module** must export every name the kit's pages import from it. The README now lists them all, including `InputSelect`, which mcp's Authorize page uses.

### Fixed

- **The kit's `Tey.Kit.*` types have one supported source: `vendor/tey/kit/types/kit.d.ts`** ([README](README.md)). A host whose transformer writes one flat module couldn't produce the global namespaces the kit's pages use. Transforming all of the kit's `src` also collided on `DashboardViewModel`. Including the shipped file in `tsconfig.json` covers every kit page, and stays in step with the installed kit.
- **The shell's host steps include the `@kit/ui` alias** (in `vite.config.ts` and `tsconfig.json`), which its pages import through.
- **The dashboard view model's TypeScript name is `WorkspaceDashboardViewModel`**, so it no longer collides with an app's own `DashboardViewModel` in one generated module.
- **`types/kit.d.ts` resolves in Vue's SFC compiler.** Its nested namespaces had no `export`. TypeScript accepts that in an ambient declaration, but `defineProps<Tey.Kit.Features…>()` failed to compile ("Unresolvable type reference"). Every nested level is now `export namespace`. `bin/typecheck-components.sh` compiles two pages' `defineProps` against it (`typecheck/sfc-kit-types.mjs`), and a vue-tsc fixture types a page with it.
- **`types/kit.d.ts` includes the kit's enums.** `ShellKind` was missing, so `FocusShellData.kind`, `GuestShellData.kind` and `ShellData.kind` were typed `undefined`. They're now `'app' | 'guest' | 'focus'`.

## v0.5.43

### Upgrading

- **A host with its own OAuth consent sets `kit.mcp.consent` to `host`** (`KIT_MCP_CONSENT=host`). Since v0.5.40 the kit has run Passport's consent itself, so an app whose consent page posts another field (`workspace_id`, say) and keeps its own grants got 403 on every approve. Nothing changes for a host on the default, `kit`. Any value other than `kit` or `host` is refused when the mcp feature boots. See [docs/mcp-consent.md](docs/mcp-consent.md#a-host-with-its-own-consent).

### Fixed

- **A host with its own consent can set kit.mcp.consent=host.** The kit then attaches no `BindConsentWorkspace` to `passport.authorizations.approve`, doesn't bind `KitAuthorizationController` over Passport's `AuthorizationController` or set its Authorize page as the authorization view, and a code exchange binds no kit connection, so Passport's approve behaves as it did before v0.5.40 and no second connection row is written. `kit:adopt mcp plan` and `kit:add` show a `kit.mcp.consent` step (attention, not blocking) for a host that binds `AuthorizationViewResponse` or adds its own approve middleware. `composer test:mcp-host-consent` covers it.

## v0.5.42

### Upgrading

- **Transfer ownership asks for the workspace's name.** `PUT /@{workspace}/settings/ownership` now requires `confirmation` (the workspace's name, typed) alongside `password`, and only the owner gets past it: an admin gets 403 and a non-member 404 before anything else is checked. Settings › People's Make owner now opens the new Transfer ownership modal instead of a password dialog, so `Workspace/Settings/People/Page.vue` changed. A client that sends the transfer itself must add `confirmation`. `ManagePeople::transferOwnership()` takes it as a fourth argument. Re-pin: workspace-ui `sha256:28486124a95a6a6ea04e5b20229460de4a98a268d36786514e56447c9af88da0` to `sha256:715b451103ce91ee3a3bd4e34b98e4f27f00e8e5188ca42c0a8896546bd48b49`. `kit:update --lineage=workspace-ui` brings the changed People page and the three new pages.
- **Settings has a Danger zone group.** Delete workspace (listed to whoever manages members, opened only by the owner) and Delete account (under Account) are registered settings sections. A host that asserts its exact section list sees two more entries.
- **Purge in a plain queued listener.** `WorkspaceDeleted` and `AccountDeleted` are dispatched after the commit, once the workspace or user is gone, so a `TenantAware` listener can't make the workspace current. See [docs/lifecycle-events.md](docs/lifecycle-events.md#a-queued-purge-listener).

### Added

- **Transfer ownership modal** ([docs/lifecycle-events.md](docs/lifecycle-events.md#transfer-ownership)): `Workspace/Settings/People/Transfer/Page`, at `GET /@{workspace}/settings/people/members/{membership}/transfer`, is for the owner only. The workspace's name is typed to confirm and the password asked for again, and both are checked on the server. A scoped guest is never offered and is refused on the server, whenever Concierge has `isScopedGuest()` (0.9). The kit still requires `tey/concierge` ^0.8.4.
- **Delete workspace** ([docs/lifecycle-events.md](docs/lifecycle-events.md#delete-a-workspace)): Settings › Delete workspace (`Workspace/Settings/Delete/Page`, `DELETE /@{workspace}/settings/delete`) is for the owner only, with the workspace's name typed. `DeleteWorkspace` deletes the workspace in one transaction, with its Concierge, spatie, settings, access, MCP and notes rows. `audit_events` rows are never deleted.
- **Delete account** ([docs/lifecycle-events.md](docs/lifecycle-events.md#delete-your-account)): `/me/delete` (`Workspace/Account/Delete/Page`) takes your current password. It's refused while you own any workspace, and the refusal names them. Otherwise you leave every workspace through Concierge's `LeaveWorkspace`, your account and its rows are deleted, and the session is signed out and invalidated.
- **Lifecycle events** ([docs/lifecycle-events.md](docs/lifecycle-events.md#lifecycle-events)): `WorkspaceDeleting` and `AccountDeleting` are dispatched inside the transaction and are informational, with no veto. `WorkspaceDeleted` (`workspaceId`, `slug`, `memberUserIds`, `actorId`) and `AccountDeleted` (`userId`, `workspaceIds`) implement `ShouldDispatchAfterCommit`: they're dispatched only after the commit and never on a rollback. `composer test:lifecycle-pages` covers it.

## v0.5.41

### Upgrading

- Run `kit:update plan|apply` for `shell` (re-pinned `sha256:58df39ce…6562` → `sha256:0e3e40c2…b16c`): its PublicShell host step now looks for the kit's import path. A layout callback that imports `@/pages/Workspace/Partials/PublicShell.vue` still meets it. One that uses a PublicShell of your own no longer does, and is pointed out as attention.
- **Adopting hosts, before a full rollback:** in your `create_workspaces` migration's `down()`, drop any `audit_events` foreign key on `workspace_id` before dropping the table (the snippet is in the README, under Rolling back). The kit's audit key points at your table, and `migrate:reset` runs your `down()` before the kit's.

### Fixed

- **The shell's PublicShell host step no longer reports "met" for a PublicShell of the host's own.** It matched the bare word, so `import PublicShell from '@/layouts/PublicShell.vue'` met it. It now matches the kit's import path, `pages/Workspace/Partials/PublicShell`, in the `@/` or relative form, with or without `.vue`.
- **`kit:adopt` with no arguments lists what can be adopted** instead of failing on a missing feature and action. It names the features already adopted and, for each other feature, how many of its files are on disk and the plan command to run. `--json` gives `{status: "list", adopted, adoptable}`. A feature without an action asks for one.
- **Rolling back an adopting host is documented, and the plan says it.** The README's Rolling back section gives the `create_workspaces` `down()` that drops the kit's `audit_events` key first. A plan that adopts the host's `workspaces` table lists it as a host step.
- **CI runs the audit-key check on PostgreSQL.** `composer test:audit-workspace-fk` sat in the PostgreSQL job with no database settings, so it ran on SQLite. It now gets the job's PostgreSQL connection, covering 000204 to 000209 and the rollback `down()` on PostgreSQL.

## v0.5.40

### Upgrading

- Run `kit:update plan|apply` for `mcp` (re-pinned `sha256:d1a28359…36f3` → `sha256:7e095959…f01b`): new page `Mcp/Authorize/Page.vue` and migration `0001_01_02_000602_add_oauth_client_to_kit_mcp_connections` (a nullable `connections.oauth_client_id`). Run the migration.
- **The consent screen is now an Inertia page, not the `kit::mcp.authorize` Blade view**, which is removed. An app that overrode it in `resources/views/vendor/kit/mcp` should move its changes to the generated page. Approving now needs a workspace: the page posts `workspace`, and an approve without one is refused (403).
- **Revoking another member's connection** is new and needs `kit.mcp.manage_ability`, by default the new `connections.manage` ability (permission `workspace.connections.manage`, held by owners and admins). Run `php artisan kit:permissions:sync` so existing workspaces' roles get it. Revoking now also revokes the connection's access and refresh tokens, unless another live connection runs on the same token.
- **Skipped consent is narrower.** Passport's `AuthorizationController` is bound to the kit's `KitAuthorizationController`. A live token alone no longer skips the consent page: consent is skipped only when a live connection for the client exists in the current workspace, and that connection is reused. A connection made before this release is never reused, so its first re-authorization shows the page. Reuse goes through the cache, so use a shared store across servers.
- **A new access token binds only its own connection.** A refresh moves only the refreshed token's connection, recognised by the access token Passport's refresh grant revokes. A code exchange binds only its consent's connection. A connection whose token expired without a refresh is no longer picked up by the person's next token for the client: the assistant authorizes again. Before, every spent connection for the person and client moved onto any new token.
- **`kit.mcp.server_url` (default `/mcp`) is now a real MCP endpoint.** Point assistants at it. `/mcp/connections/{connection}` keeps working.

### Added

- **MCP consent page** ([docs/mcp-consent.md](docs/mcp-consent.md)): Passport's authorization view is the kit's `Mcp/Authorize/Page`. It shows the client's name, the requested scopes in plain words (an unlabelled scope verbatim), and a choice among the person's active workspaces, defaulting to the current one, with Approve and Deny as CSRF-protected posts. Deny is Passport's `access_denied` redirect. Approve refuses (403) a workspace the person can't open a connection in, then makes the connection in the chosen workspace, and the code exchange binds it to the new token.
- **One MCP address**: `POST /mcp` opens the connection the access token is bound to, and answers 401 when there is none or the token is revoked, expired or another person's. A connection's own address must match the token's connection (403). The AI assistants page shows the address with a copy button.
- **Revoking from the AI assistants page**: your own connection with the connection ability, any member's with `kit.mcp.manage_ability` (owners and admins), who also see every member's connection; others see only their own. `composer test:mcp-authorize` covers consent and revoke through Passport's real routes.

## v0.5.39

### Upgrading

- Run `kit:update plan|apply` for `workspaces` (re-pinned `sha256:642ca1e4…60e9` → `sha256:40fdd76c…81c4`), then `php artisan migrate`: the new `0001_01_02_000209_add_missing_audit_events_workspace_id_index` migration below. It does nothing where the index exists.

### Fixed

- **`audit_events.workspace_id` is indexed on every host.** Core creates `audit_events_workspace_id_index`, but a database that reached the column another way could lack it, and each workspace's audit query then scanned the table. The additive migration `000209` creates it only when no index covers `workspace_id` alone (a MySQL foreign key brings its own), never a second one. Its `down()` leaves the index. The impact is performance only. `composer test:audit-workspace-fk` covers a database with it and one without, on SQLite and, in CI, PostgreSQL.

## v0.5.38

### Fixed

- **`kit:add` preview no longer crashes on a host without a feature's packages.** On a single-tenant app without `spatie/laravel-multitenancy`, `kit:add session-ui --json` died with `Trait "Spatie\Multitenancy\Models\Concerns\ImplementsTenant" not found`, because the preview loaded the workspace model to check it. The plan is now what it always was for missing packages: the `composer require` among its host steps, not executable until they're installed. The host model checks (`user_model`, `workspace_model`) for that feature are skipped and listed under `deferred`, with a step to re-run the preview after `composer require`. Every preview (kit:adopt's plan too) also carries a `status`, `ready` or `blocked`. A genuine refusal under `kit:add --json` (an unknown feature, say) prints `{status: "refused", error, hint}`, the shape kit:adopt prints.

## v0.5.37

### Upgrading

- Run `kit:update plan|apply` for `core` (re-pinned `sha256:59db0c23…6c64` → `sha256:371e614a…b004`): `Kit/Form/InputSelect.vue` takes the fix below.

### Fixed

- **InputSelect no longer leaves `aria-controls` and `aria-activedescendant` pointing into a closed list** (axe critical, `aria-valid-attr-value`). After open→close, or a search then Escape, Reka kept the unmounted list's id and the last highlighted item's id on the input. Both are now absent while the list is closed, and Reka's own values stand while it's open. A caller's own `aria-controls` still wins. A test that runs axe only before any select opens can now run it after.

## v0.5.36

### Upgrading

- Run `kit:update plan|apply` for `session-ui` (re-pinned `sha256:4ebd502f…3e95` → `sha256:bfeb3751…b94c`): new `Auth/ConfirmPassword/Page.vue`. Fortify's password confirmation needs no feature flag (its `password.confirm` routes are always registered), so the kit's fortify defaults are unchanged. The kit now binds Fortify's `PasswordConfirmedResponse`: after confirming, an intended URL off the app goes to `kit.home` instead.

### Added

- **Password confirmation page** ([docs/onboarding.md](docs/onboarding.md#password-confirmation)): `Auth/ConfirmPassword` for Fortify's `password.confirm`, with a Cancel link back to a same-origin `cancel` query or referer (else `kit.home`), and a return to the intended URL only when it is on the app. Both use `SafeRedirect::sameOrigin()`. `composer test:onboarding` and `composer test:auth-only` cover it.

## v0.5.35

### Upgrading

- Run `kit:update plan|apply` for `core` (re-pinned `sha256:9c6bdc8c…922d` → `sha256:59db0c23…6c64`): new `Kit/Form/InputRichText.vue` and `Kit/Form/richText.ts`, exported from `@kit/ui`. **Core now lists `@tiptap/core`, `@tiptap/extension-code`, `@tiptap/extension-placeholder`, `@tiptap/pm`, `@tiptap/starter-kit` and `@tiptap/vue-3` (`^3.32.0`) under `requires.npm`**: add them to `package.json`, or your build and `vue-tsc` fail on the new field. The plan flags any that are missing, as attention.
- **Moving to InputRichText from an app's own tiptap field:** private links are a pattern the host passes, `privateLinks` (a RegExp, matched by `isSafeLink`), not an `allowPrivateLinks` boolean. A boolean can't say which links are the app's own. An app that passed `allow-private-links` passes its own scheme instead, as in `:private-links="/^app:\/\/record\/[0-9]+$/"`, and its server enforces the same pattern. `isSafeLink(value, privateLinks?)` takes the pattern too.

### Added

- **`InputRichText`** ([docs/input-rich-text.md](docs/input-rich-text.md)): a rich-text field on tiptap. Its `v-model` is a strict, portable ProseMirror JSON subset (`RichDocument`: paragraphs, H2 and H3, blockquotes, lists, and bold, italic, strike, inline code and links), validated both ways, so a document outside the subset locks the field and emits `content-error` instead of being silently dropped. It has a configurable toolbar (`tools`) with a Link settings popover that refuses unsafe links (`isSafeLink`, with an optional host `privateLinks` pattern), a placeholder, `read-only` and `disabled`. Pasted or dropped files become a `file-intent` for the host to upload as its own image blocks, so no URL enters the document.

## v0.5.34

### Upgrading

- **On adoption, seed operators before deploy or the platform owner loses tenant admin.** Workspaces gates `concierge.manage-tenants` on the `operators` table, not Concierge's `concierge.tenant_invitations.platform_owners`. Run `php artisan kit:operators:seed --from-platform-owners` (`--dry-run` first) after migrating. Seeding between a `kit:add` preview and `--apply` changes the plan identity: re-run the preview and apply with the new plan.

### Added

- **`kit:operators:seed --from-platform-owners`**: seeds `operators` from the configured platform owners, matching verified, active users by trimmed, lower-cased email, with the Gate's own verified-and-active test (`Operators::refusal`). Idempotent; `--dry-run` writes nothing; reports matched, already-operator, skipped (with why) and unmatched emails.
- **Empty-operators attention**: when platform owners are configured and `operators` is empty, `kit:add`/`kit:adopt` plans for workspaces carry a non-blocking `operators` step naming the users that would be seeded and the command, `kit:status` warns, and boot logs a warning in `local`/`testing` only. Addresses are masked (`j***@example.com`) with counts everywhere except an interactive `--dry-run`'s unmatched emails. Both read `config('concierge.tenant_invitations.platform_owners')`, never `env()`. `composer test:operators-seed` covers it.

## v0.5.33

### Upgrading

- `workspaces` is re-pinned (`sha256:ba061f45…4212` → `sha256:642ca1e4…60e9`) for its manifest only: no file changes. Run `kit:update plan|apply` to record the new pin.

### Fixed

- The `workspaces` feature now accepts `tey/concierge` 0.9 (`^0.8.4 || ^0.9`). Before, a host on concierge 0.9 failed the compatibility check for `workspaces` and every feature that requires it (`access`, `session-ui`, `workspace-ui`).

## v0.5.32

### Upgrading

- core's identity changes (`.env`/`.env.example` are now host-owned in Mod): run `kit:update core apply`; no files change, only core's installed record.

### Fixed

- Every declared `host_owned` path, dot-prefixed ones such as `.env` and `.env.example` included, now reaches Mod's `hostOwned`, so Mod itself refuses another lineage that owns or claims them (`host_owned:tey/kit:core`). The kit-side filter for Mod 0.9's dot-prefix limit is gone (#32).

## v0.5.31

### Added

- **`types/kit.d.ts` for hosts without a TypeScript generator**: the kit ships its generated `Tey.Kit.*` types. A hand copy at `resources/js/types/kit.d.ts` that a release has outdated is pointed out in the plan and `kit:status`, naming the types it lacks (a new view model). A host whose own `spatie/laravel-typescript-transformer` writes its types is never told to copy. `composer test:kit-types` keeps the file in step with the kit's classes.
- **Every PHP stub is Pint-clean** under Laravel's preset, so a host that runs Pint on the files an update wrote passes. `composer test:pint-stubs` checks it in CI (`bin/pint-stubs.sh --fix` applies it).

### Fixed

- **A schedule host step no longer reports `model:prune` as unscheduled when it is.** Laravel quotes option values when it compiles an event, so `Schedule::command('model:prune', ['--model' => [McpIntent::class]])` (or a string value, or several models) never matched the step. The command's name and options are now matched as tokens, wherever the schedule is defined.
- **The `@inertiajs/core` advice keeps a declaration your code imports.** A host that imports its types (`Method`, `PageProps`) must declare it (the standards' `js-imports` rule), so the advice is now "keep it declared at `@inertiajs/vue3`'s version (exactly X)", not "remove it". Hosts that don't import it still get the old advice.
- **Host steps read `vite.config.js` and `.mjs`, and the app's real entries.** The shell's alias check reads whichever Vite config exists. The layout-callback check (`resources/js/app.ts`) also reads every script entry the Vite config names (`next.ts`), and the message names the file it read.

## v0.5.30

### Added

- **CI checks the changelog on every pull request** (`bin/changelog-check.php`, the `changelog` job): `## Unreleased` must be the top section and appear once, and every released `## vX.Y.Z` section must match the base branch byte for byte, so a merge that splices lines under a released heading fails. A release (a new version at the top in place of `## Unreleased`) and a pull request that leaves the changelog alone pass. `composer test:changelog-guard` covers the rules.

## v0.5.29

### Upgrading

- Run `kit:update plan|apply` for `workspaces` (re-pinned `sha256:6c30a7c8…85de` → `sha256:ba061f45…4212`): `0001_01_02_000201_create_permission_tables.php` and `0001_01_02_000203_add_slug_to_kit_workspaces_table.php` take the changes below. An app that already made these edits by hand matches the new stubs, so the update reconciles it.

### Fixed

- The workspaces slug migration stub sorts its `use` imports, so a host running Pint (`ordered_imports`) passes on the generated file. No schema change.
- The permission tables migration stub checks that spatie/laravel-permission's published migration has `up()` and `down()` before calling them, so a host's PHPStan (paths including `database/`) no longer reports `method.notFound` on the generated file. If either method is missing, the migration throws instead of failing silently.

## v0.5.28

### Upgrading

- **An app with stale journals:** if `kit:update` or `kit:add` refuses with `pending:tey/kit:<feature>` although every update completed, run `php artisan kit:update status`. A journal it lists as `stale, the target identity is already installed` is safe to clear: run `php artisan kit:update status --clear-stale`. A `Pending` one is a genuinely unfinished update: resume it with the printed command, and never move it aside.

### Added

- **`kit:update status`** lists each journal Mod reads as unfinished, as `Pending` (the target identity is not installed: resume it) or `Stale` (the target identity is already installed), and exits nonzero while any remains. **`--clear-stale`** removes the stale ones only, printing each one it cleared; a pending journal is never touched. `composer test:adopt` covers both.

### Fixed

- **`kit:adopt` no longer reports an older release's files as identical.** A file whose bytes match an older known release, not this one, is now `behind` (listed in `behind` with that release, and an `UPDATE:` line in the text plan). The adoption still claims it as it is, without writing, and the `kit:update plan --lineage=<feature>` that follows brings it up to date. Before, files 0.5.19 had changed (`index.ts`, `RadioCardGroup`, the Workbench) read as identical on a host installed at 0.5.13.
- **A no-op update no longer leaves an earlier no-op update's journal pending.** Mod reads a journal as unfinished while the installed record has not committed its plan and is still at its baseline. A no-op update's baseline is its target, so once a later update of the lineage committed a different plan (a changed input, such as the dependency lock, gives it a new identity), the earlier journal read as unfinished forever, and every plan was refused with `pending:<lineage>`. A completed `kit:update apply --lineage` now clears its lineage's stale journals, and `kit:update resume --lineage --intent` on a journal whose target identity is already installed clears it and reports `completed` with `cleared` and a message, instead of leaving it. The `pending:` hint no longer offers a stale journal to resume. A journal whose target is not installed is never removed.

## v0.5.27

### Upgrading

- **Laravel starter-kit hosts** (auth pages in `resources/js/pages/auth`): `kit:add session-ui` now reports the case conflict instead of failing. Run `php artisan kit:add session-ui --adopt-case` to review the rename, then `--adopt-case --apply` to make it, then preview and apply `kit:add session-ui` as usual. Search for `auth/` page names it does not rewrite (see [docs/catalog.md](docs/catalog.md)).
- **If `.gitignore` ignores `/.mod-maintenance`, or `.mod-maintenance/installed/` was never committed**, plans now point it out: commit `.mod-maintenance/installed/` and `installed.json`, and ignore only `/.mod-maintenance/journal-*.json`, `/.mod-maintenance/lock` and `/.mod-maintenance/owner.json`.

### Added

- **Case conflicts are named in the plan.** A declared path the host has under another case is listed in `case_conflicts` (declared and existing path), its feature's row is not executable, and a blocking host step says how to fix it. `kit:add --json` returns that plan; before, the plan threw Mod's "Case alias or collision at declared path."
- **`kit:add --adopt-case`** renames each conflicting host directory to the declared case (`git mv` in a git checkout, in two steps for case-insensitive filesystems) and rewrites the Inertia render names under it in `routes/` and `app/Http/`, then stops: it installs nothing and prints the next commands (the `kit:add` preview and its apply with `--expected-plan`). Without `--apply` it lists the changes and writes nothing. It refuses file conflicts and a target that already exists under the other case.
- **`kit:adopt plan --json`** prints only JSON, in `kit:add`'s plan schema (one `adopt` row), with the adoption's own keys beside it (`current`, `from`, `adopted`, `kept`, `orphans`, `removals`, `apply`). `apply`/`rollback --json` print no text lines, and a refusal is JSON too. Without `--json` the output is unchanged.
- **An attention host step when `.gitignore` ignores `.mod-maintenance/installed/`**, with the replacement lines; never blocking. In a git checkout it also fires when the installed records are untracked, and says to commit them. `kit:add`, `kit:adopt` and `kit:status` show it.
- **`kit:update` with kit files but no lifecycle records** names uncommitted records from another checkout as the first cause, then the `kit:adopt` route. `composer test:starter-case` covers all four.

## v0.5.26

### Upgrading

- Run `kit:update plan|apply` for `core` (re-pinned `sha256:bc8a9ad6…fa87` → `sha256:9c6bdc8c…922d`): `Kit/Feed/ActivityEntryRow.vue`, `Kit/Feed/activity.ts`, `Kit/Layout/Collapsible.vue` and `Kit/index.ts` take the changes below.

### Added

- **ActivityStream `effectiveOn`**: an entry's optional `effectiveOn` (ISO date) and `effectiveOnLabel` render "effective <label> · recorded <timestamp>" (`ActivityEntryData` takes both).
- **ActivityStream accepts a host's own intents and a null headline.** An `intent` outside the kit tones shows as neutral (`activityTone`), with a warning in development, instead of being refused. `ActivityEntryData` now accepts any intent. A `null` headline renders the row with its time and meta only.

### Fixed

- **The theme host step reads every CSS entry.** It reported missing colour tokens when `kit.css` was imported from a stylesheet other than `resources/css/app.css`. It now also reads each CSS entry named in `vite.config.{ts,js,mjs}` and follows local `@import`s transitively (inside the app, never through a link, at most 50 files). The Vite config is read as text, never run.
- **The Collapsible chevron no longer shows as a half-turned "┘" when open.** It rotated one ChevronDown, which a host's transition setup could leave stalled mid-turn. It now swaps ChevronRight (closed) for ChevronDown (open), with no rotation, and follows the trigger's colour. An ActivityStream group's toggle reads "Show fewer" while open, instead of "Show all 31".

## v0.5.25

### Added

- **Host guides**: a public-site recipe (docs/public-site.md), upgrading from kit 0.2.x (docs/upgrading-from-0.2.md), and which `.mod-maintenance` files a host commits, with fresh-checkout setup (docs/host-repository.md).

## v0.5.24

### Upgrading

- Run `kit:update plan|apply` for `core` (re-pinned `sha256:09e9f8af…8824` → `sha256:bc8a9ad6…fa87`): `Kit/Layout/FloatingToolbar.vue`, `Kit/Layout/toolbarAction.ts` and `Kit/Action/actionIcons.ts` take the changes below. **A FloatingToolbar with `items` now keeps one row at every width**: items that don't fit go into its ⌄ menu instead of wrapping to a second row.

### Added

- **FloatingToolbar client items overflow, group and go icon-only** ([docs/workbench.md](docs/workbench.md)). When `items` don't fit the width the pill has, they move into a ⌄ "More actions" menu: whole trailing groups first, then trailing items, keeping the first N. Measuring is a ResizeObserver with hysteresis (`fitToolbarItems`), and a menu row reaches `onAction` after the menu closes. A `group` per item draws a rule between groups, inline and in the menu. `iconOnly` makes the label the accessible name and tooltip.
- **`actionIcons` covers the common editor set**: `align-left`, `align-center`, `align-right`, `arrow-up`, `arrow-down`, `trash`, `image`, `eye`, `eye-off`, `chart` and `poll` (with `plus` and `copy`), each imported by name.

## v0.5.23

### Upgrading

- Run `kit:update plan|apply` for `workspaces` (re-pinned `sha256:3b960b2a…e0ee` → `sha256:6c30a7c8…85de`): the workspaces and permission migrations work under `migrate --pretend`, and `000204` to `000207` say they are forward-only. No schema change.
- Rolling back leaves two things in place, on purpose. `audit_events.workspace_id` stays nullable with its `ON DELETE SET NULL` key, since `000204` to `000207` are forward-only. The access seed (the permissions `kit:permissions:sync` created and their owner and admin grants) also survives; only `kit_permission_defaults` is dropped. The README's "Rolling back" explains why and how to remove the permissions by hand.

### Fixed

- `php artisan migrate --pretend` no longer throws at `0001_01_02_000200` ("kit.workspaces.adopt is on … does not exist yet") on an adopting host. Pretend runs no query, so `Schema::hasTable()` can't see the host's tables. With `kit.workspaces.adopt` or `kit.access.adopt` on, the workspaces and permission migrations now take the adoption path and list its statements. `composer test:adopt-fresh` covers it.

### Documentation

- `docs/models.md` lists what each kit table with a `workspace_id` key does when the workspace is deleted. `entitlements` and `complimentary_grants` stay restrict as commercial records, so a workspace with them is deleted deliberately, after removing or archiving them.

## v0.5.22

### Upgrading

- Run `kit:update plan|apply` for `shell` (re-pinned `sha256:3f155ade…11fd` → `sha256:58df39ce…6562`): `Partials/PublicShell.vue` takes the `toaster` prop below.

### Added

- **`<PublicShell :toaster="false">`**: the PublicShell mounts the kit Toaster by default (as it has since v0.5.17), so a public form's flashed toast shows after its redirect. `toaster` false leaves it out, for a page that mounts its own.

## v0.5.21

### Fixed

- **A table search or filter with a comma no longer returns a 500.** TableQuery registered search and filters with Spatie's default `,` delimiter, so `?filter[search]=Find, Member` arrived as an array and was cast to a string. Search and filters now take one value whole (`delimiter('')`; no kit filter is multi-value), and an array smuggled in as a search, filter or sort value is ignored instead of cast. A choice filter given `admin,viewer` refuses it as one unknown value (`InvalidFilterValue`), as before.

## v0.5.20

### Upgrading

- Run `kit:update plan|apply` for `core` (re-pinned `sha256:86dec1df…8ce7` → `sha256:09e9f8af…8824`): new `Kit/Feed/ActivityStream.vue`, `Kit/Feed/ActivityEntryRow.vue`, `Kit/Feed/activity.ts` and `Kit/Feed/useCursorFeed.ts`, exported from `@kit/ui`.
- Run `kit:update plan|apply` for `workspace-ui` (re-pinned `sha256:e5f861f9…6950` → `sha256:28486124…8da0`): the dashboard's `Partials/ActivityWidget.vue` draws through ActivityStream. **The activity widget's `items` are now `ActivityEntry` objects** (`id`, `kind`, `headline: { html }`, `occurredAt`…), not `{ id, actor, event, at }`. A host that edited that partial or reads the widget's items moves to the new shape.

### Added

- **`ActivityStream`** ([docs/activity.md](docs/activity.md)): a read-only, source-agnostic stream of activity entries, newest first, cut into days (`days`), with an `empty` state, `dense` rows and an opt-in `live` region. Entries carry a headline that is exactly one of `{ text }` or `{ html }`. HTML is rendered only through the stream's trusted path, and the host's server must have escaped it. Entries also carry a `<time datetime>`, a kit tone, `{ label, value }` meta, and groups that open in a Collapsible and say when they were cut short.
- **`useCursorFeed`** pages a stream over one Inertia prop: partial reloads with the cursor, pages that accumulate, an empty page with a cursor followed, a changed sync token reading the head page again, and Load more keeping focus. `createCursorFeed` is the same rules without Vue.
- **`ActivityEntryData`** (`Tey\Kit\Features\Core\Data`): the PHP shape hosts map their records into, with `text()`, `trustedHtml()` and `group()`. It refuses a headline with both kinds or neither, an unknown tone, and malformed meta.

## v0.5.19

### Upgrading

- Run `kit:update plan|apply` for `core` (re-pinned `sha256:31138a46…dc77` → `sha256:86dec1df…8ce7`): `Kit/Form/RadioCardGroup.vue` and the `Kit/Workbench/` files take the changes below.
- Run `kit:update plan|apply` for `shell` (re-pinned `sha256:0f324262…f54c` → `sha256:3f155ade…11fd`): three new host steps (below). `kit:update` and `kit:status` point out any the host lacks, as attention.

### Added

- **`RadioCardGroup` cards carry `data-value`**: each card's option value, as a hook for tests, automation and styling.
- **`<Workbench :actions-bar="false">`** renders no actions bar, for a dense surface that drives the panes with `useWorkbench().togglePane()` and `focusRegion()`. With `headings` off too, the panes have no toggle of their own, so in development the Workbench warns if no pane has been toggled a few seconds after mount.
- **The shell's host prerequisites are host steps**: the `@kit/shell` alias in `vite.config.ts` and `tsconfig.json`, and the kit's classes in the TypeScript transformer (`base_path('vendor/tey/kit/src')` in `app/Providers/TypeScriptTransformerServiceProvider.php`) for the generated data types. Each is checked and gives the exact snippet.
- **`kit:status` reports the adopted features' host steps and npm requirements**, checked now, under an ATTENTION block when one is unmet. `--json` adds them as `requirements`, only when an adopted feature declares any.
- **The host contract is typed for PHPStan**: `LifecycleHost::inputPaths()` and the `Lifecycle` methods a host calls declare their array shapes, so a host at level 8 or max gets no iterable-type errors. `composer test:host-contract` runs PHPStan at level max on the contract and a fixture host.

### Fixed

- **`TableQuery` redirects an empty result past page 1 to page 1.** The last-page redirect skipped empty results, so a filter that matched nothing at `?page=9` rendered a blank page 9. It now keeps the query and the flashed data, as for a non-empty result.

## v0.5.18

### Upgrading

- Run `kit:update plan|apply` for `workspaces` (re-pinned `sha256:a1adff6f…3c22` → `sha256:3b960b2a…e0ee`), then `php artisan migrate`. Audit rows whose workspace_id names a workspace that no longer exists are set to null, and the migration prints and logs how many (a warning with `orphaned_audit_events`). Core alone is unchanged.

### Fixed

- **Audit events outlive their workspace.** A host with orphaned audit rows no longer fails `0001_01_02_000204` at deploy (it now leaves the key to the new migrations when orphans exist), and deleting a workspace that has audit events no longer fails on the foreign key. New workspaces migrations make `audit_events.workspace_id` nullable (000205), null orphaned ids with a count (000206), and replace the key with one that sets null on delete, converting 000204's key where it already ran (000207). A new nullable `audit_events.workspace_name` (000208) is backfilled from `workspaces` and filled by `Audit::write`, so a row still says which workspace it was. All are idempotent. `composer test:audit-workspace-fk` covers it on SQLite and, in CI, PostgreSQL.

## v0.5.17

### Upgrading

- Run `kit:update plan|apply` for `shell` (re-pinned `sha256:8adcf2e2…2024` → `sha256:0f324262…f54c`): new `Partials/PublicShell.vue`, `Partials/PublicMeta.vue` and `pages/Public/Markdown/Page.vue`. Shell now owns `resources/js/pages/Public/Markdown`.
- **Optional:** route the public pages to the PublicShell in your layout callback (`Public/*`, and `Workspace/Error/Page` for a guest); see [docs/public-shell.md](docs/public-shell.md). `kit:update` points this out as attention (the shell's new `mention` host step), never blocking. Until then those pages keep the GuestShell.

### Added

- **`PublicShell`** ([docs/public-shell.md](docs/public-shell.md)) for sessionless public pages (landing, help, legal, a guest error), built like the GuestShell:
  - a skip link to `#content`;
  - a header with the lockup, a `nav` slot and an auth-aware CTA ("Sign in" / "Open your workspace" from the shared shell's kind; the host passes the URLs);
  - `main` at `width` prose, wide or full;
  - a footer from the shared `shell.footer`;
  - `tone` default or brand, dark-mode aware, with no tracking.
- **`PublicMeta`**: a page's title, description, canonical link, Open Graph and Twitter card.
- **`Public/Markdown/Page`** with `PublicMarkdown::page()`: legal or help markdown rendered and sanitized on the server (raw HTML stripped, unsafe links refused).
- **A `mention` host step kind**: attention when a host file doesn't mention something (the shell's: `resources/js/app.ts` mentions `PublicShell`). `composer test:public-shell` covers the step and the sanitizing.

## v0.5.16

### Added

- **The workspace MCP server can be named** (#103): `kit.mcp.server.name` (or `KIT_MCP_SERVER_NAME`) and `kit.mcp.server.instructions` set what assistants see. Unset, the kit's "Workspace operations" and its instructions stand. `composer test:mcp-server-config` covers it.
- **`<x-kit::fonts />` supports a CSP nonce** (#45): a `nonce` attribute, else `Vite::cspNonce()`, on both links and the style tag. Without one, the output is unchanged.

## v0.5.15

### Added

- **`TolerantImage`**, a raster generator for PNGs with malformed metadata ([docs/media.md](docs/media.md#conversions)): before GD loads a PNG, it removes the `iCCP`, `iTXt`, `zTXt` and `tEXt` chunks from a temporary copy (the original is untouched). Where the host's libpng treats a bad colour profile as an error, the conversion then succeeds. A corrupt PNG (a bad critical chunk, a truncated file) is passed on unchanged and still fails loudly. It replaces `Image::class` in `media-library.image_generators`; `kit.media.tolerant_png` false opts out.
- [docs/media.md](docs/media.md#where-failed-jobs-live): where failed jobs live. On Laravel Cloud's managed queue they're in the queue's own store, not the `failed_jobs` table.

### Known limitations

- **TolerantImage's "fails without" half isn't proven in CI.** CI's GD builds print libpng's warnings to stderr instead of raising them in PHP, so under Laravel's error handler the malformed-iCCP PNG can't fail there and the check prints SKIP. That half is proven only on GD builds that raise the warning in PHP: verified locally on PHP 8.4 and 8.5, and by the client's own repro. CI proves the conversion succeeds.

## v0.5.14

### Fixed

- **Adopting your own workspaces table on a fresh database.** The kit's migrations (`0001_01_02_*`) sort before a host's own (real dates), so on an empty database (CI, a new developer, tests) the kit created `workspaces` and the permission tables first and the host's own migration then failed with "already exists"; the access, settings, mcp and notes tables' foreign keys to `workspaces` ran too early as well. Adopt-in-place only worked where the host's tables already existed at migrate time. Now, when `kit:add` plans an adoption, it records it in the workspaces lineage's installed record (`adopt`: the stamp and the adopted tables) and publishes every migration of each feature it adds that reaches workspaces as `<stamp>_<order>_<name>.php`. The stamp is one second after the host's latest migration under `database/migrations` (and no earlier than today, UTC), so these run after the host's own. `kit.workspaces.adopt` and `kit.access.adopt` (null by default, which reads the record; `KIT_WORKSPACES_ADOPT` and `KIT_ACCESS_ADOPT` override it) make the workspaces and permission migrations refuse, rather than create, a table the host owns that doesn't exist yet. A host that adopts nothing keeps the catalog's file names. An existing install keeps its file names on `kit:update`, so nothing it already ran is renamed or re-run. A migration a later release adds takes the install's stamp. `composer test:adopt-fresh` covers it (SQLite, and PostgreSQL in CI).

### Upgrading

- Run `kit:update plan|apply` for `workspaces` (re-pinned `sha256:0c427f2f…92f8` → `sha256:a1adff6f…3c22`): the workspaces and permission migrations read `kit.workspaces.adopt` and `kit.access.adopt`.
- **A host that already adopted its own tables (installed before this release):** production is unaffected, and its migrations keep their names. Set `KIT_WORKSPACES_ADOPT=true` (and `KIT_ACCESS_ADOPT=true` when you own spatie's tables) so the kit never creates those tables. A fresh database still runs the kit's migrations before your own: there, they now refuse with a clear message instead of creating a second table. Load a schema dump (`php artisan schema:dump`) for fresh databases. Or, if production has not run the kit's migrations yet, revert the `kit:add` (its files and its `.mod-maintenance` record) and run `kit:add` again with this release, so it publishes stamped migrations. With the flags set, `kit:add` of a further feature also publishes stamped migrations.
- **A host adopting for the first time on a fresh database:** commit your own `create_workspaces` (and spatie permission) migrations first, then run `kit:add`. The stamp follows the latest migration in your codebase. If the database you plan against doesn't have your tables yet, set `KIT_WORKSPACES_ADOPT=true` / `KIT_ACCESS_ADOPT=true` before the plan.

## v0.5.13

### Upgrading

- Run `kit:update plan|apply` for `core` (re-pinned `sha256:88a4470f…0348` → `sha256:31138a46…dc77`): DataTable, RowActions, ActionSegment, ActionMenuItems, `actionPlacement.ts`, `index.ts` and `contract.ts` change; new `Feedback/Badge.vue` and `Table/rowLabel.ts`.
- **A `get` action descriptor (without a `confirm`) is now a link** in RowActions, ActionBar and the ⌄ menus, not a button. A test or stylesheet that looked for a `<button>` there needs updating.

### Added

- **`<Badge>`** ([docs/data-table.md](docs/data-table.md#status-cells-badge)): a status label with tones neutral, info, success, warning and danger on the kit tone tokens (AA in light and dark), and sizes sm and md.
- **DataTable `row-label`** (a column key or a function): row controls read "Actions for Ana Lopez" and "Select Ana Lopez", falling back to the row number.
- **`get` descriptors render as links** in RowActions (a kit Button `href` inline; the ⌄ item is the link), ActionBar segments and its menu rows (`rendersAsLink()`): an Inertia Link, or an `<a target="_blank" rel="noopener noreferrer">` with `newTab`. Non-GET, confirm and dialog actions stay buttons.
- [docs/data-table.md](docs/data-table.md): TableQuery, row labels, links, Badge, and that several lists on one page means tabs.

### Fixed

- **TableData's generated TypeScript is precise:** a row is `{ id: string | number; actions?: Action[] } & Record<string, unknown>` (not `Record<string, any>`), and `emptyState` is `'first-use' | 'no-results' | null` (not `unknown | null`).
- **A GET action that asks a confirmation now asks before it navigates.** ActionBar segments rendered any GET descriptor as a bare Link, so a GET with a `confirm` navigated without asking. Such an action is now a button that opens the confirmation and visits once confirmed, in RowActions, ActionBar and the ⌄ menus alike.

## v0.5.12

### Fixed

- **PerformConversions fails loudly instead of finishing with nothing made** (found in production: 2 of 407 images).
  - An original it can't read (Media Library writes 0 bytes and returns on a refused read when the disk doesn't throw) throws `media.conversions.unreadable_original`.
  - An image that ends with none of its requested conversions throws `media.conversions.none_generated`.
  - Both are retried. A media row deleted before the job runs still drops the job, now with a `media.conversions.missing_model` warning naming the media id.

## v0.5.11

### Fixed

- **TableQuery is generic over its model** (`@template TModel of Model`): `for(Builder<TModel>)`, `search`/`filter` closures over `Builder<TModel>`, `build(Closure(TModel))`, and the fluent methods return `$this`. So a typed caller passes PHPStan for any model.
- **`TableQuery::defaultSort($key)` sorts by the key's declared SQL column.** It passed the key itself to spatie, so a key that differs from its column (`joinedAt` → `created_at`) sorted by a column that doesn't exist.
- **A page past the last redirects to the last page**, keeping the rest of the query and the session's flashed data (a toast). Before, it showed an empty page.

## v0.5.10

### Upgrading

- Run `kit:update plan|apply` for `core` (re-pinned `sha256:046a13b2…10c0` → `sha256:88a4470f…0348`): `css/kit.css` changes.

### Fixed

- **Toasts meet WCAG AA.** The Toaster used Sonner's own rich colours, and its success toast failed AA (4.26:1, axe color-contrast). kit.css now maps every Sonner rich-colour variable (`--success-*`, `--info-*`, `--warning-*` and `--error-*` for bg, border and text) onto new kit tone tokens (`--kit-tone-<tone>-bg|border|fg`), light and dark. The text contrast is now at least 6.8:1 (light) and 10.3:1 (dark). A host theme overrides the tokens. `toaster-contrast.test.mjs` checks the mapping and the ratios.

## v0.5.9

### Upgrading

- Run `kit:update plan|apply` for `core` (re-pinned `sha256:ff8ac070…63ae` → `sha256:046a13b2…10c0`): Workbench and `workbenchLayout.ts` change.

### Added

- **Dense Workbench surfaces** ([docs/workbench.md](docs/workbench.md#dense-surfaces-default-collapsed-panes-no-headings-an-overlay-navigator)):
  - `:default-collapsed="{ navigator: true }"` collapses panes the first time a layout shows, only without a remembered layout (a saved one wins).
  - `:headings="false"` drops the region headings; the landmarks keep their names, and the pane toggles move to the actions bar.
  - `navigator-mode="overlay"` opens the navigator as a sheet over the stage (a kit Modal: focus trap, Esc, focus back), so the stage never resizes; `close-on-select` closes it on a choice.

## v0.5.8

### Upgrading

- Run `kit:update plan|apply` for `core` (re-pinned `sha256:9223364e…f59e` → `sha256:ff8ac070…63ae`): RadioCardGroup and `contract.ts` change; new `Form/radioCommit.ts`.

### Added

- **RadioCardGroup `commit="click"`** ([docs/radio-card.md](docs/radio-card.md#commit-on-click-commitclick)) for live polls: the arrow keys only move focus (a roving tabindex over `role="radio"` buttons), and Space, Enter, a click or a tap commits, setting `v-model` and emitting `commit` once. Re-selecting the current option emits nothing, and the choice is announced politely. This is a documented deviation from the APG's auto-select. The default (`change`) is unchanged.

## v0.5.7

### Upgrading

- Run `kit:update plan|apply` for `core` (re-pinned `sha256:4585ea42…da76` → `sha256:9223364e…f59e`): Dialog, ActionBar, RowActions, BulkBar, `actionPlacement.ts`, `index.ts` and `contract.ts` change; new `Overlay/confirmText.ts`.
- **ActionBar now runs a descriptor itself when the host does not listen to `@action`**: its `confirm` first, then an Inertia visit. Before, such an action did nothing. A host that listens is unchanged.

### Added

- **Typed confirmation** ([docs/typed-confirmation.md](docs/typed-confirmation.md)) for destructive actions:
  - Dialog `confirm-text` (with `case-sensitive` and `confirm-text-label`): a labelled input, and Confirm disabled until the text matches, announced politely; paste allowed. The typed text is emitted with `confirm` and sent as `confirmation` with the `action` visit.
  - A descriptor's `confirm.typed` (`TypedConfirmation::confirm()`) is rendered by RowActions, BulkBar and ActionBar, which send `confirmation`.
  - The server re-checks with `TypedConfirmation::require($request, $text)`; a missing or mismatched `confirmation` is a validation error.
  - `composer test:typed-confirmation` and `typed-confirmation.test.mjs` cover it.

## v0.5.6

### Upgrading

- Run `kit:update plan|apply` for `core` (re-pinned `sha256:a2bf2341…fcb2` → `sha256:4585ea42…da76`): Workbench, `workbench.ts`, `useWorkbench.ts`, `workbenchStage.ts`, FloatingToolbar and `index.ts` change.

### Added

- **Workbench element attribute:** the host names the attribute its stage elements carry their id in, with `<Workbench element-attribute="data-block-id">` or `useWorkbench(key, { elementSelector })` (a name or `[name]`). The stage toolbar's selection rects (`selectedRects`, which now takes the attribute), FloatingToolbar `mode="stage"` and `reposition()` use it. The default stays `data-workbench-element`. `elementAttributeName()` and `DEFAULT_ELEMENT_ATTRIBUTE` are exported, and an invalid name falls back to the default.
- **Workbench `:keys="false"`** for live sessions and transports (the app owns the keyboard): none of the Workbench's bindings fire (↑/↓, j/k, Alt+↑/↓, `/`, F6, Esc, ⌘[ / ⌘], zoom). Focus management and the region landmarks stay. `enabledCommand()` is the pure gate.

## v0.5.5

### Upgrading

- Run `kit:update plan|apply` for `core` (re-pinned `sha256:f1e58788…5cf7` → `sha256:a2bf2341…fcb2`): new `Form/RadioCardGroup.vue`, `Form/EmojiTray.vue` and `Form/emojiTray.ts`; Button, Field, `index.ts` and `contract.ts` change.
- Field's label now has the id `<id>-label`. A host test that selected the label by an exact attribute list may need updating.

### Added

- **Media delivery** ([docs/media.md](docs/media.md#delivery)): `MediaDelivery::respond($request, $resolve, $conversion, $public, $mode)` serves an item behind the app's own route, and the app's resolver decides what's a 404. `proxy` streams the bytes: public items are immutable with an ETag and a 304, private ones are `private, no-store`, everything is nosniff, and anything that isn't an image downloads under a sandbox CSP. `redirect` answers a 302 to a signed bucket URL, and the redirect's own max-age is at most half the TTL (`kit.media.redirect_ttl`). `kit.media.delivery` sets the default mode. `composer test:media-delivery` covers it.
- **Adopting existing objects** ([docs/media.md](docs/media.md#adopting-existing-objects)): `AdoptObject` makes an object already on a disk a Media item over its key (via `KeyPathGenerator`), probed by size and its first bytes, with no copy and idempotent. `AdoptMediaCommand` is the command pattern: an app subclass names the owners and each one's key. It's tenant-aware through spatie's `TenantAware` command trait (every tenant, or `--tenant=`) and refuses to run with no tenant. It runs in id chunks (`--chunk`), one `TenantAware` queued job per chunk on `kit.media.queue` that fails loudly with no tenant (`--sync` runs them inline). `--dry-run` prints per-tenant counts only, and a tenant whose source has rows but no owners is a failing warning. Re-runs are no-ops. `ConfirmUpload`'s header read is now `ObjectProbe`. `composer test:media-adopt` covers it.
- **`<RadioCardGroup>`** ([docs/radio-card.md](docs/radio-card.md)): large tappable choices (a poll's options) as native radios in cards, so it has one tab stop and arrow keys and submits with a form. A `radiogroup` named by its Field's label, with `v-model`, selected and disabled states, and an optional result bar and percentage (`show-results`, or the `result` slot).
- **`<EmojiTray>`** ([docs/emoji-tray.md](docs/emoji-tray.md)): a compact reaction picker. A labelled `toolbar` with a roving tabindex, a spoken label per emoji, and a `react` event throttled by `throttle` ms (presses inside the window are dropped). It has `DEFAULT_REACTIONS` and reduced motion.
- **Button `size="lg"` and `size="xl"`** ([docs/button.md](docs/button.md)): `lg` is the host button's; `xl` is the host's lg made a ~96px tap target with kit classes.
- **Button `href`:** a link styled as the button, never a `<button>` inside an `<a>`. It's an Inertia `<Link>` (`method`, `data`, `preserve-scroll`; a non-GET method renders as a `<button>`), or a plain `<a>` with `external` (`rel="noopener noreferrer"` for `target="_blank"`). `VisitData` is exported.

## v0.5.4

### Upgrading

- Run `kit:update plan|apply` for `core` (re-pinned `sha256:598510bf…b128` → `sha256:f1e58788…5cf7`): new `Layout/DescriptionList.vue` and `Feedback/EmptyState.vue`; `index.ts` and `contract.ts` change.

### Added

- **`<DescriptionList>`** ([docs/description-list.md](docs/description-list.md)): term and description pairs as a real `<dl>`, from `items` or slots. Inline (side by side from `sm`, stacked on a phone) or stacked, with an optional copy-to-clipboard button per value and a polite status.
- **`<EmptyState>`** ([docs/empty-state.md](docs/empty-state.md)): an icon, a title, a body and the next step, as an `action` slot or server action descriptors. Has a `compact` form for panels and lists, and is a plain labelled region, never a live region. Both components are exported from the barrel, with `DescriptionListProps` and `EmptyStateProps` in the contract.

## v0.5.3

### Upgrading

- **Upgrading from v0.4.7 or earlier, with your own dashboard widgets:** since v0.4.8, `DashboardController` renders the kit's Registry widgets itself and returns `toResponse()`, so an app override that injected its own widgets breaks. Register them with `Registry::widget()`, or set `kit.dashboard.widgets` to `[]` (now also noted under v0.4.8 and in [docs/dashboard.md](docs/dashboard.md#upgrading-an-app-with-its-own-dashboard-widgets)).
- Run `kit:update plan|apply` for `core` (re-pinned `sha256:a2d9f179…bf85` → `sha256:598510bf…b128`): `Form/FormActions.vue` changes.

### Added

- **`kit.mcp.tools`** turns off individual kit MCP tools by name, for an app that serves its own: `['workspace_dashboard' => false, 'workspace_search' => false]`. A tool that is off is neither listed nor callable. The default (`[]`) leaves every tool on. `composer test:dashboard` covers it.
- **Responsive conversions** ([docs/media.md](docs/media.md#conversions)): `HasResponsiveImages::responsiveWebp($collection, $widths)` declares `w<width>` WebP conversions, fit within the width and never upscaled. `PerformConversions` runs them one image per job on `kit.media.queue` (default `media`), with tries, backoff, a timeout and a memory limit; a retry does only what's missing. It implements spatie's `TenantAware` (it carries and runs in its tenant) and fails loudly with no current tenant. `Conversions::regenerate()` is idempotent. `Srcset::for()` lists only generated widths, with the original as the fallback, over the app's own URLs. `AttachUpload` queues an item's conversions. `composer test:media-conversions` covers it.

### Fixed

- **ViewModel props come in the same order on every PHP version.** `propMethods()` (and so `toArray()` and the generated TypeScript) kept reflection's order, which PHP 8.4 and 8.5 give differently for trait and inherited methods. The order is now ancestors first (root to child), then within each class its traits' methods in `use` order and its own by line; an override keeps its parent's slot. `composer test:viewmodel-order` covers it on both versions.
- **A typed `useForm<T>()` passes `vue-tsc` on FormActions and FormCard.** `FormActions`' `FormLike` declared `reset` and `clearErrors` as function-typed properties, so a form whose `reset` takes only `T`'s keys failed with TS2322. They are now methods (bivariant). The components type-check job compiles a fixture passing `useForm<{ a: string; b: { c: number } }>()` to both.

## v0.5.2

### Upgrading

- Run `kit:update plan|apply` for `core` (re-pinned `sha256:35504c18…cd67` → `sha256:ceb00b2e…ce1e`): BulkDrop changes; new `Form/directUpload.ts`.
- Run `kit:update plan|apply` for `core` (re-pinned `sha256:ceb00b2e…ce1e` → `sha256:a2d9f179…bf85`): ActionBar and `Action/actionFit.ts` change.

### Added

- **BulkDrop `direct`:** with `request` and `confirm` routes, BulkDrop uploads each file straight to the bucket with progress and emits `uploaded`. `directUpload()` is the same flow without the dropzone. A POST ticket falls back to multipart, and retries reuse each File's mutation id.

### Fixed

- **ActionBar no longer triggers a ResizeObserver loop.** Its observer measured and re-laid out the bar inside its own callback, so flipping between the compact and full layouts resized the observed root in the same frame ("ResizeObserver loop completed with undelivered notifications", which fails browser tests). It now measures in one coalesced animation frame, skips a measure that hasn't changed, and cancels the frame and disconnects on unmount. The fit has hysteresis: a compact bar returns to the full layout only with `ACTION_FIT_HYSTERESIS` (8px) to spare, so a width at the boundary can't oscillate. `fitActions()` takes the previous state as an optional third argument, and `sameMeasure()` is new.

## v0.5.1

### Upgrading

- Run `kit:update plan|apply` for `workspaces` again (`sha256:9d17553b…b75f` → `sha256:9243696e…5a0f`): its workspaces, permission and slug migrations now adopt an existing table in place, and it declares the `workspace_model` host step. Nothing changes for an existing kit host: the migrations already ran, the kit's `Models\Workspace` stays the default binding, and the step is met by the defaults.
- **Binding your own workspace model** (optional): set `concierge.models.workspace` and `multitenancy.tenant_model` to the same class, which extends spatie's `Tenant`, implements `Tey\Concierge\Contracts\Workspace` and uses `Tey\Kit\Features\Workspaces\Concerns\IsKitWorkspace`. See the README's "Adopting into an existing workspaces table".
- Code that type-hinted `Tey\Kit\Features\Workspaces\Models\Workspace` against a kit method's return value now gets the Concierge contract type; the object is still the bound model.
- Kit signatures that took the kit model now take the contract, so an extender overriding one widens its parameter to match: `public function handle(Models\Workspace $workspace)` → `public function handle(\Tey\Concierge\Contracts\Workspace $workspace)` (likewise `Workspace::query()` → `Workspaces::query()`, `Workspace::required()` → `Workspaces::required()`).
- Run `composer update tey/concierge`: the kit now requires `tey/concierge` ^0.8.4, for the workspace context's `enter()`/`leave()`. Then run `kit:update plan|apply` for `workspaces` (re-pinned `sha256:9243696e…5a0f` → `sha256:0c427f2f…92f8`). An app with its own `WorkspaceContext` implementation must add `enter()` and `leave()` (see Concierge's upgrade notes).
- **A host with its own `config/multitenancy.php`** (or its own `switch_tenant_tasks` list) must add the kit's two tasks, or a TenantAware job or command runs without the Concierge context and with a stale Pennant cache:

  ```php
  'switch_tenant_tasks' => [Tey\Kit\Features\Workspaces\Tasks\ConciergeContextTask::class, Tey\Kit\Features\Workspaces\Tasks\FlushFeatureCacheTask::class],
  ```

### Added

- **Adopt the workspaces feature into an existing workspaces table.** A host with its own `workspaces` table and spatie/laravel-permission's tables (with teams) gets planned adoptions (`adoptions`, `HostRequirements::adoptions()`) instead of collisions. The workspaces migration adds only `admitted` (existing rows set to true), `settings_version` (set to 1), `provisioning_invitation_id` and `slug` where missing, and never drops or alters a host column. The permission migration creates nothing when the five tables exist, and refuses tables without the configured teams column. Each adoption is recorded in a kit-owned `kit_adoptions` table (table, columns added, when); `down()` reads it, never drops an adopted table, and drops only the columns the kit recorded adding.
- `Tey\Kit\Features\Workspaces\Workspaces` resolves the bound workspace model (`model()`, `query()`, `current()`, `required()`, `refusal()`). Every kit reference goes through it, and `composer test:workspace-adopt` fails if anything under `src/` names `Models\Workspace` again.
- `IsKitWorkspace` carries the kit model's behaviour (slugs, `memberOf`, Concierge naming and admission, `required()`) for a host model to use. The kit model keeps only its no-timestamps overrides.
- The `workspace_model` host step: a plan refuses a binding where `concierge.models.workspace` and `multitenancy.tenant_model` differ, or the model misses the contract, `IsTenant` or the trait.
- `composer test:workspace-adopt` (SQLite memory, synthetic host schema), and a CI job running it against a PostgreSQL service container (`DB_CONNECTION=pgsql`). Not covered: MySQL, and an end-to-end `kit:add` against a real host app.
- **Switch tenant tasks:** making a workspace the current tenant (spatie's `makeCurrent`, `Tenant::execute`, a TenantAware job or command) now does what TenantBoundary did:
  - `ConciergeContextTask` enters the workspace in Concierge's context (the current workspace and the permission team), and `forgetCurrent` leaves it, restoring what was there before;
  - `FlushFeatureCacheTask` flushes Pennant's cache both ways.

  They're registered in the kit's multitenancy defaults. `composer test:tenant-tasks` covers them, including that a TenantAware job with no tenant fails loudly.

## v0.5.0

### Upgrading

- **`SurfaceContext`:** the barrel's type export for a surface's tone and shape (`Surface` from `Surface/surface`) is now `SurfaceContext`. Exporting it as `Surface` as well as the `<Surface>` component was a duplicate identifier (TS2300) under vue-tsc. Change `import type { Surface } from '@kit/ui'` to `import type { SurfaceContext } from '@kit/ui'`. `provideSurface`/`useSurface` and `Surface/surface` are unchanged.
- Run `kit:update plan|apply` for `core` (index.ts, Layout/Collapsible.vue, Surface/Surface.vue, contract.ts).
- **Surface clips by default** (`clip`, default `true`, is `overflow-hidden`). If something inside a Surface must overflow it or stick (a sticky header, an absolutely positioned popover), pass `:clip="false"`.
- **session-ui splits into session-ui (the sign-in) and workspace-ui (the workspace pages).** Re-pinned: `session-ui` `sha256:c0730ecd…9e0d` → `sha256:cc31f07b…ae1f`, `notes` `sha256:1d5fe0eb…9370` → `sha256:d373d438…f1b2` (it now requires workspace-ui); new `workspace-ui` `sha256:e5f861f9…6950`. No file's bytes change and nothing is deleted: 22 files change owner, from session-ui to workspace-ui. After `composer update`, and before any of the steps below, the app keeps its workspace pages on: workspace-ui is carried while session-ui's installed lineage still owns them. Move them over with these runs, in this order. Each `plan` prints the `apply` command to run (with its `--expected-plan`, `--exclusive-checkout` and `--intent`), and each result's `next` names the following run:
  1. `php artisan kit:update plan --lineage=session-ui`, then its `apply`. session-ui releases the 22 workspace pages (each file's state is `release`; none is written or deleted) and goes to an interim version. This is also the update that makes it own only its three welcome-step folders under `pages/Welcome`, not the whole folder.
  2. `php artisan kit:update plan --lineage=workspace-ui`, then its `apply`. workspace-ui is installed at exactly the released bytes: it claims the 22 files and writes nothing.
  3. `php artisan kit:update plan --lineage=workspace-ui` again, then its `apply`: workspace-ui goes to its target (nothing to write).
  4. `php artisan kit:update plan --lineage=session-ui` again, then its `apply`: session-ui finishes.
  5. If the app has notes: `php artisan kit:update plan --lineage=notes`, then its `apply`. It requires workspace-ui, so it runs after step 2.
  6. If `config/kit.php` sets `kit.features`, add `'workspace-ui'` after `'session-ui'` (the app works without it, as workspace-ui is carried once its lineage is installed).

  If you have edited one of the moved pages (under `pages/Workspace/` or `pages/Provision/`), step 1 writes nothing and prints the diff from the installed file to yours: put your changes aside, restore the installed bytes, run the steps, then reapply your changes. Needs tey/mod with removals (main, 0.11), as the shell split did.
- Nothing else changes unless you set `kit.home`: the kit's home stays at `/`.

### Added

- **Surface `clip` and `translucent`** ([docs/surface.md](docs/surface.md)). `clip` (default `true`) is `overflow-hidden`; set it `false` for a sticky child. `translucent` is an 80% fill with a backdrop blur, solid without `backdrop-filter` support and under `prefers-contrast: more` or `prefers-reduced-transparency`, and unblurred under `prefers-reduced-motion`. Surface now clips by default: a host relying on a Surface's content overflowing it (a popover inside, a sticky child) passes `:clip="false"`.
- **CI type-checks the core components with vue-tsc** (`bin/typecheck-components.sh`, versions pinned in `typecheck/package.json`). The host's shadcn-vue components are typed `any` there (`typecheck/shims.d.ts`), so the check covers the kit's own code, not its use of them.
- **Auth-only session-ui.** A host can adopt only the sign-in: `kit:add session-ui` brings `Auth/Login`, `Auth/ForgotPassword`, `Auth/ResetPassword`, `Auth/TwoFactor`, `Auth/VerifyEmail` and `Auth/Invitation/Show`, the welcome steps and the routes around them, and none of the workspace pages. Without workspace-ui the kit serves nothing at `kit.home`, and Fortify's `home` (where sign-in lands) defaults to `kit.home`, the app's own page; an accepted invitation and the last welcome step land there too. `composer test:auth-only` and `composer test:host-boot` cover it.
- **`workspace-ui`**, a new feature requiring session-ui: the kit's home, the dashboard and its widgets, search, the settings and account landing pages, Settings › People, the account pages under `/me`, the placeholders, the error page, `Workspace/Index` and `Provision/NoWorkspace`, moved from session-ui byte for byte. Its routes keep their names and `kit.routes.session-ui` options, and its classes keep their `SessionUi` names. `composer test:workspace-ui` covers the split and the move.
- **`kit.home` (`KIT_HOME`):** where workspace-ui serves the kit's home, `/` by default. An app with its own public landing at `/` sets it elsewhere (`/app`); the kit's home and the breadcrumbs' root move there, and the app's `/` is untouched.

### Fixed

- **vue-tsc failed inside the kit's core components** (TS2300 in `index.ts`; TS2769 and TS2322 in `Layout/Collapsible.vue`). Collapsible's `open` model is now `defineModel<boolean | undefined>('open')`: bound, the host's value wins; unbound, it starts from `defaultOpen`, and nothing is emitted until the user toggles (it used to write the model while setting up).
- **An auth-only app has no links to workspace pages.** Without workspace-ui, `/me/workspaces` (and the old `/workspaces`) redirects to `kit.home` instead of rendering a chooser page the app does not have; Concierge's `no_workspace_url` defaults to `kit.home` (an app's own `config/concierge.php` decides for itself); and the shared shell's home, switcher, product, account and "All workspaces" links point at `kit.home`, with no "Account settings" item. The workspace guard's and leave-workspace redirects use the same `WorkspaceUrl::chooser()`. With workspace-ui nothing changes. `composer test:auth-only` and `composer test:host-boot` cover it.
- **session-ui no longer owns a host's landing page.** It owned all of `resources/js/pages/Welcome`, so an app whose landing lives at `pages/Welcome/Page.vue` (with `Partials/`) collided with the kit there. It now owns only `Welcome/Timezone`, `Welcome/Photo` and `Welcome/WorkspaceTimezone`. `composer test:host-boot` covers the ownership and `kit.home`.

## v0.4.33

### Added

- **Direct-to-bucket uploads** (`Tey\Kit\Media`, [docs/media.md](docs/media.md)): `RequestUpload` reserves a pending upload from a declared type, size and SHA-256 and returns a presigned PUT that binds them (or a multipart `POST` ticket when the disk cannot presign); `ConfirmUpload` checks the object by size and its header bytes (a hash on a local disk), and `AttachUpload` makes it a Media item over the existing key with no byte copy. Mutation replay, dedupe by SHA-256 within a scope. `KeyPathGenerator` and `KeptFileRemover`: deleting a Media item over a key never deletes the object. A library, not a catalog feature, so no re-pin. `composer test:media-uploads` covers it.

## v0.4.32

### Upgrading

- Run `kit:update plan|apply` for `session-ui` again (`sha256:f2cc2fd1…3670` → `sha256:cd013c29…abae`): it adds `Auth/ForgotPassword` and `Auth/ResetPassword`, and the sign-in page links to them.
- **Password reset is on:** the kit's fortify defaults now include `Features::resetPasswords()`. The host needs Laravel's `password_reset_tokens` table and mail that can send the reset notification. An app that publishes its own `config/fortify.php` keeps its own feature list.
- Run `kit:update plan|apply` for `core` (Button, FormActions, FormCard, ActionBar, ActionMenuItems, InputCheckbox; new `Surface/Surface.vue`, `Form/formSubmit.ts` and `Action/menuSelect.ts`) and `session-ui` (its form buttons now say `type="submit"`).
- **Behaviour change: a kit `Button` is `type="button"` by default.** It's a submit only inside Inertia's `<Form>` or a FormCard, or when you pass `type="submit"`. Give any of your own kit Buttons that submit a plain `<form>` (or a form outside FormCard and `<Form>`) an explicit `type="submit"`. A toolbar or menu Button inside a form no longer submits it by accident.
- Run `kit:update plan|apply` for `workspaces` (re-pinned `sha256:8aa53c04…717f` → `sha256:9d17553b…b75f`): it now requires `tey/concierge` ^0.8.3. Run `composer update tey/concierge`.
- Run `kit:update plan|apply` for `core` (re-pinned `sha256:4e8ab9c4…960a` → `sha256:519f5f64…afb0`): ActionBar, FloatingToolbar, WorkbenchStage, `index.ts` and `contract.ts` change; new `Action/actionFit.ts`, `Layout/toolbarAnchor.ts`, `Layout/toolbarAction.ts`, `Layout/Collapsible.vue` and `Workbench/workbenchStage.ts`.
- ActionBar's root is now a wrapper `div` carrying `data-action-bar` (around the Toolbar), and it no longer uses `sm:`/`max-sm:` classes to compact. A host stylesheet or test that targeted the old structure needs updating.

### Added

- **Forgot your password?** Kit pages for Fortify's password reset: `Auth/ForgotPassword` asks for the emailed link, and `Auth/ResetPassword` chooses the new password with the rules shown, under the same policy and breach message (`Fortify\ResetPassword`). The sign-in page links to it. With Concierge's reset-verifies rule, this is also how the first owner from `concierge:owners` sets a password and lands verified. `composer test:onboarding` covers it.
- **`<Collapsible>`** (`Kit/Layout/Collapsible.vue`, [docs/collapsible.md](docs/collapsible.md)): a disclosure section for inspector sections. Its toggle is a real `<button>` with `aria-expanded` and `aria-controls` naming the content region, the content is hidden while closed, it has `v-model:open` (else `defaultOpen`), a `title` prop or `summary` slot, an `actions` slot and `level`, and its transition is off under reduced motion. `CollapsibleProps` is in the contract.
- **FloatingToolbar client actions:** `items` (`ToolbarAction`: `key`, `label`, optional `icon`, `disabled`, `reason`; no URL) handed to the host's `onAction` (`@action`) by the toolbar's own handler (`runToolbarAction`). Server descriptors through a slotted ActionBar work as before.
- **FloatingToolbar `mode="stage"` and `mode="docked"`** inside a Workbench: `stage` floats over the bounding box of the selected stage elements (`wb.elements`, found by `data-workbench-element`), above them, flipping below and clamped inside the stage (`anchorToolbar`, `unionRect`); `docked` renders in the stage toolbar row. A `reposition()` is exposed.
- **The Workbench stage context:** WorkbenchStage provides `provideWorkbenchStage({ workbenchKey, viewport, toolbar })`; `useWorkbenchStage()` and `selectedRects()` are exported ([docs/workbench.md](docs/workbench.md#editing-toolbars-and-narrow-actions)).
- `fitActions`, `ToolbarAction`, `AnchorRect`, `ToolbarAnchor` and `WorkbenchStageContext` are exported from the barrel.
- **`<Surface>`:** a card-like container (padding, border, radius, `bg-card`/`text-card-foreground`) that provides its tone and shape to what's inside (`provideSurface`), so a kit Button or ActionBar on it blends in. Props: `tone` (default, inverse), `shape` (default, pill), `padding` (none, sm, md), `as`. Exported from the barrel; `SurfaceProps` is in the contract.
- **Button:**
  - `ghost` and `link` variants (the host button's own, so the host needs no new variant);
  - a `size` prop (default, sm, icon; the host button's sizes).
- **FormActions (and FormCard):** `dirtyLabel`, `errorsLabel` and `upToDateLabel` override the status lines, alongside `savedLabel`.

### Fixed

- **ActionBar didn't compact inside a Workbench at narrow widths.** It compacted on the viewport's `sm` breakpoint, so a narrow Workbench actions bar on a wide viewport (or a 390px one whose bar is narrower still) wrapped instead. It now measures its own width with a ResizeObserver and falls back to its main action and a ⌄ menu whenever its full layout doesn't fit (`fitActions`), for the pill and the default surfaces alike.
- `composer test:js` (`tests/js/workbench-editor-gaps.test.mjs`) covers each item: the pure fit, anchor and action logic, and the components' sources. There's no browser test.
- **A menu action chosen from ActionBar's ⌄ menu reached nothing.** `ActionMenuItems` emitted the action on a timer after the menu closed, but the menu had already unmounted it, so Vue dropped the emit: every non-dialog, non-document menu action (click or Enter) was lost. The rows now call an `onAction` handler captured when the row is chosen; ActionBar passes its own, which stays mounted. A host's `@action` on ActionMenuItems still works.
- Documented:
  - `warnOnLeave` false registers no leave guard at all (no router `before` listener, no `beforeunload`), so a host can own its own guard;
  - InputCheckbox requires an `id`.
- `composer test:js` (`tests/js/editor-primitives.test.mjs`) covers each item.

### Changed

- **Concierge verifies the invited address.** Concierge 0.8.3 verifies an unverified account whose email is the invited one inside the accept transaction, for member and tenant invitations, and shows such an invitation as ready to accept. The kit's own stopgap (`Workspaces\InvitedEmail`, v0.4.31) is removed. Opening an invitation no longer verifies on its own; accepting it does. `composer test:onboarding` still proves every kit invite path verifies.

## v0.4.31

### Upgrading

- Run `kit:update plan|apply` for `core` (`sha256:7c1ae722…8b43` → `sha256:4e8ab9c4…960a`), `shell` (`sha256:cf7ec863…ded3` → `sha256:8adcf2e2…2024`), `session-ui` (`sha256:30fb141d…8a8e` → `sha256:f2cc2fd1…3670`). It adds `Kit/Form/PasswordRules.vue`, `Kit/Feedback/PasskeyOffer.vue` and `passkeyOffer.ts`; `PasswordInput` gains `rules`; the invitation sign-up and change-password pages show the rules; and the shell layout renders the passkey offer.
- **New password policy:** `Password::defaults()` is now `Password::min(8)->uncompromised()` with no composition rules (NIST 800-63B), set by session-ui. Existing users aren't asked to change their password; the rule applies the next time a password is set. An app that sets its own `Password::defaults()` keeps it, and the rules under the field follow it.
- Passkeys after sign-up are optional: see `docs/onboarding.md` (Fortify's `passkeys` feature, laravel/passkeys' migration, and `PasskeyUser` on the User). Without them nothing changes.

### Added

- **One onboarding path, one email** (docs/onboarding.md): invitation email → invitation page → create the account → welcome → workspace, all on kit screens.
  - An invited sign-up sends exactly one email, the invitation. The account is created verified, so a host's `Registered` → `SendEmailVerificationNotification` sends nothing.
  - An unverified account whose email is the invited one is verified when it opens or accepts a member invitation, or accepts a workspace (tenant) invitation. This is a stopgap until Concierge does it upstream.
- **Password rules up front:** `<PasswordInput rules />` (`PasswordRules`) shows "At least 8 characters", ticked once met, and "Not found in a known data breach (checked when you submit)". The values come from `Password::defaults()`, shared as `kitPassword`.
- **A plain breach message:** "This password has appeared in a data breach, so it isn't safe. Pick another.", from `kit::validation.password.uncompromised`.
- **"Add a passkey for next time"** after an invited sign-up, on Fortify's passkey registration. It's dismissible and shown only where the app has passkeys.
- `composer test:onboarding` and `composer test:onboarding-js`, both in CI.

## v0.4.30

### Upgrading

- Run `kit:update plan|apply` for `core`: it adds `Kit/Feedback/StageNotice.vue` and `stageNotice.ts`.

### Added

- **`<StageNotice>`** (docs/stage-notice.md): an announcement laid over a stage or slide, for example "Live demo: <label>" on a projector.
  - It's positioned inside its container, sized in container-query units, and `pointer-events: none`; its content is the default slot.
  - It has Alert's tones (info, success, warning, danger; solid or pale) and a top, bottom or corner placement.
  - Its enter and leave transition only moves when motion is allowed.
  - It's exported from the kit barrel, with `StageNoticeProps` in the contract. `composer test:js` covers it.
## v0.4.29

### Upgrading

- Run `kit:update plan|apply` for `core`. `resources/css/kit.css` gains the default colour tokens, and core declares a `theme` host step. A host whose stylesheet already imports kit.css, or defines the tokens, sees no change: its theme overrides the defaults.

### Added

- **Default colour tokens in kit.css.** The kit's components are coloured with shadcn-vue's semantic tokens, so a host theme without them (a host without the Laravel starter kit's shadcn layer) rendered them uncoloured. kit.css now defines all 18 at the lowest precedence:
  - an `@theme default inline` mapping (`--color-primary: var(--primary)` and so on), which any host `@theme` replaces;
  - the starter kit's neutral light and dark values on `:where(:root)` and `:where(.dark)`, which any host `:root` or `.dark` overrides.
- **A `theme` host step (core: `resources/css/app.css`).** `kit:add` and `kit:update` plans check that the host's stylesheet imports kit.css or defines every token. If not, attention names the missing tokens and the import; it never blocks.
- `composer test:plan-steps` covers the step on a host fixture without the tokens, with kit.css, with a partial theme and with a full one. It also checks that kit.css maps every token with light and dark values, and that every semantic token a kit stub uses has a default.

## v0.4.28

### Upgrading

- Run `kit:update plan|apply` for `core` (re-pinned `sha256:8050a73e…65d3` → `sha256:f902dba8…a247`): it adds `Kit/Workbench/WorkbenchCollapsedBar.vue`, and `Workbench.vue` and `WorkbenchStage.vue` render it.

### Fixed

- **A collapsed Workbench pane keeps a way back.** Collapsing the footer (or the navigator or inspector) also hid its header, which held the only Expand toggle, leaving just a hairline resize handle. A collapsed pane now keeps a slim 2rem bar with its label and an Expand button. The button is in the tab order, with `aria-expanded="false"` and `aria-controls` naming the pane's region. It sits beside a side pane at xl and lg, or under the stage for the footer. Expanding goes through the panel's own `expand()`, which restores its remembered size, and ⌘[ / ⌘] work as before. `composer test:workbench-js` checks each region's bar, its wiring and its aria.

## v0.4.27

### Upgrading

- Run `kit:update plan|apply` for `core` (re-pinned `sha256:3aed4d27…db5f` → `sha256:8050a73e…65d3`): the `Kit/Workbench/` files take the four fixes below, and `@kit/ui` exports `InspectorScope`.
- An app that reset the Workbench selection itself on each visit, or added its own document Esc listener, can drop that workaround.

### Fixed

- **Esc after a stage click.** A click on a plain stage element left focus on `<body>`, so the Workbench never saw the Esc. The document listener now handles Esc when focus is on `<body>` or inside the Workbench. It never acts from a field that takes typing, nor while another dialog or a menu is open.
- **Item and element inspectors no longer collide.** `defineInspector(type, component, { for: 'elements' | 'items' | 'any' })`: element selections consider only `elements` and `any` inspectors, item selections only `items` and `any`, so a slide layout and a block type of the same name each get their own. `any` stays the default.
- **No duplicate save status.** `<Workbench save-status="none">` renders no kit status region or conflict alert, for an app whose own form bar in `#actions` announces the save state. `wb.saveState` stays readable, and `kit` stays the default.
- **The selection doesn't outlive an Inertia visit.** The per-key store outlives a visit, so arriving at another item by back or a link kept stale elements. Each Workbench mount, and every change of the server's `current` prop, now selects `current` again and clears the stage elements. Pane prefs and zoom stay per key.
- `composer test:workbench-js` covers each fix.

## v0.4.26

### Upgrading

- Run `kit:update plan|apply` for `core` (re-pinned `sha256:38d62d72…7573` → `sha256:3aed4d27…db5f`): the `Kit/Workbench/` files gain stage element selection, and `@kit/ui` exports `WorkbenchElement`.

### Added

- **Workbench stage elements** (docs/workbench.md): the stage can select elements inside the current item (blocks on a slide), and they pick the inspector, so the inspector follows the stage's selection and not only the navigator's.
  - `wb.selectElement(id, type, mode | event)`, with ⌘, Ctrl or Shift to multi-select; `wb.selectElements([{ id, type }])`; `wb.clearElements()`; and a read-only `wb.elements`.
  - Elements aren't pruned by `items`, and they're cleared when the current item changes.
  - **Inspector resolution:** selected elements decide first, by element type (one type → that inspector; mixed types → a common inspector or `@fallback`). Otherwise the item selection decides, as before, and with neither it's `@document`.
  - **Inspector props:** inspectors now receive `{ element, elements, ids, items, types, current }`. The existing props are unchanged.
  - **Esc** closes the drawer, otherwise clears the elements, otherwise clears the item selection (not while typing). F6 is unchanged.
  - `composer test:workbench-js` covers it.

## v0.4.25

### Fixed

- **No Mod warning on every boot under another layout.** Under a layout other than `laravel`, Mod logged `Scaffold [tey/kit] makes a starter-policy, which the … layout doesn't have, so mod:tey/kit is disabled.` each time it resolved commands, because the kit registered its legacy v0.1 `kit:foundation` scaffold anyway. The kit now registers that scaffold only under `laravel`, or when `kit.scaffold_features` is configured. Otherwise a stand-in `kit:foundation` refuses with the same message as before and writes nothing. Hosts don't need a fake `starter-policy` generator. No stub changed, so there is nothing to re-pin. `composer test:layout` now checks that boot and command resolution log nothing under both layouts.

## v0.4.24

### Upgrading

- Run `kit:update plan|apply` for `core` (re-pinned `sha256:30386b0a…ee06` → `sha256:38d62d72…7573`) and `notes` (`sha256:640b093e…53d2` → `sha256:1d5fe0eb…9370`).
  - core: `Kit/Form/InputSelect.vue` and `inputSelect.ts` keep only the custom properties of a caller's `style`, and `InputSelectProps` gains `popoverClass`.
  - core adds `Kit/utils.ts` (the kit's own `cn`, which BlockStack and Toolbar import instead of `@/lib/utils`) and `Kit/types.ts`.
  - `Kit/types.ts` holds the two Inertia types the kit uses (`Method`, and a minimal `InfiniteScrollRef`). splitState, useScrollList and the Workbench import them from there instead of `@inertiajs/core`. The notes composer's form transform is generic over Inertia's own form-data type, so it names none.
- **The host needs the UI primitives core imports.** `kit:add`, `kit:update plan` and `kit:adopt plan` now block without them and print the command, for example `npx shadcn-vue@latest add button checkbox dropdown-menu input label sheet spinner`. An app built from the Laravel starter kit already has them.
- core's npm requirements now name `@inertiajs/vue3` (not `@inertiajs/core`), `clsx` and `tailwind-merge`. If your `package.json` declares `@inertiajs/core` beside `@inertiajs/vue3`, remove it (the plan points it out).
- A caller that styled an InputSelect with ordinary properties through `style` should move them to `popoverClass` (for the list) or `class` (for the field). `--*` custom properties still pass through.

### Changed

- **InputSelect forwards only custom properties.** It forwarded a caller's whole `style` to its popover wrapper, the one inline-style exemption left after v0.4.23. It now keeps only the `--*` custom properties, from a string, an object or an array (the new `customProperties()` in `inputSelect.ts`), and sets them on the field's wrapper and on the portaled list, so a caller can theme the list through variables. The new `popoverClass` prop styles the list otherwise. The style-conventions check in `composer test:stubs` now has no exemptions: a caller's style may only reach a stub through `customProperties(...)`. `composer test:input-select` checks that a caller's `--x` is kept and `color: red` is dropped.

### Fixed

- **`kit:add core` no longer previews clean on a host without shadcn-vue's primitives.** core imports `button`, `checkbox`, `dropdown-menu`, `input`, `label`, `sheet` and `spinner/Spinner.vue` from `@/components/ui`, but declared only `spinner`, and nothing checked `host_ui`. So such a host got a clean preview, then 17 vue-tsc errors and a broken build.
  - core now declares every primitive, and the library check fails when a stub imports one its feature doesn't declare.
  - Each missing primitive (`<name>/index.ts`, or the declared file) is a blocking `host_ui` step with the exact command, in kit:add and in update and adopt plans (from the primitives the kit's files import).
  - Each primitive's outcome is bound into the plan identity and reported under `host_ui`.
- **No dependency on the host's `@/lib/utils`.** The kit ships its own `cn` (clsx, then tailwind-merge) at `resources/js/components/Kit/utils.ts`.
- **No second copy of `@inertiajs/core`.** `@inertiajs/vue3` pins `@inertiajs/core` exactly, so a host told to add `@inertiajs/core ^3.0` could install a newer copy beside vue3's own, which broke PageProps typing. core now requires `@inertiajs/vue3 ^3.0` instead, and no stub imports `@inertiajs/core`: it would be an undeclared import, which standards' js-imports rule flags and pnpm can't resolve. A declared `@inertiajs/core` at another version than vue3 pins, or two installed copies, raises attention with the fix (an exact match, like the starter's, is one copy and passes). The library check fails on any `@inertiajs/core` import in a stub.
- `composer test:plan-steps` and `composer test:library` cover all of this.

## v0.4.23

### Upgrading

- Run `kit:update plan|apply` for `core` (re-pinned `sha256:0e1405b6…593b` → `sha256:30386b0a…ee06`), `shell` (`sha256:03039592…65da` → `sha256:cf7ec863…ded3`) and `session-ui` (`sha256:76d9be3d…be1f` → `sha256:30fb141d…a8e`): `Kit/Feedback/Toaster.vue`, `Kit/Form/FormActions.vue`, `Workspace/Layout.vue` and `Workspace/Dashboard/Page.vue` set their geometry and colour through custom properties.

### Changed

- **No inline property styles in kit stubs.** The anchored toast's position, the upload progress bar's width, the dashboard meter's width and the environment edge's colour were set with inline `style` properties. Each binding now sets only a custom property (`--kit-toast-top`, `--kit-toast-left`, `--kit-form-progress`, `--kit-meter`, `--kit-environment`), and a utility class reads it (`top-(--kit-toast-top)`, `w-(--kit-form-progress)`, `bg-(--kit-environment)`). What renders is the same. `composer test:stubs` now also fails on any `style=` or `:style` in a kit stub that sets anything but `--*` custom properties. InputSelect's forwarding of the caller's own `style` is the one exception.

## v0.4.22

### Fixed

- **The kit boots under any tey/mod layout.** `KitServiceProvider::boot()` threw `Blueprint requires the unmodified laravel layout.` on every request when `mod.layout` wasn't `laravel`, so a host with its own layout (a layout extending `modules`, say) couldn't boot with the kit at all. Kit-owned files always use their canonical paths, never the host's layout, so the boot guard is gone. Only the legacy v0.1 `kit:foundation` scaffold still refuses another layout, when it is run, with a message that says kit features work under any layout. No stub changed, so there is nothing to re-pin. The new `composer test:layout` runs `kit:install`, `kit:add core`, `kit:status`, `kit:update plan` and `kit:adopt plan` under a layout extending `modules` (with an `app/UI` mount), and checks the files and the lineage identity match a `laravel` host. `docs/catalog.md` says which paths kit files use.

## v0.4.21

### Upgrading

- Run `kit:update plan|apply` for `core` (re-pinned `sha256:c3a4a8af…d8dd` → `sha256:0e1405b6…593b`): `Kit/Form/TimezoneSelect.vue` is now an InputSelect, and `TimezoneSelectProps` gains `autofocus`.
- Run `kit:update plan|apply` for `settings` (re-pinned `sha256:d3afc44b…a193` → `sha256:fb83eb1d…f1e`): it adds the migration `0001_01_02_000402_adopt_display_name_as_workspace_name.php`.
- An app that overrode `Settings\Operations\WorkspaceProfile` to read and rename the workspace's own name can drop that override and its binding: the kit now does the same.
- A workspace's General display name now becomes its workspace name: `php artisan migrate` runs the settings migration `adopt_display_name_as_workspace_name`, which copies a non-empty `display_name` that differs from `workspaces.name` into it, once, and moves `settings_version`. Empty or equal values are left alone, and a rerun does nothing.

### Fixed

- **One workspace name.** General read and saved a `display_name` setting, while the shell and its workspace switcher showed the workspace's own name, so the two could disagree. General now reads the workspace's name and renames the workspace inside the same version-checked transaction (row lock, `settings_version`, intent replay, `stale_settings`). `display_name` stays as a compatibility mirror, and the settings cache is republished after a rollback. The save redirects, and the `shell` share is computed per request, so the next page's switcher shows the new name. `composer test:permissions-http` covers the rename, a newer rename surviving a replay, a stale rename, and a stale mirror.
- **Searchable timezone picker.** `TimezoneSelect` was on the deprecated Reka `Select`, with no search over about 400 zones. It now renders the searchable InputSelect, with the current zone first, then the browser's zone, then the rest A to Z. It is used on General and the two welcome timezone steps. `composer test:stubs` now also runs a conventions check that fails on a native `<select>` or a timezone on the deprecated `Select` in any kit stub.

## v0.4.20

### Upgrading

- Run `kit:update plan|apply` for `core` (re-pinned `sha256:fbca3794…c3f4` → `sha256:c3a4a8af…d8dd`): it adds `Kit/Workbench/` and the Toaster's `kit:toast:show` listener. session-ui and mcp change in `src` only.

### Added

- **Workbench** (docs/workbench.md): `<Workbench workbench-key>`, the kit's multi-pane editing surface for a sequence of items with a live preview.
  - **Regions:** `navigator`, `stage` (with an optional sticky `toolbar`), an optional resizable and collapsible `footer`, `inspector`, and an actions bar on StickyBar.
  - **Layout per width:** three resizable, collapsible columns from xl; navigator and stage with an inspector drawer at lg; tabs below lg (the footer's tab only when provided).
  - **Remembered layout:** pane sizes, collapsed panes, zoom and the phone tab, per person and key.
  - **`useWorkbench(key)`:** single and multi-select with the current item and next/prev; dirty and save state; `onRecalculate` with a stale guard; `defineInspector` (selection-driven: `@document`, per type, a common inspector for mixed types, `@fallback`); optimistic reorder through the app's action with a version token, rolled back with a toast on a conflict; stage zoom and fit.
  - **Keyboard:** ↑/↓ and j/k, Alt+↑/↓, ⌘[ / ⌘], `/`, Esc, F6, ⌘+ / ⌘- / ⌘0, with ARIA landmarks.
  - **Server:**
    - `WorkbenchViewModel`, with `WorkbenchItem`, `WorkbenchInspector` and `WorkbenchLayout` data.
    - session-ui's `PUT /me/workbenches/{key}`: versioned, with 409 `stale_write`, kept in `kit_user_state`, so no migration.
    - mcp's optional, read-only `WorkbenchReadTool` base.
  - **Checks:** `composer test:workbench` and `composer test:workbench-js`, both in CI.
- **`kit:toast:show`:** the Toaster renders a toast sent by a kit component that acts without a page visit. Pages still never toast.

## v0.4.19

### Upgrading

- Run `kit:update plan|apply` for `core` (re-pinned `sha256:d35bf35a…1248` → `sha256:fbca3794…c3f4`): `Kit/Feedback/Toaster.vue` and `toastPlacement.ts` deduplicate by toast id.

### Fixed

- **A toast on a full page load shows once.** On a non-Inertia redirect that carries a flash (an OAuth return, say), the Toaster showed the flash on mount and again from the router's first `flash` event, because that event carries an equal but different object and the check was identity-only. Each flashed toast now carries a unique `id` (a ULID, kept across its own re-flashes), and the Toaster shows each id once, remembering a few recent ones. It doesn't compare content, so two identical saves in a row still both toast. A toast without an id falls back to the identity check. `composer test:toast` and `composer test:js` cover it.

## v0.4.18

### Upgrading

- **Warning and error toasts now stay until dismissed.** They used to close after 4 seconds (8 with an action). To keep the old timing, set `kit.toasts.durations` to `['success' => 4000, 'info' => 4000, 'warning' => 4000, 'error' => 4000]` in `config/kit.php`.
- Run `kit:update plan|apply` for `core` (re-pinned `sha256:f19d1c3a…9e8f` → `sha256:d35bf35a…1248`): `Kit/Feedback/Toaster.vue` and `toastPlacement.ts` gain the duration and away handling.

### Added

- **Toast durations per type:** `kit.toasts.durations` maps each type to milliseconds, or `null` to stay until dismissed. The server resolves it at flash time and sends it as `duration`. Defaults: success and info 4000, warning and error `null`. A timed toast with an action stays at least 8000. An unusable value falls back to the type's default.
- **Away rule:** a timed toast shown while the tab is hidden or the window is unfocused starts its timer only once the window is visible and focused again. Persistent toasts are unaffected.
- `composer test:toast` covers config resolution per type and the action rule; `composer test:js` covers the away logic.

## v0.4.17

### Fixed

- **Saving workspace settings confirms with a toast.** `SettingsController::update` flashed `status`, which nothing renders, so saving General gave no feedback. It now flashes `Toast::success('Workspace settings saved.')->from('save')`, which pulses the Save button. JSON responses are unchanged. `composer test:library` covers it.
- **Revoking an invitation confirms with a toast.** `PeopleInvitationController::destroy` redirected back with no feedback. It now flashes a plain `Toast::success('Invitation revoked.')`, with no `from`, since the row it came from is gone. JSON responses are unchanged.

## v0.4.16

### Fixed

- **Expected refusals are no longer reported.** Core already answered a `RuntimeException` whose message is a registered error code with that code's status, but the handler still reported it, so a refusal such as `bench_unavailable` (404) showed in error trackers as unhandled. A code registered with a status below 500 is now never reported. An unregistered message, or a code registered as 5xx, still is. `composer test:host-boot` covers it, and CI now runs that check.

## v0.4.15

### Upgrading

- Run `kit:update plan|apply` for `shell` (re-pinned `sha256:73daee1d…3df9` → `sha256:03039592…65da`): `Workspace/Layout.vue` and `Partials/ShellDrawer.vue` gain the `drawer-nav` slot.

### Added

- **Shell `drawer-nav` slot:** `<Layout>` forwards it into the phone drawer, which renders it in place of the kit's pages (props `navigation` and `label`, as for `nav`). An app that uses `nav` can keep a page list in the drawer by passing `drawer-nav` too. Without it, nothing changes: the kit's pages, or none when `nav` is used. `composer test:shell` checks both cases.
- **Workspace-owned model concerns (workspaces).**
  - `Concerns\BelongsToWorkspace` scopes every query to the current workspace, and fails closed with `workspace_required` outside one. A new row takes the current workspace. Saving, moving or deleting another workspace's row throws `workspace_mismatch`.
  - `Concerns\GuardsStaleWrites` adds `updateIfCurrent($expected, $attributes)`: one conditional update on `lock_version` that bumps it, and throws `stale_write` on an old version without writing anything.
  - `stale_write` is registered as a 409 and as an MCP refusal code.
  - See `docs/models.md`. Covered by `composer test:workspace-models`.
  - No stub changed, so there is nothing to re-pin.

## v0.4.14

### Upgrading

- Run `kit:update plan|apply` for `shell` (re-pinned `sha256:e39f0c88…aa00` → `sha256:73daee1d…3df9`): `Workspace/Layout.vue` and `Partials/ShellDrawer.vue` gain the `nav` slot.

### Added

- **Shell `nav` slot:** `<Layout>` takes a `nav` slot (props `navigation` and `label`) that replaces PrimaryNav at every width, rendered once, and the drawer then lists no pages. An app with its own module switcher can stop keeping its own `Layout.vue` (then `kit:update claim` it back). This is not the existing `bar` slot, which holds compact controls beside the nav. `composer test:shell` checks the stub.

### Fixed

- **`kit:update keep` reports a pending upstream change on the first plan.** Keep recorded the kit's current bytes as already seen, so a change that landed before the keep never showed: a `Layout.vue` kept since adoption planned `held: []` after the v0.4.10 search mount. Keep now records what the host last saw: the release a kept-since-adoption edit was made against, or an owned file's installed bytes. The next plan lists the change under `held` (with the stub to diff and the claim command), once. `composer test:adopt-in-place` covers it.
## v0.4.13

### Fixed

- **Global search ignores case on PostgreSQL.** The people provider matched with `like`, which PostgreSQL treats as case-sensitive, so "view" missed "Viewer" there (SQLite hid it). The new `SearchQuery::matches($builder, $columns)` ORs the columns through Laravel's case-insensitive `whereLike` (`ilike` on PostgreSQL), and `PeopleSearch` uses it. `docs/search.md` now tells providers to use it. No stub changed, so there is nothing to re-pin.

## v0.4.12

### Added

- **`kit:update keep <path>` and `kit:update claim <path>`:** a file the app keeps no longer blocks the lineage's updates. Before, a file kept since `kit:adopt` (an app's own `Layout.vue`) had no original in the lineage, so every later re-pin that changed it was a blocked conflict.
  - `keep` records the file as host-kept (`held` in the lineage record), releasing it if the lineage owned it. Later updates skip it and still apply the rest (new partials are written). Each plan lists, under `held`, an attention line naming what the kit changed upstream and the stub to diff against.
  - `claim` records the file's current bytes as the lineage's original, so later updates replace it while it's unchanged and conflict once it's edited.
  - Both are a reviewed plan, then an apply that writes no file.
  - `--lineage` is optional when only one adopted feature delivers the path.
  - `composer test:adopt-in-place` covers a kept file, keeping an owned edit, a re-pin that adds a partial, the attention, and claiming back. The lineage-record format is in `docs/catalog.md`.

## v0.4.11

### Upgrading

- After upgrading tey/mod, run `php artisan kit:update refresh-executor` once. An app with an explicit `kit.features` list gets each newly adopted feature added to it.

### Fixed

- **`kit:adopt` switches the feature on, as `kit:add` now does:** with an explicit `kit.features` list in `config/kit.php` (which overrides the lineages), an adopted feature stayed off. Both commands now add each adopted feature to that list, in canonical order. They edit only a literal list of quoted ids, verify by reading the file back, and undo otherwise; a computed list is left alone and named as attention. With `kit.features` null, nothing changes: the lineage switches the feature on. `composer test:install` and `test:adopt-in-place` cover it.
- **A stale `config/kit-executor.json` is named, not opaque:** after a tey/mod upgrade, every plan failed with "Executor provenance input must match the currently verified runtime". It now stops once with `executor_stale`, naming the file, the recorded and the running tey/mod, and the fix. The new `php artisan kit:update refresh-executor` rewrites only that file, and only when it holds a recorded runtime. `composer test:install` covers it.

## v0.4.10

### Upgrading

- Run `kit:update plan|apply` for `notes` (re-pinned `sha256:f174d87e…167a` → `sha256:640b093e…53d2`): the composer and the card editor are now Inertia `<Form>`s ending in `FormActions`.
- Run `kit:update plan|apply` for `core`, `shell` and `session-ui` (re-pinned). They add:
  - core: `Kit/Layout/StickyBar.vue`, `Kit/Layout/PageEnd.vue`, `Kit/Search/SearchBox.vue` and `Kit/Search/search.ts`, and update `index.ts` and `contract.ts`;
  - shell: `Workspace/Partials/GlobalSearch.vue`, and update `Workspace/Layout.vue`;
  - session-ui: `Workspace/Search/Page.vue`.
- Regenerate TypeScript types afterwards: `ShellData` gains `search`, and there are new `SearchViewModel` and `SearchResult` types.
- Global search is off until you switch on `workspace.search` in `kit.capabilities`. Until then nothing changes for anyone.

### Added

- **Global search (session-ui, opt-in):**
  - `Registry::searchProvider($key, $class, $ability, $label, $order)` registers a provider. Each one returns typed `SearchResult`s for the query in the current workspace, and is asked only for a viewer who holds its ability (through `Access`).
  - A provider that throws, or returns anything else, is skipped and logged without its message or the term. The others still answer, marked `partial`.
  - Surfaces: a results page at `/@{workspace}/search`, and a header field (`GlobalSearch`, ⌘K, Ctrl+K or `/`) with a live palette, in a sheet below `lg`.
  - A read-only MCP `workspace_search` tool returns the same results for the same person, with the new `search.read` scope.
  - Each person has a shared limit, `kit.search.per_minute` (30 by default): a 429 on the page and palette, `rate_limited` over MCP.
  - The kit ships one provider, `kit.people`: the workspace's members.
  - See `docs/search.md`. Covered by `composer test:search` and `test:search-js`.
- **StickyBar (core):** a full-width bar pinned to its container's foot until the end of the content. While pinned it registers with `useStickyBars`, so the Toaster and BulkBar stay clear of it. It is the page-controls sibling of FloatingToolbar, which stays the place for page actions.
- **PageEnd (core):** the end of a long page: Back to top, an optional jump list of sections, and `pagination` and `actions` slots. It shows only past one and a half screens, and hides under a pinned form bar.
### Fixed

- **Notes forms follow the page-form standard:** the composer and the card's editor were `useForm` with a raw `<form>`, so a host's form standard (every page form is Inertia's `<Form>` ending in `FormCard` or `FormActions`) failed. Both are now uncontrolled `<Form>`s with named controls and `FormActions`. The composer's files and intent key join the request through the form's `transform`, so a fresh intent key after a save doesn't read as an unsaved edit, and the reset composer is clean again (`set-defaults-on-success`). Proven in the starter with its form tests and a browser spec.

## v0.4.9

### Upgrading

- `notes` is a new opt-in feature: `php artisan kit:add notes`, then `migrate` and `kit:permissions:sync`. It creates `kit_notes` and `kit_note_intents` and never touches a `notes` or `app_notes` table you already have. To copy those, run `php artisan kit:notes:import --from=<table>` (see `docs/notes.md`).
- Re-pinned: base `sha256:9e6ee91d…cc75cf` → `sha256:c513b68d…f079` (`blueprint.json` names the notes migration block). New pin: `notes` `sha256:f174d87e…167a`. No other feature's pin moves.

### Added

- **Notes (`notes`):**
  - Workspace notes with an author, a colour, a pin, an optional subject and medialibrary attachments, and a stale-write guard and intent replay.
  - Three abilities: `notes.read`, `notes.write`, and `notes.moderate` for changing other people's notes. Moderation is its own permission, never implied by writing; the owner always has it.
  - One principal-first operation (`WorkspaceNotes`), used by the wall page (composer, colour filter, a ScrollList of cards with edit, pin and delete with a confirm, and a save toast), the `notes.recent` dashboard widget, and four MCP capability tools (`notes_list`, `notes_read`, `notes_write`, `notes_delete`).
  - Extension points: `Registry::noteSubject()` (notes about an app's records; visibility follows the record) and `Registry::noteComposer()` (app-side composer options and a record search).
  - `kit:notes:import --from=<table>` copies a legacy notes table idempotently, reports what it skipped, and never changes the source.
  - `composer test:notes` covers it. See `docs/notes.md`.
- **`legacy_table` host step:** a feature can name a table an earlier release or the app kept its data in. When the table exists, `kit:add` and `kit:adopt` show it as attention that doesn't block, with the step's `why` (the notes import). `kit:adopt <feature> plan` now prints a feature's unmet host steps as attention too.

## v0.4.8

### Upgrading

- Run `kit:update plan|apply` for `session-ui` (re-pinned `sha256:59b0fc72…74c1` → `sha256:20c52d96…69f8`): it adds `resources/js/pages/Workspace/Dashboard/Partials/` and updates the dashboard page. Regenerate TypeScript types afterwards.
- The dashboard now shows the kit's three widgets (You, Recent activity, People). To keep fewer, set `kit.dashboard.widgets` in `config/kit.php` (for example `['you']`, or `[]` for none).
- Run `kit:update plan|apply` for `core` (re-pinned): it adds `Kit/Table/IndexToolbar.vue`, `Kit/Table/BulkBar.vue` and `Kit/Table/selection.ts`, and changes `DataTable.vue`, `index.ts` and `contract.ts`.
- **An app that overrode the dashboard controller to inject its own widgets** (noted after the release): from this version `DashboardController` renders the kit's Registry widgets itself and returns `toResponse()`, so an override that added its own widget props, or wrapped the response, no longer works. Register the app's widgets with `Registry::widget()` instead, or set `kit.dashboard.widgets` to `[]` to drop the kit's own. See [docs/dashboard.md](docs/dashboard.md#upgrading-an-app-with-its-own-dashboard-widgets).

### Added

- **Dashboard widgets (session-ui):** `Registry::widget($key, $class, $order, $ability)` adds a card to the dashboard, and `Registry::widgets()` lists them in order. A widget extends `Dashboard\Widget`, a typed ViewModel with a frame (`title`, `component`, `span`, `state`, `empty`, `error`, `actions`) and its own props. Each widget is gated by its ability through `Access` (so its capability, entitlement and permission apply), and one that throws becomes an error card while the dashboard still answers 200. `DashboardViewModel` gains `widgets`. The kit ships `kit.you`, `kit.activity` (behind `members.manage`) and `kit.people` (a ScrollList). The page renders them in a responsive, span-aware grid (`WidgetGrid`, `WidgetCard`), and an app's widget body lives in `resources/js/widgets/`. With mcp adopted, the read-only `workspace_dashboard` tool returns the same frames, and session-ui declares the narrow token scope `dashboard.read` (now grantable to a connection). See `docs/dashboard.md`. `composer test:dashboard` covers it; there is no browser test.
- **IndexToolbar:** the DataTable's toolbar is now its own component: search plus one choice per filter the server declares with a label and options (`TableQuery::filter($name, $apply, $label, $options)`, sent as TableData `choices`). A value outside a filter's options is a 400 (`InvalidFilterValue`), like an undeclared filter.
- **Bulk actions and selection:** `TableQuery::bulk(Action)` makes the rows selectable (a checkbox column and a page checkbox, `selection.ts`). While rows are selected, `BulkBar` floats at the viewport's foot (a FloatingToolbar, so it registers with useStickyBars) with the count, the actions and Clear; an action posts `ids[]`, after its `confirm`. The selection survives pages, sorts and filters until it is cleared or acted on.
- **`TableSelection::from($request, $scope)`:** resolves a bulk action's `ids[]` inside the handler's own scope and fails closed: no ids, more than 100, a malformed id or any id outside the scope refuses the whole request (422).

## v0.4.7

### Upgrading

- Run `kit:update plan|apply` for `core` (re-pinned).

### Added

- **`kit:toast` event:** the Toaster dispatches a `kit:toast` window event with the toast as `detail` whenever it shows one, so an app can keep its own history (a notification bell) of server-flashed toasts.

### Fixed

- **Form saves are a toast trigger:** `FormActions` renders `data-action` on its submit button (the submit descriptor's `key`, else `save`), so `->from('save')` pulses the Save button instead of falling back to a plain toast.

## v0.4.6

### Changed

- **Saves pulse by default:** a `success` toast without an explicit `style()` is now `pulse` (a shell toast plus a brief ring on the triggering button) instead of `fly-out`. Fly-out stays available with `->style('fly-out')`. Server-side only; no stub changed, so no `kit:update` is needed.

## v0.4.5

### Upgrading

- Run `kit:update plan|apply` for `core`, `shell` and `session-ui` (all three are re-pinned), then `npm install`: core now requires `vue-sonner` and declares `@inertiajs/core`.
- If your app renders its own toaster from the `toast` flash, remove it: the kit shell now mounts one. A FocusShell or custom layout mounts `<Toaster />` itself.

### Added

- **Headless toasts:** `Tey\Kit\Features\Core\Toast` and the `Toastable` concern flash Inertia's `toast`; the controller decides, the frontend only renders. One non-destructive action at most (8s with an action, 4s without). See `docs/toasts.md` for when a controller toasts.
- **Anchored toasts:** `->from('<action id>')` links a toast to the descriptor button that triggered it, with `->style('fly-out'|'anchored'|'pulse')`; fly-out is the default for saves. Falls back to a plain toast when the trigger is gone; `prefers-reduced-motion` gets no flight.
- **Shell-level placement:** `kit.toasts.position` is `auto`, `top-center`, `top-right`, `bottom-right` or `bottom-center`. `auto` picks bottom-center on phones, top-center when sticky bars and right-aligned header actions are present, top-right with sticky bars only, else bottom-right.
- **Sticky bar registry:** `useStickyBars()`; `FloatingToolbar` registers, and toasts keep clear of registered bars.

### Fixed

- The People settings page reads role labels from the server-provided cell value, so it passes tey/standards' descriptors rule.

### Known limitations

- The fly-out and anchored animations are covered by unit tests only; the kit has no browser harness yet.

## v0.4.4

### Fixed

- **`WorkspaceUrl` resolves an id over MCP:** `WorkspaceUrl::slug()` (and so `to()`, `full()`, `shareable()`) read only the web guard, so a bearer-authenticated MCP call (Passport) saw no one and refused a member's workspace id as `workspace_not_found`. It now falls back to the request's authenticated user, still scoped to that person's active memberships; a non-member and a guest are still refused. Web and console behaviour is unchanged.

## v0.4.3

### Added

- **Per-call destructive:** `CapabilityTool::destructive(array $validated): bool` is overridable and defaults to the tool-level flag, and `ConsentGate::confirm()` takes it, so one tool can confirm only some calls. Keep the tool-level flag for the MCP `destructiveHint`.
- **`notFoundCode()`:** an overridable `CapabilityTool::notFoundCode(): string` (default `not_found`) names the code an uncoded `ModelNotFoundException` is refused with, for example `workspace_not_found`. `ConsentGate::refusal()` takes it as its second argument.

### Fixed

- **`operation_failed` is reported:** an unexpected exception that `ConsentGate::refusal()` maps to `operation_failed` is now passed to `report()`, so the host's exception handler logs it. Coded refusals, validation and not-found are not reported.
- **Control arguments no longer reach `call()` (behaviour fix):** `intent_key` and `confirm_token` are stripped from the arguments passed to `call()`, `summary()` and `ToolCalled`; they stay available to the gate. A host that handed arguments whole to an operation no longer needs to strip them.

## v0.4.2

### Added

- **Host MCP refusal codes:** `Registry::mcpRefusalCodes([...])` registers a host's domain codes (`stale_write`, `report_blocked`), which a `CapabilityTool` refusal now passes through as they are, alongside `ConsentGate::CODES`. Unregistered codes are still `operation_failed`.
- **Validation detail:** `validation_failed` carries the field errors as structured content, `{error: 'validation_failed', errors: {field: [messages]}}`. The error text is still the bare code; `ConsentGate::refusal()` returns an array that may carry `errors`.
- **`Tey\Kit\Features\Mcp\Events\ToolCalled`:** dispatched once after a `CapabilityTool`'s `call()` succeeds, with the tool name, class, principal, workspace id, validated arguments and result, inside the intent's transaction. Not dispatched on a refusal, `confirmation_required` or an intent replay.

### Fixed

- **Coded refusals win over `not_found`:** a `RuntimeException` whose message is a known code, including a `ModelNotFoundException` subclass carrying `workspace_not_found`, passes through instead of becoming `not_found`. v0.4.0 checked `ModelNotFoundException` first; v0.4.1 already reordered it, and a regression check now pins the order.

## v0.4.1

### Upgrading

- Run `kit:update` for `core` (the changed `Layout/splitState.ts`) and `mcp`. If your app commits a route snapshot, update it: the `oauth/authorize` routes gain the `RefuseCookieSessions` middleware.
- Set `SESSION_DRIVER=database` (or `redis`) explicitly in every environment.

### Fixed

- **MCP consent on cookie sessions (#108):** Passport keeps the consent request in the session, which outgrows a cookie, so consent failed silently on `SESSION_DRIVER=cookie`. The consent routes now refuse there with a 503 page naming the fix and an error log line. A new `config` host step kind (`{key, not, why}`, attention only) lets the mcp plan flag a cookie session driver. Set `SESSION_DRIVER=database` (or `redis`) explicitly in every environment. Re-pins `mcp`.
- **`kit:adopt <feature> plan` exit code (#114):** a blocked plan exits non-zero with its output unchanged. This shipped in v0.4.0; v0.4.1 adds no change beyond the check that covers it.
- **SplitPane storage import (#117):** `splitState` imports Inertia's `http` statically, so Vite no longer warns INEFFECTIVE_DYNAMIC_IMPORT on every build. The localStorage fallback is unchanged. Re-pins `core`.

## v0.4.0

### Upgrading

- **Behaviour change for hand-written gated tools:** a tool using `GatedByCapability` is now refused by its `ABILITY` before its operation runs. When the person's roles do not allow the `ABILITY`, the call returns `permission_denied` and `handle()` is not reached, so an operation that refused the same call with its own error code no longer gets to. This is intended. A host that relied on its own code for that case should check for `permission_denied` instead.
- **Regenerate TypeScript types** after updating with the host's typescript-transformer command, so the kit's changed view models and props reach the frontend.
- **Migration needed for `mcp`:** run `php artisan kit:update plan --lineage=mcp`, then `apply`, then `php artisan migrate`. This adds `database/migrations/kit/mcp/0001_01_02_000601_create_kit_mcp_intents_table.php` (the `kit_mcp_intents` table). Until it is migrated, a tool call carrying `intent_key` fails as `operation_failed`. Calls without one are unaffected. Then schedule `model:prune` for `Tey\Kit\Features\Mcp\Models\McpIntent` daily, or expired intents are never deleted (the snippet is in `docs/mcp-tools.md`). Set `kit.mcp.intent_ttl` in `config/kit.php` to change the 24-hour lifetime.
- **Connections (#86) need no migration.** Existing connections keep the narrow scopes they were approved with and behave as before; nothing re-prompts. To give an assistant acts-as-me, the person approves `mcp:act` for the workspace; an assistant whose token asked for narrow scopes must reconnect without them first. The Passport consent screen's wording for `mcp:use` changes to "Act as you in the workspaces you approve…". An app whose own MCP tools caught `RuntimeException` and called `Context::principal()` keeps working; moving them to `ConsentGate` adds the confirmation and the refusal mapping. Intent replay for create/copy tools is not in this release.

- **Apps installed before feature lineages** adopt each feature first with `kit:adopt <feature> plan|apply`, in the order `kit:update` prints, then update. `kit:adopt` plans also run the existing-table check and print their apply command.
- **The `mcp:use` scope label changed** to "Act as you in the workspaces you approve…", and `mcp:act` was added. Update any test that asserts the scope labels, and regenerate any committed MCP capabilities file.
- **Optional:** register `Tey\Kit\TypeScript\ExplanationTypesExtension` in the typescript-transformer config, so page props carrying an Explanation are typed instead of `undefined`.

### Added

- Plans spell out what the host must do beyond the files the kit writes (#8).
  - **What `kit:add` and `kit:update plan` report:**
    - the features' host steps;
    - their npm requirements, checked against the host's `package.json` and `node_modules`;
    - their optional integrations;
    - per feature, which migrations are new, changed or already there.
  - **New `host_steps` kinds:**
    - `env`, checked against `.env.example` only: the kit never reads `.env`. An optional `or_file` also meets it when that file exists; the kit checks existence only and never reads it;
    - `provider`, checked against the registered providers;
    - `schedule`, checked against the scheduled events.
  - **New `optional` list:** integrations a host may add, printed as manual steps.
  - **What blocks:** only `user_model` still blocks a plan. Every other unmet step, and an npm requirement that's missing, outdated or unverifiable, keeps the plan executable, opens the text preview with an ATTENTION block and sets `attention` and `warnings` in JSON.
  - **JSON:** the output is additive: `host_steps`, `unmet`, `missing_packages` and `changed_migrations` keep their shape.
  - **Plan identity:** a `kit:add` plan identity now binds the step statuses and each npm requirement's constraint, declared range and status, but not the installed version.
  - **Declared steps:**
    - mcp: `PASSPORT_PRIVATE_KEY` and `PASSPORT_PUBLIC_KEY` (env; each is also met by its `storage/oauth-*.key` from `passport:keys`), and `model:prune --model=Tey\Kit\Features\Mcp\Models\McpIntent` (schedule);
    - core: `ExplanationTypesExtension` as an optional integration.
  - **Check:** `composer test:plan-steps` covers it and runs in CI.
  - Re-pinned: package `core` `sha256:7aa65789…daae5` → `sha256:d3f0c696…3ebfc`, `mcp` `sha256:9077a379…aa9a` → `sha256:d2135421…bc07` (manifests only; no stub changed).

- `Registry::navigation()` and `modulePage()` take `active` as a list of path patterns, and an entry `route:<name pattern>` matches the current route's name (#93). A module that spans several route prefixes, or one found by route name (`route:trips.entries.*`), lists them all; a link is current when any entry matches. A single string stays valid, and an empty entry still means the workspace root only. An empty list or a bare `route:` refuses at registration. The match is `PageShell::matches()`, covered by `composer test:shell` and `test:library`. No stub changed, so no pin moves.

- `Tey\Kit\TypeScript\ExplanationTypesExtension` types a page's Explanation props as the kit's own (#83). A view model with a `list<ExplanationNode>` or an `ExplanationDocument` prop was emitted by typescript-transformer as `undefined[]` or `undefined`, so the page cast it. Register the extension in the host's transformer config (`$config->extension(new ExplanationTypesExtension)`) and those props become `import('@kit/ui').ExplanationNode[]` and `import('@kit/ui').ExplanationDocument`. It maps every Explanation data class and enum to the type `explanation.generated.ts` exports. `composer test:typescript` generates types for a fixture view model, proves the gap without the extension and the fix with it, and fails if the mapped names drift from the generated file; it runs in CI. `spatie/laravel-typescript-transformer` is now a dev dependency (hosts install it already). No stub changed, so no pin moves.

- `Popover` is exported from `@kit/ui` (#82): contextual detail anchored to a trigger, on Reka's Popover and never modal on desktop. Props `title` or `label` (one names the panel; with neither the trigger does), `side`, `align` (`start`), `offset` (8), `width` (`auto`, `sm`, `md`, `lg`, `trigger`), `closeButton`, `collisionPadding`, `collisionBoundary` and `sheet`; slots `trigger`, `anchor`, `title`, `default` and `footer`; `v-model:open` and a `dismiss` event (`escape`, `outside`, `close`, `navigate`). Collision handling is Reka's alone, so it no longer measures a host shell element. An Inertia navigation closes it, Tab past the last control closes it and moves on, and Popovers nest through Reka's dismissable layers. Below 640px it renders in `Modal` as a bottom sheet, through Modal's public props; it will move onto the shared modal base when that exists. The close button's name is `popover.close` in the kit `ui` lang file ("Close"), overridable per use with `messages`. `composer test:popover` covers the helpers. `ComputedValue`'s overlay is a consumer (width `lg`, close label "Close working") and behaves as before. Re-pinned: package `core` `sha256:0f1835ad…7c2b` → `sha256:0f2545ad…3ff2`.
- MCP tools declared by capability (#85). `#[Capability('<capability>', destructive: false, scope: null)]` names the workspace capability a laravel/mcp tool belongs to, and `Registry::capabilityTools([...])` registers it.
  - A registered tool is absent from the MCP list while its capability is off or out of plan. A call to it anyway is refused as `capability_unavailable` / `entitlement_unavailable` instead of "tool not found".
  - `capabilityTools()` fails closed at boot: no attribute, no `GatedByCapability`, an undeclared capability, no `ABILITY` or `scope` to admit the call under, an `ABILITY` another capability gates, or no `mcp` feature.
  - `CapabilityTool` is a base class for one principal-first operation. It admits the call through `ConsentGate`, refuses unknown arguments, validates, asks for confirmation and maps refusals to codes. Its name defaults to the capability with `.` as `_`.
  - `GatedByCapability` reads the attribute before `ABILITY`. A `CAPABILITY` constant is never read: hosts use that name for their own MCP tool ids.
  - A tool's `ABILITY` stays its permission: the tool is also hidden from a person whose role lacks it, and refused as `permission_denied`. This applies to the kit's own settings tools too, so `workspace_settings_update` is no longer listed for a member who cannot update settings. `Access::permits()` is the role rule `authorize()` uses.
  - `composer test:capability-guard`, `test:entitlements` and the new `test:capability-tool` cover attribute-registered tools and the base class's main path.
  - See `docs/mcp-tools.md`, which includes moving a hand-written tool onto the attribute. No stub changed.
- **MCP consent: one "acts as me" grant, optional narrow grants, and in-chat confirmation (#86).** The new `mcp:act` scope is the default grant: a connection that holds it may call any tool, and Access's role, policy, capability and entitlement checks decide each call, as in the app, so a new tool never needs re-approval. The per-ability scopes (`settings.read`, …) stay as optional narrow grants and only cover their own ability. Assistants request the one scope laravel/mcp advertises, `mcp:use`, so a token with no narrow scope acts as the person (the consent screen now says so), and a token that asked for narrow scopes is held to them. Both the token and the connection must cover the ability, or the call is refused with `connection_denied`.
- `Tey\Kit\Features\Mcp\ConsentGate`, the one gate MCP tools go through: `admit($ability)` returns the delegated principal and the bound workspace; `confirm($tool, $principal, $request, $summary)` is the two-step for destructive tools (a tool is destructive when its `#[Capability]` says so, else by laravel/mcp's `#[IsDestructive]`): the first call returns `confirmation_required` with a single-use `confirm_token` bound to the person, the connection, the tool and the exact arguments (5 minutes, in the cache); the same call carrying it runs, and a reused, expired, forged or mismatched token is `confirmation_invalid`; `refusal($e)` passes known codes through, maps validation to `validation_failed` and a missing model to `not_found`, and hides anything else as `operation_failed`. The settings tools use it.
- Audit entries made through an MCP connection carry `via: {kind: assistant, connection_id, client}`, so they read as "<person> via <assistant>". A `via` the caller already put in the details is kept as given.
- `composer test:mcp-consent` covers the grants, the confirmation, the refusal codes and the audit tag on SQLite memory with real Passport tables, and runs in CI with `composer test:mcp-refresh`, which now runs there too.
- **MCP intent replay** (follow-up to #86). A `CapabilityTool` whose `rules()` accept `intent_key` stores each call's result under it. A retry with the same person, connection, `intent_key`, tool and arguments replays the stored result instead of running again, including a destructive call that was already confirmed, which is not asked again. The same key with other arguments or another tool is `intent_conflict`. A call without `intent_key` runs every time, and a call that fails stores nothing. The operation and its stored row commit in one transaction, so two racing calls with one key run the operation once: the second's work rolls back and it returns the first's result. The new `ConsentGate::recall()` and `remember()` do this for a hand-written tool. The results live in the new `kit_mcp_intents` table for `kit.mcp.intent_ttl` seconds (24 hours by default). After that a key is treated as new, and `model:prune` on `McpIntent` deletes expired rows; see `docs/mcp-tools.md`. `composer test:capability-tool` covers it. Re-pinned: package `mcp` `sha256:f507a2bb…117b` → `sha256:9077a379…aa9a`.

### Changed

- `php bin/catalog-pins.php` prints each catalog feature's current identity (and the base's) next to its pin in `src/Catalog.php`, marked `ok` or `changed`, so re-pinning after a stub change no longer means reading `Blueprint` internals. `--check` exits 1 while a pin is stale, and runs in CI.
- CI runs every `composer test:*` script. `test:tables`, `test:lists`, `test:explanation`, `test:input-select`, `test:js` and `test:split-drop` existed but were never run there. `php bin/ci-scripts-check.php`, itself a CI step, fails when a test script is in neither `tests.yml` nor its `NOT_IN_CI` list (script => reason; empty today).
- Core states `reka-ui` `>=2.11.0` in `requires.npm` (#84). `InputSelect` needs 2.11.0 or later to typecheck and relies on its non-modal behaviour. Still informational: `kit:add` does not install it, so the host's `package.json` must carry it. Re-pinned: package `core` `sha256:c0635fd3…f65a` → `sha256:0f1835ad…7c2b`.

### Fixed

- `Audit::write()` keeps a `via` the caller supplied. Through an MCP connection it overwrote any host `details['via']` (for example `'assistant'`) with the kit's `{kind, connection_id, client}`, so the host's value was lost. The kit now writes its `via` only when the details have none. `composer test:mcp-consent` covers both.
- The `ComputedValue` overlay trigger has `aria-controls` again. The fix in this release still bound `id` and `aria-controls` as `undefined`, which won over Reka's, so the trigger pointed at nothing. `ComputedValueRoot` now exposes `popoverTriggerAttrs`, the trigger attributes without `id`, `aria-controls` and the click handler, and the Popover trigger binds that, so Reka's `aria-controls` points at the panel. `composer test:explanation` checks the source; the browser behaviour is proven in a host. Re-pinned: package `core` `sha256:6c4487fb…342f` → `sha256:93462cac…6fbe`.
- `kit:adopt <feature> plan`, the path a pre-lifecycle host takes:
  - a new migration creating a table the host database already has makes the plan not executable and is listed in `unmet`, as in `kit:add` and `kit:update plan`, including the skip for a migration the host already ran;
  - the plan prints the full apply command (`kit:adopt <feature> apply --intent=… --exclusive-checkout --expected-plan=…`) above its JSON and carries it as `apply`;
  - `composer test:plan-steps` covers both.
- The `kit:add` ATTENTION banner said "Nothing here blocks the apply" above a plan that was not executable. It now says the plan is not executable when it is not. `composer test:plan-steps` covers both banners.
- The plan's existing-table check no longer blocks a migration the host already ran. Re-adding or restoring a kit migration whose tables exist because that same migration was applied before is skipped by `migrate`, so it is not a collision. The check reads the migrations table; when it cannot, it checks as before.

- MCP tools are gated by the `#[Capability]` attribute only. `Capability::of()` and `GatedByCapability` also read a tool's `CAPABILITY` constant, so a host whose hand-written tools keep their MCP tool id there (`assignments.list`) had every such tool hidden and refused as `capability_unavailable`. The constant fallback is gone: a tool without the attribute is gated by its `ABILITY` as before 0.4, and `CapabilityTool`'s default name comes from the attribute alone. A tool moving onto the attribute adds it (see `docs/mcp-tools.md`). `composer test:capability-tool` covers a tool whose constant names an undeclared id.
- The MCP intents table is `kit_mcp_intents`, kit-prefixed like the kit's other tables, so it no longer collides with a host's own `mcp_intents` (migrate failed with 42P07). The migration is unreleased, so it is changed in place. Re-pinned: package `mcp` `sha256:d2135421…bc07` → `sha256:e1bfc73a…ac43`.
- A plan whose new migration creates a table the host database already has is not executable: `kit:add` and `kit:update plan` list it in `unmet`, naming the table and the migration, instead of leaving migrate to fail. The table is read from `Schema::create('<name>'` in the migration and checked with `Schema::hasTable`; a database the kit cannot reach is not checked.
- Plan output:
  - the `kit:add` text plan prints the exact apply command, with `--expected-plan` and `--intent`; `kit:update plan` adds `apply`, the exact command with `--expected-plan`, `--exclusive-checkout` and `--intent`;
  - a `schedule` step names `routes/console.php or bootstrap/app.php (withSchedule)`;
  - `kit:update plan --lineage=<feature>` whose requirement has an update still pending lists it in `depends_on` and gives the order in `order`.
  - `composer test:plan-steps` covers each.

- The desktop `Popover` has an accessible name and takes focus on open. Reka 2.11 merges `aria-labelledby = triggerId` after forwarded props, so the kit's heading id never applied; the panel is now named after mount (by its heading, else `label`, else the trigger), which Reka does not patch again. Open auto-focus moves focus to the panel (`tabindex="-1"`) on the next tick, found by its element rather than the content ref, whose `$el` left focus on the trigger. `ComputedValue` no longer overrides Reka's trigger `id` and `aria-controls` in its Popover, so `aria-controls` points at the panel. Restored for hosts, both removed in #82: the `data-kit-popover` attribute on the desktop panel, and `overlayKey` from `Explanation/scope`, now a deprecated alias of `sheetKey` (removed in 0.5). `composer test:explanation` checks the source; the kit has no browser test, and the browser behaviour is proven in a host. Core re-pinned: `sha256:d3f0c696…bfc` → `sha256:6c4487fb…342f`.

- The MCP authorization screen shows that it is working: Authorize and Deny each show a busy state on submit (the button is disabled, with a spinner, "Connecting…" or "Cancelling…", and `aria-busy`), a second submit is refused, and both reset when the browser restores the page from the back-forward cache. The approve and deny posts end in a redirect to the external client, so the page gets no response to react to. The view is package code, so no pin moves and no `kit:update` is needed. `composer test:mcp-consent` checks the view's source; there is no browser test.

- A `SplitPane` aside never has a scrollbar of its own (#105). With `stickyAside` it used a fixed `100dvh` height and an inner `PaneScroll`, so the page and the aside each scrolled. Now it is `sticky` only while its content fits the viewport below the shell header (measured by a ResizeObserver and the window resize, in the new `Layout/useStickyWhenFits.ts`, fit rule in `Layout/stickyFit.ts`); taller, it sits in the flow and scrolls with the page. `mainScroll` and the phone `sheet` are unchanged. Audit of every stub for an aside or sidebar with its own `overflow-y-auto` and a viewport height: only this one; `SettingsFrame`'s sidebar and the shell header have none. `composer test:js` checks the fit rule and that the aside source has no fixed viewport height or inner overflow. Core re-pinned : package `core` `sha256:6d8a05fb…b1db` → `sha256:7aa65789…daae5`.

- The Modal's `role="dialog"` element is named by the modal's title (follow-up to #82). The package renders that element unlabelled; `ModalPanel` now sets `aria-labelledby` on it, so every Modal, drawer and the Popover's phone sheet is a named dialog. Re-pinned: package `core` `sha256:ee389558…7791` → `sha256:6d8a05fb…b1db`.

- The Popover's phone sheet starts focus on the top of its content again (follow-up to #82). `Modal` takes `initialFocus` (`field`, the default, or `body`); `body` focuses the scrolled-to-top body instead of the first field or button, so a text-only sheet no longer leaves focus on the package's Close button. The Popover passes `body`. Re-pinned: package `core` `sha256:0f2545ad…3ff2` → `sha256:ee389558…7791`.

## v0.3.2

### Fixed

- The dashboard greeting follows the workspace's timezone until the browser has sent its own (#87). With no `tz` cookie and no zone saved for the person, `Good morning, …` used the UTC hour even when the workspace had a timezone set; `DashboardController` now passes the workspace's zone as the fallback (UTC when Settings isn't installed). `composer test:greeting` covers it over HTTP with a frozen clock and runs in CI.
- `DataTable` shows its row count on a single page (#88). The footer's `1–5 of 5` line showed only past one page; it now shows whenever there are rows, and only the page links wait for a second page. `composer test:table-count` checks the stub's template and runs in CI. Re-pinned: package `core` `sha256:42c9c901…ddd9` → `sha256:c0635fd3…f65a` (`kit:update` delivers the fixed stub).

## v0.3.1

### Fixed

- `contract.ts` in v0.3.0 does not parse: the SplitPane props comment lost its opening `/**`, so a host's `vue-tsc` fails on the generated `resources/js/components/Kit/contract.ts`. The comment is restored. `composer test:stubs` now parses every TypeScript stub with Node's type stripper and runs in CI. Re-pinned: package `core` `sha256:4ac9554d…1d1a` → `sha256:42c9c901…ddd9` (`kit:update` delivers the fixed stub).

## v0.3.0

### Upgrading

- BulkDrop's DOM hooks are renamed. A host that copied the earlier dropzone and selects on its attributes (tests, styles, scripts) moves from the `data-capture-*` hooks to `data-dropzone` (the surface), `data-dropzone-overlay`, `data-dropzone-prompt`, `data-dropzone-hint`, `data-dropzone-browse` and `data-dropzone-input`, plus `data-dragging` while a drag is over it. `data-paste-target` is removed and not kept as an alias: paste is handled on the focusable `data-dropzone` surface itself, so focus that element and paste (a page-level paste adapter is not part of the kit).
- **Requires tey/mod ^0.11 and tey/concierge ^0.8.2.** Update with `composer require tey/kit tey/mod:^0.11 tey/concierge:^0.8.2 -W` (the `-W` lets Composer move tey/mod past a locked 0.9 or 0.10).
- **The shell moves out of session-ui.** An app that installed session-ui before 0.3 moves the shell's files onto the new `shell` feature with `kit:update`, one reviewed run per step: `kit:update plan --lineage=session-ui` (releases `pages/Workspace/Layout.vue` and `Partials/` at an interim version), then `--lineage=shell` (installs shell at exactly those bytes, with no write), then `--lineage=session-ui` again to finish, and `--lineage=shell` once more to take shell's own changes. Each run prints the next. An edited moved file stops the first run before any write and prints its diff; edit it back or keep it as the app's. Don't retry the first session-ui run after shell has taken the files: on tey/mod 0.11.0 that retry fails recovery (`Third file value blocks maintenance recovery.`); the fix ships in tey/mod 0.11.1.
- **Replace the user menu and workspace switcher with slots, not aliases (#59).** The shell's `user-menu` and `workspace-switcher` slots default to the kit's partials with the same props. An app that shadowed `./Partials/UserMenu.vue` or `WorkspaceSwitcher.vue` with Vite aliases can fill the slot instead and drop the aliases.
- **`resources/css/kit.css` changed** (the gutter rule, see Fixed). Run `kit:update` to take it; an app that edited the file keeps its edits through the usual three-way plan.
- **Migrate for entitlements:** the `access` feature has a new migration, `kit_entitlements`. Run `kit:update` for `access`, then `php artisan migrate`. Nothing is gated until a feature declares an entitlement, so existing workspaces are unchanged. The old `entitlements` table and `Access::authorize(..., paid: true)` still work for now; move a "paid" check to an entitlement on the capability it gates.
- **People is absent while `workspace.settings` is off.** Settings › People, its modals and its writes now return 404 when the capability behind `members.manage` is off for the workspace or person, like every other surface of an off capability. Before, the section was hidden but the page still opened for anyone holding `workspace.members.manage`.
- **Apps installed before feature lineages** can now update. `kit:update` on such an app refuses and prints the commands to run first. Adopt each feature in place, in the order printed: `php artisan kit:adopt <feature> plan`, then `kit:adopt <feature> apply --intent=<name> --exclusive-checkout --expected-plan=<plan>`. After that, update each feature as an adopted app does: `kit:update plan|apply --lineage=<feature>`. This replaces hand-copying release changes, such as the core `0001_01_02_000100` migration change in v0.2.0.
- **Changed migrations need review:** when a `kit:update` plan would replace a file under `database/migrations/`, the plan lists it in `changed_migrations` with a host step. The apply is refused until you pass `--accept-changed-migrations`. A migration that already ran is not run again, so for each one add a new migration that makes the same schema change.
- A staging deploy now shows the indicator by default. Set `kit.environment_indicator` to `[]` to turn it off, or add an entry for another environment name (`'uat' => ['label' => 'UAT', 'colour' => '#0e7490']`). `session-ui`'s `Workspace/Layout.vue` changed: run `kit:update`.
- Nothing changes for an app that sets none of the new keys. `session-ui`'s `Workspace/Layout.vue` changed (dark logomark and lockup): run `kit:update`. A host that overrides the header's mark through the `mark` slot is unaffected.

### Added

- `Tey\Kit\Mail\FluentMailMessage`: the fluent mail composer (all mail = a Notification composed in PHP as ordered blocks, never a template). Escaped by default; `markdown()`, `markdownLines()` and `markdownView()` are the explicit raw escape hatches; `preheader()`, `headline()`, `facts()`, `table()`, `panel()`, `callout()`, `note()`, `bullets()`, `quote()`, `divider()`, `button()` and `section()` compose the body, and stock `greeting()`, `line()` and `action()` land in order. It needs no service provider: the constructor registers the `kit-fluent-mail` view namespace and appends `resources/views/fluent-mail` to `mail.markdown.paths` (the host's paths keep priority), so it renders through the kit's branded layout when `mail.brand` is applied and Laravel's layout otherwise. `Tey\Kit\Mail\MailConformance` scans a directory for a Mailable, the Mail facade or a `toMail` that skips the composer; `docs/mail.md` shows the host's architecture test. `composer test:mail` covers rendering, the text part, macros and the scanner; run in CI. No change to a feature pin. Graduated from a client app.
- A `shell` feature that needs only core (the Shell spec). It owns the generated `pages/Workspace/Layout.vue` and `Partials/`, which move out of session-ui unchanged: every selection with session-ui generates the same files with the same bytes, and session-ui now requires shell, so `kit:add session-ui` adds it. A host with its own tenancy adopts `core` and `shell` without Concierge, Pennant or Fortify. A selection made before the split (a session-ui lineage or a `kit.features` list without shell) boots with shell carried. Mod keeps a lineage's files, so a host that already installed session-ui cannot hand them to shell: `kit:update --lineage=session-ui` refuses and names the files and their new owner, with nothing written. Pinned: package `shell` `sha256:1b05c57a…9f97` (new); re-pinned `session-ui` `sha256:e4181ca3…df85` → `sha256:0e9134ce…3bdc` (`kit:update` delivers the move).
- ShellData and ShellKind move to `Tey\Kit\Features\Shell\Data`. The `SessionUi\Data` names stay as PHP class aliases, and shell generates `resources/js/types/kit-shell.d.ts` aliasing the old TypeScript names.
- The shell's `bar` slot (the Shell spec): a control that stays in the bar at every width, such as a search opener. It renders once and never in the drawer, so it replaces teleporting into the shell's markup.
- SubNav (the SubNav spec): `ShellData::$subNavigation` lists the active module's pages as a strip of links under the header, with the server's current page, sideways scrolling on a phone and no tab roles. Features register pages with `Registry::modulePage()`; `PageShell` fills it with the pages the viewer may open.
- GuestShell (the Shell spec, GuestShell section): the guest/auth layout, in the core-only shell feature. It has the bar's lockup (the new shared `Partials/Wordmark.vue`), a card, a narrow or wide measure, a title and description, a labelled way back from the host and the appearance switch. It needs no ShellData, user or auth route.
- Capability guard (#54). `composer test:capability-guard` walks every capability in the Registry, kit and app alike. It switches each one off for a workspace and checks that every page from its navigation links, settings sections and placeholders is a 404. It checks that its links, sections and MCP tools leave the shared shell, page props, settings listings, the capability listing and the MCP tool list, and that its abilities are refused as `capability_unavailable`. Switched back on, everything returns. A capability with nothing the guard can see fails it. The kit has no dashboard-widget, command-palette or per-feature action-descriptor registry yet, so those are not checked, and a route served without a navigation link, settings section or placeholder is not discovered. Runs in CI.
- Page actions: `FloatingToolbar` (with `FloatingToolbarDot` and the `provideSurface` / `useSurface` surface context), `ActionBar` (with `ActionLabel`, `layoutActions`, `placeActions` and `isNavigation`) and `SectionHeader`, the one header for sections, widgets, cards and panes (built to the FloatingToolbar, ActionBar and SectionHeader specs). FloatingToolbar takes its actions and status through its slot and reads no store. `Button` takes the pill shape and inverse tone inside a FloatingToolbar and is unchanged elsewhere. `Section` renders its title through SectionHeader; its props are unchanged. `Tey\Kit\Features\Core\Data\Action` gains optional `intent`, `group`, `menu`, `icon` and `newTab` (defaults keep existing payloads valid). `composer test:js` runs the placement and number tests. Graduated from a client app. Re-pinned: package `core` `sha256:234e79df…38b4` → `sha256:d82d47dd…966f` (new stubs; `kit:update` delivers them).
- Page-action follow-ups (spec amendments). FloatingToolbar's slot is ActionBar and status only (every action is a descriptor, so it overflows into the ⌄ menu on phones); a button or link slotted directly warns in development. `ButtonGroup` now takes its look from `paper` and neutral outline tokens in `kit.css` (`bg-paper`, `ring-outline`, `text-outline-foreground`, `text-outline-muted`, `bg-outline-wash`), defaulting to its old gray and white values so the default theme is unchanged; a theme or a surface overrides the `--kit-*` variables, and the FloatingToolbar pill does. ActionBar keeps its own segments on the pill (ButtonGroup has no hook for the trigger's name, focus hold, pill shape or a filled segment).
- ButtonGroup's menu panel now uses `bg-popover` and `text-popover-foreground` in every theme (it was `bg-white`; same pixels in default light). The `--kit-paper` / `--kit-outline*` aliases stay: none of the shadcn surface tokens (popover, border, popover-foreground, muted-foreground, accent) equals the group's old gray/white values in the neutral sheet, so mapping them would change the default look. Hosts must load kit.css. Core re-pinned (see the todo).
- Menu family (built to the Dropdown, DropdownItem, DropdownLink, DropdownConfirm, DropdownAction, DropdownDelete, DropdownModalLink and ButtonDropdown specs, over the shared MenuPanel spec). `@kit/ui` exports `Dropdown`, `DropdownItem`, `DropdownLink`, `DropdownConfirm`, `DropdownAction`, `DropdownDelete`, `DropdownModalLink` and `ButtonDropdown`. The menu is not modal; it opens by pointer or keyboard (ArrowUp opens on the last item), never wraps, closes on Escape, Tab and outside presses with the focus rules the spec sets, and an item's confirmation dialog holds the menu open behind it. Enter and Space on an item do what a click does. As specced, `active` (DropdownItem, DropdownLink) and `noun` (DropdownConfirm) do nothing, DropdownLink's button form is always `type="submit"`, and an item with no `href` is an Inertia link to `#`. `Kit/Menu/DropdownMenu.vue` (an auto-wrapping icon menu) is shipped but not exported, because `DropdownMenu` is the shadcn primitive's name in `@kit/ui`. `ButtonGroup`'s menu now runs on the same MenuPanel (the default theme renders the same pixels; the panel is non-modal, so its trigger keeps its hover look while open). The confirmation dialogs use the kit's `Dialog`; the delete and danger icons use `text-destructive`. `composer test:js` runs the edge-placement test. Graduated from a client app's clean-room rebuild. Re-pinned: package `core` `sha256:b71a9bba…41e5` → `sha256:0d00abfe…c64b` (new stubs; `kit:update` delivers them).
- **Form inputs take the `Input*` names (0.3 rename).** `NumberInput` is now `InputNumber` and `Checkbox` is now `InputCheckbox`, in `@kit/ui` and as `Form/InputNumber.vue` and `Form/InputCheckbox.vue`. The old names stay for one minor as deprecated aliases and are removed in 0.4: the `@kit/ui` exports, the `NumberInputProps` type, and the `Form/NumberInput.vue` and `Form/Checkbox.vue` files, which are now the same component re-exported. `Select` is deprecated in favour of `InputSelect`, the kit's rich select, and stays unchanged until 0.4. It isn't an alias, because the props don't map one to one: InputSelect has no `autofocus`, and it turns search on past 8 options. The kit's own Login and Connections pages now use `InputCheckbox`. Run `kit:update` for `core`, `session-ui` and `mcp`, then rename your own imports before 0.4.
- **FormFieldset's title now sits inside its `<legend>`, as a heading.** FormFieldset is a native `<fieldset>`: the title is a real heading at `level` (default 2) inside the legend, and the description follows the legend, tied to the fieldset by `aria-describedby`. That is a UX change for screen readers: what they announce changes. The title is now the group's name as well as a heading, so moving focus into any field in the group announces the group's name, and the description is read as the group's description, not as part of its name. The prop is `title`; `legend` keeps working as a deprecated alias until 0.4. The title and description move from raw gray steps to the `foreground` and `muted-foreground` tokens, the grid gaps grow to 6 across and 8 between rows, and groups after the first are set apart by a rule (`separator="space"` for space only), decided by position among sibling fieldsets. Run `kit:update` for `core`.
- **LockedForm, EditOnly and `useLocked()`** (`Form/LockedForm`, `Form/EditOnly`, `Form/useLocked`, exported from `@kit/ui`; built to the LockedForm spec). `<LockedForm :save="save">` wraps one or more FormCards, or a lone FormFieldset, and locks them when the page's save descriptor is `null`: the server decides, never the client. Locked, every kit control turns read-only through the context, never `disabled`: native `readonly` on Input, PasswordInput, Textarea and InputNumber, `aria-readonly` on InputCheckbox, InputSelect (still a combobox, showing the chosen label and opening nothing) and the deprecated Select, with the `muted` fill and the value at full contrast. Edit actions are hidden, not disabled: Repeater's add, remove and move, FileInput's picker (it shows the current file's name, size and link from the new `current` prop, or "No file"), ActionBar descriptors with `intent: 'edit'`, and anything inside `<EditOnly>`. Each FormCard shows the notice in place of FormActions ("You can view these settings but not change them.", `quantity="one"` for the singular, `notice` to replace it, `reason` for a second muted line), nothing submits (Enter included), a nested LockedForm inside a locked one stays locked, and a FloatingToolbar inside the area shows the reason or "View only" as status text. `Tey\Kit\Features\Core\Data\Action` documents `intent: 'edit'`. `composer test:js` runs the new `tests/js/locked.test.mjs`.
- **FormFieldset rework** (built to the FormFieldset spec): a native fieldset and legend, `title` (`legend` stays as an alias until 0.4), `description`, `level` (2 to 6), `legendHidden`, `separator` (`rule` or `space`), `fullwidth`, the `title` and `description` slots, attributes on the fieldset, and a development warning for a fieldset with no title. Locking comes from LockedForm only: there is no `locked` or `disabled` prop and `<fieldset disabled>` is never used. A lone fieldset in its own LockedForm shows the notice under its legend and description, before its grid. Re-pinned: package `core` `sha256:20b806a1…71a6` → `sha256:4ac9554d…1d1a` (`kit:update` delivers the new and changed stubs).

- Entitlements per feature (#53). A feature or app declares that a capability is part of a plan: `$registry->entitlement('workspace.projects', limits: ['projects'], upgrade: ['label' => 'Upgrade to add projects', 'suffix' => 'settings/billing'])`. `Entitlements` resolves it per workspace: the workspace's row in `kit_entitlements`, then the app default (`kit.entitlements`), then not included. It is read once per request like capabilities. `Entitlements::enforce()` checks a limit on the server and refuses with `limit_reached` (403, with a plain message). A billing integration only calls `Entitlements::set()`; the kit has no billing provider. Entitlements are a separate gate from capabilities and permissions: `Access::authorize()` checks the entitlement after the capability. A capability left out of the plan is absent by default (`entitlement_unavailable`, 404, gone from the shell, settings and the MCP tool list). An entitlement that opts into `upgrade` refuses with `entitlement_required` (403) instead, and `Entitlements::upgrade()` gives the page a server-built upgrade action. There is no plan check in Vue or TypeScript. `composer test:entitlements` covers two features with different plans on one workspace, a limit over HTTP, and the separation from capabilities and permissions. Runs in CI. Re-pinned: package `access` `sha256:25d5b8be…38548` → `sha256:a179066f…26d98` (a new migration stub; `kit:update` delivers it).

- `kit:adopt <feature> plan|apply [--from=<release>]` (#3) records a feature that is already on disk as its own lineage. It overwrites nothing. Each file is handled by what it holds:
  - **Identical** to a known release: claimed with no write.
  - **Missing:** created.
  - **Edited:** kept by the app, against the release it was edited from. That is the `--from` release, or by default the closest one (the release most files match). A later `kit:update` leaves a kept file alone until a release changes it. It is then a conflict, as an edited owned file is. Once the app's bytes match the release, the file is claimed.

  A failed apply rolls back, as `kit:update` does. If an apply is interrupted (a crash), every plan refuses with the pending hint, which names `kit:adopt <feature> rollback --intent=<intent> --exclusive-checkout`. The rollback removes the files the adoption created, and refuses, removing nothing, if one has changed since. `resources/features/history.json` holds the file hashes of each tagged release; regenerate it with `php bin/catalog-history.php` before tagging a release. Its `current` entry must match the live catalog, and the check fails otherwise, so a stub change regenerates it in the same PR. `composer test:adopt-in-place` covers it: a clean-room pre-lifecycle host, adopt, update and a follow-up update, with the edit kept throughout.

- **Environment indicator (#50).** Outside production the shell shows where you are without a badge: `[Staging] ` before the document title and a 2px edge across the top of the signed-in shell, in the environment's colour (with its name for a screen reader). It is configured per environment in `kit.environment_indicator` (`label`, `colour`), ships with a `staging` entry only (`#b45309`, 5.0:1 on white and 3.9:1 on the dark shell), carries no product name, and is never shown in production whatever the config says. A label that is not plain text, or a colour under 3:1 on the light or dark shell (the brand's own page colours when set), is not shown. `PageTitle` applies the prefix; the server shares `environment` (null where there is none) for a host's own layouts, such as a guest page, to draw the same edge.
- **Brand theming (#49).** `kit.brand` now expresses a whole theme, and every key is optional: unset, the CSS is byte-for-byte what v0.2.2 printed (a check asserts it).
  - **Surfaces:** `background`, `card`, `border`, `muted` and their `_dark` twins print `--background`, `--card`, `--border` and `--muted`.
  - **Roles:** `button` (`accent` or `ink`), `button_dark` (`accent` or `theme`), `header` (`theme` or `ink`) and `marker` (`strong` or `accent`) split what `style` bundled. `style=mono` is the same as `button=ink, button_dark=theme, header=ink, marker=accent`, so ink buttons in light mode and accent buttons in dark mode on the theme's own header is `button=ink, button_dark=accent, header=theme`.
  - **Links:** `link` and `link_dark` set `--brand-link`; nothing is printed unless set.
  - **Header rule:** `header_rule` (`accent` or a `#rrggbb`) draws a 2px line under the header (`accent_dark` in dark mode).
  - **Logomark and lockup:** `logomark_dark` is shown under `.dark`; `lockup` shows the `wordmark` image (`wordmark_dark` in dark mode), or the product's name when there is none, beside the mark from the `sm` breakpoint up. The shell's `product` gains `logomark_dark`, `wordmark`, `wordmark_dark` and `lockup`; a host's own guest layout reads them from `shell.product`.
  - **Fonts:** `KIT_FONTS=inter-serif` pairs Inter (text) with Instrument Serif (display).
  - **Contrast:** `contrastProblems()` reads the accent and the links against the configured page, card and dark surfaces instead of `#ffffff` and `#09090b`, and checks `link` and `link_dark`.

### Changed

- Renamed `NumberInput` to `InputNumber` and `Checkbox` to `InputCheckbox`, with deprecated aliases until 0.4, and deprecated `Select` in favour of `InputSelect` (see Upgrading). Re-pinned: package `core` `sha256:0d00abfe…c64b` → `sha256:2507f221…b510`, `session-ui` `sha256:0e9134ce…3bdc` → `sha256:241edd9b…c934`, `mcp` `sha256:e422e9e4…daa4` → `sha256:f507a2bb…117b` (`kit:update` delivers them).

- SplitPane, PaneScroll, PaneTabs, PaneToggle and BulkDrop in the core Kit stubs (`resources/js/components/Kit/Layout/`, `Kit/Form/BulkDrop.vue`). SplitPane is work beside its context on Reka's Splitter, with the aside in a drawer below the breakpoint; its layout state is server-first through an optional preference descriptor, with a guarded localStorage fallback. The preference write goes through Inertia's HTTP client (`http` from `@inertiajs/vue3`), so a host's `http.onRequest`/`onResponse`/`onError` interceptors apply and the client sends the XSRF token; a failed write falls back to localStorage. BulkDrop is the one dropzone (drop, paste on the focused surface, or browse) and emits files only: no upload transport, FileViewer or preference endpoint ships. `composer test:split-drop` covers the storage, the sender and the selection rules. Graduated from a client app. Re-pinned: package `core` `sha256:2507f221…b510` → `sha256:20b806a1…71a6` (new stubs; `kit:update` delivers them).

### Fixed

- `FluentMailMessage` no longer fails with "View [preheader] not found" when `Illuminate\Mail\Markdown` was resolved before the first message (a queue worker, an earlier mail). The kit's mail paths now also reach an already-resolved renderer. `composer test:mail` resolves the renderer first, then renders a message with a preheader.
- The kit's branded mail views are appended to `mail.markdown.paths` instead of prepended, so a host's published `resources/views/vendor/mail` (header, footer, themes) wins over them; the kit's views still apply where the host has none. `composer test:mail` covers both.
- `mail.brand` carries the `accent_foreground`, `accent_strong` and `ink` tokens; the branded button's text uses `accent_foreground`. `docs/mail.md` lists the keys and how a host adds its own.
- The kit's invitation email (`InviteNotification`) is composed with `FluentMailMessage`; the `kit-mail::invitation` view and the `kit-mail` view namespace are gone. `composer test:mail` runs `MailConformance` on the kit's own `src/`.
- Generated TypeScript types no longer read `undefined` for actions in a host that has laravel-actions. Its global `Action` alias won over the docblocks' imported `Action`, so the transformer typed the shell's workspace `settings`, `all` and `leave`, list items' `actions` and the workspace index's `leave` as `undefined`. The kit's docblocks now name `Tey\Kit\Features\Core\Data\Action` fully qualified, and `composer test:library` refuses a bare one. Regenerate the app's types (`composer types:generate` in the starter).
- Settings › People stayed reachable by URL with `workspace.settings` off (found by the capability guard). `WorkspacePolicy::manageMembers` now denies as not found while the capability is off.
- **ComputedValue's phone sheet spans the viewport.** On a 390px phone the sheet stopped at 375px: the modal package's scroll lock reserves a scrollbar gutter on `<html>`, which narrowed the sheet's fixed container by the scrollbar's width. `kit.css` now releases the gutter below 640px while a modal is open, so every phone-width sheet and modal is edge to edge (verified at 360, 390 and 430px).

## v0.2.2

### Added

- **InputSelect**, the kit's rich select (`Form/InputSelect`, exported from `@kit/ui`), built to the InputSelect spec on Reka's Combobox. It picks one value or many (as chips, or a count past `maxChips`) and stays non-modal while open. Search turns on past 8 options. It handles groups, remote search (debounced, from 2 characters), clear, opt-in select all, chosen first and create, read-only, and the phone sizes. With `name` it submits native `name` / `name[]` inputs. Its strings ship in the kit's new `lang/en/ui.php` (`kit::ui`, shared with pages as `kitUi`). Override them for the app in `lang/vendor/kit/en/ui.php`, or for one use with `messages`. The existing `Select` is unchanged.
- **Known limitation (InputSelect):** Reka's combobox has no supported way to stay non-modal, so InputSelect relies on an undocumented Reka behaviour (no page hiding inside a closed popover), verified on reka-ui 2.11.0. A Reka update could make the open list hide the rest of the page from screen readers again; re-check on each Reka bump.

## v0.2.1

### Fixed

- **MCP connections survive OAuth token refresh.** A connection was bound to one access token, so every MCP client lost its connection (and its workspace) at the first refresh, about an hour in. The `mcp` feature now moves a live connection to the new access token when Passport issues it. It moves only when the connection's old token was spent (revoked by the refresh, or expired) and belonged to the same user and client. A revoked connection stays revoked, and the old token is refused.

## v0.2.0

v0.2.0 is the kit proven in a mature production app. It adds the signed-in shell, people, settings and account pages, workspace permissions and per-workspace capabilities, and graduates Repeater, NumberInput, ScrollList and ComputedValue into the core Kit. It also makes `kit:update` safe on an app that adopted features one by one, and closes a workspace-name disclosure.

### Upgrading

- **Repeater row errors:** the kit's `rowErrorsKey` is its own `Symbol`. If your app has a local `repeaterState` (or a local copy of the key), import the kit's instead: `import { rowErrorsKey } from '@/components/Kit/Form/repeaterState'`. Otherwise fields inside kit Repeater rows (NumberInput included) stop receiving their row errors. The key is not exported from `@kit/ui`.
- **ScrollList:** the default row is slimmer (title, description, meta, badges). Pass the `row` slot (`{ item }`) for a richer row. The row hook `data-queue-row` is now `data-list-row` (rows also carry `data-list-item`). `useScrollList` no longer returns a total, because the list is count-free (cursor only).
- **ComputedValue:** the `data-candidate-*` hooks are now `data-kit-*` (`data-kit-popover`, `data-kit-sheet`). Update selectors and tests.
- **Repeater:** drag-to-reorder is removed. Rows move with the move buttons, which are always visible.
- **kit:update on an app that adopted features:** update each feature with `kit:update plan|apply --lineage=<feature>`, in dependency order, giving each lineage its own `--intent`. Plain `kit:update` and `--target` (release fixtures) are refused there and print the commands. A failed `kit:update apply` now rolls back: no files or journal stay behind. Fix the cause, then plan and apply again.
- **Run `kit:add` and `kit:update` from the app's main checkout,** not from a git worktree.
- **Apps installed before feature lineages** cannot `kit:update` yet (#3).
- **Workspace reads are member-only:** `MemberWorkspaces::workspace()` returns null for a workspace the person is not in. Use `WorkspaceUrl::currentMemberId()` for anything rendered, and pass a `Workspace` model (not an id) when building a link outside a session, such as mail or a queued job.
- **Brand mail is opt-in:** mail carries the brand only with the session-ui feature or when `kit.brand_mail` is `true`.
- **Migrate before `/up` is healthy:** the health checks need the tables of the features you adopted (new migrations: `kit_capability_overrides`, `kit_permission_defaults`, `constrain_audit_events_workspace_id`). Run `php artisan migrate` and `kit:permissions:sync` on deploy.
- **Dialog and Modal** replace `ConfirmDialog` and `FormModal`; **Modal** now returns focus to its opener, and Dialog gains `@closed`.

### Added

- Repeater and NumberInput graduate into the core Kit (`Form/Repeater`, `Form/NumberInput`): repeating rows with add, remove and move buttons and per-row errors, and a number field that keeps its text while typed. `kit:update` delivers them with `core`. Graduated from a client app.
- ScrollList graduates into the core Kit: a cursor-only list with an `Load more` button, client-side or server-driven (`useScrollList`), a slim default row and a `row` slot (`{ item }`) for a richer one. Graduated from a client app.
- ComputedValue: a figure that opens its working (the ComputedValue spec and conformance rules 17 and 70). `@kit/ui` exports `ComputedValue`, `ComputedValueRoot` (headless), `ComputedValueScope` (show or hide all, optionally remembered) and `ComputedValueToggle`, plus the `Explanation*` types. `core` generates them into `resources/js/components/Kit/Explanation/`. The server sends a `Tey\Kit\Explanation\ExplanationDocument` (Laravel Data). It refuses JSON floats, unsupported versions, dangling operands, unsafe links, malformed decimals, cycles and documents deeper than 16, larger than 1000 nodes or 256 KiB. The browser only displays the strings it is given and does no arithmetic. `php bin/generate-explanation-ts.php` writes `explanation.generated.ts` from the PHP types, and `--check` fails when it is stale. The desktop popover and phone sheet that ComputedValue opens are internal and not exported. `composer test:explanation` covers the contracts, the generator and the working text. Graduated from a client app. Re-pinned: package `core` `sha256:748e41c2…fe0d6` → `sha256:f3c7a801…81a2d` (new stubs; `kit:update` delivers them).
- Permissions. A feature (or an app) declares a permission and its default Concierge roles on the registry: `$registry->permission('workspace.settings.update', ['owner', 'admin'], capability: 'workspace.settings', abilities: ['settings.write'])`. The kit declares `workspace.settings.update` and `workspace.members.manage`. `php artisan kit:permissions:sync` creates the missing permissions and grants the defaults, re-runs change nothing, never revokes, and reports custom grants, undeclared permissions and default roles the app does not configure (skipped), and default roles it configures but has not created (exits nonzero). Roles stay Concierge's, per workspace; the kit adds no role system. `WorkspacePolicy` (`view`, `update`, `manageMembers`) checks active membership, the role grant in the workspace's team context and the permission's Pennant capability, all three. `Permissions::flags()` gives a page its `can` map from those checks. `Access::authorize()` decides an ability a permission replaces (`settings.write`) by the permission, not by ownership; other `.write` abilities stay owner-only. The settings page's `canWrite` comes from the policy. Run the sync after `migrate` on deploy. A default is granted once: the `access` feature's new `kit_permission_defaults` migration records which defaults the sync has applied, so a default someone removed is not granted again, and one that is new since the last sync is. `HandleInertiaRequests` shares the current workspace's `can` map. `composer test:permissions` (registry, sync, policy, flags) and `composer test:permissions-http` (settings update over HTTP on real Concierge tables and spatie teams: admin allowed after the sync, member 403, capability off 403) run on SQLite memory. Run in CI. Re-pinned: package `access` `sha256:5030011a…e38b0` → `sha256:26bbe931…86528` (a new migration stub; `kit:update` delivers it).
- Capabilities per workspace and person (#51, #52). A capability can be turned on or off for one workspace, or for one person in it, over the global switch. `php artisan kit:capability <workspace> [capability] [on|off|clear] [--user=] [--operator=] [--reason=]` lists or changes the overrides; the `access` feature's new `kit_capability_overrides` migration stores them. A capability that is off is absent everywhere, never shown as forbidden, and a registry guard checks the permissions that name one. Membership, permissions and overrides are read once per request.
- The shell: a dark bar with ghost controls, a split workspace switcher (one list, with leave in its menu), a back strip and breadcrumbs as a sub-bar (gretel, one crumb per page route in both URL forms), page titles as `{Page} · {Product}`, `FocusShell` for signed-in pages outside a workspace, `GuestShell` for guest pages and `FocusPage` for the page measure. The mark is the platform identity (`APP_NAME` and a configurable logomark), never a workspace name.
- Workspace URLs: tenants are marked with `@` (`/@{workspace}/...`, short paths, `/me/workspaces`), with one URL helper. The dashboard is the workspace root (`/@{workspace}`, short form `/`); `/dashboard` redirects (301).
- Pages as typed ViewModels: one shell share, `layout()` with navigation, titles and breadcrumbs, persistent section layouts, action descriptors in place of `can` maps and flags, and the `Page` container (boolean widths, states).
- Settings: a landing page of cards with a section sidebar, sections registered by providers, a `Placeholder` component and `Registry::placeholder` for a planned section, and a save that is always shown. Connections and the AI assistants page (approval descriptors and assistant cards) are Inertia pages.
- People: members and invitations in Settings with invite, change role, remove, resend and revoke through Concierge; transfer ownership (owner only, password confirmed again, the old owner becomes an admin); leave workspace; a transfer and leave in the General danger zone.
- Invitations: a branded email with the inviter's personal message, a specific subject and a preheader; an accept page that shows the workspace and inviter, signs in or creates the invited account, joins as the current account and says who invited you.
- Account pages under `/me`: profile with email re-verification, password, security with two-factor, devices and a security log. Deleting an account deletes what the kit remembers about the person.
- Avatars: a Media Library collection on the user, upload, replace and remove on `/me/profile`, served from the private media disk by a cached `/avatars/{token}` route; initials are the fallback.
- Brand: brand config, `kit:brand` assets, head links, branded mail with a footer from the registry, a private brand mode, accent companions, fill and mono styles, config-driven presets, a local-only `?brand=` switch and a 4.5:1 contrast guard. Mail address roles: replies go to support, with a privacy contact in the footer.
- First run: welcome steps, a dashboard welcome card, invitation forks and a one-click demo; the timezone is captured with a `tz` cookie, an auto-saving wizard step and the owner's workspace timezone; the no-workspace page names the product in the bar.
- Deploy: `kit:preflight` (with `--env-file` to rehearse a deploy, and Passport keys in any form a dashboard can hold), `/up` health checks, optimize registrations, and roles and permissions synced when migrations end.
- `Dialog` and `Modal` replace `ConfirmDialog` and `FormModal`; Invite and Change role are server modals. `Dialog` gains `@closed`, which fires once it has closed and returned focus. Also new: `Alert`, `Toolbar`, `BlockStack` settings cards, read-only input styling and an `autofocus` prop, a kit stylesheet with the pointer cursor, and release blueprint E for tey/concierge 0.8.

### Changed

- The workspaces feature requires tey/concierge `^0.8.1`; the default Concierge local sign-in is limited to the local environment.
- Forms are `FormActions` and `FormCard` on Inertia `Form` pages with a sticky status bar, a leave warning whenever a form holds unsaved input and confirmations on destructive actions; tables are `DataTable` over Concierge's `MembersIndex`; listings use the `QueryBuilder` and resource controllers, and invitations live under `/me`. Controller input-limit errors map to 400.
- Workspaces are ordered by their key, and a layout can name its own icon links.
- `kit:update` on an app that adopted features works per feature. Update each with `kit:update plan|apply --lineage=<feature>`, in dependency order; plain `kit:update` and `--target` are refused there and print the commands.
- `Modal` returns focus to its opener when it closes, and its Close button is 44px on phones. The phone sheet behind ComputedValue is labelled by its title, takes focus once it has opened and returns it on close.

### Fixed

- `kit:update apply` fails closed. A fresh apply that does not complete restores every planned file (created files and their empty directories are removed, changed files get their prior bytes back) and drops the intent's journal, so no files stay behind. A reopened intent still resumes.
- ScrollList keeps focus while it loads more: `Load more` uses `aria-disabled` and ignores clicks while busy instead of becoming `disabled`, so keyboard focus is not dropped to the page.
- Modal and Discard & close: the confirmation closes first and the modal closes after it, so focus returns to the opener rather than the page body (a plain Escape close did the same before).
- DataTable phone cards show their field labels (#55). The label is chosen by visible column position instead of being the first child of every cell; the title column and the action labels stay hidden.
- A security log that cannot be written never blocks a sign-in; a scrubbed security-log failure is reported. Input-limit errors register only on the framework handler, so artisan boots under Collision.
- Fixes to the first release of these pages: modal layering, the People member sort, bad table queries and modal redirects; the home crumb is the workspace root; breadcrumb links, the personal chooser and settings sections.
- A host that adopted only some features boots only those. `FeaturesServiceProvider` registered the `/up` health checks, the mail brand and the post-migrate `CatalogSync` whatever was adopted, so a core-only host answered `/up` with 500 ("the table workspaces is missing"), had `mail.from` and `mail.reply_to` rewritten and ran a sync it had no catalog for. Now the health checks require `workspaces` and `concierge_memberships` only with the workspaces feature, `roles` only with access and `kit_meta` only with core, and skip the brand placeholders on an unbranded host; the brand reaches mail (and is judged by `/up`) only with session-ui, or when `kit.brand_mail` is `true` (`false` turns it off for session-ui); `CatalogSync` is registered only with access. Nothing adopted registers no health listener. `php tests/HostBootCheck.php` boots core-only, nothing-adopted and full hosts on SQLite memory. Re-pinned: package `core` `sha256:77383e5f…ac422` → `sha256:07be2974…4983c`.
- Core migrates alone. `audit_events.workspace_id` was `foreignId(...)->constrained()` in the core migration, so a core-only host failed on Postgres (no `workspaces` table; SQLite let it through). Core now creates it as an indexed `unsignedBigInteger`, and the `workspaces` feature's new migration `0001_01_02_000204_constrain_audit_events_workspace_id` adds the foreign key to `workspaces` when it is missing. A database that already has the key (every host that ran the old core migration with workspaces) is left as it is; `down` changes nothing. `Audit::write` is unchanged. Checked on Postgres: core alone migrates with no key, adding workspaces adds it (an unknown workspace is refused), a re-run is a no-op, and an existing full host's keys are unchanged.
- `Overlay/Modal` types its package instance by the one method it calls (`close`), so `vue-tsc` no longer fails where `@inertiaui/modal-vue` 3.1.2 ships no declaration for its Modal component; unused refs and optional-prop defaults that tripped stricter compiler options are gone.
- `Form/Button` no longer needs a `bar` variant in the host's `components/ui/button`: `bar` renders the standard `ghost` variant with the shell bar's foreground colour classes. Props and `ButtonProps` are unchanged.
- Core's `requires.npm` carries real ranges instead of `*`: `@inertiaui/modal-vue` `^3.1.2`, `@lucide/vue` `^1.0.0`, `@tanstack/vue-table` `^8.0.0` (9 breaks `DataTable`). Still informational: `kit:add` does not install them. Re-pinned: package `core` `sha256:e84aceae…` → `sha256:8354c2cf…`, `workspaces` `sha256:ed0a9139…` → `sha256:8aa53c04…` (a new migration stub; `kit:update` delivers it).
- Core declares what its components import. `requires.npm` lists `@lucide/vue` and `@tanstack/vue-table` (informational; `kit:add` does not install them) and `requires.host_ui` lists the host-owned `spinner` component (`@/components/ui/spinner`). `DataTable` stays exported from `@kit/ui`, so existing imports keep working.

### Security

- A workspace the person is not a member of is no longer read for display. `MemberWorkspaces::workspace()` used to fall back to any workspace by id, so a page could show the name or slug of a workspace the signed-in person does not belong to. It now returns only the person's own active workspaces (null otherwise, and for no person). `WorkspaceUrl::currentId()` is documented as not authorization; the new `WorkspaceUrl::currentMemberId()` is the same id only for an active member, and the title, crumbs, shell, settings nav and home redirect use it. `WorkspaceUrl::slug()` (and so `full`, `to` and `shareable` with an int) refuses an id the signed-in person is not in with `workspace_not_found` instead of building a link with an empty slug; in the console with no one signed in (mail, queue, commands) the id resolves unscoped and is refused only when unknown, while a guest HTTP request, or any matched route in a long-lived worker, is refused. Pass a `Workspace` for a link outside a session. Operations still authorize, and a non-member and an unknown slug are refused alike (404). `composer test:workspace-guard` runs on SQLite memory. Run in CI.

## v0.1.5

### Added

- Font sets (#43). `kit.fonts` (`KIT_FONTS`, default `instrument`) names one of three sets: `instrument`, `instrument-inter` or `hanken`. `<x-kit::fonts />` in the layout head emits that set's fonts.bunny.net links and a `:root` block with `--font-sans`, `--font-serif` (display), `--font-mono` and `--font-display-weight`, with system fallbacks. An unknown set name is refused. `composer test:fonts` renders each set, checks the refusal and checks that pages name no font family but those variables. Run in CI.

## v0.1.4

### Fixed

- The `user_model` host step also checks the trait (#40). A user model that implements `Tey\Concierge\Contracts\Member` without using `HasWorkspaces` (through `class_uses_recursive`) is unmet, and the step says which half is missing. `composer test:install` covers a User with the contract only: the preview lists the step as unmet and the apply refuses.
- Host step validation accepts the `implements` and `uses` keys in any order (#41), and still refuses a missing, extra or non-string key. `composer test:catalog` covers both orders and each refusal.

## v0.1.3

### Fixed

- `kit:add workspaces` names the user model host step (#36). The `workspaces` manifest declares it in a new optional `host_steps` field: the user model must implement `Tey\Concierge\Contracts\Member`, through the kit's `HasWorkspaces` trait. `kit:add` checks it by reflection. It checks that `kit.models.user` (else the `users` auth provider's model) and the `concierge.models.user` the app will run with name the same model, and that the model implements the contract. Until then the preview lists the step as unmet (`host step (unmet)`, and `unmet` in `--json`) with the exact lines to add, and `--apply` and `--resume` refuse. Kit never writes `app/Models/User.php`. Re-pinned: package `workspaces` `sha256:7d57c61a…87926` → `sha256:e3b16619…3976a`.
- Adopted features register in an app set up by `kit:install`. Package providers register before the app's own, so `KitHostServiceProvider` was not yet bound when the kit read the adopted features, and nothing registered. Concierge then failed `php artisan migrate`. `FeaturesServiceProvider` now falls back to `kit-lifecycle.app_id`.
- `composer test:install` covers both: on a fresh app the step is listed and the apply refused. With the lines added, the apply completes and `php artisan migrate` succeeds on SQLite memory. The fresh-app fixture gains Laravel's users and cache migrations. The AdoptCheck host app's `User` now implements `Member`.

## v0.1.2

### Added

- `php artisan kit:install` sets up the host binding, so `kit:add` works in a fresh app (#34). It writes app-owned files from stubs in `resources/install`: `app/Kit/KitHost.php` (a `LifecycleHost` and `CatalogHost` on the package catalog), a fail-closed operation check in `app/Kit/operations.php`, `config/kit-lifecycle.php` (verification policy; app id from `app.name`), `config/kit-executor.json` from `Lifecycle::runtime()`, and `app/Providers/KitHostServiceProvider.php`. It appends the provider to `bootstrap/providers.php` only when missing, prints what it wrote and what to review, refuses to overwrite any existing file, and a second run changes nothing.
- `composer test:install` on a fresh-Laravel-shaped fixture with no host binding: `kit:install` then `kit:add workspaces` previews, applies on SQLite memory, a second install is a no-op, an existing `app/Kit/KitHost.php` is refused, and `kit:add` still refuses without it. Run in CI.
- README: a quick start at the top.

## v0.1.1

### Changed

- `kit:add` claims existing files only from an explicit, reviewed list (#26). v0.1.0 claimed every identical pre-existing file implicitly. Now the preview lists them as `claimable`, and the apply is refused until each one is listed with `--claim=<path>` (repeatable or comma-separated). Only listed paths reach Mod's `claim:`. The claim list is part of the plan identity, so a reviewed plan can't change silently. A listed file with different bytes stays a conflict, and a claim no feature being added delivers is refused.
- `kit:add --resume --intent=<id>` finishes the interrupted feature, then every remaining feature of the original request in requires order (#28). It prints which features are done and which remain, and exits nonzero unless every one completed. A resume whose intent has no pending record for the next feature is refused plainly.

### Fixed

- A `pending:<lineage>` refusal from `kit:add` or `kit:update` now prints the pending lineage, its intent and the exact `--resume --intent=<id>` command to run, or where to find the intent, and exits nonzero (#27).
- Tests cover a differing unowned pre-existing file (refused, no write), `--resume` without `--intent` (nonzero, clear refusal), explicit claims, the pending hint and multi-feature resume (#29).

## v0.1.0

### Add starter features to an existing app

The first tey/kit release. `composer require tey/kit`, then `php artisan kit:add <features>` previews and applies the starter's features (core, workspaces, access, settings, session-ui, mcp) one Mod 0.9 lineage per feature, claiming every identical existing file without asking (explicit from v0.1.1) and refusing to overwrite edits. `kit:update` upgrades each feature after `composer update tey/kit`; `kit:status` and `kit:list` report.

### Changed

- Requires released `tey/mod` ^0.9 and `tey/concierge` ^0.7.3. Release fixtures A–D and the v0.1 feature fixture keep the single-lineage `Lifecycle` path, which now reads Mod 0.9's per-lineage installed records.
- Re-pinned for Mod 0.9: the A–D manifests and the v0.1 `foundation` feature now require `tey/mod` ^0.9 instead of ^0.8. The package `workspaces` feature requires `tey/concierge` ^0.7.3 instead of exactly 0.7.2. Old to new: A `sha256:686b417b…5c74b` → `sha256:a59a38d4…c8260`, B `sha256:857fc187…2b3b` → `sha256:53e31b60…74d59`, C `sha256:18e53f09…7bdb` → `sha256:8699fd47…caf73`, D `sha256:777333b1…dd0f` → `sha256:0bab54b8…83672`; v0.1 `foundation` `sha256:40bbc9be…3541` → `sha256:a8f47c15…21312`, v0.1 all features `sha256:db4358fe…956675` → `sha256:40df4082…c9b98`; package `workspaces` `sha256:068735ea…45d5ba` → `sha256:7d57c61a…87926`.
- Mod 0.9 rejects dot-leading `hostOwned` prefixes (`.env`, `.env.example`). Until Mod 0.9.1, those are left out of the Mod artifact and enforced kit-side only.
- Renamed from `tey/starter-blueprint` to `tey/kit`. This package has never been published and nothing depends on it, so there are no aliases. Namespace `Tey\StarterBlueprint` is now `Tey\Kit`, `BlueprintServiceProvider` is `KitServiceProvider`, the config key `starter-blueprint` is `kit`, `starter:maintain` is `kit:update` (same arguments and options), and the scaffold `tey/starter-foundation` (command `starter:foundation`) is `tey/kit` (command `kit:foundation`). Other class names are unchanged.
- Pinned identities changed with the scaffold id: A `sha256:21bd1704…45e2` → `sha256:686b417b…5c74b`, B `sha256:70af6427…726c` → `sha256:857fc187…2b3b`, C `sha256:85405850…a3ff` → `sha256:18e53f09…7bdb`, D `sha256:a85ea6fe…7aaf` → `sha256:777333b1…dd0f`; feature `foundation` `sha256:8e2e55ee…4054` → `sha256:40bbc9be…3541`, `defaults` `sha256:fb252b8b…2e43` → `sha256:71662b1b…ec7f6`; all features `sha256:a7324f25…475b9e` → `sha256:db4358fe…956675`.
- CI runs every `composer test:*` script on PHP 8.4 and 8.5, and a Privacy job.

### Added

- Per-feature lineages on Mod 0.9 (`Lineages`): each feature installs as its own lineage, `tey/kit:<feature>`. Feature requires are checked kit-side against the installed versions and passed to Mod as `requires:<id>` outcomes; `host_owned` becomes Mod's `hostOwned`; `conflicts` stay kit-side.
- `kit:add <features...>`: previews by default (plan identity, per-file create/claim/conflict, missing packages, host steps) and writes nothing. `--apply --expected-plan=<id> [--intent=<id>]` adds the features in requires order, one lineage each, and stops at the first failure. `--resume --intent=<id>` finishes it. Every identical pre-existing file is claimed implicitly, without a write; v0.1.1 claims only listed files. Re-adopting is a no-op, and nothing is ever removed.
- `kit:update --lineage=<feature>`: plan, apply or resume one adopted feature's lineage. Refused while any lineage has an unfinished update. The original is rebuilt from the installed record, so an app upgrades to a new catalog version after `composer update tey/kit` without the old catalog.
- `FeaturesServiceProvider` adopts the installed lineages (read for `kit.app_id`, else the bound host's app id); `kit.features` stays an explicit override.
- `composer test:adopt` on a minimal non-starter host app fixture, run in CI.
- `kit:status` reports every installed lineage (`lineages`: name, version, identity, features, file states) instead of one `artifact`; `blueprint_features` is the union.
- `kit:list`: prints the catalog's features with what each requires and owns. Read-only.
- `Blueprint::entries()`: the same listing as data.
- `bin/privacy-check.sh`, `AGENTS.md` and `CLAUDE.md`.
- `Catalog`: a feature catalog outside the package, with its own pinned identities. `Catalog::at($root, $pins, $basePin)` builds one, `Catalog::package()` is this package's own. `Blueprint::features()`, `Blueprint::all()` and `Blueprint::featureIds()` take an optional catalog and default to the package catalog. An external catalog's identities are checked as strictly as the package's.
- `files_from` in a feature manifest: a tree of stubs expands into generated files, sorted, with symlinks, escapes and duplicate targets refused. The feature identity covers every expanded stub.
- `CatalogHost`: a `LifecycleHost` that also implements it supplies the catalog `kit:update` builds its blueprints from.
- A seven-feature fixture catalog and `tests/CatalogCheck.php`, run in CI.

## starter-blueprint v0.1.0 (predecessor package)

### Added

- Per-feature manifests, `foundation` and `defaults`, each declaring its owned files, requirements, conflicts and host-owned paths. Every feature is content-addressed into the blueprint's source reference, and the whole app is all features.
- First adoption with no existing baseline, and add-only upgrades as the feature selection grows. Removing a feature is refused with a clear message.
- `starter:maintain {plan|apply|resume}` with `--original`, `--target`, `--features`, `--original-features`, `--intent`, `--expected-plan` and `--exclusive-checkout`. Every refusal or incomplete run exits nonzero.
- The `tey/starter-foundation` scaffold for previewing and generating the files through Mod's public scaffolds.
- The `LifecycleHost` contract an app implements for its app ID, bindings, input files and operation check, plus executor provenance and input fingerprints bound into each run.
- An upgrade's original must equal the installed artifact exactly, metadata included, or it is refused before Mod runs.
- Pinned release fixtures A–D: A `sha256:21bd1704…45e2`, B `sha256:70af6427…726c`, C `sha256:85405850…a3ff`, D `sha256:a85ea6fe…7aaf`; feature `foundation` `sha256:8e2e55ee…4054`, `defaults` `sha256:fb252b8b…2e43`.
- Requires `tey/mod` ^0.8 and `tey/concierge` ^0.7.2. CI proves the lifecycle on PHP 8.4 and 8.5 against the released packages: first adoption, plan and apply, additive upgrade, refused removal, an unowned path, resume and a cold retry. Adopting into an app that already has files the blueprint would own is refused until Mod can claim existing files.
