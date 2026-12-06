<?php

namespace App\Notifications;

use App\Filament\Auth\EditProfile;
use App\Notifications\Messages\MailMessage;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

class AccountSecurityChangedNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public const PASSWORD = 'password';

    public const TWO_FACTOR = 'two_factor';

    public bool $deleteWhenMissingModels = true;

    public function __construct(
        public string $change,
        public bool $twoFactorIsOn = false,
    ) {
        $this->afterCommit();
    }

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $message = $this->change === self::PASSWORD
            ? (new MailMessage)
                ->subject(__('Your password was changed'))
                ->line(__('The password for your account was just changed.'))
            : (new MailMessage)
                ->subject(__('Your two-factor settings changed'))
                ->line($this->twoFactorIsOn
                    ? __('The two-factor authentication settings for your account were just changed.')
                    : __('Two-factor authentication is now turned off for your account.'));

        return $message
            ->line(__('If you did not make this change, reset your password straight away and tell a team manager.'))
            ->action(__('Open your profile'), EditProfile::getUrl(panel: 'member'));
    }
}
