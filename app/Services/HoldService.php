<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Auth;
use App\Core\BusinessException;
use App\Core\Clock;
use App\Core\Database;
use App\Core\Settings;

/**
 * Hold (reservation) queue. FIFO by queued_at. A returned/released copy is "captured" for the first
 * eligible waiting hold (one copy per hold — captured_copy_id is UNIQUE). Ineligible borrowers are
 * skipped (kept in queue) and notified; archived accounts are cancelled.
 */
final class HoldService
{
    public static function place(int $userId, int $bookId, ?int $pickupLocationId = null): int
    {
        return Database::get()->transaction(function (Database $db) use ($userId, $bookId, $pickupLocationId): int {
            $db->fetch('SELECT id FROM users WHERE id = :u FOR UPDATE', ['u' => $userId]);
            $book = $db->fetch('SELECT b.*, ct.is_loanable FROM books b JOIN collection_types ct ON ct.id = b.collection_type_id WHERE b.id = :b FOR UPDATE', ['b' => $bookId]);
            if (!$book || $book['status'] !== 'active') {
                throw new BusinessException('This title is not available for reservation.');
            }
            if (!(int) $book['holds_allowed'] || !(int) $book['is_loanable']) {
                throw new BusinessException('Reservations are not allowed for this title.');
            }
            $rule = PolicyService::ruleForUserBook($userId, $bookId);
            if (!(int) $rule['holds_allowed']) {
                throw new BusinessException('Your borrower category cannot reserve this collection.');
            }
            $b = PolicyService::blockers($userId, 'hold', false);
            if ($b) {
                throw new BusinessException('Not eligible: ' . implode(' ', $b));
            }
            $avail = (int) $db->fetchColumn("SELECT COUNT(*) FROM book_copies WHERE book_id = :b AND status = 'available'", ['b' => $bookId]);
            if ($avail > 0) {
                throw new BusinessException('A copy is available right now — please submit a borrowing request instead of a reservation.');
            }
            $loanable = (int) $db->fetchColumn("SELECT COUNT(*) FROM book_copies WHERE book_id = :b AND status NOT IN ('lost','missing','archived','discarded')", ['b' => $bookId]);
            if ($loanable === 0) {
                throw new BusinessException('No circulating copies exist for this title, so it cannot be reserved.');
            }
            if ($db->fetchColumn("SELECT COUNT(*) FROM loans l JOIN book_copies c ON c.id = l.copy_id WHERE l.user_id = :u AND c.book_id = :b AND l.returned_at IS NULL AND l.status IN ('borrowed','overdue')",
                ['u' => $userId, 'b' => $bookId])) {
                throw new BusinessException('You already have this title on loan.');
            }
            if ($db->fetchColumn("SELECT COUNT(*) FROM borrowing_requests WHERE user_id = :u AND active_book_id = :b", ['u' => $userId, 'b' => $bookId])) {
                throw new BusinessException('You already have an active borrowing request for this title.');
            }
            if ($db->fetchColumn('SELECT COUNT(*) FROM reservations WHERE user_id = :u AND active_book_id = :b', ['u' => $userId, 'b' => $bookId])) {
                throw new BusinessException('You already have an active reservation for this title.');
            }
            $active = (int) $db->fetchColumn("SELECT COUNT(*) FROM reservations WHERE user_id = :u AND status IN ('waiting','ready_for_pickup')", ['u' => $userId]);
            if ($active >= (int) $rule['max_holds']) {
                throw new BusinessException("You have reached the maximum of {$rule['max_holds']} active reservations.");
            }
            if ($pickupLocationId !== null && !$db->fetch('SELECT id FROM locations WHERE id = :l AND is_pickup = 1 AND is_active = 1', ['l' => $pickupLocationId])) {
                throw new BusinessException('Invalid pickup location.');
            }
            $id = $db->insert('reservations', [
                'user_id' => $userId, 'book_id' => $bookId, 'status' => 'waiting', 'active_book_id' => $bookId,
                'pickup_location_id' => $pickupLocationId, 'queued_at' => Clock::nowSql(), 'created_at' => Clock::nowSql(),
            ]);
            self::history($id, null, 'waiting', null, 'Reservation placed', $userId);
            AuditService::log('hold.place', 'reservation', $id, "Reservation placed for book #$bookId", null, null, $userId);
            $pos = self::position($id);
            NotificationService::notify($userId, 'hold', 'Reservation placed',
                "You are number $pos in the queue for \"{$book['title']}\". We will notify you when a copy is ready.", '/student/holds', 'hold-placed:' . $id);
            return $id;
        });
    }

    public static function position(int $reservationId): ?int
    {
        $db = Database::get();
        $r = $db->fetch('SELECT * FROM reservations WHERE id = :id', ['id' => $reservationId]);
        if (!$r || $r['status'] !== 'waiting') {
            return null;
        }
        return 1 + (int) $db->fetchColumn(
            "SELECT COUNT(*) FROM reservations WHERE book_id = :b AND status = 'waiting' AND (queued_at < :q OR (queued_at = :q2 AND id < :id))",
            ['b' => $r['book_id'], 'q' => $r['queued_at'], 'q2' => $r['queued_at'], 'id' => $r['id']]);
    }

