{{--
    <x-kit::guest-header>: the lockup over a guest page's card for a Blade page with JavaScript off (docs/blade.md), as the Vue GuestShell draws it: the
    logo, or the name's initial beside the name, linking home. `name` defaults to app.name and `href` to the app's root; `logo` is an image URL (its alt
    is the name), and `logo-dark` one for `.dark`. A <header>, so it is the page's banner beside its <main>.
--}}
@props(['name' => null, 'href' => null, 'logo' => null, 'logoDark' => null])
@php
    $name ??= (string) config('app.name');
    $href ??= url('/');
@endphp
<header {{ $attributes->class(['flex shrink-0 items-center justify-center']) }} data-kit-guest-header>
    <a href="{{ $href }}" class="flex min-h-11 min-w-0 shrink-0 items-center gap-2 rounded-md px-1 text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none" data-kit-guest-lockup>
        @if ($logo)
            <img src="{{ $logo }}" alt="{{ $name }}" @class(['h-[var(--shell-lockup-height,var(--shell-mark-height,2rem))] w-auto max-w-full object-contain', 'dark:hidden' => $logoDark])>
            @if ($logoDark)
                <img src="{{ $logoDark }}" alt="{{ $name }}" class="hidden h-[var(--shell-lockup-height,var(--shell-mark-height,2rem))] w-auto max-w-full object-contain dark:block">
            @endif
        @else
            <span class="flex size-6 shrink-0 items-center justify-center rounded-md bg-foreground/10 text-xs font-semibold" aria-hidden="true">{{ mb_substr($name, 0, 1) }}</span>
            <span class="truncate text-sm font-semibold">{{ $name }}</span>
        @endif
    </a>
</header>
