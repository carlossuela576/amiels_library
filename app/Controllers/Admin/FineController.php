<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\BusinessException;
use App\Core\Controller;
use App\Core\Database;
use App\Core\Money;
use App\Core\Paginator;
use App\Core\Request;
use App\Core\Response;
use App\Services\CirculationService;
use App\Services\DocumentService;
use App\Services\FineService;
use App\Services\PaymentService;

final class FineController extends Controller
{
    private static function cents(string $v, string $field = 'Amount'): int
    {
        $v = trim($v);
        if (!preg_match('/^\d{1,8}(\.\d{1,2})?$/', $v)) {
            throw new BusinessException("$field must be a valid amount (e.g. 25.00).");
        }
        return Money::toCents($v);
    }

    public function index(Request $req): Response
    {
        $status = $req->str('status', 'open');
        $w = [];
        $p = [];
        if ($status === 'open') {
            $w[] = "f.status IN ('accruing','unpaid','partially_paid','disputed')";
        } elseif (array_key_exists($status, array_flip(['accruing', 'unpaid', 'partially_paid', 'paid', 'waived', 'disputed', 'reversed']))) {
            $w[] = 'f.status = :st';
            $p['st'] = $status;
        }
        if (array_key_exists($req->str('type'), FineService::TYPES)) {
            $w[] = 'f.fine_type = :ty';
            $p['ty'] = $req->str('type');
        }
        if (($q = trim($req->str('q'))) !== '') {
            $w[] = '(sp.student_no = :q1 OR CONCAT(u.first_name, " ", u.last_name) LIKE :q2 OR f.description LIKE :q3)';
            $like = '%' . addcslashes($q, '%_\\') . '%';
            $p += ['q1' => $q, 'q2' => $like, 'q3' => $like];
        }
        $where = $w ? 'WHERE ' . implode(' AND ', $w) : '';
        $from = 'FROM fines f JOIN users u ON u.id = f.user_id LEFT JOIN student_profiles sp ON sp.user_id = u.id';
        $list = new Paginator("SELECT f.*, u.first_name, u.last_name, sp.student_no $from $where ORDER BY f.created_at DESC, f.id DESC",
            "SELECT COUNT(*) $from $where", $p, $req->int('page', 1), 25);
        $totals = Database::get()->fetch("SELECT COALESCE(SUM(f.amount),0) amount, COALESCE(SUM(f.amount_paid),0) paid, COALESCE(SUM(f.amount_waived),0) waived $from $where", $p);
        return $this->view('admin/fines/index', ['list' => $list, 'status' => $status, 'totals' => $totals,
            'openDisputes' => (int) Database::get()->fetchColumn("SELECT COUNT(*) FROM fine_disputes WHERE status = 'open'")]);
    }

    public function charge(Request $req): Response
    {
        $s = CirculationService::findStudent($req->str('student'));
        $desc = trim($req->str('description'));
        if ($desc === '') {
            throw new BusinessException('Please describe the charge.');
        }
        FineService::manualCharge((int) $s['id'], $req->str('fine_type'), self::cents($req->str('amount')), mb_substr($desc, 0, 255));
        return $this->success('Charge added to ' . $s['first_name'] . ' ' . $s['last_name'] . '’s account.', $req->str('back') === 'student' ? '/admin/students/' . $s['id'] : '/admin/fines');
    }

    public function waive(Request $req): Response
    {
        $amt = trim($req->str('amount'));
        FineService::waive((int) $req->param('id'), $amt === '' ? null : self::cents($amt), trim($req->str('reason')));
        return $this->success('Fine waived.', '/admin/fines');
    }

    public function reverse(Request $req): Response
    {
        FineService::reverse((int) $req->param('id'), trim($req->str('reason')));
        return $this->success('Charge reversed.', '/admin/fines');
    }

    public function disputes(Request $req): Response
    {
        $status = in_array($req->str('status'), ['open', 'accepted', 'rejected', 'withdrawn', 'all'], true) ? $req->str('status') : 'open';
        $rows = Database::get()->fetchAll("SELECT d.*, f.description, f.fine_type, f.amount, f.amount_paid, f.amount_waived, f.status AS fine_status,
                u.first_name, u.last_name, u.id AS uid, sp.student_no, r.username AS resolver
            FROM fine_disputes d JOIN fines f ON f.id = d.fine_id JOIN users u ON u.id = d.user_id LEFT JOIN student_profiles sp ON sp.user_id = u.id
            LEFT JOIN users r ON r.id = d.resolved_by " . ($status === 'all' ? '' : 'WHERE d.status = :st') . ' ORDER BY d.created_at DESC',
            $status === 'all' ? [] : ['st' => $status]);
        return $this->view('admin/fines/disputes', ['rows' => $rows, 'status' => $status]);
    }

