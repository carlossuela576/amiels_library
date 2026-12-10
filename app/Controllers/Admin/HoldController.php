<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\BusinessException;
use App\Core\Controller;
use App\Core\Database;
use App\Core\Paginator;
use App\Core\Request;
use App\Core\Response;
use App\Services\CirculationService;
use App\Services\HoldService;

final class HoldController extends Controller
{
    public function index(Request $req): Response
    {
        $status = $req->str('status', 'active');
        $w = [];
        $p = [];
        if ($status === 'active') {
            $w[] = "h.status IN ('waiting','ready_for_pickup')";
        } elseif (in_array($status, ['waiting', 'ready_for_pickup', 'fulfilled', 'cancelled', 'expired'], true)) {
            $w[] = 'h.status = :st';
            $p['st'] = $status;
        }
        $where = $w ? 'WHERE ' . implode(' AND ', $w) : '';
        $from = 'FROM reservations h JOIN books b ON b.id = h.book_id JOIN users u ON u.id = h.user_id LEFT JOIN student_profiles sp ON sp.user_id = u.id
                 LEFT JOIN book_copies c ON c.id = h.captured_copy_id';
        $list = new Paginator("SELECT h.*, b.title, u.first_name, u.last_name, u.status AS user_status, sp.student_no, c.barcode $from $where
            ORDER BY h.status = 'ready_for_pickup' DESC, b.title, h.queued_at, h.id", "SELECT COUNT(*) $from $where", $p, $req->int('page', 1), 30);
        foreach ($list->items as &$h) {
            $h['position'] = $h['status'] === 'waiting' ? HoldService::position((int) $h['id']) : null;
        }
        unset($h);
        return $this->view('admin/holds', ['list' => $list, 'status' => $status]);
    }

    public function cancel(Request $req): Response
    {
        $reason = trim($req->str('reason'));
        if ($reason === '') {
            return $this->error('Please give a reason for cancelling the reservation.', '/admin/holds');
        }
        HoldService::cancel((int) $req->param('id'), (int) $this->user()['id'], true, $reason);
        return $this->success('Reservation cancelled. If a copy was set aside, it was passed to the next borrower or returned to the shelf.', '/admin/holds');
    }

    public function checkout(Request $req): Response
    {
        $h = Database::get()->fetch("SELECT h.*, sp.student_no, c.barcode FROM reservations h JOIN student_profiles sp ON sp.user_id = h.user_id
            JOIN book_copies c ON c.id = h.captured_copy_id WHERE h.id = :id AND h.status = 'ready_for_pickup'", ['id' => (int) $req->param('id')]);
        if (!$h) {
            throw new BusinessException('Only reservations that are ready for pickup can be checked out.');
        }
        $loanId = CirculationService::directCheckout($h['student_no'], $h['barcode']);
        return $this->success("Checked out (loan #$loanId).", '/admin/holds');
    }
}
