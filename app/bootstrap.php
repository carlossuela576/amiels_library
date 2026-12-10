<?php
declare(strict_types=1);

/**
 * Application bootstrap — shared by the web front controller, CLI scripts and tests.
 */

define('BASE_PATH', dirname(__DIR__));
define('APP_PATH', BASE_PATH . '/app');
define('STORAGE_PATH', BASE_PATH . '/storage');
define('PUBLIC_PATH', BASE_PATH . '/public');

if (PHP_VERSION_ID < 80200) {
    fwrite(STDERR ?: fopen('php://stderr', 'w'), "PHP 8.2 or newer is required.\n");
    exit(1);
}

spl_autoload_register(static function (string $class): void {
    if (str_starts_with($class, 'App\\')) {
        $file = APP_PATH . '/' . str_replace('\\', '/', substr($class, 4)) . '.php';
        if (is_file($file)) {
            require $file;
        }
    }
});

require APP_PATH . '/helpers.php';

App\Core\Env::load(BASE_PATH . '/.env');
App\Core\Config::load(require BASE_PATH . '/config/app.php');

date_default_timezone_set((string) App\Core\Config::get('app.timezone', 'Asia/Manila'));
mb_internal_encoding('UTF-8');

$debug = (bool) App\Core\Config::get('app.debug', false);
error_reporting(E_ALL);
ini_set('display_errors', $debug ? '1' : '0');
ini_set('log_errors', '1');
ini_set('error_log', STORAGE_PATH . '/logs/php-error.log');

set_error_handler(static function (int $severity, string $message, string $file, int $line): bool {
    if (!(error_reporting() & $severity)) {
        return false;
    }
    throw new ErrorException($message, 0, $severity, $file, $line);
});
