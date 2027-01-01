<?php

namespace App\Http\Controllers\Mobile;

use App\Actions\RespondToBookingAction;
use App\Enums\BookingAttendeeResponse;
use App\Enums\BookingAttendeeStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Mobile\RespondToBookingRequest;
use App\Models\Booking;
use App\Support\BookingActionAvailability;
use App\Support\LeadAttendanceWarning;
use Illuminate\Http\RedirectResponse;
use InvalidArgumentException;

class RespondToBookingController extends Controller
{
    public function __invoke(RespondToBookingRequest $request, Booking $booking): RedirectResponse
    {
        $user = $request->user();
        $response = BookingAttendeeResponse::from($request->validated('response'));

        if (! BookingActionAvailability::respond($booking, $user)) {
            return to_route('mobile.booking', $booking)
                ->withErrors(['response' => __('You cannot change attendance on this booking.')]);
        }

        $needsLeadConfirmation = $booking->isLead($user)
            && $response->toStatus() !== BookingAttendeeStatus::Accepted;

        if ($needsLeadConfirmation && ! $request->boolean('confirmed')) {
            return to_route('mobile.booking', $booking)
                ->with('mobile_respond_confirm', $response->value)
                ->with('mobile_respond_confirm_message', LeadAttendanceWarning::message($booking, $response->toStatus()));
        }

        try {
            (new RespondToBookingAction($booking))(
                $user,
                $response->toStatus(),
                via: 'mobile',
            );
        } catch (InvalidArgumentException $invalidArgumentException) {
            return to_route('mobile.booking', $booking)
                ->withErrors(['response' => $invalidArgumentException->getMessage()]);
        }

        return to_route('mobile.booking', $booking)
            ->with('status', __('Attendance updated'));
    }
}
