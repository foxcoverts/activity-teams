<?php

namespace App\Tours\Attendee;

use App\Enums\BookingStatus;
use App\Filament\Member\Resources\Bookings\Pages\ListBookings as MemberListBookings;
use App\Filament\Teams\Resources\Bookings\Pages\ListBookings as TeamsListBookings;
use App\Filament\Teams\Resources\Bookings\Pages\ViewBooking;
use App\Models\Booking;
use App\Models\User;
use App\Tours\Contracts\Tour;
use App\Tours\TourEnsure;
use App\Tours\TourOverlayClickBehavior;
use App\Tours\TourStep;
use Illuminate\Contracts\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Routing\Router;

class BookingViewTour implements Tour
{
    public const KEY = 'attendee.booking-view';

    public function key(): string
    {
        return self::KEY;
    }

    public function rank(): int
    {
        return 40;
    }

    public function label(): string
    {
        return __('Open a booking');
    }

    /**
     * @return list<string>
     */
    public function keywords(): array
    {
        return [
            'view booking',
            'session',
            'booking details',
        ];
    }

    /**
     * Entry page first — Help “Open page” / off-page Start hand off here.
     *
     * @return list<class-string>
     */
    public function pages(): array
    {
        return [
            MemberListBookings::class,
            TeamsListBookings::class,
            ViewBooking::class,
        ];
    }

    /**
     * Parallel start pages — only the matching list’s steps are sent; the other is omitted
     * so advancing hands off to the booking view, not the other panel’s list.
     *
     * @return list<class-string>
     */
    public function entryPages(): array
    {
        return [
            MemberListBookings::class,
            TeamsListBookings::class,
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
        // Already on a booking view: any team member who can open the page can tour it.
        // Do not re-check attendee/lead — Help may resolve this booking and wrongly
        // mark Start unavailable for members who are only viewing.
        if ($pageClass === ViewBooking::class) {
            return true;
        }

        $booking = $this->resolveBooking();

        if ($booking instanceof Booking && $this->userCanTourBooking($user, $booking)) {
            return true;
        }

        // List / other pages: need at least one future booking they can open.
        // Do not let an ineligible "current" record hide the tour entirely.
        return $this->userHasEligibleBooking($user);
    }

    public function unavailableHint(User $user, ?string $pageClass): ?string
    {
        return __('This tour needs a booking you can open.');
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
            // Unanchored first — Filament tables often mount after Livewire; Driver
            // with waitForElement: 0 would otherwise grey the popover with no target.
            TourStep::make(
                null,
                __('Open a booking'),
                __('Bookings you are on appear in this list. Next, pick one to open.'),
            )->page(MemberListBookings::class),
            TourStep::make(
                'member.bookings.list',
                __('Choose a booking'),
                __('Tap a row to open it.'),
                'bottom',
            )->page(MemberListBookings::class)->allowPageInteraction()->advanceOn('click'),
            TourStep::make(
                null,
                __('Open a booking'),
                __('Bookings for this team appear in this list. Next, pick one to open.'),
            )->page(TeamsListBookings::class),
            TourStep::make(
                'teams.bookings.list',
                __('Choose a booking'),
                __('Tap a row to open it.'),
                'bottom',
            )->page(TeamsListBookings::class)->allowPageInteraction()->advanceOn('click'),
            TourStep::make(
                null,
                __('This booking'),
                __('One place for the plan, who is coming, and what still needs doing.'),
            )->page(ViewBooking::class),
            TourStep::make(
                'member.booking.details',
                __('Details'),
                __('When, where, activity, and status are summarised here.'),
                'bottom',
            )->page(ViewBooking::class),
            TourStep::make(
                'member.booking.respond',
                __('Your response'),
                __('Change your answer here too — the same choices as on Home.'),
                'bottom',
            )->page(ViewBooking::class)->allowPageInteraction()->advanceOn('click')->skipIfMissing(),
            TourStep::make(
                '[data-tour="member.booking.respond-choice"] .fi-dropdown-panel',
                __('Choose an answer'),
                __('Pick an option, or close the menu and continue with Next.'),
                'left',
            )->page(ViewBooking::class)->ensure(TourEnsure::RespondMenuOpen)->allowPageInteraction()->skipIfMissing(),
            TourStep::make(
                'member.booking.people',
                __('People'),
                __('See who is invited and who has answered in the guest list.'),
                'left',
            )->page(ViewBooking::class)->ensure(TourEnsure::RespondMenuClosed),
            TourStep::make(
                'member.booking.comments',
                __('Comments'),
                __('Attendees can ask a question or leave a note for the team.'),
                'top',
            )->page(ViewBooking::class)->allowPageInteraction(),
            TourStep::make(
                'member.booking.tasks',
                __('Tasks on this booking'),
                __('Assigned work for this session shows here when there is any.'),
                'left',
            )->page(ViewBooking::class)->skipIfMissing(),
            TourStep::make(
                null,
                __('Done'),
                __('Return via :bookings in the menu. Home still shows you what needs a response.', [
                    'bookings' => '<strong>'.__('Bookings').'</strong>',
                ]),
            )->page(ViewBooking::class),
        ];
    }

    private function userCanTourBooking(User $user, Booking $booking): bool
    {
        if ($booking->status === BookingStatus::Cancelled || $booking->isPast()) {
            return false;
        }

        return $this->userCanSeeBookingTour($user, $booking);
    }

    private function userCanSeeBookingTour(User $user, Booking $booking): bool
    {
        if ($booking->status === BookingStatus::Cancelled) {
            return false;
        }

        $booking->loadMissing('team');

        return $booking->isLead($user)
            || $booking->attendees()->whereKey($user->getKey())->exists()
            || ($booking->team !== null && $user->manages($booking->team));
    }

    private function userHasEligibleBooking(User $user): bool
    {
        return Booking::query()
            ->todayOrFuture()
            ->where('status', '!=', BookingStatus::Cancelled)
            ->where(function (Builder $query) use ($user): void {
                $query->whereHas(
                    'attendees',
                    fn (Builder $attendees) => $attendees->whereKey($user->getKey()),
                )->orWhere('lead_instructor_id', $user->getKey());
            })
            ->exists();
    }

    private function resolveBooking(): ?Booking
    {
        $record = request()->route('record');

        if ($record instanceof Booking) {
            return $record;
        }

        if (is_string($record)) {
            return Booking::query()->find($record);
        }

        $referer = request()->headers->get('Referer');

        if (! is_string($referer) || $referer === '') {
            return null;
        }

        $path = parse_url($referer, PHP_URL_PATH);

        if (! is_string($path) || $path === '') {
            return null;
        }

        try {
            $route = resolve(Router::class)->getRoutes()->match(Request::create($path, 'GET'));
        } catch (\Throwable) {
            return null;
        }

        $fromReferer = $route->parameter('record');

        if ($fromReferer instanceof Booking) {
            return $fromReferer;
        }

        if (is_string($fromReferer)) {
            return Booking::query()->find($fromReferer);
        }

        return null;
    }
}
