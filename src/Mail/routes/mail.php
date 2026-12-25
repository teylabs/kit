<?php

use Illuminate\Support\Facades\Route;
use Tey\Kit\Mail\MailSuppressions;

// "Stop these emails" (MailSuppressions): no session, sign-in or CSRF, only the link's own signature, so it works from any mail client and its one-click POST.
// The signature is checked first, so only genuine links reach the throttle; its own key and a high limit leave room for a provider's one-click POSTs, which
// come from a few addresses after a large mailing.
Route::match(['GET', 'POST'], 'mail/stop', MailSuppressions::class)->middleware(['signed:relative', 'throttle:600,1,kit-mail-stop'])->name(MailSuppressions::ROUTE);
