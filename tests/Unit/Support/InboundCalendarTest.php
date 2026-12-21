<?php

declare(strict_types=1);

namespace Tests\Unit\Support;

use App\Support\InboundCalendar;
use PHPUnit\Framework\TestCase;

final class InboundCalendarTest extends TestCase
{
    public function test_attendee_response_comments_are_read_from_calendar_parameters(): void
    {
        $calendar = InboundCalendar::loadData(<<<'ICS'
            BEGIN:VCALENDAR
            METHOD:REPLY
            BEGIN:VEVENT
            UID:booking-example@example.test
            ATTENDEE;PARTSTAT=ACCEPTED;X-RESPONSE-COMMENT="Yes\, thanks!":mailto:member@example.test
            END:VEVENT
            END:VCALENDAR
            ICS);

        $attendee = $calendar->events()->sole()->attendees()->sole();

        $this->assertSame('Yes, thanks!', $attendee->responseComment());
    }

    public function test_an_event_without_a_uid_has_an_empty_identifier(): void
    {
        $calendar = InboundCalendar::loadData(<<<'ICS'
            BEGIN:VCALENDAR
            METHOD:REPLY
            BEGIN:VEVENT
            SEQUENCE:0
            END:VEVENT
            END:VCALENDAR
            ICS);

        $this->assertSame('', $calendar->events()->sole()->uid());
    }
}
