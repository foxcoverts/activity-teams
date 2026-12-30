<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\Audience;
use App\Models\Booking;
use App\Models\Key;
use App\Models\Lock;
use App\Models\NewsPost;
use App\Models\Qualification;
use App\Models\Task;
use App\Models\Team;
use App\Models\User;
use App\Models\Venue;
use Database\Seeders\PreviewSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class PreviewSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_preview_seeder_creates_the_preview_accounts(): void
    {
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
        $this->assertSame(9, Booking::query()->count());
        $this->assertSame(3, Task::query()->count());
    }

    public function test_preview_seeder_duplicates_expired_qualifications(): void
    {
        $this->travelTo('2026-01-01');
        $this->seed(PreviewSeeder::class);

        $this->assertSame(6, Qualification::query()->whereFuture('expires_on')->count());
        $this->assertSame(10, Qualification::query()->count());

        $this->travelTo('2028-01-01');
        $this->seed(PreviewSeeder::class);

        $this->assertSame(6, Qualification::query()->whereFuture('expires_on')->count());
        $this->assertSame(14, Qualification::query()->count());
    }

    public function test_preview_bookings_keep_this_years_march_date_on_the_afternoon_of_1_march(): void
    {
        $this->travelTo('2027-03-01 15:00:00');

        $this->seed(PreviewSeeder::class);

        $this->assertTrue(
            Booking::query()
                ->where('activity_label', 'Tower Setting')
                ->whereDate('start_at', '2027-02-27')
                ->exists(),
        );
    }
}
