<?php

/*
|--------------------------------------------------------------------------
| Visit requests ("Agende su visita")
|--------------------------------------------------------------------------
|
| Spam protection without third-party services: a hidden field, a minimum
| time to fill the form and a limit per visitor. The limit's key is a hash
| of the IP (never the IP itself: the cache may be the database), and the
| IP is never stored with the request.
|
| Retention: a request is deleted when it has not moved (status, note,
| assignment, a repeated request) for retention_months; leads:purge runs
| daily. The privacy policy must say so.
|
*/

return [

    'min_seconds_to_submit' => 3,

    'limits' => [
        'per_10_minutes' => 3,
        'per_day' => 10,
    ],

    // The same mobile for the same project within these hours adds to the
    // existing request instead of creating another.
    'repeat_window_hours' => 24,

    'retention_months' => 24,

];
