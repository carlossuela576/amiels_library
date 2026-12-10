<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Auth;
use App\Core\BusinessException;
use App\Core\Clock;
use App\Core\Database;
use App\Core\Money;
use App\Core\Settings;

/**
 * Borrowing lifecycle:
 *   request (pending) → approve (copy allocated: copy=requested) → ready_for_pickup → checkout (loan created)
 *   request → rejected | cancelled | expired (copy released → next hold or shelf)
 *   direct desk checkout, return (normal/damaged/lost), renewal, mark lost, overdue processing.
 * Every operation that touches a shared copy runs in a transaction with row locks.
 */
final class CirculationService
{
    // ================================================================ REQUESTS

    public static function request(int $userId, int $bookId, ?string $note = null, ?int $pickupLocationId = null): int
    {
        $id = Database::get()->transaction(function (Database $db) use ($userId, $bookId, $note, $pickupLocationId): int {
            // Serialise per borrower so limits cannot be bypassed with parallel submissions.
            $db->fetch('SELECT id FROM users WHERE id = :u FOR UPDATE', ['u' => $userId]);
            $book = $db->fetch('SELECT b.*, ct.is_loanable, ct.name AS ctype FROM books b JOIN collection_types ct ON ct.id = b.collection_type_id WHERE b.id = :b', ['b' => $bookId]);
            if (!$book || $book['status'] !== 'active') {
                throw new BusinessException('This title is not available for borrowing.');
            }
            if (!(int) $book['is_loanable']) {
                throw new BusinessException("Items in the {$book['ctype']} collection are for in-library use only.");
            }
            PolicyService::assertEligible($userId, 'request');
            $available = (int) $db->fetchColumn("SELECT COUNT(*) FROM book_copies WHERE book_id = :b AND status = 'available'", ['b' => $bookId]);
            if ($available === 0) {
                throw new BusinessException('No copy is currently available. You can place a reservation instead.');
            }
            if ($db->fetchColumn("SELECT COUNT(*) FROM loans l JOIN book_copies c ON c.id = l.copy_id WHERE l.user_id = :u AND c.book_id = :b AND l.returned_at IS NULL AND l.status IN ('borrowed','overdue')",
                ['u' => $userId, 'b' => $bookId])) {
                throw new BusinessException('You already have this title on loan.');
            }
            if ($db->fetchColumn('SELECT COUNT(*) FROM borrowing_requests WHERE user_id = :u AND active_book_id = :b', ['u' => $userId, 'b' => $bookId])) {
                throw new BusinessException('You already have an active request for this title.');
            }
            $id = $db->insert('borrowing_requests', [
                'user_id' => $userId, 'book_id' => $bookId, 'status' => 'pending', 'active_book_id' => $bookId,
                'pickup_location_id' => $pickupLocationId, 'student_note' => $note ? mb_substr($note, 0, 255) : null,
                'created_at' => Clock::nowSql(),
            ]);
            AuditService::log('request.create', 'borrowing_request', $id, "Request for \"{$book['title']}\"", null, null, $userId);
            NotificationService::notify($userId, 'request', 'Borrowing request submitted',
                "Your request for \"{$book['title']}\" was received and is awaiting librarian approval.", '/student/requests', 'req-new:' . $id);
            NotificationService::notifyStaff('New borrowing request', "A borrower requested \"{$book['title']}\".", '/admin/requests', 'req-new-staff:' . $id);
            return $id;
        });
        if (Settings::get('request_auto_approve', false)) {
            try {
                self::approve($id, null, 'Automatically approved');
            } catch (BusinessException) {
                // stays pending for manual review
            }
        }
        return $id;
    }

