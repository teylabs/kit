{{--
    <x-kit::pager>: Newer and Older links for a list newest first, for a Blade page with JavaScript off (docs/blade.md). Give it a Laravel `paginator`
    (Newer is its previous page, Older its next; "Page 2 of 5" when it knows the last page), or the `newer` and `older` URLs with `page` and `pages`. It renders
    nothing when there is neither. `newer-label`, `older-label` and the nav's `label` ("Pages") take other words. Three columns, the outer two
    of equal width, keep the page centred when only Newer or only Older shows.
--}}
@props(['paginator' => null, 'newer' => null, 'older' => null, 'page' => null, 'pages' => null, 'newerLabel' => 'Newer', 'olderLabel' => 'Older', 'label' => 'Pages'])
@php
    if ($paginator !== null) {
        $newer ??= $paginator->previousPageUrl();
        $older ??= $paginator->nextPageUrl();
        $page ??= $paginator->currentPage();
        $pages ??= method_exists($paginator, 'lastPage') ? $paginator->lastPage() : null;
    }
@endphp
@if ($newer !== null || $older !== null)
<nav {{ $attributes->class(['grid grid-cols-[1fr_auto_1fr] items-center gap-2']) }} aria-label="{{ $label }}" data-kit-pager>
    @if ($newer !== null)
        <x-kit::button variant="outline" :href="$newer" rel="prev" class="justify-self-start" data-kit-pager-newer>{{ $newerLabel }}</x-kit::button>
    @else
        <span></span>
    @endif
    @if ($page !== null)
        <p class="text-center text-sm text-muted-foreground" data-kit-pager-page>Page {{ $page }}@if ($pages !== null) of {{ $pages }}@endif</p>
    @else
        <span></span>
    @endif
    @if ($older !== null)
        <x-kit::button variant="outline" :href="$older" rel="next" class="justify-self-end" data-kit-pager-older>{{ $olderLabel }}</x-kit::button>
    @else
        <span></span>
    @endif
</nav>
@endif
