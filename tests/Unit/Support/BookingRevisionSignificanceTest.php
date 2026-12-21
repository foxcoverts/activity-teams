<?php

declare(strict_types=1);

namespace Tests\Unit\Support;

use App\Support\BookingRevisionSignificance;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class BookingRevisionSignificanceTest extends TestCase
{
    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function attributes(array $overrides = []): array
    {
        return array_merge([
            'activity_id' => 'act-climbing',
            'audience_id' => 'aud-youth',
            'activity_label' => 'Maintenance',
            'start_at' => '2026-12-01 09:00:00',
            'end_at' => '2026-12-01 11:00:00',
            'venue_id' => 'ven-1',
            'status' => 'tentative',
            'timezone' => 'Europe/London',
            'group_name' => null,
            'notes' => null,
            'lead_instructor_id' => null,
        ], $overrides);
    }

    /**
     * @param  array<string, mixed>  $previous
     * @param  array<string, mixed>  $current
     * @param  array{activity: ?string, audience: ?string}  $previousNames
     * @param  array{activity: ?string, audience: ?string}  $currentNames
     */
    private function significance(
        array $previous,
        array $current,
        array $previousNames = ['activity' => 'Climbing', 'audience' => 'Youth'],
        array $currentNames = ['activity' => 'Climbing', 'audience' => 'Youth'],
        bool $privateVenueChanged = false,
    ): BookingRevisionSignificance {
        return new BookingRevisionSignificance(
            $previous,
            $current,
            $previousNames,
            $currentNames,
            $privateVenueChanged,
        );
    }

    public function test_same_label_activity_remap_is_quiet(): void
    {
        $previous = $this->attributes();
        $current = $this->attributes(['activity_id' => 'act-combined']);

        $revision = $this->significance(
            $previous,
            $current,
            ['activity' => 'Climbing', 'audience' => 'Youth'],
            ['activity' => 'Climbing & Abseiling', 'audience' => 'Youth'],
        );

        $this->assertFalse($revision->affectsCalendar());
        $this->assertFalse($revision->affectsAttendees());
    }

    public function test_audience_remap_under_group_name_is_quiet(): void
    {
        $previous = $this->attributes(['group_name' => '1st Anywhere']);
        $current = $this->attributes([
            'group_name' => '1st Anywhere',
            'audience_id' => 'aud-adults',
        ]);

        $revision = $this->significance(
            $previous,
            $current,
            ['activity' => 'Climbing', 'audience' => 'Youth'],
            ['activity' => 'Climbing', 'audience' => 'Adults'],
        );

        $this->assertFalse($revision->affectsCalendar());
        $this->assertFalse($revision->affectsAttendees());
    }

    public function test_activity_remap_without_label_notifies_when_catalog_name_changes(): void
    {
        $previous = $this->attributes(['activity_label' => null]);
        $current = $this->attributes([
            'activity_label' => null,
            'activity_id' => 'act-kayaking',
        ]);

        $revision = $this->significance(
            $previous,
            $current,
            ['activity' => 'Climbing', 'audience' => 'Youth'],
            ['activity' => 'Kayaking', 'audience' => 'Youth'],
        );

        $this->assertTrue($revision->affectsCalendar());
        $this->assertTrue($revision->affectsAttendees());
    }

    public function test_audience_change_without_group_notifies(): void
    {
        $revision = $this->significance(
            $this->attributes(['activity_label' => null]),
            $this->attributes(['activity_label' => null, 'audience_id' => 'aud-adults']),
            ['activity' => 'Climbing', 'audience' => 'Youth'],
            ['activity' => 'Climbing', 'audience' => 'Adults'],
        );

        $this->assertTrue($revision->affectsCalendar());
        $this->assertTrue($revision->affectsAttendees());
    }

    public function test_activity_label_change_notifies(): void
    {
        $revision = $this->significance(
            $this->attributes(['activity_label' => 'Maintenance']),
            $this->attributes(['activity_label' => 'Tower checks']),
        );

        $this->assertTrue($revision->affectsCalendar());
        $this->assertTrue($revision->affectsAttendees());
    }

    /**
     * @return \Iterator<string, array{array<string, mixed>}>
     */
    public static function calendarAttributeChanges(): \Iterator
    {
        yield 'start' => [['start_at' => '2026-12-02 09:00:00']];
        yield 'end' => [['end_at' => '2026-12-01 12:00:00']];
        yield 'venue' => [['venue_id' => 'ven-2']];
        yield 'status' => [['status' => 'confirmed']];
        yield 'timezone' => [['timezone' => 'Europe/Paris']];
        yield 'group' => [['group_name' => '1st Anywhere']];
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    #[DataProvider('calendarAttributeChanges')]
    public function test_calendar_attribute_changes_affect_calendar(array $overrides): void
    {
        $revision = $this->significance(
            $this->attributes(),
            $this->attributes($overrides),
        );

        $this->assertTrue($revision->affectsCalendar());
        $this->assertTrue($revision->affectsAttendees());
    }

    public function test_notes_notify_without_calendar(): void
    {
        $revision = $this->significance(
            $this->attributes(['notes' => null]),
            $this->attributes(['notes' => 'Bring helmets']),
        );

        $this->assertFalse($revision->affectsCalendar());
        $this->assertTrue($revision->affectsAttendees());
    }

    public function test_lead_instructor_notifies_without_calendar(): void
    {
        $revision = $this->significance(
            $this->attributes(['lead_instructor_id' => null]),
            $this->attributes(['lead_instructor_id' => 'user-1']),
        );

        $this->assertFalse($revision->affectsCalendar());
        $this->assertTrue($revision->affectsAttendees());
    }

    public function test_private_venue_change_affects_calendar(): void
    {
        $revision = $this->significance(
            $this->attributes(),
            $this->attributes(),
            privateVenueChanged: true,
        );

        $this->assertTrue($revision->affectsCalendar());
        $this->assertTrue($revision->affectsAttendees());
    }

    public function test_unchanged_attributes_are_quiet(): void
    {
        $attrs = $this->attributes();
        $revision = $this->significance($attrs, $attrs);

        $this->assertFalse($revision->affectsCalendar());
        $this->assertFalse($revision->affectsAttendees());
    }
}
