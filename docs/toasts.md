# Toasts

Toasts are headless. The controller decides whether to toast; the frontend never does. It renders what the server flashed, in one place the shell owns. There is no page-level `useToast()`.

```php
use Tey\Kit\Features\Core\Concerns\Toastable;
use Tey\Kit\Features\Core\Toast;

class CaseController
{
    use Toastable;

    public function update(UpdateCase $request, CaseFile $case)
    {
        // ...
        $this->toast('Changes saved')->from('save');

        return back();
    }
}

Toast::info('Import finished', '42 rows added');
Toast::success('Moved to Closed', null, ['label' => 'Undo', 'href' => route('cases.reopen', $case), 'method' => 'post']);
Toast::success('Role changed')->from('change-role')->style('anchored');
```

`Tey\Kit\Features\Core\Toast` flashes Inertia's `toast`: `{id, type, message, description?, action?, from?, style, politeness, duration}`. The type is `success`, `info`, `warning` or `error`.

`id` is a ULID that's unique per toast and kept when the same toast re-flashes (`->from()`, `->style()`). The Toaster shows each id once. So a full page load that carries a flash (a non-Inertia redirect such as an OAuth return), where the flash is read on mount and again from the router's first `flash` event, shows one toast. Two identical saves in a row still show two. A toast without an id, from an older server, is deduplicated by identity. `toastGate()` in Kit/Feedback/toastPlacement.ts implements this, and tests/js/toast.test.mjs covers it.

