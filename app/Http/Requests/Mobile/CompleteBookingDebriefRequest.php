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
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CompleteBookingDebriefRequest extends FormRequest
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
            'intent' => ['required', Rule::in(['save'])],
            'hours' => ['required', 'numeric', 'min:0', 'max:999'],
            'participant_count' => [
                'required',
                'integer',
                'min:0',
                'max:9999',
            ],
            'weather' => ['nullable', Rule::enum(WeatherCondition::class)],
            'notes' => ['nullable', 'string', 'max:255'],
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
}
