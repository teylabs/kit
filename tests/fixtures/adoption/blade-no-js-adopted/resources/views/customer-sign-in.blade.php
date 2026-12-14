{{-- standards-pattern: access-tenancy.signed-link --}}
{{-- A kitchen's customer sign-in (CustomerSignInController, CustomerSignInLinkController) and a signed-in customer's orders (CustomerOrdersController), on the kit's Blade components: plain HTML forms and links, so it works with JavaScript off, the kitchen's lockup over a card on the tinted ground, Sign out as a one-button form and Newer/Older as the kit's pager. Dark mode comes from the appearance cookie. --}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" @class(['dark' => $appearance === 'dark'])>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <meta name="referrer" content="no-referrer">
    <title>{{ $state === 'orders' ? 'My orders' : 'Sign in' }} · {{ $business }}</title>
    <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
    <x-kit::brand :icons="false" />
    <x-kit::fonts />
    <x-theme-head />
    @vite('resources/css/app.css')
</head>
<body class="bg-background font-sans text-foreground antialiased">
<div class="flex min-h-svh flex-col items-center justify-center gap-6 bg-muted/40 px-4 py-10 sm:px-6" data-guest-shell>
    <x-kit::guest-header :name="$business" :href="$home" :logo="$logo" />

    @if ($state === 'confirm')
        <x-kit::form-card as="main" id="main" class="max-w-md" :title="$purpose === 'invite' ? 'Welcome' : 'Welcome back'" description="Sign in to order from {{ $business }} and see your orders." :action="$action" method="put">
            <x-slot:actions><x-kit::button full data-sign-in-confirm>Sign in</x-kit::button></x-slot:actions>
            <x-slot:footer>You stay signed in on this device until you sign out.</x-slot:footer>
        </x-kit::form-card>
    @elseif ($state === 'gone')
        <x-kit::form-card as="main" id="main" class="max-w-md" title="This link no longer works" description="Ask {{ $business }} for a new link." />
    @elseif ($state === 'uninvited')
        <x-kit::form-card as="main" id="main" class="max-w-md" title="No orders to show" description="{{ $business }} takes orders by invitation. Ask them for one." />
    @elseif ($state === 'orders')
        <x-kit::form-card as="main" id="main" class="max-w-2xl" title="My orders" description="At {{ $business }}, signed in as {{ $email }}.">
            <x-slot:header-actions><x-kit::action-form :action="route('customer.sign-out', ['hub' => $hub])" label="Sign out" variant="outline" data-sign-out /></x-slot:header-actions>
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
                    <x-kit::pager :paginator="$orders" />
                </section>
            @endif
            @if ($menu !== null)
                <x-kit::button :href="$menu">Order from {{ $business }}</x-kit::button>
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
        </x-kit::form-card>
    @else
        <x-kit::form-card as="main" id="main" class="max-w-md" title="Sign in" description="{{ $business }} takes orders by invitation. Not invited yet? Ask them." :action="route('customer.sign-in.store', ['hub' => $hub])">
            @if ($sent)
                <p role="status" class="rounded-md bg-muted px-4 py-3 text-sm" data-sign-in-sent>If this email is on {{ $business }}'s list, a sign-in link is on its way. Check your inbox.</p>
            @endif
            <x-kit::field label="Email" name="email">
                <x-kit::input name="email" type="email" required autocomplete="email" />
            </x-kit::field>
            <x-slot:actions><x-kit::button full>Email me a sign-in link</x-kit::button></x-slot:actions>
        </x-kit::form-card>
    @endif
</div>
</body>
</html>
