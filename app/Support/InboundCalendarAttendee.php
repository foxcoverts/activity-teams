<?php

namespace App\Support;

use App\Enums\BookingAttendeeStatus;
use App\Enums\TaskAttendeeStatus;
use App\Models\User;
use Sabre\VObject\Node;
use Sabre\VObject\Property;

class InboundCalendarAttendee
{
    use Concerns\ReadsVObjectProperties;

    /**
     * @param  Property&iterable<Node>  $vattendee
     */
    public function __construct(protected Property $vattendee) {}

    public function email(): string
    {
        return strtolower(str_replace('mailto:', '', (string) $this->vattendee->getValue()));
    }

    public function user(): ?User
    {
        return User::query()->where('email', $this->email())->first();
    }

    public function status(): ?BookingAttendeeStatus
    {
        return BookingAttendeeStatus::tryFromPartstat(
            $this->parameterValue($this->vattendee, 'PARTSTAT') ?? ''
        );
    }

    public function taskStatus(): ?TaskAttendeeStatus
    {
        return TaskAttendeeStatus::tryFromPartstat(
            $this->parameterValue($this->vattendee, 'PARTSTAT') ?? ''
        );
    }

    public function responseComment(): ?string
    {
        $value = $this->parameterValue($this->vattendee, 'X-RESPONSE-COMMENT');

        if ($value === null) {
            return null;
        }

        $value = str_replace(['\;', '\,', '\\n', '\\N'], [';', ',', "\n", "\n"], $value);
        $value = trim($value);

        return $value === '' ? null : $value;
    }
}
