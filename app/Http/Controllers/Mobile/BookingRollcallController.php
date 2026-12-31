<?php

namespace App\Http\Controllers\Mobile;

use App\Actions\ConfirmAttendanceAction;
use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\User;
use App\Support\Avatars;
use App\Support\BookingActionAvailability;
use App\Support\BookingRollcall;
use App\Support\Mobile\SelectOption;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class BookingRollcallController extends Controller
{
    public function __invoke(Request $request, Booking $booking): View
    {
        $user = $request->user();

        abort_unless(
            $user instanceof User
                && $user->can('view', $booking)
                && BookingActionAvailability::confirmAttendance($booking, $user),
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

        return view('mobile.booking-rollcall', [
            'title' => __('Confirm attendees'),
            'tab' => 'bookings',
            'backUrl' => route('mobile.booking', $booking),
            'booking' => $booking,
            'rollcallState' => $rollcallState,
            'addableOptions' => $addableOptions,
            'markOptions' => $this->markOptions(),
        ]);
    }

    /**
     * @return list<SelectOption>
     */
    private function markOptions(): array
    {
        return [
            new SelectOption(ConfirmAttendanceAction::MARK_SKIP, __('Not marked')),
            new SelectOption(ConfirmAttendanceAction::MARK_CONFIRM, __('Attended')),
            new SelectOption(ConfirmAttendanceAction::MARK_DECLINE, __('Did not attend')),
        ];
    }
}
