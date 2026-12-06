<?php

namespace App\Enums;

/**
 * Where a project's video comes from. A YouTube/Vimeo link is recommended:
 * it takes no space on the server.
 */
enum VideoSource: string
{
    case None = 'none';
    case Link = 'link';
    case Upload = 'upload';
}
