<?php

namespace Tey\Kit\Support;

use InvalidArgumentException;
use SensitiveParameter;
use Tey\Kit\Features\Core\Data\Action;

/**
 * The props of the kit's AI keys section (AiKeysSection in @kit/ui, docs/ai-keys.md), which an app mounts on Settings › Agent Integration with
 * kit.mcp.page.sections: `['component' => 'AiKeys', 'order' => …, 'props' => <a rule that returns props()>]`. The app keeps its keys, their storage and
 * its routes; this builds the section's shape from them, so every app draws the same rows. A key never reaches the page: a row carries its last four
 * characters only (hint()), and key() refuses a longer hint.
 */
final class AiKeysSection
{
    public const STATUSES = ['working', 'failed', 'untested', 'off'];

    /**
     * The section's props. `$keys` are key() rows, in the order they are tried; `$providers` the providers the app offers, in its order (every one
     * AiModels lists by default). Null actions leave the section read-only: no Add key, no order.
     *
     * @param  list<array<string, mixed>>  $keys
     * @param  list<string>|null  $providers
     * @return array{keys: list<array<string, mixed>>, models: array<string, mixed>, add: ?\Tey\Kit\Features\Core\Data\Action, reorder: ?\Tey\Kit\Features\Core\Data\Action, usage: ?string}
     */
    public static function props(array $keys, ?Action $add = null, ?Action $reorder = null, ?string $usage = null, ?array $providers = null): array
    {
        return ['keys' => array_values($keys), 'models' => AiModels::picker($providers), 'add' => $add, 'reorder' => $reorder, 'usage' => $usage];
    }

    /**
     * One key's row. `$model` is as saved (blank resolves to the provider's default, AiModels::resolve()); `$hint` its last four characters, from
     * hint() when it was saved. A key that is off reads Off whatever its last test said. `$usage` is its last 30 days (`calls`, `failed`), or null.
     * `$save` (PUT `enabled`, or `model`, `label` and `api_key`, with `lock_version`), `$remove` and `$check` are null for a viewer who may only read.
     *
     * @param  array{calls: int, failed: int}|null  $usage
     * @return array<string, mixed>
     */
    public static function key(int|string $id, string $label, string $provider, ?string $model, string $hint, bool $enabled, string $status, ?string $lastError = null, ?string $checkedAt = null, ?int $lockVersion = null, ?array $usage = null, ?Action $save = null, ?Action $remove = null, ?Action $check = null): array
    {
        $known = AiModels::PROVIDERS[$provider] ?? throw new InvalidArgumentException("AiModels lists no provider \"{$provider}\".");
        if (! in_array($status, self::STATUSES, true)) {
            throw new InvalidArgumentException('A key\'s status is one of '.implode(', ', self::STATUSES).'.');
        }
        // Fail closed: anything longer than four characters may be the key itself.
        if (mb_strlen($hint) < 1 || mb_strlen($hint) > 4) {
            throw new InvalidArgumentException('A key\'s hint is its last four characters at most (AiKeysSection::hint()), never the key.');
        }

        return [
            'id' => (string) $id,
            'label' => trim($label) !== '' ? $label : $known['label'],
            'provider' => $provider,
            'provider_label' => $known['label'],
            'model' => (string) AiModels::resolve($provider, $model),
            'model_name' => (string) AiModels::name($provider, $model),
            'key_hint' => $hint,
            'enabled' => $enabled,
            'status' => $enabled ? $status : 'off',
            'last_error' => $lastError,
            'checked_at' => $checkedAt,
            'lock_version' => $lockVersion,
            'usage' => $usage === null ? null : ['calls' => (int) $usage['calls'], 'failed' => (int) $usage['failed']],
            'save' => $save,
            'remove' => $remove,
            'check' => $check,
        ];
    }

    /** The last four characters of a key, the only part of it a page shows ("•••• 1234"). Store it beside the encrypted key when the key is saved. */
    public static function hint(#[SensitiveParameter] string $key): string
    {
        $key = trim($key);
        if (mb_strlen($key) < 8) {
            throw new InvalidArgumentException('A key this short would show too much of itself in its last four characters.');
        }

        return mb_substr($key, -4);
    }
}
