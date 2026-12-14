{{-- standards-pattern: access-tenancy.signed-link --}}
{{-- An approver's one-tap link to a proposed menu change (MenuProposalLinkController): a plain HTML form, so it works with JavaScript off, in the guest pages' look. Opening it changes nothing; only the button approves. --}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" @class(['dark' => $appearance === 'dark'])>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <meta name="referrer" content="no-referrer">
    @if ($appearance === 'system')
        <script>(function () { try { document.documentElement.classList.toggle('dark', matchMedia('(prefers-color-scheme: dark)').matches); } catch (e) {} })();</script>
    @endif
    <title>Menu change · {{ $business }}</title>
    <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
    <x-kit::brand :icons="false" />
    <x-kit::fonts />
    <x-theme-head />
    @vite('resources/css/app.css')
</head>
<body class="bg-background font-sans text-foreground antialiased">
<div class="flex min-h-svh flex-col items-center justify-center gap-6 bg-muted/40 px-4 py-10 sm:px-6" data-guest-shell>
    <main id="main" class="w-full max-w-md min-w-0 space-y-6 rounded-lg bg-card p-6 text-card-foreground shadow-xs ring-1 ring-border sm:p-8" data-guest-card>
        @if ($state === 'gone')
            <div class="space-y-2">
                <h1 class="font-display text-2xl font-semibold tracking-tight">This link no longer works</h1>
                <p class="text-sm text-muted-foreground" data-proposal-gone>It was used, it expired, or the change was already decided. Open the menu's discussions at {{ $business }} to see where it stands.</p>
            </div>
        @else
            <div class="space-y-2">
                <h1 class="font-display text-2xl font-semibold tracking-tight">
                    @if ($state === 'confirm') Approve this change? @elseif ($state === 'applied') Approved and applied @else Not applied @endif
                </h1>
                <p class="text-sm text-muted-foreground">{{ $dish }} at {{ $business }}</p>
            </div>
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
            @if ($state === 'confirm')
                <form method="post" action="{{ $action }}">
                    @csrf
                    @method('PUT')
                    <button type="submit" class="inline-flex min-h-11 w-full items-center justify-center rounded-md bg-primary px-4 text-sm font-medium text-primary-foreground hover:bg-primary/90 focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:ring-offset-card focus-visible:outline-none" data-proposal-approve>Approve</button>
                </form>
                <p class="text-sm text-muted-foreground">This approves this one change, as you. To decline it, <a href="{{ $discussion }}" class="text-foreground underline underline-offset-2">open the discussion</a>.</p>
            @elseif ($state === 'failed')
                <p role="status" class="rounded-md bg-muted px-4 py-3 text-sm" data-proposal-failed>{{ $reason }}</p>
            @else
                <p role="status" class="text-sm text-muted-foreground" data-proposal-applied>The menu shows it now.</p>
            @endif
        @endif
    </main>
</div>
</body>
</html>
