# The starter catalog

tey/kit ships the starter's features as its package catalog, `Catalog::package()`: `core`, `workspaces`, `access`, `settings`, `shell`, `session-ui`, `workspace-ui`, `mcp` and `notes`, in that canonical order. `notes` is opt-in (a host lists it in `kit.features`), and `session-ui` alone (without `workspace-ui`) is the sign-in only, needing just `core` and `shell`. Each feature has a manifest at `resources/features/<feature>/feature.json` and its stubs beside it. Its identity is pinned in `Catalog::FEATURES` (and checked again in `tests/StarterCatalogCheck.php`).

The v0.1 `foundation` and `defaults` features and the A–D releases are regression fixtures only (`tests/fixtures/v01`, `resources/releases`). They are not in this catalog.

## Library or generated

A generated file becomes the app's own once written, and since 0.18 nothing updates it, so a later fix to its stub never reaches it. So the rule is: **library by default; generate only what an app is not expected to edit, or what must live in the app to work at all.**

| Kind | Where | Why |
|---|---|---|
| Classes: models, operations, controllers, middleware, MCP tools, data objects, providers, the registry | Library: `src/Features/<Feature>`, `Tey\Kit\Features\...` | Apps extend them (models, controllers and operations aren't `final`) or configure them. Updates arrive through Composer. |
| Routes | Library: `src/Features/<Feature>/routes/*.php` | Routes are what apps tweak most. A generated route file would miss every later fix. Configure them through `kit.routes.<feature>`. |
| Config defaults | Library: `config/kit.php` and `config/defaults/<package>.php` | Apps customise config all the time, so no feature generates any. `FeaturesServiceProvider` merges `kit.php`; each feature's provider lays its package defaults over the package's own (`Core\Defaults`). |
| Migrations | Library: `database/migrations/<feature>` in the package (since 0.18) | Laravel runs them from the package. An app's copy in `database/migrations/kit/<feature>` under the same name, or under a stamped `<stamp>_<order>_<name>.php` name, loads in place of the package's. A released migration is never edited; a fix is a new migration. Each is prefixed `0001_01_02_000NXX_`, where N is the feature's place in the requires order (core 1, workspaces 2, access 3, settings 4, session-ui 5, mcp 6, notes 7), so they run after the host's `0001_01_01_*` migrations and a later feature can never reorder foreign keys. |
| Vue pages and components | Generated: `resources/js/pages/<Resource>/<Action>/Page.vue`, with PascalCase folders and `Partials/` for page-local pieces | Unstyled starting points that the app's Vite build compiles: native elements, no authored class names, no `<style>`. Copy them rather than editing them. |

### Per feature

| Feature | Requires | Library classes | Generated files |
|---|---|---|---|
| core | – | 7: Audit, Principal, Registry, Users, Contributes, Defaults, CoreProvider | migration `000100_create_kit_core_tables` (audit_events) |
| workspaces | core | 9: Workspace, TenantBoundary, WorkspaceCache, HasWorkspaces, ProvisionWorkspace, AcceptWorkspaceInvitation, WorkspaceController, IndexWorkspaceViewModel, WorkspacesProvider | migrations `000200_create_kit_workspaces_table`, `000201_create_permission_tables`, `000202_create_kit_operators_table` |
| access | workspaces | 4: Access, Entitlements, ComplimentaryAccess, AccessProvider | migrations `000300_create_kit_access_tables`, `000301_create_kit_permission_defaults_table`, `000302_create_kit_capability_overrides_table`, `000303_create_kit_entitlements_table` |
| settings | workspaces, access | 10: WorkspaceSettings, WorkspaceProfile, SettingsView, SettingsUi, SettingsController, EditSettingsViewModel, SettingsProvider, Integrations/Mcp ×3 | migrations `000400_create_settings_table`, `000401_create_kit_settings_tables`; `pages/Workspace/Settings/Edit/Page.vue` |
| shell | core | 3: ShellProvider (contributes nothing), ShellData, ShellKind | `pages/Workspace/Layout.vue`, `pages/Workspace/Partials/` (GuestShell, SubNav and Wordmark among them) and `types/kit-shell.d.ts` |
| session-ui | core, shell | 5: PageShell, HandleInertiaRequests, LoginViewModel, Landing, SessionUiProvider | `pages/Auth/` (Login, Register, ForgotPassword, ResetPassword, ConfirmPassword, TwoFactor, VerifyEmail) and the Timezone and Photo welcome steps under `pages/Welcome`; migrations `000500`–`000503` (security events, user state). No workspace, access or Concierge class runs |
| workspace-ui | workspaces, access, shell, session-ui | 1: WorkspaceUiProvider (its controllers and view models keep their `SessionUi` names) | `pages/Workspace/` Index, Error, Dashboard, Search, Sections, Placeholder, Account, `Settings/Layout.vue`, `Settings/People`, `Settings/Placeholder`, and `pages/Provision/NoWorkspace` (22 files, moved from session-ui byte for byte); since 0.6.0 also `pages/Auth/Invitation/Show` and `pages/Welcome/WorkspaceTimezone` (moved from session-ui byte for byte, with the invitation and demo sign-in routes) |
| mcp | workspaces, access | 6: WorkspaceServer, Context, WorkspaceConnection, ConnectionController, BindMcpConnection, McpProvider | migration `000600_create_kit_mcp_tables` (mcp_connections, named connections before 0.51) |

That's 57 library classes plus the composition root `FeaturesServiceProvider`, and 16 generated files: 9 migrations and 7 Vue files. Since 0.18 the migrations load from the package (above). No config, route or `app/` file is generated. Migration names are shortened above; each carries the `0001_01_02_` prefix.

### What the host does by hand

Each feature's manifest declares these (`host_steps`, `requires.npm`, `optional`). The kit never makes them, and since 0.18 no kit command checks them.

| Feature | Host step or requirement | Met when |
|---|---|---|
| core | npm: `@inertiaui/modal-vue`, `@lucide/vue`, `@tanstack/vue-table` `^9.3.1` (DataTable), `reka-ui >=2.11.0`, and `@tiptap/core`, `@tiptap/extension-code`, `@tiptap/extension-highlight`, `@tiptap/extension-placeholder`, `@tiptap/extension-subscript`, `@tiptap/extension-superscript`, `@tiptap/extension-table`, `@tiptap/extension-text-align`, `@tiptap/extension-text-style`, `@tiptap/pm`, `@tiptap/starter-kit`, `@tiptap/vue-3` `^3.32.0` (InputRichText), and `micromark` `^4.0.3`, `micromark-extension-gfm` `^3.0.0`, `dompurify` `^3.5.1` (TextMarkdown) | `package.json` declares a range that allows no older version, and it is installed |
| core | optional: register `ExplanationTypesExtension` in the typescript-transformer config | you register it |
| workspaces | `user_model`: the user model implements the Member contract and uses `HasWorkspaces` | the model implements and uses them |
| workspaces | `workspace_model`: `concierge.models.workspace` and `multitenancy.tenant_model` name one model that implements the Workspace contract and `IsTenant` and uses `IsKitWorkspace` | the model implements and uses them |
| mcp | env: `PASSPORT_PRIVATE_KEY`, `PASSPORT_PUBLIC_KEY` (or keep the `passport:keys` files) | set and documented in `.env.example`, or `storage/oauth-private.key` / `oauth-public.key` exists |
| mcp | schedule: `model:prune --model=Tey\Kit\Features\Mcp\Models\McpIntent` | a scheduled event runs it |
| shell | mention: the `@kit/shell` alias in `vite.config.ts` and in `tsconfig.json` paths | the file mentions `@kit/shell` |
| shell | mention: the `@kit/ui` alias in `vite.config.ts` and in `tsconfig.json` paths (the shell's pages import the kit's components through it) | the file mentions `@kit/ui` |
| shell | mention: the kit's `Tey.Kit.*` types, `vendor/tey/kit/types/kit.d.ts` in `tsconfig.json`'s `include` | the file mentions `tey/kit/types/kit.d.ts` (leave it out if your own transformer writes the `Tey.Kit` namespaces) |
| shell | mention: the layout callback in `resources/js/app.ts` imports the kit's PublicShell (`pages/Workspace/Partials/PublicShell`) | the file mentions `PublicShell` |

Core adds `StartKitRequest` to the `web` middleware group only when `web` exists as core boots. When it is missing (no `web` group, or one defined later), request memos are off and the kit's Inertia props can be lost after a flush. Define `web` before the kit's providers boot, or add the middleware first in `web`.

Not shipped:
- the users table, which the host owns;
- the starter's `LegacyDomainMigration` guard, which is template-only;
- the starter's `FeatureProvider`, which `FeaturesServiceProvider` replaces.

## How a generated file reaches the library

- `FeaturesServiceProvider` is auto-discovered. It registers the features `config('kit.features')` lists, in canonical order. Since 0.18 that is the only source: unset or empty registers no feature and logs an error once per process. A list that names session-ui without shell gets shell.
  - An unknown feature, a duplicate or a missing requirement is refused.
- For each adopted feature it:
  - registers the feature's provider;
  - loads its migrations from the package's `database/migrations/<feature>`, less each one the app has a copy of in `database/migrations/kit/<feature>` (same name, or the stamped `<stamp>_<order>_<name>.php`), which loads instead, so `php artisan migrate` needs no app configuration. The kit's migrator (`PackageMigrator`) registers the directory and drops those files from its list, and undoes a 0.18 rename around each app copy dated after it (written for the old names), up or down, so the database keeps the new names whatever the order;
  - adds the feature's contributions to the shared `Registry`: routes, MCP tools, navigation, token scopes, abilities, capabilities, provisioning steps, the connection guard and error codes.
- Optional integrations register only when both sides are adopted. For example, the settings MCP tools register only with mcp.
- A delegated (MCP) principal is refused unless mcp is adopted.
- Error codes render through the exception handler. session-ui shares its Inertia props (`kitPassword`, `passkeyOffer`, `environment`, `pageSession`) from its provider as lazy closures, so they sit beside the host's own `HandleInertiaRequests` shares, and the kit never flushes shared props. A host's share of the same key wins. For `pageSession` (who and where the page was drawn for, and the session check's path) that turns the kit's stale-page guard off for the host's pages: it fails open, so don't share a prop of that name. `kitSession`, its name before 0.187, is still shared for one release. Core adds `StartKitRequest` first in `web` on every host that adopts core, with or without session-ui (the request's memos begin and the kit's props are put back before any host middleware or route-model binding); session-ui adds `PrepareKitRequest` (the registry's late, session-dependent hooks) after the host's middleware, through the HTTP kernel, and its plain Inertia middleware only when the host's `web` group has none. The host's `bootstrap/` is never edited.
- **A host's own landing page stays its own.**
  - Session-ui owns only its welcome steps under `pages/Welcome` (`Welcome/Timezone`, `Welcome/Photo`, `Welcome/WorkspaceTimezone`), not the folder, so a host's `Welcome/Page.vue` (or `Welcome.vue`) and its partials are never touched.
  - The kit's home route is `kit.home` (`KIT_HOME`, `/` by default), served by workspace-ui. The home crumb lands there. Anyone signed in gets a temporary redirect (302, `Cache-Control: no-store`, `Vary: Cookie`) to their landing, which `kit.landing` decides. By default (null) a person with one workspace goes to its dashboard (`/@{workspace}`), a person with several to the workspace they last used, while they are still an active member and may open it, else to the one workspace they can reach, and anyone else, with no workspace or several without a pick, to the workspace list, `/me/workspaces`. A guest gets the app's marketing page, `kit.home_guest` (an invokable class taking the Request), or sign-in when it is null. One resolver (`HomeDestination::landing`) decides this for `kit.home` and sign-in, so each is at most one redirect: with workspace-ui, sign-in (password, the two-factor challenge and a passkey) goes straight to that landing when `fortify.home` is `kit.home` or `/me/workspaces`, an intended URL still wins, and anything uncertain (a failed check) is the list. Registration and email verification land on `fortify.home`, so with it at `/` they reach the same landing through the home.
  - An app that decides for itself sets `kit.landing` to an invokable class (the container builds it; a class name survives `config:cache`) or a callable. It is called with the signed-in user and the Request and returns a URL, such as `fn ($user) => $user->isAdmin() ? '/admin' : '/me/workspaces'`. Anything else, or a return that is not a non-empty string, is an error, not a fallback. `HomeDestination::resolve($request)` is the default rule on its own (null when it picks no workspace), for a resolver that only adds a case. An app that binds its own Fortify `LoginResponse` or `TwoFactorLoginResponse`, or sets another `fortify.home`, keeps its own. Without workspace-ui the kit serves nothing there: it is the app's own page, and sign-in lands on it. An app that serves its own landing at `/` sets it to another path, such as `/app`: the kit's home, and the breadcrumbs' root, move there, and the app's `/` is left alone.
  - If the app already names its landing `home`, set `kit.home_name` (`KIT_HOME_NAME`), for example `app.home`. Only the kit's home route is renamed, and its breadcrumbs follow it. To rename every kit route instead, set a prefix with `kit.routes.session-ui.name`.
- **The kit's old addresses are 404s** unless `kit.legacy_redirects` (`KIT_LEGACY_REDIRECTS`) is on (since 0.162; off by default). On, they redirect as before: `/workspaces` to `/me/workspaces` (301), `/workspaces/{id or slug}/...` to `/@{slug}/...` (301, members only), `/tenant-invitations/accept` to `/me/invitations` (301 for a GET, 308 for a POST), `/@{workspace}/dashboard` to `/@{workspace}` and `/dashboard` to `/` (301). The routes read it as they load, so run `php artisan route:cache` again after changing it.
- **session-ui's route groups** can be switched off one at a time, while the rest of its routes stay: `kit.routes.session-ui.<group> => false`. Every group is on by default.
  - `invitations`: the invitation link `invitations/{token}` (show and accept) and the account it creates. People's invite, resend and revoke stay.
  - `welcome`: the welcome steps and the dashboard's setup banner.
  - `passkey-offer`: the post-sign-up passkey offer.
  - `demo-login`: the first-run demo's sign-in.
  - Not a group: `check_path` moves the session check a kit form asks after a 419 (`GET /session` by default; for example `'check_path' => '/auth/session'` for a host that already serves `/session`). It is never under the group's prefix. Anything but an absolute path of plain segments stops the boot, and so does a host route at that path. A host route registered before it that answers it first (a `/{page}` catch-all, or `{any}` with `.*`) logs a warning naming `check_path` instead: the boot goes on, and the kit's forms read the host's answer as no answer, so they never retry a 419. The deprecated `/kit/session` answers beside it until the next release.
  - A group that is off has no routes and no names. The kit's own redirects and props for that group are guarded, so nothing links to a route that isn't there: no welcome redirect, card or after-join steps, and no shared passkey offer.
  - An unknown key, or a value that isn't `true` or `false`, stops the boot with an error that lists the groups.
  - **Turning `invitations` off is transitional.** It lets an app that has its own invitation flow at `invitations/{token}`, with the names `invitations.show` and `invitations.accept`, keep that flow while it moves onto the kit's. The kit's invitation emails and People links still point at `/invitations/{token}`, so the app's route must accept the kit's tokens, or the app must override Concierge's invitation URL. `kit:first-run-demo` refuses to run while `invitations` or `demo-login` is off.
- The library's defaults name library classes, for example `multitenancy.tenant_model` is `Tey\Kit\Features\Workspaces\Models\Workspace`.
- Pages are rendered by name with a typed ViewModel (`Inertia::render('Workspace/Note/Index/Page', new IndexNoteViewModel(...))`). Pages type their props from the generated TypeScript of that ViewModel and declare no layout.
- The shell is the `shell` feature's `pages/Workspace/Layout.vue` and its `Partials/`. Shell needs only core, so a host with its own tenancy adopts `core` and `shell` and builds the ShellData itself. Shell shares the `shell` Inertia prop, built by the bound `ShellSource` (`PlainShell` on a core and shell host); session-ui binds its `PageShell`, and nothing shares it again, so there is one producer. `PageShell` builds the `layout` props (`ShellData`): the product, a workspace `switcher` (current and choices), the `navigation` (the primary pages, with Settings as the last, one link to a landing page), the `user` and their menu pages, `links` and `env`. A feature places its page with `Registry::navigation($ability, $label, $suffix, slot:, group:, order:, active:)` (`active` is a path pattern under the workspace, or a list of them where an entry `route:<name pattern>` matches the route name instead); the slots are `primary` and `user-menu`. A feature registers a settings section, not a nav item, with `Registry::settingsSection($scope, $key, $label, $description, $ability, $group, $order)`: `workspace` sections are pages at `/@{workspace}/settings/{key}`, `personal` ones at `/me/{key}`, and session-ui's two landing pages (`/@{workspace}/settings`, `/me`) list the ones a user may open, grouped and in order. Every page route declares a glhd/gretel breadcrumb through `WorkspaceRoutes::page()` (workspace pages, in both URL forms) or `personalPage()`, with its parent (workspace → settings → section; me → section; list → record); gretel shares the trail as the `breadcrumbs` Inertia prop and `Partials/Breadcrumbs.vue` renders it. Run `php artisan breadcrumbs:cache` before caching routes. A workspace's landing is its first primary page. The host's `resources/js/app.ts` (host-owned) picks the layout; the app wraps `Layout.vue`, which renders the header (mark slot, switcher hidden for one workspace, nav, env pill, user menu, and a drawer below `lg`; from `lg` up the nav takes the room between the switcher and the controls, and the pages that don't fit go into a "More" menu, the current page always kept in the bar) and takes the app's content, `extra` account-menu items and `footer`. An app with its own module switcher passes the `nav` slot (props `navigation` and `label`): it replaces PrimaryNav at every width, rendered once, and the drawer then lists no pages, so the app no longer needs to keep its own `Layout.vue`. To keep a page list in the phone drawer, pass `drawer-nav` too (same props): the drawer renders it in place of the kit's pages. Without it, the drawer lists the kit's pages, or none when `nav` is used. So notes and settings never import session-ui.

## Config

No feature generates config. Defaults resolve from the library with no file in the app:
- `kit.*`, from the library's `config/kit.php`;
- by feature, the kit's keys over the package's own defaults:
  - workspaces: `concierge`, `multitenancy`, and `permission` (`teams`, `column_names.team_foreign_key`, `cache.store`);
  - access: `pennant`;
  - settings: `settings`;
  - session-ui: `fortify`, `inertia` (`fortify.home` defaults to `kit.home`).

To customise, publish into the app: `php artisan vendor:publish --tag=kit-config` writes `config/kit.php`. For a package, publish the package's own config with its own tag, then apply the kit keys listed in `config/defaults/<package>.php`. A published file is host-owned (`config` is in core's host-owned set). No feature owns it, the kit never writes it, and once it exists it is the whole truth for its key: the kit's defaults for that key stop applying. Cached config is used as it is.

`config/kit.php` holds:
- `features`: the features the app turns on, the only source since 0.18;
- `models.user`;
- `capabilities`;
- `routes.<feature>`: `enabled`, `prefix`, `middleware`, `name`;
- `invitation_redirect`;
- `mcp.connection_ability`.

## Customising without conflicts

Since 0.18 nothing updates a file in the app, so an edit conflicts with nothing: a generated file is the app's own, and a later fix to its stub does not reach it (the release notes name the features affected). Still:
- **Config:** edit freely. Config is never generated, and a published config file is the app's own.
- **Vue:** the generated pages under `resources/js/pages/**` are the app's to edit.
- **Classes:** extend the library class in `app/` and point config at it, for example `multitenancy.tenant_model` or `kit.models.user`.
- **Migrations:** add a new migration of your own rather than editing a kit migration. An edited copy in `database/migrations/kit/<feature>` runs in place of the package's under the same name, but only on a database that hasn't run that migration yet.

## Removing a feature

Take the feature out of `kit.features`. Its provider, routes and contributions no longer register, and its package migrations no longer load. Its tables, and any of its files in the app, stay: drop the tables with a migration of the app's own, and delete the files yourself. A feature another listed feature requires can't be taken out alone.

## Ownership

`core` declares the host-owned set that every selection inherits (it also includes `resources/css/app.css` and `composer.json`):
- `app/Models/User.php`, `app/Domain`
- `bootstrap`, `database/seeders`, `config`
- `routes/web.php`, `routes/api.php`, `routes/console.php`
- `package.json`, `vite.config.ts`, `.env`, `.env.example`

`session-ui` adds `resources/js/app.ts`. No owned path overlaps a host-owned one, and the tests check that.

## Known gaps

- Kit migration ids are new (`0001_01_02_*`), not the starter template's. The template's move onto tey/kit has to map its applied ids.
- The Vue stubs aren't compiled in CI: the kit has no `vue-tsc` or `@vue/compiler-sfc`. The tests check page placement and casing, no `<style>`, no authored class names, no layout imports, and that every relative import stays inside its page folder. TypeScript for the ViewModels is generated in the host.
- Package providers aren't booted in the tests, so the routes, HTTP, MCP and tenant behaviour are covered by the starter's suites once the template adopts tey/kit.

## Kit files and the host's Mod layout

Kit-owned files always use their canonical paths (`app/Kit/`, `resources/js/pages/`, `resources/js/components/Kit/`, `database/migrations/kit/<feature>/` and so on), whatever `mod.layout` the host chooses: each feature's manifest names them, and the kit generates nothing through `Mod::current()`. A host with its own layout (a modules layout, say) keeps its module tree for its own code.
