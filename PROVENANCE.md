# Provenance

One section per UI component, in the format the specs set. The form set below was written before the batch 1 specs arrived, so each entry is **interim**: the component is not yet built to its spec (surface, browser tests, `useFormControl` wiring, baselines) and is renamed onto the spec's name when it is (Input to InputText, Textarea to InputTextarea, Checkbox to InputCheckbox, Select to SimpleSelect). "Reviewed" stays pending until Jasper's OK is relayed.

### Field (`resources/features/core/components/Kit/Form/Field.vue.stub`)
- Author: starter · live shell, 2026-10-20
- Spec: none yet (interim; will map to the spec of the same role)
- Sources: Laravel Vue starter kit (MIT, components/ui/label); fresh wrapper; Reka UI part: Reka UI (MIT, Label, via the starter's wrapper)
- Statement: "Written without reading Tailwind Plus or the reference library's source; only the spec and baseline screenshots were used." (No spec existed yet: written from the cleared sources above.)
- Tests: tests/KitUiTest.php › test_kit_pages_import_ui_only_from_the_kit_alias (starter); the kit's starter catalog check for classes and imports
- Reviewed: pending

### Input (`resources/features/core/components/Kit/Form/Input.vue.stub`)
- Author: starter · live shell, 2026-10-20
- Spec: none yet (interim; will map to the spec of the same role)
- Sources: Laravel Vue starter kit (MIT, components/ui/input); fresh wrapper; Reka UI part: none (native input)
- Statement: "Written without reading Tailwind Plus or the reference library's source; only the spec and baseline screenshots were used." (No spec existed yet: written from the cleared sources above.)
- Tests: tests/KitUiTest.php › test_kit_pages_import_ui_only_from_the_kit_alias (starter); the kit's starter catalog check for classes and imports
- Reviewed: pending

### Textarea (`resources/features/core/components/Kit/Form/Textarea.vue.stub`)
- Author: starter · live shell, 2026-10-20
- Spec: none yet (interim; will map to the spec of the same role)
- Sources: fresh; classes follow the Laravel Vue starter kit (MIT, components/ui/input); Reka UI part: none (native textarea)
- Statement: "Written without reading Tailwind Plus or the reference library's source; only the spec and baseline screenshots were used." (No spec existed yet: written from the cleared sources above.)
- Tests: tests/KitUiTest.php › test_kit_pages_import_ui_only_from_the_kit_alias (starter); the kit's starter catalog check for classes and imports
- Reviewed: pending

### Select (`resources/features/core/components/Kit/Form/Select.vue.stub`)
- Author: starter · live shell, 2026-10-20
- Spec: none yet (interim; will map to the spec of the same role)
- Sources: fresh; Reka UI part: Reka UI (MIT, SelectRoot, SelectTrigger, SelectValue, SelectPortal, SelectContent, SelectViewport, SelectItem, SelectItemText, SelectItemIndicator)
- Statement: "Written without reading Tailwind Plus or the reference library's source; only the spec and baseline screenshots were used." (No spec existed yet: written from the cleared sources above.)
- Tests: tests/KitUiTest.php › test_kit_pages_import_ui_only_from_the_kit_alias (starter); the kit's starter catalog check for classes and imports
- Reviewed: pending

### TimezoneSelect (`resources/features/core/components/Kit/Form/TimezoneSelect.vue.stub`)
- Author: starter · live shell, 2026-10-20
- Spec: none yet (interim; will map to the spec of the same role)
- Sources: fresh (over Select and Intl.supportedValuesOf); Reka UI part: Reka UI (MIT, as Select)
- Statement: "Written without reading Tailwind Plus or the reference library's source; only the spec and baseline screenshots were used." (No spec existed yet: written from the cleared sources above.)
- Tests: tests/KitUiTest.php › test_kit_pages_import_ui_only_from_the_kit_alias (starter); the kit's starter catalog check for classes and imports
- Reviewed: pending

### InputCheckbox (`resources/features/core/components/Kit/Form/InputCheckbox.vue.stub`; `Form/Checkbox.vue.stub` is its deprecated alias until 0.4)
- Renamed from Checkbox in 0.3; the component is unchanged
- Author: starter · live shell, 2026-10-20
- Spec: none yet (interim; will map to the spec of the same role)
- Sources: Laravel Vue starter kit (MIT, components/ui/checkbox); fresh wrapper; Reka UI part: Reka UI (MIT, CheckboxRoot, CheckboxIndicator, via the starter's wrapper)
- Statement: "Written without reading Tailwind Plus or the reference library's source; only the spec and baseline screenshots were used." (No spec existed yet: written from the cleared sources above.)
- Tests: tests/KitUiTest.php › test_kit_pages_import_ui_only_from_the_kit_alias (starter); the kit's starter catalog check for classes and imports
- Reviewed: pending

### InputSwitch (`resources/features/core/components/Kit/Form/InputSwitch.vue.stub`)
- An on/off switch with InputCheckbox's API: `id` (required), `name`, `value`, `disabled`, `invalid`, `description`, `v-model` (boolean), the label in the default slot, caller attributes on the switch and `class` on the row, the Field's description and error through `aria-describedby`, and the locked (read-only) state. A `role="switch"` button with `aria-checked`; the label toggles it, Space and Enter too. With `name` inside a form it submits as a checkbox does (`name=on`, or `value`, while on); without `name` it submits nothing. Disabled keeps its label and description at full contrast (muted track, `cursor-not-allowed`, no opacity).
- Author: kit, 2026-11-09
- Spec: none yet (interim; will map to the spec of the same role)
- Sources: fresh wrapper, written to match InputCheckbox; Reka UI part: Reka UI (MIT, SwitchRoot, SwitchThumb), used directly because the Laravel Vue starter kit ships no `components/ui/switch`; track and thumb classes after shadcn-vue's Switch (MIT), without its disabled opacity.
- Statement: "Written without reading Tailwind Plus or the reference library's source; only the spec and baseline screenshots were used." (No spec existed yet: written from the cleared sources above.)
- Tests: browser/run.mjs › the seven InputSwitch checks (`?switch`, light and dark): click, label and Space, locked, aria-checked, FormData named and unnamed, disabled, its description and a Field's error, axe with contrast
- Reviewed: pending

### Button (`resources/features/core/components/Kit/Form/Button.vue.stub`)
- Author: starter · live shell, 2026-10-20
- Spec: none yet (interim; will map to the spec of the same role)
- Sources: Laravel Vue starter kit (MIT, components/ui/button); fresh wrapper; Reka UI part: none
- Statement: "Written without reading Tailwind Plus or the reference library's source; only the spec and baseline screenshots were used." (No spec existed yet: written from the cleared sources above.)
- Tests: tests/KitUiTest.php › test_kit_pages_import_ui_only_from_the_kit_alias (starter); the kit's starter catalog check for classes and imports
- Reviewed: pending

### FormActions (`resources/features/core/components/Kit/Form/FormActions.vue.stub`)
- Author: starter · live shell, 2026-10-20
- Spec: none yet (interim; will map to the spec of the same role)
- Sources: fresh; Reka UI part: none
- Statement: "Written without reading Tailwind Plus or the reference library's source; only the spec and baseline screenshots were used." (No spec existed yet: written from the cleared sources above.)
- Tests: tests/KitUiTest.php › test_kit_pages_import_ui_only_from_the_kit_alias (starter); the kit's starter catalog check for classes and imports
- Reviewed: pending

### Section (`resources/features/core/components/Kit/Form/Section.vue.stub`)
- Author: starter · live shell, 2026-10-20
- Spec: none yet (interim; will map to the spec of the same role)
- Sources: fresh; Reka UI part: none
- Statement: "Written without reading Tailwind Plus or the reference library's source; only the spec and baseline screenshots were used." (No spec existed yet: written from the cleared sources above.)
- Tests: tests/KitUiTest.php › test_kit_pages_import_ui_only_from_the_kit_alias (starter); the kit's starter catalog check for classes and imports
- Reviewed: pending

## Shell pieces (`session-ui`)

### Breadcrumbs, EnvPill, UserAvatar, PrimaryNav (`resources/features/session-ui/pages/Workspace/Partials/`)
- Author: starter · live shell, 2026-10-20
- Spec: none (not in batch 1)
- Sources: fresh
- Statement: "Written without reading Tailwind Plus or the reference library's source; only the spec and baseline screenshots were used." (No spec existed: written fresh.)
- Tests: tests/BreadcrumbsTest.php, tests/UrlConventionTest.php (starter)
- Reviewed: pending

### UserMenu, WorkspaceSwitcher, ShellDrawer, and the header layout in Layout.vue (`resources/features/session-ui/pages/Workspace/`)
- Author: starter · live shell, 2026-10-20
- Spec: none (not in batch 1)
- Sources: Tey Labs original: an internal design pass (2026-10-14), built on Laravel Vue starter kit (MIT) shadcn-vue primitives (dropdown-menu, sheet), over Reka UI (DropdownMenu*, Dialog*), re-exported through `@kit/ui`
- Statement: "Written without reading Tailwind Plus or the reference library's source; only the spec and baseline screenshots were used." (No spec existed: written from the sources above.)
- Tests: tests/UrlConventionTest.php, tests/SettingsLandingTest.php, tests/Browser/SignIn.php (starter)
- Reviewed: Jasper, 2026-10-20 (kept as is; no rewrite)

### FocusPage (`resources/features/core/components/Kit/Layout/FocusPage.vue.stub`)
- Author: starter · live shell, 2026-10-20
- Spec: none (the page-measure primitive Jasper asked for)
- Sources: Tey Labs original (internal app), ported; a size lookup (`xs` to `xl`) from the original, converted to a static class map with the shell owning the gutters, so no padding of its own
- Statement: "Written without reading Tailwind Plus or the reference library's source; only the spec and baseline screenshots were used." (Ported from Tey Labs code, which Jasper pointed at to read.)
- Tests: tests/KitUiTest.php › test_focus_page_sizes_are_a_static_lookup (starter)
- Reviewed: pending

### Page (`resources/features/core/components/Kit/Layout/Page.vue.stub`)
- Author: starter · live shell, 2026-10-20
- Spec: none (the page container Jasper asked for: title, actions, width, states)
- Sources: Tey Labs original (internal app), ported: the FocusPage size lookup above, now internal, under a header and state slots written fresh
- Statement: "Written without reading Tailwind Plus or the reference library's source; only the spec and baseline screenshots were used."
- Tests: tests/KitUiTest.php › test_page_widths_are_a_static_lookup, test_every_kit_page_roots_in_page_and_fixed_content_declares_a_width (starter)
- Reviewed: pending

### PasswordInput (`resources/features/core/components/Kit/Form/PasswordInput.vue.stub`)
- Author: starter · live shell, 2026-10-20
- Spec: none (a password input with a show/hide toggle, on Reka's Toggle)
- Sources: Reka UI (MIT) and fresh; the starter's own hand-rolled version it replaces
- Statement: "Written without reading Tailwind Plus or the reference library's source; only the spec and baseline screenshots were used."
- Tests: tests/KitUiTest.php › test_hand_rolled_controls_live_only_in_kit_components (starter), the browser sign-in test
- Reviewed: pending

### AppearanceToggle (`resources/features/core/components/Kit/Appearance/AppearanceToggle.vue.stub`)
- Author: starter · live shell, 2026-10-20
- Spec: none (the header's light/dark switch, on Reka's Toggle)
- Sources: Reka UI (MIT) and fresh; the starter's own hand-rolled version it replaces
- Statement: "Written without reading Tailwind Plus or the reference library's source; only the spec and baseline screenshots were used."
- Tests: tests/KitUiTest.php › test_hand_rolled_controls_live_only_in_kit_components (starter), the browser sign-in test
- Reviewed: pending

### AppearanceChoice (`resources/features/core/components/Kit/Appearance/AppearanceChoice.vue.stub`)
- Author: starter · live shell, 2026-10-20
- Spec: none (the light/dark/system choice, on Reka's ToggleGroup)
- Sources: Reka UI (MIT) and fresh; the starter's own hand-rolled version it replaces
- Statement: "Written without reading Tailwind Plus or the reference library's source; only the spec and baseline screenshots were used."
- Tests: tests/KitUiTest.php › test_hand_rolled_controls_live_only_in_kit_components (starter), the browser sign-in test
- Reviewed: pending

### useAppearance (`resources/features/core/components/Kit/Appearance/useAppearance.ts.stub`)
- Author: starter · live shell, 2026-10-20
- Spec: none (the appearance setting (storage, cookie, theme class))
- Sources: Laravel Vue starter kit (MIT), moved into the kit
- Statement: "Written without reading Tailwind Plus or the reference library's source; only the spec and baseline screenshots were used."
- Tests: tests/KitUiTest.php › test_hand_rolled_controls_live_only_in_kit_components (starter), the browser sign-in test
- Reviewed: pending

### SectionIcon (`resources/features/core/components/Kit/Layout/SectionIcon.vue.stub`)
- Author: starter · live shell, 2026-10-20
- Spec: Settings design (landing card grid and a sidebar inside sections); screenshots used for comparison only, no reference-library source opened
- Sources: fresh, with Lucide icons (ISC) and Tailwind utilities
- Statement: "Written without reading Tailwind Plus or the reference library's source; only the spec and baseline screenshots were used."
- Tests: tests/SettingsLandingTest.php and the browser sign-in test (starter)
- Reviewed: pending

### SettingsFrame (`resources/features/core/components/Kit/Layout/SettingsFrame.vue.stub`)
- Author: starter · live shell, 2026-10-20
- Spec: Settings design (landing card grid and a sidebar inside sections); screenshots used for comparison only, no reference-library source opened
- Sources: fresh, with Lucide icons (ISC) and Tailwind utilities
- Statement: "Written without reading Tailwind Plus or the reference library's source; only the spec and baseline screenshots were used."
- Tests: tests/SettingsLandingTest.php and the browser sign-in test (starter)
- Reviewed: pending

### Avatar (`resources/features/core/components/Kit/Layout/Avatar.vue.stub`)
- Author: starter · live shell, 2026-10-20
- Spec: Avatar upload (the photo or initials; a file chooser)
- Sources: fresh, with Tailwind utilities
- Statement: "Written without reading Tailwind Plus or the reference library's source; only the spec and baseline screenshots were used."
- Tests: tests/AvatarTest.php and the browser sign-in test (starter)
- Reviewed: pending

### FileInput (`resources/features/core/components/Kit/Form/FileInput.vue.stub`)
- Author: starter · live shell, 2026-10-20
- Spec: Avatar upload (the photo or initials; a file chooser)
- Sources: fresh, with Tailwind utilities
- Statement: "Written without reading Tailwind Plus or the reference library's source; only the spec and baseline screenshots were used."
- Tests: tests/AvatarTest.php and the browser sign-in test (starter)
- Reviewed: pending

### People page (`resources/features/session-ui/pages/Workspace/Settings/People/Page.vue.stub`)
- Author: starter · live shell, 2026-10-20
- Spec: People (settings): members, pending invitations, invite with a role, change role, remove, resend, revoke; Concierge owns the rules
- Sources: fresh, from the kit's own components (Page, SettingsFrame, Section, Field, Input, Select, Button, Avatar); no reference-library source opened
- Statement: "Written without reading Tailwind Plus or the reference library's source; only the spec and baseline screenshots were used."
- Tests: tests/PeopleTest.php and tests/SettingsFormsTest.php (starter)
- Reviewed: pending

### Invitation page (`resources/features/session-ui/pages/Auth/Invitation/Show/Page.vue.stub`)
- Author: starter · live shell, 2026-10-21
- Spec: the invite-accept screen: the workspace and inviter, sign in or create the account the invitation is for, accept; a clear page for an expired, withdrawn, used or unknown link
- Sources: fresh, from the kit's own components (Page, Field, Input, PasswordInput, Button); no reference-library source opened
- Statement: "Written without reading Tailwind Plus or the reference library's source; only the spec and baseline screenshots were used."
- Tests: tests/InvitationAcceptTest.php (starter)
- Reviewed: pending

### FormActions, FormCard and ConfirmDialog (`resources/features/core/components/Kit/Form/`)
- Author: starter · live shell, 2026-10-21
- Spec: the form patterns (a six-column card, a status-then-Cancel-then-Save bar, sticky and tinted only while pinned, a leave-page warning, a confirmation for every destructive action)
- Sources: Tey Labs original: internal form patterns (2026-10), built on Reka UI
- Statement: "Written without reading Tailwind Plus or the reference library's source; only the spec and baseline screenshots were used."
- Tests: tests/SettingsFormsTest.php and tests/Browser/FormActions.php (starter)
- Reviewed: pending

### FormFieldset (`resources/features/core/components/Kit/Form/FormFieldset.vue.stub`)
- Author: starter · live shell, 2026-10-21 (plain block); rebuilt for kit 0.3, 2026-10-26
- Spec: the FormFieldset spec (a native fieldset and legend, title as a heading at `level`, description, hidden legend, rule or space separators, `fullwidth`, locked only through LockedForm), with the owner's rulings: the title inside the legend, the description outside it wired by `aria-describedby`, `foreground` and `muted-foreground` tokens
- Sources: clean-room from the spec only; no other fieldset component's source was read. Fresh Tailwind utilities (a `fieldset ~ &` sibling variant for the separator); no Tailwind Plus source.
- Statement: "Written without reading Tailwind Plus or the reference library's source; only the spec was used."
- Tests: tests/StarterCatalogCheck.php (a native fieldset and legend heading, the described-by description, no locked or disabled prop, classes and imports); the SSR render of a throwaway exhibit was inspected for the DOM (not committed)
- Not covered: there is no browser test suite in this package (no showroom, no tests/Browser), so the spec's browser tests (legend above the grid at 390px and desktop, separators, spans, wrapping, light and dark baselines) are not executed here. The separator is a CSS sibling rule over `fieldset` elements, so a fieldset wrapped in its own LockedForm (a `div`) is not counted as a sibling and a raw `fieldset` sibling is. `legend` stays as a deprecated alias of `title` until 0.4.
- Reviewed: pending

### LockedForm, EditOnly and useLocked (`resources/features/core/components/Kit/Form/{LockedForm,EditOnly}.vue.stub`, `Form/useLocked.ts.stub`, `Form/locked.ts.stub`, and the locked branches of Input, Textarea, InputNumber, InputCheckbox, InputSelect, Select, FileInput, Repeater, FormCard, ActionBar and FloatingToolbar)
- Author: kit 0.3, 2026-10-26
- Spec: the LockedForm spec (a server-decided lock from a null save descriptor, read-only controls through context, hidden edit actions, the notice in place of FormActions, the pill's read-only label), with the owner's rulings: one notice per card, "View only" kept, a select stays a combobox with `aria-readonly`, the `muted` fill
- Sources: clean-room from the spec only; no other locked or read-only form's source was read. The context is Vue provide/inject; the pure state logic is a dependency-free module. Fresh Tailwind utilities; no Tailwind Plus source.
- Statement: "Written without reading Tailwind Plus or the reference library's source; only the spec was used."
- Tests: tests/js/locked.test.mjs (the lock from the descriptor and ancestors, the notices, the pill label, hidden edit descriptors, implicit submission, file sizes); tests/StarterCatalogCheck.php (exports, every control reads the context and locks with `readonly` or `aria-readonly`, never `disabled`); vue-tsc and an SSR render of a throwaway exhibit with a locked and an editable copy, inspected for `readonly`, `aria-readonly`, the hidden add, remove, move and EditOnly controls, the notices and the pill label (not committed)
- Not covered: there is no browser test suite in this package (no showroom, no tests/Browser), so the spec's browser tests (typing, Space, click and arrows leaving values unchanged, Tab order, text selection and copy, Enter sending no request, 390px, light and dark baselines) are not executed here, and screen-reader output is unproven. The root's `aria-describedby` is set once the first card has claimed the notice, so a server-side render lacks it until hydration. The kit has no rich text, switch or radio control, so those rows of the spec's table have no implementation. FileInput's current file comes from a new `current` prop (name, size, url), which the spec leaves to the host. The FloatingToolbar shows the read-only label only when it is inside the LockedForm.
- Reviewed: pending

### Account pages (`resources/features/session-ui/pages/Workspace/{Profile,Password,Security}/Edit/Page.vue.stub`, `Auth/TwoFactor`, `Auth/VerifyEmail`)
- Author: starter · live shell, 2026-10-21
- Spec: Account pages under /me: profile with email re-verification, password, security (two-factor with a confirmed setup, recovery codes, signed-in devices, the user's own security log) and the two-factor challenge
- Sources: fresh, on Fortify's own actions and features (MIT) and the kit's own components; no reference-library source opened
- Statement: "Written without reading Tailwind Plus or the reference library's source; only the spec and baseline screenshots were used."
- Tests: tests/AccountTest.php and tests/Browser/Account.php (starter)
- Reviewed: pending

### DataTable, RowActions and Dialog (`resources/features/core/components/Kit/{Table,Overlay}/`) and the server TableQuery (`src/Features/Core/Tables/`)
- Author: starter · live shell, 2026-10-21
- Spec: a server-driven index table (search, sort, filter, tabs with counts and pagination in the URL; each row's actions decided on the server; stacked cards on a phone), from a written pattern and `DataTable-spec.md`
- Sources: TanStack Table (MIT, headless, `@tanstack/vue-table`), spatie/laravel-query-builder (MIT), Reka UI (MIT) and the kit's own components; fresh Tailwind utilities on the markup; no reference-library source opened
- Statement: "Written without reading Tailwind Plus or the reference library's source; only the spec and baseline screenshots were used."
- Tests: tests/TableQueryCheck.php (kit), tests/PeopleTest.php and tests/Browser/People.php (starter)
- Reviewed: pending

### People index (`resources/features/session-ui/pages/Workspace/Settings/People/Page.vue.stub`)
- Author: starter · live shell, 2026-10-21
- Spec: Members and Invitations tabs rendering Concierge's MembersIndex as the kit's table, a change-role dialog and an invite dialog on Form + FormActions; no membership logic in the kit
- Sources: fresh, on Concierge's published table props and the kit's own components; no reference-library source opened
- Statement: "Written without reading Tailwind Plus or the reference library's source; only the spec and baseline screenshots were used."
- Tests: tests/PeopleTest.php and tests/Browser/People.php (starter)
- Reviewed: pending

### Repeater and InputNumber (`resources/features/core/components/Kit/Form/{Repeater,RepeaterRow,repeaterState,InputNumber,number}`; `Form/NumberInput.vue.stub` is InputNumber's deprecated alias until 0.4)
- Renamed from NumberInput in 0.3; the component is unchanged
- Author: a client app's proven candidates, graduated into the kit (2026-10-24); pointer drag removed so the kit takes no extra dependency
- Spec: the Repeater and NumberInput specs (native bracket-path rows with staged deletion and a nested level; exact-number strings with integer minor units, fixed-scale decimals and BigInt arithmetic)
- Sources: Tey Labs original on Vue, Inertia and Reka UI (MIT) and the kit's own Field and Dialog; fresh Tailwind utilities; no Tailwind Plus source
- Statement: "Written without reading Tailwind Plus or the reference library's source; only the spec and baseline screenshots were used."
- Tests: tests/js/number.test.mjs (node --test: number codec and Repeater error mapping)
- Reviewed: pending

### ScrollList (`resources/features/core/components/Kit/List/` and `src/Features/Core/Lists/`)
- Author: a client app's proven candidate, graduated into the kit (2026-10-24), with its app-specific row, empty state and dashboard classes replaced by kit-local ones
- Spec: the ScrollList target, cursor-only subset. NOT included from the spec: sorts, segments, totals, polling, page and simple paging modes, `ScrollWidgetViewModel`, `HasListItem` and typed-resource rows. The server half is a fixed-selection, count-free cursor list whose encrypted continuation binds viewer, workspace, list, selection and mode and fails closed (400) on replay or tampering
- Sources: Tey Labs original on Laravel cursor pagination, Inertia's infinite scroll and the kit's own Alert, Button and RowActions; fresh Tailwind utilities; no Tailwind Plus source
- Statement: "Written without reading Tailwind Plus or the reference library's source; only the spec and baseline screenshots were used."
- Tests: tests/ScrollListCheck.php (cursor round trip, replay across viewer/workspace/list/selection, tampering, scope, empty and error states)
- Reviewed: pending

### ComputedValue and the Explanation contracts (`resources/features/core/components/Kit/Explanation/`, `Kit/Overlay/Popover.vue.stub`, `src/Explanation/`)
- Author: kit graduation 0.10.1, 2026-10-24
- Spec: the ComputedValue spec and conformance rules 17 and 70
- Sources: graduated by copy from a client app's clean-room candidate, itself written from those prose contracts only; Vue, Reka UI (MIT), Laravel Data (MIT) and the kit's own Modal. No other explanation renderer was consulted. The fixture is synthetic. Changes on graduation: kit namespace and import paths, the kit Modal's own sheet and labelling in place of the candidate's host-specific Modal props, and a reflection generator in place of the TypeScript transformer, emitting the same output byte for byte.
- Host responsibilities: authorising descriptors and source links, exact arithmetic and reconciliation, immutable snapshots, preference POST authorisation, workspace scoping. The tests prove none of these, nor clipboard permissions, screen-reader quality or rendered layout.
- Tests: tests/ExplanationCheck.php, tests/explanation/working.test.mjs
- Reviewed: pending

### InputSelect (`resources/features/core/components/Kit/Form/InputSelect.vue.stub`, `Form/inputSelect.ts.stub`, `lang/en/ui.php`)
- Author: kit 0.3, 2026-10-25
- Spec: the InputSelect spec (final, with its migration table): single and multiple, search past 8 options, groups, remote filtering, clearable, select all, chosen first, create, read-only, phone sizing, and the 19 `select.*` strings
- Sources: fresh, on Reka UI's Combobox (MIT), Vue and lucide icons; only the spec and its migration table were read, no other select component's source
- Statement: "Written without reading Tailwind Plus or the reference library's source; only the spec and its migration table were used."
- Not covered: no browser tests in this package (no showroom or tests/Browser here); the spec's test list ran as headless Chromium renders against a throwaway Vite build, and screen-reader quality is unproven. Alt+ArrowDown opens on the chosen option, as Reka does, rather than leaving the highlight unset. The kit has no FormGroup yet: the label, help and error wiring follow Field. `readonly` is a prop, and since the LockedForm work it is also set by a locked LockedForm.
- Tests: tests/js/input-select.test.mjs
- Reviewed: pending

### FloatingToolbar, surface, ActionBar and SectionHeader (`resources/features/core/components/Kit/Layout/FloatingToolbar*.vue.stub`, `Layout/SectionHeader.vue.stub`, `Surface/`, `Action/`)
- Author: kit graduation, next minor, 2026-10-24
- Spec: the FloatingToolbar, ActionBar and SectionHeader specs; FloatingToolbar amended later (one row below `sm`, the dark popover surface and ring)
- Sources: FloatingToolbar, surface, ActionBar, ActionLabel, the action icons and the placement helpers graduated by copy from a client app's clean-room candidates (pattern inspiration only), with kit import paths and a kit descriptor type. Off the pill surface ActionBar composes ButtonGroup (below); on it, it keeps segments built here for the spec's inverse pill values. SectionHeader written here from its spec, with the candidate pane header only as precedent. Lucide (ISC), Reka UI and shadcn-vue dropdown menu (MIT), inertiaui modal (MIT). Fresh Tailwind utilities; no Tailwind Plus source.
- Tests: tests/js/actions.test.mjs; headless renders at 390px and 1280px in light and dark (not committed). No browser test suite: the spec's browser cases are not executed here.
- Reviewed: pending

### ButtonGroup (`resources/features/core/components/Kit/Action/ButtonGroup.vue.stub`)
- Author: kit graduation, next minor, 2026-10-24
- Spec: the ButtonGroup spec
- Sources: Jasper's own ButtonGroup component, attested, ported as is (props, slots, classes, attribute inheritance). Two substitutions: the menu panel and trigger run on the kit's own MenuPanel and MenuTrigger (below) with the same panel classes and offsets, and the chevron is Lucide (ISC). Its gray and white values were then replaced by the kit's `paper` and neutral outline tokens (kit.css, ButtonGroup.md "Tokens", a spec amendment), whose defaults are the old values, so the default theme renders byte for byte the same. No other source of the reference library was read.
- Tests: the kit's starter catalog check for classes and imports; headless renders (not committed). No browser test suite: the spec's browser cases are not executed here.
- Reviewed: pending

### Menu family: Dropdown, DropdownItem, DropdownLink, DropdownConfirm, DropdownAction, DropdownDelete, DropdownModalLink, DropdownMenu, ButtonDropdown (`resources/features/core/components/Kit/Menu/`, `Kit/Action/ButtonDropdown.vue.stub`)
- Author: kit graduation, next minor, 2026-10-24
- Spec: the Dropdown, DropdownItem, DropdownLink, DropdownConfirm, DropdownAction, DropdownDelete, DropdownModalLink, DropdownMenu and ButtonDropdown specs, and the shared MenuPanel contract
- Sources: the nine components above ported from the clean-room rebuild cleared for the kit (no other source of the reference library was read), with kit import paths, TypeScript and Lucide (ISC) in place of the source's icons. Their classes, props, slots and quirks are kept as specced. ButtonDropdown's menu structure comes from ButtonGroup (attested above). `MenuPanel`, `MenuTrigger`, `useMenuPanel` and `menuAlign` are written here from `MenuPanel.md` on the shadcn-vue dropdown menu and Reka UI (MIT); the confirmation dialog is the kit's `Dialog`; the modal link is inertiaui modal (MIT). Fresh Tailwind utilities; no Tailwind Plus source.
- Tests: `tests/js/menu.test.mjs` (edge placement); the kit's starter catalog check for classes and imports; headless renders and keyboard checks at 390px and 1280px in light and dark (not committed). No browser test suite: the spec's browser cases are not executed here.
- Reviewed: pending

### FluentMailMessage and MailConformance (`src/Mail/`, `resources/views/fluent-mail/`)
- Author: kit graduation, 0.3, 2026-10-26
- Spec: all mail is a Notification composed in PHP as ordered, escaped-by-default blocks (`docs/mail.md`)
- Sources: graduated from a client app's own mail composer, written by Tey Labs; built on Laravel's `MailMessage` and Markdown mail views (MIT). No third-party mail template source was read.
- Tests: tests/FluentMailCheck.php (kit)
- Reviewed: pending

### SplitPane, PaneScroll, PaneTabs, PaneToggle and BulkDrop (`resources/features/core/components/Kit/Layout/`, `Kit/Form/BulkDrop.vue.stub`, `Kit/Form/captureFiles.ts.stub`)
- Author: a client app's proven candidates, graduated into the kit (2026-10-24)
- Spec: the SplitPane spec ("Graduation: generic SplitPane and Pane parts") and the BulkDrop spec §9 (the shared visible Dropzone)
- Sources: Tey Labs originals on Reka UI's Splitter, ScrollArea and ToggleGroup (MIT), the kit's own Button, Modal and the host spinner, and lucide icons; fresh Tailwind utilities; no Tailwind Plus source. Changes on graduation: kit import paths; the preference write is a plain same-origin fetch (session cookie + XSRF token) in a testable `splitState.ts` instead of the app's JSON helper; the sheet returns focus once the native dialog has closed; PaneToggle draws the host's ghost button; the demo hint copy is replaced by one derived from `maxBytes`; an emptied input clears stale names and errors.
- NOT included: the spec's FileViewer (zoom, pan, inline PDF), files descriptors and the file policy route; any upload transport, queue or progress (BulkDrop emits files only); a server preference endpoint; debounced, ordered or retried preference writes; page-level paste/drop adapters
- Statement: "Written without reading Tailwind Plus or the client app's UI library source; only the spec and the candidate were used."
- Tests: tests/js/split-drop.test.mjs (storage precedence, preference payload, fallbacks, blocked storage, selection limits). Rendering, keyboard resize, the drawer and the dropzone were checked in a throwaway headless build, not in the kit's suites.
- Reviewed: pending

### Calendar (`resources/js/components/Kit/Calendar/`)
- Author: kit, HubCommons gap 7, 2026-12-10
- Spec: the route-driven calendar from a hub's bookings calendar (FullCalendar v7 under Inertia): the server's period, nav URLs and wall-clock events; emits only
- Sources: FullCalendar v7 (MIT, `@fullcalendar/vue3`, the host's dependency, passed in); the class-name options are forked from FullCalendar's own Shadcn registry "classic" flavour (MIT, `event-calendar-views.tsx`), moved onto the kit's tokens and tones; the kit's own Button, tones and clock. Fresh Tailwind utilities; no Tailwind Plus source.
- Tests: browser/run.mjs › Calendar (`?calendar`, light and dark, 1280 and 390px); `composer test:adoption-fixtures` (`calendar-hand-rolled`, `calendar-adopted`)
- Reviewed: pending

### ResourceBoard (`resources/js/components/Kit/Calendar/ResourceBoard.vue`, `ResourceBoardCell.vue`, `resourceBoard.ts`)
- Author: kit, harvested from a Tey Labs trades app's crew schedule, 2026-12-10
- Spec: the board as that app shipped it: beforeMove warn and refuse, "Move to…", slotBadge, cell labels and the phone list; emits only
- Sources: the app's own ResourceBoard (Tey Labs) on FullCalendar v7 (MIT, `@fullcalendar/vue3`, the host's dependency, passed in) and the kit's own Badge, Dropdown, DropdownItem, Dialog and avatarColor, with Reka UI's menu label (MIT). Changes on harvest: FullCalendar is a prop, the title is styled through FullCalendar v7's `toolbarTitleClass` instead of `.fc-*` selectors, every border names the border token, and the rows' default label is "Resource". Fresh Tailwind utilities; no Tailwind Plus source.
- Tests: browser/run.mjs › ResourceBoard (`?resource-board`, light and dark, 1280 and 390px); `composer test:adoption-fixtures` (`resource-board-hand-rolled`, `resource-board-adopted`)
- Reviewed: pending
