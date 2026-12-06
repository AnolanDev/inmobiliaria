<?php

use App\Support\UploadLimit;

it('takes the smallest of the product limit and the PHP limits', function (string $uploadMax, string $postMax, int $allowed, int $expected) {
    expect((new UploadLimit($uploadMax, $postMax))->kilobytes($allowed))->toBe($expected);
})->with([
    'product limit is lowest' => ['64M', '128M', 10240, 10240],
    'upload_max_filesize is lowest' => ['2M', '8M', 10240, 2048],
    'post_max_size is lowest, minus room for the request' => ['64M', '8M', 51200, 8128],
    'gigabytes' => ['1G', '2G', 51200, 51200],
    'kilobytes' => ['512K', '8M', 10240, 512],
    'plain bytes' => ['1048576', '8M', 10240, 1024],
    'lowercase unit' => ['2m', '8m', 10240, 2048],
]);

it('treats 0, empty or unreadable PHP limits as no limit', function (string $value) {
    expect((new UploadLimit($value, $value))->kilobytes(10240))->toBe(10240);
})->with(['0', '', 'ilimitado']);

it('labels sizes in megabytes, Colombian style', function (int $kilobytes, string $label) {
    expect(UploadLimit::label($kilobytes))->toBe($label);
})->with([
    [10240, '10 MB'],
    [1536, '1,5 MB'],
    [8128, '7,9 MB'],
]);
