<?php

declare(strict_types=1);

namespace App\Http\Requests\Mobile;

use App\Enums\BookingAttendeeResponse;
use App\Models\Booking;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RespondToBookingRequest extends FormRequest
{
    public function authorize(): bool
    {
        $booking = $this->route('booking');
        $user = $this->user();

        return $user !== null
            && $booking instanceof Booking
            && $user->can('respond', [$booking, $user]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'response' => ['required', Rule::enum(BookingAttendeeResponse::class)],
            'confirmed' => ['sometimes', 'boolean'],
        ];
    }
}
