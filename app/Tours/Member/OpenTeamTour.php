<?php

namespace App\Tours\Member;

use App\Filament\Member\Pages\Dashboard as MemberDashboard;
use App\Filament\Teams\Pages\Dashboard as TeamsDashboard;
use App\Models\Team;
use App\Models\User;
use App\Tours\Contracts\Tour;
use App\Tours\TourOverlayClickBehavior;
use App\Tours\TourStep;
use Filament\Facades\Filament;

class OpenTeamTour implements Tour
{
    public const KEY = 'member.open-team';

    public function key(): string
    {
        return self::KEY;
    }

    public function rank(): int
    {
        return 15;
    }

    public function label(): string
    {
        return __('Open a team');
    }

    /**
     * @return list<string>
     */
    public function keywords(): array
    {
        return [
            'climbing',
            'my teams',
            'organisation',
            'overview',
            'switch panel',
            'teams',
        ];
    }

    /**
     * Help “Open page” stays on Member Home; Teams Overview is a parallel start.
     *
     * @return list<class-string>
     */
    public function pages(): array
    {
        return [
            MemberDashboard::class,
            TeamsDashboard::class,
        ];
    }

    /**
     * @return list<class-string>
     */
    public function entryPages(): array
    {
        return [
            MemberDashboard::class,
            TeamsDashboard::class,
        ];
    }

    public function autoStart(): bool
    {
        return false;
    }

    public function isOffered(User $user): bool
    {
        return $user->teams()->exists();
    }

    public function isAvailable(User $user, ?string $pageClass): bool
    {
        if ($pageClass === TeamsDashboard::class) {
            $tenant = Filament::getTenant();

            return $tenant instanceof Team && $user->isCurrentMemberOf($tenant);
        }

        return $user->teams()->exists();
    }

    public function unavailableHint(User $user, ?string $pageClass): ?string
    {
        return __('This tour needs you to be on a team.');
    }

    public function recoveryUrl(User $user, ?string $pageClass): ?string
    {
        try {
            return MemberDashboard::getUrl(panel: 'member');
        } catch (\Throwable) {
            return null;
        }
    }

    public function recoveryLabel(): string
    {
        return __('Open home');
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
            ...$this->memberSteps(),
            ...$this->teamsSteps(),
        ];
    }

    /**
     * @return list<TourStep>
     */
    private function memberSteps(): array
    {
        return [
            TourStep::make(
                null,
                __('Open a team'),
                __('Home is your personal hub — rota, inbox, and account. Team pages (news, bookings, shop) live under each team.'),
            )->page(MemberDashboard::class),
            TourStep::make(
                'member.dashboard.my-teams',
                __('My Teams'),
                __('Each team you belong to appears here. Open a card to switch into that team’s Overview.'),
                'bottom',
            )->page(MemberDashboard::class)->skipIfMissing(),
            TourStep::make(
                'member.dashboard.team-open',
                __('Open the team'),
                __('Tap a team to open its Overview. You can also use :teams in the sidebar.', [
                    'teams' => '<strong>'.__('Teams').'</strong>',
                ]),
                'bottom',
            )->page(MemberDashboard::class)->allowPageInteraction()->advanceOn('click')->skipIfMissing(),
        ];
    }

    /**
     * @return list<TourStep>
     */
    private function teamsSteps(): array
    {
        $personal = __('Personal');
        $home = __('Home');

        return [
            TourStep::make(
                null,
                __('Team Overview'),
                __('You are in this team’s space. Bookings, news, and other team tools are scoped here. Bookmarks such as :path stay with the team.', [
                    'path' => '<code>/teams/…</code>',
                ]),
            )->page(TeamsDashboard::class),
            TourStep::make(
                'teams.nav.home',
                $home,
                __('Use :home in the sidebar to return to your personal hub anytime.', [
                    'home' => '<strong>'.$home.'</strong>',
                ]),
                'right',
            )->page(TeamsDashboard::class)->allowPageInteraction()->skipIfMissing(),
            TourStep::make(
                null,
                __('Personal'),
                __('Inbox, logbook, and similar tools stay under :personal in this sidebar — they open the same personal pages you use from Home.', [
                    'personal' => '<strong>'.$personal.'</strong>',
                ]),
            )->page(TeamsDashboard::class),
        ];
    }
}
