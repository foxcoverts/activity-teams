<?php

namespace App\Support;

use App\Models\Team;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Notifications\Messages\MailMessage;

class TeamMailIdentity
{
    public static function from(Team $team): Address
    {
        return new Address($team->mailFromAddress(), $team->mailFromName());
    }

    /**
     * Closing name for the Thanks line: team mail-from name, else team name, else app name.
     */
    public static function thanksName(?Team $team): string
    {
        if ($team instanceof Team) {
            return $team->mailFromName();
        }

        return (string) config('app.name');
    }

    public static function applyToMailMessage(MailMessage $message, Team $team): MailMessage
    {
        $from = self::from($team);
        $message->from($from->address, $from->name);
        $message->viewData = array_merge($message->viewData, [
            'team' => $team,
        ]);

        return $message;
    }

    public static function applyToEnvelope(Envelope $envelope, Team $team, ?Address $operationalReplyTo = null): Envelope
    {
        $from = self::from($team);
        $replyTo = $operationalReplyTo ?? $from;

        return new Envelope(
            from: $from,
            to: $envelope->to,
            cc: $envelope->cc,
            bcc: $envelope->bcc,
            replyTo: [$replyTo],
            subject: $envelope->subject,
            tags: $envelope->tags,
            metadata: $envelope->metadata,
            using: $envelope->using,
        );
    }
}
