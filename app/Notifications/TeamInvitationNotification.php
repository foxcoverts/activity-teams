<?php

namespace App\Notifications;

use App\Models\TeamInvitation;
use App\Notifications\Messages\MailMessage;
use App\Support\InboundMailAddress;
use App\Support\TeamMailIdentity;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\URL;

class TeamInvitationNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public bool $deleteWhenMissingModels = true;

    public function __construct(public TeamInvitation $invitation)
    {
        $this->afterCommit();
    }

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $invitation = $this->invitation->loadMissing(['team', 'user']);
        $app = (string) config('app.name');

        $subject = $invitation->isSiteInvitation()
            ? __('You have been invited to :app', ['app' => $app])
            : __('You have been invited to :team', ['team' => $invitation->team->name]);

        if ($invitation->isSiteInvitation()) {
            $intro = __(':app is inviting you to join as :roles.', [
                'app' => $app,
                'roles' => $invitation->siteAccessPhrase(),
            ]);
            $detail = __('Accepting this invitation gives you that access on the site.');
        } else {
            $intro = __(':app is inviting you to join :team.', [
                'app' => $app,
                'team' => $invitation->team->name,
            ]);
            $detail = __('Accepting this invitation lets you sign in and take part with the team.');
        }

        $message = (new MailMessage)
            ->subject($subject)
            ->markdown('mail.invitation', [
                'greeting' => __('Hello :name,', [
                    'name' => $invitation->user->name,
                ]),
                'intro' => $intro,
                'detail' => $detail,
                'actionText' => __('View invitation'),
                'actionUrl' => URL::temporarySignedRoute(
                    'invitation.show',
                    $invitation->expires_at,
                    ['invitation' => $invitation, 'token' => $invitation->token],
                ),
                'expiry' => __('This invitation expires on :date.', [
                    'date' => $invitation->expires_at->format('j F Y'),
                ]),
                'team' => $invitation->isSiteInvitation() ? null : $invitation->team,
            ]);

        if (! $invitation->isSiteInvitation() && $invitation->team !== null) {
            TeamMailIdentity::applyToMailMessage($message, $invitation->team)
                ->replyTo(InboundMailAddress::forTeam($invitation->team));
        }

        return $message;
    }
}