    /** Approve: allocate a specific available copy (locked) and set a pickup deadline. */
    public static function approve(int $requestId, ?int $staffId = null, ?string $note = null, ?int $copyId = null): void
    {
        $staffId ??= Auth::id();
        Database::get()->transaction(function (Database $db) use ($requestId, $staffId, $copyId): void {
            $r = $db->fetch('SELECT r.*, b.title FROM borrowing_requests r JOIN books b ON b.id = r.book_id WHERE r.id = :id FOR UPDATE', ['id' => $requestId]);
            if (!$r || $r['status'] !== 'pending') {
                throw new BusinessException('Only pending requests can be approved.');
            }
            PolicyService::assertEligible((int) $r['user_id'], 'request', true, $requestId);

            $candidates = $copyId
                ? [['id' => $copyId]]
                : $db->fetchAll("SELECT id FROM book_copies WHERE book_id = :b AND status = 'available' ORDER BY (`condition` = 'new') DESC, id", ['b' => $r['book_id']]);
            $allocated = null;
            foreach ($candidates as $c) {
                $copy = CopyStatusService::lock((int) $c['id']);
                // Re-check under lock — another transaction may have taken it.
                if ((int) $copy['book_id'] === (int) $r['book_id'] && $copy['status'] === 'available') {
                    CopyStatusService::change((int) $copy['id'], 'requested', "Allocated to request #$requestId", 'borrowing_request', $requestId, ['available'], $staffId);
                    $allocated = $copy;
                    break;
                }
            }
            if ($allocated === null) {
                throw new BusinessException('No available copy can be allocated (all copies are borrowed or allocated). Reject the request or ask the borrower to reserve the title.');
            }
            $deadline = PolicyService::pickupDeadline((int) Settings::get('pickup_days', 2));
            $db->query("UPDATE borrowing_requests SET status = 'approved', copy_id = :c, pickup_deadline = :d, processed_by = :s, processed_at = :n WHERE id = :id",
                ['c' => $allocated['id'], 'd' => $deadline->format('Y-m-d H:i:s'), 's' => $staffId, 'n' => Clock::nowSql(), 'id' => $requestId]);
            AuditService::log('request.approve', 'borrowing_request', $requestId, "Approved; copy {$allocated['barcode']} allocated", null, null, $staffId);
            NotificationService::notify((int) $r['user_id'], 'request', 'Borrowing request approved',
                "Your request for \"{$r['title']}\" was approved. We will notify you when it is ready at the desk. Pickup deadline: " . fmt_date($deadline->format('Y-m-d')) . '.',
                '/student/requests', 'req-approved:' . $requestId);
        });
    }

    public static function markReady(int $requestId): void
    {
        Database::get()->transaction(function (Database $db) use ($requestId): void {
            $r = $db->fetch('SELECT r.*, b.title FROM borrowing_requests r JOIN books b ON b.id = r.book_id WHERE r.id = :id FOR UPDATE', ['id' => $requestId]);
            if (!$r || $r['status'] !== 'approved') {
                throw new BusinessException('Only approved requests can be marked ready for pickup.');
            }
            $deadline = PolicyService::pickupDeadline((int) Settings::get('pickup_days', 2));
            $db->query("UPDATE borrowing_requests SET status = 'ready_for_pickup', pickup_deadline = :d, processed_by = :s, processed_at = :n WHERE id = :id",
                ['d' => $deadline->format('Y-m-d H:i:s'), 's' => Auth::id(), 'n' => Clock::nowSql(), 'id' => $requestId]);
            AuditService::log('request.ready', 'borrowing_request', $requestId, 'Marked ready for pickup');
            NotificationService::notify((int) $r['user_id'], 'request', 'Book ready for pickup',
                "\"{$r['title']}\" is waiting for you at the circulation desk. Please collect it by " . fmt_date($deadline->format('Y-m-d')) . '.',
                '/student/requests', 'req-ready:' . $requestId);
        });
    }

    public static function reject(int $requestId, string $reason): void
    {
        if (trim($reason) === '') {
            throw new BusinessException('Please give a reason for the rejection.');
        }
        Database::get()->transaction(function (Database $db) use ($requestId, $reason): void {
            $r = $db->fetch('SELECT r.*, b.title FROM borrowing_requests r JOIN books b ON b.id = r.book_id WHERE r.id = :id FOR UPDATE', ['id' => $requestId]);
            if (!$r || !in_array($r['status'], ['pending', 'approved', 'ready_for_pickup'], true)) {
                throw new BusinessException('This request can no longer be rejected.');
            }
            self::closeRequest($r, 'rejected', $reason);
            AuditService::log('request.reject', 'borrowing_request', $requestId, "Rejected: $reason");
            NotificationService::notify((int) $r['user_id'], 'request', 'Borrowing request rejected',
                "Your request for \"{$r['title']}\" was not approved. Reason: $reason", '/student/requests', 'req-rejected:' . $requestId);
        });
    }

    public static function cancel(int $requestId, int $userId): void
    {
        Database::get()->transaction(function (Database $db) use ($requestId, $userId): void {
            $r = $db->fetch('SELECT * FROM borrowing_requests WHERE id = :id AND user_id = :u FOR UPDATE', ['id' => $requestId, 'u' => $userId]);
            if (!$r) {
                throw new BusinessException('Request not found.');
            }
            if (!in_array($r['status'], ['pending', 'approved', 'ready_for_pickup'], true)) {
                throw new BusinessException('Only pending, approved or ready requests can be cancelled.');
            }
            self::closeRequest($r, 'cancelled', 'Cancelled by borrower');
            AuditService::log('request.cancel', 'borrowing_request', $requestId, 'Cancelled by borrower', null, null, $userId);
        });
    }

