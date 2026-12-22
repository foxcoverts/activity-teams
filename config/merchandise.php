<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Standard VAT rate
    |--------------------------------------------------------------------------
    |
    | Applied to member order lines whose catalogue item (snapshotted on the
    | line) has prices marked as plus VAT. Stored as a decimal fraction
    | (0.20 = 20%). Change this value in one place to update all calculations
    | and labels that quote the rate.
    |
    */

    'vat_rate' => 0.20,

];
