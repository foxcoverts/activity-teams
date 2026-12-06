<?php

namespace App\Notifications;

use App\Notifications\Messages\MailMessage;
use Filament\Auth\Notifications\Concerns\HasIntendedMailRecipient;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;
use SensitiveParameter;

class EmailAuthenticationCodeNotification extends Notification implements ShouldQueue
{
    use HasIntendedMailRecipient;
    use Queueable;

    public bool $deleteWhenMissingModels = true;

    public function __construct(
        #[SensitiveParameter]
        public string $code,
        public int $codeExpiryMinutes,
    ) {
        $this->afterCommit();
    }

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
