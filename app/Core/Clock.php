<?php
declare(strict_types=1);

namespace App\Core;

use DateTimeImmutable;

/**
 * Central clock. All business logic reads time from here so tests (and the
 * cron "simulate date" option) can travel in time deterministically.
 */
final class Clock
{
    private static ?DateTimeImmutable $frozen = null;

    public static function now(): DateTimeImmutable
    {
        return self::$frozen ?? new DateTimeImmutable('now');
    }

    public static function today(): DateTimeImmutable
    {
        return self::now()->setTime(0, 0);
    }

    public static function nowSql(): string
    {
        return self::now()->format('Y-m-d H:i:s');
    }

    public static function freeze(?DateTimeImmutable $at): void
    {
        self::$frozen = $at;
    }

    public static function travel(string $modifier): void
    {
        self::$frozen = self::now()->modify($modifier);
    }
}
