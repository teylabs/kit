<?php

namespace Tey\Kit\Features\SessionUi\Fortify;

use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Laravel\Fortify\Contracts\UpdatesUserProfileInformation;
use Tey\Kit\Features\SessionUi\Account\SecurityLog;

/**
 * Fortify's profile update for the account page: the name, and the email address. For a user model that verifies email (MustVerifyEmail), a changed
 * address stays unverified until the new one is confirmed (a verification link is sent); the page says which happened.
 */
final class UpdateProfile implements UpdatesUserProfileInformation
{
    /** @param  array<string, mixed>  $input */
    public function update($user, array $input): void
    {
        $table = $user->getTable();
        $data = Validator::make($input, [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique($table, 'email')->ignore($user->getKey())],
        ])->validate();
        $previous = (string) $user->email;
        $changed = mb_strtolower($previous) !== mb_strtolower($data['email']);

        if ($changed && $user instanceof MustVerifyEmail) {
            $user->forceFill(['name' => $data['name'], 'email' => $data['email'], 'email_verified_at' => null])->save();
            $user->sendEmailVerificationNotification();
        } else {
            $user->forceFill(['name' => $data['name'], 'email' => $data['email']])->save();
        }

        if ($changed) {
            SecurityLog::record($user->getAuthIdentifier(), 'email_changed');
            // The old address is told, so a takeover that changes the address does not go unnoticed.
            SecurityLog::notify($user, 'email_changed', to: $previous, newEmail: $data['email']);
            // A link goes to the new address only when the user model verifies email (MustVerifyEmail); otherwise nothing waits on it.
            session()->flash('account_notice', $user instanceof MustVerifyEmail
                ? 'Your email address changed. We sent a link to the new address; until you confirm it, your access is limited.'
                : 'Your email address changed. Sign in with the new address from now on.');
        }
    }
}
