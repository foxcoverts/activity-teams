<?php

declare(strict_types=1);

namespace App\Http\Requests\Mobile;

use App\Actions\ConfirmAttendanceAction;
use App\Enums\WeatherCondition;
use App\Models\Booking;
use App\Models\EquipmentSet;
use App\Models\User;
use App\Support\BookingActionAvailability;
use App\Support\BookingDebriefEquipment;
use App\Support\BookingRollcall;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AddBookingDebriefAttendeeRequest extends FormRequest
{
    public function authorize(): bool
    {
        $booking = $this->route('booking');
        $user = $this->user();

        return $booking instanceof Booking
            && $user instanceof User
            && $user->can('view', $booking)
            && BookingActionAvailability::completeDebrief($booking, $user);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $booking = $this->route('booking');
        $eligibleEquipmentSetIds = $booking instanceof Booking
            ? BookingDebriefEquipment::eligibleFor($booking)
                ->map(fn (EquipmentSet $set): string => (string) $set->getKey())
                ->all()
            : [];

        return [
            'add_user_id' => ['required', 'string', Rule::in($this->addableUserIds($booking))],
            'hours' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:999'],
            'participant_count' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:9999'],
            'weather' => ['sometimes', 'nullable', Rule::enum(WeatherCondition::class)],
            'notes' => ['sometimes', 'nullable', 'string', 'max:255'],
            'equipment_set_ids' => ['sometimes', 'array'],
            'equipment_set_ids.*' => ['string', 'distinct', Rule::in($eligibleEquipmentSetIds)],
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
    private function addableUserIds(mixed $booking): array
    {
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
