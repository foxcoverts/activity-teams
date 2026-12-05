<?php

namespace App\Tours\LeadInstructor;

use App\Filament\Member\Pages\Dashboard as MemberDashboardPage;
use App\Filament\Teams\Pages\Dashboard as TeamsDashboardPage;
use App\Filament\Teams\Resources\Bookings\Pages\ViewBooking;
use App\Models\Booking;
use App\Models\Team;
use App\Models\User;
use App\Support\LeadTourBookings;
use App\Tours\Contracts\Tour;
use App\Tours\TourEnsure;
use App\Tours\TourOverlayClickBehavior;
use App\Tours\TourStep;
use Filament\Facades\Filament;
use Illuminate\Http\Request;

class LeadInstructorTour implements Tour
{
    public const KEY = 'lead-instructor.leading';

    public function key(): string
    {
        return self::KEY;
    }

    public function rank(): int
    {
        return 28;
    }

    public function label(): string
    {
        return __('Leading a session');
    }

    /**
     * @return list<string>
     */
    public function keywords(): array
    {
        return [
            'lead',
            'instructor',
            'roster',
            'leading',
        ];
    }

    /**
     * Home first — Help “Open page” lands on the member dashboard. Team overview
     * is a parallel start; the booking view continues after opening a row.
     *
     * @return list<class-string>
     */
    public function pages(): array
    {
        return [
            MemberDashboardPage::class,
            TeamsDashboardPage::class,
            ViewBooking::class,
        ];
    }

    /**
     * @return list<class-string>
     */
    public function entryPages(): array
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
        if ($pageClass === ViewBooking::class) {
            $booking = $this->resolveBooking();

            return $booking instanceof Booking
                && (new LeadTourBookings($user))->isSuitable($booking);
        }

        $team = null;

        if ($pageClass === TeamsDashboardPage::class) {
            $tenant = Filament::getTenant();

            if (! $tenant instanceof Team) {
                return false;
            }

            $team = $tenant;
        }

