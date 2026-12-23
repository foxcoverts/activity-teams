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

    /*
    |--------------------------------------------------------------------------
    | Installed app name
    |--------------------------------------------------------------------------
    |
    | Names in the web app manifest. The short name sits under the home screen
    | icon, so keep it to about 12 characters. Installed apps pick up a change
    | the next time the browser refreshes the manifest.
    |
    */

    'app_name' => env('MOBILE_APP_NAME', 'Activity Teams'),

    'app_short_name' => env('MOBILE_APP_SHORT_NAME', 'Activities'),

];
