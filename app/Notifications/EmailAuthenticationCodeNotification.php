<?php

namespace App\Notifications;

use App\Notifications\Messages\MailMessage;
use App\Support\OtpTokenHeader;
use Filament\Auth\Notifications\Concerns\HasIntendedMailRecipient;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;
use SensitiveParameter;
use Symfony\Component\Mime\Email;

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
        $firstName = (string) Str::of((string) ($notifiable->name ?? ''))->before(' ');

        $message = (new MailMessage)
            ->subject(__('Your sign-in code'))
            ->markdown('mail.sign-in-code', [
                'greeting' => $firstName !== '' ? __('Hi :name', ['name' => $firstName]) : __('Hello!'),
                'intro' => __('Here is your sign-in code for :app:', ['app' => config('app.name')]),
                'code' => $this->code,
                'expiry' => trans_choice('This code expires in :minutes minute.|This code expires in :minutes minutes.', $this->codeExpiryMinutes, [
                    'minutes' => $this->codeExpiryMinutes,
                ]),
                'warning' => __('Do not share this code with anyone. If you did not try to sign in, someone may know your password, so change it in your account as soon as you can.'),
            ]);

        $otpToken = OtpTokenHeader::headerValue($this->code, (string) config('app.url'));

        if ($otpToken !== null) {
            $message->withSymfonyMessage(fn (Email $email): mixed => $email->getHeaders()->addTextHeader(OtpTokenHeader::NAME, $otpToken));
        }

        return $message;
    }
}
