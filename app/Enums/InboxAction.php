<?php

declare(strict_types=1);

namespace App\Enums;

enum InboxAction: string
{
    case BookingRespond = 'booking_respond';
    case TaskRespond = 'task_respond';
}
