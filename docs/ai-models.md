# AI models

The kit keeps one list of AI models, by provider, in `Tey\Kit\Support\AiModels`. An app's "Add a key" form (Settings › Agent Integration, as Bakery's bakery/ai recipe draws it) picks a model from it with `ModelSelect`, and the app resolves a key's model through it before each call. The list moves only with a kit release, so every app and recipe on the same kit version offers the same models and the same defaults.

| Provider | Default | Listed |
| --- | --- | --- |
| `anthropic` | Claude Sonnet 5.5 (`claude-sonnet-5-5`) | Claude Opus 5.6, Claude Opus 5.5, Claude Sonnet 5.6, Claude Sonnet 5.5, Claude Haiku 5.5, Claude Fable 5.2 |
| `openai` | GPT-6.2 Sol (`gpt-6.2-sol`) | GPT-6.3 Astra, GPT-6.2 Astra, GPT-6.2 Sol, GPT-6.1 Terra, GPT-6 Luna |
| `gemini` | Gemini 4 Hydrogen (`gemini-4-hydrogen`) | Gemini 4 Neon, Gemini 4 Carbon, Gemini Helium, Gemini 4 Hydrogen, Gemini 3.8 Flash |

The provider keys are laravel/ai's driver names. The defaults are laravel/ai 1.4's own `defaultTextModel()`, so a key saved blank keeps the model it already had.

## The picker

```vue
<Field id="model" name="model" label="Model" :error="errors.model">
    <ModelSelect id="model" name="model" :models="models" :provider="provider" :model-value="editing?.model ?? null" />
</Field>
```

`models` is `AiModels::picker()` from the page's view model, or `AiModels::picker(['anthropic', 'openai'])` for the providers the app offers, in its order. An unknown provider throws, since it has no default to preselect. `provider` is the key's provider, the value of the form's Provider select.

- **The default is chosen and shown by name.** A blank or null value becomes the provider's default, so the form never posts a blank model, and a key saved blank shows its default when it is edited.
- **Each model shows its name, with its id below;** the default's says "Default". The posted value is the id.
- **A model that isn't listed is typed in.** The list offers "Use “…”" for the typed text, which is posted as typed. Typing a listed id ("claude-haiku-5-5") chooses that model.
- **A saved model the list doesn't name is kept** as an option, so a dated snapshot or a retired model still shows what the key holds.
- **Choosing another provider moves to its default.**
- A provider `models` doesn't hold takes the model as free text, as the field did before.

It's an InputSelect underneath (searchable, `creatable`), so it posts under `name` inside an uncontrolled `<Form>` and takes its Field's label, description and error.

## On the server

```php
use Tey\Kit\Support\AiModels;

$model = AiModels::resolve($key->provider, $key->model); // the saved model, or the provider's default when blank
$response = $call($provider, $model);                     // pass it to laravel/ai, never null
$usage['model'] = $model;                                 // and write the same id to the usage ledger
```

- `resolve($provider, $model)` is the saved model, trimmed, or the provider's default when it is blank. It is null only for a blank model on a provider the list doesn't know.
- `name($provider, $model)` is the model's name for a key's row ("Claude Sonnet 5.5"), or the id for a model the list doesn't name.
- `default($provider)` is the provider's default, or null.
- `PROVIDERS` is the list itself: each provider's `label`, `default` and `models` (id to name).

Make the request's `model` rule `required` once the form uses the picker: it always posts one.

## Keys saved blank

A key saved before the picker, with no model, keeps working. `resolve()` gives it the provider's default from this list, which is the model laravel/ai gave it, so its calls don't change, and the ledger now names that model where it used to hold null. Editing the key shows the default chosen, and saving writes it. To pin every blank key now, run once inside each workspace (the keys are tenant rows):

```php
AiKey::query()->where(fn ($query) => $query->whereNull('model')->orWhere('model', ''))
    ->each(fn (AiKey $key) => $key->update(['model' => AiModels::resolve($key->provider, null)]));
```

A blank key follows the kit's default when a later release changes it; that release's changelog says so. A pinned key never moves.
