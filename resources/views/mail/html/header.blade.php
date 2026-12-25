@props(['url', 'brand' => null])
@php($brand ??= config('mail.brand', []))
@php($lockup = $brand['lockup'] ?? null)
@php($mark = is_string($brand['mark'] ?? null) && is_file($brand['mark']))
{{-- `header_url` (Brand::mail): app.url for platform mail, the tenant's `url` or none for tenant mail. --}}
@php($href = array_key_exists('header_url', $brand) ? $brand['header_url'] : $url)
<tr>
<td class="header" align="center">
@if (is_array($lockup) && is_string($lockup['file'] ?? null) && is_file($lockup['file']))
@if ($href)<a href="{{ $href }}" style="display: inline-block;">@endif
{{-- The kit swaps this placeholder for the lockup as an inline CID attachment when the message is sent: mail never links a remote image. --}}
<img src="kit-lockup:" width="{{ (int) $lockup['width'] }}" height="{{ (int) $lockup['height'] }}" alt="{{ $brand['name'] ?? config('app.name') }}" style="display: block; width: {{ (int) $lockup['width'] }}px; max-width: 100%; height: auto; border: 0; margin: 0 auto;">
@if ($href)</a>@endif
@else
{{-- The default header: the mark (kit:brand's mail-mark.png, inline, decorative) with the product's name beside it as live text, so the name shows when a client
     blocks images. `kit.brand.mail.header_name` 'heading' (the default) gives a name that links nowhere the linked one's size and weight (the theme's `.header a`). --}}
<table role="presentation" align="center" cellpadding="0" cellspacing="0" style="margin: 0 auto;">
<tr>
@if ($mark)
<td style="padding-right: 10px; vertical-align: middle;">@if ($href)<a href="{{ $href }}" style="display: inline-block;">@endif<img src="kit-mark:" width="32" height="32" alt="" style="display: block; width: 32px; height: 32px; border: 0;">@if ($href)</a>@endif</td>
@endif
<td style="vertical-align: middle;">
@if ($href)<a href="{{ $href }}" style="display: inline-block;">{!! $slot !!}</a>
@elseif (($brand['header_name'] ?? null) === 'heading')
<span class="header-name" style="display: inline-block; color: #18181b; font-size: 19px; font-weight: bold;">{!! $slot !!}</span>
@else
{!! $slot !!}
@endif
</td>
</tr>
</table>
@endif
</td>
</tr>
