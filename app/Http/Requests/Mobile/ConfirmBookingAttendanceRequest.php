<?php

declare(strict_types=1);

namespace App\Http\Requests\Mobile;

use App\Actions\ConfirmAttendanceAction;
use App\Models\Booking;
use App\Models\User;
use App\Support\BookingActionAvailability;
use App\Support\BookingRollcall;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\RequiredIf;

class ConfirmBookingAttendanceRequest extends FormRequest
{
    public function authorize(): bool
    {
        $booking = $this->route('booking');
        $user = $this->user();

        return $booking instanceof Booking
            && $user instanceof User
            && $user->can('view', $booking)
            && BookingActionAvailability::confirmAttendance($booking, $user);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'intent' => ['required', Rule::in(['save', 'add_attendee'])],
            'add_user_id' => [
                new RequiredIf($this->input('intent') === 'add_attendee'),
                'nullable',
                'string',
                Rule::in($this->addableUserIds()),
            ],
            'marks' => ['sometimes', 'array'],
            'marks.*' => [
                'nullable',
                Rule::in([
                    ConfirmAttendanceAction::MARK_CONFIRM,
                    ConfirmAttendanceAction::MARK_DECLINE,
                    ConfirmAttendanceAction::MARK_SKIP,
                ]),
            ],
        ];
    }

    /**
     * @return list<string>
     */
    private function addableUserIds(): array
    {
        $booking = $this->route('booking');
        $marks = $this->input('marks', []);

        if (! $booking instanceof Booking) {
            return [];
        }

        $excludedIds = is_array($marks) ? array_map(strval(...), array_keys($marks)) : [];

        return array_values(BookingRollcall::addablePeople($booking, $excludedIds)
            ->map(fn (User $person): string => (string) $person->getKey())
            ->all());
    }
}