    /** Close a request and release any allocated copy. Caller holds the transaction and lock. */
    private static function closeRequest(array $r, string $status, ?string $reason = null): void
    {
        $db = Database::get();
        $db->query('UPDATE borrowing_requests SET status = :s, active_book_id = NULL, rejection_reason = :rr, processed_by = COALESCE(:by, processed_by), processed_at = :n WHERE id = :id',
            ['s' => $status, 'rr' => $status === 'rejected' ? mb_substr((string) $reason, 0, 255) : $r['rejection_reason'],
             'by' => Auth::id(), 'n' => Clock::nowSql(), 'id' => $r['id']]);
        if ($r['copy_id']) {
            $copy = CopyStatusService::lock((int) $r['copy_id']);
            if ($copy['status'] === 'requested') {
                HoldService::routeCopy((int) $r['copy_id'], Auth::id(), "Released: request #{$r['id']} $status");
            }
        }
    }

    /** Cron: expire approved/ready requests past the pickup deadline. Idempotent. */
    public static function expireRequests(): int
    {
        $db = Database::get();
        $rows = $db->fetchAll("SELECT id FROM borrowing_requests WHERE status IN ('approved','ready_for_pickup') AND pickup_deadline < :n", ['n' => Clock::nowSql()]);
        $n = 0;
        foreach ($rows as $row) {
            $db->transaction(function (Database $db) use ($row, &$n): void {
                $r = $db->fetch("SELECT r.*, b.title FROM borrowing_requests r JOIN books b ON b.id = r.book_id
                                 WHERE r.id = :id AND r.status IN ('approved','ready_for_pickup') AND r.pickup_deadline < :now FOR UPDATE",
                    ['id' => $row['id'], 'now' => Clock::nowSql()]);
                if (!$r) {
                    return;
                }
                self::closeRequest($r, 'expired');
                NotificationService::notify((int) $r['user_id'], 'request', 'Request expired',
                    "Your approved request for \"{$r['title']}\" expired because it was not collected by the pickup deadline.",
                    '/student/requests', 'req-expired:' . $r['id']);
                $n++;
            });
        }
        return $n;
    }

    // ================================================================ CHECKOUT

    /** Desk checkout of an approved/ready request (physical hand-over). */
    public static function checkoutRequest(int $requestId): int
    {
        return Database::get()->transaction(function (Database $db) use ($requestId): int {
            $r = $db->fetch('SELECT * FROM borrowing_requests WHERE id = :id FOR UPDATE', ['id' => $requestId]);
            if (!$r || !in_array($r['status'], ['approved', 'ready_for_pickup'], true) || !$r['copy_id']) {
                throw new BusinessException('Only approved or ready requests can be checked out.');
            }
            PolicyService::assertEligible((int) $r['user_id'], 'checkout', true, $requestId);
            $loanId = self::createLoan((int) $r['user_id'], (int) $r['copy_id'], ['requested'], $requestId, null);
            $db->query("UPDATE borrowing_requests SET status = 'checked_out', active_book_id = NULL, loan_id = :l, processed_by = :s, processed_at = :n WHERE id = :id",
                ['l' => $loanId, 's' => Auth::id(), 'n' => Clock::nowSql(), 'id' => $requestId]);
            return $loanId;
        });
    }

