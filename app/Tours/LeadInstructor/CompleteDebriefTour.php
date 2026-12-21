<?php

namespace App\Tours\LeadInstructor;

use App\Filament\Member\Pages\Dashboard as MemberDashboardPage;
use App\Filament\Teams\Pages\Dashboard as TeamsDashboardPage;
use App\Filament\Teams\Resources\Bookings\Pages\ViewBooking;
use App\Models\Booking;
use App\Models\Team;
use App\Models\User;
use App\Support\DebriefCatchUp;
use App\Tours\Contracts\Tour;
use App\Tours\TourEnsure;
use App\Tours\TourOverlayClickBehavior;
use App\Tours\TourStep;
use Filament\Facades\Filament;
use Illuminate\Http\Request;
use Illuminate\Routing\Router;
use Illuminate\Support\Collection;

class CompleteDebriefTour implements Tour
{
    public const KEY = 'lead-instructor.complete-debrief';

    public function key(): string
    {
        return self::KEY;
    }

    public function rank(): int
    {
        return 27;
    }

    public function label(): string
    {
        return __('Complete a debrief');
    }

    /**
     * @return list<string>
     */
    public function keywords(): array
    {
        return [
            'after session',
            'wrap-up',
            'wrap up',
            'debrief',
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
                && $booking->isLead($user)
                && $booking->needsDebrief();
        }

        $team = null;

        if ($pageClass === TeamsDashboardPage::class) {
            $tenant = Filament::getTenant();

            if (! $tenant instanceof Team) {
                return false;
            }

            $team = $tenant;
        }

        return $this->outstandingFor($user, $team)->isNotEmpty();
    }

    public function unavailableHint(User $user, ?string $pageClass): ?string
    {
        return __('This tour needs a session waiting for its debrief.');
    }

    public function recoveryUrl(User $user, ?string $pageClass): ?string
    {
        if ($pageClass !== ViewBooking::class) {
            return null;
        }

        $booking = $this->outstandingFor($user, null)->first();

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
        return [
            ...$this->dashboardSteps(MemberDashboardPage::class),
            ...$this->dashboardSteps(TeamsDashboardPage::class),
            TourStep::make(
                null,
                __('Session debrief'),
                __('A short debrief keeps a reliable record of the session — how it ran, what kit was used, and who was there — so the team can plan and report accurately.'),
            )->page(ViewBooking::class),
            TourStep::make(
                'member.booking.complete-debrief',
                __('Complete debrief'),
                __('Open :complete from the booking header when you are ready.', [
                    'complete' => '<strong>'.__('Complete debrief').'</strong>',
                ]),
                'bottom',
            )->page(ViewBooking::class)->allowPageInteraction()->advanceOn('click'),
            TourStep::make(
                'member.booking.debrief-session',
                __('Session details'),
                __('Operating hours start from the planned times — adjust them, then add participant numbers and weather. Notes are optional.'),
                'bottom',
            )->page(ViewBooking::class)->ensure(TourEnsure::CompleteDebriefModalOpen),
            TourStep::make(
                'member.booking.debrief-equipment',
                __('Equipment used'),
                __('Help your managers track the equipment used by selecting the sets here.'),
                'bottom',
            )->page(ViewBooking::class)->skipIfMissing(),
            TourStep::make(
                'member.booking.debrief-attendance',
                __('Confirm attendance'),
                __('Mark who attended or did not. You can add someone who was declined or still awaiting a response.'),
                'top',
            )->page(ViewBooking::class)->allowPageInteraction(),
            TourStep::make(
                null,
                __('Done'),
                __('Stop before :save if you are only exploring — saving records the debrief. When you are finished for real, save and the booking leaves Debriefs due.', [
                    'save' => '<strong>'.__('Save debrief').'</strong>',
                ]),
            )->page(ViewBooking::class)->ensure(TourEnsure::ModalClosed),
        ];
    }

    /**
     * @param  class-string  $page
     * @return list<TourStep>
     */
    private function dashboardSteps(string $page): array
    {
        return [
            TourStep::make(
                null,
                __('Complete a debrief'),
                __('When a session you led has ended, it appears under Debriefs due until you finish the debrief.'),
            )->page($page),
            TourStep::make(
                'member.dashboard.debriefs-due',
                __('Debriefs due'),
                __('Outstanding debriefs show here. You will also receive a reminder email an hour after the booking.'),
                'bottom',
            )->page($page),
            TourStep::make(
                'member.dashboard.debrief-open',
                __('Open the booking'),
                __('Open the booking to complete its debrief.'),
                'bottom',
            )->page($page)->allowPageInteraction()->advanceOn('click'),
        ];
    }

    /**
     * @return Collection<int, Booking>
     */
    private function outstandingFor(User $user, ?Team $team): Collection
    {
        return resolve(DebriefCatchUp::class)
            ->outstandingLedBy($user)
            ->when(
                $team instanceof Team,
                fn (Collection $bookings): Collection => $bookings
                    ->where('team_id', $team->getKey())
                    ->values(),
            );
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
