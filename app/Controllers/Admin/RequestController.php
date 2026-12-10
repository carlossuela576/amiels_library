<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Controller;
use App\Core\Database;
use App\Core\Paginator;
use App\Core\Request;
use App\Core\Response;
use App\Services\CirculationService;
use App\Services\PolicyService;

final class RequestController extends Controller
{
    public function index(Request $req): Response
    {
        $status = $req->str('status', 'open');
        $w = [];
        $p = [];
        if ($status === 'open') {
            $w[] = "r.status IN ('pending','approved','ready_for_pickup')";
        } elseif ($status === 'approved') {
            $w[] = "r.status IN ('approved','ready_for_pickup')";
        } elseif (in_array($status, ['pending', 'rejected', 'checked_out', 'cancelled', 'expired', 'ready_for_pickup'], true)) {
            $w[] = 'r.status = :st';
            $p['st'] = $status;
        }
        if (($q = trim($req->str('q'))) !== '') {
            $w[] = '(b.title LIKE :q1 OR sp.student_no = :q2 OR CONCAT(u.first_name, " ", u.last_name) LIKE :q3)';
            $p += ['q1' => '%' . addcslashes($q, '%_\\') . '%', 'q2' => $q, 'q3' => '%' . addcslashes($q, '%_\\') . '%'];
        }
        $where = $w ? 'WHERE ' . implode(' AND ', $w) : '';
        $from = "FROM borrowing_requests r JOIN books b ON b.id = r.book_id JOIN users u ON u.id = r.user_id
                 LEFT JOIN student_profiles sp ON sp.user_id = u.id LEFT JOIN book_copies c ON c.id = r.copy_id";
        $list = new Paginator("SELECT r.*, b.title, b.id AS book_id, u.first_name, u.last_name, u.status AS user_status, sp.student_no, c.barcode,
                (SELECT COUNT(*) FROM book_copies x WHERE x.book_id = r.book_id AND x.status = 'available') AS available
            $from $where ORDER BY FIELD(r.status,'pending','approved','ready_for_pickup') = 0, FIELD(r.status,'pending','approved','ready_for_pickup'), r.created_at",
            "SELECT COUNT(*) $from $where", $p, $req->int('page', 1), 25);
        foreach ($list->items as &$r) {
            $r['blockers'] = $r['status'] === 'pending' ? PolicyService::blockers((int) $r['user_id'], 'request', true, (int) $r['id']) : [];
            $r['copies'] = $r['status'] === 'pending' ? Database::get()->fetchAll(
                "SELECT id, barcode FROM book_copies WHERE book_id = :b AND status = 'available' ORDER BY accession_no LIMIT 20", ['b' => $r['book_id']]) : [];
        }
        unset($r);
        return $this->view('admin/requests', ['list' => $list, 'status' => $status]);
    }

    public function approve(Request $req): Response
    {
        CirculationService::approve((int) $req->param('id'), (int) $this->user()['id'], trim($req->str('note')) ?: null, $req->int('copy_id') ?: null);
        return $this->success('Request approved and a copy set aside. The student has been notified.', '/admin/requests');
    }

    public function reject(Request $req): Response
    {
        $reason = trim($req->str('reason'));
        if ($reason === '') {
            return $this->error('Please give a reason for rejecting the request.', '/admin/requests');
        }
        CirculationService::reject((int) $req->param('id'), $reason);
        return $this->success('Request rejected. The student has been notified.', '/admin/requests');
    }

    public function ready(Request $req): Response
    {
        CirculationService::markReady((int) $req->param('id'));
        return $this->success('Marked ready for pickup. The student has been notified.', '/admin/requests');
    }

    public function checkout(Request $req): Response
    {
        $loanId = CirculationService::checkoutRequest((int) $req->param('id'));
        return $this->success("Checked out (loan #$loanId).", '/admin/requests');
    }
}
