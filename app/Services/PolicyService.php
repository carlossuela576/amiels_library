<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\BusinessException;
use App\Core\Clock;
use App\Core\Database;
use App\Core\Money;
use App\Core\Settings;
use DateTimeImmutable;

/**
 * Circulation policy: rule resolution (borrower category × collection type, most specific wins),
 * open-day / holiday calendar, due-date calculation, fine computation and borrower eligibility.
 */
final class PolicyService
{
    private static array $holidayCache = [];

    /** Resolve the most specific rule. Falls back to built-in defaults if no row exists. */
    public static function rule(?int $categoryId, ?int $collectionTypeId): array
    {
        $row = Database::get()->fetch(
            'SELECT * FROM circulation_rules
             WHERE (borrower_category_id = :c OR borrower_category_id IS NULL)
               AND (collection_type_id = :t OR collection_type_id IS NULL)
             ORDER BY (borrower_category_id IS NOT NULL) + (collection_type_id IS NOT NULL) DESC,
                      (borrower_category_id IS NOT NULL) DESC
             LIMIT 1',
            ['c' => $categoryId, 't' => $collectionTypeId]
        );
        return $row ?? [
            'id' => null, 'loan_days' => 7, 'max_items' => 3, 'max_renewals' => 1, 'renewal_days' => 7,
            'fine_per_day' => '5.00', 'grace_days' => 0, 'max_fine' => null, 'holds_allowed' => 1, 'max_holds' => 3,
        ];
    }

    public static function ruleForUserBook(int $userId, int $bookId): array
    {
        $db = Database::get();
        $cat = $db->fetchColumn('SELECT borrower_category_id FROM student_profiles WHERE user_id = :u', ['u' => $userId]);
        $ct = $db->fetchColumn('SELECT collection_type_id FROM books WHERE id = :b', ['b' => $bookId]);
        return self::rule($cat === null ? null : (int) $cat, $ct === null ? null : (int) $ct);
    }

    /** Max items for a borrower: the general rule for their category (collection = any). */
    public static function maxItemsFor(int $userId): int
    {
        $cat = Database::get()->fetchColumn('SELECT borrower_category_id FROM student_profiles WHERE user_id = :u', ['u' => $userId]);
        return (int) self::rule($cat === null ? null : (int) $cat, null)['max_items'];
    }

    // ---------------------------------------------------------------- calendar

    public static function isOpenDay(DateTimeImmutable $day): bool
    {
        $openDays = Settings::get('open_days', [1, 2, 3, 4, 5, 6]);
        if (!in_array((int) $day->format('N'), array_map('intval', (array) $openDays), true)) {
            return false;
        }
        return !self::isHoliday($day);
    }

    public static function isHoliday(DateTimeImmutable $day): bool
    {
        $d = $day->format('Y-m-d');
        if (!array_key_exists($d, self::$holidayCache)) {
            self::$holidayCache[$d] = (int) Database::get()->fetchColumn(
                'SELECT COUNT(*) FROM holidays WHERE :d BETWEEN start_date AND end_date', ['d' => $d]) > 0;
        }
        return self::$holidayCache[$d];
    }

    public static function clearCache(): void
    {
        self::$holidayCache = [];
    }

    public static function nextOpenDay(DateTimeImmutable $day): DateTimeImmutable
    {
        for ($i = 0; $i < 366 && !self::isOpenDay($day); $i++) {
            $day = $day->modify('+1 day');
        }
        return $day;
    }

    /** Due date = start + N days, pushed forward to the next open day, due at closing time. */
    public static function dueDate(DateTimeImmutable $from, int $days): DateTimeImmutable
    {
        $due = self::nextOpenDay($from->setTime(0, 0)->modify("+{$days} days"));
        [$h, $m] = array_map('intval', explode(':', (string) Settings::get('due_time', '17:00')) + [1 => 0]);
        return $due->setTime($h, $m);
    }

    /** Pickup deadline N open days from now (end of day). */
    public static function pickupDeadline(int $days): DateTimeImmutable
    {
        $d = Clock::today();
        $added = 0;
        while ($added < $days) {
            $d = $d->modify('+1 day');
            if (self::isOpenDay($d)) {
                $added++;
            }
        }
        return $d->setTime(23, 59, 59);
    }

    // ---------------------------------------------------------------- fines

    /** Calendar (or open) days late between due date and the given moment. */
    public static function daysLate(string $dueAt, DateTimeImmutable $at): int
    {
        $due = new DateTimeImmutable($dueAt);
        if ($at <= $due) {
            return 0;
        }
        $start = $due->setTime(0, 0);
        $end = $at->setTime(0, 0);
        $days = (int) $start->diff($end)->days;
        if ($days === 0) {
            return $end > $start ? 1 : 0; // same day after due time: not yet a full day late
        }
        if (Settings::get('skip_closed_days_in_fines', true)) {
            $open = 0;
            for ($d = $start->modify('+1 day'); $d <= $end; $d = $d->modify('+1 day')) {
                if (self::isOpenDay($d)) {
                    $open++;
                }
            }
            return $open;
        }
        return $days;
    }

