{{--
    <x-kit::button>: the kit's button for a Blade page that must work with JavaScript off (docs/blade.md). A submit button by default; `href` makes it a
    link styled as this button. `variant` is primary, outline, ghost or destructive; `full` stretches it across its form. Every variant but ghost sets its own text colour, so an outline button in muted text (a card's footer) still reads as
    a button. Other attributes land on the element.
--}}
@props(['variant' => 'primary', 'type' => 'submit', 'href' => null, 'full' => false])
@php
    $classes = [
        'inline-flex min-h-11 items-center justify-center gap-2 rounded-md px-4 text-sm font-medium whitespace-nowrap transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:ring-offset-background disabled:pointer-events-none disabled:opacity-50',
        'w-full' => $full,
        'bg-primary text-primary-foreground shadow-xs hover:bg-[color:var(--primary-hover,color-mix(in_oklab,var(--primary)_90%,transparent))]' => $variant === 'primary',
        'border border-input bg-background text-foreground shadow-xs hover:bg-accent hover:text-accent-foreground' => $variant === 'outline',
        'hover:bg-accent hover:text-accent-foreground' => $variant === 'ghost',
        'bg-destructive text-destructive-foreground shadow-xs hover:bg-destructive/90' => $variant === 'destructive',
    ];
@endphp
@if ($href !== null)
<a href="{{ $href }}" {{ $attributes->class($classes) }} data-kit-button="{{ $variant }}">{{ $slot }}</a>
@else
<button type="{{ $type }}" {{ $attributes->class($classes) }} data-kit-button="{{ $variant }}">{{ $slot }}</button>
@endif
