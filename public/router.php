<?php
declare(strict_types=1);

/**
 * Router for PHP's built-in server:  php -S localhost:8000 -t public public/router.php
 * Serves existing static files directly; everything else goes to index.php.
 */
$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$file = __DIR__ . $path;
if ($path !== '/' && is_file($file) && !str_ends_with($file, '.php')) {
    return false;
}
require __DIR__ . '/index.php';
