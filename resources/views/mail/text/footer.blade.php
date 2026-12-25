@props(['recipient' => 'account', 'commercial' => false, 'unsubscribe' => null, 'sentFor' => null, 'brand' => null, 'legal' => null])
@php($brand ??= \Tey\Kit\Brand::mailBrand())
@php($lines = \Tey\Kit\Brand::mailFooterLines($brand, (string) $recipient, (bool) $commercial, $unsubscribe, $sentFor))
@if (filled($legal))
{{ $legal }}
@endif
@if ($lines['links'] !== [])
{{ implode(' · ', array_map(fn (array $link): string => str_starts_with($link['url'], 'mailto:') || $link['url'] === $link['label'] ? $link['label'] : $link['label'].': '.$link['url'], $lines['links'])) }}
@endif
@if ($lines['parts'] !== [])
{{ implode(' · ', $lines['parts']) }}
@endif
@if (is_array($brand['powered_by'] ?? null))
Powered by {{ $brand['powered_by']['name'] }}{{ $brand['powered_by']['url'] ? ': '.$brand['powered_by']['url'] : '' }}
@endif