- **An action** is a single item: a label and an `href`, with an optional `get`, `post`, `put` or `patch` method. It is never destructive. A label starting with a verb such as delete, remove, discard or revoke is refused, as is a `delete` method. A destructive step needs a confirmation, not a toast. A timed toast with an action stays up at least 8 seconds (see [How long a toast stays](#how-long-a-toast-stays)).
- **Bad input is refused, not repaired.** An unknown type or style, a blank message or an action with extra keys throws `InvalidArgumentException`.

## When a controller toasts

- **Saves: yes.** A short confirmation such as "Changes saved".
- **Background and async results: yes.** For example, "Import finished" or "Export ready".
- **Errors: not as the only signal.** Anything the person must fix is a validation error or an inline response next to the field or row. An `error` toast can add to that, but it never replaces it.
- **Navigation: no.** The new page is the confirmation.

## How long a toast stays

`kit.toasts.durations` maps each type to milliseconds, or to `null` for a toast that stays until it's dismissed. The server resolves it when it flashes the toast and sends it as `duration`, so there's no `->duration()` to call.

```php
'toasts' => [
    'durations' => ['success' => 4000, 'info' => 4000, 'warning' => null, 'error' => null],
],
```

- **Defaults:** success and info stay 4 seconds. Warning and error stay until dismissed, because they report something to act on.
- **An action:** a timed toast with an action stays at least 8 seconds (`Toast::ACTION_DURATION`). A longer configured value is kept, and a persistent toast stays persistent.
- **A missing or unusable value** (not a positive integer, or absent from the map) falls back to that type's default.
- **Away:** if a timed toast is shown while the tab is hidden or the window isn't focused, its timer doesn't start until the person comes back (the window is visible and focused again). Then the normal duration runs, so nobody misses a toast they never saw. Persistent toasts aren't affected. `toastTiming()`, `isAway()` and `whenBack()` in Kit/Feedback/toastPlacement.ts implement this, and tests/js/toast.test.mjs covers it.

## How a screen reader hears it

Each toast is announced once, without moving focus (WCAG 4.1.3), at one of the two aria-live levels. The kit, not the renderer, does the announcing: the shell's Toaster has an `aria-live="polite"` region and an `aria-live="assertive"` one. They carry no role, so a page's own `role="alert"` stays the only alert a test or a screen reader finds. Under the `kit` driver, vue-sonner's one region is always polite, so the Toaster mutes it and each toast is read once.

- **By type:** success and info are `polite`, read at the next pause. Warning and error are `assertive`, read at once.
- **Per toast:** `->politeness('polite')` or `->politeness('assertive')` overrides the type, such as a polite error for a retry the app handles itself. Any other value is refused. There is no `off`, because a toast a screen reader never hears fails WCAG 4.1.3.
- **An assertive toast is never cut short.** It stays at least 8 seconds (`Toast::ACTION_DURATION`), or until it's dismissed when its type has no timeout, so an interruption doesn't vanish before it can be read (WCAG 2.2.1).
- **Not a dialog.** A toast never takes focus. Anything that needs a decision belongs in a Dialog or StageNotice.

Under `inertiaui`, the package announces each toast itself from its own regions, so the kit hands it the level as the toast's `politeness` (the package's option) and leaves its own regions empty. It also travels as `data.kit.politeness`.

## Where it renders

The shell mounts one `Toaster` (Kit/Feedback/Toaster), in the Workspace Layout and the GuestShell. It sits at top-center unless the app chooses another place.

### Choosing the app's position

Each app chooses its own position with `kit.toasts.position` in `config/kit.php`, or `KIT_TOASTS_POSITION` in its environment. It's shared with every page as `kitToasts` and read by the Toaster under either driver. It's the supported way to move an app's toasts: a CSS rule on the toast list, or a second Toaster with its own `position` or `offset`, fights the kit's offsets and is lost on the next update.

```php
// config/kit.php
'toasts' => [
    'position' => env('KIT_TOASTS_POSITION', 'auto'), // auto (top-center), top-center, top-right, bottom-right or bottom-center
],
```

| Position | Where |
|---|---|
| `auto` (default) | `top-center` |
| `top-center` | Top, centred, just below the top bars |
| `top-right` | Top right, just below the top bars |
| `bottom-right` | Bottom right, above the bottom bars |
| `bottom-center` | Bottom, centred, above the bottom bars |

- **Top positions** start 16px below the lowest bar pinned at the top of the screen: the shell's top bar (its header, the main navigation, and any [ShellNotice](shell.md#notices) strips under it), a layout's own header bar at the top edge (a public layout), and any top bar registered with `useStickyBars` while it's stuck. The shell's breadcrumb bar doesn't count, though it's pinned with the header and inside `--shell-top`: a toast may cover the trail while it shows. Nothing further down counts, so the page's title row, a card's header or a tall hero never push toasts down the page. One exception: a toast never covers a header's controls ([below](#header-controls)).
- **Bottom positions** sit 16px above the screen's foot, lifted above every bottom bar registered with `useStickyBars` and the safe-area inset.
- **Under `sm`** a position keeps its edge and centres: top positions show top-center and bottom ones bottom-center, with the same offsets.

The setting is per app, never per page. Products differ here: Sonner, Linear and Vercel use bottom-right, Stripe and Notion use top-right, and mobile apps use bottom-center. The kit defaults to top-center, the most neutral spot, clear of a page's own controls at either side and at the foot.

### One toast elsewhere

`Toast::position()` sends one toast somewhere else: `Toast::success('Exported')->position('bottom-right')`. It takes `top-center`, `top-right`, `bottom-right` or `bottom-center` and refuses anything else, `auto` included (that is the app's). Toasts with different positions show as separate stacks at once, each with its edge's offsets. On phones each centres on its edge. Under the `inertiaui` driver the position is passed to the package's own per-toast position.

While a Modal is open with its footer at the viewport's foot (a full-screen modal on a phone), bottom toasts also clear that footer. Its footer carries `data-modal-footer`. `toastPosition()` and `toastOffsets()` in Kit/Feedback/toastPlacement.ts implement this.

`resolvePosition()`, `toastPlacement()` and `topClearance()` in Kit/Feedback/toastPlacement.ts return the resolved position and offsets, and tests/js/toast.test.mjs checks each branch.

### Sticky bars

Bars pinned to an edge of the viewport register with `useStickyBars()`, so a toast never covers them. At the foot, `FloatingToolbar`, `StickyBar`, a pinned FormCard Save bar and a filling Workbench's actions bar do this already. A page's own bar joins with `useStickyBars().track(el)`, which measures the element while it's mounted, or with `register(px)`.

A bar pinned at the top, such as a page toolbar stuck under the shell (`sticky top-(--shell-top)`), registers with the `top` edge: `useStickyBars().track(el, () => true, 'top')` or `register(px, 'top')`. While it's stuck, top toasts start just below it. While it's still in the page's flow, it doesn't count.

### Header controls

A top toast may cover the breadcrumb bar and the page's title, but never a control row near the top. While a control row shows in the top third of the screen (measured from below any [ShellNotice](shell.md#notices) strips, which push the page down), below the bars, top stacks start 16px below it instead of under the main navigation. Rows stacked one under another, each starting within 40px of the one above, form a run, and the stacks clear the lowest row in it, even when that row starts past the top third: on a phone, a Workbench's Slides / Slide / Settings tabs right under the Page header's actions stay clickable. When the rows scroll away under the bars, the stacks move back up. With no control row showing, they stay under the main navigation. Persistent toasts (warning and error by default) move with them, so a button such as Retry PDF stays clickable while the warning about it is still up.

These rows count, under either driver:

- A `<Page>` header's actions and status (`actions`, the `actions` slot, `status`), and its actions on the tab row.
- `HeaderActions`, wherever the page puts it, such as an editor's own title row.
- The kit's own tab and control rows: `PageTabs` (a page's module or record tabs, and their phone select), `PaneTabs` (a Workbench's phone tabs), `SegmentLinks`, a table's toolbar (`IndexToolbar`, DataTable's search and filters), and SettingsFrame's phone select and All sections button.
- Anything marked `data-header-controls`.

**A hand-built header marks its controls.** If a header's buttons aren't in `<Page>`'s actions or `HeaderActions`, put `data-header-controls` on the element that holds them, not on the whole header, so the title beside them can still be covered:

```vue
<header class="flex items-center gap-2">
    <h1 class="min-w-0 truncate">{{ slide.title }}</h1>
    <div class="ml-auto flex gap-2" data-header-controls>
        <Button @click="publish">Publish</Button>
        <Button variant="outline">More</Button>
    </div>
</header>
```

A bar that stays pinned at the top while the page scrolls still registers with `useStickyBars` ([Sticky bars](#sticky-bars)); `data-header-controls` is for a header that scrolls with the page. Rows inside a Modal or the FloatingToolbar don't count. `controlsClearance()` in Kit/Feedback/toastPlacement.ts implements this.

### How a toast looks

Every kit toast is a mostly opaque surface over a backdrop blur, so what it covers (the breadcrumb bar, the title row) shows through faintly: the kit's Toaster under each type's tone colours, an inertiaui/notifications toast on its surface token, and the anchored bubble. Two kit.css tokens set it: `--kit-toast-opacity` (94%, the surface's share) and `--kit-toast-blur` (12px). A theme overrides either on `:root`; `--kit-toast-opacity: 100%` makes toasts opaque. Toasts are opaque where the browser has no `backdrop-filter` and under `prefers-reduced-transparency: reduce`.

At 94%, each toast's text, icons, close button and action keep at least 4.5:1 over pure black and pure white behind it, light and dark (`composer test:token-contrast`; the worst is 4.97:1, the inertiaui error icon in dark mode over white). Under inertiaui/notifications, a toast's type icon takes the kit's status text tokens (`--info-text`, `--success-text`, `--warning-text`, `--destructive-text`), since the package's own amber and blue miss 3:1 on a near-white surface and its shadcn error colour is near white.

## Anchored toasts

`from('save')` names the trigger by its action-descriptor key. The server has no knowledge of the DOM. Rendered descriptor buttons (ActionBar, RowActions, the action menus) already carry the key as `data-action`. The Toaster uses the element the person last activated with that key, which picks out the right row's button in a table, or else the only element on the page with that key.

| Style | What happens | Use it for |
|---|---|---|
| `fly-out` | The toast animates from the trigger into the resolved position (FLIP, about 300ms). | When the movement itself should draw the eye |
| `anchored` | A short "✓ message" bubble is pinned to the trigger and dismisses itself. There is no shell toast. | Table row actions and inline toggles, where the row is the context |
| `pulse` (default for success) | A normal shell toast, plus a brief ring on the trigger | Saves: the toast reassures, the ring points back at the button that saved |
| `plain` (default for the other types) | A shell toast only | Background results and anything without a trigger |

**Fallback.** You get a plain toast at the shell position when there is no `from`, or when the trigger is missing, gone (a closed modal, a removed row, a new page) or offscreen.

**Reduced motion.** Under `prefers-reduced-motion`, nothing flies: a fly-out becomes a plain toast plus a pulse. The anchored bubble still appears, without animation.

## Forms and history

- **Form saves have a trigger.** `FormActions` renders its submit button with `data-action` set to the submit descriptor's `key`, or `save` when there is none, so `->from('save')` finds it without the app adding anything.
- **History is the app's.** The Toaster dispatches a `kit:toast` window event with the flashed toast as `detail` each time it shows one. An app that keeps a history (a notification bell, say) listens for it; the kit keeps none.
- **Kit components without a page visit** (the Workbench's refused reorder) send a toast with a `kit:toast:show` window event, whose `detail` is a toast payload. The Toaster renders it like a flash, deduplicated by its `id`. Pages never send it: a page's toast comes from its controller.

## After a deploy: a new version

The Toaster also installs, once, a small client setup for a page that outlived a deploy (Kit/Feedback/newVersion.ts). It listens to two documented hooks and to nothing else:

- **`vite:preloadError`**: a lazy chunk the deploy removed failed to load. The error is handled (`event.preventDefault()`), then the page reloads (`window.location.reload()`), unless a form on it holds unsaved changes. Then the notice shows instead. Unsaved is the leave guard's own state (formFrame.ts's `pageUnsaved()`): a mounted `FormActions` or Workbench `:form` with warn-on-leave on whose form is dirty, or with pending work such as an upload. A form with `warn-on-leave` false, or one without a form frame, doesn't count.
- **Inertia's `location` event with `versionChange`**: a request found the server on a new asset version. The notice shows; Inertia's own handling is unchanged. On a background (async) request, such as `router.reload()` or a poll, Inertia keeps the page. This event needs `@inertiajs/vue3` 3.6 or later. The kit's floor is `^3.0`, and below 3.6 Inertia has no `location` event and reloads the page itself.

The notice is one quiet toast, "A new version is available.", with a Reload action that reloads the page. It stays until dismissed and shows once per page load, whichever hook fires first. With a form still dirty, Reload asks first through the leave guard (the browser's own prompt).

The failed chunk's own request is cheap: a missing file under the build directory is a plain 404 before the session starts ([deploy.md](deploy.md#a-missing-build-file)).

## Testing

The kit registers two `TestResponse` macros once the app has booted. They have the same names and arguments as inertiaui/notifications' own, so an app's tests keep passing when it moves to that package ([below](#inertia-notifications)):

```php
$this->post('/cases/1', $data)->assertToast('Changes saved', 'success');
$this->post('/cases/1', $data)->assertToast(fn (array $toast): bool => $toast['data']['kit']['from'] === 'save');
$this->get('/dashboard')->assertNoToasts();
```

- **What counts:** the toasts a response delivers. That's a flash after a redirect (or an Inertia location or redirect response), in an Inertia page's flash data (JSON or the first HTML view), or in the package's `X-InertiaUI-Toasts` header. A plain response leaves a flashed toast in the session for a later page, so it delivers none.
- **One shape under either driver.** Each toast reads as the package's: `title`, `type`, `description`, `actions`, `duration`, and the kit's trigger, style and politeness under `data.kit` (`from`, `style`, `politeness`). The kit's `toast` key and the package's list both count, one toast per id.
- **The type** is `success`, `info`, `warning` or `error`, or the package's `ToastType` enum.
- This replaces reading `session(SessionKey::FLASH_DATA)['toast']` by hand.

## Inertia Notifications

`kit.toasts.driver` (`KIT_TOASTS_DRIVER`) picks who delivers and renders toasts: `inertiaui` (the default, [inertiaui/notifications](https://inertiaui.com/inertia-notifications)) or `kit` (the Toaster above, kept for apps that haven't moved). Under `inertiaui`, nothing at a call site changes. `Toast::success(...)`, `$this->toast(...)->from('save')`, `->style()`, `kit:toast:show` and the shell's `<Toaster />` stay as they are, and every rule (types, one non-destructive action, durations) is still checked in `Toast`. Only the delivery moves:

- **Server.** A kit toast flashes into the package's list (`flash.inertiaui.toasts`), so it shows beside toasts the package makes itself and passes its `Toast::fake()` / response assertions. Its `uuid` and `id` are the kit's id, so a re-flash replaces its own entry. Its duration is the kit's (null stays until dismissed). Its trigger and style travel as `data.kit`. An `anchored` toast stays on the kit's own `toast` key, because it is no corner toast.
- **Client.** The shell's `<Toaster />` mounts the package's Toaster at the kit's resolved position (`kit.toasts.position`, `auto` included), moved under the shell's pinned top and the registered top bars, and above the bottom bars and the safe area. It still meets each kit toast's trigger: pulse and fly-out find the rendered toast by `data-toast-id`, and anchored shows the kit's bubble. It also dispatches `kit:toast` for each kit toast, renders `kit:toast:show` through the package's `toast()`, and shows the new-version notice there.

### Moving an app

1. The kit requires inertiaui/notifications, so Composer already has it. `npm install @inertiaui/notifications-vue`. The package needs `inertiajs/inertia-laravel` 3.8+, `@inertiajs/vue3` 3.11+ and Tailwind 4.3+.
2. In `resources/css/app.css`: `@import '@inertiaui/notifications-vue/theme.css';`, then `@import '@inertiaui/notifications-vue/shadcn.css';` (the toasts take the app's shadcn tokens), and `@source '../../node_modules/@inertiaui/notifications-vue/dist';`.
3. In `resources/js/app.ts`, before `createInertiaApp()`: `initNotifications()`, then hand the Toaster over (the kit never imports the package itself, so an app on the `kit` driver builds without it):

   ```ts
   import { Toaster, initNotifications, toast } from '@inertiaui/notifications-vue';
   import { bridgeInertiaUIToasts } from '@kit/ui';

   initNotifications();
   bridgeInertiaUIToasts({ Toaster, toast });
   ```

4. Drop any `KIT_TOASTS_DRIVER=kit` from `.env` (`inertiaui` is the default). Until steps 2–3 are done, the shell's Toaster falls back: it warns once in the console and renders kit toasts with the kit's own Toaster (toasts the package makes itself don't show). Set `KIT_TOASTS_DRIVER=kit` to silence it until the setup is done. Don't mount the package's `<Toaster />` yourself: the shell's is the one Toaster. A second gives two stacks, and every toast shows twice.
5. Tests that read `session(...)['toast']` move to `assertToast()` / `assertNoToasts()` ([Testing](#testing)) first, while the app is still on `KIT_TOASTS_DRIVER=kit`. The same assertions then pass after the switch.

### What the shim can't keep

- **The look.** Toasts render with the package's markup and theme (through its shadcn token map), not vue-sonner's rich colours. That's a visible change.
- **The guardrails, outside kit calls.** The kit refuses destructive actions, unknown types and more than one action only in `Toast`. A toast made with the package's own `Toast` or the browser `toast()` (`ToastAction::make('Delete')->delete()`, say) isn't checked.
- **Named Toasters.** The package also accepts named Toasters per toast. Kit calls never set them; `Toast::position()` is the kit's way to place one toast.
- **Timing while away.** The package's own pause (hover, focus, hidden tab, blurred window, at least one more second on resume) replaces the kit's "start the timer when they're back".
- **`kit:toast` history** covers kit toasts only. A toast the package makes itself, or an inbox arrival, isn't dispatched.
- **One toast per request** is gone: under `inertiaui`, two toasts in a request both show, in order.

## Coverage

- `tests/ToastCheck.php` covers the PHP helper: the payload, the refusals, `from` and `style`, and the shared position and driver.
- `tests/ToastDeliveryCheck.php` covers delivery over real requests under both drivers, with the real package booted. That includes the package's shape, one entry per re-flash, anchored on the kit's key, kit and package toasts in one list, and `assertToast()` / `assertNoToasts()` passing and failing.
- `tests/js/toast.test.mjs` covers the default and each position on desktop and phones, the top and bottom offsets with registered bars, clearing a header's control row and the lowest row of a stacked run, trigger resolution, the fallbacks, reduced motion, the shell's single mount, and reading a kit toast back out of the package's list.
- `tests/js/new-version.test.mjs` covers the new-version decision (each hook, clean and unsaved), the handled error, the one persistent notice and its Reload. The browser job (`leave.html`, on the real `@inertiajs/vue3`) dispatches `vite:preloadError` with a clean form (the page reloads) and a dirty one (the notice shows, and the edit is kept), and answers a background reload with a version change (the page is kept, and the notice shows).
- The browser job (`shell.html?module=1&toasts`, the real Workspace Layout) checks where toasts render at 1280px and 390px: the default is top-center just under the shell's top bar, over its breadcrumb bar and above the page's first card; every top position starts just under a stuck top bar registered with `useStickyBars`, and an unstuck one is ignored; bottom positions sit just above a sticky bottom bar. In light and dark, each toast type, the anchored bubble and a stand-in `.iui-toast` (the package isn't in that build) are 94% opaque with a 12px blur, keep 4.5:1 on their computed colours over black and white, and turn opaque without blur under emulated `prefers-reduced-transparency`. The FLIP animation and the bubble's position are not checked in a browser.
- The kit's FocusShell (`@kit/shell`, which the Workspace Layout renders for a focus shell) mounts the Toaster, with `:toaster="false"` to leave it to the host's own root shell. A host that renders its own focus shell mounts `<Toaster />` there.
