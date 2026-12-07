@props(['url', 'brand' => null])
@php($brand ??= config('mail.brand', []))
@php($lockup = $brand['lockup'] ?? null)
{{-- `header_url` (Brand::mail): app.url for platform mail, the tenant's `url` or none for tenant mail. --}}
@php($href = array_key_exists('header_url', $brand) ? $brand['header_url'] : $url)
<tr>
<td class="header" align="center">
@if ($href)<a href="{{ $href }}" style="display: inline-block;">@endif
@if (is_array($lockup) && is_string($lockup['file'] ?? null) && is_file($lockup['file']))
{{-- The kit swaps this placeholder for the lockup as an inline CID attachment when the message is sent: mail never links a remote image. --}}
<img src="kit-lockup:" width="{{ (int) $lockup['width'] }}" height="{{ (int) $lockup['height'] }}" alt="{{ $brand['name'] ?? config('app.name') }}" style="display: block; width: {{ (int) $lockup['width'] }}px; max-width: 100%; height: auto; border: 0; margin: 0 auto;">
@else
{!! $slot !!}
@endif
@if ($href)</a>@endif
</td>
</tr>
