<!doctype html><html lang="en"><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex"><title>{{ $done ? 'Emails stopped' : 'Stop these emails' }} · {{ $name }}</title>
<style>body{margin:0;padding:2rem 1rem;color:#18181b;background:#fff;line-height:1.5}main{max-width:36rem;margin:0 auto}h1{font-size:1.5rem;line-height:1.3;margin:0 0 .75rem}button{font:inherit;padding:.5rem 1rem;border-radius:.375rem;border:0;background:#18181b;color:#fff;cursor:pointer}@media (prefers-color-scheme:dark){body{color:#f4f4f5;background:#09090b}button{background:#f4f4f5;color:#09090b}}</style><main>
@if ($done)
<h1>Emails stopped</h1>
<p>{{ $sender }} won't email {{ $address }} again. Mail you ask for yourself, such as a sign-in code, and mail you’re owed, such as an invoice, still arrive.</p>
@else
<h1>Stop these emails?</h1>
<p>{{ $sender }} will stop emailing {{ $address }}. Mail you ask for yourself, such as a sign-in code, and mail you’re owed, such as an invoice, still arrive.</p>
<form method="post" action="{{ $action }}"><button type="submit">Stop these emails</button></form>
@endif
</main></html>
