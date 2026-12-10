<?php
declare(strict_types=1);

/**
 * Scheduled jobs. Schedule every 15 minutes (Windows Task Scheduler or cron). Safe to run repeatedly.
 *   php bin/cron.php                 run all jobs
 *   php bin/cron.php overdues holds  run selected jobs
 */

if (PHP_SAPI !== 'cli') {
    exit("Run from the command line.\n");
}
require dirname(__DIR__) . '/app/bootstrap.php';

use App\Services\SchedulerService;

$lock = fopen(STORAGE_PATH . '/cache/cron.lock', 'c');
if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) {
    exit("Another cron run is in progress.\n");
}

$tz = App\Core\Settings::get('timezone');
if (is_string($tz) && in_array($tz, DateTimeZone::listIdentifiers(), true)) {
    date_default_timezone_set($tz);
}

$jobs = array_slice($argv, 1) ?: array_keys(SchedulerService::JOBS);
foreach ($jobs as $job) {
    if (!isset(SchedulerService::JOBS[$job])) {
        fwrite(STDERR, "Unknown job: $job. Available: " . implode(', ', array_keys(SchedulerService::JOBS)) . "\n");
        continue;
    }
    printf("[%s] %-13s %s\n", date('Y-m-d H:i:s'), $job, SchedulerService::run($job, 'cron'));
}
flock($lock, LOCK_UN);
