@props(['manage' => true, 'brand' => null, 'legal' => null])
@php($brand ??= \Tey\Kit\Brand::mailBrand())
@if (filled($legal))
{{ $legal }}
@endif
{{ $brand['footer_identity'] ?? $brand['identity'] ?? config('app.name') }}
@if (filled($brand['sender'] ?? null))
{{ $brand['sender'] }}{{ filled($brand['credit_url'] ?? null) && filled($brand['credit_text'] ?? null) ? ' ('.$brand['credit_url'].')' : '' }}
@endif
@if (is_array($brand['powered_by'] ?? null))
Powered by {{ $brand['powered_by']['name'] }}{{ $brand['powered_by']['url'] ? ': '.$brand['powered_by']['url'] : '' }}
@endif
@if ($manage)
{{ __('Manage notifications') }}: {{ $brand['manage_url'] ?? '' }}
@endif
