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
| Budgets of the catalog filter and of the home search ("presupuesto" in
| the URL), whole COP. Unlike the size ranges, each "up to" is cumulative:
| it takes every unit priced at its "to" or less (whoever has 100 million
| also sees the 50 million lots). Only the last one, "more than", goes
| from its "from" up, without it: a unit priced exactly at its "from"
| falls in the "up to" with that same value. A project matches when one unit for sale is within
| the budget (and also within type and size). See App\Support\BudgetRange.
|
*/

return [

    'lot_sizes' => [
        ['from' => null, 'to' => 300],
        ['from' => 300, 'to' => 600],
        ['from' => 600, 'to' => 1000],
        ['from' => 1000, 'to' => null],
    ],

    'budgets' => [
        ['from' => null, 'to' => 60_000_000],
        ['from' => null, 'to' => 100_000_000],
        ['from' => null, 'to' => 150_000_000],
        ['from' => null, 'to' => 250_000_000],
        ['from' => 250_000_000, 'to' => null],
    ],

];
