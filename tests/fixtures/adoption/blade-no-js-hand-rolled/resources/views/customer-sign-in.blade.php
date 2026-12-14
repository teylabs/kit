{{-- standards-pattern: access-tenancy.signed-link --}}
{{-- A kitchen's customer sign-in (CustomerSignInController, CustomerSignInLinkController) and a signed-in customer's orders (CustomerOrdersController): plain HTML forms and links, so it works with JavaScript off, in the guest pages' look (GuestLayout): the kitchen's lockup over a card on the tinted ground. Dark mode comes from the appearance cookie; the script below only follows the system setting where it can run. --}}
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
    <title>{{ $state === 'orders' ? 'My orders' : 'Sign in' }} · {{ $business }}</title>
    <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
    <x-kit::brand :icons="false" />
    <x-kit::fonts />
    <x-theme-head />
    @vite('resources/css/app.css')
</head>
<body class="bg-background font-sans text-foreground antialiased">
<div class="flex min-h-svh flex-col items-center justify-center gap-6 bg-muted/40 px-4 py-10 sm:px-6" data-guest-shell>
    <header class="flex shrink-0 items-center justify-center">
        <a href="{{ $home }}" aria-label="{{ $business }}" class="flex h-[var(--shell-lockup-height,var(--shell-mark-height,2rem))] shrink-0 items-center rounded-md px-1 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none" data-guest-wordmark>
            @if ($logo)
                <img src="{{ $logo }}" alt="{{ $business }}" class="h-full w-auto max-w-full object-contain">
            @else
                <span class="flex size-6 items-center justify-center rounded-md bg-foreground/10 text-xs font-semibold" aria-hidden="true">{{ mb_substr($business, 0, 1) }}</span>
                <span class="ml-2 truncate text-sm font-semibold">{{ $business }}</span>
            @endif
        </a>
    </header>
    <main id="main" @class(['w-full min-w-0 space-y-6 rounded-lg bg-card p-6 text-card-foreground shadow-xs ring-1 ring-border sm:p-8', 'max-w-md' => $state !== 'orders', 'max-w-2xl' => $state === 'orders']) data-guest-card>

        @if ($state === 'confirm')
            <div class="space-y-2">
                <h1 class="font-display text-2xl font-semibold tracking-tight">{{ $purpose === 'invite' ? 'Welcome' : 'Welcome back' }}</h1>
                <p class="text-sm text-muted-foreground">Sign in to order from {{ $business }} and see your orders.</p>
            </div>
            <form method="post" action="{{ $action }}">
                @csrf
                @method('PUT')
                <button type="submit" class="inline-flex min-h-11 w-full items-center justify-center rounded-md bg-primary px-4 text-sm font-medium text-primary-foreground hover:bg-primary/90 focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:ring-offset-card focus-visible:outline-none" data-sign-in-confirm>Sign in</button>
            </form>
            <p class="text-sm text-muted-foreground">You stay signed in on this device until you sign out.</p>
        @elseif ($state === 'gone')
            <div class="space-y-2">
                <h1 class="font-display text-2xl font-semibold tracking-tight">This link no longer works</h1>
                <p class="text-sm text-muted-foreground" data-sign-in-gone>Ask {{ $business }} for a new link.</p>
            </div>
        @elseif ($state === 'uninvited')
            <div class="space-y-2">
                <h1 class="font-display text-2xl font-semibold tracking-tight">No orders to show</h1>
                <p class="text-sm text-muted-foreground" data-my-orders-uninvited>{{ $business }} takes orders by invitation. Ask them for one.</p>
            </div>
        @elseif ($state === 'orders')
            <div class="flex flex-wrap items-start justify-between gap-4">
                <div class="space-y-1">
                    <h1 class="font-display text-2xl font-semibold tracking-tight">My orders</h1>
                    <p class="text-sm text-muted-foreground">At {{ $business }}, signed in as {{ $email }}.</p>
                </div>
                <form method="post" action="{{ route('customer.sign-out', ['hub' => $hub]) }}">
                    @csrf
                    <button type="submit" class="inline-flex min-h-11 items-center justify-center rounded-md px-4 text-sm font-medium focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:ring-offset-card focus-visible:outline-none border border-input bg-background hover:bg-muted" data-sign-out>Sign out</button>
                </form>
            </div>
            @if ($orders !== null)
                <section class="space-y-3" aria-labelledby="orders-heading">
                    <h2 id="orders-heading" class="sr-only">Orders</h2>
                    @forelse ($orders as $order)
                        <a href="{{ $order['url'] }}" class="block rounded-md p-4 ring-1 ring-border hover:bg-muted/60 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none" data-my-order>
                            <span class="flex flex-wrap items-baseline justify-between gap-2">
                                <span class="font-medium">{{ $order['label'] }}</span>
                                <span class="text-sm font-medium tabular-nums">{{ $order['total'] }}</span>
                            </span>
                            <span class="mt-1 block text-sm text-muted-foreground">{{ $order['status'] }} · {{ $order['how'] }} {{ $order['handover'] }}</span>
                            <span class="block text-sm text-muted-foreground">Placed {{ $order['placed'] }}</span>
                        </a>
                    @empty
                        <p class="text-sm text-muted-foreground" data-my-orders-empty>No orders yet.</p>
                    @endforelse
                    @if ($orders->hasPages())
                        <nav class="flex items-center justify-between gap-4 text-sm" aria-label="Pages">
                            @if ($orders->previousPageUrl())<a href="{{ $orders->previousPageUrl() }}" class="underline underline-offset-4" rel="prev">Newer</a>@else<span></span>@endif
                            <span class="text-muted-foreground">Page {{ $orders->currentPage() }} of {{ $orders->lastPage() }}</span>
                            @if ($orders->nextPageUrl())<a href="{{ $orders->nextPageUrl() }}" class="underline underline-offset-4" rel="next">Older</a>@else<span></span>@endif
                        </nav>
                    @endif
                </section>
            @endif
            @if ($menu !== null)
                <a href="{{ $menu }}" class="inline-flex min-h-11 items-center justify-center rounded-md px-4 text-sm font-medium focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:ring-offset-card focus-visible:outline-none bg-primary text-primary-foreground hover:bg-primary/90">Order from {{ $business }}</a>
            @endif
            @if ($earlier !== [])
                <section class="space-y-3" aria-labelledby="earlier-heading" data-my-orders-earlier>
                    <div class="space-y-1">
                        <h2 id="earlier-heading" class="text-base font-semibold">Earlier orders</h2>
                        <p class="text-sm text-muted-foreground">From {{ $business }}'s old store{{ $earlierCount > count($earlier) ? ': the latest '.count($earlier).' of '.$earlierCount : '' }}.</p>
                    </div>
                    <ul class="divide-y divide-border rounded-md ring-1 ring-border">
                        @foreach ($earlier as $past)
                            <li class="space-y-1 p-4">
                                <span class="flex flex-wrap items-baseline justify-between gap-2">
                                    <span class="font-medium">{{ $past['number'] }}</span>
                                    <span class="text-sm tabular-nums">{{ $past['total'] }}</span>
                                </span>
                                <span class="block text-sm text-muted-foreground">{{ $past['placed'] }}</span>
                                <span class="block text-sm">{{ $past['items'] }}</span>
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endif
        @else
            <div class="space-y-2">
                <h1 class="font-display text-2xl font-semibold tracking-tight">Sign in</h1>
                <p class="text-sm text-muted-foreground">{{ $business }} takes orders by invitation. Not invited yet? Ask them.</p>
            </div>
            @if ($sent)
                <p role="status" class="rounded-md bg-muted px-4 py-3 text-sm" data-sign-in-sent>If this email is on {{ $business }}'s list, a sign-in link is on its way. Check your inbox.</p>
            @endif
            <form method="post" action="{{ route('customer.sign-in.store', ['hub' => $hub]) }}" class="flex flex-col gap-4">
                @csrf
                <div class="flex flex-col gap-2">
                    <label for="email" class="text-sm font-medium">Email</label>
                    <input id="email" name="email" type="email" required autocomplete="email" value="{{ old('email') }}" @if ($errors->has('email')) aria-invalid="true" aria-describedby="email-error" @endif class="min-h-11 rounded-md border border-input bg-background px-3 text-base text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none sm:text-sm">
                    @error('email')
                        <p id="email-error" class="text-sm text-destructive">{{ $message }}</p>
                    @enderror
                </div>
                <button type="submit" class="inline-flex min-h-11 items-center justify-center rounded-md bg-primary px-4 text-sm font-medium text-primary-foreground hover:bg-primary/90 focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:ring-offset-card focus-visible:outline-none">Email me a sign-in link</button>
            </form>
        @endif
    </main>
</div>
</body>
</html>
