<?php

declare(strict_types=1);

namespace App\Tours;

/**
 * Driver.js overlay click handling for in-app tours.
 */
enum TourOverlayClickBehavior: string
{
    case None = 'none';
    case Close = 'close';
    case NextStep = 'nextStep';
}
