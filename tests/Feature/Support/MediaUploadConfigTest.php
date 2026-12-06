<?php

use App\Providers\AppServiceProvider;
use App\Support\UploadLimit;

it('limits Livewire temporary uploads to the largest media file the server takes', function (string $uploadMax, string $postMax, int $expected) {
    app()->instance(UploadLimit::class, new UploadLimit($uploadMax, $postMax));
    config([
        'media.photos.max_kilobytes' => 10240,
        'media.video.max_kilobytes' => 51200,
        'media.video.max_upload_minutes' => 15,
    ]);

    (new AppServiceProvider(app()))->boot();

    expect(config('livewire.temporary_file_upload.rules'))->toBe(['required', 'file', 'max:'.$expected])
        ->and(config('livewire.temporary_file_upload.max_upload_time'))->toBe(15);
})->with([
    'server takes the video maximum' => ['64M', '128M', 51200],
    'server takes less than the video maximum' => ['8M', '64M', 8192],
]);
