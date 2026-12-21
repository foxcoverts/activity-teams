<?php

namespace App\Support;

use App\Models\Task;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Date;
use Sabre\VObject\Component\VTodo;
use Sabre\VObject\Node;

class InboundCalendarTodo
{
    use Concerns\ReadsVObjectProperties;

    /**
     * @param  VTodo&iterable<Node>  $vtodo
     */
    public function __construct(protected VTodo $vtodo) {}

    public function uid(): string
    {
        return $this->stringProperty($this->vtodo, 'UID') ?? '';
    }

    public function task(): ?Task
    {
        return Task::findByUid($this->uid());
    }

    public function sequence(): ?int
    {
        $sequence = $this->stringProperty($this->vtodo, 'SEQUENCE');

        return $sequence !== null ? (int) $sequence : null;
    }

    public function sentAt(): ?Carbon
    {
        $dtstamp = $this->stringProperty($this->vtodo, 'DTSTAMP');

        return $dtstamp !== null ? Date::parse($dtstamp) : null;
    }

    /**
     * @return Collection<int, InboundCalendarAttendee>
     */
    public function attendees(): Collection
    {
        $attendees = [];

        foreach ($this->vtodo->select('ATTENDEE') as $vattendee) {
            $attendees[] = new InboundCalendarAttendee($vattendee);
        }

        return collect($attendees);
    }

    public function comment(): ?string
    {
        return $this->trimmedProperty($this->vtodo, 'COMMENT');
    }
}
