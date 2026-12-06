<?php

namespace App\Actions;

use App\Models\User;
use Filament\Auth\Notifications\ResetPassword as ResetPasswordNotification;
use Filament\Facades\Filament;
use Illuminate\Contracts\Auth\CanResetPassword;
use Illuminate\Support\Facades\Password;
use SensitiveParameter;

class AccountRecoveryAction
{
    public function resetTwoFactor(User $user, ?User $actor = null): void
    {
        $user->resetTwoFactor();

        activity()
            ->causedBy($actor)
            ->performedOn($user)
            ->event('two_factor_reset')
            ->log('Two-factor authentication reset');
    }

    /**
     * Sends the standard reset link to the person's own address. The link opens the Member panel reset page.
     */
    public function sendPasswordResetLink(User $user, ?User $actor = null): bool
    {
        if (blank($user->email)) {
            return false;
        }

        $panel = Filament::getPanel('member');

        $status = Password::broker($panel->getAuthPasswordBroker())->sendResetLink(
            ['email' => $user->email],
            function (CanResetPassword $user, #[SensitiveParameter] string $token) use ($panel): void {
                assert($user instanceof User);

                $notification = app(ResetPasswordNotification::class, ['token' => $token]);
                $notification->url = $panel->getResetPasswordUrl($token, $user);

                $user->notify($notification);
            },
        );

        if ($status !== Password::RESET_LINK_SENT) {
            return false;
        }

        activity()
            ->causedBy($actor)
            ->performedOn($user)
            ->event('password_reset_link_sent')
            ->log('Password reset link sent');

        return true;
    }
}
