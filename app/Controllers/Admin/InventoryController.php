<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\BusinessException;
use App\Core\Controller;
use App\Core\Csv;
use App\Core\Database;
use App\Core\Paginator;
use App\Core\Request;
use App\Core\Response;
use App\Core\Validator;
use App\Services\CopyStatusService;
use App\Services\InventoryService;

final class InventoryController extends Controller
{
    private function filters(Request $req): array
    {
        $w = ['1=1'];
        $p = [];
        $st = $req->str('status');
        $groups = ['lost' => ['lost', 'missing'], 'damaged' => ['damaged', 'under_repair'], 'out' => ['borrowed', 'overdue']];
        if (isset($groups[$st])) {
            [$in, $ip] = Database::in($groups[$st], 'g');
            $w[] = "c.status IN $in";
            $p += $ip;
        } elseif (in_array($st, CopyStatusService::STATUSES, true)) {
            $w[] = 'c.status = :st';
            $p['st'] = $st;
        }
        if ($req->int('location')) {
            $w[] = 'c.location_id = :loc';
            $p['loc'] = $req->int('location');
        }
        if (in_array($req->str('condition'), ['new', 'good', 'fair', 'poor', 'damaged'], true)) {
            $w[] = 'c.`condition` = :cond';
            $p['cond'] = $req->str('condition');
        }
        if (($q = trim($req->str('q'))) !== '') {
            $w[] = '(c.barcode = :q1 OR c.accession_no = :q2 OR b.title LIKE :q3)';
            $p += ['q1' => $q, 'q2' => $q, 'q3' => '%' . addcslashes($q, '%_\\') . '%'];
        }
        return [implode(' AND ', $w), $p];
    }

    private const SQL = "SELECT c.*, b.title, b.id AS book_id, CONCAT(l.branch, ' — ', l.name) AS location FROM book_copies c
        JOIN books b ON b.id = c.book_id LEFT JOIN locations l ON l.id = c.location_id";

    public function index(Request $req): Response
    {
        [$w, $p] = $this->filters($req);
        $db = Database::get();
        return $this->view('admin/inventory/index', [
            'list' => new Paginator(self::SQL . " WHERE $w ORDER BY c.updated_at DESC, c.id DESC",
                "SELECT COUNT(*) FROM book_copies c JOIN books b ON b.id = c.book_id WHERE $w", $p, $req->int('page', 1), 30),
            'counts' => array_column($db->fetchAll('SELECT status, COUNT(*) n FROM book_copies GROUP BY status'), 'n', 'status'),
            'locations' => $db->fetchAll('SELECT id, branch, name FROM locations ORDER BY branch, name'),
            'logs' => $db->fetchAll('SELECT i.*, b.title, c.barcode, u.username FROM inventory_logs i LEFT JOIN books b ON b.id = i.book_id
                LEFT JOIN book_copies c ON c.id = i.copy_id LEFT JOIN users u ON u.id = i.performed_by ORDER BY i.id DESC LIMIT 15'),
        ]);
    }

    public function export(Request $req): Response
    {
        [$w, $p] = $this->filters($req);
        $rows = array_map(fn ($r) => [$r['accession_no'], $r['barcode'], $r['title'], $r['location'], $r['shelf'], $r['condition'], $r['status'],
            $r['acquisition_date'], $r['acquisition_cost'], $r['last_seen_at']], Database::get()->fetchAll(self::SQL . " WHERE $w ORDER BY c.accession_no", $p));
        return Response::download(Csv::build(['Accession', 'Barcode', 'Title', 'Location', 'Shelf', 'Condition', 'Status', 'Acquired', 'Cost', 'Last seen'], $rows),
            'inventory-' . date('Ymd') . '.csv', 'text/csv');
    }

    public function sessions(Request $req): Response
    {
        $db = Database::get();
        return $this->view('admin/inventory/sessions', [
            'rows' => $db->fetchAll("SELECT s.*, CONCAT(l.branch, ' — ', l.name) AS location, u.username,
                    (SELECT COUNT(*) FROM stocktaking_records r WHERE r.session_id = s.id) AS scanned,
                    (SELECT COUNT(*) FROM stocktaking_records r WHERE r.session_id = s.id AND r.result <> 'verified') AS issues
                FROM stocktaking_sessions s LEFT JOIN locations l ON l.id = s.location_id LEFT JOIN users u ON u.id = s.started_by ORDER BY s.started_at DESC"),
            'locations' => $db->fetchAll('SELECT id, branch, name FROM locations WHERE is_active = 1 ORDER BY branch, name'),
        ]);
    }

    public function open(Request $req): Response
    {
        $d = Validator::validate($req->only(['name', 'location_id', 'notes']), [
            'name' => 'required|max:120', 'location_id' => 'nullable|int|exists:locations,id', 'notes' => 'nullable|max:500']);
        $id = InventoryService::open($d['name'], $d['location_id'] ? (int) $d['location_id'] : null, (string) ($d['notes'] ?? ''));
        return $this->success('Stocktaking session opened. Start scanning.', "/admin/stocktake/$id");
    }

    public function session(Request $req): Response
    {
        $id = (int) $req->param('id');
        $db = Database::get();
        $s = $this->notFoundUnless($db->fetch("SELECT s.*, CONCAT(l.branch, ' — ', l.name) AS location FROM stocktaking_sessions s
            LEFT JOIN locations l ON l.id = s.location_id WHERE s.id = :id", ['id' => $id]) ?: null);
        return $this->view('admin/inventory/session', [
            's' => $s,
            'records' => $db->fetchAll('SELECT r.*, b.title, c.barcode FROM stocktaking_records r LEFT JOIN book_copies c ON c.id = r.copy_id
                LEFT JOIN books b ON b.id = c.book_id WHERE r.session_id = :s ORDER BY r.id DESC', ['s' => $id]),
            'unscanned' => InventoryService::unscanned($id),
        ]);
    }

    public function scan(Request $req): Response
    {
        $id = (int) $req->param('id');
        try {
            $r = InventoryService::scan($id, $req->str('code'), $req->str('note') ?: null, $req->bool('damaged'));
        } catch (BusinessException $e) {
            if ($req->isAjax()) {
                return $this->json(['ok' => false, 'message' => $e->getMessage()], 422);
            }
            throw $e;
        }
        if ($req->isAjax()) {
            return $this->json(['ok' => true, 'result' => $r['result'], 'message' => $r['message'],
                'title' => $r['copy']['title'] ?? null, 'barcode' => $r['copy']['barcode'] ?? $req->str('code')]);
        }
        \App\Core\Session::flash($r['result'] === 'verified' ? 'success' : 'warning', $r['message']);
        return $this->redirect("/admin/stocktake/$id");
    }

    public function close(Request $req): Response
    {
        $id = (int) $req->param('id');
        $n = InventoryService::close($id, $req->bool('mark_missing'));
        return $this->success('Session closed.' . ($n ? " $n unscanned cop(ies) marked missing." : ''), "/admin/stocktake/$id");
    }
}
