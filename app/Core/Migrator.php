<?php
declare(strict_types=1);

namespace App\Core;

/** Runs database/migrations/*.sql in order, recording each in schema_migrations. */
final class Migrator
{
    public static function createDatabase(array $cfg): void
    {
        $server = new Database($cfg, false);
        $name = str_replace('`', '', $cfg['database']);
        $server->pdo()->exec("CREATE DATABASE IF NOT EXISTS `$name` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    }

    public static function dropDatabase(array $cfg): void
    {
        $server = new Database($cfg, false);
        $name = str_replace('`', '', $cfg['database']);
        $server->pdo()->exec("DROP DATABASE IF EXISTS `$name`");
    }

    /** @return string[] names of migrations applied in this run */
    public static function migrate(Database $db): array
    {
        $db->pdo()->exec('CREATE TABLE IF NOT EXISTS schema_migrations (migration VARCHAR(190) PRIMARY KEY, applied_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
        $done = array_column($db->fetchAll('SELECT migration FROM schema_migrations'), 'migration');
        $files = glob(BASE_PATH . '/database/migrations/*.sql') ?: [];
        sort($files);
        $applied = [];
        foreach ($files as $f) {
            $name = basename($f);
            if (in_array($name, $done, true)) {
                continue;
            }
            foreach (self::splitSql((string) file_get_contents($f)) as $stmt) {
                $db->pdo()->exec($stmt);
            }
            $db->query('INSERT INTO schema_migrations (migration) VALUES (:m)', ['m' => $name]);
            $applied[] = $name;
        }
        return $applied;
    }

    /** Split a SQL file into statements (ignores ; inside quotes and -- comments). */
    public static function splitSql(string $sql): array
    {
        $out = [];
        $buf = '';
        $len = strlen($sql);
        $quote = null;
        for ($i = 0; $i < $len; $i++) {
            $ch = $sql[$i];
            if ($quote === null && $ch === '-' && ($sql[$i + 1] ?? '') === '-') {
                $nl = strpos($sql, "\n", $i);
                $i = $nl === false ? $len : $nl;
                $buf .= "\n";
                continue;
            }
            if ($quote !== null) {
                $buf .= $ch;
                if ($ch === '\\') {
                    $buf .= $sql[++$i] ?? '';
                } elseif ($ch === $quote) {
                    $quote = null;
                }
                continue;
            }
            if ($ch === "'" || $ch === '"' || $ch === '`') {
                $quote = $ch;
            }
            if ($ch === ';') {
                if (trim($buf) !== '') {
                    $out[] = trim($buf);
                }
                $buf = '';
                continue;
            }
            $buf .= $ch;
        }
        if (trim($buf) !== '') {
            $out[] = trim($buf);
        }
        return $out;
    }
}
