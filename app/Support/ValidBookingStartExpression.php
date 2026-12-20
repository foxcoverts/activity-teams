<?php

namespace App\Support;

use App\Enums\BookingStartProblem;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class ValidBookingStartExpression implements ValidationRule
{
    public function __construct(private readonly string $timezone) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $problem = BookingStartExpression::problem(is_string($value) ? $value : '', $this->timezone);

        if (! $problem instanceof BookingStartProblem) {
            return;
        }

        $fail(match ($problem) {
            BookingStartProblem::Blank => __('Enter when new bookings should start, for example “next Saturday 10:00”.'),
            BookingStartProblem::TooLong => __('Use :max characters or fewer.', ['max' => BookingStartExpression::MAX_LENGTH]),
            BookingStartProblem::Malformed => __('We could not understand that. Use something like “next Saturday 10:00”.'),
            BookingStartProblem::NotInFuture => __('That would sometimes give a start in the past. Use something like “next Saturday 10:00”.'),
            BookingStartProblem::TooFarAhead => __('That can give a start more than a year ahead. Use something like “next Saturday 10:00”.'),
        });
    }
}
