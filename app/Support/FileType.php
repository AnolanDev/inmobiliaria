<?php

namespace App\Support;

use finfo;

/**
 * A file's real type, read from its content with fileinfo: never trust the
 * extension or the type the browser declares.
 */
final class FileType
{
    public static function detect(string $path): string
    {
        $type = (new finfo(FILEINFO_MIME_TYPE))->file($path);

        return is_string($type) ? $type : 'application/octet-stream';
    }
}
