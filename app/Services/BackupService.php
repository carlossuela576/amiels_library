<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\BusinessException;
use App\Core\Clock;
use App\Core\Database;

/**
 * Pure-PHP logical backup (no mysqldump dependency). Files are gzip-compressed SQL stored in
 * storage/backups — outside the web root — and are only reachable through the admin download route.
 * Each statement is written on a single line so restore can stream it safely.
 */
final class BackupService
{
    public static function dir(): string
    {
        $d = STORAGE_PATH . '/backups';
        if (!is_dir($d)) {
            mkdir($d, 0750, true);
        }
        return $d;
    }

    public static function create(): string
    {
        $db = Database::get();
        $pdo = $db->pdo();
        $file = self::dir() . '/backup-' . Clock::now()->format('Ymd-His') . '-' . bin2hex(random_bytes(3)) . '.sql.gz';
        $gz = gzopen($file, 'wb6');
        if (!$gz) {
            throw new BusinessException('Cannot write to the backup folder.');
        }
        gzwrite($gz, "-- Amiel's Library backup " . Clock::nowSql() . "\nSET FOREIGN_KEY_CHECKS=0;\nSET NAMES utf8mb4;\n");
        $tables = array_column($db->fetchAll("SELECT table_name AS t FROM information_schema.tables WHERE table_schema = DATABASE() AND table_type = 'BASE TABLE' ORDER BY table_name"), 't');
        foreach ($tables as $t) {
            $create = $pdo->query("SHOW CREATE TABLE `$t`")->fetch(\PDO::FETCH_NUM)[1];
            gzwrite($gz, "DROP TABLE IF EXISTS `$t`;\n" . str_replace(["\r", "\n"], ' ', $create) . ";\n");
            $stmt = $pdo->query("SELECT * FROM `$t`", \PDO::FETCH_ASSOC);
            $batch = [];
            $cols = null;
            while ($row = $stmt->fetch()) {
                $cols ??= '(`' . implode('`,`', array_keys($row)) . '`)';
                $batch[] = '(' . implode(',', array_map([self::class, 'quote'], array_values($row))) . ')';
                if (count($batch) >= 200) {
                    gzwrite($gz, "INSERT INTO `$t` $cols VALUES " . implode(',', $batch) . ";\n");
                    $batch = [];
                }
            }
            if ($batch) {
                gzwrite($gz, "INSERT INTO `$t` $cols VALUES " . implode(',', $batch) . ";\n");
            }
        }
        gzwrite($gz, "SET FOREIGN_KEY_CHECKS=1;\n");
        gzclose($gz);
        AuditService::log('backup.create', 'backup', null, 'Created ' . basename($file));
        return $file;
    }

    private static function quote(mixed $v): string
    {
        if ($v === null) {
            return 'NULL';
        }
        if (is_int($v) || is_float($v)) {
            return (string) $v;
        }
        $s = strtr((string) $v, ["\\" => "\\\\", "\0" => "\\0", "\n" => "\\n", "\r" => "\\r", "'" => "\\'", "\x1a" => "\\Z"]);
        return "'" . $s . "'";
    }

    public static function list(): array
    {
        $out = [];
        foreach (glob(self::dir() . '/backup-*.sql.gz') ?: [] as $f) {
            $out[] = ['name' => basename($f), 'size' => filesize($f), 'time' => filemtime($f)];
        }
        usort($out, fn ($a, $b) => $b['time'] <=> $a['time']);
        return $out;
    }

    public static function path(string $name): string
    {
        if (!preg_match('/^backup-\d{8}-\d{6}-[a-f0-9]{6}\.sql\.gz$/', $name)) {
            throw new BusinessException('Invalid backup name.');
        }
        $p = self::dir() . '/' . $name;
        if (!is_file($p)) {
            throw new BusinessException('Backup not found.');
        }
        return $p;
    }

    public static function delete(string $name): void
    {
        unlink(self::path($name));
        AuditService::log('backup.delete', 'backup', null, "Deleted $name");
    }

    public static function prune(int $keep): void
    {
        foreach (array_slice(self::list(), max(1, $keep)) as $b) {
            @unlink(self::dir() . '/' . $b['name']);
        }
    }

    /** Restore from a .sql.gz produced by create(). A safety backup is taken first. */
    public static function restore(string $file): int
    {
        $head = (string) @file_get_contents('compress.zlib://' . $file, false, null, 0, 64);
        if (!str_starts_with($head, "-- Amiel's Library backup")) {
            throw new BusinessException('This file is not a backup created by this system.');
        }
        $safety = self::create();
        $pdo = Database::get()->pdo();
        $gz = gzopen($file, 'rb');
        $buffer = '';
        $count = 0;
        try {
            while (!gzeof($gz)) {
                $line = gzgets($gz);
                if ($line === false) {
                    break;
                }
                if ($buffer === '' && str_starts_with($line, '--')) {
                    continue;
                }
                $buffer .= $line;
                if (str_ends_with(rtrim($line), ';')) {
                    $sql = trim($buffer);
                    $buffer = '';
                    if ($sql !== '' && !str_starts_with($sql, '--')) {
                        $pdo->exec($sql);
                        $count++;
                    }
                }
            }
        } catch (\Throwable $e) {
            gzclose($gz);
            throw new BusinessException('Restore failed at statement ' . ($count + 1) . ': ' . $e->getMessage() . '. A safety backup was saved as ' . basename($safety) . '.');
        }
        gzclose($gz);
        $pdo->exec('SET FOREIGN_KEY_CHECKS=1');
        AuditService::log('backup.restore', 'backup', null, 'Restored ' . basename($file) . " ($count statements); safety backup " . basename($safety));
        return $count;
    }
}
