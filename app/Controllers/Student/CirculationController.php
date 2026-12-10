<?php
declare(strict_types=1);

namespace App\Controllers\Student;

use App\Core\Controller;
use App\Core\Database;
use App\Core\Paginator;
use App\Core\Request;
use App\Core\Response;
use App\Services\CirculationService;
use App\Services\DocumentService;
use App\Services\HoldService;

/** Student-side requests, loans, renewals and reservations. Every query is scoped to the signed-in user (no IDOR). */
final class CirculationController extends Controller
{
    public function requests(Request $req): Response
    {
        $u = $this->user();
        $rows = Database::get()->fetchAll(
            "SELECT r.*, b.title, b.cover_path, c.barcode FROM borrowing_requests r JOIN books b ON b.id = r.book_id
             LEFT JOIN book_copies c ON c.id = r.copy_id WHERE r.user_id = :u ORDER BY FIELD(r.status,'ready_for_pickup','approved','pending') DESC, r.created_at DESC",
            ['u' => $u['id']]);
        return $this->view('student/requests', ['rows' => $rows]);
    }

    public function createRequest(Request $req): Response
    {
        $u = $this->user();
        $bookId = $req->int('book_id');
        CirculationService::request((int) $u['id'], $bookId, mb_substr($req->str('note'), 0, 255) ?: null, $req->int('pickup_location_id') ?: null);
        return $this->success('Your borrowing request was submitted. You will be notified when it is approved.', '/student/requests');
    }

    public function cancelRequest(Request $req): Response
    {
        $u = $this->user();
        CirculationService::cancel((int) $req->param('id'), (int) $u['id']);
        return $this->success('Request cancelled.', '/student/requests');
    }

    public function loans(Request $req): Response
    {
        $u = $this->user();
        $db = Database::get();
        $tab = $req->str('tab') === 'history' ? 'history' : 'current';
        $current = $db->fetchAll(
            "SELECT l.*, b.title, b.id AS book_id, b.cover_path, c.barcode FROM loans l JOIN book_copies c ON c.id = l.copy_id JOIN books b ON b.id = c.book_id
             WHERE l.user_id = :u AND l.returned_at IS NULL AND l.status IN ('borrowed','overdue') ORDER BY l.due_at", ['u' => $u['id']]);
        foreach ($current as &$l) {
            $l['renew_blockers'] = CirculationService::renewalBlockers($l);
        }
        unset($l);
        $history = new Paginator(
            "SELECT l.*, b.title, b.id AS book_id, c.barcode, rr.outcome, rr.days_late FROM loans l JOIN book_copies c ON c.id = l.copy_id JOIN books b ON b.id = c.book_id
             LEFT JOIN return_records rr ON rr.loan_id = l.id WHERE l.user_id = :u AND (l.returned_at IS NOT NULL OR l.status = 'lost') ORDER BY l.checked_out_at DESC",
            "SELECT COUNT(*) FROM loans l WHERE l.user_id = :u AND (l.returned_at IS NOT NULL OR l.status = 'lost')", ['u' => $u['id']], $req->int('page', 1), 15);
        return $this->view('student/loans', ['tab' => $tab, 'current' => $current, 'history' => $history]);
    }

    public function renew(Request $req): Response
    {
        $u = $this->user();
        $due = CirculationService::renew((int) $req->param('id'), (int) $u['id'], false);
        return $this->success('Renewed! New due date: ' . fmt_date($due) . '.', '/student/loans');
    }

    public function holds(Request $req): Response
    {
        $u = $this->user();
        $rows = Database::get()->fetchAll(
            "SELECT r.*, b.title, b.cover_path, l.branch, l.name AS location FROM reservations r JOIN books b ON b.id = r.book_id
             LEFT JOIN locations l ON l.id = r.pickup_location_id WHERE r.user_id = :u ORDER BY FIELD(r.status,'ready_for_pickup','waiting') DESC, r.queued_at DESC",
            ['u' => $u['id']]);
        foreach ($rows as &$r) {
            $r['position'] = $r['status'] === 'waiting' ? HoldService::position((int) $r['id']) : null;
            $r['expected'] = $r['status'] === 'waiting' ? HoldService::expectedAvailability((int) $r['id']) : null;
        }
        unset($r);
        return $this->view('student/holds', ['rows' => $rows]);
    }

    public function placeHold(Request $req): Response
    {
        $u = $this->user();
        HoldService::place((int) $u['id'], $req->int('book_id'), $req->int('pickup_location_id') ?: null);
        return $this->success('Reservation placed. We will notify you when a copy is ready for pickup.', '/student/holds');
    }

    public function cancelHold(Request $req): Response
    {
        $u = $this->user();
        HoldService::cancel((int) $req->param('id'), (int) $u['id'], false);
        return $this->success('Reservation cancelled.', '/student/holds');
    }

    public function recordsPdf(Request $req): Response
    {
        $u = $this->user();
        return Response::inline(DocumentService::studentRecords((int) $u['id']), 'library-record-' . $u['student_no'] . '.pdf', 'application/pdf');
    }
}