    /**
     * Librarian-assisted checkout by student identifier + barcode. Handles copies on the shelf, and copies
     * already allocated to this borrower's request or reservation.
     */
    public static function directCheckout(string $studentIdentifier, string $barcode): int
    {
        return Database::get()->transaction(function (Database $db) use ($studentIdentifier, $barcode): int {
            $student = self::findStudent($studentIdentifier);
            $copy = $db->fetch('SELECT * FROM book_copies WHERE barcode = :b OR accession_no = :a FOR UPDATE', ['b' => trim($barcode), 'a' => trim($barcode)]);
            if (!$copy) {
                throw new BusinessException("No copy found with barcode \"$barcode\".");
            }
            $uid = (int) $student['id'];
            switch ($copy['status']) {
                case 'borrowed':
                case 'overdue':
                    $holder = $db->fetch("SELECT u.first_name, u.last_name, l.user_id FROM loans l JOIN users u ON u.id = l.user_id WHERE l.open_copy_id = :c", ['c' => $copy['id']]);
                    $who = $holder ? ((int) $holder['user_id'] === $uid ? 'this borrower' : $holder['first_name'] . ' ' . $holder['last_name']) : 'another borrower';
                    throw new BusinessException("Copy {$copy['barcode']} is already checked out to $who. Return it first.");
                case 'requested':
                    $r = $db->fetch("SELECT * FROM borrowing_requests WHERE copy_id = :c AND status IN ('approved','ready_for_pickup') FOR UPDATE", ['c' => $copy['id']]);
                    if (!$r || (int) $r['user_id'] !== $uid) {
                        throw new BusinessException("Copy {$copy['barcode']} is allocated to another borrower's request.");
                    }
                    return self::checkoutRequest((int) $r['id']);
                case 'reserved':
                    $h = $db->fetch("SELECT * FROM reservations WHERE captured_copy_id = :c AND status = 'ready_for_pickup' FOR UPDATE", ['c' => $copy['id']]);
                    if (!$h || (int) $h['user_id'] !== $uid) {
                        throw new BusinessException("Copy {$copy['barcode']} is on the hold shelf for another borrower.");
                    }
                    // Ready hold already counted in itemsInUse — exclude it by checking blockers without the count, then count manually.
                    $b = PolicyService::blockers($uid, 'checkout', false);
                    if ($b) {
                        throw new BusinessException('Not eligible: ' . implode(' ', $b));
                    }
                    $loanId = self::createLoan($uid, (int) $copy['id'], ['reserved'], null, (int) $h['id']);
                    HoldService::close((int) $h['id'], 'fulfilled', 'Checked out', Auth::id(), $loanId);
                    return $loanId;
                case 'available':
                    $book = $db->fetch('SELECT b.status, ct.is_loanable, ct.name FROM books b JOIN collection_types ct ON ct.id = b.collection_type_id WHERE b.id = :b', ['b' => $copy['book_id']]);
                    if ($book['status'] !== 'active') {
                        throw new BusinessException('This title is archived and cannot be loaned.');
                    }
                    if (!(int) $book['is_loanable']) {
                        throw new BusinessException("{$book['name']} items are for in-library use only.");
                    }
                    PolicyService::assertEligible($uid, 'checkout');
                    // A walk-in checkout of a title with a waiting queue is allowed only if copies exceed holds.
                    $waiting = (int) $db->fetchColumn("SELECT COUNT(*) FROM reservations WHERE book_id = :b AND status = 'waiting' AND user_id <> :u", ['b' => $copy['book_id'], 'u' => $uid]);
                    $free = (int) $db->fetchColumn("SELECT COUNT(*) FROM book_copies WHERE book_id = :b AND status = 'available'", ['b' => $copy['book_id']]);
                    if ($waiting >= $free && !Settings::get('allow_checkout_over_holds', false)) {
                        throw new BusinessException("Other borrowers are waiting for this title ($waiting in queue). This copy must go to the reservation queue — use \"Process queue\" on the title.");
                    }
                    $own = $db->fetch("SELECT id FROM reservations WHERE book_id = :b AND user_id = :u AND status = 'waiting' FOR UPDATE", ['b' => $copy['book_id'], 'u' => $uid]);
                    $pending = $db->fetch("SELECT id FROM borrowing_requests WHERE book_id = :b AND user_id = :u AND status = 'pending' FOR UPDATE", ['b' => $copy['book_id'], 'u' => $uid]);
                    $loanId = self::createLoan($uid, (int) $copy['id'], ['available'], $pending ? (int) $pending['id'] : null, $own ? (int) $own['id'] : null);
                    if ($own) {
                        HoldService::close((int) $own['id'], 'fulfilled', 'Checked out at desk', Auth::id(), $loanId);
                    }
                    if ($pending) {
                        $db->query("UPDATE borrowing_requests SET status = 'checked_out', active_book_id = NULL, copy_id = :c, loan_id = :l, processed_by = :s, processed_at = :n WHERE id = :id",
                            ['c' => $copy['id'], 'l' => $loanId, 's' => Auth::id(), 'n' => Clock::nowSql(), 'id' => $pending['id']]);
                    }
                    return $loanId;
                default:
                    throw new BusinessException("Copy {$copy['barcode']} is " . str_replace('_', ' ', $copy['status']) . ' and cannot be checked out.');
            }
        });
    }

    public static function findStudent(string $identifier): array
    {
        $s = Database::get()->fetch(
            "SELECT u.*, sp.student_no FROM users u JOIN student_profiles sp ON sp.user_id = u.id
             WHERE u.role = 'student' AND (sp.student_no = :a OR u.username = :b OR u.email = :c) LIMIT 1",
            ['a' => trim($identifier), 'b' => trim($identifier), 'c' => trim($identifier)]);
        if (!$s) {
            throw new BusinessException("No student found for \"$identifier\".");
        }
        return $s;
    }

