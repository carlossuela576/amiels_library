<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Auth;
use App\Core\BusinessException;
use App\Core\Clock;
use App\Core\Database;
use App\Core\Money;

/** Manual payment recording with allocation to fines, partial payments, receipts and reversals. */
final class PaymentService
{
    public const METHODS = ['cash' => 'Cash', 'gcash' => 'GCash / e-wallet', 'bank_transfer' => 'Bank transfer', 'card' => 'Card', 'other' => 'Other'];

    /**
     * Record a payment. If $fineIds is empty the amount is allocated to the oldest collectible fines first.
     * Payments may never exceed the outstanding (collectible) balance of the selected fines.
     * @return int payment id
     */
    public static function record(int $userId, int $cents, string $method, ?string $reference = null,
        array $fineIds = [], ?string $notes = null): int
    {
        if ($cents <= 0) {
            throw new BusinessException('Payment amount must be greater than zero.');
        }
        if (!array_key_exists($method, self::METHODS)) {
            throw new BusinessException('Invalid payment method.');
        }
        if ($method !== 'cash' && trim((string) $reference) === '') {
            throw new BusinessException('A reference number is required for non-cash payments.');
        }
        return Database::get()->transaction(function (Database $db) use ($userId, $cents, $method, $reference, $fineIds, $notes): int {
            // Lock the borrower row to serialise concurrent payments for the same account.
            if (!$db->fetch("SELECT id FROM users WHERE id = :u AND role = 'student' FOR UPDATE", ['u' => $userId])) {
                throw new BusinessException('Student not found.');
            }
            $sql = "SELECT * FROM fines WHERE user_id = :u AND status IN ('accruing','unpaid','partially_paid')";
            $params = ['u' => $userId];
            if ($fineIds) {
                [$in, $p] = Database::in(array_map('intval', $fineIds), 'f');
                $sql .= " AND id IN $in";
                $params += $p;
            }
            $fines = $db->fetchAll($sql . ' ORDER BY is_final DESC, created_at, id FOR UPDATE', $params);
            if ($fineIds && count($fines) !== count(array_unique($fineIds))) {
                throw new BusinessException('Some selected fines are not payable (already settled, disputed or not on this account).');
            }
            $balance = array_sum(array_map([FineService::class, 'balanceCents'], $fines));
            if ($balance <= 0) {
                throw new BusinessException('There is no outstanding balance to pay.');
            }
            if ($cents > $balance) {
                throw new BusinessException('Payment of ' . Money::format($cents, true) . ' exceeds the outstanding balance of ' . Money::format($balance, true) . '.');
            }
            $receipt = 'OR-' . Clock::now()->format('Y') . '-' . str_pad((string) $db->nextSequence('receipt_' . Clock::now()->format('Y')), 6, '0', STR_PAD_LEFT);
            $paymentId = $db->insert('payments', [
                'receipt_no' => $receipt, 'user_id' => $userId, 'amount' => Money::toDecimal($cents), 'method' => $method,
                'reference_no' => $reference ?: null, 'status' => 'posted', 'notes' => $notes ? mb_substr($notes, 0, 255) : null,
                'paid_at' => Clock::nowSql(), 'processed_by' => Auth::id(), 'created_at' => Clock::nowSql(),
            ]);
            $remaining = $cents;
            foreach ($fines as $f) {
                if ($remaining <= 0) {
                    break;
                }
                $bal = FineService::balanceCents($f);
                if ($bal <= 0) {
                    continue;
                }
                $alloc = min($bal, $remaining);
                $db->insert('payment_allocations', ['payment_id' => $paymentId, 'fine_id' => $f['id'], 'amount' => Money::toDecimal($alloc)]);
                $db->query('UPDATE fines SET amount_paid = :p WHERE id = :id',
                    ['p' => Money::toDecimal(Money::toCents($f['amount_paid']) + $alloc), 'id' => $f['id']]);
                FineService::refreshStatus((int) $f['id']);
                $remaining -= $alloc;
            }
            AuditService::log('payment.record', 'payment', $paymentId, "Payment $receipt of " . Money::format($cents, true) . " ($method) for user #$userId");
            NotificationService::notify($userId, 'fine', 'Payment received',
                'We received your payment of ' . Money::format($cents, true) . ". Receipt no. $receipt.", '/student/payments', 'payment:' . $paymentId);
            return $paymentId;
        });
    }

    /** Reverse a posted payment; the allocated amounts are re-opened on each fine. */
    public static function reverse(int $paymentId, string $reason): void
    {
        if (trim($reason) === '') {
            throw new BusinessException('A reason is required to reverse a payment.');
        }
        Database::get()->transaction(function (Database $db) use ($paymentId, $reason): void {
            $p = $db->fetch('SELECT * FROM payments WHERE id = :id FOR UPDATE', ['id' => $paymentId]);
            if (!$p || $p['status'] !== 'posted') {
                throw new BusinessException('Only posted payments can be reversed.');
            }
            foreach ($db->fetchAll('SELECT * FROM payment_allocations WHERE payment_id = :p', ['p' => $paymentId]) as $a) {
                $f = $db->fetch('SELECT * FROM fines WHERE id = :id FOR UPDATE', ['id' => $a['fine_id']]);
                $newPaid = max(0, Money::toCents($f['amount_paid']) - Money::toCents($a['amount']));
                $db->query('UPDATE fines SET amount_paid = :p WHERE id = :id', ['p' => Money::toDecimal($newPaid), 'id' => $f['id']]);
                FineService::refreshStatus((int) $f['id']);
                $db->insert('fine_adjustments', ['fine_id' => $f['id'], 'type' => 'increase', 'amount' => $a['amount'],
                    'reason' => "Payment {$p['receipt_no']} reversed: " . mb_substr($reason, 0, 200), 'authorized_by' => Auth::id(), 'created_at' => Clock::nowSql()]);
            }
            $db->query("UPDATE payments SET status = 'reversed', reversed_by = :u, reversed_at = :n, reversal_reason = :r WHERE id = :id",
                ['u' => Auth::id(), 'n' => Clock::nowSql(), 'r' => mb_substr($reason, 0, 255), 'id' => $paymentId]);
            AuditService::log('payment.reverse', 'payment', $paymentId, "Reversed payment {$p['receipt_no']}: $reason", $p);
            NotificationService::notify((int) $p['user_id'], 'fine', 'Payment reversed',
                "Payment {$p['receipt_no']} was reversed. Reason: $reason", '/student/payments', 'payment-reverse:' . $paymentId);
        });
    }
}
