<?php

namespace App\Http\Controllers\Mobile;

use App\Actions\ConfirmAttendanceAction;
use App\Enums\WeatherCondition;
use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\EquipmentSet;
use App\Models\EquipmentSetGroup;
use App\Models\User;
use App\Support\Avatars;
use App\Support\BookingActionAvailability;
use App\Support\BookingDebriefEquipment;
use App\Support\BookingRollcall;
use App\Support\Mobile\SelectOption;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class BookingDebriefController extends Controller
{
    public function __invoke(Request $request, Booking $booking): View
    {
        $user = $request->user();

        abort_unless(
            $user instanceof User
                && $user->can('view', $booking)
                && BookingActionAvailability::completeDebrief($booking, $user),
            403,
        );

        $addablePeople = BookingRollcall::addablePeople($booking);
        $oldMarks = old('marks', []);
        $rollcallState = BookingRollcall::state($booking, is_array($oldMarks) ? $oldMarks : [], $addablePeople);
        $listedIds = collect([...$rollcallState['needs_confirming'], ...$rollcallState['confirmed']])
            ->pluck('user_id')
            ->all();
        $addableOptions = $addablePeople
            ->reject(fn (User $person): bool => in_array((string) $person->getKey(), $listedIds, true))
            ->map(fn (User $person): SelectOption => new SelectOption(
                value: (string) $person->getKey(),
                label: $person->name,
                group: $booking->attendees->contains(fn (User $attendee): bool => $attendee->is($person))
                    ? __('Already on booking')
                    : __('Team members'),
                avatarUrl: Avatars::userUrl($person, 64),
            ))
            ->values()
            ->all();
        $equipmentGroups = BookingDebriefEquipment::eligibleFor($booking)
            ->groupBy(fn (EquipmentSet $set): string => (string) $set->equipment_set_group_id)
            ->map(function ($sets): array {
                /** @var EquipmentSet $first */
                $first = $sets->first();

                return [
                    'label' => $first->equipmentSetGroup->label ?? EquipmentSetGroup::DEFAULT_LABEL,
                    'sets' => $sets,
                ];
            })
            ->values();

        return view('mobile.booking-debrief', [
            'title' => __('Complete debrief'),
            'tab' => 'bookings',
            'backUrl' => route('mobile.booking', $booking),
            'booking' => $booking,
            'rollcallState' => $rollcallState,
            'addableOptions' => $addableOptions,
            'markOptions' => [
                new SelectOption(ConfirmAttendanceAction::MARK_SKIP, __('Not marked')),
                new SelectOption(ConfirmAttendanceAction::MARK_CONFIRM, __('Attended')),
                new SelectOption(ConfirmAttendanceAction::MARK_DECLINE, __('Did not attend')),
            ],
            'weatherOptions' => array_map(
                fn (WeatherCondition $condition): SelectOption => SelectOption::fromEnum($condition),
                WeatherCondition::cases(),
            ),
            'equipmentGroups' => $equipmentGroups,
        ]);
    }
}
