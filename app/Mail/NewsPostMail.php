<?php

namespace App\Mail;

use App\Enums\MailGroup;
use App\Models\NewsPost;
use App\Models\User;
use App\Support\MailPreference;
use App\Support\TeamMailIdentity;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Mail\Mailables\Headers;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\URL;

class NewsPostMail extends Mailable implements ShouldQueue
{
    use Queueable;
    use SerializesModels;

    public bool $deleteWhenMissingModels = true;

    public function __construct(
        public NewsPost $post,
        public User $recipient,
    ) {
        $this->afterCommit();
        $this->post->loadMissing(['team', 'author']);
    }

    public function envelope(): Envelope
    {
        $teamName = $this->post->team->name ?? __('News');
        $envelope = new Envelope(
            subject: __(':Team: :title', [
                'team' => $teamName,
                'title' => $this->post->title,
            ]),
        );

        if ($this->post->team === null) {
            return $envelope;
        }

        return TeamMailIdentity::applyToEnvelope($envelope, $this->post->team);
    }

    public function headers(): Headers
    {
        $url = URL::signedRoute('mail-preferences.unsubscribe', [
            'user' => $this->recipient,
            'group' => MailGroup::News,
        ]);

        return new Headers(
            text: [
                'List-Unsubscribe' => '<'.$url.'>',
                'List-Unsubscribe-Post' => 'List-Unsubscribe=One-Click',
            ],
        );
    }

    public function content(): Content
    {
        return new Content(
            markdown: 'mail.news.post',
            with: [
                'post' => $this->post,
                'recipient' => $this->recipient,
                'url' => $this->post->memberUrl(),
                ...MailPreference::footerViewData($this->recipient, MailGroup::News),
            ],
        );
    }
}
