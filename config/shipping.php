<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Supported Address Countries
    |--------------------------------------------------------------------------
    |
    | These countries can be used when saving an address.
    | Actual shipping availability and rates will be configured
    | separately during checkout implementation.
    |
    */

    'countries' => [

        'NG' => 'Nigeria',

        'GH' => 'Ghana',

        'GB' => 'United Kingdom',

        'US' => 'United States',

        'CA' => 'Canada',

        'ZA' => 'South Africa',

        'KE' => 'Kenya',

        'DE' => 'Germany',

        'FR' => 'France',

        'AE' => 'United Arab Emirates',

        'AU' => 'Australia',

    ],

    'default_country' => 'NG',

    'maximum_saved_addresses' => 10,

];