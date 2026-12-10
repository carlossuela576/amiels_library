<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Barcode;
use App\Core\Controller;
use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Core\Validator;
use App\Services\CatalogService;
use App\Services\CopyStatusService;

final class CopyController extends Controller
{
    private function find(int $id): array
    {
        return $this->notFoundUnless(Database::get()->fetch('SELECT c.*, b.title, b.status AS book_status, b.call_number FROM book_copies c
            JOIN books b ON b.id = c.book_id WHERE c.id = :id', ['id' => $id]) ?: null);
    }

    public function show(Request $req): Response
    {
        $c = $this->find((int) $req->param('id'));
        $db = Database::get();
        return $this->view('admin/copies/show', [
            'c' => $c,
            'manual' => CopyStatusService::MANUAL[$c['status']] ?? [],
            'locations' => $db->fetchAll('SELECT id, branch, name FROM locations ORDER BY branch, name'),
            'history' => $db->fetchAll('SELECT h.*, u.username FROM copy_status_history h LEFT JOIN users u ON u.id = h.changed_by WHERE h.copy_id = :c ORDER BY h.id DESC LIMIT 50', ['c' => $c['id']]),
            'loans' => $db->fetchAll('SELECT l.*, u.first_name, u.last_name, u.id AS uid FROM loans l JOIN users u ON u.id = l.user_id WHERE l.copy_id = :c ORDER BY l.checked_out_at DESC LIMIT 30', ['c' => $c['id']]),
            'logs' => $db->fetchAll('SELECT i.*, u.username FROM inventory_logs i LEFT JOIN users u ON u.id = i.performed_by WHERE i.copy_id = :c ORDER BY i.id DESC LIMIT 30', ['c' => $c['id']]),
        ]);
    }

    public function update(Request $req): Response
    {
        $id = (int) $req->param('id');
        $this->find($id);
        $d = Validator::validate($req->only(['barcode', 'accession_no', 'location_id', 'shelf', 'acquisition_date', 'acquisition_cost', 'condition', 'notes']), [
            'barcode' => 'required|max:50|regex:/^[A-Za-z0-9-]+$/', 'accession_no' => 'required|max:50', 'location_id' => 'nullable|int|exists:locations,id',
            'shelf' => 'nullable|max:60', 'acquisition_date' => 'nullable|date', 'acquisition_cost' => 'nullable|money',
            'condition' => 'required|in:new,good,fair,poor,damaged', 'notes' => 'nullable|max:255',
        ]);
        CatalogService::updateCopy($id, array_map(fn ($v) => $v ?? '', $d));
        return $this->success('Copy updated.', "/admin/copies/$id");
    }

    public function status(Request $req): Response
    {
        $id = (int) $req->param('id');
        $this->find($id);
        CatalogService::setCopyStatus($id, $req->str('status'), trim($req->str('reason')));
        return $this->success('Copy status updated.', "/admin/copies/$id");
    }

    /** Printable label sheet: ?book=ID or ?ids=1,2,3 or ?from=accession&to=accession. */
    public function labels(Request $req): Response
    {
        $db = Database::get();
        $sql = 'SELECT c.id, c.barcode, c.accession_no, c.shelf, b.title, b.call_number FROM book_copies c JOIN books b ON b.id = c.book_id';
        if ($req->int('book')) {
            $rows = $db->fetchAll("$sql WHERE c.book_id = :b AND c.status NOT IN ('archived','discarded') ORDER BY c.accession_no", ['b' => $req->int('book')]);
        } elseif ($req->str('ids') !== '') {
            $ids = array_slice(array_filter(array_map('intval', explode(',', $req->str('ids')))), 0, 500);
            [$in, $p] = Database::in($ids ?: [0], 'i');
            $rows = $db->fetchAll("$sql WHERE c.id IN $in ORDER BY c.accession_no", $p);
        } else {
            $rows = $db->fetchAll("$sql WHERE c.status NOT IN ('archived','discarded') ORDER BY c.id DESC LIMIT 60");
        }
        foreach ($rows as &$r) {
            $r['svg'] = Barcode::svg($r['barcode'], 40, 1.3, true);
        }
        unset($r);
        return $this->view('admin/copies/labels', ['rows' => $rows]);
    }

    public function barcode(Request $req): Response
    {
        $code = (string) $req->param('code');
        if (!preg_match('/^[\x20-\x7E]{1,60}$/', $code)) {
            return Response::html('Invalid code', 400);
        }
        return (new Response(Barcode::svg($code), 200, ['Content-Type' => 'image/svg+xml', 'Cache-Control' => 'private, max-age=86400']));
    }
}