    /**
     * Overdue fine in cents for a loan snapshot. Grace days: no charge if returned within grace;
     * once grace is exceeded every late day is charged (Koha convention). Capped by max fine
     * and optionally by the copy's replacement cost.
     */
    public static function overdueFineCents(array $loan, DateTimeImmutable $at, ?string $copyCost = null): array
    {
        $days = self::daysLate($loan['due_at'], $at);
        if ($days <= (int) $loan['grace_days']) {
            return [0, $days];
        }
        $amount = $days * Money::toCents($loan['fine_per_day']);
        $cap = $loan['max_fine'] !== null ? Money::toCents($loan['max_fine']) : Money::toCents((string) Settings::get('max_fine_default', '0'));
        if ($cap > 0) {
            $amount = min($amount, $cap);
        }
        if (Settings::get('cap_fine_at_item_cost', false) && $copyCost !== null && Money::toCents($copyCost) > 0) {
            $amount = min($amount, Money::toCents($copyCost));
        }
        return [$amount, $days];
    }

    // ---------------------------------------------------------------- eligibility

    /**
     * Reasons the borrower cannot take new loans / requests / holds. Empty array = eligible.
     * @param string $for 'request' | 'checkout' | 'hold' | 'renew' | 'appointment'
     */
    public static function blockers(int $userId, string $for = 'request', bool $countLimit = true, int $excludeRequestId = 0): array
    {
        $db = Database::get();
        $u = $db->fetch('SELECT id, role, status, email_verified_at FROM users WHERE id = :id', ['id' => $userId]);
        if (!$u || $u['role'] !== 'student') {
            return ['This account is not a borrower account.'];
        }
        $reasons = [];
        if ($u['status'] === 'suspended') {
            $reasons[] = 'The account is suspended.';
        } elseif ($u['status'] === 'archived') {
            $reasons[] = 'The account is archived.';
        } elseif ($u['status'] === 'pending') {
            $reasons[] = 'The account is awaiting approval.';
        }
        if (Settings::get('require_email_verification', false) && $u['email_verified_at'] === null) {
            $reasons[] = 'The e-mail address has not been verified.';
        }
        if ($for === 'appointment') {
            $limit = (int) Settings::get('no_show_limit', 3);
            if ($limit > 0) {
                $since = Clock::now()->modify('-' . (int) Settings::get('no_show_window_days', 60) . ' days')->format('Y-m-d H:i:s');
                $ns = (int) $db->fetchColumn("SELECT COUNT(*) FROM appointments WHERE user_id = :u AND status = 'no_show' AND start_at >= :s",
                    ['u' => $userId, 's' => $since]);
                if ($ns >= $limit) {
                    $reasons[] = "Booking is paused after $ns missed appointments. Please contact the library.";
                }
            }
            return $reasons;
        }
        if (Settings::get('block_on_overdue', true)) {
            $overdue = (int) $db->fetchColumn(
                "SELECT COUNT(*) FROM loans WHERE user_id = :u AND returned_at IS NULL AND status IN ('borrowed','overdue') AND due_at < :n",
                ['u' => $userId, 'n' => Clock::nowSql()]);
            if ($overdue > 0 && $for !== 'renew') {
                $reasons[] = "There " . ($overdue === 1 ? 'is 1 overdue item' : "are $overdue overdue items") . ' on the account.';
            }
        }
        $threshold = Money::toCents((string) Settings::get('max_outstanding_fine', '100.00'));
        $balance = FineService::collectibleBalanceCents($userId);
        if ($threshold >= 0 && $balance > $threshold) {
            $reasons[] = 'Outstanding fines (' . Money::format($balance, true) . ') exceed the limit of ' . Money::format($threshold, true) . '.';
        }
        if ($countLimit && in_array($for, ['request', 'checkout'], true)) {
            $max = self::maxItemsFor($userId);
            $count = self::itemsInUse($userId, $excludeRequestId);
            if ($count >= $max) {
                $reasons[] = "Borrowing limit reached ($count of $max items on loan, requested or awaiting pickup).";
            }
        }
        return $reasons;
    }

    /** Open loans + active requests + holds ready for pickup. */
    public static function itemsInUse(int $userId, int $excludeRequestId = 0): int
    {
        $db = Database::get();
        $loans = (int) $db->fetchColumn("SELECT COUNT(*) FROM loans WHERE user_id = :u AND returned_at IS NULL AND status IN ('borrowed','overdue')", ['u' => $userId]);
        $reqs = (int) $db->fetchColumn("SELECT COUNT(*) FROM borrowing_requests WHERE user_id = :u AND status IN ('pending','approved','ready_for_pickup') AND id <> :x",
            ['u' => $userId, 'x' => $excludeRequestId]);
        $holds = (int) $db->fetchColumn("SELECT COUNT(*) FROM reservations WHERE user_id = :u AND status = 'ready_for_pickup'", ['u' => $userId]);
        return $loans + $reqs + $holds;
    }

    public static function assertEligible(int $userId, string $for, bool $countLimit = true, int $excludeRequestId = 0): void
    {
        $b = self::blockers($userId, $for, $countLimit, $excludeRequestId);
        if ($b) {
            throw new BusinessException('Not eligible: ' . implode(' ', $b));
        }
    }
}
