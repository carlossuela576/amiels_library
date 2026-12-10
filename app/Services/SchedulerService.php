<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Clock;
use App\Core\Database;
use App\Core\Logger;
use App\Core\Settings;
use Throwable;

/**
 * Background jobs (run by bin/cron.php via Task Scheduler / cron, or "Run now" in admin).
 * Every job is idempotent: running it twice in a row changes nothing the second time.
 */
final class SchedulerService
{
    public const JOBS = [
        'overdues'     => 'Mark overdue loans and accrue overdue fines',
        'reminders'    => 'Send due-soon and overdue reminders',
        'requests'     => 'Expire uncollected approved requests',
        'holds'        => 'Expire uncollected reservations and pass copies to the next borrower',
        'appointments' => 'Appointment reminders and lapsed requests',
        'digest'       => 'Daily staff digest',
        'cleanup'      => 'Purge expired tokens and old login attempts',
        'backup'       => 'Automatic database backup (if enabled)',
    ];

    public static function runAll(string $trigger = 'cron'): array
    {
        $results = [];
        foreach (array_keys(self::JOBS) as $job) {
            $results[$job] = self::run($job, $trigger);
        }
        return $results;
    }

    public static function run(string $job, string $trigger = 'cron'): string
    {
        $db = Database::get();
        $runId = $db->insert('scheduler_runs', ['job' => $job, 'started_at' => Clock::nowSql(), 'status' => 'running', 'triggered_by' => $trigger]);
        try {
            $summary = match ($job) {
                'overdues'     => self::fmt(CirculationService::processOverdues()),
                'reminders'    => CirculationService::sendReminders() . ' reminder(s) sent',
                'requests'     => CirculationService::expireRequests() . ' request(s) expired',
                'holds'        => HoldService::expireOverduepickups() . ' reservation(s) expired',
                'appointments' => self::fmt(AppointmentService::processScheduled()),
                'digest'       => self::digest(),
                'cleanup'      => self::cleanup(),
                'backup'       => self::autoBackup(),
                default        => throw new \InvalidArgumentException("Unknown job $job"),
            };
            $db->query("UPDATE scheduler_runs SET status = 'ok', finished_at = :n, summary = :s WHERE id = :id",
                ['n' => Clock::nowSql(), 's' => mb_substr($summary, 0, 500), 'id' => $runId]);
            return $summary;
        } catch (Throwable $e) {
            Logger::error("Scheduler job $job failed", ['error' => $e->getMessage()]);
            $db->query("UPDATE scheduler_runs SET status = 'failed', finished_at = :n, summary = :s WHERE id = :id",
                ['n' => Clock::nowSql(), 's' => mb_substr('Error: ' . $e->getMessage(), 0, 500), 'id' => $runId]);
            return 'FAILED: ' . $e->getMessage();
        }
    }

    private static function fmt(array $a): string
    {
        return implode(', ', array_map(fn ($k, $v) => str_replace('_', ' ', $k) . ": $v", array_keys($a), $a));
    }

    private static function digest(): string
    {
        $d = DashboardService::admin();
        $n = NotificationService::notifyStaff('Daily library summary',
            "Pending requests: {$d['tx']['pending']}. Awaiting pickup: {$d['tx']['awaiting']}. Overdue loans: {$d['tx']['overdue']}. "
            . "Waiting reservations: {$d['tx']['holds_waiting']}. Open fine disputes: {$d['money']['disputes']}.",
            '/admin', 'digest:' . Clock::now()->format('Y-m-d'));
        return "$n staff notified";
    }

    private static function cleanup(): string
    {
        $db = Database::get();
        $n = Clock::nowSql();
        $a = $db->query('DELETE FROM password_reset_tokens WHERE expires_at < :n OR used_at IS NOT NULL', ['n' => $n])->rowCount();
        $b = $db->query('DELETE FROM email_verifications WHERE expires_at < :n', ['n' => $n])->rowCount();
        $c = $db->query('DELETE FROM remember_tokens WHERE expires_at < :n', ['n' => $n])->rowCount();
        $d = $db->query('DELETE FROM login_attempts WHERE attempted_at < :d', ['d' => Clock::now()->modify('-30 days')->format('Y-m-d H:i:s')])->rowCount();
        return "$a reset tokens, $b verification tokens, $c remember tokens, $d login attempts purged";
    }

    private static function autoBackup(): string
    {
        if (!Settings::get('auto_backup_enabled', false)) {
            return 'skipped (disabled)';
        }
        $last = Database::get()->fetchColumn("SELECT MAX(started_at) FROM scheduler_runs WHERE job = 'backup' AND status = 'ok' AND summary LIKE 'created%'");
        if ($last && strtotime((string) $last) > Clock::now()->modify('-20 hours')->getTimestamp()) {
            return 'skipped (already backed up today)';
        }
        $file = BackupService::create();
        BackupService::prune((int) Settings::get('backup_retention', 14));
        return 'created ' . basename($file);
    }

    public static function lastRuns(): array
    {
        return Database::get()->fetchAll('SELECT r.* FROM scheduler_runs r JOIN (SELECT job, MAX(id) id FROM scheduler_runs GROUP BY job) x ON x.id = r.id ORDER BY r.job');
    }
}
