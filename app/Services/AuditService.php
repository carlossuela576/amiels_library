<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Auth;
use App\Core\Clock;
use App\Core\Database;

/** Audit trail (who did what to which record) and user activity log. */
final class AuditService
{
    public static function log(string $action, ?string $entityType = null, int|string|null $entityId = null,
        ?string $summary = null, ?array $before = null, ?array $after = null, ?int $actorId = null): void
    {
        $strip = static function (?array $d): ?string {
            if ($d === null) {
                return null;
            }
            unset($d['password_hash'], $d['token_hash'], $d['validator_hash']);
            return json_encode($d, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        };
        Database::get()->insert('audit_logs', [
            'actor_id'    => $actorId ?? Auth::id(),
            'action'      => $action,
            'entity_type' => $entityType,
            'entity_id'   => $entityId === null ? null : (int) $entityId,
            'summary'     => $summary === null ? null : mb_substr($summary, 0, 255),
            'before_data' => $strip($before),
            'after_data'  => $strip($after),
            'ip_address'  => PHP_SAPI === 'cli' ? 'cli' : ($_SERVER['REMOTE_ADDR'] ?? null),
            'created_at'  => Clock::nowSql(),
        ]);
    }

    public static function activity(?int $userId, string $activity, ?string $details = null): void
    {
        Database::get()->insert('activity_logs', [
            'user_id'    => $userId,
            'activity'   => $activity,
            'details'    => $details === null ? null : mb_substr($details, 0, 255),
            'ip_address' => PHP_SAPI === 'cli' ? 'cli' : ($_SERVER['REMOTE_ADDR'] ?? null),
            'user_agent' => PHP_SAPI === 'cli' ? 'cli' : mb_substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255),
            'created_at' => Clock::nowSql(),
        ]);
    }
}
