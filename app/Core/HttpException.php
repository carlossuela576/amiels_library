<?php
declare(strict_types=1);

namespace App\Core;

use RuntimeException;

final class HttpException extends RuntimeException
{
    public function __construct(public readonly int $status, string $message = '')
    {
        parent::__construct($message ?: match ($status) {
            403 => 'You do not have permission to access this page.',
            404 => 'The page you requested could not be found.',
            405 => 'Method not allowed.',
            419 => 'Your session has expired or the form is invalid. Please try again.',
            429 => 'Too many requests. Please wait and try again.',
            default => 'An error occurred.',
        }, $status);
    }
}
