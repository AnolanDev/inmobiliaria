<?php

namespace App\Support;

use RuntimeException;

/**
 * A photo that cannot be used. The message is translated and meant for the
 * person who uploaded it.
 */
final class InvalidPhoto extends RuntimeException {}
