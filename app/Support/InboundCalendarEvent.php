<?php

namespace App\Support;

use App\Models\Booking;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Date;
use Sabre\VObject\Component\VEvent;
use Sabre\VObject\Node;

class InboundCalendarEvent
{
    use Concerns\ReadsVObjectProperties;

    /**
     * @param  VEvent&iterable<Node>  $vevent
     */
    public function __construct(protected VEvent $vevent) {}

    public function uid(): string
    {
        return $this->stringProperty($this->vevent, 'UID') ?? '';
    }

    public function booking(): ?Booking
    {
        return Booking::findByUid($this->uid());
    }

    public function sequence(): ?int
    {
        $sequence = $this->stringProperty($this->vevent, 'SEQUENCE');

        return $sequence !== null ? (int) $sequence : null;
    }

    public function sentAt(): ?Carbon
    {
        $dtstamp = $this->stringProperty($this->vevent, 'DTSTAMP');

        return $dtstamp !== null ? Date::parse($dtstamp) : null;
    }

    /**
     * @return Collection<int, InboundCalendarAttendee>
     */
    public function attendees(): Collection
    {
        $attendees = [];

        foreach ($this->vevent->select('ATTENDEE') as $vattendee) {
            $attendees[] = new InboundCalendarAttendee($vattendee);
        }

        return collect($attendees);
    }

    public function comment(): ?string
    {
        return $this->trimmedProperty($this->vevent, 'COMMENT');
    }
}
