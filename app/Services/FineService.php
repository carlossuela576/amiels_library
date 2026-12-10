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
 * Fines. Automatic fines use a unique auto_key so repeated processing never duplicates a charge:
 *   overdue:{loanId}:{period}   (period increments if an overdue loan is renewed)
 *   lost:{loanId}
 *   damaged:{loanId}
 * All arithmetic is in integer cents.
 */
final class FineService
{
    public const TYPES = ['overdue' => 'Overdue', 'lost' => 'Lost item', 'damaged' => 'Damaged item', 'unreturned' => 'Unreturned item',
        'violation' => 'Library violation', 'appointment' => 'Appointment-related', 'other' => 'Other'];

    public const COLLECTIBLE = ['accruing', 'unpaid', 'partially_paid'];

    public static function balanceCents(array $fine): int
    {
        if (in_array($fine['status'], ['reversed'], true)) {
            return 0;
        }
        return Money::toCents($fine['amount']) - Money::toCents($fine['amount_paid']) - Money::toCents($fine['amount_waived']);
    }

    /** Balance that can be collected / counts toward blocking (disputed fines excluded). */
    public static function collectibleBalanceCents(int $userId): int
    {
        $rows = Database::get()->fetchAll(
            "SELECT amount, amount_paid, amount_waived, status FROM fines WHERE user_id = :u AND status IN ('accruing','unpaid','partially_paid')",
            ['u' => $userId]);
        return array_sum(array_map([self::class, 'balanceCents'], $rows));
    }

    /** Total outstanding including disputed (for display). */
    public static function outstandingCents(int $userId): int
    {
        $rows = Database::get()->fetchAll(
            "SELECT amount, amount_paid, amount_waived, status FROM fines WHERE user_id = :u AND status IN ('accruing','unpaid','partially_paid','disputed')",
            ['u' => $userId]);
        return array_sum(array_map([self::class, 'balanceCents'], $rows));
    }

    /** Derive the status from amounts. Disputed / reversed are sticky. */
    public static function deriveStatus(array $f): string
    {
        if (in_array($f['status'], ['disputed', 'reversed'], true)) {
            return $f['status'];
        }
        $bal = self::balanceCents($f);
        $paid = Money::toCents($f['amount_paid']);
        $waived = Money::toCents($f['amount_waived']);
        if ($bal <= 0 && (int) $f['is_final'] === 1) {
            return $paid > 0 ? 'paid' : 'waived';
        }
        if ((int) $f['is_final'] === 0) {
            return 'accruing';
        }
        return ($paid > 0 || $waived > 0) ? 'partially_paid' : 'unpaid';
    }

    public static function refreshStatus(int $fineId): void
    {
        $db = Database::get();
        $f = $db->fetch('SELECT * FROM fines WHERE id = :id', ['id' => $fineId]);
        if ($f) {
            $db->query('UPDATE fines SET status = :s WHERE id = :id', ['s' => self::deriveStatus($f), 'id' => $fineId]);
        }
    }

