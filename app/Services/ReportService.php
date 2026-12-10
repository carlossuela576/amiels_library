<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Clock;
use App\Core\Database;
use App\Core\Money;

/**
 * Centralised report catalogue. Every report is a live SQL query with optional filters:
 * from / to (date range), status, category, q (search), mask (privacy masking for exports).
 */
final class ReportService
{
    public const GROUPS = [
        'Books' => [
            'catalog' => 'Complete book catalogue', 'available' => 'Available copies', 'borrowed' => 'Borrowed copies',
            'reserved' => 'Reserved / on-hold copies', 'overdue_books' => 'Overdue books', 'lost' => 'Lost & missing copies',
            'damaged' => 'Damaged & under repair', 'archived' => 'Archived titles', 'by_category' => 'Books by category',
            'most_borrowed' => 'Most borrowed titles', 'least_borrowed' => 'Least borrowed titles', 'inventory' => 'Inventory status summary',
            'acquisitions' => 'Acquisition records', 'stocktake' => 'Stocktaking discrepancies',
        ],
        'Students' => [
            'students' => 'Student list', 'recent_students' => 'Recently registered students', 'student_history' => 'Borrowing history per student',
            'students_overdue' => 'Students with overdue books', 'students_fines' => 'Students with outstanding fines', 'active_borrowers' => 'Most active borrowers',
        ],
        'Transactions' => [
            'loans' => 'Borrowing history', 'returns' => 'Return history', 'requests' => 'Borrowing requests', 'renewals' => 'Renewed books',
            'overdue_tx' => 'Overdue transactions', 'reservations' => 'Reservation history',
        ],
        'Financial' => [
            'fines' => 'Fines', 'payments' => 'Payment history', 'collections_daily' => 'Daily collections', 'collections_monthly' => 'Monthly collections',
            'balances' => 'Outstanding student balances', 'adjustments' => 'Waivers & adjustments',
        ],
        'Appointments' => [
            'appointments' => 'Appointments', 'utilization' => 'Resource utilisation',
        ],
    ];

    public const STATUS_OPTIONS = [
        'students' => ['active', 'suspended', 'pending', 'archived'],
        'requests' => ['pending', 'approved', 'rejected', 'ready_for_pickup', 'checked_out', 'cancelled', 'expired'],
        'fines' => ['accruing', 'unpaid', 'partially_paid', 'paid', 'waived', 'disputed', 'reversed'],
        'payments' => ['posted', 'reversed'],
        'appointments' => ['pending', 'confirmed', 'completed', 'cancelled', 'rejected', 'no_show'],
        'reservations' => ['waiting', 'ready_for_pickup', 'fulfilled', 'cancelled', 'expired', 'rejected'],
        'loans' => ['borrowed', 'overdue', 'returned', 'lost'],
    ];

    public static function title(string $key): ?string
    {
        foreach (self::GROUPS as $items) {
            if (isset($items[$key])) {
                return $items[$key];
            }
        }
        return null;
    }

    /** @return array{title:string, headers:array, rows:array, summary:array, numeric:array} */
    public static function run(string $key, array $f): array
    {
        $title = self::title($key);
        if ($title === null) {
            throw new \App\Core\BusinessException('Unknown report.');
        }
        $db = Database::get();
        $from = !empty($f['from']) ? $f['from'] . ' 00:00:00' : '1970-01-01 00:00:00';
        $to = !empty($f['to']) ? $f['to'] . ' 23:59:59' : '2999-12-31 23:59:59';
        $status = $f['status'] ?? '';
        $cat = (int) ($f['category'] ?? 0);
        $q = trim((string) ($f['q'] ?? ''));
        $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q) . '%';
        $mask = !empty($f['mask']);
        $p = [];
        $catSql = '';
        if ($cat) {
            $catSql = ' AND b.category_id = :cat';
            $p['cat'] = $cat;
        }
        $qBook = '';
        if ($q !== '') {
            $qBook = ' AND (b.title LIKE :q OR b.isbn LIKE :q2 OR c.barcode LIKE :q3)';
            $p += ['q' => $like, 'q2' => $like, 'q3' => $like];
        }
        $qUser = '';
        $pu = [];
        if ($q !== '') {
            $qUser = ' AND (u.first_name LIKE :uq OR u.last_name LIKE :uq2 OR sp.student_no LIKE :uq3 OR u.email LIKE :uq4)';
            $pu = ['uq' => $like, 'uq2' => $like, 'uq3' => $like, 'uq4' => $like];
        }
        $dr = ['from' => $from, 'to' => $to];
        $email = fn ($e) => $mask ? mask_email((string) $e) : $e;
        $phone = fn ($v) => $mask ? mask_phone($v) : $v;
        $copyCols = 'c.barcode, c.accession_no, b.title, cat.name AS category, l2.name AS location, c.shelf, c.`condition`, c.status';
        $copyJoin = 'FROM book_copies c JOIN books b ON b.id = c.book_id LEFT JOIN categories cat ON cat.id = b.category_id LEFT JOIN locations l2 ON l2.id = c.location_id';
        $copyHeaders = ['Barcode', 'Accession', 'Title', 'Category', 'Location', 'Shelf', 'Condition', 'Status'];
        $numeric = [];
        $summary = [];

