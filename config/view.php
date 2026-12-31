<?php

use App\Support\CompiledViewPath;

/*
|--------------------------------------------------------------------------
| Views
|--------------------------------------------------------------------------
|
| The framework's defaults, except where compiled views go in an
| installation from a release package: inside the release, never in the
| storage every release shares (see App\Support\CompiledViewPath).
|
*/

return [

    'paths' => [
        resource_path('views'),
    ],

    'compiled' => env('VIEW_COMPILED_PATH', CompiledViewPath::for(base_path(), storage_path())),

];
