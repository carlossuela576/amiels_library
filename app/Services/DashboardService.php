<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Clock;
use App\Core\Database;

/** All dashboard figures come straight from live SQL — nothing is cached or hard-coded. */
final class DashboardService
{
    public static function admin(): array
    {
        $db = Database::get();
        $now = Clock::nowSql();
        $today = Clock::today()->format('Y-m-d');
        $tomorrow = Clock::today()->modify('+1 day')->format('Y-m-d');

        $copyCounts = array_column($db->fetchAll('SELECT status, COUNT(*) n FROM book_copies GROUP BY status'), 'n', 'status');
        $c = fn (string ...$s) => array_sum(array_map(fn ($x) => (int) ($copyCounts[$x] ?? 0), $s));

        $fines = $db->fetch("SELECT
              COALESCE(SUM(CASE WHEN status IN ('accruing','unpaid','partially_paid','disputed') THEN amount - amount_paid - amount_waived END),0) AS outstanding,
              COALESCE(SUM(CASE WHEN status IN ('accruing','unpaid') THEN amount - amount_paid - amount_waived END),0) AS unpaid,
              COALESCE(SUM(amount_waived),0) AS waived
            FROM fines WHERE status <> 'reversed'");

        return [
            'books' => [
                'titles'    => (int) $db->fetchColumn("SELECT COUNT(*) FROM books WHERE status = 'active'"),
                'copies'    => $c(...array_diff(CopyStatusService::STATUSES, ['archived', 'discarded'])),
                'available' => $c('available'),
                'borrowed'  => $c('borrowed', 'overdue'),
                'reserved'  => $c('reserved', 'requested', 'on_hold'),
                'lost'      => $c('lost', 'missing'),
                'damaged'   => $c('damaged', 'under_repair'),
                'archived'  => (int) $db->fetchColumn("SELECT COUNT(*) FROM books WHERE status = 'archived'"),
            ],
            'users' => [
                'students'  => (int) $db->fetchColumn("SELECT COUNT(*) FROM users WHERE role = 'student' AND status <> 'archived'"),
                'active'    => (int) $db->fetchColumn("SELECT COUNT(*) FROM users WHERE role = 'student' AND status = 'active'"),
                'suspended' => (int) $db->fetchColumn("SELECT COUNT(*) FROM users WHERE role = 'student' AND status = 'suspended'"),
                'pending'   => (int) $db->fetchColumn("SELECT COUNT(*) FROM users WHERE role = 'student' AND status = 'pending'"),
                'librarians'=> (int) $db->fetchColumn("SELECT COUNT(*) FROM users WHERE role = 'staff' AND status = 'active'"),
                'new30'     => (int) $db->fetchColumn("SELECT COUNT(*) FROM users WHERE role = 'student' AND created_at >= :d", ['d' => Clock::now()->modify('-30 days')->format('Y-m-d')]),
            ],
            'tx' => [
                'pending'      => (int) $db->fetchColumn("SELECT COUNT(*) FROM borrowing_requests WHERE status = 'pending'"),
                'awaiting'     => (int) $db->fetchColumn("SELECT COUNT(*) FROM borrowing_requests WHERE status IN ('approved','ready_for_pickup')")
                                + (int) $db->fetchColumn("SELECT COUNT(*) FROM reservations WHERE status = 'ready_for_pickup'"),
                'borrowed'     => (int) $db->fetchColumn("SELECT COUNT(*) FROM loans WHERE returned_at IS NULL AND status IN ('borrowed','overdue')"),
                'overdue'      => (int) $db->fetchColumn("SELECT COUNT(*) FROM loans WHERE returned_at IS NULL AND status IN ('borrowed','overdue') AND due_at < :n", ['n' => $now]),
                'returned'     => (int) $db->fetchColumn("SELECT COUNT(*) FROM loans WHERE status = 'returned'"),
                'today_out'    => (int) $db->fetchColumn('SELECT COUNT(*) FROM loans WHERE checked_out_at >= :a AND checked_out_at < :b', ['a' => $today, 'b' => $tomorrow]),
                'today_in'     => (int) $db->fetchColumn('SELECT COUNT(*) FROM loans WHERE returned_at >= :a AND returned_at < :b', ['a' => $today, 'b' => $tomorrow]),
                'holds_waiting'=> (int) $db->fetchColumn("SELECT COUNT(*) FROM reservations WHERE status = 'waiting'"),
            ],
            'money' => [
                'outstanding' => (string) $fines['outstanding'],
                'unpaid'      => (string) $fines['unpaid'],
                'waived'      => (string) $fines['waived'],
                'collected'   => (string) $db->fetchColumn("SELECT COALESCE(SUM(amount),0) FROM payments WHERE status = 'posted'"),
                'collected_month' => (string) $db->fetchColumn("SELECT COALESCE(SUM(amount),0) FROM payments WHERE status = 'posted' AND paid_at >= :m",
                    ['m' => Clock::today()->format('Y-m-01')]),
                'disputes'    => (int) $db->fetchColumn("SELECT COUNT(*) FROM fine_disputes WHERE status = 'open'"),
            ],
            'trend' => self::trend(),
            'top_books' => $db->fetchAll("SELECT b.id, b.title, COUNT(*) n FROM loans l JOIN book_copies c ON c.id = l.copy_id JOIN books b ON b.id = c.book_id
                                         GROUP BY b.id, b.title ORDER BY n DESC LIMIT 5"),
            'categories' => $db->fetchAll("SELECT COALESCE(cat.name,'Uncategorised') name, COUNT(*) n FROM loans l JOIN book_copies c ON c.id = l.copy_id
                                          JOIN books b ON b.id = c.book_id LEFT JOIN categories cat ON cat.id = b.category_id GROUP BY cat.name ORDER BY n DESC LIMIT 6"),
            'recent_tx' => $db->fetchAll("SELECT l.id, l.checked_out_at, l.returned_at, l.status, l.due_at, b.title, u.first_name, u.last_name, sp.student_no
                                         FROM loans l JOIN book_copies c ON c.id = l.copy_id JOIN books b ON b.id = c.book_id
                                         JOIN users u ON u.id = l.user_id LEFT JOIN student_profiles sp ON sp.user_id = u.id
                                         ORDER BY GREATEST(l.checked_out_at, COALESCE(l.returned_at, l.checked_out_at)) DESC LIMIT 8"),
            'recent_students' => $db->fetchAll("SELECT u.id, u.first_name, u.last_name, u.status, u.created_at, sp.student_no FROM users u
                                               JOIN student_profiles sp ON sp.user_id = u.id ORDER BY u.created_at DESC LIMIT 5"),
            'upcoming_appts' => $db->fetchAll("SELECT a.*, s.name service, r.name resource, u.first_name, u.last_name FROM appointments a
                                              JOIN appointment_services s ON s.id = a.service_id JOIN appointment_resources r ON r.id = a.resource_id
                                              JOIN users u ON u.id = a.user_id WHERE a.status IN ('pending','confirmed') AND a.start_at >= :n
                                              ORDER BY a.start_at LIMIT 5", ['n' => $now]),
            'attention' => $db->fetchAll("SELECT c.id, c.barcode, c.status, c.updated_at, b.title, b.id AS book_id FROM book_copies c JOIN books b ON b.id = c.book_id
                                         WHERE c.status IN ('damaged','missing','lost','under_repair','in_transit') ORDER BY c.updated_at DESC LIMIT 6"),
            'low_availability' => $db->fetchAll("SELECT b.id, b.title,
                    SUM(c.status = 'available') AS avail, COUNT(c.id) AS total,
                    (SELECT COUNT(*) FROM reservations r WHERE r.book_id = b.id AND r.status = 'waiting') AS waiting
                FROM books b JOIN book_copies c ON c.book_id = b.id AND c.status NOT IN ('archived','discarded','lost','missing')
                WHERE b.status = 'active' GROUP BY b.id, b.title
                HAVING avail = 0 OR waiting > avail ORDER BY waiting DESC, avail ASC LIMIT 6"),
        ];
    }

    /** Checkouts and returns per month for the last 6 months. */
    public static function trend(): array
    {
        $db = Database::get();
        $labels = $out = $in = [];
        for ($i = 5; $i >= 0; $i--) {
            $m = Clock::today()->modify('first day of this month')->modify("-$i months");
            $next = $m->modify('+1 month');
            $labels[] = $m->format('M Y');
            $out[] = (int) $db->fetchColumn('SELECT COUNT(*) FROM loans WHERE checked_out_at >= :a AND checked_out_at < :b', ['a' => $m->format('Y-m-d'), 'b' => $next->format('Y-m-d')]);
            $in[] = (int) $db->fetchColumn('SELECT COUNT(*) FROM loans WHERE returned_at >= :a AND returned_at < :b', ['a' => $m->format('Y-m-d'), 'b' => $next->format('Y-m-d')]);
        }
        return ['labels' => $labels, 'checkouts' => $out, 'returns' => $in];
    }

    public static function student(int $userId): array
    {
        $db = Database::get();
        $now = Clock::nowSql();
        $soonDays = (int) \App\Core\Settings::get('due_soon_days', 2);
        return [
            'borrowed' => (int) $db->fetchColumn("SELECT COUNT(*) FROM loans WHERE user_id = :u AND returned_at IS NULL AND status IN ('borrowed','overdue')", ['u' => $userId]),
            'due_soon' => (int) $db->fetchColumn("SELECT COUNT(*) FROM loans WHERE user_id = :u AND returned_at IS NULL AND status = 'borrowed' AND due_at BETWEEN :n AND :s",
                ['u' => $userId, 'n' => $now, 's' => Clock::now()->modify("+$soonDays days")->format('Y-m-d 23:59:59')]),
            'overdue' => (int) $db->fetchColumn("SELECT COUNT(*) FROM loans WHERE user_id = :u AND returned_at IS NULL AND status IN ('borrowed','overdue') AND due_at < :n", ['u' => $userId, 'n' => $now]),
            'pending' => (int) $db->fetchColumn("SELECT COUNT(*) FROM borrowing_requests WHERE user_id = :u AND status IN ('pending','approved','ready_for_pickup')", ['u' => $userId]),
            'holds' => (int) $db->fetchColumn("SELECT COUNT(*) FROM reservations WHERE user_id = :u AND status IN ('waiting','ready_for_pickup')", ['u' => $userId]),
            'appointments' => (int) $db->fetchColumn("SELECT COUNT(*) FROM appointments WHERE user_id = :u AND status IN ('pending','confirmed') AND start_at >= :n", ['u' => $userId, 'n' => $now]),
            'fines_cents' => FineService::outstandingCents($userId),
            'loans' => $db->fetchAll("SELECT l.*, b.title, b.id AS book_id, c.barcode FROM loans l JOIN book_copies c ON c.id = l.copy_id JOIN books b ON b.id = c.book_id
                                     WHERE l.user_id = :u AND l.returned_at IS NULL AND l.status IN ('borrowed','overdue') ORDER BY l.due_at", ['u' => $userId]),
            'recent' => $db->fetchAll("SELECT l.*, b.title FROM loans l JOIN book_copies c ON c.id = l.copy_id JOIN books b ON b.id = c.book_id
                                      WHERE l.user_id = :u ORDER BY l.checked_out_at DESC LIMIT 5", ['u' => $userId]),
            'ready' => $db->fetchAll("SELECT 'request' AS kind, r.id, b.title, r.pickup_deadline AS deadline FROM borrowing_requests r JOIN books b ON b.id = r.book_id
                                     WHERE r.user_id = :u AND r.status = 'ready_for_pickup'
                                     UNION ALL SELECT 'hold', h.id, b.title, h.pickup_expires_at FROM reservations h JOIN books b ON b.id = h.book_id
                                     WHERE h.user_id = :u2 AND h.status = 'ready_for_pickup'", ['u' => $userId, 'u2' => $userId]),
            'next_appts' => $db->fetchAll("SELECT a.*, s.name service, r.name resource FROM appointments a JOIN appointment_services s ON s.id = a.service_id
                                          JOIN appointment_resources r ON r.id = a.resource_id
                                          WHERE a.user_id = :u AND a.status IN ('pending','confirmed') AND a.start_at >= :n ORDER BY a.start_at LIMIT 3", ['u' => $userId, 'n' => $now]),
        ];
    }
}
