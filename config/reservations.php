<?php

/*
|--------------------------------------------------------------------------
| Reservations
|--------------------------------------------------------------------------
|
| Business rules of the product owner, not environment settings: they live
| here (and not in .env) so that a change goes through review. The days of
| a reservation are per project (projects.reservation_days).
|
*/

return [

    'extensions' => [
        /* Days an administrator may add in one extension. */
        'max_days' => 8,

        /* Extensions a reservation may have in total. */
        'max_count' => 2,
    ],

];
