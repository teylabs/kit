<?php

namespace Tey\Kit\Features\EarlyAccess;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Tey\Kit\Features\Core\Users;
use Tey\Kit\Features\EarlyAccess\Models\EarlyAccessRequest;
use Tey\Kit\Features\EarlyAccess\Notifications\EarlyAccessReceivedMail;
use Tey\Kit\Features\EarlyAccess\Notifications\EarlyAccessThanksMail;
use Tey\Kit\Features\EarlyAccess\Turnstile\TurnstileVerifier;
use Tey\Kit\Features\Workspaces\Operators;
use Throwable;

/**
 * A guest's early-access request: checked by teylabs.com's Turnstile endpoint, kept, then every operator is told (one send each) and the person is thanked.
 * A filled `website` (the hidden bot trap) or a refused token means a bot: nothing is kept or sent, and the guest sees the same thanks. A rate-limited check
 * keeps nothing and asks the guest to try again. When the endpoint can't vouch (unreachable, unavailable, an unknown hostname) the request is kept with
 * verified=false. A mail that fails is reported and never loses the request.
 */
class RequestEarlyAccess
{
    public function __construct(private readonly TurnstileVerifier $verifier) {}

    /** @param  array<string, mixed>  $input  the validated form */
    public function handle(array $input, string $hostname, ?string $remoteIp, ?string $source): ?EarlyAccessRequest
    {
        if (trim((string) ($input['website'] ?? '')) !== '') {
            return null;
        }
        $name = trim((string) $input['name']);
        $email = strtolower(trim((string) $input['email']));
        $wantsUpdates = filter_var($input['wants_updates'] ?? false, FILTER_VALIDATE_BOOL);
        $verdict = $this->verifier->verify((string) $input['token'], $hostname, $remoteIp, $wantsUpdates ? ['email' => $email, 'name' => $name] : null);
        if ($verdict->refused()) {
            return null;
        }
        if ($verdict->rateLimited()) {
            throw ValidationException::withMessages(['form' => (string) config('kit.early_access.messages.rate_limited', 'Too many requests just now. Try again in a minute.')]);
        }
        if ($verdict->reason === 'unknown_hostname') {
            Log::warning('Early access: '.$hostname.' is not in teylabs.com\'s notify forms, so requests are kept unverified. Ask the teylabs.com lead to add it (docs/early-access.md).');
        }
        $answers = [];
        foreach (EarlyAccessFields::extra() as $field) {
            $value = trim((string) ($input[$field['key']] ?? ''));
            if ($value !== '') {
                $answers[$field['key']] = $value;
            }
        }
        $request = EarlyAccessRequest::query()->create(['name' => $name, 'email' => $email, 'answers' => $answers, 'wants_updates' => $wantsUpdates,
            'source' => $source === null ? null : mb_substr($source, 0, 255), 'verified' => $verdict->ok, 'last_contacted_at' => now()]);

        // One send per operator, so one mailbox that fails doesn't keep the rest from hearing. Only an effective operator (a verified, active account,
        // as the Gate has it) hears: a stale row gets no applicant's details. Routed by address, since the host's user model need not be Notifiable.
        foreach (Users::model()::query()->whereIn('id', DB::table('operators')->select('actor_id'))->get() as $operator) {
            $address = trim((string) ($operator->getAttribute('email') ?? ''));
            if ($address === '' || Operators::refusal($operator) !== null) {
                continue;
            }
            try {
                Notification::route('mail', $address)->notify(new EarlyAccessReceivedMail($request));
            } catch (Throwable $exception) {
                report($exception);
            }
        }
        try {
            Notification::route('mail', $email)->notify(new EarlyAccessThanksMail($request->name));
        } catch (Throwable $exception) {
            report($exception);
        }

        return $request;
    }
}
