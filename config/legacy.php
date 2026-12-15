<?php

/*
|--------------------------------------------------------------------------
| The previous website (E7-2)
|--------------------------------------------------------------------------
|
| Read once by `php artisan legacy:import`, then removed with the previous
| website (after E8c). Its database is the "legacy" connection
| (config/database.php). Its files are only ever read: the importer never
| writes or deletes in these folders.
|
*/

return [
    // The previous website's public storage folder, on the same hosting account.
    'storage_path' => env('LEGACY_STORAGE_PATH'),

    // Optional: a file here with the same relative path replaces the original
    // (videos compressed by the product owner, without touching the original).
    'video_overrides_path' => env('LEGACY_VIDEO_OVERRIDES_PATH'),
];
