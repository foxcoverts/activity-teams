<?php

namespace App\Support\Mobile;

use App\Enums\MembershipRole;
use App\Enums\PersonalDataSection;
use App\Filament\Teams\Pages\Leaders;
use App\Models\Booking;
use App\Models\User;
use App\Support\Avatars;
use App\Support\BookingPeople;

/**
 * JSON + view payload for `/m/bookings/{booking}/people/{user}`.
 * Contact PII is only included after US-58 acknowledgement.
 */
final class BookingPersonPresenter
{
    public function __construct(public User $viewer) {}

    /**
     * @return array<string, mixed>
     */
    public function one(Booking $booking, User $person): array
    {
        $booking->loadMissing('team');
        $access = new BookingPersonAccess($this->viewer, $booking, $person);
        $attendance = $access->attendance();
        $status = $attendance?->status;
        $role = $booking->team === null ? null : $person->roleOn($booking->team);

        $phoneAllowed = $access->canViewPhone();
        $emergencyAllowed = $access->canViewEmergency();
        $phoneAcknowledged = $phoneAllowed && $access->phoneAcknowledged();
        $emergencyOnFile = $emergencyAllowed && filled($person->emergency_phone);
        $emergencyAcknowledged = $emergencyOnFile && $access->emergencyAcknowledged();

        $isManager = $booking->team !== null && $this->viewer->manages($booking->team);

        $qualifications = null;
        if ($access->canSeeQualifications()) {
            $panel = BookingPeople::panel($booking, $person, 'qualifications');
            $qualifications = [
                'relevant' => array_map($this->qualificationLine(...), $panel['relevant']),
                'other' => array_map($this->qualificationLine(...), $panel['other']),
            ];
        }

        $keys = null;
        if ($access->canSeeKeys()) {
            $panel = BookingPeople::panel($booking, $person, 'keys');
            $keys = [
                'rings' => $panel['rings'],
            ];
        }

        return [
            'id' => (string) $person->getKey(),
            'name' => $person->name,
            'avatar_url' => Avatars::userUrl($person, 64),
            'status' => $status?->value,
            'status_label' => $status?->getLabel(),
            'guest' => $role === null,
            'under_18' => $person->isUnder18(),
            'is_parent' => $role === MembershipRole::Parent,
            'is_lead' => $booking->isLead($person),
            'url' => route('mobile.booking.person', [$booking, $person]),
            'can_open' => $access->mayOpen(),
            'show_contact' => $access->canOpenContact(),
            'show_qualifications' => $access->canSeeQualifications(),
            'show_keys' => $access->canSeeKeys(),
            'contact' => [
                'phone_on_file' => $phoneAllowed,
                'emergency_allowed' => $emergencyAllowed,
                'emergency_on_file' => $emergencyOnFile,
                'needs_phone_gate' => $phoneAllowed && ! $phoneAcknowledged,
                'needs_emergency_gate' => $emergencyOnFile && ! $emergencyAcknowledged,
                'phone_acknowledged' => $phoneAcknowledged,
                'emergency_acknowledged' => $emergencyAcknowledged,
                'phone' => $phoneAcknowledged ? $person->phone : null,
                'emergency_name' => $emergencyAcknowledged ? $person->emergency_name : null,
                'emergency_phone' => $emergencyAcknowledged ? $person->emergency_phone : null,
                'is_manager' => $isManager,
                'leaders_url' => $isManager || $booking->team === null
                    ? null
                    : Leaders::getUrl(panel: 'teams', tenant: $booking->team),
                'acknowledge_url' => route('mobile.booking.person.acknowledge', [$booking, $person]),
                'contact_details_section' => PersonalDataSection::ContactDetails->value,
                'emergency_contact_section' => PersonalDataSection::EmergencyContact->value,
            ],
            'qualifications' => $qualifications,
            'keys' => $keys,
        ];
    }

    /**
     * @param  array<string, mixed>  $line
     * @return array<string, mixed>
     */
    private function qualificationLine(array $line): array
    {
        $line['expires_class'] = match ($line['expires_class'] ?? '') {
            'text-success-600 dark:text-success-400' => 'text-emerald-600 dark:text-emerald-400',
            'text-warning-600 dark:text-warning-400' => 'text-amber-600 dark:text-amber-400',
            'text-danger-600 dark:text-danger-400' => 'text-red-600 dark:text-red-400',
            default => 'text-slate-500 dark:text-slate-400',
        };

        return $line;
    }
}
