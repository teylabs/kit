<?php

namespace Tey\Kit\Features\EarlyAccess;

use Illuminate\Validation\Rule;
use RuntimeException;

/**
 * The early-access form's fields from `kit.early_access.fields`: name and email always first, then the app's own fields in their `order`. The rules and
 * messages are built from the same list, so the page and the server never disagree. A malformed field fails closed with the reason.
 */
final class EarlyAccessFields
{
    public const TYPES = ['text', 'textarea', 'select', 'phone'];

    /** Keys the form itself uses: an app field may not take one. */
    public const RESERVED = ['name', 'email', 'website', 'token', 'wants_updates', 'source'];

    private const MAX = ['text' => 160, 'textarea' => 2000, 'select' => 160, 'phone' => 40];

    /**
     * The app's fields, checked and ordered.
     *
     * @return list<array{key: string, label: string, type: string, required: bool, options: list<array{value: string, label: string}>, max: int, placeholder: ?string, autocomplete: ?string, message: ?string}>
     */
    public static function extra(): array
    {
        $fields = [];
        foreach (array_values((array) config('kit.early_access.fields', [])) as $index => $field) {
            $key = (string) ($field['key'] ?? '');
            if (! preg_match('/\A[a-z][a-z0-9_]*\z/', $key) || in_array($key, self::RESERVED, true)) {
                throw new RuntimeException('kit.early_access.fields: field '.$index.' needs a key of lower-case letters, digits and underscores, other than '.implode(', ', self::RESERVED).'.');
            }
            if (isset($fields[$key])) {
                throw new RuntimeException('kit.early_access.fields: the key '.$key.' is listed twice.');
            }
            $type = (string) ($field['type'] ?? 'text');
            if (! in_array($type, self::TYPES, true)) {
                throw new RuntimeException('kit.early_access.fields.'.$key.': type must be one of '.implode(', ', self::TYPES).'.');
            }
            $options = [];
            foreach ((array) ($field['options'] ?? []) as $value => $label) {
                $options[] = is_int($value) ? ['value' => (string) $label, 'label' => (string) $label] : ['value' => (string) $value, 'label' => (string) $label];
            }
            if ($type === 'select' && $options === []) {
                throw new RuntimeException('kit.early_access.fields.'.$key.': a select needs options.');
            }
            $fields[$key] = ['key' => $key, 'label' => (string) ($field['label'] ?? $key), 'type' => $type, 'required' => (bool) ($field['required'] ?? false), 'options' => $options,
                'max' => (int) ($field['max'] ?? self::MAX[$type]), 'placeholder' => isset($field['placeholder']) ? (string) $field['placeholder'] : null,
                'autocomplete' => isset($field['autocomplete']) ? (string) $field['autocomplete'] : ($type === 'phone' ? 'tel' : null),
                'message' => isset($field['message']) ? (string) $field['message'] : null, '_order' => [(int) ($field['order'] ?? $index), $index]];
        }
        uasort($fields, fn (array $a, array $b): int => $a['_order'] <=> $b['_order']);

        return array_values(array_map(function (array $field): array {
            unset($field['_order']);

            return $field;
        }, $fields));
    }

    /** @return array<string, list<mixed>> */
    public static function rules(): array
    {
        $rules = ['name' => ['required', 'string', 'max:120'], 'email' => ['required', 'string', 'email', 'max:255'], 'website' => ['nullable', 'string', 'max:255'],
            'token' => ['required', 'string', 'max:4096'], 'wants_updates' => ['nullable', 'boolean'],
            // The page the form sat on, as the form posts it: a path on this site, never a URL elsewhere.
            'source' => ['nullable', 'string', 'max:255', 'regex:#\A/(?!/)[^\s\\\\]*\z#']];
        foreach (self::extra() as $field) {
            $rule = [$field['required'] ? 'required' : 'nullable', 'string', 'max:'.$field['max']];
            if ($field['type'] === 'select') {
                $rule[] = Rule::in(array_column($field['options'], 'value'));
            }
            if ($field['type'] === 'phone') {
                $rule[] = 'regex:'.(string) config('kit.early_access.phone_pattern', '/^[\d\s().+-]*\d{3}[\d\s().+-]*$/');
            }
            $rules[$field['key']] = $rule;
        }

        return $rules;
    }

    /** @return array<string, string> */
    public static function messages(): array
    {
        $defaults = (array) config('kit.early_access.messages', []);
        $messages = array_filter(['name.required' => $defaults['name.required'] ?? null, 'email.required' => $defaults['email.required'] ?? null,
            'email.email' => $defaults['email.email'] ?? null, 'token.required' => $defaults['token'] ?? null]);
        foreach (self::extra() as $field) {
            $messages[$field['key'].'.required'] = $field['message'] ?? (string) ($defaults['required'] ?? 'This one is needed.');
            $messages[$field['key'].'.regex'] = $field['message'] ?? (string) ($defaults['phone'] ?? 'That doesn\'t look like a phone number.');
            $messages[$field['key'].'.in'] = $field['message'] ?? (string) ($defaults['select'] ?? 'Pick one of the choices.');
        }

        return $messages;
    }
}