    /** Create the loan row with a rule snapshot. open_copy_id UNIQUE prevents double checkout. */
    private static function createLoan(int $userId, int $copyId, array $expectFrom, ?int $requestId, ?int $reservationId): int
    {
        $db = Database::get();
        $copy = CopyStatusService::lock($copyId);
        $rule = PolicyService::ruleForUserBook($userId, (int) $copy['book_id']);
        $due = PolicyService::dueDate(Clock::now(), (int) $rule['loan_days']);
        try {
            $loanId = $db->insert('loans', [
                'user_id' => $userId, 'copy_id' => $copyId, 'open_copy_id' => $copyId, 'request_id' => $requestId,
                'reservation_id' => $reservationId, 'rule_id' => $rule['id'], 'checked_out_at' => Clock::nowSql(),
                'due_at' => $due->format('Y-m-d H:i:s'), 'status' => 'borrowed', 'fine_per_day' => $rule['fine_per_day'],
                'grace_days' => $rule['grace_days'], 'max_fine' => $rule['max_fine'], 'max_renewals' => $rule['max_renewals'],
                'renewal_days' => $rule['renewal_days'], 'checked_out_by' => Auth::id(), 'created_at' => Clock::nowSql(),
            ]);
        } catch (\PDOException $e) {
            if ($e->getCode() === '23000') {
                throw new BusinessException("Copy {$copy['barcode']} is already on an open loan.");
            }
            throw $e;
        }
        CopyStatusService::change($copyId, 'borrowed', "Checked out (loan #$loanId)", 'loan', $loanId, $expectFrom);
        $title = $db->fetchColumn('SELECT title FROM books WHERE id = :b', ['b' => $copy['book_id']]);
        AuditService::log('loan.checkout', 'loan', $loanId, "Checked out {$copy['barcode']} \"$title\" to user #$userId, due " . $due->format('Y-m-d'));
        NotificationService::notify($userId, 'loan', 'Book checked out',
            "You borrowed \"$title\". It is due on " . fmt_date($due->format('Y-m-d')) . '.', '/student/loans', 'loan-out:' . $loanId);
        return $loanId;
    }

    // ================================================================ RETURNS

    /**
     * Process a return.
     * @param string $outcome normal | damaged | lost
     * @return array ['loan_id', 'fine_cents', 'days_late', 'hold_id']
     */
    public static function returnLoan(int $loanId, string $condition = 'good', string $outcome = 'normal', int $damageCents = 0, string $notes = ''): array
    {
        if (!in_array($outcome, ['normal', 'damaged', 'lost'], true)) {
            throw new BusinessException('Invalid return outcome.');
        }
        if (!in_array($condition, ['new', 'good', 'fair', 'poor', 'damaged'], true)) {
            throw new BusinessException('Invalid condition.');
        }
        return Database::get()->transaction(function (Database $db) use ($loanId, $condition, $outcome, $damageCents, $notes): array {
            $loan = $db->fetch('SELECT * FROM loans WHERE id = :id FOR UPDATE', ['id' => $loanId]);
            if (!$loan || $loan['returned_at'] !== null || !in_array($loan['status'], ['borrowed', 'overdue'], true)) {
                throw new BusinessException('This loan is not open (it may already have been returned).');
            }
            $copy = CopyStatusService::lock((int) $loan['copy_id']);
            $now = Clock::now();

            if ($outcome === 'lost') {
                self::markLostInTx($loan, $notes ?: 'Declared lost at return desk');
                return ['loan_id' => $loanId, 'fine_cents' => 0, 'days_late' => 0, 'hold_id' => null];
            }

            $fineCents = FineService::syncOverdue($loan, true, $now);
            $daysLate = PolicyService::daysLate($loan['due_at'], $now);
            $db->query("UPDATE loans SET returned_at = :n, status = 'returned', open_copy_id = NULL, checked_in_by = :s WHERE id = :id",
                ['n' => $now->format('Y-m-d H:i:s'), 's' => Auth::id(), 'id' => $loanId]);

            $holdId = null;
            if ($outcome === 'damaged' || $condition === 'damaged') {
                $db->query("UPDATE book_copies SET `condition` = 'damaged' WHERE id = :id", ['id' => $copy['id']]);
                CopyStatusService::change((int) $copy['id'], 'damaged', "Returned damaged (loan #$loanId)", 'loan', $loanId);
                if ($damageCents > 0) {
                    FineService::chargeDamage($loan, $damageCents, $notes);
                    $fineCents += $damageCents;
                }
            } else {
                $db->query('UPDATE book_copies SET `condition` = :c WHERE id = :id', ['c' => $condition, 'id' => $copy['id']]);
                $holdId = HoldService::routeCopy((int) $copy['id'], Auth::id(), "Returned (loan #$loanId)");
            }
            $db->insert('return_records', [
                'loan_id' => $loanId, 'returned_at' => $now->format('Y-m-d H:i:s'), 'condition_before' => $copy['condition'],
                'condition_after' => $condition, 'outcome' => ($outcome === 'damaged' || $condition === 'damaged') ? 'damaged' : 'normal',
                'days_late' => $daysLate, 'fine_assessed' => Money::toDecimal($fineCents), 'notes' => $notes ? mb_substr($notes, 0, 255) : null,
                'received_by' => Auth::id(), 'created_at' => Clock::nowSql(),
            ]);
            $title = $db->fetchColumn('SELECT title FROM books WHERE id = :b', ['b' => $copy['book_id']]);
            AuditService::log('loan.return', 'loan', $loanId, "Returned {$copy['barcode']} \"$title\"; $daysLate day(s) late; fine " . Money::format($fineCents, true));
            NotificationService::notify((int) $loan['user_id'], 'loan', 'Book returned',
                "We received \"$title\"." . ($fineCents > 0 ? ' Charges on this loan: ' . Money::format($fineCents, true) . '.' : ' Thank you!'),
                '/student/loans?tab=history', 'loan-return:' . $loanId);
            return ['loan_id' => $loanId, 'fine_cents' => $fineCents, 'days_late' => $daysLate, 'hold_id' => $holdId];
        });
    }

