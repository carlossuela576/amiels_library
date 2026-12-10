<?php
declare(strict_types=1);

namespace App\Core;

/** Database-backed, typed system settings with a per-request cache. */
final class Settings
{
    private static ?array $cache = null;

    public static function all(): array
    {
        if (self::$cache === null) {
            self::$cache = [];
            try {
                foreach (Database::get()->fetchAll('SELECT `key`, `value`, type FROM system_settings') as $r) {
                    self::$cache[$r['key']] = self::cast($r['value'], $r['type']);
                }
            } catch (\PDOException) {
                // Database not installed yet.
            }
        }
        return self::$cache;
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        $all = self::all();
        return array_key_exists($key, $all) && $all[$key] !== null && $all[$key] !== '' ? $all[$key] : $default;
    }

    public static function set(string $key, mixed $value, ?int $userId = null): void
    {
        if (is_bool($value)) {
            $value = $value ? '1' : '0';
        } elseif (is_array($value)) {
            $value = json_encode($value);
        }
        Database::get()->query(
            'UPDATE system_settings SET `value` = :v, updated_by = :u WHERE `key` = :k',
            ['v' => $value === null ? null : (string) $value, 'u' => $userId, 'k' => $key]
        );
        self::$cache = null;
    }

    public static function flush(): void
    {
        self::$cache = null;
    }

    private static function cast(?string $v, string $type): mixed
    {
        if ($v === null) {
            return null;
        }
        return match ($type) {
            'int'  => (int) $v,
            'bool' => $v === '1' || $v === 'true',
            'json' => json_decode($v, true),
            default => $v,
        };
    }
}