    /**
     * Accrue / update the overdue fine of an open loan (idempotent). If $final, the fine is closed
     * (return, loss, renewal of an overdue loan). Returns the fine amount in cents.
     */
    public static function syncOverdue(array $loan, bool $final = false, ?\DateTimeImmutable $at = null): int
    {
        $db = Database::get();
        $at ??= Clock::now();
        $cost = $db->fetchColumn('SELECT acquisition_cost FROM book_copies WHERE id = :c', ['c' => $loan['copy_id']]);
        [$cents, $days] = PolicyService::overdueFineCents($loan, $at, $cost === null ? null : (string) $cost);
        $key = 'overdue:' . $loan['id'] . ':' . (int) $loan['renewal_count'];
        $existing = $db->fetch('SELECT * FROM fines WHERE auto_key = :k FOR UPDATE', ['k' => $key]);

        if ($existing && (int) $existing['is_final'] === 1) {
            return Money::toCents($existing['amount']); // already finalised — never touched again
        }
        if ($cents <= 0) {
            if ($existing) {
                // e.g. grace period: no charge; remove the accrual marker by zeroing
                $db->query("UPDATE fines SET amount = 0, days_late = :d, is_final = :f WHERE id = :id",
                    ['d' => $days, 'f' => $final ? 1 : 0, 'id' => $existing['id']]);
                if ($final && Money::toCents($existing['amount_paid']) === 0) {
                    $db->query("UPDATE fines SET status = 'reversed' WHERE id = :id", ['id' => $existing['id']]);
                } else {
                    self::refreshStatus((int) $existing['id']);
                }
            }
            return 0;
        }
        $title = $db->fetchColumn('SELECT b.title FROM book_copies c JOIN books b ON b.id = c.book_id WHERE c.id = :c', ['c' => $loan['copy_id']]);
        $desc = "Overdue: \"{$title}\" — $days day" . ($days === 1 ? '' : 's') . ' late';
        if ($existing) {
            // Never lower an amount below what was already paid.
            $cents = max($cents, Money::toCents($existing['amount_paid']) + Money::toCents($existing['amount_waived']));
            $db->query('UPDATE fines SET amount = :a, days_late = :d, description = :ds, is_final = :f WHERE id = :id',
                ['a' => Money::toDecimal($cents), 'd' => $days, 'ds' => $desc, 'f' => $final ? 1 : 0, 'id' => $existing['id']]);
            self::refreshStatus((int) $existing['id']);
        } else {
            $id = $db->insert('fines', [
                'user_id' => $loan['user_id'], 'loan_id' => $loan['id'], 'fine_type' => 'overdue', 'auto_key' => $key,
                'description' => $desc, 'amount' => Money::toDecimal($cents), 'status' => $final ? 'unpaid' : 'accruing',
                'is_final' => $final ? 1 : 0, 'days_late' => $days, 'created_at' => Clock::nowSql(),
            ]);
            self::refreshStatus($id);
            NotificationService::notify((int) $loan['user_id'], 'fine', 'Overdue fine started',
                "An overdue fine is accruing for \"{$title}\". Please return the item as soon as possible.",
                '/student/fines', 'fine-start:' . $key);
        }
        return $cents;
    }

