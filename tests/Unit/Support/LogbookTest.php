<?php

namespace Tests\Unit\Support;

use App\Enums\MailChannel;
use App\Enums\WeatherCondition;
use App\Models\Booking;
use App\Models\BookingDebrief;
use App\Models\LogbookEntry;
use App\Models\User;
use App\Models\Venue;
use App\Support\Logbook;
use App\Support\MailPreference;
use Illuminate\Support\Facades\Date;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class LogbookTest extends TestCase
{
    private Logbook $logbook;

    protected function setUp(): void
    {
        parent::setUp();

        $this->logbook = new Logbook;
    }

    protected function tearDown(): void
    {
        Date::setTestNow();

        parent::tearDown();
    }

    public function test_role_suggestions_are_seniority_first(): void
    {
        $this->assertSame([
            'Supervisor',
            'Instructor',
            'Assistant',
            'Coaching Session',
            'Observer',
            'Personal Climbing',
        ], $this->logbook->roleSuggestions());
    }

    public function test_logbook_mail_channel_defaults_off(): void
    {
        $user = new User;

        $this->assertFalse(MailChannel::BookingsLogbook->default());
        $this->assertFalse(MailPreference::allows($user, MailChannel::BookingsLogbook));
    }

    #[DataProvider('sessionDayCases')]
    public function test_session_day_is_due(
        string $now,
        ?string $endAt,
        string $timezone,
        bool $expected,
    ): void {
        Date::setTestNow($now);

        $booking = new Booking([
            'end_at' => $endAt,
            'timezone' => $timezone,
        ]);

        $this->assertSame($expected, $this->logbook->sessionDayIsDue($booking));
    }

    /**
     * @return array<string, array{string, ?string, string, bool}>
     */
    public static function sessionDayCases(): array
    {
        return [
            'null end' => ['2026-11-10 12:00:00', null, 'UTC', false],
            'same calendar day' => ['2026-11-10 12:00:00', '2026-11-10 18:00:00', 'UTC', true],
            'previous day' => ['2026-11-10 12:00:00', '2026-11-09 18:00:00', 'UTC', true],
            'future day' => ['2026-11-10 12:00:00', '2026-11-11 09:00:00', 'UTC', false],
            // 02:00 UTC on the 11th is still the 10th evening in New York.
            'due while still previous evening in timezone' => [
                '2026-11-11 02:00:00',
                '2026-11-10 20:00:00',
                'America/New_York',
                true,
            ],
            // Session ends after midnight local while "now" is still the previous UTC morning.
            'not due until local session day' => [
                '2026-11-10 12:00:00',
                '2026-11-11 18:00:00',
                'Europe/London',
                false,
            ],
        ];
    }

    public function test_add_form_state_prefers_debrief_then_suggested_hours(): void
    {
        $withDebrief = new Booking([
            'start_at' => '2026-11-01 10:00:00',
            'end_at' => '2026-11-01 12:00:00',
            'timezone' => 'UTC',
        ]);
        $withDebrief->setRelation('debrief', new BookingDebrief([
            'hours' => 3.5,
            'participant_count' => 12,
            'weather' => WeatherCondition::Cloudy,
            'notes' => 'Lead debrief notes',
        ]));

        $state = $this->logbook->addFormState($withDebrief);

        $this->assertEqualsWithDelta(3.5, (float) $state['hours'], 0.001);
        $this->assertSame(12, $state['participant_count']);
        $this->assertSame('Cloudy', $state['weather']);
        $this->assertArrayIsIdenticalToArrayOnlyConsideringListOfKeys(['notes' => null], $state, ['notes']);
        $this->assertSame('Instructor', $state['role']);
        $this->assertSame('Lead debrief notes', $state['debrief_notes']);

        $withoutDebrief = new Booking([
            'start_at' => '2026-11-01 10:00:00',
            'end_at' => '2026-11-01 12:00:00',
            'timezone' => 'UTC',
        ]);
        $withoutDebrief->setRelation('debrief', null);

        $state = $this->logbook->addFormState($withoutDebrief);

        $this->assertEqualsWithDelta(2.0, (float) $state['hours'], 0.001);
        $this->assertSame('Instructor', $state['role']);
        $this->assertNull($state['participant_count']);
        $this->assertNull($state['weather']);
        $this->assertArrayIsIdenticalToArrayOnlyConsideringListOfKeys(['notes' => null], $state, ['notes']);
        $this->assertNull($state['debrief_notes']);
    }

    public function test_export_headers_and_row_shape(): void
    {
        $this->assertSame([
            __('Date'),
            __('Time'),
            __('Hours'),
            __('Activity'),
            __('Venue'),
            __('Role'),
            __('Participants'),
            __('Weather'),
            __('Notes'),
        ], $this->logbook->exportHeaders());

        $entry = new LogbookEntry([
            'occurred_on' => '2026-11-01',
            'start_time' => '10:00:00',
            'timezone' => 'UTC',
            'activity_label' => 'Climbing',
            'venue_name' => 'Fox Hall',
            'role' => null,
            'hours' => 2.25,
            'participant_count' => 5,
            'weather' => 'Dry',
            'notes' => 'Permit evidence',
        ]);
        $entry->setRelation('booking', null);

        $row = $this->logbook->exportRow($entry);

        $this->assertSame('2.25', $row[2]);
        $this->assertSame('Climbing', $row[3]);
        $this->assertSame('Fox Hall', $row[4]);
        $this->assertNull($row[5]);
        $this->assertSame('5', $row[6]);
        $this->assertSame('Dry', $row[7]);
        $this->assertSame('Permit evidence', $row[8]);
    }

    public function test_export_row_prefers_booking_activity_and_venue(): void
    {
        $booking = new Booking([
            'activity_label' => 'Team Climbing',
            'start_at' => '2026-11-01 10:00:00',
            'timezone' => 'UTC',
        ]);
        $booking->setRelation('venue', new Venue(['name' => 'Fox Coverts']));
        $booking->setRelation('activity', null);

        $entry = new LogbookEntry([
            'activity_label' => 'Stale label',
            'venue_name' => 'Stale venue',
            'hours' => 1,
        ]);
        $entry->setRelation('booking', $booking);

        $row = $this->logbook->exportRow($entry);

        $this->assertSame('Team Climbing', $row[3]);
        $this->assertSame('Fox Coverts', $row[4]);
    }
}
