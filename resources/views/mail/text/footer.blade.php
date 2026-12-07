@props(['manage' => true, 'brand' => null])
@php($brand ??= config('mail.brand', []))
{{ $brand['footer_identity'] ?? $brand['identity'] ?? config('app.name') }}
@if (filled($brand['sender'] ?? null))
{{ $brand['sender'] }}
@endif
@if (is_array($brand['powered_by'] ?? null))
Powered by {{ $brand['powered_by']['name'] }}{{ $brand['powered_by']['url'] ? ': '.$brand['powered_by']['url'] : '' }}
@endif
@if ($manage)
{{ __('Manage notifications') }}: {{ $brand['manage_url'] ?? '' }}
@endif
