<?php

namespace App\Tours\Manager;

use App\Filament\Teams\Resources\Members\Pages\ListMembers;
use App\Models\Team;
use App\Models\User;
use App\Tours\Contracts\Tour;
use App\Tours\TourEnsure;
use App\Tours\TourOverlayClickBehavior;
use App\Tours\TourStep;
use Filament\Facades\Filament;

class InviteTeamMembersTour implements Tour
{
    public const KEY = 'manager.invite-team-members';

    public function key(): string
    {
        return self::KEY;
    }

    public function rank(): int
    {
        return 65;
    }

    public function label(): string
    {
        return __('Invite team members');
    }

    /**
     * @return list<string>
     */
    public function keywords(): array
    {
        return [
            'invite',
            'add members',
            'team members',
        ];
    }

    /**
     * @return list<class-string>
     */
    public function pages(): array
    {
        return [
            ListMembers::class,
        ];
    }

    public function autoStart(): bool
    {
        return false;
    }

    public function isOffered(User $user): bool
    {
        return $user->managedTeams()->exists();
    }

    public function isAvailable(User $user, ?string $pageClass): bool
    {
        $tenant = Filament::getTenant();

        return $tenant instanceof Team && $user->manages($tenant);
    }

    public function overlayClickBehavior(): TourOverlayClickBehavior
    {
        return TourOverlayClickBehavior::None;
    }

    /**
     * @return list<TourStep>
     */
    public function steps(): array
    {
        return [
            TourStep::make(
                null,
                __('Members'),
                __('People on this team appear here. Add someone when they should book, hold keys, or help on sessions.'),
            ),
            TourStep::make(
                'teams.members.add',
                __('Add a member'),
                __('Open :add to place them on the team and send an invitation.', [
                    'add' => '<strong>'.__('Add a member').'</strong>',
                ]),
                'bottom',
            )->allowPageInteraction()->advanceOn('click')->skipIfMissing(),
            TourStep::make(
                'teams.members.add-form',
                __('Name and email'),
                __('Enter their name and the email to invite. Stop before confirming if you are only exploring — :add really invites them.', [
                    'add' => '<strong>'.__('Add a member').'</strong>',
                ]),
                'bottom',
            )->ensure(TourEnsure::InviteMemberModalOpen)->allowPageInteraction()->skipIfMissing(),
            TourStep::make(
                null,
                __('Done'),
                __('Pending invitations stay on this list until they join. You can resend from their row when needed.'),
            )->ensure(TourEnsure::ModalClosed),
        ];
    }
}
