<?php

/*
|--------------------------------------------------------------------------
| Public catalog
|--------------------------------------------------------------------------
|
| Lot size ranges of the catalog filter and of the home search ("tamano"
| in the URL), in m², ascending. Each range takes the units above its
| "from" and up to its "to"; null leaves that side open. A project matches
| when one unit for sale is in the range (and also within the other unit
| filters: type and budget). See App\Support\LotSizeRange.
|
*/

return [

    'lot_sizes' => [
        ['from' => null, 'to' => 300],
        ['from' => 300, 'to' => 600],
        ['from' => 600, 'to' => 1000],
        ['from' => 1000, 'to' => null],
    ],

];
