{{-- `recipient`: account, guest, requested or transactional (FluentMailMessage::recipient()), which picks the footer's links. `commercial` adds "Unsubscribe" (to `unsubscribe`, else the stop link). --}}
{{-- `legal`: the workspace's line that leads the footer (its name and mailing address), or null. `sentFor`: the customer the mail is sent for, which starts the footer's legal line. --}}
{{-- `preheader` is for inbox previews, so the text part leaves it out. --}}
@props(['recipient' => 'account', 'commercial' => false, 'unsubscribe' => null, 'sentFor' => null, 'brand' => null, 'legal' => null, 'preheader' => null])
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
        <x-mail::footer :recipient="$recipient" :commercial="$commercial" :unsubscribe="$unsubscribe" :sent-for="$sentFor" :brand="$brand" :legal="$legal" />
    </x-slot:footer>
</x-mail::layout>
