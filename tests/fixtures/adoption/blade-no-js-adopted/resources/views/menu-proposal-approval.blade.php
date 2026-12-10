{{-- standards-pattern: access-tenancy.signed-link --}}
{{-- An approver's one-tap link to a proposed menu change (MenuProposalLinkController), on the kit's Blade components: a plain HTML form, so it works with JavaScript off. Opening it changes nothing; only the button approves. --}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" @class(['dark' => $appearance === 'dark'])>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <meta name="referrer" content="no-referrer">
    <title>Menu change · {{ $business }}</title>
    <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
    <x-kit::brand :icons="false" />
    <x-kit::fonts />
    <x-theme-head />
    @vite('resources/css/app.css')
</head>
<body class="bg-background font-sans text-foreground antialiased">
<div class="flex min-h-svh flex-col items-center justify-center gap-6 bg-muted/40 px-4 py-10 sm:px-6" data-guest-shell>
    @if ($state === 'gone')
        <x-kit::form-card as="main" id="main" class="max-w-md" title="This link no longer works" description="It was used, it expired, or the change was already decided. Open the menu's discussions at {{ $business }} to see where it stands." />
    @elseif ($state === 'confirm')
        <x-kit::form-card as="main" id="main" class="max-w-md" title="Approve this change?" description="{{ $dish }} at {{ $business }}" :action="$action" method="put">
            @if ($changes !== [])
                <dl class="grid gap-2 text-sm sm:grid-cols-[8rem_1fr]">
                    @foreach ($changes as $line)
                        <dt class="text-muted-foreground">{{ $line['label'] }}</dt>
                        <dd>{{ $line['from'] }} → {{ $line['to'] }}</dd>
                    @endforeach
                </dl>
            @endif
            @if ($quote)
                <blockquote class="border-l-2 border-border pl-3 text-sm text-muted-foreground">“{{ $quote }}”</blockquote>
            @endif
            <x-slot:actions><x-kit::button full data-proposal-approve>Approve</x-kit::button></x-slot:actions>
            <x-slot:footer>This approves this one change, as you. To decline it, <a href="{{ $discussion }}" class="text-foreground underline underline-offset-2">open the discussion</a>.</x-slot:footer>
        </x-kit::form-card>
    @else
        <x-kit::form-card as="main" id="main" class="max-w-md" :title="$state === 'applied' ? 'Approved and applied' : 'Not applied'" description="{{ $dish }} at {{ $business }}">
            @if ($state === 'failed')
                <p role="status" class="rounded-md bg-muted px-4 py-3 text-sm" data-proposal-failed>{{ $reason }}</p>
            @else
                <p role="status" class="text-sm text-muted-foreground" data-proposal-applied>The menu shows it now.</p>
            @endif
        </x-kit::form-card>
    @endif
</div>
</body>
</html>