        switch ($key) {
            case 'catalog':
                $qq = $q !== '' ? ' AND (b.title LIKE :q OR b.isbn LIKE :q2 OR b.call_number LIKE :q3)' : '';
                $rows = $db->fetchAll("SELECT b.id, b.isbn, b.title,
                        (SELECT GROUP_CONCAT(a.name SEPARATOR ', ') FROM book_authors ba JOIN authors a ON a.id = ba.author_id WHERE ba.book_id = b.id) AS authors,
                        pub.name AS publisher, b.publication_year, cat.name AS category, ct.name AS collection, b.status,
                        (SELECT COUNT(*) FROM book_copies x WHERE x.book_id = b.id AND x.status NOT IN ('archived','discarded')) AS copies,
                        (SELECT COUNT(*) FROM book_copies x WHERE x.book_id = b.id AND x.status = 'available') AS available
                    FROM books b LEFT JOIN publishers pub ON pub.id = b.publisher_id LEFT JOIN categories cat ON cat.id = b.category_id
                    JOIN collection_types ct ON ct.id = b.collection_type_id
                    WHERE b.created_at BETWEEN :from AND :to $catSql $qq ORDER BY b.title", $dr + $p);
                $headers = ['ID', 'ISBN', 'Title', 'Authors', 'Publisher', 'Year', 'Category', 'Collection', 'Status', 'Copies', 'Available'];
                $summary = ['Titles' => count($rows), 'Copies' => array_sum(array_column($rows, 'copies')), 'Available' => array_sum(array_column($rows, 'available'))];
                break;
            case 'available':
            case 'borrowed':
            case 'reserved':
            case 'lost':
            case 'damaged':
                $sets = ['available' => ['available'], 'borrowed' => ['borrowed', 'overdue'], 'reserved' => ['reserved', 'requested', 'on_hold'],
                    'lost' => ['lost', 'missing'], 'damaged' => ['damaged', 'under_repair']];
                [$in, $ip] = Database::in($sets[$key], 'st');
                $rows = $db->fetchAll("SELECT $copyCols, c.updated_at $copyJoin WHERE c.status IN $in $catSql $qBook ORDER BY b.title, c.barcode", $ip + $p);
                $headers = array_merge($copyHeaders, ['Last change']);
                $summary = ['Copies' => count($rows)];
                break;
            case 'overdue_books':
            case 'overdue_tx':
                $rows = $db->fetchAll("SELECT c.barcode, b.title, CONCAT(u.first_name,' ',u.last_name) AS borrower, sp.student_no, l.checked_out_at, l.due_at,
                        DATEDIFF(:now, l.due_at) AS days_overdue,
                        COALESCE((SELECT SUM(f.amount - f.amount_paid - f.amount_waived) FROM fines f WHERE f.loan_id = l.id AND f.fine_type = 'overdue' AND f.status <> 'reversed'),0) AS fine
                    FROM loans l JOIN book_copies c ON c.id = l.copy_id JOIN books b ON b.id = c.book_id JOIN users u ON u.id = l.user_id
                    LEFT JOIN student_profiles sp ON sp.user_id = u.id
                    WHERE l.returned_at IS NULL AND l.status IN ('borrowed','overdue') AND l.due_at < :now2 AND l.due_at BETWEEN :from AND :to $catSql $qBook
                    ORDER BY l.due_at", ['now' => Clock::nowSql(), 'now2' => Clock::nowSql()] + $dr + $p);
                $headers = ['Barcode', 'Title', 'Borrower', 'Student no.', 'Checked out', 'Due', 'Days overdue', 'Fine balance'];
                $numeric = [7];
                $summary = ['Overdue loans' => count($rows), 'Fine balance' => money(Money::toDecimal(array_sum(array_map(fn ($r) => Money::toCents((string) $r['fine']), $rows))))];
                break;
            case 'archived':
                $rows = $db->fetchAll("SELECT b.id, b.isbn, b.title, cat.name AS category, b.archived_at,
                        (SELECT COUNT(*) FROM book_copies x WHERE x.book_id = b.id) AS copies,
                        (SELECT COUNT(*) FROM loans l JOIN book_copies x ON x.id = l.copy_id WHERE x.book_id = b.id) AS lifetime_loans
                    FROM books b LEFT JOIN categories cat ON cat.id = b.category_id WHERE b.status = 'archived' $catSql ORDER BY b.archived_at DESC", $p);
                $headers = ['ID', 'ISBN', 'Title', 'Category', 'Archived', 'Copies', 'Lifetime loans'];
                $summary = ['Archived titles' => count($rows)];
                break;
            case 'by_category':
                $rows = $db->fetchAll("SELECT COALESCE(cat.name, 'Uncategorised') AS category, COUNT(DISTINCT b.id) AS titles, COUNT(c.id) AS copies,
                        SUM(c.status = 'available') AS available, SUM(c.status IN ('borrowed','overdue')) AS on_loan
                    FROM books b LEFT JOIN categories cat ON cat.id = b.category_id LEFT JOIN book_copies c ON c.book_id = b.id AND c.status NOT IN ('archived','discarded')
                    WHERE b.status = 'active' GROUP BY cat.name ORDER BY titles DESC");
                $headers = ['Category', 'Titles', 'Copies', 'Available', 'On loan'];
                break;
            case 'most_borrowed':
            case 'least_borrowed':
                $dir = $key === 'most_borrowed' ? 'DESC' : 'ASC';
                $rows = $db->fetchAll("SELECT b.id, b.title, cat.name AS category,
                        (SELECT COUNT(*) FROM loans l JOIN book_copies x ON x.id = l.copy_id WHERE x.book_id = b.id AND l.checked_out_at BETWEEN :from AND :to) AS loans,
                        (SELECT COUNT(*) FROM book_copies x WHERE x.book_id = b.id AND x.status NOT IN ('archived','discarded')) AS copies
                    FROM books b LEFT JOIN categories cat ON cat.id = b.category_id WHERE b.status = 'active' $catSql
                    ORDER BY loans $dir, b.title LIMIT 50", $dr + $p);
                $headers = ['ID', 'Title', 'Category', 'Loans in period', 'Copies'];
                break;
            case 'inventory':
                $rows = $db->fetchAll("SELECT status, COUNT(*) AS copies, COALESCE(SUM(acquisition_cost),0) AS value FROM book_copies GROUP BY status ORDER BY copies DESC");
                $rows = array_map(fn ($r) => ['status' => label($r['status']), 'copies' => $r['copies'], 'value' => money($r['value'])], $rows);
                $headers = ['Status', 'Copies', 'Acquisition value'];
                $summary = ['Total copies' => array_sum(array_column($rows, 'copies'))];
                break;
            case 'acquisitions':
                $rows = $db->fetchAll("SELECT a.acquired_on, b.title, a.copies_added, a.source, a.supplier, a.invoice_no, a.unit_cost, a.total_cost,
                        CONCAT(u.first_name,' ',u.last_name) AS recorded_by
                    FROM acquisition_records a JOIN books b ON b.id = a.book_id LEFT JOIN users u ON u.id = a.recorded_by
                    WHERE a.acquired_on BETWEEN :from AND :to $catSql ORDER BY a.acquired_on DESC", ['from' => substr($from, 0, 10), 'to' => substr($to, 0, 10)] + $p);
                $headers = ['Date', 'Title', 'Copies', 'Source', 'Supplier', 'Invoice', 'Unit cost', 'Total cost', 'Recorded by'];
                $summary = ['Copies acquired' => array_sum(array_column($rows, 'copies_added')),
                    'Total cost' => money(Money::toDecimal(array_sum(array_map(fn ($r) => Money::toCents((string) ($r['total_cost'] ?? '0')), $rows))))];
                break;
            case 'stocktake':
                $rows = $db->fetchAll("SELECT s.name AS session, r.scanned_at, r.scanned_code, b.title, r.result, r.expected_status, r.note
                    FROM stocktaking_records r JOIN stocktaking_sessions s ON s.id = r.session_id LEFT JOIN book_copies c ON c.id = r.copy_id LEFT JOIN books b ON b.id = c.book_id
                    WHERE r.result <> 'verified' AND r.scanned_at BETWEEN :from AND :to ORDER BY r.scanned_at DESC", $dr);
                $headers = ['Session', 'Scanned', 'Code', 'Title', 'Result', 'Recorded status', 'Note'];
                break;
            case 'students':
            case 'recent_students':
                $st = '';
                if ($status !== '') {
                    $st = ' AND u.status = :st';
                    $pu['st'] = $status;
                }
                $order = $key === 'recent_students' ? 'u.created_at DESC' : 'u.last_name, u.first_name';
                $rows = $db->fetchAll("SELECT sp.student_no, CONCAT(u.last_name, ', ', u.first_name) AS name, u.email, u.contact_number, d.name AS department,
                        sp.course, sp.year_level, bc.name AS category, u.status, u.created_at
                    FROM users u JOIN student_profiles sp ON sp.user_id = u.id LEFT JOIN departments d ON d.id = sp.department_id
                    JOIN borrower_categories bc ON bc.id = sp.borrower_category_id
                    WHERE u.role = 'student' AND u.created_at BETWEEN :from AND :to $st $qUser ORDER BY $order", $dr + $pu);
                $rows = array_map(function ($r) use ($email, $phone) {
                    $r['email'] = $email($r['email']);
                    $r['contact_number'] = $phone($r['contact_number']);
                    return $r;
                }, $rows);
                $headers = ['Student no.', 'Name', 'E-mail', 'Contact', 'Department', 'Course', 'Year', 'Category', 'Status', 'Registered'];
                $summary = ['Students' => count($rows)];
                break;
            case 'student_history':
                if ($q === '') {
                    return ['title' => $title, 'headers' => ['Notice'], 'rows' => [['Enter a student number or name in the search box.']], 'summary' => [], 'numeric' => []];
                }
                $rows = $db->fetchAll("SELECT sp.student_no, CONCAT(u.first_name,' ',u.last_name) AS borrower, b.title, c.barcode, l.checked_out_at, l.due_at, l.returned_at, l.renewal_count, l.status
                    FROM loans l JOIN users u ON u.id = l.user_id JOIN student_profiles sp ON sp.user_id = u.id JOIN book_copies c ON c.id = l.copy_id JOIN books b ON b.id = c.book_id
                    WHERE l.checked_out_at BETWEEN :from AND :to $qUser ORDER BY sp.student_no, l.checked_out_at DESC", $dr + $pu);
                $headers = ['Student no.', 'Borrower', 'Title', 'Barcode', 'Checked out', 'Due', 'Returned', 'Renewals', 'Status'];
                $summary = ['Loans' => count($rows)];
                break;
            case 'students_overdue':
                $rows = $db->fetchAll("SELECT sp.student_no, CONCAT(u.first_name,' ',u.last_name) AS name, u.email, COUNT(*) AS overdue_items, MIN(l.due_at) AS oldest_due
                    FROM loans l JOIN users u ON u.id = l.user_id JOIN student_profiles sp ON sp.user_id = u.id
                    WHERE l.returned_at IS NULL AND l.status IN ('borrowed','overdue') AND l.due_at < :now $qUser
                    GROUP BY u.id, sp.student_no, u.first_name, u.last_name, u.email ORDER BY overdue_items DESC", ['now' => Clock::nowSql()] + $pu);
                $rows = array_map(function ($r) use ($email) { $r['email'] = $email($r['email']); return $r; }, $rows);
                $headers = ['Student no.', 'Name', 'E-mail', 'Overdue items', 'Oldest due date'];
                break;
            case 'students_fines':
            case 'balances':
                $rows = $db->fetchAll("SELECT sp.student_no, CONCAT(u.first_name,' ',u.last_name) AS name, u.email, COUNT(f.id) AS open_fines,
                        SUM(f.amount - f.amount_paid - f.amount_waived) AS balance, SUM(f.status = 'disputed') AS disputed
                    FROM fines f JOIN users u ON u.id = f.user_id JOIN student_profiles sp ON sp.user_id = u.id
                    WHERE f.status IN ('accruing','unpaid','partially_paid','disputed') $qUser
                    GROUP BY u.id, sp.student_no, u.first_name, u.last_name, u.email HAVING balance > 0 ORDER BY balance DESC", $pu);
                $rows = array_map(function ($r) use ($email) { $r['email'] = $email($r['email']); return $r; }, $rows);
                $headers = ['Student no.', 'Name', 'E-mail', 'Open fines', 'Balance', 'Disputed'];
                $numeric = [4];
                $summary = ['Students' => count($rows), 'Total balance' => money(Money::toDecimal(array_sum(array_map(fn ($r) => Money::toCents((string) $r['balance']), $rows))))];
                break;
            case 'active_borrowers':
                $rows = $db->fetchAll("SELECT sp.student_no, CONCAT(u.first_name,' ',u.last_name) AS name, d.name AS department, COUNT(*) AS loans
                    FROM loans l JOIN users u ON u.id = l.user_id JOIN student_profiles sp ON sp.user_id = u.id LEFT JOIN departments d ON d.id = sp.department_id
                    WHERE l.checked_out_at BETWEEN :from AND :to GROUP BY u.id, sp.student_no, u.first_name, u.last_name, d.name ORDER BY loans DESC LIMIT 50", $dr);
                $headers = ['Student no.', 'Name', 'Department', 'Loans in period'];
                break;
            case 'loans':
            case 'returns':
                $dateCol = $key === 'returns' ? 'l.returned_at' : 'l.checked_out_at';
                $st = '';
                if ($status !== '' && $key === 'loans') {
                    $st = ' AND l.status = :st';
                    $p['st'] = $status;
                }
                $rows = $db->fetchAll("SELECT l.id, c.barcode, b.title, CONCAT(u.first_name,' ',u.last_name) AS borrower, sp.student_no, l.checked_out_at, l.due_at, l.returned_at,
                        l.renewal_count, l.status, rr.outcome, rr.days_late, CONCAT(so.first_name,' ',so.last_name) AS out_by, CONCAT(si.first_name,' ',si.last_name) AS in_by
                    FROM loans l JOIN book_copies c ON c.id = l.copy_id JOIN books b ON b.id = c.book_id JOIN users u ON u.id = l.user_id
                    LEFT JOIN student_profiles sp ON sp.user_id = u.id LEFT JOIN return_records rr ON rr.loan_id = l.id
                    LEFT JOIN users so ON so.id = l.checked_out_by LEFT JOIN users si ON si.id = l.checked_in_by
                    WHERE $dateCol BETWEEN :from AND :to $st $catSql $qBook ORDER BY $dateCol DESC", $dr + $p);
                $headers = ['Loan', 'Barcode', 'Title', 'Borrower', 'Student no.', 'Checked out', 'Due', 'Returned', 'Renewals', 'Status', 'Outcome', 'Days late', 'Checked out by', 'Received by'];
                $summary = ['Transactions' => count($rows)];
                break;
            case 'requests':
                $st = '';
                if ($status !== '') {
                    $st = ' AND r.status = :st';
                    $p['st'] = $status;
                }
                $qq = $q !== '' ? ' AND (b.title LIKE :q OR sp.student_no LIKE :q2 OR u.last_name LIKE :q3)' : '';
                $rows = $db->fetchAll("SELECT r.id, r.created_at, b.title, CONCAT(u.first_name,' ',u.last_name) AS borrower, sp.student_no, r.status, c.barcode,
                        r.pickup_deadline, r.rejection_reason, CONCAT(s.first_name,' ',s.last_name) AS processed_by, r.processed_at
                    FROM borrowing_requests r JOIN books b ON b.id = r.book_id JOIN users u ON u.id = r.user_id LEFT JOIN student_profiles sp ON sp.user_id = u.id
                    LEFT JOIN book_copies c ON c.id = r.copy_id LEFT JOIN users s ON s.id = r.processed_by
                    WHERE r.created_at BETWEEN :from AND :to $st $catSql $qq ORDER BY r.created_at DESC", $dr + $p);
                $headers = ['ID', 'Requested', 'Title', 'Borrower', 'Student no.', 'Status', 'Copy', 'Pickup deadline', 'Rejection reason', 'Processed by', 'Processed at'];
                $summary = ['Requests' => count($rows)];
                break;
            case 'renewals':
                $rows = $db->fetchAll("SELECT lr.created_at, b.title, c.barcode, CONCAT(u.first_name,' ',u.last_name) AS borrower, lr.old_due_at, lr.new_due_at,
                        IF(lr.is_override, 'Yes', 'No') AS override, lr.reason, CONCAT(r.first_name,' ',r.last_name) AS renewed_by
                    FROM loan_renewals lr JOIN loans l ON l.id = lr.loan_id JOIN book_copies c ON c.id = l.copy_id JOIN books b ON b.id = c.book_id
                    JOIN users u ON u.id = l.user_id LEFT JOIN users r ON r.id = lr.renewed_by
                    WHERE lr.created_at BETWEEN :from AND :to $catSql $qBook ORDER BY lr.created_at DESC", $dr + $p);
                $headers = ['Renewed', 'Title', 'Barcode', 'Borrower', 'Old due', 'New due', 'Override', 'Reason', 'Renewed by'];
                break;
            case 'reservations':
                $st = '';
                if ($status !== '') {
                    $st = ' AND r.status = :st';
                    $p['st'] = $status;
                }
                $rows = $db->fetchAll("SELECT r.id, r.queued_at, b.title, CONCAT(u.first_name,' ',u.last_name) AS borrower, sp.student_no, r.status, r.ready_at, r.pickup_expires_at, r.closed_at, r.close_reason
                    FROM reservations r JOIN books b ON b.id = r.book_id JOIN users u ON u.id = r.user_id LEFT JOIN student_profiles sp ON sp.user_id = u.id
                    WHERE r.queued_at BETWEEN :from AND :to $st $catSql ORDER BY r.queued_at DESC", $dr + $p);
                $headers = ['ID', 'Placed', 'Title', 'Borrower', 'Student no.', 'Status', 'Ready', 'Pickup by', 'Closed', 'Note'];
                break;
            case 'fines':
                $st = '';
                if ($status !== '') {
                    $st = ' AND f.status = :st';
                    $pu['st'] = $status;
                }
                $rows = $db->fetchAll("SELECT f.id, f.created_at, sp.student_no, CONCAT(u.first_name,' ',u.last_name) AS borrower, f.fine_type, f.description,
                        f.amount, f.amount_paid, f.amount_waived, (f.amount - f.amount_paid - f.amount_waived) AS balance, f.status
                    FROM fines f JOIN users u ON u.id = f.user_id LEFT JOIN student_profiles sp ON sp.user_id = u.id
                    WHERE f.created_at BETWEEN :from AND :to $st $qUser ORDER BY f.created_at DESC", $dr + $pu);
                foreach ($rows as &$r) {
                    if ($r['status'] === 'reversed') {
                        $r['balance'] = '0.00';
                    }
                }
                unset($r);
                $headers = ['ID', 'Date', 'Student no.', 'Borrower', 'Type', 'Description', 'Amount', 'Paid', 'Waived', 'Balance', 'Status'];
                $numeric = [6, 7, 8, 9];
                $sum = fn ($col) => money(Money::toDecimal(array_sum(array_map(fn ($r) => $r['status'] === 'reversed' ? 0 : Money::toCents((string) $r[$col]), $rows))));
                $summary = ['Fines' => count($rows), 'Assessed' => $sum('amount'), 'Paid' => $sum('amount_paid'), 'Waived' => $sum('amount_waived'), 'Balance' => $sum('balance')];
                break;
            case 'payments':
                $st = '';
                if ($status !== '') {
                    $st = ' AND p.status = :st';
                    $pu['st'] = $status;
                }
                $rows = $db->fetchAll("SELECT p.receipt_no, p.paid_at, sp.student_no, CONCAT(u.first_name,' ',u.last_name) AS borrower, p.amount, p.method, p.reference_no,
                        p.status, CONCAT(s.first_name,' ',s.last_name) AS processed_by, p.reversal_reason
                    FROM payments p JOIN users u ON u.id = p.user_id LEFT JOIN student_profiles sp ON sp.user_id = u.id LEFT JOIN users s ON s.id = p.processed_by
                    WHERE p.paid_at BETWEEN :from AND :to $st $qUser ORDER BY p.paid_at DESC", $dr + $pu);
                $headers = ['Receipt', 'Date', 'Student no.', 'Borrower', 'Amount', 'Method', 'Reference', 'Status', 'Processed by', 'Reversal reason'];
                $numeric = [4];
                $summary = ['Payments' => count($rows), 'Collected (posted)' => money(Money::toDecimal(array_sum(array_map(fn ($r) => $r['status'] === 'posted' ? Money::toCents((string) $r['amount']) : 0, $rows))))];
                break;
            case 'collections_daily':
            case 'collections_monthly':
                $fmt = $key === 'collections_daily' ? '%Y-%m-%d' : '%Y-%m';
                $rows = $db->fetchAll("SELECT DATE_FORMAT(paid_at, '$fmt') AS period, COUNT(*) AS payments, SUM(amount) AS total,
                        SUM(CASE WHEN method = 'cash' THEN amount ELSE 0 END) AS cash, SUM(CASE WHEN method <> 'cash' THEN amount ELSE 0 END) AS non_cash
                    FROM payments WHERE status = 'posted' AND paid_at BETWEEN :from AND :to GROUP BY period ORDER BY period DESC", $dr);
                $headers = ['Period', 'Payments', 'Total', 'Cash', 'Non-cash'];
                $numeric = [2, 3, 4];
                $summary = ['Total collected' => money(Money::toDecimal(array_sum(array_map(fn ($r) => Money::toCents((string) $r['total']), $rows))))];
                break;
            case 'adjustments':
                $rows = $db->fetchAll("SELECT fa.created_at, fa.type, f.id AS fine_id, CONCAT(u.first_name,' ',u.last_name) AS borrower, f.description, fa.amount, fa.reason,
                        CONCAT(s.first_name,' ',s.last_name) AS authorized_by
                    FROM fine_adjustments fa JOIN fines f ON f.id = fa.fine_id JOIN users u ON u.id = f.user_id LEFT JOIN users s ON s.id = fa.authorized_by
                    WHERE fa.created_at BETWEEN :from AND :to ORDER BY fa.created_at DESC", $dr);
                $headers = ['Date', 'Type', 'Fine', 'Borrower', 'Charge', 'Amount', 'Reason', 'Authorised by'];
                break;
            case 'appointments':
                $st = '';
                if ($status !== '') {
                    $st = ' AND a.status = :st';
                    $pu['st'] = $status;
                }
                $rows = $db->fetchAll("SELECT a.start_at, a.end_at, s.name AS service, r.name AS resource, CONCAT(u.first_name,' ',u.last_name) AS borrower, sp.student_no, a.status, a.purpose, a.cancel_reason
                    FROM appointments a JOIN appointment_services s ON s.id = a.service_id JOIN appointment_resources r ON r.id = a.resource_id
                    JOIN users u ON u.id = a.user_id LEFT JOIN student_profiles sp ON sp.user_id = u.id
                    WHERE a.start_at BETWEEN :from AND :to $st $qUser ORDER BY a.start_at", $dr + $pu);
                $headers = ['Start', 'End', 'Service', 'Resource', 'Borrower', 'Student no.', 'Status', 'Purpose', 'Cancel reason'];
                $counts = array_count_values(array_column($rows, 'status'));
                $summary = ['Appointments' => count($rows)] + array_combine(array_map('label', array_keys($counts)), array_values($counts));
                break;
            case 'utilization':
                $rows = $db->fetchAll("SELECT s.name AS service, r.name AS resource, COUNT(a.id) AS bookings,
                        SUM(a.status = 'completed') AS completed, SUM(a.status = 'no_show') AS no_shows, SUM(a.status = 'cancelled') AS cancelled,
                        COALESCE(SUM(CASE WHEN a.status IN ('completed','confirmed') THEN TIMESTAMPDIFF(MINUTE, a.start_at, a.end_at) END),0) AS minutes_used
                    FROM appointment_resources r JOIN appointment_services s ON s.id = r.service_id
                    LEFT JOIN appointments a ON a.resource_id = r.id AND a.start_at BETWEEN :from AND :to
                    GROUP BY s.name, r.name ORDER BY s.name, r.name", $dr);
                $headers = ['Service', 'Resource', 'Bookings', 'Completed', 'No-shows', 'Cancelled', 'Minutes used'];
                break;
            default:
                throw new \App\Core\BusinessException('Unknown report.');
        }
        return ['title' => $title, 'headers' => $headers, 'rows' => array_map('array_values', $rows), 'summary' => $summary, 'numeric' => $numeric];
    }
}
