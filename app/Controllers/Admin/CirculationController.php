<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\BusinessException;
use App\Core\Clock;
use App\Core\Controller;
use App\Core\Database;
use App\Core\Money;
use App\Core\Paginator;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Services\CirculationService;
use App\Services\DocumentService;
use App\Services\FineService;
use App\Services\PolicyService;

/** Circulation desk: checkout, returns, loans, renewals, lost items. */
final class CirculationController extends Controller
{
    public function desk(Request $req): Response
    {
        $ident = trim($req->str('student'));
        $data = ['ident' => $ident, 'patron' => null];
        if ($ident !== '') {
            try {
                $s = CirculationService::findStudent($ident);
                $db = Database::get();
                $uid = (int) $s['id'];
                $data['patron'] = $s + [
                    'blockers' => PolicyService::blockers($uid, 'checkout'),
                    'max' => PolicyService::maxItemsFor($uid),
                    'in_use' => PolicyService::itemsInUse($uid),
                    'outstanding' => FineService::outstandingCents($uid),
                    'loans' => $db->fetchAll("SELECT l.*, b.title, c.barcode FROM loans l JOIN book_copies c ON c.id = l.copy_id JOIN books b ON b.id = c.book_id
                        WHERE l.user_id = :u AND l.returned_at IS NULL AND l.status IN ('borrowed','overdue') ORDER BY l.due_at", ['u' => $uid]),
                    'ready' => $db->fetchAll("SELECT 'request' kind, r.id, b.title, c.barcode, r.status, r.pickup_deadline deadline FROM borrowing_requests r
                            JOIN books b ON b.id = r.book_id LEFT JOIN book_copies c ON c.id = r.copy_id WHERE r.user_id = :u AND r.status IN ('approved','ready_for_pickup')
                        UNION ALL SELECT 'hold', h.id, b.title, c.barcode, h.status, h.pickup_expires_at FROM reservations h JOIN books b ON b.id = h.book_id
                            LEFT JOIN book_copies c ON c.id = h.captured_copy_id WHERE h.user_id = :u2 AND h.status = 'ready_for_pickup'", ['u' => $uid, 'u2' => $uid]),
                ];
            } catch (BusinessException $e) {
                $data['notFound'] = $e->getMessage();
            }
        }
        $data['today'] = Database::get()->fetchAll("SELECT l.id, l.checked_out_at, l.due_at, b.title, c.barcode, u.first_name, u.last_name FROM loans l
            JOIN book_copies c ON c.id = l.copy_id JOIN books b ON b.id = c.book_id JOIN users u ON u.id = l.user_id
            WHERE l.checked_out_at >= :d ORDER BY l.checked_out_at DESC LIMIT 10", ['d' => Clock::today()->format('Y-m-d')]);
        return $this->view('admin/circulation/desk', $data);
    }

    /** Student lookup for the desk (JSON). */
    public function patron(Request $req): Response
    {
        $q = trim($req->str('q'));
        if (mb_strlen($q) < 2) {
            return $this->json(['ok' => true, 'items' => []]);
        }
        $like = '%' . addcslashes($q, '%_\\') . '%';
        $rows = Database::get()->fetchAll("SELECT u.id, u.first_name, u.last_name, u.status, sp.student_no FROM users u JOIN student_profiles sp ON sp.user_id = u.id
            WHERE u.role = 'student' AND (sp.student_no LIKE :a OR CONCAT(u.first_name,' ',u.last_name) LIKE :b OR u.username LIKE :c) ORDER BY u.last_name LIMIT 8",
            ['a' => $like, 'b' => $like, 'c' => $like]);
        return $this->json(['ok' => true, 'items' => array_map(fn ($r) => ['value' => $r['student_no'],
            'label' => $r['first_name'] . ' ' . $r['last_name'] . ' (' . $r['student_no'] . ')' . ($r['status'] !== 'active' ? ' — ' . $r['status'] : '')], $rows)]);
    }

    public function checkout(Request $req): Response
    {
        $student = trim($req->str('student'));
        $barcode = trim($req->str('barcode'));
        $back = '/admin/circulation?student=' . rawurlencode($student);
        if ($student === '' || $barcode === '') {
            return $this->error('Enter the student and scan the barcode.', $back);
        }
        $loanId = CirculationService::directCheckout($student, $barcode);
        $loan = Database::get()->fetch('SELECT l.due_at, b.title FROM loans l JOIN book_copies c ON c.id = l.copy_id JOIN books b ON b.id = c.book_id WHERE l.id = :id', ['id' => $loanId]);
        Session::set('last_loan', $loanId);
        return $this->success("Checked out “{$loan['title']}” — due " . fmt_date($loan['due_at']) . '.', $back);
    }

    public function returns(Request $req): Response
    {
        $barcode = trim($req->str('barcode'));
        $data = ['barcode' => $barcode, 'loan' => null];
        if ($barcode !== '') {
            try {
                $loan = CirculationService::openLoanByBarcode($barcode);
                $db = Database::get();
                $info = $db->fetch("SELECT b.title, c.barcode, c.condition, c.acquisition_cost, u.first_name, u.last_name, sp.student_no
                    FROM book_copies c JOIN books b ON b.id = c.book_id JOIN users u ON u.id = :u LEFT JOIN student_profiles sp ON sp.user_id = u.id WHERE c.id = :c",
                    ['u' => $loan['user_id'], 'c' => $loan['copy_id']]);
                [$fine, $days] = PolicyService::overdueFineCents($loan, Clock::now(), $info['acquisition_cost']);
                $data['loan'] = $loan + $info + ['preview_fine' => $fine, 'preview_days' => $days,
                    'waiting' => (int) $db->fetchColumn("SELECT COUNT(*) FROM reservations r JOIN book_copies c ON c.book_id = r.book_id WHERE c.id = :c AND r.status = 'waiting'", ['c' => $loan['copy_id']])];
            } catch (BusinessException $e) {
                $data['notFound'] = $e->getMessage();
            }
        }
        $data['recent'] = Database::get()->fetchAll("SELECT rr.*, b.title, c.barcode, u.first_name, u.last_name FROM return_records rr JOIN loans l ON l.id = rr.loan_id
            JOIN book_copies c ON c.id = l.copy_id JOIN books b ON b.id = c.book_id JOIN users u ON u.id = l.user_id ORDER BY rr.id DESC LIMIT 10");
        return $this->view('admin/circulation/returns', $data);
    }

    public function processReturn(Request $req): Response
    {
        $loanId = $req->int('loan_id');
        $outcome = $req->str('outcome', 'normal');
        $damage = 0;
        if ($outcome === 'damaged' && trim($req->str('damage_amount')) !== '') {
            if (!preg_match('/^\d{1,8}(\.\d{1,2})?$/', trim($req->str('damage_amount')))) {
                return $this->error('Enter a valid damage charge (e.g. 150.00).', '/admin/returns');
            }
            $damage = Money::toCents(trim($req->str('damage_amount')));
        }
        $r = CirculationService::returnLoan($loanId, $req->str('condition', 'good'), $outcome, $damage, trim($req->str('notes')));
        if ($outcome === 'lost') {
            return $this->success('Item declared lost; the replacement charge was added to the borrower’s account.', '/admin/returns');
        }
        $msg = 'Return recorded.';
        if ($r['days_late'] > 0) {
            $msg .= " {$r['days_late']} day(s) late.";
        }
        if ($r['fine_cents'] > 0) {
            $msg .= ' Charges: ' . Money::format($r['fine_cents'], true) . '.';
        }
        if ($r['hold_id']) {
            $msg .= ' This copy is now reserved for the next borrower in the queue — place it on the hold shelf.';
        }
        return $this->success($msg, '/admin/returns');
    }

    public function loans(Request $req): Response
    {
        $status = $req->str('status', 'open');
        $now = Clock::nowSql();
        $w = [];
        $p = [];
        switch ($status) {
            case 'overdue':
                $w[] = "l.returned_at IS NULL AND l.status IN ('borrowed','overdue') AND l.due_at < :now";
                $p['now'] = $now;
                break;
            case 'due_soon':
                $w[] = "l.returned_at IS NULL AND l.status = 'borrowed' AND l.due_at BETWEEN :now AND :soon";
                $p += ['now' => $now, 'soon' => Clock::now()->modify('+' . (int) setting('due_soon_days', 2) . ' days')->format('Y-m-d 23:59:59')];
                break;
            case 'returned':
            case 'lost':
                $w[] = 'l.status = :st';
                $p['st'] = $status;
                break;
            case 'all':
                break;
            default:
                $status = 'open';
                $w[] = "l.returned_at IS NULL AND l.status IN ('borrowed','overdue')";
        }
        if (($q = trim($req->str('q'))) !== '') {
            $w[] = '(b.title LIKE :q1 OR c.barcode = :q2 OR sp.student_no = :q3 OR CONCAT(u.first_name, " ", u.last_name) LIKE :q4)';
            $like = '%' . addcslashes($q, '%_\\') . '%';
            $p += ['q1' => $like, 'q2' => $q, 'q3' => $q, 'q4' => $like];
        }
        $where = $w ? 'WHERE ' . implode(' AND ', $w) : '';
        $from = 'FROM loans l JOIN book_copies c ON c.id = l.copy_id JOIN books b ON b.id = c.book_id JOIN users u ON u.id = l.user_id LEFT JOIN student_profiles sp ON sp.user_id = u.id';
        $list = new Paginator("SELECT l.*, b.title, c.barcode, u.first_name, u.last_name, sp.student_no,
                (SELECT f.amount FROM fines f WHERE f.loan_id = l.id AND f.fine_type = 'overdue' AND f.status <> 'reversed' ORDER BY f.id DESC LIMIT 1) AS overdue_fine
            $from $where ORDER BY " . ($status === 'open' || $status === 'overdue' || $status === 'due_soon' ? 'l.due_at' : 'l.checked_out_at DESC'),
            "SELECT COUNT(*) $from $where", $p, $req->int('page', 1), 25);
        return $this->view('admin/circulation/loans', ['list' => $list, 'status' => $status]);
    }

    public function renew(Request $req): Response
    {
        $override = $req->bool('override');
        $due = CirculationService::renew((int) $req->param('id'), (int) $this->user()['id'], true, $override, trim($req->str('reason')));
        return $this->success('Loan renewed' . ($override ? ' (override)' : '') . '. New due date: ' . fmt_date($due) . '.', $this->backTo($req));
    }

    public function lost(Request $req): Response
    {
        CirculationService::markLost((int) $req->param('id'), trim($req->str('reason')));
        return $this->success('Loan declared lost. The replacement charge was added to the borrower’s account.', $this->backTo($req));
    }

    public function receipt(Request $req): Response
    {
        $id = (int) $req->param('id');
        return Response::inline(DocumentService::loanReceipt($id), "loan-$id.pdf", 'application/pdf');
    }

    private function backTo(Request $req): string
    {
        $to = $req->str('back');
        return (str_starts_with($to, '/admin/') && !str_starts_with($to, '//')) ? $to : '/admin/loans';
    }
}
