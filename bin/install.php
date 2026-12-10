<?php
declare(strict_types=1);

/**
 * Installer.
 *   php bin/install.php                      interactive install (prompts for the first administrator)
 *   php bin/install.php --demo               also load demo students and transactions
 *   php bin/install.php --fresh              DROP and recreate the database first (asks for confirmation)
 *   php bin/install.php --admin-username=.. --admin-email=.. --admin-password=.. --admin-first=.. --admin-last=..  (non-interactive)
 */

if (PHP_SAPI !== 'cli') {
    exit("Run from the command line.\n");
}

$base = dirname(__DIR__);
if (!is_file("$base/.env")) {
    $env = (string) file_get_contents("$base/.env.example");
    $env = preg_replace('/^APP_KEY=.*$/m', 'APP_KEY=' . bin2hex(random_bytes(32)), $env);
    file_put_contents("$base/.env", $env);
    echo "Created .env from .env.example (edit DB_* values if needed).\n";
}

require $base . '/app/bootstrap.php';

use App\Core\Config;
use App\Core\Database;
use App\Core\Migrator;
use App\Core\Validator;
use App\Services\UserService;

$opts = getopt('', ['demo', 'fresh', 'yes', 'admin-username:', 'admin-email:', 'admin-password:', 'admin-first:', 'admin-last:']);
$cfg = Config::get('db');

foreach (['pdo_mysql', 'mbstring', 'gd', 'fileinfo', 'openssl', 'zlib'] as $ext) {
    if (!extension_loaded($ext)) {
        fwrite(STDERR, "Missing PHP extension: $ext\n");
        exit(1);
    }
}

try {
    if (isset($opts['fresh'])) {
        if (!isset($opts['yes'])) {
            echo "This will DELETE the database `{$cfg['database']}` and all its data. Type the database name to confirm: ";
            if (trim((string) fgets(STDIN)) !== $cfg['database']) {
                exit("Aborted.\n");
            }
        }
        Migrator::dropDatabase($cfg);
        echo "Dropped database {$cfg['database']}.\n";
    }
    Migrator::createDatabase($cfg);
    $db = Database::get();
    $applied = Migrator::migrate($db);
    echo $applied ? 'Applied migrations: ' . implode(', ', $applied) . "\n" : "Database schema is up to date.\n";

    (require $base . '/database/seeds/base.php')($db);
    echo "Base data seeded (settings, rules, categories, CMS pages, services, starter catalogue).\n";
} catch (PDOException $e) {
    fwrite(STDERR, "Database error: {$e->getMessage()}\nCheck DB_HOST/DB_PORT/DB_USERNAME/DB_PASSWORD in .env and that MySQL is running.\n");
    exit(1);
}

$hasAdmin = (int) $db->fetchColumn("SELECT COUNT(*) FROM users WHERE role = 'staff' AND is_admin = 1") > 0;
if (!$hasAdmin) {
    echo "\nCreate the first administrator account.\n";
    $ask = function (string $label, string $key, bool $secret = false) use ($opts): string {
        if (isset($opts[$key])) {
            return (string) $opts[$key];
        }
        echo "$label: ";
        if ($secret && PHP_OS_FAMILY !== 'Windows') {
            system('stty -echo');
            $v = trim((string) fgets(STDIN));
            system('stty echo');
            echo "\n";
            return $v;
        }
        return trim((string) fgets(STDIN));
    };
    while (true) {
        $data = [
            'first_name' => $ask('First name', 'admin-first'),
            'last_name' => $ask('Last name', 'admin-last'),
            'username' => $ask('Username', 'admin-username'),
            'email' => $ask('E-mail', 'admin-email'),
            'password' => $ask('Password (min 8 chars, letters and numbers)', 'admin-password', true),
        ];
        $v = Validator::make($data, [
            'first_name' => 'required|max:80', 'last_name' => 'required|max:80',
            'username' => 'required|alpha_dash|min:3|max:50|unique:users,username', 'email' => 'required|email|unique:users,email',
            'password' => 'required|password',
        ]);
        if (!$v->fails()) {
            break;
        }
        foreach ($v->errors() as $err) {
            fwrite(STDERR, " - $err\n");
        }
        if (isset($opts['admin-username'])) {
            exit(1);
        }
    }
    $data += ['employee_no' => 'ADMIN-001', 'position' => 'Head Librarian', 'is_admin' => 1, 'middle_name' => null, 'contact_number' => null];
    UserService::createStaff($data);
    echo "Administrator '{$data['username']}' created.\n";
}

if (isset($opts['demo'])) {
    (require $base . '/database/seeds/demo.php')($db);
}

echo "\nDone. Start the app with:\n  php -S localhost:8000 -t public public/router.php\nthen open " . Config::get('app.url') . "\n";
echo "Schedule background jobs: php bin/cron.php (every 15 minutes) — see docs/INSTALL.md.\n";
