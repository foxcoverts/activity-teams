<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Auto-switch Filament → /m on phones
    |--------------------------------------------------------------------------
    |
    | When true, mapped Filament URLs redirect to their /m equivalents unless
    | the member chose View full site (sticky). Keep off until the member-phone
    | MVP slices pass; the equivalence map still works for outbound rewrites.
    |
    */

    'auto_switch' => (bool) env('MOBILE_AUTO_SWITCH', false),

];