    public static function openLoanByBarcode(string $barcode): array
    {
        $loan = Database::get()->fetch(
            "SELECT l.* FROM loans l JOIN book_copies c ON c.id = l.copy_id
             WHERE (c.barcode = :b OR c.accession_no = :a) AND l.returned_at IS NULL AND l.status IN ('borrowed','overdue')",
            ['b' => trim($barcode), 'a' => trim($barcode)]);
        if (!$loan) {
            throw new BusinessException("No open loan found for barcode \"$barcode\".");
        }
        return $loan;
    }

    public static function markLost(int $loanId, string $note = ''): void
    {
        Database::get()->transaction(function (Database $db) use ($loanId, $note): void {
            $loan = $db->fetch('SELECT * FROM loans WHERE id = :id FOR UPDATE', ['id' => $loanId]);
            if (!$loan || $loan['returned_at'] !== null || !in_array($loan['status'], ['borrowed', 'overdue'], true)) {
                throw new BusinessException('Only open loans can be declared lost.');
            }
            self::markLostInTx($loan, $note ?: 'Declared lost');
        });
    }

    private static function markLostInTx(array $loan, string $note): void
    {
        $db = Database::get();
        FineService::syncOverdue($loan, true);
        $db->query("UPDATE loans SET status = 'lost', returned_at = NULL, open_copy_id = NULL, checked_in_by = :s WHERE id = :id",
            ['s' => Auth::id(), 'id' => $loan['id']]);
        CopyStatusService::change((int) $loan['copy_id'], 'lost', $note, 'loan', (int) $loan['id']);
        $total = FineService::chargeLost($loan);
        $db->insert('return_records', [
            'loan_id' => $loan['id'], 'returned_at' => Clock::nowSql(), 'condition_after' => 'lost', 'outcome' => 'lost',
            'days_late' => PolicyService::daysLate($loan['due_at'], Clock::now()), 'fine_assessed' => Money::toDecimal($total),
            'notes' => mb_substr($note, 0, 255), 'received_by' => Auth::id(), 'created_at' => Clock::nowSql(),
        ]);
        AuditService::log('loan.lost', 'loan', (int) $loan['id'], "Declared lost; charge " . Money::format($total, true));
        NotificationService::notify((int) $loan['user_id'], 'fine', 'Item declared lost',
            'A borrowed item was recorded as lost. A replacement charge of ' . Money::format($total, true) . ' was added to your account.',
            '/student/fines', 'loan-lost:' . $loan['id']);
    }

