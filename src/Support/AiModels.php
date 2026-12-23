<?php

namespace Tey\Kit\Support;

use InvalidArgumentException;

/**
 * The AI models an app offers when someone saves a provider key, by provider: one list for every Tey Labs app and Bakery's bakery/ai recipe, updated
 * with kit releases (docs/ai-models.md). Each provider names its models and its default, which ModelSelect shows by name and preselects, so a key
 * never saves a blank model. The defaults are laravel/ai 1.4's own (`defaultTextModel()`), so a key saved blank before the picker resolves, through
 * resolve(), to the model it was already getting; from now on a default moves only with a kit release, never silently with a package update.
 * A model that isn't listed is typed in, and kept as typed.
 */
final class AiModels
{
    /** @var array<string, array{label: string, default: string, models: array<string, string>}> */
    public const PROVIDERS = [
        'anthropic' => ['label' => 'Anthropic', 'default' => 'claude-sonnet-5-5', 'models' => [
            'claude-opus-5-6' => 'Claude Opus 5.6',
            'claude-opus-5-5' => 'Claude Opus 5.5',
            'claude-sonnet-5-6' => 'Claude Sonnet 5.6',
            'claude-sonnet-5-5' => 'Claude Sonnet 5.5',
            'claude-haiku-5-5' => 'Claude Haiku 5.5',
            'claude-fable-5-2' => 'Claude Fable 5.2',
        ]],
        'openai' => ['label' => 'OpenAI', 'default' => 'gpt-6.2-sol', 'models' => [
            'gpt-6.3-astra' => 'GPT-6.3 Astra',
            'gpt-6.2-astra' => 'GPT-6.2 Astra',
            'gpt-6.2-sol' => 'GPT-6.2 Sol',
            'gpt-6.1-terra' => 'GPT-6.1 Terra',
            'gpt-6-luna' => 'GPT-6 Luna',
        ]],
        'gemini' => ['label' => 'Gemini', 'default' => 'gemini-4-hydrogen', 'models' => [
            'gemini-4-neon' => 'Gemini 4 Neon',
            'gemini-4-carbon' => 'Gemini 4 Carbon',
            'gemini-helium' => 'Gemini Helium',
            'gemini-4-hydrogen' => 'Gemini 4 Hydrogen',
            'gemini-3.8-flash' => 'Gemini 3.8 Flash',
        ]],
    ];

    /** The provider's default model, or null for a provider the list doesn't know. */
    public static function default(string $provider): ?string
    {
        return self::PROVIDERS[$provider]['default'] ?? null;
    }

    /**
     * The model a call on this key uses: the saved one, trimmed, or the provider's default when it is blank (a key saved before the picker). Pass the
     * result to the provider and write it to the usage ledger, so the ledger names the model that answered. Null only for a blank model on a provider
     * the list doesn't know.
     */
    public static function resolve(string $provider, ?string $model): ?string
    {
        $model = trim((string) $model);

        return $model !== '' ? $model : self::default($provider);
    }

    /** The model's name for a key's row ("Claude Sonnet 5.5"), the id itself for a model the list doesn't name, or null when resolve() is null. */
    public static function name(string $provider, ?string $model): ?string
    {
        $model = self::resolve($provider, $model);

        return $model === null ? null : (self::PROVIDERS[$provider]['models'][$model] ?? $model);
    }

    /**
     * ModelSelect's `models` prop: the providers asked for, in that order (every one by default), each with its label, default and models. An
     * unknown provider throws: it has no default to preselect, and the page would fall back to a blank model.
     *
     * @param  list<string>|null  $providers
     * @return array<string, array{label: string, default: string, models: list<array{value: string, label: string}>}>
     */
    public static function picker(?array $providers = null): array
    {
        $picker = [];
        foreach ($providers ?? array_keys(self::PROVIDERS) as $provider) {
            $known = self::PROVIDERS[$provider] ?? throw new InvalidArgumentException("AiModels lists no models for the provider \"{$provider}\".");
            $picker[$provider] = ['label' => $known['label'], 'default' => $known['default'],
                'models' => array_map(fn (string $value, string $label): array => ['value' => $value, 'label' => $label], array_keys($known['models']), $known['models'])];
        }

        return $picker;
    }
}
