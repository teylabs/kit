{{--
    <x-kit::input>: a text input for a Blade page with JavaScript off (docs/blade.md). `id` defaults to `name`; the value is the old input, else `value`
    (never for a password). It is aria-invalid while it has an error: inside an <x-kit::field>, the field's own `error`, else the validation error for its
    name, and then it is described by the field's error line. `described-by` adds ids, such as the field's `<id>-description`. Other attributes (`required`,
    `autocomplete`) land on the input.
--}}
@aware(['label' => null, 'error' => null])
@props(['name', 'id' => null, 'type' => 'text', 'value' => null, 'invalid' => false, 'describedBy' => null])
@php
    $id ??= $name;
    $key = trim(str_replace(['][', '[', ']'], ['.', '.', ''], $name), '.');
    $inField = $label !== null;
    $message = ($inField ? $error : null) ?: (isset($errors) ? $errors->first($key) : '');
    $describedBy = array_filter([$describedBy, $inField && $message ? $id.'-error' : null]);
    $value = $type === 'password' ? null : old($key, $value);
@endphp
<input {{ $attributes->merge(array_filter([
    'type' => $type,
    'id' => $id,
    'name' => $name,
    'value' => $value,
    'aria-invalid' => $invalid || $message ? 'true' : null,
    'aria-describedby' => $describedBy ? implode(' ', $describedBy) : null,
], fn ($v) => $v !== null))->class(['min-h-11 w-full min-w-0 rounded-md border border-input bg-background px-3 text-base text-foreground shadow-xs placeholder:text-muted-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring aria-invalid:border-destructive disabled:cursor-not-allowed disabled:opacity-50 sm:text-sm']) }}>
