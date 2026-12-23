# AI keys

The kit draws an app's AI provider keys on Settings › Agent Integration as one section, `AiKeysSection`, so every app shows the same rows, form and confirms. The app keeps its keys, their encrypted storage and its own routes. The kit gives the section and the shape of its props.

## Mount it

List it in `kit.mcp.page.sections` with a props rule. With no `resources/js/agent-sections/AiKeys.vue` of the app's own, the page renders the kit's section; an app file of that name still wins.

```php
// config/kit.php
'mcp' => ['page' => ['sections' => [
    ['component' => 'AiKeys', 'order' => 50, 'props' => App\Ai\AiKeysProps::class],
]]],
```

```php
use Tey\Kit\Features\Core\Data\Action;
use Tey\Kit\Support\AiKeysSection;

final class AiKeysProps
{
    /** Null leaves the section out: no AI on this plan, or someone who may not read the keys. */
    public function __invoke(int $workspace): ?array
    {
        if (! Gate::allows('ai.keys.read')) {
            return null; // before any key is read, so nothing about them reaches the page
        }
        $writable = Gate::allows('ai.keys.manage');
        $keys = AiKey::query()->orderBy('position')->get()->map(fn (AiKey $key) => AiKeysSection::key(
            $key->id, $key->label, $key->provider, $key->model, $key->key_hint, $key->enabled, $key->status,
            $key->last_error, $key->checked_at?->toIso8601String(), $key->lock_version, $key->usage30(),
            save: $writable ? new Action('Save', route('ai.keys.update', $key), 'put') : null,
            remove: $writable ? new Action('Remove', route('ai.keys.destroy', $key), 'delete', destructive: true) : null,
            check: $writable ? new Action('Test', route('ai.keys.check', $key), 'post') : null,
        ))->all();

        return AiKeysSection::props($keys,
            add: $writable ? new Action('Add key', route('ai.keys.store'), 'post') : null,
            reorder: $writable && count($keys) > 1 ? new Action('Reorder', route('ai.keys.order'), 'put') : null,
            usage: route('ai.usage'),
            providers: ['anthropic', 'openai'],
        );
    }
}
```

When a key is saved, store `AiKeysSection::hint($key)` (its last four characters) beside the encrypted key. Three guards keep a full key off the page. `key()` refuses any hint that isn't exactly four characters. It redacts any run of 20 or more key characters in a provider's error to "••••". `props()` takes only rows `key()` built. `hint()` refuses a key shorter than eight characters.

## What the section does

| Part | Kit part | Contract |
| --- | --- | --- |
| The card | `CollectionCard`, `size="section"` | Title "Keys". With more than one key: "Tried in this order: when one fails, the next answers." Empty: "No keys yet" / "Add a provider key so this workspace can use AI." Header action: `add` (its label, "Add key"). Footer: "Usage log", to `usage`. |
| A key | `ListRow` with a switch and a menu | Title: the label. Badge: Working (success), Failed (danger), Not tested, Off. Description: "{Provider} · {Model name} · •••• 1234 · {n} calls ({f} failed) in 30 days · {last error, or tested {relative time}}". The switch PUTs `{ enabled, lock_version }` to `save`. Menu, each item present only with its action: Test (POST `check`), Edit, Move up and Move down (PUT `reorder` with the whole order as `ids`), Remove. |
| Add a key | `Modal`, `size="md"`, `:submit="add"` | Title "Add a key" (with keys: "A new key goes to the bottom of the list."). Fields in this order: Provider (`provider`), Model (`model`, `ModelSelect`), Label (`label`, "Optional. The provider's name if empty."), "{Provider} API key" (`api_key`, a secret `PasswordInput`, required, "Stored encrypted. It is never shown again."). Busy "Adding…". |
| Edit | `Modal` with a `ConnectionCard` | Title "Edit {label}". The card: "{Provider} API key", the model's name (and "Not tested yet" or "Switched off"), Failed or Connected, "Connected to •••• 1234", the last check, the last error, and Test. Then Model, Label and "Replace the {Provider} API key" ("Leave empty to keep the saved key. Stored encrypted; never shown again."), with `lock_version` hidden. Save PUTs to `save`. |
| Remove | `Dialog variant="danger"` | "Remove {label}?" / "{label} stops answering straight away. Its past calls and usage are kept, and you can add the key again any time." / "Remove key". DELETE `remove`. |

A refused toggle, test or move comes back as `errors.key` or `errors.ids`, and a stale save as `errors.lock_version`. The section shows them in an Alert above the keys, or inside Edit while it is open (a refused Test from its card). A field's error stays in its Modal. The section emits no events and has no slots: every write is a descriptor from the server.

## Your routes

- **Add** (`add`, POST): `provider`, `model` (always posted: ModelSelect never leaves it blank), `label` (may be empty), `api_key`. Store the key encrypted and its `hint()`, and add it last.
- **Save** (`save`, PUT): either `{ enabled, lock_version }` from the switch, or `{ model, label, api_key, lock_version }` from Edit, where an empty `api_key` keeps the saved key. Refuse a stale `lock_version` on `lock_version`.
- **Test** (`check`, POST), **Remove** (`remove`, DELETE) and **Reorder** (`reorder`, PUT `ids`, every key's id in the new order).

Resolve a key's model with `AiModels::resolve()` before each call (docs/ai-models.md).

## Checks

`composer test:ai-models` checks `AiKeysSection`: the hint is the last four characters and never longer, a blank model shows the provider's default by name, a key that is off reads Off, and an unknown provider or status is refused. The browser job (`people.html`, Agent Integration with `AiKeys` mounted and no app file) adds a key and then switches, tests, edits, moves and removes one, at 1280 and 390px, light and dark, with axe and contrast.
