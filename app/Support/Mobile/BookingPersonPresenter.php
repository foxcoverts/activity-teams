<?php

namespace App\Support\Mobile;

use App\Enums\MembershipRole;
use App\Enums\PersonalDataSection;
use App\Filament\Teams\Pages\Leaders;
use App\Models\Booking;
use App\Models\User;
use App\Support\Avatars;
use App\Support\BookingDayWindow;
use App\Support\BookingPeople;
use App\Support\Palette;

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

        $qualifications = $this->qualifications($access);
        $keys = $this->keys($access);

        return [
            'id' => (string) $person->getKey(),
            'name' => $person->name,
            'avatar_url' => Avatars::userUrl($person, 64),
            'status' => $status?->value,
            'status_label' => $status?->getLabel(),
            'guest' => ! $role instanceof MembershipRole,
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
     * Warm-only projection for `/m/data/bookings/{booking}/people/{user}`: the permitted, on-file
     * contact values with server-computed display bounds per section. The device withholds each
     * section outside its bounds and still asks for US-58. Never used for the online page, and
     * carries no acknowledgement state.
     *
     * @return array{
     *     booking_id: string,
     *     id: string,
     *     name: string,
     *     avatar_url: string,
     *     status: ?string,
     *     status_label: ?string,
     *     status_tone: ?array<string, string>,
     *     lead_tone: array<string, string>,
     *     guest: bool,
     *     under_18: bool,
     *     is_parent: bool,
     *     is_lead: bool,
     *     retain_until: string,
     *     qualifications: ?array{relevant: list<array<string, mixed>>, other: list<array<string, mixed>>},
     *     keys: ?array{rings: mixed},
     *     contact: array{
     *         phone: ?array{visible_from: null, visible_until: string, value: string},
     *         emergency: ?array{visible_from: ?string, visible_until: string, on_file: bool, name: ?string, phone: ?string},
     *         is_manager: bool,
     *         leaders_url: ?string
     *     }
     * }
     */
    public function snapshot(Booking $booking, User $person): array
    {
        $booking->loadMissing('team');
        $access = new BookingPersonAccess($this->viewer, $booking, $person);
        $status = $access->attendance()?->status;
        $role = $booking->team === null ? null : $person->roleOn($booking->team);
        $isManager = $access->viewerManagesTeam();
        $window = BookingDayWindow::forBooking($booking);
        $until = $window?->lastDayEnd->toIso8601String() ?? '';
        $emergencyOnFile = filled($person->emergency_phone);

        return [
            'booking_id' => (string) $booking->getKey(),
            'id' => (string) $person->getKey(),
            'name' => $person->name,
            'avatar_url' => Avatars::userUrl($person, 64),
            'status' => $status?->value,
            'status_label' => $status?->getLabel(),
            'status_tone' => $status === null ? null : ChipTone::vars($status->getColor()),
            'lead_tone' => ChipTone::vars(Palette::manager()),
            'guest' => ! $role instanceof MembershipRole,
            'under_18' => $person->isUnder18(),
            'is_parent' => $role === MembershipRole::Parent,
            'is_lead' => $booking->isLead($person),
            'retain_until' => $until,
            'qualifications' => $this->qualifications($access),
            'keys' => $this->keys($access),
            'contact' => [
                'phone' => $access->canWarmPhone()
                    ? [
                        'visible_from' => null,
                        'visible_until' => $until,
                        'value' => (string) $person->phone,
                    ]
                    : null,
                'emergency' => $access->canWarmEmergency()
                    ? [
                        'visible_from' => $isManager ? null : $window?->firstDayStart->toIso8601String(),
                        'visible_until' => $until,
                        'on_file' => $emergencyOnFile,
                        'name' => $emergencyOnFile ? $person->emergency_name : null,
                        'phone' => $emergencyOnFile ? $person->emergency_phone : null,
                    ]
                    : null,
                'is_manager' => $isManager,
                'leaders_url' => $isManager || $booking->team === null
                    ? null
                    : Leaders::getUrl(panel: 'teams', tenant: $booking->team),
            ],
        ];
    }

    /**
     * @return ?array{relevant: list<array<string, mixed>>, other: list<array<string, mixed>>}
     */
    private function qualifications(BookingPersonAccess $access): ?array
    {
        if (! $access->canSeeQualifications()) {
            return null;
        }

        $panel = BookingPeople::panel($access->booking, $access->person, 'qualifications');

        return [
            'relevant' => array_map($this->qualificationLine(...), $panel['relevant']),
            'other' => array_map($this->qualificationLine(...), $panel['other']),
        ];
    }

    /**
     * @return ?array{rings: mixed}
     */
    private function keys(BookingPersonAccess $access): ?array
    {
        if (! $access->canSeeKeys()) {
            return null;
        }

        $panel = BookingPeople::panel($access->booking, $access->person, 'keys');

        return [
            'rings' => $panel['rings'],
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
            default => 'text-zinc-500 dark:text-zinc-400',
        };

        return $line;
    }
}
