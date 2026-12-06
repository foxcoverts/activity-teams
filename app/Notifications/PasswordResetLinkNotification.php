<?php

namespace App\Notifications;

use App\Notifications\Messages\MailMessage;
use Filament\Auth\Notifications\Concerns\HasIntendedMailRecipient;
use Illuminate\Notifications\Notification;
use SensitiveParameter;

/**
 * Replaces Filament's queued reset mail. Sent immediately: the person is waiting for this link.
 */
class PasswordResetLinkNotification extends Notification
{
    use HasIntendedMailRecipient;

    public string $url;

    public function __construct(
        #[SensitiveParameter]
        public string $token,
    ) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        $this->captureIntendedMailRecipient($notifiable);

        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $minutes = (int) config('auth.passwords.'.config('auth.defaults.passwords').'.expire');

        return (new MailMessage)
            ->subject(__('Reset your password'))
            ->line(__('We received a request to reset the password for your account.'))
            ->action(__('Choose a new password'), $this->url)
            ->line(trans_choice('This link expires in :count minute.|This link expires in :count minutes.', $minutes, ['count' => $minutes]))
            ->line(__('If you did not ask for this, you can ignore this email. Your password will not change.'));
    }
}
