{{--
    <x-kit::field>: a labelled field for a Blade page with JavaScript off (docs/blade.md), as the Vue Field: the label, the control, an optional
    description and the error as an alert. With no slot it draws an <x-kit::input> for `name`; for `type`, `required` and the rest, put an <x-kit::input>
    in the slot instead (it reads this field's error, and takes `described-by="<id>-description"` when the field has a description). The error is `error`, else the validation error for `name` (a bracket name reads its dot key).
--}}
@props(['label', 'name' => null, 'id' => null, 'description' => null, 'error' => null])
@php
    $id ??= $name;
    $key = $name === null ? null : trim(str_replace(['][', '[', ']'], ['.', '.', ''], $name), '.');
    $message = $error ?: ($key !== null && isset($errors) ? $errors->first($key) : '');
@endphp
<div {{ $attributes->class(['grid min-w-0 content-start gap-2']) }} @if ($name !== null) data-field-name="{{ $name }}" @endif>
    <label id="{{ $id }}-label" for="{{ $id }}" class="text-sm leading-none font-medium">{{ $label }}</label>
    @if ($slot->isEmpty())
        <x-kit::input :name="$name" :id="$id" :described-by="$description ? $id.'-description' : null" />
    @else
        {{ $slot }}
    @endif
    @if ($description)
        <p id="{{ $id }}-description" class="text-sm text-muted-foreground">{{ $description }}</p>
    @endif
    @if ($message)
        <p id="{{ $id }}-error" role="alert" class="text-sm text-destructive-text">{{ $message }}</p>
    @endif
</div>
