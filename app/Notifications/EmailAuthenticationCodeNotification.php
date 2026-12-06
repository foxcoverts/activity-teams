<?php

namespace App\Notifications;

use App\Notifications\Messages\MailMessage;
use Filament\Auth\Notifications\Concerns\HasIntendedMailRecipient;
use Illuminate\Notifications\Notification;
use SensitiveParameter;

/**
 * Sent immediately rather than queued: the person is waiting at the sign-in screen for this code.
 */
class EmailAuthenticationCodeNotification extends Notification
{
    use HasIntendedMailRecipient;

    public function __construct(
        #[SensitiveParameter]
        public string $code,
        public int $codeExpiryMinutes,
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
        return (new MailMessage)
            ->subject(__('Your sign-in code'))
            ->line(trans_choice('Your sign-in code is :code. It expires in :minutes minute.|Your sign-in code is :code. It expires in :minutes minutes.', $this->codeExpiryMinutes, [
                'code' => $this->code,
                'minutes' => $this->codeExpiryMinutes,
            ]))
            ->line(__('If you did not try to sign in, someone may know your password. Change it from your profile as soon as you can.'));
    }
}