    /** Estimated date: the Nth earliest due date among open loans of the title (N = queue position). */
    public static function expectedAvailability(int $reservationId): ?string
    {
        $pos = self::position($reservationId);
        if ($pos === null) {
            return null;
        }
        $bookId = (int) Database::get()->fetchColumn('SELECT book_id FROM reservations WHERE id = :id', ['id' => $reservationId]);
        $dues = Database::get()->fetchAll(
            "SELECT l.due_at FROM loans l JOIN book_copies c ON c.id = l.copy_id
             WHERE c.book_id = :b AND l.returned_at IS NULL AND l.status IN ('borrowed','overdue') ORDER BY l.due_at", ['b' => $bookId]);
        return $dues[$pos - 1]['due_at'] ?? null;
    }

    /**
     * A copy has become free (return, cancellation, expiry, found, repaired, new copy).
     * Capture it for the next eligible hold, else make it available. Caller must be in a transaction.
     * @return int|null reservation id that captured the copy
     */
    public static function routeCopy(int $copyId, ?int $by = null, string $reason = 'Copy released'): ?int
    {
        $db = Database::get();
        $copy = CopyStatusService::lock($copyId);
        $book = $db->fetch('SELECT id, title, status FROM books WHERE id = :b', ['b' => $copy['book_id']]);

        if ($book['status'] === 'active') {
            $waiting = $db->fetchAll(
                "SELECT r.*, u.status AS user_status FROM reservations r JOIN users u ON u.id = r.user_id
                 WHERE r.book_id = :b AND r.status = 'waiting' ORDER BY r.queued_at, r.id FOR UPDATE", ['b' => $copy['book_id']]);
            foreach ($waiting as $r) {
                if ($r['user_status'] === 'archived') {
                    self::close((int) $r['id'], 'cancelled', 'Account archived', $by);
                    continue;
                }
                $blockers = PolicyService::blockers((int) $r['user_id'], 'hold', false);
                if ($blockers) {
                    NotificationService::notify((int) $r['user_id'], 'hold', 'Reservation skipped',
                        "A copy of \"{$book['title']}\" became available but your reservation was skipped: " . implode(' ', $blockers)
                        . ' You keep your place in the queue once the issue is resolved.',
                        '/student/holds', 'hold-skip:' . $r['id'] . ':' . Clock::now()->format('Y-m-d'));
                    continue;
                }
                $deadline = PolicyService::pickupDeadline((int) Settings::get('hold_pickup_days', 3));
                CopyStatusService::change($copyId, 'reserved', "Captured for reservation #{$r['id']}", 'reservation', (int) $r['id'], null, $by);
                $db->query("UPDATE reservations SET status = 'ready_for_pickup', captured_copy_id = :c, ready_at = :n, pickup_expires_at = :d, processed_by = :by WHERE id = :id",
                    ['c' => $copyId, 'n' => Clock::nowSql(), 'd' => $deadline->format('Y-m-d H:i:s'), 'by' => $by, 'id' => $r['id']]);
                self::history((int) $r['id'], 'waiting', 'ready_for_pickup', $copyId, "Copy {$copy['barcode']} captured", $by);
                NotificationService::notify((int) $r['user_id'], 'hold', 'Your reserved book is ready',
                    "\"{$book['title']}\" is ready for pickup at the circulation desk. Please collect it by " . fmt_date($deadline->format('Y-m-d')) . '.',
                    '/student/holds', 'hold-ready:' . $r['id'] . ':' . $copyId);
                return (int) $r['id'];
            }
        }
        $target = $book['status'] === 'archived' ? 'archived' : 'available';
        CopyStatusService::change($copyId, $target, $reason, null, null, null, $by);
        return null;
    }

    public static function cancel(int $reservationId, int $actorId, bool $byStaff, string $reason = ''): void
    {
        Database::get()->transaction(function (Database $db) use ($reservationId, $actorId, $byStaff, $reason): void {
            $r = $db->fetch('SELECT * FROM reservations WHERE id = :id FOR UPDATE', ['id' => $reservationId]);
            if (!$r || (!$byStaff && (int) $r['user_id'] !== $actorId)) {
                throw new BusinessException('Reservation not found.');
            }
            if (!in_array($r['status'], ['waiting', 'ready_for_pickup'], true)) {
                throw new BusinessException('Only waiting or ready reservations can be cancelled.');
            }
            $copy = $r['captured_copy_id'] ? (int) $r['captured_copy_id'] : null;
            self::close($reservationId, $byStaff ? 'rejected' : 'cancelled', $reason ?: ($byStaff ? 'Cancelled by library' : 'Cancelled by borrower'), $actorId);
            if ($copy) {
                self::routeCopy($copy, $actorId, "Released from cancelled reservation #$reservationId");
            }
            if ($byStaff) {
                NotificationService::notify((int) $r['user_id'], 'hold', 'Reservation cancelled by the library',
                    'Your reservation was cancelled' . ($reason ? ": $reason" : '.'), '/student/holds', 'hold-reject:' . $reservationId);
            }
            AuditService::log($byStaff ? 'hold.reject' : 'hold.cancel', 'reservation', $reservationId, $reason ?: null, $r);
        });
    }

    /** Close a hold (terminal state). Caller must be in a transaction. */
    public static function close(int $reservationId, string $status, string $note, ?int $by = null, ?int $loanId = null): void
    {
        $db = Database::get();
        $r = $db->fetch('SELECT status FROM reservations WHERE id = :id', ['id' => $reservationId]);
        $db->query('UPDATE reservations SET status = :s, active_book_id = NULL, captured_copy_id = NULL, closed_at = :n,
                    close_reason = :r, processed_by = COALESCE(:by, processed_by), loan_id = COALESCE(:l, loan_id) WHERE id = :id',
            ['s' => $status, 'n' => Clock::nowSql(), 'r' => mb_substr($note, 0, 255), 'by' => $by, 'l' => $loanId, 'id' => $reservationId]);
        self::history($reservationId, $r['status'] ?? null, $status, null, $note, $by);
    }

    /** A captured copy was lost/damaged/missing: return the hold to the queue in its original position. */
    public static function requeueCaptured(int $copyId, string $why, ?int $by = null): void
    {
        $db = Database::get();
        $r = $db->fetch("SELECT * FROM reservations WHERE captured_copy_id = :c AND status = 'ready_for_pickup' FOR UPDATE", ['c' => $copyId]);
        if (!$r) {
            return;
        }
        $db->query("UPDATE reservations SET status = 'waiting', captured_copy_id = NULL, ready_at = NULL, pickup_expires_at = NULL WHERE id = :id", ['id' => $r['id']]);
        self::history((int) $r['id'], 'ready_for_pickup', 'waiting', $copyId, "Captured copy unavailable ($why); returned to queue", $by);
        NotificationService::notify((int) $r['user_id'], 'hold', 'Reservation update',
            'The copy set aside for you is no longer available. You keep your place in the queue and will be notified when another copy is ready.',
            '/student/holds', 'hold-requeue:' . $r['id'] . ':' . $copyId);
    }

    /** Staff: assign a specific available copy to the queue now (e.g. newly added copy). */
    public static function processQueue(int $bookId, ?int $by = null): int
    {
        return Database::get()->transaction(function (Database $db) use ($bookId, $by): int {
            $n = 0;
            $copies = $db->fetchAll("SELECT id FROM book_copies WHERE book_id = :b AND status = 'available' ORDER BY id FOR UPDATE", ['b' => $bookId]);
            foreach ($copies as $c) {
                $waiting = (int) $db->fetchColumn("SELECT COUNT(*) FROM reservations WHERE book_id = :b AND status = 'waiting'", ['b' => $bookId]);
                if ($waiting === 0) {
                    break;
                }
                // Temporarily treat as released copy: route it (available -> reserved, or stays available)
                if (self::routeCopy((int) $c['id'], $by, 'Queue processed') !== null) {
                    $n++;
                }
            }
            return $n;
        });
    }

    /** Cron: expire holds not collected by the pickup deadline and pass the copy on. Idempotent. */
    public static function expireOverduepickups(): int
    {
        $db = Database::get();
        $ids = $db->fetchAll("SELECT id FROM reservations WHERE status = 'ready_for_pickup' AND pickup_expires_at < :n", ['n' => Clock::nowSql()]);
        $count = 0;
        foreach ($ids as $row) {
            $db->transaction(function (Database $db) use ($row, &$count): void {
                $r = $db->fetch("SELECT r.*, b.title FROM reservations r JOIN books b ON b.id = r.book_id WHERE r.id = :id AND r.status = 'ready_for_pickup' AND r.pickup_expires_at < :n FOR UPDATE",
                    ['id' => $row['id'], 'n' => Clock::nowSql()]);
                if (!$r) {
                    return;
                }
                $copy = (int) $r['captured_copy_id'];
                self::close((int) $r['id'], 'expired', 'Not collected by the pickup deadline');
                self::routeCopy($copy, null, "Released from expired reservation #{$r['id']}");
                NotificationService::notify((int) $r['user_id'], 'hold', 'Reservation expired',
                    "Your reservation for \"{$r['title']}\" expired because it was not collected in time.", '/student/holds', 'hold-expired:' . $r['id']);
                $count++;
            });
        }
        return $count;
    }

    public static function history(int $reservationId, ?string $from, string $to, ?int $copyId, ?string $note, ?int $by): void
    {
        Database::get()->insert('reservation_history', [
            'reservation_id' => $reservationId, 'from_status' => $from, 'to_status' => $to, 'copy_id' => $copyId,
            'note' => $note === null ? null : mb_substr($note, 0, 255), 'changed_by' => $by ?? Auth::id(), 'changed_at' => Clock::nowSql(),
        ]);
    }
}