    /**
     * A lost/missing copy has been found. Puts it back into circulation (next hold or shelf) and,
     * if configured, reverses the unpaid part of the lost-item charge from its last loan.
     */
    public static function copyFound(int $copyId, string $note = ''): void
    {
        Database::get()->transaction(function (Database $db) use ($copyId, $note): void {
            $copy = CopyStatusService::lock($copyId);
            if (!in_array($copy['status'], ['lost', 'missing'], true)) {
                throw new BusinessException('Only lost or missing copies can be marked as found.');
            }
            $loan = $db->fetch("SELECT * FROM loans WHERE copy_id = :c AND status = 'lost' ORDER BY id DESC LIMIT 1 FOR UPDATE", ['c' => $copyId]);
            if ($loan && Settings::get('refund_lost_fee_on_found', true)) {
                $fine = $db->fetch("SELECT * FROM fines WHERE auto_key = :k FOR UPDATE", ['k' => 'lost:' . $loan['id']]);
                if ($fine && FineService::balanceCents($fine) > 0 && in_array($fine['status'], ['unpaid', 'partially_paid', 'disputed'], true)) {
                    if (Money::toCents($fine['amount_paid']) === 0) {
                        FineService::reverse((int) $fine['id'], 'Lost item found and returned');
                    } else {
                        FineService::waive((int) $fine['id'], null, 'Lost item found; unpaid balance waived');
                    }
                }
                $db->query("UPDATE loans SET status = 'returned', returned_at = :n WHERE id = :id", ['n' => Clock::nowSql(), 'id' => $loan['id']]);
            }
            $db->insert('inventory_logs', ['copy_id' => $copyId, 'book_id' => $copy['book_id'], 'action' => 'found',
                'details' => mb_substr('Copy found' . ($note ? ": $note" : ''), 0, 500), 'performed_by' => Auth::id(), 'created_at' => Clock::nowSql()]);
            HoldService::routeCopy($copyId, Auth::id(), 'Found' . ($note ? ": $note" : ''));
            AuditService::log('copy.found', 'copy', $copyId, "Copy {$copy['barcode']} found");
        });
    }

    // ================================================================ RENEWALS

    /** Renewal check without side effects. Returns list of reasons it is refused. */
    public static function renewalBlockers(array $loan): array
    {
        $db = Database::get();
        $reasons = [];
        if (!in_array($loan['status'], ['borrowed', 'overdue'], true) || $loan['returned_at'] !== null) {
            return ['This loan is not open.'];
        }
        if ((int) $loan['renewal_count'] >= (int) $loan['max_renewals']) {
            $reasons[] = "Renewal limit reached ({$loan['renewal_count']} of {$loan['max_renewals']}).";
        }
        $bookId = (int) $db->fetchColumn('SELECT book_id FROM book_copies WHERE id = :c', ['c' => $loan['copy_id']]);
        $waiting = (int) $db->fetchColumn("SELECT COUNT(*) FROM reservations WHERE book_id = :b AND status = 'waiting' AND user_id <> :u", ['b' => $bookId, 'u' => $loan['user_id']]);
        $free = (int) $db->fetchColumn("SELECT COUNT(*) FROM book_copies WHERE book_id = :b AND status = 'available'", ['b' => $bookId]);
        if ($waiting > $free) {
            $reasons[] = 'Another borrower has reserved this title.';
        }
        if (strtotime($loan['due_at']) < Clock::now()->getTimestamp() && !Settings::get('allow_renew_overdue', false)) {
            $reasons[] = 'Overdue items cannot be renewed — please return the item.';
        }
        foreach (PolicyService::blockers((int) $loan['user_id'], 'renew', false) as $b) {
            $reasons[] = $b;
        }
        return $reasons;
    }

    /** Renew a loan. Students: $override=false and $actorId must own the loan. Staff may override with a reason. */
    public static function renew(int $loanId, int $actorId, bool $isStaff, bool $override = false, string $reason = ''): string
    {
        return Database::get()->transaction(function (Database $db) use ($loanId, $actorId, $isStaff, $override, $reason): string {
            $loan = $db->fetch('SELECT * FROM loans WHERE id = :id FOR UPDATE', ['id' => $loanId]);
            if (!$loan || (!$isStaff && (int) $loan['user_id'] !== $actorId)) {
                throw new BusinessException('Loan not found.');
            }
            $blockers = self::renewalBlockers($loan);
            if ($blockers && !($isStaff && $override)) {
                throw new BusinessException('Renewal not allowed: ' . implode(' ', $blockers));
            }
            if ($override && trim($reason) === '') {
                throw new BusinessException('A reason is required to override renewal rules.');
            }
            if (!in_array($loan['status'], ['borrowed', 'overdue'], true)) {
                throw new BusinessException('This loan is not open.');
            }
            // Close the current overdue period (if any) before moving the due date.
            if (strtotime($loan['due_at']) < Clock::now()->getTimestamp()) {
                FineService::syncOverdue($loan, true);
            }
            $base = max(Clock::now(), new \DateTimeImmutable($loan['due_at']));
            $newDue = PolicyService::dueDate($base, (int) $loan['renewal_days']);
            $db->query("UPDATE loans SET due_at = :d, renewal_count = renewal_count + 1, status = 'borrowed', last_reminder_at = NULL WHERE id = :id",
                ['d' => $newDue->format('Y-m-d H:i:s'), 'id' => $loanId]);
            $copy = CopyStatusService::lock((int) $loan['copy_id']);
            if ($copy['status'] === 'overdue') {
                CopyStatusService::change((int) $loan['copy_id'], 'borrowed', 'Renewed', 'loan', $loanId);
            }
            $db->insert('loan_renewals', ['loan_id' => $loanId, 'old_due_at' => $loan['due_at'], 'new_due_at' => $newDue->format('Y-m-d H:i:s'),
                'renewed_by' => $actorId, 'is_override' => $override && $blockers ? 1 : 0, 'reason' => $reason ? mb_substr($reason, 0, 255) : null,
                'created_at' => Clock::nowSql()]);
            AuditService::log('loan.renew', 'loan', $loanId, 'Renewed to ' . $newDue->format('Y-m-d') . ($override && $blockers ? " (override: $reason)" : ''), null, null, $actorId);
            NotificationService::notify((int) $loan['user_id'], 'loan', 'Loan renewed',
                'Your loan was renewed. New due date: ' . fmt_date($newDue->format('Y-m-d')) . '.', '/student/loans', 'loan-renew:' . $loanId . ':' . ((int) $loan['renewal_count'] + 1));
            return $newDue->format('Y-m-d H:i:s');
        });
    }

