<?php

declare(strict_types=1);

namespace App\Enums;

enum BookingStartProblem: string
{
    case Blank = 'blank';
    case TooLong = 'too_long';
    case Malformed = 'malformed';
    case NotInFuture = 'not_in_future';
    case TooFarAhead = 'too_far_ahead';
}
