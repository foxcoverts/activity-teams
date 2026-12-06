<?php

namespace App\Notifications;

use App\Notifications\Messages\MailMessage;
use Filament\Auth\Notifications\Concerns\HasIntendedMailRecipient;
use Illuminate\Notifications\Notification;

/**
 * Replaces Filament's queued verification mail. Sent immediately: the person is waiting for this link.
 */
class VerifyEmailAddressNotification extends Notification
{
    use HasIntendedMailRecipient;

    public string $url;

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
        return (new MailMessage)
            ->subject(__('Confirm your email address'))
            ->line(__('Please confirm this is your email address so we can send you bookings and updates.'))
            ->action(__('Confirm email address'), $this->url)
            ->line(__('If you did not create or change an account with us, you can ignore this email.'));
    }
}