    // ================================================================ OVERDUE PROCESSING (cron)

    /** Mark overdue loans/copies and accrue fines. Idempotent: safe to run any number of times. */
    public static function processOverdues(): array
    {
        $db = Database::get();
        $rows = $db->fetchAll("SELECT id FROM loans WHERE returned_at IS NULL AND status IN ('borrowed','overdue') AND due_at < :n", ['n' => Clock::nowSql()]);
        $marked = 0;
        $fined = 0;
        foreach ($rows as $row) {
            $db->transaction(function (Database $db) use ($row, &$marked, &$fined): void {
                $loan = $db->fetch("SELECT * FROM loans WHERE id = :id AND returned_at IS NULL AND status IN ('borrowed','overdue') FOR UPDATE", ['id' => $row['id']]);
                if (!$loan) {
                    return;
                }
                if ($loan['status'] === 'borrowed') {
                    $db->query("UPDATE loans SET status = 'overdue' WHERE id = :id", ['id' => $loan['id']]);
                    $copy = CopyStatusService::lock((int) $loan['copy_id']);
                    if ($copy['status'] === 'borrowed') {
                        CopyStatusService::change((int) $loan['copy_id'], 'overdue', 'Past due date', 'loan', (int) $loan['id'], null, null);
                    }
                    $marked++;
                }
                if (FineService::syncOverdue($loan) > 0) {
                    $fined++;
                }
            });
        }
        return ['marked' => $marked, 'fines_updated' => $fined];
    }

    /** Due-soon and overdue reminders, one per loan per day at most (dedupe key). */
    public static function sendReminders(): int
    {
        $db = Database::get();
        $sent = 0;
        $days = (int) Settings::get('due_soon_days', 2);
        $today = Clock::now()->format('Y-m-d');
        $soon = $db->fetchAll(
            "SELECT l.*, b.title FROM loans l JOIN book_copies c ON c.id = l.copy_id JOIN books b ON b.id = c.book_id
             WHERE l.returned_at IS NULL AND l.status = 'borrowed' AND l.due_at BETWEEN :n AND :until",
            ['n' => Clock::nowSql(), 'until' => Clock::now()->modify("+$days days")->format('Y-m-d 23:59:59')]);
        foreach ($soon as $l) {
            if (NotificationService::notify((int) $l['user_id'], 'due', 'Book due soon',
                "\"{$l['title']}\" is due on " . fmt_date($l['due_at']) . '. Renew it online if eligible, or return it on time.',
                '/student/loans', 'due-soon:' . $l['id'] . ':' . substr($l['due_at'], 0, 10))) {
                $sent++;
            }
        }
        $interval = max(1, (int) Settings::get('overdue_reminder_interval_days', 3));
        $over = $db->fetchAll(
            "SELECT l.*, b.title FROM loans l JOIN book_copies c ON c.id = l.copy_id JOIN books b ON b.id = c.book_id
             WHERE l.returned_at IS NULL AND l.status = 'overdue'");
        foreach ($over as $l) {
            $daysOver = (int) floor((Clock::now()->getTimestamp() - strtotime($l['due_at'])) / 86400);
            $bucket = intdiv(max(0, $daysOver), $interval);
            if (NotificationService::notify((int) $l['user_id'], 'due', 'Overdue book',
                "\"{$l['title']}\" was due on " . fmt_date($l['due_at']) . '. Overdue fines are accruing — please return it as soon as possible.',
                '/student/loans', 'overdue:' . $l['id'] . ':' . $bucket)) {
                $db->query('UPDATE loans SET last_reminder_at = :n WHERE id = :id', ['n' => Clock::nowSql(), 'id' => $l['id']]);
                $sent++;
            }
        }
        unset($today);
        return $sent;
    }
}
