<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Actions\RemoveBlankActivityLogRowsAction;
use App\Models\Booking;
use App\Support\ActivityChanges;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Spatie\Activitylog\Models\Activity as ActivityLog;
use Tests\TestCase;

final class RemoveBlankActivityLogRowsTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_removes_blank_updated_rows_and_keeps_meaningful_ones(): void
    {
        $booking = Booking::factory()->create();

        $blankId = DB::table('activity_log')->insertGetId([
            'log_name' => 'default',
            'description' => 'updated',
            'subject_type' => Booking::class,
            'subject_id' => $booking->id,
            'event' => 'updated',
            'causer_type' => null,
            'causer_id' => null,
            'attribute_changes' => json_encode(['attributes' => [], 'old' => []]),
            'properties' => json_encode([]),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $meaningfulId = DB::table('activity_log')->insertGetId([
            'log_name' => 'default',
            'description' => 'updated',
            'subject_type' => Booking::class,
            'subject_id' => $booking->id,
            'event' => 'updated',
            'causer_type' => null,
            'causer_id' => null,
            'attribute_changes' => json_encode([
                'attributes' => ['status' => 'confirmed'],
                'old' => ['status' => 'tentative'],
            ]),
            'properties' => json_encode([]),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $customId = DB::table('activity_log')->insertGetId([
            'log_name' => 'default',
            'description' => 'Invited Casey',
            'subject_type' => Booking::class,
            'subject_id' => $booking->id,
            'event' => 'attendees_invited',
            'causer_type' => null,
            'causer_id' => null,
            'attribute_changes' => null,
            'properties' => json_encode([]),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->assertSame(1, resolve(RemoveBlankActivityLogRowsAction::class)());

        $this->assertDatabaseMissing('activity_log', ['id' => $blankId]);
        $this->assertDatabaseHas('activity_log', ['id' => $meaningfulId]);
        $this->assertDatabaseHas('activity_log', ['id' => $customId]);
        $this->assertSame(0, resolve(RemoveBlankActivityLogRowsAction::class)());
    }

    public function test_the_artisan_command_reports_how_many_rows_were_removed(): void
    {
        $booking = Booking::factory()->create();

        DB::table('activity_log')->insert([
            'log_name' => 'default',
            'description' => 'updated',
            'subject_type' => Booking::class,
            'subject_id' => $booking->id,
            'event' => 'updated',
            'causer_type' => null,
            'causer_id' => null,
            'attribute_changes' => json_encode(['attributes' => [], 'old' => []]),
            'properties' => json_encode([]),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->mockArtisan('activitylog:remove-blank')
            ->expectsOutputToContain('Removed 1 blank activity row')
            ->assertSuccessful();

        $this->assertCount(0, ActivityLog::query()
            ->where('event', 'updated')
            ->where('description', 'updated')
            ->get()
            ->filter(fn (ActivityLog $activity): bool => collect(ActivityChanges::attributes($activity))->isEmpty()));
    }
}
