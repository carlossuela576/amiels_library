<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Clock;
use App\Core\Config;
use App\Core\Database;
use App\Core\Mailer;

/**
 * In-app + e-mail notifications. A dedupe key makes every notification idempotent:
 * the same event (e.g. "overdue reminder for loan 12 on 2026-12-10") is never stored or e-mailed twice.
 */
final class NotificationService
{
    public const TYPES = [
        'request'     => 'Borrowing requests (approved, rejected, ready, expired)',
        'loan'        => 'Checkouts, returns and renewals',
        'due'         => 'Due-date and overdue reminders',
        'hold'        => 'Reservations / holds',
        'appointment' => 'Appointments',
        'fine'        => 'Fines and payments',
        'account'     => 'Account and security',
        'system'      => 'Library announcements and staff alerts',
    ];

    /** @return bool true when a new notification was created */
    public static function notify(int $userId, string $type, string $title, string $message,
        ?string $link = null, ?string $dedupeKey = null): bool
    {
        $db = Database::get();
        $pref = $db->fetch('SELECT in_app, email FROM notification_preferences WHERE user_id = :u AND type = :t',
            ['u' => $userId, 't' => $type]) ?? ['in_app' => 1, 'email' => 1];
        // Account/security notices are always delivered in-app.
        $inApp = $type === 'account' ? 1 : (int) $pref['in_app'];

        $stmt = $db->query(
            'INSERT IGNORE INTO notifications (user_id, type, title, message, link, dedupe_key, read_at, created_at)
             VALUES (:u, :t, :ti, :m, :l, :d, :r, :c)',
            [
                'u' => $userId, 't' => $type, 'ti' => mb_substr($title, 0, 190), 'm' => $message, 'l' => $link,
                'd' => $dedupeKey, 'r' => $inApp ? null : Clock::nowSql(), 'c' => Clock::nowSql(),
            ]
        );
        if ($stmt->rowCount() === 0) {
            return false; // duplicate event
        }
        $id = (int) $db->pdo()->lastInsertId();

        if ((int) $pref['email'] === 1) {
            $user = $db->fetch('SELECT email, first_name, status FROM users WHERE id = :id', ['id' => $userId]);
            if ($user && $user['status'] !== 'archived') {
                $body = "Hello {$user['first_name']},\n\n{$message}\n\n"
                    . ($link ? 'Open: ' . rtrim((string) Config::get('app.url'), '/') . $link . "\n\n" : '')
                    . '— ' . \App\Core\Settings::get('library_name', "Amiel's Library")
                    . "\nYou can change notification preferences in your profile.";
                if (Mailer::send($user['email'], $title, $body)) {
                    $db->query('UPDATE notifications SET emailed_at = :n WHERE id = :id', ['n' => Clock::nowSql(), 'id' => $id]);
                }
            }
        }
        return true;
    }

    /** Notify every active staff member (dedupe key is suffixed per recipient). */
    public static function notifyStaff(string $title, string $message, ?string $link = null, ?string $dedupeKey = null): int
    {
        $n = 0;
        foreach (Database::get()->fetchAll("SELECT id FROM users WHERE role = 'staff' AND status = 'active'") as $s) {
            if (self::notify((int) $s['id'], 'system', $title, $message, $link, $dedupeKey ? $dedupeKey . ':u' . $s['id'] : null)) {
                $n++;
            }
        }
        return $n;
    }

    public static function unreadCount(int $userId): int
    {
        return (int) Database::get()->fetchColumn(
            'SELECT COUNT(*) FROM notifications WHERE user_id = :u AND read_at IS NULL', ['u' => $userId]);
    }

    public static function recent(int $userId, int $limit = 8): array
    {
        return Database::get()->fetchAll(
            "SELECT * FROM notifications WHERE user_id = :u ORDER BY created_at DESC, id DESC LIMIT $limit", ['u' => $userId]);
    }

    public static function markRead(int $userId, ?int $id = null): void
    {
        $sql = 'UPDATE notifications SET read_at = :n WHERE user_id = :u AND read_at IS NULL';
        $p = ['n' => Clock::nowSql(), 'u' => $userId];
        if ($id !== null) {
            $sql .= ' AND id = :id';
            $p['id'] = $id;
        }
        Database::get()->query($sql, $p);
    }
}
