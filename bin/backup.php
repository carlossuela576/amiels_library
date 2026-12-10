<?php
declare(strict_types=1);

/** Create a database backup from the command line: php bin/backup.php */

if (PHP_SAPI !== 'cli') {
    exit("Run from the command line.\n");
}
require dirname(__DIR__) . '/app/bootstrap.php';

$file = App\Services\BackupService::create();
echo 'Backup written to ' . $file . "\n";
