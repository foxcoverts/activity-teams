<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\BookingStatus;
use App\Enums\TeamFeature;
use App\Enums\WeatherCondition;
use App\Models\Activity;
use App\Models\Audience;
use App\Models\Booking;
use App\Models\BookingDebrief;
use App\Models\EquipmentSet;
use App\Models\EquipmentSetGroup;
use App\Models\Key;
use App\Models\Lock;
use App\Models\NewsPost;
use App\Models\Qualification;
use App\Models\Task;
use App\Models\Team;
use App\Models\User;
use App\Models\Venue;
use Carbon\CarbonInterface;
use Database\Seeders\PreviewBookingsSeeder;
use Database\Seeders\PreviewSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

final class PreviewSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_preview_seeder_creates_the_preview_accounts(): void
    {
        Storage::fake('local');
        $this->seed(PreviewSeeder::class);

        $this->assertTrue(User::query()->where('email', 'johnny.admin@example.com')->where('is_system_admin', true)->exists());
        $this->assertTrue(User::query()->where('email', 'adam.climbs@example.com')->exists());
        $this->assertTrue(User::query()->where('email', 'bob.climbs@example.com')->exists());
        $this->assertTrue(User::query()->where('email', 'erin.climbs@example.com')->exists());
        $this->assertTrue(User::query()->where('email', 'charlie.wardens@example.com')->exists());
        $this->assertTrue(User::query()->where('email', 'dave.wardens@example.com')->exists());
        $this->assertSame(10, Qualification::query()->count());
    }

    public function test_preview_seeder_can_run_again_without_duplicating_records(): void
    {
        Storage::fake('local');
        $this->seed(PreviewSeeder::class);
        $this->seed(PreviewSeeder::class);

        $this->assertSame(6, User::query()->count());
        $this->assertSame(10, Qualification::query()->count());
        $this->assertSame(4, Audience::query()->count());
        $this->assertSame(4, Activity::query()->count());
        $this->assertSame(3, Venue::query()->count());
        $this->assertSame(2, Lock::query()->count());
        $this->assertSame(4, Key::query()->count());
        $this->assertSame(2, Team::query()->count());
        $this->assertSame(2, NewsPost::query()->count());
        $this->assertSame(10, Booking::query()->count());
        $this->assertSame(3, Task::query()->count());
        $this->assertSame(2, EquipmentSetGroup::query()->count());
        $this->assertSame(7, EquipmentSet::query()->count());
        $this->assertSame(1, BookingDebrief::query()->count());
    }

    public function test_preview_debrief_has_the_requested_equipment_and_past_booking(): void
    {
        Storage::fake('local');
        $this->seed(PreviewSeeder::class);

        $climbingTeam = Team::query()->where('slug', 'climbing')->sole();
        $this->assertTrue($climbingTeam->featureEnabled(TeamFeature::Debrief));
        $activatedAt = $climbingTeam->featureActivatedAt(TeamFeature::Debrief);
        $this->assertInstanceOf(CarbonInterface::class, $activatedAt);

        $this->assertSame(
            ['Equipment', 'Ropes'],
            $climbingTeam->equipmentSetGroups()->orderBy('rank')->pluck('label')->all(),
        );

        $expectedEquipment = [
            'Climbing Set A' => ['Equipment', 'Climbing'],
            'Climbing Set B' => ['Equipment', 'Climbing'],
            'Abseiling Set' => ['Equipment', 'Abseiling'],
            'Climbing Rope A' => ['Ropes', 'Climbing'],
            'Climbing Rope B' => ['Ropes', 'Climbing'],
            'Abseiling Rope' => ['Ropes', 'Abseiling'],
            'Safety Rope' => ['Ropes', 'Abseiling'],
        ];

        $this->assertSame(7, $climbingTeam->equipmentSets()->count());
        foreach ($expectedEquipment as $name => [$groupLabel, $activityName]) {
            $equipmentSet = EquipmentSet::query()
                ->whereBelongsTo($climbingTeam)
                ->where('name', $name)
                ->sole();

            $this->assertSame($groupLabel, $equipmentSet->equipmentSetGroup()->value('label'));
            $this->assertSame([$activityName], $equipmentSet->activities()->pluck('name')->all());
        }

        $booking = Booking::query()
            ->where('lead_instructor_notes', PreviewBookingsSeeder::DEBRIEF_BOOKING_FIXTURE_IDENTITY)
            ->sole();
        $this->assertSame(BookingStatus::Confirmed, $booking->status);
        $this->assertTrue($booking->end_at->isPast());
        $this->assertTrue($activatedAt->lessThanOrEqualTo($booking->end_at));

        $debrief = BookingDebrief::query()
            ->where('booking_id', $booking->getKey())
            ->sole();
        $this->assertSame($booking->getKey(), $debrief->booking_id);
        $this->assertSame('2.00', (string) $debrief->hours);
        $this->assertSame(8, $debrief->participant_count);
        $this->assertSame(WeatherCondition::PartlySunny, $debrief->weather);
        $this->assertGreaterThan($booking->end_at->timestamp, $debrief->completed_at->timestamp);
        $this->assertSame(
            ['Climbing Rope A', 'Climbing Set A'],
            $debrief->equipmentSets()->orderBy('name')->pluck('name')->all(),
        );
    }

    public function test_preview_tasks_are_enabled_for_climbing_and_linked_to_their_bookings(): void
    {
        Storage::fake('local');
        $this->seed(PreviewSeeder::class);

        $climbingTeam = Team::query()->where('slug', 'climbing')->sole();
        $this->assertTrue($climbingTeam->featureEnabled(TeamFeature::Tasks));

        $towerSettingBooking = Booking::query()
            ->where('lead_instructor_notes', 'Preview fixture: tower-setting')
            ->sole();
        $kitInspectionBooking = Booking::query()
            ->where('lead_instructor_notes', 'Preview fixture: kit-inspection')
            ->sole();
        $washHoldsTask = Task::query()->where('summary', 'Wash Climbing Holds')->sole();
        $inspectKitTask = Task::query()->where('summary', 'Inspect Kit')->sole();
        $foxCovertsVenue = Venue::query()->where('name', 'Fox Coverts Campsite')->sole();

        $this->assertTrue($towerSettingBooking->tasks()->whereKey($washHoldsTask->getKey())->exists());
        $this->assertTrue($kitInspectionBooking->tasks()->whereKey($inspectKitTask->getKey())->exists());
        $this->assertSame($foxCovertsVenue->getKey(), $washHoldsTask->venue_id);
        $this->assertSame($foxCovertsVenue->getKey(), $inspectKitTask->venue_id);
        $this->assertSame(8, Booking::query()->whereDoesntHave('tasks')->count());
    }

    public function test_preview_booking_remains_at_its_original_date_when_the_next_saturday_changes(): void
    {
        Storage::fake('local');
        $this->travelTo('2026-12-25 10:00:00');
        $this->seed(PreviewSeeder::class);

        $booking = Booking::query()->where('lead_instructor_notes', 'Preview fixture: scouts-saturday')->sole();
        $originalStart = $booking->start_at->toDateTimeString();

        $this->assertSame('Maple Grove Scouts', $booking->group_name);

        $this->travelTo('2026-12-26 09:00:00');
        $this->seed(PreviewSeeder::class);

        $this->assertSame(
            1,
            Booking::query()->where('lead_instructor_notes', 'Preview fixture: scouts-saturday')->count(),
        );
        $this->assertSame($booking->id, $booking->fresh()->id);
        $this->assertSame($originalStart, $booking->fresh()->start_at->toDateTimeString());
    }

    public function test_preview_booking_is_recreated_after_its_previous_date_passes_without_changing_history(): void
    {
        Storage::fake('local');
        $this->travelTo('2026-12-25 10:00:00');
        $this->seed(PreviewSeeder::class);

        $pastBooking = Booking::query()->where('lead_instructor_notes', 'Preview fixture: scouts-saturday')->sole();
        $pastBooking->forceFill([
            'start_at' => now()->subWeeks(2),
            'end_at' => now()->subWeeks(2)->addHours(2),
        ])->save();
        $historicalStart = $pastBooking->start_at->toDateTimeString();
        $historicalEnd = $pastBooking->end_at->toDateTimeString();

        $this->travelTo('2027-01-10 10:00:00');
        $this->seed(PreviewSeeder::class);

        $this->assertSame(2, Booking::query()->where('lead_instructor_notes', 'Preview fixture: scouts-saturday')->count());
        $this->assertSame($historicalStart, $pastBooking->fresh()->start_at->toDateTimeString());
        $this->assertSame($historicalEnd, $pastBooking->fresh()->end_at->toDateTimeString());
        $replacement = Booking::query()
            ->where('lead_instructor_notes', 'Preview fixture: scouts-saturday')
            ->whereKeyNot($pastBooking->id)
            ->sole();

        $this->assertSame('2027-01-16 10:00:00', $replacement->start_at->toDateTimeString());
    }

    public function test_cancelled_future_preview_booking_does_not_block_a_replacement(): void
    {
        Storage::fake('local');
        $this->travelTo('2026-12-25 10:00:00');
        $this->seed(PreviewSeeder::class);

        $cancelledBooking = Booking::query()->where('lead_instructor_notes', 'Preview fixture: scouts-saturday')->sole();
        $cancelledBooking->forceFill(['status' => BookingStatus::Cancelled])->save();

        $this->seed(PreviewSeeder::class);

        $this->assertSame(2, Booking::query()->where('lead_instructor_notes', 'Preview fixture: scouts-saturday')->count());
        $this->assertSame(BookingStatus::Cancelled, $cancelledBooking->fresh()->status);
        $this->assertNotSame(
            BookingStatus::Cancelled,
            Booking::query()
                ->where('lead_instructor_notes', 'Preview fixture: scouts-saturday')
                ->whereKeyNot($cancelledBooking->id)
                ->sole()
                ->status,
        );
    }

    public function test_preview_seeder_duplicates_expired_qualifications(): void
    {
        Storage::fake('local');
        $this->travelTo('2026-01-01');
        $this->seed(PreviewSeeder::class);

        $this->assertSame(6, Qualification::query()->whereFuture('expires_on')->count());
        $this->assertSame(10, Qualification::query()->count());

        $this->travelTo('2028-01-01');
        $this->seed(PreviewSeeder::class);

        $this->assertSame(6, Qualification::query()->whereFuture('expires_on')->count());
        $this->assertSame(14, Qualification::query()->count());
    }

    public function test_preview_annual_booking_moves_to_next_occurrence_after_its_date_passes(): void
    {
        Storage::fake('local');
        $this->travelTo('2027-03-01 15:00:00');

        $this->seed(PreviewSeeder::class);

        $towerSettingBooking = Booking::query()->where('activity_label', 'Tower Setting')->sole();
        $kitInspectionBooking = Booking::query()->where('activity_label', 'Kit Inspection')->sole();

        $this->assertSame('2028-02-26', $towerSettingBooking->start_at->toDateString());
        $this->assertNull($towerSettingBooking->group_name);
        $this->assertNull($kitInspectionBooking->group_name);
        $this->assertSame(
            '2028-03-01 10:00:00',
            Task::query()->where('summary', 'Wash Climbing Holds')->sole()->due_at->toDateTimeString(),
        );
    }
}
