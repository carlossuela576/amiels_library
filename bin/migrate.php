<?php
declare(strict_types=1);

/** Apply pending database migrations: php bin/migrate.php */

if (PHP_SAPI !== 'cli') {
    exit("Run from the command line.\n");
}
require dirname(__DIR__) . '/app/bootstrap.php';

$applied = App\Core\Migrator::migrate(App\Core\Database::get());
echo $applied ? 'Applied: ' . implode(', ', $applied) . "\n" : "Nothing to migrate.\n";
