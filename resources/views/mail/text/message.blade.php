{{-- `manage`: false leaves out the manage-notifications link, for mail a person cannot opt out of (a password reset, an address check). --}}
{{-- `legal`: the workspace's line that leads the footer (its name and mailing address), or null. --}}
@props(['manage' => true, 'brand' => null, 'legal' => null])
@php($brand ??= \Tey\Kit\Brand::mailBrand())
<x-mail::layout>
    {{-- Header --}}
    <x-slot:header>
        <x-mail::header :url="config('app.url')" :brand="$brand">
            {{ $brand['identity'] ?? config('app.name') }}
        </x-mail::header>
    </x-slot:header>

    {{-- Body --}}
    {{ $slot }}

    {{-- Subcopy --}}
    @isset($subcopy)
        <x-slot:subcopy>
            <x-mail::subcopy>
                {{ $subcopy }}
            </x-mail::subcopy>
        </x-slot:subcopy>
    @endisset

    {{-- Footer --}}
    <x-slot:footer>
        <x-mail::footer :manage="$manage" :brand="$brand" :legal="$legal" />
    </x-slot:footer>
</x-mail::layout>
