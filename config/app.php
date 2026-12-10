<?php
declare(strict_types=1);

use App\Core\Env;

return [
    'app' => [
        'name'      => Env::get('APP_NAME', "Amiel's Library"),
        'env'       => Env::get('APP_ENV', 'production'),
        'debug'     => Env::bool('APP_DEBUG', false),
        'url'       => rtrim((string) Env::get('APP_URL', 'http://localhost:8000'), '/'),
        'timezone'  => Env::get('APP_TIMEZONE', 'Asia/Manila'),
        'key'       => Env::get('APP_KEY', ''),
    ],
    'db' => [
        'host'     => Env::get('DB_HOST', '127.0.0.1'),
        'port'     => (int) Env::get('DB_PORT', '3306'),
        'database' => Env::get('DB_DATABASE', 'amiels_library'),
        'username' => Env::get('DB_USERNAME', 'root'),
        'password' => Env::get('DB_PASSWORD', ''),
        'charset'  => 'utf8mb4',
    ],
    'session' => [
        'name'            => Env::get('SESSION_NAME', 'amiels_lms'),
        'idle_minutes'    => (int) Env::get('SESSION_IDLE_MINUTES', '60'),
        'absolute_hours'  => (int) Env::get('SESSION_ABSOLUTE_HOURS', '12'),
        'secure_cookie'   => Env::bool('SESSION_SECURE_COOKIE', false),
        'remember_days'   => (int) Env::get('REMEMBER_DAYS', '30'),
    ],
    'mail' => [
        'driver'     => Env::get('MAIL_DRIVER', 'log'),     // log | smtp
        'host'       => Env::get('MAIL_HOST', ''),
        'port'       => (int) Env::get('MAIL_PORT', '587'),
        'encryption' => Env::get('MAIL_ENCRYPTION', 'tls'),  // tls | ssl | none
        'username'   => Env::get('MAIL_USERNAME', ''),
        'password'   => Env::get('MAIL_PASSWORD', ''),
        'from'       => Env::get('MAIL_FROM_ADDRESS', 'no-reply@library.local'),
        'from_name'  => Env::get('MAIL_FROM_NAME', "Amiel's Library"),
    ],
    'security' => [
        'login_max_attempts'    => (int) Env::get('LOGIN_MAX_ATTEMPTS', '5'),
        'login_lockout_minutes' => (int) Env::get('LOGIN_LOCKOUT_MINUTES', '15'),
        'upload_max_kb'         => (int) Env::get('UPLOAD_MAX_KB', '2048'),
    ],
];
