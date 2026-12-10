<?php
declare(strict_types=1);

namespace App\Controllers\Student;

use App\Core\Controller;
use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Services\DocumentService;
use App\Services\FineService;

final class FinesController extends Controller
{
    public function index(Request $req): Response
    {
        $u = $this->user();
        $db = Database::get();
        $fines = $db->fetchAll("SELECT f.*, (SELECT d.id FROM fine_disputes d WHERE d.fine_id = f.id AND d.status = 'open' LIMIT 1) AS open_dispute
                                FROM fines f WHERE f.user_id = :u ORDER BY FIELD(f.status,'accruing','unpaid','partially_paid','disputed') DESC, f.created_at DESC", ['u' => $u['id']]);
        $disputes = $db->fetchAll('SELECT d.*, f.description FROM fine_disputes d JOIN fines f ON f.id = d.fine_id WHERE d.user_id = :u ORDER BY d.created_at DESC', ['u' => $u['id']]);
        return $this->view('student/fines', [
            'fines' => $fines, 'disputes' => $disputes,
            'outstanding' => FineService::outstandingCents((int) $u['id']),
            'collectible' => FineService::collectibleBalanceCents((int) $u['id']),
        ]);
    }

    public function dispute(Request $req): Response
    {
        $u = $this->user();
        FineService::openDispute((int) $u['id'], (int) $req->param('id'), $req->str('reason'));
        return $this->success('Your dispute was submitted. Collection of this fine is paused until a librarian reviews it.', '/student/fines');
    }

    public function withdraw(Request $req): Response
    {
        $u = $this->user();
        FineService::withdrawDispute((int) $u['id'], (int) $req->param('id'));
        return $this->success('Dispute withdrawn.', '/student/fines');
    }

    public function payments(Request $req): Response
    {
        $u = $this->user();
        $rows = Database::get()->fetchAll("SELECT p.*, CONCAT(s.first_name,' ',s.last_name) AS staff FROM payments p LEFT JOIN users s ON s.id = p.processed_by
                                           WHERE p.user_id = :u ORDER BY p.paid_at DESC", ['u' => $u['id']]);
        return $this->view('student/payments', ['rows' => $rows]);
    }

    public function receipt(Request $req): Response
    {
        $u = $this->user();
        $pdf = DocumentService::paymentReceipt((int) $req->param('id'), (int) $u['id']);
        return Response::inline($pdf, 'receipt.pdf', 'application/pdf');
    }
}
