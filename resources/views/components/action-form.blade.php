{{--
    <x-kit::action-form>: a form that is one button, for a Blade page with JavaScript off (docs/blade.md), such as Sign out. It posts to `action` with the CSRF
    token (`method` post by default; put, patch and delete are spoofed; get carries no token). The button's text is the slot, else `label`; `variant` and
    `full` are <x-kit::button>'s, and other attributes land on the button.
--}}
@props(['action', 'method' => 'post', 'label' => null, 'variant' => 'primary', 'full' => false])
@php
    $verb = strtoupper($method);
@endphp
<form method="{{ $verb === 'GET' ? 'get' : 'post' }}" action="{{ $action }}" @class(['flex w-full' => $full, 'inline-flex' => ! $full]) data-kit-action-form>
    @if ($verb !== 'GET')
        @csrf
    @endif
    @if (! in_array($verb, ['GET', 'POST'], true))
        @method($verb)
    @endif
    <x-kit::button :variant="$variant" :full="$full" {{ $attributes }}>{{ $slot->isEmpty() ? $label : $slot }}</x-kit::button>
</form>
