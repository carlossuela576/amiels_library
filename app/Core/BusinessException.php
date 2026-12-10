<?php
declare(strict_types=1);

namespace App\Core;

use RuntimeException;

/** A rule violation that should be shown to the user as a friendly message. */
final class BusinessException extends RuntimeException
{
}
