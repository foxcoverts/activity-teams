<?php

namespace App\Notifications;

use App\Filament\Admin\Resources\Users\UserResource;
use App\Filament\Teams\Resources\Members\MemberResource;
use App\Models\Team;
use App\Models\TeamInvitation;
use App\Models\User;
use App\Notifications\Concerns\RecordsInbox;
use App\Notifications\Messages\MailMessage;
use App\Support\TeamMailIdentity;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class TeamInvitationDeclinedNotification extends Notification
{
    use Queueable;
    use RecordsInbox;

    public bool $deleteWhenMissingModels = true;

    public function __construct(public TeamInvitation $invitation)
    {
        $this->afterCommit();
    }

    public function inboxTitle(object $notifiable): string
    {
        $invitation = $this->invitation->loadMissing(['team', 'user']);

        if ($invitation->isSiteInvitation()) {
            return __(':invitee declined the invitation to become :roles', [
                'invitee' => $invitation->user->name,
                'roles' => $invitation->siteAccessPhrase(),
            ]);
        }

        return __(':invitee declined the invitation to join :team', [
            'invitee' => $invitation->user->name,
            'team' => $invitation->team->name,
        ]);
    }

    public function inboxBody(object $notifiable): string
    {
        return '';
    }

    public function inboxActorId(): ?string
    {
        $id = $this->invitation->user?->getKey();

        return filled($id) ? (string) $id : null;
    }

    public function inboxUrl(object $notifiable): ?string
    {
        $invitation = $this->invitation->loadMissing(['team', 'user']);

        if ($invitation->isSiteInvitation() || $invitation->team === null) {
            return UserResource::getUrl('view', ['record' => $invitation->user], panel: 'admin');
        }

        return MemberResource::getUrl('view', ['record' => $invitation->user], panel: 'teams', tenant: $invitation->team);
    }

    public function inboxAlwaysEmailable(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function inboxRebuild(): array
    {
        return [
            'invitation_id' => $this->invitation->getKey(),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromInbox(array $data): self
    {
        return new self(TeamInvitation::query()->whereKey($data['rebuild']['invitation_id'])->firstOrFail());
    }

    public function toMail(User $notifiable): MailMessage
    {
        $invitation = $this->invitation->loadMissing(['team', 'user']);

        $line = $invitation->isSiteInvitation()
            ? __(':invitee declined the invitation to become :roles.', [
                'invitee' => $invitation->user->name,
                'roles' => $invitation->siteAccessPhrase(),
            ])
            : __(':invitee declined the invitation to join :team.', [
                'invitee' => $invitation->user->name,
                'team' => $invitation->team->name,
            ]);

        $mail = (new MailMessage)
            ->subject(__('Invitation declined'))
            ->greeting(__('Hello :name,', ['name' => $notifiable->name]))
            ->line($line)
            ->line(__('They still have no account, and the invitation is closed.'));

        if (! $invitation->isSiteInvitation() && $invitation->team instanceof Team) {
            TeamMailIdentity::applyToMailMessage($mail, $invitation->team);
        }

        return $mail;
    }

    public function inboxTeam(?object $notifiable = null): ?Team
    {
        $invitation = $this->invitation->loadMissing('team');

        if ($invitation->isSiteInvitation()) {
            return null;
        }

        return $invitation->team;
    }
}
