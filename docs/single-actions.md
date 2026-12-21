# Single actions

When a page places its actions by name instead of handing a list to `ActionBar`, the server sends a keyed map of the kit's `Action` (`confirm`, `destructive`, `disabled` with `reason`, `newTab`, `icon`; the older keyed-link shape with `confirmationMessage`, `variant` and `target` also works). A missing or null entry means the action isn't allowed. The template places each one:

```vue
<ButtonGroup>
    <InertiaAction :action="actions.view" />
    <template #menu>
        <DropdownAction :action="actions.edit" />
        <DropdownAction :action="actions.remove" />
    </template>
</ButtonGroup>
```

- **`InertiaAction`** is a button. With a confirmation it asks first in the kit's Dialog (typed when the `Action` has `typed`), otherwise it visits with the action's method; a GET is an Inertia link, and `newTab` opens a plain link with `rel="noopener noreferrer"`. `disabled` shows its `reason`.
- **`DropdownAction`** is the menu-item twin, confirming through `DropdownConfirm`. A typed confirmation can't be asked from a menu, so it shows that action disabled: use an `InertiaAction` for it. Its row icon follows [Menu rows](#menu-rows): `icon` names one in `actionIcons`, else the verb map picks one from `key` or the label. A destructive row is red, confirmed or not.
- **Both** take a default slot that replaces the label, and render nothing for a null action.
- **`ActionBar`** is still there for a list of actions that should fit and overflow on its own.

Tests: `browser/` renders `DropdownAction` in a ButtonGroup's menu (`?menu-icons`); `InertiaAction` is typechecked with the other components.

## Downloads

A GET that answers with a file (a CSV export, a PDF) is a download, not navigation: declare it with `->download()` (or `download: true`).

```php
'export' => (new Action('Export CSV', route('reports.rooms.csv'), 'get'))->download(),
```

Every place that renders actions (InertiaAction, DropdownAction, a Page or PageSection header's ActionBar and its More menu, RowActions inline, split and in its menu, CollectionSection) draws it as a plain `<a href download>` with the Download icon (RowActions' inline text buttons show no icon): no `target`, no new-tab arrow, and never an Inertia visit, so the browser saves the file and the page stays. `download` wins over `newTab`. A confirmed or disabled download stays a button, as any other action. Browser checks: `browser/run.mjs` (`?download`).

## Menu rows

Every menu row has an icon on the left of its label. No menu mixes rows with and without one: a menu with one iconless row reads as unfinished, and dev builds warn once (`[kit] … Give every item an icon`).

- **The icon** is the action's own `icon` when it names one in `actionIcons`, else the kit's verb map below (`actionIconName`): by the action's `key`, then by the first word of its label. Only a whole first word counts, so "Reconnect with Square" is Reconnect, "Disconnect" is never Connect, and "Connection settings", "Checkout" and "Check in guest" get nothing. An `Add`, `New` or `Create` label is `plus` inline as well as in a menu; the rest apply in menus only.
- **A destructive row** (`destructive`) is red, label and icon alike (`text-destructive-text`), with the same icon as any other row.
- **A verb the map doesn't know** needs `icon` on the action, or a different verb. An `icon` the kit doesn't name renders nothing, so add the name to `actionIcons` first.

| Verb (label's first word, or `key`) | Icon |
| --- | --- |
| Add, New, Create | `plus` |
| Edit | `pencil` |
| Reopen, Re-open | `lock-open` |
| Cancel, Decline | `x` |
| Merge | `merge` |
| Delete, Remove | `trash` |
| Download (or `download`) | `download` |
| `payment` (key only) | `credit-card` |
| Revoke, Void | `ban` |
| Connect | `plug` |
| Disconnect | `unplug` |
| Reconnect | `refresh-cw` |
| Replace | `replace` |
| Link | `link` |
| Unlink | `unlink` |
| Pair | `link-2` |
| Approve, Make active | `check` |
| Check (not "Check in" or "Check out") | `circle-check` |
| Test | `flask-conical` |
| Resume | `play` |
| Pause | `pause` |
| Archive | `archive` |
| Restore | `archive-restore` |
| Send, Publish | `send` |
| Suspend | `pause` |
| Reinstate | `play` |
| Make owner, Transfer ownership | `crown` |

Keys are the verb in lower case (`make-active` for Make active, `make-owner` or `transfer-ownership` for Make owner). Suspend is `pause` because it is a hold that Reinstate lifts with the roles kept (Reinstate is `play`, as Pause and Resume), and it applies beyond people (a subscription, a sync); a person-with-a-cross would read as Remove. Make owner is never Make active.

The map runs in every menu: ActionBar's and ButtonGroup's menus (a split button's included), a Page or PageSection header's More, RowActions, FloatingToolbar and a hand-placed `DropdownAction`. A `DropdownAction` `icon` that `actionIcons` doesn't name is still read as a CSS class for an `<i>` (the older form), but the kit ships no icon font, so name a kit icon instead. Settings › People names each of its row actions' icons: Change role `user-cog`, Suspend `pause`, Reinstate `play`, Make owner `crown`, Remove `trash`; on an invitation Resend `send`, Copy link `copy`, Revoke `ban`.

Checks: `composer test:js` (`tests/js/actionbar-wrap.test.mjs`, the table and its edge cases; `DropdownAction`'s icon choice), `composer test:people-suspend` (People's row icons) and the browser job (`?menu-icons`, a split button and a hand-placed ButtonGroup of `DropdownAction`s; `people.html`, a member's row menu; at 1280 and 390px, light and dark, with axe).