    public function resolve(Request $req): Response
    {
        $decision = $req->str('decision');
        $amt = trim($req->str('waive_amount'));
        FineService::resolveDispute((int) $req->param('id'), $decision, trim($req->str('resolution')), $decision === 'accepted' && $amt !== '' ? self::cents($amt, 'Waive amount') : null);
        return $this->success('Dispute resolved. The student has been notified.', '/admin/fines/disputes');
    }

    // ------------------------------------------------------------ payments

    public function payments(Request $req): Response
    {
        $w = [];
        $p = [];
        if (in_array($req->str('status'), ['posted', 'reversed'], true)) {
            $w[] = 'p.status = :st';
            $p['st'] = $req->str('status');
        }
        if (array_key_exists($req->str('method'), PaymentService::METHODS)) {
            $w[] = 'p.method = :m';
            $p['m'] = $req->str('method');
        }
        if ($req->str('from') !== '' && strtotime($req->str('from'))) {
            $w[] = 'p.paid_at >= :from';
            $p['from'] = date('Y-m-d', strtotime($req->str('from')));
        }
        if ($req->str('to') !== '' && strtotime($req->str('to'))) {
            $w[] = 'p.paid_at < :to';
            $p['to'] = date('Y-m-d', strtotime($req->str('to') . ' +1 day'));
        }
        if (($q = trim($req->str('q'))) !== '') {
            $w[] = '(p.receipt_no = :q1 OR sp.student_no = :q2 OR CONCAT(u.first_name, " ", u.last_name) LIKE :q3 OR p.reference_no = :q4)';
            $p += ['q1' => $q, 'q2' => $q, 'q3' => '%' . addcslashes($q, '%_\\') . '%', 'q4' => $q];
        }
        $where = $w ? 'WHERE ' . implode(' AND ', $w) : '';
        $from = 'FROM payments p JOIN users u ON u.id = p.user_id LEFT JOIN student_profiles sp ON sp.user_id = u.id LEFT JOIN users s ON s.id = p.processed_by';
        $list = new Paginator("SELECT p.*, u.first_name, u.last_name, sp.student_no, s.username AS staff $from $where ORDER BY p.paid_at DESC, p.id DESC",
            "SELECT COUNT(*) $from $where", $p, $req->int('page', 1), 25);
        $sum = Database::get()->fetchColumn("SELECT COALESCE(SUM(CASE WHEN p.status = 'posted' THEN p.amount END),0) $from $where", $p);
        return $this->view('admin/fines/payments', ['list' => $list, 'sum' => $sum]);
    }

    public function newPayment(Request $req): Response
    {
        $ident = trim($req->str('student'));
        $data = ['ident' => $ident, 'student' => null, 'fines' => []];
        if ($ident !== '') {
            try {
                $s = CirculationService::findStudent($ident);
                $data['student'] = $s;
                $data['fines'] = Database::get()->fetchAll("SELECT * FROM fines WHERE user_id = :u AND status IN ('accruing','unpaid','partially_paid','disputed') ORDER BY created_at, id", ['u' => $s['id']]);
                $data['collectible'] = FineService::collectibleBalanceCents((int) $s['id']);
            } catch (BusinessException $e) {
                $data['notFound'] = $e->getMessage();
            }
        }
        return $this->view('admin/fines/payment_new', $data);
    }

    public function storePayment(Request $req): Response
    {
        $uid = $req->int('user_id');
        $ids = array_values(array_filter(array_map('intval', $req->array('fine_ids'))));
        $pid = PaymentService::record($uid, self::cents($req->str('amount')), $req->str('method'), trim($req->str('reference_no')) ?: null, $ids, trim($req->str('notes')) ?: null);
        $no = Database::get()->fetchColumn('SELECT receipt_no FROM payments WHERE id = :id', ['id' => $pid]);
        \App\Core\Session::set('print_receipt', $pid);
        return $this->success("Payment recorded. Official receipt $no.", '/admin/payments?q=' . rawurlencode((string) $no));
    }

    public function reversePayment(Request $req): Response
    {
        PaymentService::reverse((int) $req->param('id'), trim($req->str('reason')));
        return $this->success('Payment reversed; the fines it paid are open again.', '/admin/payments');
    }

    public function receipt(Request $req): Response
    {
        $id = (int) $req->param('id');
        return Response::inline(DocumentService::paymentReceipt($id), "receipt-$id.pdf", 'application/pdf');
    }
}
