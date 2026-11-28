<?php

declare(strict_types=1);

namespace App\Mail;

use App\Enums\MailGroup;
use App\Models\Team;
use App\Models\User;
use App\Support\MailPreference;
use App\Support\TeamMailIdentity;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class MerchandiseBasketStaleMail extends Mailable implements ShouldQueue
{
    use Queueable;
    use SerializesModels;

    public bool $deleteWhenMissingModels = true;

    /**
     * @param  list<string>  $lines
     */
    public function __construct(
        public User $recipient,
        public Team $team,
        public array $lines,
        public bool $pausedOrder,
        public string $basketUrl,
    ) {
        $this->afterCommit();
    }

    public function envelope(): Envelope
    {
        $subject = $this->pausedOrder
            ? __('Your :team shop order is paused in your basket', ['team' => $this->team->name])
            : __('Items waiting in your :team shop basket', ['team' => $this->team->name]);

        return TeamMailIdentity::applyToEnvelope(
            new Envelope(subject: $subject),
            $this->team,
        );
    }

    public function content(): Content
    {
        $intro = $this->pausedOrder
            ? __('This order will not continue until you submit it again or cancel the reopen.')
            : __('You may have forgotten these items in your basket.');

        return new Content(
            markdown: 'mail.merchandise.basket-stale',
            with: [
                'intro' => $intro,
                'lines' => $this->lines,
                'basketUrl' => $this->basketUrl,
                'team' => $this->team,
                ...MailPreference::footerViewData($this->recipient, MailGroup::Shop),
            ],
        );
    }
}
