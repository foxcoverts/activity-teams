<?php

namespace App\Support;

use App\Enums\BookingAttendeeStatus;
use App\Enums\TaskAttendeeStatus;
use App\Models\User;
use Sabre\VObject\Property;

class InboundCalendarAttendee
{
    use Concerns\ReadsVObjectProperties;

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
        $property = $this->vattendee['X-RESPONSE-COMMENT'] ?? null;

        if (! $property instanceof Property) {
            return null;
        }

        $value = (string) $property->getValue();
        $value = str_replace(['\;', '\,', '\\n', '\\N'], [';', ',', "\n", "\n"], $value);
        $value = trim($value);

        return $value === '' ? null : $value;
    }
}
