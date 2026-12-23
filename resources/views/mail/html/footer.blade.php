@props(['manage' => true, 'brand' => null, 'legal' => null])
@php($brand ??= \Tey\Kit\Brand::mailBrand())
<tr>
<td>
<table class="footer" align="center" width="570" cellpadding="0" cellspacing="0" role="presentation">
<tr>
<td class="content-cell" align="center">
@if (filled($legal))
<p style="color: #71717a;" data-mail-legal>{{ $legal }}</p>
@endif
<p style="color: #71717a;">{{ $brand['footer_identity'] ?? $brand['identity'] ?? config('app.name') }}</p>
@if (filled($brand['sender'] ?? null))
<p style="color: #71717a;">@if (filled($brand['credit_url'] ?? null) && filled($brand['credit_text'] ?? null) && str_starts_with((string) $brand['sender'], (string) $brand['credit_text']))<a style="color: #71717a;" href="{{ $brand['credit_url'] }}">{{ $brand['credit_text'] }}</a>{{ substr((string) $brand['sender'], strlen((string) $brand['credit_text'])) }}@else{{ $brand['sender'] }}@endif</p>
@endif
@if (is_array($brand['powered_by'] ?? null))
<p style="color: #a1a1aa;">@if ($brand['powered_by']['url'])<a style="color: #a1a1aa;" href="{{ $brand['powered_by']['url'] }}">Powered by {{ $brand['powered_by']['name'] }}</a>@else Powered by {{ $brand['powered_by']['name'] }}@endif</p>
@endif
@if ($manage)
<p style="color: #71717a;"><a style="color: #71717a;" href="{{ $brand['manage_url'] ?? Tey\Kit\Mail\MailUrl::to('/') }}">{{ __('Manage notifications') }}</a></p>
@endif
</td>
</tr>
</table>
</td>
</tr>
