<?php

declare(strict_types=1);

namespace App\Tours\Attendee;

use App\Filament\Member\Pages\Dashboard as MemberDashboardPage;
use App\Filament\Teams\Pages\Dashboard as TeamsDashboardPage;
use App\Models\Team;
use App\Models\User;
use App\Support\MemberDashboard;
use App\Tours\Contracts\Tour;
use App\Tours\TourEnsure;
use App\Tours\TourOverlayClickBehavior;
use App\Tours\TourStep;
use Filament\Facades\Filament;

class RespondToBookingTour implements Tour
{
    public const KEY = 'attendee.respond-to-booking';

    public function key(): string
    {
        return self::KEY;
    }

    public function rank(): int
    {
        return 20;
    }

    public function label(): string
    {
        return __('Respond to a booking');
    }

    /**
     * @return list<string>
     */
    public function keywords(): array
    {
        return [
            'rsvp',
            'accept',
            'decline',
            'going',
            'respond',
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

        // Gate on Needs action only — Maybe rows share the widget and would
        // leave the tour without a stable target if the member answers one.
        return $needs['awaitingTotal'] > 0;
    }

    public function unavailableHint(User $user, ?string $pageClass): ?string
    {
        return __('This tour needs a booking waiting for your response.');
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
            // Start with no target so the overlay mounts immediately (Driver's
            // wait-for-element UI greys the popover without a backdrop).
            TourStep::make(
                null,
                __('Respond to a booking'),
                __('When a booking needs an answer from you, it appears on Home and your team overview — separate from what is coming up this week.'),
            ),
            TourStep::make(
                'member.dashboard.needs-action',
                __('Awaiting response'),
                __('Outstanding invites show up here and give you an overview of the booking details.'),
                'bottom',
            ),
            TourStep::make(
                'member.dashboard.respond',
                __('Respond'),
                __('Open :respond to choose whether you can help.', [
                    'respond' => '<strong>'.__('Respond').'</strong>',
                ]),
                'left',
            )->allowPageInteraction()->advanceOn('click'),
            TourStep::make(
                '[data-tour="member.dashboard.respond-choice"] .fi-dropdown-panel',
                __('Choose an answer'),
                __('Pick :can_help, :cannot, or :maybe. You can change this later from the booking.', [
                    'can_help' => '<strong>'.__('Can help').'</strong>',
                    'cannot' => '<strong>'.__('Cannot make it').'</strong>',
                    'maybe' => '<strong>'.__('Maybe').'</strong>',
                ]),
                'left',
            )->ensure(TourEnsure::RespondMenuOpen)->allowPageInteraction()->advanceOn('click'),
            TourStep::make(
                null,
                __('Done'),
                __('Your response is saved. Find all your :bookings in the menu.', [
                    'bookings' => '<strong>'.__('Bookings').'</strong>',
                ]),
            ),
        ];
    }
}
