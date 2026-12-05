<?php

namespace App\Enums;

enum InboxAction: string
{
    case BookingRespond = 'booking_respond';
    case TaskRespond = 'task_respond';
}
