{{-- The foot of every kit mail, muted, smaller and centred, in the system sans stack the mail theme gives every element (the brand's web font never reaches mail). Line 1: the support contact
     (its address as its own link text, so it reads where a client strips links), then "Manage your account", "Stop these emails" or nothing, by recipient,
     and "Unsubscribe" for commercial mail, all one colour. Line 2, plain text: the credit and the postal address, each part whole; on a phone each takes
     its own line and the separators go (the layout's max-width rule). "Sent for {customer}" leads it on a line of its own, since with it the line would wrap
     on any width and leave a separator dangling; the text part keeps all three on one line. Brand::mailFooterLines() decides the parts. --}}
@props(['recipient' => 'account', 'commercial' => false, 'unsubscribe' => null, 'sentFor' => null, 'brand' => null, 'legal' => null])
@php($brand ??= \Tey\Kit\Brand::mailBrand())
@php($lines = \Tey\Kit\Brand::mailFooterLines($brand, (string) $recipient, (bool) $commercial, $unsubscribe, $sentFor))
@php($text = 'font-size: 12px; line-height: 1.5em; text-align: center; color: #71717a;')
@php($linkStyle = 'color: #71717a; text-decoration: underline;')
<tr>
<td>
<table class="footer" align="center" width="570" cellpadding="0" cellspacing="0" role="presentation">
<tr>
<td class="content-cell" align="center">
@if (filled($legal))
<p style="{!! $text !!}" data-mail-legal>{{ $legal }}</p>
@endif
@if ($lines['links'] !== [])
<p style="{!! $text !!}" data-mail-links>@foreach ($lines['links'] as $link)@if (! $loop->first) · @endif<a style="{!! $linkStyle !!}" href="{{ $link['url'] }}">{{ $link['label'] }}</a>@endforeach</p>
@endif
@if ($lines['parts'] !== [])
@php($lead = filled($sentFor) ? $lines['parts'][0] : null)
<p style="{!! $text !!}" data-mail-sender>@if ($lead !== null)<span class="footer-part footer-lead" style="display: block; white-space: nowrap;">{{ $lead }}</span>@endif @foreach ($lead === null ? $lines['parts'] : array_slice($lines['parts'], 1) as $part)@if (! $loop->first) <span class="footer-separator">·</span> @endif<span class="footer-part" style="white-space: nowrap;">{{ $part }}</span>@endforeach</p>
@endif
@if (is_array($brand['powered_by'] ?? null))
<p style="{!! $text !!}">@if ($brand['powered_by']['url'])<a style="{!! $linkStyle !!}" href="{{ $brand['powered_by']['url'] }}">Powered by {{ $brand['powered_by']['name'] }}</a>@else Powered by {{ $brand['powered_by']['name'] }}@endif</p>
@endif
</td>
</tr>
</table>
</td>
</tr>