    /** Lost item charge: replacement cost (copy cost or default) + processing fee. Idempotent per loan. */
    public static function chargeLost(array $loan, ?int $by = null): int
    {
        $db = Database::get();
        $copy = $db->fetch('SELECT c.acquisition_cost, c.barcode, b.title FROM book_copies c JOIN books b ON b.id = c.book_id WHERE c.id = :c',
            ['c' => $loan['copy_id']]);
        $replacement = $copy['acquisition_cost'] !== null && Money::toCents((string) $copy['acquisition_cost']) > 0
            ? Money::toCents((string) $copy['acquisition_cost'])
            : Money::toCents((string) Settings::get('default_replacement_cost', '500.00'));
        $fee = Money::toCents((string) Settings::get('lost_processing_fee', '50.00'));
        $total = $replacement + $fee;
        $db->query(
            'INSERT IGNORE INTO fines (user_id, loan_id, fine_type, auto_key, description, amount, status, is_final, created_by, created_at)
             VALUES (:u, :l, \'lost\', :k, :d, :a, \'unpaid\', 1, :by, :c)',
            ['u' => $loan['user_id'], 'l' => $loan['id'], 'k' => 'lost:' . $loan['id'],
             'd' => "Lost item: \"{$copy['title']}\" ({$copy['barcode']}) — replacement " . Money::format($replacement, true) . ' + processing ' . Money::format($fee, true),
             'a' => Money::toDecimal($total), 'by' => $by ?? Auth::id(), 'c' => Clock::nowSql()]);
        return $total;
    }

    public static function chargeDamage(array $loan, int $cents, string $note, ?int $by = null): ?int
    {
        if ($cents <= 0) {
            return null;
        }
        $db = Database::get();
        $title = $db->fetchColumn('SELECT b.title FROM book_copies c JOIN books b ON b.id = c.book_id WHERE c.id = :c', ['c' => $loan['copy_id']]);
        $db->query(
            'INSERT IGNORE INTO fines (user_id, loan_id, fine_type, auto_key, description, amount, status, is_final, created_by, created_at)
             VALUES (:u, :l, \'damaged\', :k, :d, :a, \'unpaid\', 1, :by, :c)',
            ['u' => $loan['user_id'], 'l' => $loan['id'], 'k' => 'damaged:' . $loan['id'],
             'd' => mb_substr("Damage to \"{$title}\"" . ($note ? ": $note" : ''), 0, 255),
             'a' => Money::toDecimal($cents), 'by' => $by ?? Auth::id(), 'c' => Clock::nowSql()]);
        return (int) $db->fetchColumn('SELECT id FROM fines WHERE auto_key = :k', ['k' => 'damaged:' . $loan['id']]);
    }

    /** Authorised manual charge by staff. */
    public static function manualCharge(int $userId, string $type, int $cents, string $description, ?int $loanId = null): int
    {
        if (!array_key_exists($type, self::TYPES) || $type === 'overdue') {
            throw new BusinessException('Invalid charge type for a manual charge.');
        }
        if ($cents <= 0) {
            throw new BusinessException('Charge amount must be greater than zero.');
        }
        $db = Database::get();
        $u = $db->fetch("SELECT id FROM users WHERE id = :id AND role = 'student'", ['id' => $userId]);
        if (!$u) {
            throw new BusinessException('Student not found.');
        }
        if ($loanId !== null && !$db->fetch('SELECT id FROM loans WHERE id = :l AND user_id = :u', ['l' => $loanId, 'u' => $userId])) {
            throw new BusinessException('The selected loan does not belong to this student.');
        }
        $id = $db->insert('fines', [
            'user_id' => $userId, 'loan_id' => $loanId, 'fine_type' => $type, 'description' => mb_substr($description, 0, 255),
            'amount' => Money::toDecimal($cents), 'status' => 'unpaid', 'is_final' => 1, 'created_by' => Auth::id(), 'created_at' => Clock::nowSql(),
        ]);
        AuditService::log('fine.charge', 'fine', $id, "Manual charge " . Money::format($cents, true) . " to user #$userId: $description");
        NotificationService::notify($userId, 'fine', 'New library charge', "A charge of " . Money::format($cents, true) . " was added: $description",
            '/student/fines', 'fine-new:' . $id);
        return $id;
    }

    /** Waive all or part of the remaining balance (documented authorisation). */
    public static function waive(int $fineId, ?int $cents, string $reason): void
    {
        if (trim($reason) === '') {
            throw new BusinessException('A reason is required to waive a fine.');
        }
        Database::get()->transaction(function (Database $db) use ($fineId, $cents, $reason): void {
            $f = $db->fetch('SELECT * FROM fines WHERE id = :id FOR UPDATE', ['id' => $fineId]);
            if (!$f || in_array($f['status'], ['reversed', 'paid', 'waived'], true)) {
                throw new BusinessException('This fine has no balance that can be waived.');
            }
            $bal = self::balanceCents($f);
            $cents ??= $bal;
            if ($cents <= 0 || $cents > $bal) {
                throw new BusinessException('Waiver must be greater than zero and not exceed the remaining balance of ' . Money::format($bal, true) . '.');
            }
            $newWaived = Money::toCents($f['amount_waived']) + $cents;
            $db->query('UPDATE fines SET amount_waived = :w WHERE id = :id', ['w' => Money::toDecimal($newWaived), 'id' => $fineId]);
            if ($f['status'] === 'disputed' && $cents === $bal) {
                $db->query("UPDATE fines SET status = 'unpaid' WHERE id = :id", ['id' => $fineId]);
            }
            self::refreshStatus($fineId);
            $db->insert('fine_adjustments', ['fine_id' => $fineId, 'type' => 'waiver', 'amount' => Money::toDecimal($cents),
                'old_amount' => $f['amount'], 'new_amount' => $f['amount'], 'reason' => mb_substr($reason, 0, 255),
                'authorized_by' => Auth::id(), 'created_at' => Clock::nowSql()]);
            AuditService::log('fine.waive', 'fine', $fineId, 'Waived ' . Money::format($cents, true) . ": $reason", $f);
            NotificationService::notify((int) $f['user_id'], 'fine', 'Fine waived',
                Money::format($cents, true) . " of the charge \"{$f['description']}\" was waived.", '/student/fines', 'fine-waive:' . $fineId . ':' . $newWaived);
        });
    }

    /** Reverse an incorrect charge. Requires that no posted payment is allocated to it. */
    public static function reverse(int $fineId, string $reason): void
    {
        if (trim($reason) === '') {
            throw new BusinessException('A reason is required to reverse a charge.');
        }
        Database::get()->transaction(function (Database $db) use ($fineId, $reason): void {
            $f = $db->fetch('SELECT * FROM fines WHERE id = :id FOR UPDATE', ['id' => $fineId]);
            if (!$f || $f['status'] === 'reversed') {
                throw new BusinessException('This charge cannot be reversed.');
            }
            if (Money::toCents($f['amount_paid']) > 0) {
                throw new BusinessException('Payments have been applied to this charge. Reverse those payments first.');
            }
            $db->query("UPDATE fines SET status = 'reversed', is_final = 1 WHERE id = :id", ['id' => $fineId]);
            $db->query("UPDATE fine_disputes SET status = 'accepted', resolution = 'Charge reversed', resolved_by = :u, resolved_at = :n WHERE fine_id = :f AND status = 'open'",
                ['u' => Auth::id(), 'n' => Clock::nowSql(), 'f' => $fineId]);
            $db->insert('fine_adjustments', ['fine_id' => $fineId, 'type' => 'reversal', 'amount' => $f['amount'],
                'old_amount' => $f['amount'], 'new_amount' => '0.00', 'reason' => mb_substr($reason, 0, 255),
                'authorized_by' => Auth::id(), 'created_at' => Clock::nowSql()]);
            AuditService::log('fine.reverse', 'fine', $fineId, "Reversed charge: $reason", $f);
            NotificationService::notify((int) $f['user_id'], 'fine', 'Charge reversed',
                "The charge \"{$f['description']}\" was reversed.", '/student/fines', 'fine-reverse:' . $fineId);
        });
    }

    // ------------------------------------------------------------------ disputes

    public static function openDispute(int $userId, int $fineId, string $reason): int
    {
        if (mb_strlen(trim($reason)) < 10) {
            throw new BusinessException('Please describe the reason for your dispute (at least 10 characters).');
        }
        return Database::get()->transaction(function (Database $db) use ($userId, $fineId, $reason): int {
            $f = $db->fetch('SELECT * FROM fines WHERE id = :id AND user_id = :u FOR UPDATE', ['id' => $fineId, 'u' => $userId]);
            if (!$f) {
                throw new BusinessException('Fine not found.');
            }
            if (!in_array($f['status'], self::COLLECTIBLE, true)) {
                throw new BusinessException('Only fines with an outstanding balance can be disputed.');
            }
            if ($db->fetchColumn("SELECT COUNT(*) FROM fine_disputes WHERE fine_id = :f AND status = 'open'", ['f' => $fineId])) {
                throw new BusinessException('A dispute for this fine is already open.');
            }
            $id = $db->insert('fine_disputes', ['fine_id' => $fineId, 'user_id' => $userId, 'reason' => $reason,
                'prior_status' => $f['status'], 'created_at' => Clock::nowSql()]);
            // Collection is suspended while disputed.
            $db->query("UPDATE fines SET status = 'disputed' WHERE id = :id", ['id' => $fineId]);
            $db->insert('fine_adjustments', ['fine_id' => $fineId, 'type' => 'dispute_hold', 'amount' => '0.00',
                'reason' => 'Dispute #' . $id . ' opened by borrower', 'authorized_by' => $userId, 'created_at' => Clock::nowSql()]);
            AuditService::log('fine.dispute_open', 'fine', $fineId, "Dispute #$id opened", null, null, $userId);
            NotificationService::notifyStaff('New fine dispute', "A borrower disputed the charge \"{$f['description']}\".",
                '/admin/fines/disputes', 'dispute-open:' . $id);
            return $id;
        });
    }

    /**
     * Resolve a dispute. accepted: waive $waiveCents (null = full balance); rejected: collection resumes.
     */
    public static function resolveDispute(int $disputeId, string $decision, string $resolution, ?int $waiveCents = null): void
    {
        if (!in_array($decision, ['accepted', 'rejected'], true)) {
            throw new BusinessException('Invalid decision.');
        }
        if (trim($resolution) === '') {
            throw new BusinessException('Please record the resolution.');
        }
        Database::get()->transaction(function (Database $db) use ($disputeId, $decision, $resolution, $waiveCents): void {
            $d = $db->fetch("SELECT * FROM fine_disputes WHERE id = :id AND status = 'open' FOR UPDATE", ['id' => $disputeId]);
            if (!$d) {
                throw new BusinessException('This dispute is not open.');
            }
            $fineId = (int) $d['fine_id'];
            $db->query("UPDATE fines SET status = 'unpaid' WHERE id = :id AND status = 'disputed'", ['id' => $fineId]);
            self::refreshStatus($fineId);
            $db->query('UPDATE fine_disputes SET status = :s, resolution = :r, resolved_by = :u, resolved_at = :n WHERE id = :id',
                ['s' => $decision, 'r' => mb_substr($resolution, 0, 255), 'u' => Auth::id(), 'n' => Clock::nowSql(), 'id' => $disputeId]);
            $db->insert('fine_adjustments', ['fine_id' => $fineId, 'type' => 'dispute_release', 'amount' => '0.00',
                'reason' => "Dispute #$disputeId $decision: " . mb_substr($resolution, 0, 200), 'authorized_by' => Auth::id(), 'created_at' => Clock::nowSql()]);
            if ($decision === 'accepted') {
                $f = $db->fetch('SELECT * FROM fines WHERE id = :id', ['id' => $fineId]);
                $bal = self::balanceCents($f);
                $amt = $waiveCents === null ? $bal : min($waiveCents, $bal);
                if ($amt > 0) {
                    self::waive($fineId, $amt, "Dispute #$disputeId accepted: $resolution");
                }
            }
            AuditService::log('fine.dispute_resolve', 'fine_dispute', $disputeId, "Dispute $decision: $resolution");
            NotificationService::notify((int) $d['user_id'], 'fine', 'Fine dispute ' . $decision,
                "Your dispute was $decision. $resolution", '/student/fines', 'dispute-resolve:' . $disputeId);
        });
    }

    public static function withdrawDispute(int $userId, int $disputeId): void
    {
        Database::get()->transaction(function (Database $db) use ($userId, $disputeId): void {
            $d = $db->fetch("SELECT * FROM fine_disputes WHERE id = :id AND user_id = :u AND status = 'open' FOR UPDATE",
                ['id' => $disputeId, 'u' => $userId]);
            if (!$d) {
                throw new BusinessException('This dispute is not open.');
            }
            $db->query("UPDATE fine_disputes SET status = 'withdrawn', resolved_at = :n WHERE id = :id", ['n' => Clock::nowSql(), 'id' => $disputeId]);
            $db->query("UPDATE fines SET status = 'unpaid' WHERE id = :id AND status = 'disputed'", ['id' => $d['fine_id']]);
            self::refreshStatus((int) $d['fine_id']);
        });
    }
}