        return (new LeadTourBookings($user, $team))->isAvailableOnDashboard();
    }

    public function unavailableHint(User $user, ?string $pageClass): ?string
    {
        return __('This tour needs a session you lead with other people invited.');
    }

    public function recoveryUrl(User $user, ?string $pageClass): ?string
    {
        if ($pageClass !== ViewBooking::class) {
            return null;
        }

        $booking = (new LeadTourBookings($user))->preferred();

        if (! $booking instanceof Booking) {
            return null;
        }

        $booking->loadMissing('team');

        if ($booking->team === null) {
            return null;
        }

        try {
            return ViewBooking::getUrl(
                ['record' => $booking],
                panel: 'teams',
                tenant: $booking->team,
            );
        } catch (\Throwable) {
            return null;
        }
    }

    public function recoveryLabel(): string
    {
        return __('Open booking');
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
        $notesElement = $this->leadNotesElement();
        $dashboardSource = $this->dashboardSource();

        return [
            ...$this->dashboardSteps(MemberDashboardPage::class, $dashboardSource),
            ...$this->dashboardSteps(TeamsDashboardPage::class, $dashboardSource),
            TourStep::make(
                null,
                __('Leading a session'),
                __('As lead instructor you can see who is coming, check qualifications and keys, and reach people when contact windows allow.'),
            )->page(ViewBooking::class),
            TourStep::make(
                $notesElement,
                __('Lead instructor notes'),
                __('Managers may leave notes for you on the booking — look for :notes when they have something specific to pass on.', [
                    'notes' => '<strong>'.__('Lead instructor notes').'</strong>',
                ]),
                'bottom',
            )->page(ViewBooking::class),
            TourStep::make(
                'member.booking.people',
                __('Guest list'),
                __('Your guest list shows everyone invited. Award and key badges help you see who is qualified and who holds kit for this session.'),
                'left',
            )->page(ViewBooking::class),
            TourStep::make(
                'member.booking.lead-person',
                __('Open someone'),
                __('Open a person to see their details for this booking.'),
                'left',
            )->page(ViewBooking::class)->ensure(TourEnsure::LeadPersonVisible)->allowPageInteraction()->advanceOn('click')->skipIfMissing(),
            TourStep::make(
                'member.booking.person-qualifications',
                __('Qualifications'),
                __('Use in-date qualifications here to decide how to deploy the team on the day.'),
                'left',
            )->page(ViewBooking::class)->ensure(TourEnsure::LeadPersonQualificationsTab)->skipIfMissing(),
            TourStep::make(
                'member.booking.person-keys',
                __('Their keys'),
                __('See which rings this person holds that open locks this booking needs.'),
                'left',
            )->page(ViewBooking::class)->ensure(TourEnsure::LeadPersonKeysTab)->skipIfMissing(),
            TourStep::make(
                null,
                __('Contact'),
                __('Phone numbers are available until the end of the last booking day. Emergency contacts only appear on the booking’s own dates — and only after you acknowledge proper use when asked. Outside those windows, the Contact tab stays hidden.'),
            )->page(ViewBooking::class)->ensure(TourEnsure::LeadPersonModalOpen),
            TourStep::make(
                'member.booking.keys',
                __('Booking keys'),
                __('Open :keys for every ring that unlocks this session — including holders who are not on the guest list.', [
                    'keys' => '<strong>'.__('Keys').'</strong>',
                ]),
                'bottom',
            )->page(ViewBooking::class)->ensure(TourEnsure::ModalClosed)->skipIfMissing(),
            TourStep::make(
                null,
                __('Done'),
                __('After the session, :debrief appears under Debriefs due — Help can walk you through that separately.', [
                    'debrief' => '<strong>'.__('Complete a debrief').'</strong>',
                ]),
            )->page(ViewBooking::class)->ensure(TourEnsure::ModalClosed),
        ];
    }

    /**
     * @param  class-string  $page
     * @return list<TourStep>
     */
    private function dashboardSteps(string $page, ?string $source): array
    {
        $section = $source === LeadTourBookings::SOURCE_NEXT_LED
            ? 'member.dashboard.next-led'
            : 'member.dashboard.this-week';

        $sectionTitle = $source === LeadTourBookings::SOURCE_NEXT_LED
            ? __('Next booking you lead')
            : __('This week');

        return [
            TourStep::make(
                null,
                __('Leading a session'),
                __('When you are the lead instructor, your sessions show on Home and the team overview with a Lead instructor badge.'),
            )->page($page),
            TourStep::make(
                $section,
                $sectionTitle,
                __('Led bookings appear here so you can open one and prepare.'),
                'bottom',
            )->page($page),
            TourStep::make(
                'member.dashboard.lead-open',
                __('Open the booking'),
                __('Open a booking you lead to see the guest list and lead tools.'),
                'bottom',
            )->page($page)->allowPageInteraction()->advanceOn('click'),
        ];
    }

    private function dashboardSource(): ?string
    {
        $user = auth()->user();

        if (! $user instanceof User) {
            return LeadTourBookings::SOURCE_THIS_WEEK;
        }

        $team = Filament::getTenant() instanceof Team ? Filament::getTenant() : null;

        return (new LeadTourBookings($user, $team))->preferredWithSource()['source']
            ?? LeadTourBookings::SOURCE_THIS_WEEK;
    }

    private function leadNotesElement(): ?string
    {
        $booking = $this->resolveBooking();

        if (! $booking instanceof Booking) {
            return null;
        }

        $user = auth()->user();

        if (! $user instanceof User) {
            return null;
        }

        $booking->loadMissing('team');

        if (
            ! $booking->requires_lead_instructor
            || blank($booking->lead_instructor_notes)
            || ! ($booking->isLead($user) || ($booking->team !== null && $user->manages($booking->team)))
        ) {
            return null;
        }

        return 'member.booking.lead-notes';
    }

    private function resolveBooking(): ?Booking
    {
        $record = request()->route('record');

        if ($record instanceof Booking) {
            return $record;
        }

        if (is_string($record) || is_int($record)) {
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
            $route = app('router')->getRoutes()->match(Request::create($path, 'GET'));
        } catch (\Throwable) {
            return null;
        }

        $fromReferer = $route->parameter('record');

        if ($fromReferer instanceof Booking) {
            return $fromReferer;
        }

        if (is_string($fromReferer) || is_int($fromReferer)) {
            return Booking::query()->find($fromReferer);
        }

        return null;
    }
}
