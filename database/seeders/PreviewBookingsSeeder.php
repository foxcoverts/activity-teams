<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\BookingAttendeeStatus;
use App\Enums\BookingStatus;
use App\Models\Activity;
use App\Models\Audience;
use App\Models\Booking;
use App\Models\Team;
use App\Models\User;
use App\Models\Venue;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Arr;

class PreviewBookingsSeeder extends Seeder
{
    public const DEBRIEF_BOOKING_FIXTURE_IDENTITY = 'Preview fixture: debrief-past';

    public function run(): void
    {
        $climbingTeam = Team::query()->where('slug', 'climbing')->firstOrFail();
        $climbingActivity = Activity::query()->where('name', 'Climbing')->firstOrFail();
        $climbingAccessActivity = Activity::query()->where('name', 'Climbing Access')->firstOrFail();
        $scoutsAudience = Audience::query()->where('name', 'Scouts')->firstOrFail();
        $teamAudience = Audience::query()->where('name', 'Team')->firstOrFail();
        $foxCovertsVenue = Venue::query()->where('name', 'Fox Coverts Campsite')->firstOrFail();
        $climbingManager = User::query()->where('email', 'adam.climbs@example.com')->firstOrFail();
        $bobClimbs = User::query()->where('email', 'bob.climbs@example.com')->firstOrFail();
        $daveWardens = User::query()->where('email', 'dave.wardens@example.com')->firstOrFail();
        $erinClimbs = User::query()->where('email', 'erin.climbs@example.com')->firstOrFail();

        $towerSettingDate = $this->nextAnnualBookingDate(3, 1);
        $kitInspectionDate = $this->nextAnnualBookingDate(1, 31);

        $baseBookingAttributes = collect([
            'team_id' => $climbingTeam->id,
            'activity_id' => $climbingActivity->id,
            'audience_id' => $scoutsAudience->id,
            'venue_id' => $foxCovertsVenue->id,
            'timezone' => 'Europe/London',
        ]);

        $this->seedBooking($baseBookingAttributes->merge([
            'activity_id' => $climbingAccessActivity->id,
            'activity_label' => 'Kit Inspection',
            'audience_id' => $teamAudience->id,
            'lead_instructor_notes' => 'Preview fixture: kit-inspection',
            'start_at' => $kitInspectionDate,
            'end_at' => $kitInspectionDate->copy()->setTime(15, 0),
            'status' => BookingStatus::Confirmed,
            'lead_instructor_id' => $climbingManager->id,
        ])->all(), [
            $erinClimbs->id => BookingAttendeeStatus::NeedsAction,
        ]);

        $this->seedBooking($baseBookingAttributes->merge([
            'activity_label' => 'Tower Setting',
            'lead_instructor_notes' => 'Preview fixture: tower-setting',
            'start_at' => $towerSettingDate,
            'end_at' => $towerSettingDate->copy()->setTime(15, 0),
            'status' => BookingStatus::Confirmed,
            'lead_instructor_id' => $climbingManager->id,
        ])->all(), [
            $bobClimbs->id => BookingAttendeeStatus::Tentative,
            $daveWardens->id => BookingAttendeeStatus::NeedsAction,
            $erinClimbs->id => BookingAttendeeStatus::Accepted,
        ]);

        $saturdayScoutsBooking = $this->seedBooking($baseBookingAttributes->merge([
            'start_at' => now()->next(Carbon::SATURDAY)->setTime(10, 0),
            'end_at' => now()->next(Carbon::SATURDAY)->setTime(12, 0),
            'group_name' => 'Maple Grove Scouts',
            'lead_instructor_notes' => 'Preview fixture: scouts-saturday',
            'notes' => 'x8 Young People',
            'status' => BookingStatus::Confirmed,
            'lead_instructor_id' => $climbingManager->id,
        ])->all(), [
            $bobClimbs->id => BookingAttendeeStatus::NeedsAction,
            $daveWardens->id => BookingAttendeeStatus::Tentative,
            $erinClimbs->id => BookingAttendeeStatus::Tentative,
        ]);
        $saturdayCubsBooking = $this->seedBooking($baseBookingAttributes->merge([
            'start_at' => now()->next(Carbon::SATURDAY)->setTime(13, 0),
            'end_at' => now()->next(Carbon::SATURDAY)->setTime(15, 0),
            'group_name' => 'Fernleigh Cubs',
            'lead_instructor_notes' => 'Preview fixture: cubs-saturday',
            'notes' => 'x24 Young People',
            'status' => BookingStatus::Confirmed,
            'lead_instructor_id' => $climbingManager->id,
        ])->all(), [
            $bobClimbs->id => BookingAttendeeStatus::NeedsAction,
            $daveWardens->id => BookingAttendeeStatus::Tentative,
            $erinClimbs->id => BookingAttendeeStatus::Accepted,
        ]);
        $sundayScoutsBooking = $this->seedBooking($baseBookingAttributes->merge([
            'start_at' => now()->next(Carbon::SATURDAY)->addDay()->setTime(10, 0),
            'end_at' => now()->next(Carbon::SATURDAY)->addDay()->setTime(12, 0),
            'group_name' => 'Maple Grove Scouts',
            'lead_instructor_notes' => 'Preview fixture: scouts-sunday',
            'notes' => 'x8 Young People',
        ])->all(), [
            $climbingManager->id => BookingAttendeeStatus::Declined,
            $bobClimbs->id => BookingAttendeeStatus::NeedsAction,
            $daveWardens->id => BookingAttendeeStatus::Tentative,
            $erinClimbs->id => BookingAttendeeStatus::Accepted,
        ]);

        $saturdayScoutsBooking->relate($saturdayCubsBooking);
        $saturdayScoutsBooking->relate($sundayScoutsBooking);

        $this->seedBooking($baseBookingAttributes->merge([
            'start_at' => now()->next(Carbon::SATURDAY)->setTime(10, 0)->addWeeks(2),
            'end_at' => now()->next(Carbon::SATURDAY)->setTime(12, 0)->addWeeks(2),
            'group_name' => 'Ashdown Scouts',
            'lead_instructor_notes' => 'Preview fixture: session-two-weeks-out',
            'status' => BookingStatus::Confirmed,
            'lead_instructor_id' => $climbingManager->id,
        ])->all(), [
            $bobClimbs->id => Arr::random(BookingAttendeeStatus::cases()),
            $daveWardens->id => Arr::random(BookingAttendeeStatus::cases()),
            $erinClimbs->id => Arr::random(BookingAttendeeStatus::cases()),
        ]);
        $this->seedBooking($baseBookingAttributes->merge([
            'start_at' => now()->next(Carbon::SATURDAY)->setTime(10, 0)->addWeeks(4),
            'end_at' => now()->next(Carbon::SATURDAY)->setTime(12, 0)->addWeeks(4),
            'group_name' => 'Cedarfield Scouts',
            'lead_instructor_notes' => 'Preview fixture: session-four-weeks-out',
            'status' => BookingStatus::Confirmed,
            'lead_instructor_id' => $erinClimbs->id,
        ])->all(), [
            $climbingManager->id => Arr::random(BookingAttendeeStatus::cases()),
            $bobClimbs->id => Arr::random(BookingAttendeeStatus::cases()),
            $daveWardens->id => Arr::random(BookingAttendeeStatus::cases()),
        ]);
        $this->seedBooking($baseBookingAttributes->merge([
            'start_at' => now()->next(Carbon::SATURDAY)->setTime(10, 0)->addWeeks(8),
            'end_at' => now()->next(Carbon::SATURDAY)->setTime(12, 0)->addWeeks(8),
            'group_name' => 'Oakbridge Cubs',
            'lead_instructor_notes' => 'Preview fixture: session-eight-weeks-out',
            'status' => BookingStatus::Tentative,
            'lead_instructor_id' => $climbingManager->id,
        ])->all(), [
            $bobClimbs->id => Arr::random(BookingAttendeeStatus::cases()),
            $daveWardens->id => Arr::random(BookingAttendeeStatus::cases()),
            $erinClimbs->id => Arr::random(BookingAttendeeStatus::cases()),
        ]);
        $this->seedBooking($baseBookingAttributes->merge([
            'start_at' => now()->next(Carbon::SATURDAY)->setTime(10, 0)->addWeeks(12),
            'end_at' => now()->next(Carbon::SATURDAY)->setTime(12, 0)->addWeeks(12),
            'group_name' => 'Birchwood Scouts',
            'lead_instructor_notes' => 'Preview fixture: session-twelve-weeks-out',
            'status' => BookingStatus::Tentative,
        ])->all(), [
            $climbingManager->id => BookingAttendeeStatus::NeedsAction,
            $bobClimbs->id => BookingAttendeeStatus::NeedsAction,
            $daveWardens->id => BookingAttendeeStatus::NeedsAction,
            $erinClimbs->id => BookingAttendeeStatus::NeedsAction,
        ]);

        $pastDebriefBookingDate = Carbon::parse('2025-06-14 10:00:00', 'Europe/London');
        $this->seedBooking($baseBookingAttributes->merge([
            'start_at' => $pastDebriefBookingDate,
            'end_at' => $pastDebriefBookingDate->copy()->setTime(12, 0),
            'group_name' => 'Maple Grove Scouts',
            'lead_instructor_notes' => self::DEBRIEF_BOOKING_FIXTURE_IDENTITY,
            'notes' => 'x8 Young People',
            'status' => BookingStatus::Confirmed,
            'lead_instructor_id' => $climbingManager->id,
        ])->all(), [
            $bobClimbs->id => BookingAttendeeStatus::Accepted,
            $erinClimbs->id => BookingAttendeeStatus::Accepted,
        ], isPast: true);
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @param  array<string, BookingAttendeeStatus>  $attendees
     */
    private function seedBooking(array $attributes, array $attendees = [], bool $isPast = false): Booking
    {
        $bookingQuery = Booking::query()
            ->where('team_id', $attributes['team_id'])
            ->where('lead_instructor_notes', $attributes['lead_instructor_notes'])
            ->where('status', '!=', BookingStatus::Cancelled->value);

        if ($isPast) {
            $bookingQuery->wherePast('end_at');
        } else {
            $bookingQuery->whereFuture('end_at');
        }

        $booking = $bookingQuery->first();

        if ($booking instanceof Booking) {
            return $booking;
        }

        $booking = Booking::query()->create(
            Arr::except($attributes, ['status', 'lead_instructor_id'])
        );
        if (isset($attributes['lead_instructor_id']) && is_string($attributes['lead_instructor_id'])) {
            $attendees[$attributes['lead_instructor_id']] = BookingAttendeeStatus::Accepted;
        }
        foreach ($attendees as $attendee => $status) {
            $booking->attendees()->syncWithoutDetaching([
                $attendee => [
                    'status' => $status->value,
                ],
            ]);
        }
        switch (Arr::get($attributes, 'status', BookingStatus::Tentative)) {
            case BookingStatus::Confirmed:
                if (is_null(Arr::get($attributes, 'lead_instructor_id', null)) && Arr::get($attributes, 'requires_lead_instructor', true)) {
                    break;
                }
            case BookingStatus::Cancelled:
                $booking->update(Arr::only($attributes, ['status', 'lead_instructor_id']));
                break;
        }

        return $booking;
    }

    private function nextAnnualBookingDate(int $month, int $day): Carbon
    {
        $today = today();
        $date = $today->copy()->setDate($today->year, $month, $day);

        if ($date->lt($today)) {
            $date->addYear();
        }

        $bookingDate = $date->copy()->previous(Carbon::SATURDAY)->setTime(9, 0);

        if ($bookingDate->copy()->setTime(15, 0)->lte(now())) {
            $bookingDate = $date->addYear()->previous(Carbon::SATURDAY)->setTime(9, 0);
        }

        return $bookingDate;
    }
}
