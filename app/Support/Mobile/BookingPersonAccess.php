<?php

namespace App\Support\Mobile;

use App\Enums\BookingAttendeeStatus;
use App\Enums\PersonalDataSection;
use App\Models\Booking;
use App\Models\BookingAttendance;
use App\Models\User;
use App\Support\BookingDayWindow;
use App\Support\BookingGuestList;
use App\Support\BookingPeople;
use Illuminate\Support\Facades\Gate;

/**
 * Who may open a booking person screen on `/m`, and which sections they may see.
 * Mirrors AttendeesRelationManager contact / quals / keys gates.
 */
final class BookingPersonAccess
{
    public function __construct(
        public User $viewer,
        public Booking $booking,
        public User $person,
    ) {
        $this->booking->loadMissing(['team', 'attendees', 'leadInstructor']);
    }

    public function attendance(): ?BookingAttendance
    {
        return $this->booking->attendees()
            ->whereKey($this->person->getKey())
            ->first()
            ?->attendance;
    }

    public function mayOpen(): bool
    {
        return $this->canSeeQualifications()
            || $this->canSeeKeys()
            || $this->canOpenContact();
    }

    public function canOpenContact(): bool
    {
        return $this->canViewPhone() || $this->canViewEmergency();
    }

    /**
     * Whether the viewer's device may store an offline snapshot of this person. Distinct from
     * mayOpen(): someone whose only section is tomorrow's emergency contact is warmable tonight
     * but not openable until the display window starts.
     */
    public function mayWarm(): bool
    {
        return $this->bookingIsWarmable()
            && ($this->canSeeQualifications()
                || $this->canSeeKeys()
                || $this->canWarmPhone()
                || $this->canWarmEmergency());
    }

    /**
     * The booking is on the viewer's offline rota: not cancelled, the viewer has accepted or
     * said maybe, and it falls in the today-and-tomorrow horizon of its own timezone.
     */
    public function bookingIsWarmable(): bool
    {
        if ($this->booking->isCancelled()) {
            return false;
        }

        $own = $this->booking->attendees->find($this->viewer->getKey())?->attendance;

        if (! $own instanceof BookingAttendance || ! $own->isAccepted() && ! $own->isTentative()) {
            return false;
        }

        return BookingDayWindow::forBooking($this->booking)?->inWarmHorizon(now()) === true;
    }

    public function canWarmPhone(): bool
    {
        return $this->allows('warmPhone') && filled($this->person->phone);
    }

    public function canWarmEmergency(): bool
    {
        return $this->allows('warmEmergencyContact');
    }

    public function canViewPhone(): bool
    {
        return $this->allows('viewPhone') && filled($this->person->phone);
    }

    public function canViewEmergency(): bool
    {
        return $this->allows('viewEmergencyContact');
    }

    public function canSeeQualifications(): bool
    {
        if ($this->viewerManagesTeam()) {
            return $this->booking->metBy($this->person);
        }

        return $this->hasAccessDetail('qualified');
    }

    public function canSeeKeys(): bool
    {
        if ($this->viewerManagesTeam()) {
            return $this->keyBadge() === 'holder';
        }

        return $this->hasAccessDetail('key_holder');
    }

    public function phoneAcknowledged(): bool
    {
        return $this->viewer->hasAcknowledgedPersonalData($this->person, PersonalDataSection::ContactDetails);
    }

    public function emergencyAcknowledged(): bool
    {
        return $this->viewer->hasAcknowledgedPersonalData($this->person, PersonalDataSection::EmergencyContact);
    }

    private function allows(string $ability): bool
    {
        $attendance = $this->attendance();

        if (! $attendance instanceof BookingAttendance) {
            return false;
        }

        return Gate::forUser($this->viewer)->allows($ability, $attendance);
    }

    public function viewerManagesTeam(): bool
    {
        return $this->booking->team !== null && $this->viewer->manages($this->booking->team);
    }

    private function keyBadge(): ?string
    {
        $badges = BookingPeople::keyBadges($this->booking, [$this->person]);

        return $badges[$this->person->getKey()] ?? null;
    }

    private function hasAccessDetail(string $detail): bool
    {
        if (! $this->booking->isLead($this->viewer)) {
            return false;
        }

        $this->booking->loadMissing([
            'attendees',
            'team',
            'venue',
            'activity.activityAudiences.qualificationRequirements',
            'activity.activityAudiences.centreRequirement.qualificationRequirements',
        ]);

        $roster = BookingGuestList::forBooking(
            $this->booking,
            $this->booking->attendees,
            BookingAttendeeStatus::cases(),
            includeSuspended: false,
            includeAccessDetails: true,
        );

        $attendee = collect($roster['groups'])
            ->flatMap(fn (array $group): array => $group['people'])
            ->firstWhere('id', (string) $this->person->getKey());

        if (! is_array($attendee)) {
            return false;
        }

        return match ($detail) {
            'qualified' => (bool) $attendee['qualified'],
            'key_holder' => ($attendee['key_badge'] ?? null) === 'holder',
            default => false,
        };
    }
}
