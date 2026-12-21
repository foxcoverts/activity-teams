<?php

declare(strict_types=1);

namespace App\Tours\Attendee;

use App\Filament\Member\Pages\Dashboard as MemberDashboardPage;
use App\Filament\Teams\Pages\Dashboard as TeamsDashboardPage;
use App\Models\Team;
use App\Models\User;
use App\Support\MemberDashboard;
use App\Tours\Contracts\Tour;
use App\Tours\TourOverlayClickBehavior;
use App\Tours\TourStep;
use Filament\Facades\Filament;

class MaybeBookingTour implements Tour
{
    public const KEY = 'attendee.maybe-booking';

    public function key(): string
    {
        return self::KEY;
    }

    public function rank(): int
    {
        return 25;
    }

    public function label(): string
    {
        return __('When you answered Maybe');
    }

    /**
     * @return list<string>
     */
    public function keywords(): array
    {
        return [
            'tentative',
            'maybe',
            'unsure',
        ];
    }

    /**
     * @return list<class-string>
     */
    public function pages(): array
    {
        return [
            MemberDashboardPage::class,
            TeamsDashboardPage::class,
        ];
    }

    public function autoStart(): bool
    {
        return true;
    }

    public function isOffered(User $user): bool
    {
        return true;
    }

    public function isAvailable(User $user, ?string $pageClass): bool
    {
        $team = null;

        if ($pageClass === TeamsDashboardPage::class) {
            $tenant = Filament::getTenant();

            if (! $tenant instanceof Team) {
                return false;
            }

            $team = $tenant;
        }

        $needs = (new MemberDashboard($user, $team))->needsResponse();

        return $needs['maybeTotal'] > 0;
    }

    public function unavailableHint(User $user, ?string $pageClass): ?string
    {
        return __('This tour needs a booking you marked as Maybe.');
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
                __('When you answered Maybe'),
                __('A :maybe reply keeps the booking here until you choose :can_help or :cannot — you have answered, but not in a way the team can plan around.', [
                    'maybe' => '<strong>'.__('Maybe').'</strong>',
                    'can_help' => '<strong>'.__('Can help').'</strong>',
                    'cannot' => '<strong>'.__('Cannot make it').'</strong>',
                ]),
            ),
            TourStep::make(
                'member.dashboard.maybe',
                __('Maybe'),
                __('Update to a firm answer when you can. Organisers need to know who they can count on, and a firm reply stops invitation reminders for this booking.'),
                'bottom',
            ),
            TourStep::make(
                null,
                __('Done'),
                __('You can change your answer any time from the booking or from :respond here.', [
                    'respond' => '<strong>'.__('Respond').'</strong>',
                ]),
            ),
        ];
    }
}
