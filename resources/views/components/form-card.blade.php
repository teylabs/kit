{{--
    <x-kit::form-card>: a card with a heading, a body and actions for a Blade page with JavaScript off (docs/blade.md), such as a link from an email that
    asks for one tap. With `action` the body and actions are a plain <form> (`method` post by default; put, patch and delete are spoofed, and every method but
    get carries the CSRF token). Without it, the card only shows the heading and body. Slots: the default (the body), `header-actions` (beside the heading,
    outside the card's form, so an <x-kit::action-form> such as Sign out can sit there), `actions` (a row of buttons at the end of the form) and `footer`
    (text after it, inside the card). `as` names the card's element (main for a page whose only content it is).
--}}
@props(['title', 'description' => null, 'action' => null, 'method' => 'post', 'as' => 'section', 'heading' => 'h1'])
@php
    $verb = strtoupper($method);
    $titleId = 'form-card-'.substr(md5($title), 0, 8);
@endphp
<{{ $as }} {{ $attributes->class(['w-full min-w-0 space-y-6 rounded-lg bg-card p-6 text-card-foreground shadow-xs ring-1 ring-border sm:p-8']) }} aria-labelledby="{{ $titleId }}" data-kit-form-card>
    @isset($headerActions)
    <div class="flex flex-wrap items-start justify-between gap-x-4 gap-y-3">
    @endisset
    <div class="{{ isset($headerActions) ? 'min-w-0 flex-1 space-y-2' : 'space-y-2' }}">
        <{{ $heading }} id="{{ $titleId }}" class="font-display text-2xl font-semibold tracking-tight">{{ $title }}</{{ $heading }}>
        @if ($description)
            <p class="text-sm text-muted-foreground">{{ $description }}</p>
        @endif
    </div>
    @isset($headerActions)
        <div {{ $headerActions->attributes->class(['flex shrink-0 flex-wrap items-center gap-2']) }} data-kit-form-card-header-actions>{{ $headerActions }}</div>
    </div>
    @endisset
    @if ($action !== null)
        <form method="{{ $verb === 'GET' ? 'get' : 'post' }}" action="{{ $action }}" class="flex flex-col gap-4">
            @if ($verb !== 'GET')
                @csrf
            @endif
            @if (! in_array($verb, ['GET', 'POST'], true))
                @method($verb)
            @endif
            {{ $slot }}
            @isset($actions)
                <div {{ $actions->attributes->class(['flex flex-col-reverse gap-2 sm:flex-row sm:justify-end']) }} data-kit-form-actions>{{ $actions }}</div>
            @endisset
        </form>
    @elseif ($slot->isNotEmpty())
        <div class="space-y-4">{{ $slot }}</div>
    @endif
    @isset($footer)
        <div {{ $footer->attributes->class(['text-sm text-muted-foreground']) }}>{{ $footer }}</div>
    @endisset
</{{ $as }}>
