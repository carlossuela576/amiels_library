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
use App\Core\Session;
use App\Core\Uploader;
use App\Core\Validator;
use App\Services\AuditService;
use App\Services\CatalogService;
use App\Services\HoldService;

final class BookController extends Controller
{
    private function lookups(): array
    {
        $db = Database::get();
        return [
            'categories' => $db->fetchAll('SELECT id, name FROM categories WHERE is_active = 1 ORDER BY name'),
            'ctypes' => $db->fetchAll('SELECT id, name, is_loanable FROM collection_types ORDER BY name'),
            'locations' => $db->fetchAll('SELECT id, branch, name FROM locations WHERE is_active = 1 ORDER BY branch, name'),
        ];
    }

    public function index(Request $req): Response
    {
        $f = $req->allQuery();
        $f['status'] = in_array($f['status'] ?? '', ['active', 'archived'], true) ? $f['status'] : '';
        [$sql, $count, $p] = CatalogService::searchQuery($f, true);
        $list = new Paginator($sql, $count, $p, $req->int('page', 1), 25);
        return $this->view('admin/books/index', ['list' => $list] + $this->lookups());
    }

    public function create(Request $req): Response
    {
        return $this->view('admin/books/form', ['b' => null] + $this->lookups());
    }

    private const FIELDS = ['isbn', 'title', 'subtitle', 'authors', 'publisher', 'publication_year', 'edition', 'category_id', 'collection_type_id',
        'language', 'call_number', 'description', 'pages', 'acquisition_source', 'subjects', 'tags', 'holds_allowed'];

    private function validated(Request $req): array
    {
        $d = Validator::validate($req->only(self::FIELDS), [
            'isbn' => 'nullable|isbn', 'title' => 'required|max:255', 'subtitle' => 'nullable|max:255', 'authors' => 'required|max:500',
            'publisher' => 'nullable|max:150', 'publication_year' => 'nullable|int|between:1000,' . ((int) date('Y') + 1),
            'edition' => 'nullable|max:50', 'category_id' => 'nullable|int|exists:categories,id',
            'collection_type_id' => 'required|int|exists:collection_types,id', 'language' => 'nullable|max:40', 'call_number' => 'nullable|max:60',
            'description' => 'nullable|max:5000', 'pages' => 'nullable|int|between:1,20000', 'acquisition_source' => 'nullable|in:purchase,donation,exchange,import,other',
            'subjects' => 'nullable|max:500', 'tags' => 'nullable|max:500',
        ], ['collection_type_id' => 'Collection type', 'category_id' => 'Category']);
        $d = array_map(fn ($v) => $v ?? '', $d);
        $d['holds_allowed'] = $req->bool('holds_allowed') ? 1 : 0;
        $file = $req->file('cover');
        if ($file && ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            $d['cover_path'] = Uploader::image($file, 'covers');
        }
        return $d;
    }

    public function store(Request $req): Response
    {
        $d = $this->validated($req);
        $id = CatalogService::saveBook($d);
        $n = max(0, min(200, $req->int('copies')));
        if ($n > 0) {
            CatalogService::addCopies($id, $n, ['location_id' => $req->int('location_id') ?: null, 'shelf' => $req->str('shelf'),
                'acquisition_date' => '', 'acquisition_cost' => $req->str('acquisition_cost'), 'condition' => 'new', 'notes' => '',
                'source' => $d['acquisition_source'] ?: 'purchase']);
        }
        return $this->success('Book added' . ($n ? " with $n cop" . ($n === 1 ? 'y' : 'ies') : '') . '.', "/admin/books/$id");
    }

    private function find(int $id): array
    {
        $b = Database::get()->fetch('SELECT b.*, c.name AS category, ct.name AS collection_type, ct.is_loanable, p.name AS publisher
            FROM books b LEFT JOIN categories c ON c.id = b.category_id JOIN collection_types ct ON ct.id = b.collection_type_id
            LEFT JOIN publishers p ON p.id = b.publisher_id WHERE b.id = :id', ['id' => $id]);
        return $this->notFoundUnless($b ?: null);
    }

    public function show(Request $req): Response
    {
        $b = $this->find((int) $req->param('id'));
        $db = Database::get();
        $id = (int) $b['id'];
        return $this->view('admin/books/show', [
            'b' => $b, 'authors' => CatalogService::authorsOf($id),
            'subjects' => CatalogService::namesOf($id, 'subjects', 'book_subjects', 'subject_id'),
            'tags' => CatalogService::namesOf($id, 'tags', 'book_tags', 'tag_id'),
            'copies' => $db->fetchAll("SELECT c.*, CONCAT(lo.branch, ' — ', lo.name) AS location,
                    (SELECT CONCAT(u.first_name, ' ', u.last_name, '|', l.due_at, '|', u.id) FROM loans l JOIN users u ON u.id = l.user_id WHERE l.open_copy_id = c.id) AS holder
                FROM book_copies c LEFT JOIN locations lo ON lo.id = c.location_id WHERE c.book_id = :b ORDER BY c.accession_no", ['b' => $id]),
            'queue' => $db->fetchAll("SELECT h.*, u.first_name, u.last_name, sp.student_no FROM reservations h JOIN users u ON u.id = h.user_id
                LEFT JOIN student_profiles sp ON sp.user_id = u.id WHERE h.book_id = :b AND h.status IN ('waiting','ready_for_pickup') ORDER BY h.status = 'waiting', h.queued_at, h.id", ['b' => $id]),
            'requests' => $db->fetchAll("SELECT r.*, u.first_name, u.last_name FROM borrowing_requests r JOIN users u ON u.id = r.user_id
                WHERE r.book_id = :b AND r.status IN ('pending','approved','ready_for_pickup') ORDER BY r.created_at", ['b' => $id]),
            'acquisitions' => $db->fetchAll('SELECT * FROM acquisition_records WHERE book_id = :b ORDER BY acquired_on DESC', ['b' => $id]),
            'loans' => (int) $db->fetchColumn('SELECT COUNT(*) FROM loans l JOIN book_copies c ON c.id = l.copy_id WHERE c.book_id = :b', ['b' => $id]),
        ] + $this->lookups());
    }

    public function edit(Request $req): Response
    {
        $b = $this->find((int) $req->param('id'));
        $id = (int) $b['id'];
        $b['authors'] = CatalogService::authorsOf($id);
        $b['subjects'] = CatalogService::namesOf($id, 'subjects', 'book_subjects', 'subject_id');
        $b['tags'] = CatalogService::namesOf($id, 'tags', 'book_tags', 'tag_id');
        return $this->view('admin/books/form', ['b' => $b] + $this->lookups());
    }

    public function update(Request $req): Response
    {
        $id = (int) $req->param('id');
        $this->find($id);
        CatalogService::saveBook($this->validated($req), $id);
        return $this->success('Book updated.', "/admin/books/$id");
    }

    public function archive(Request $req): Response
    {
        $id = (int) $req->param('id');
        $reason = trim($req->str('reason'));
        if ($reason === '') {
            return $this->error('Please give a reason for archiving.', "/admin/books/$id");
        }
        CatalogService::archiveBook($id, $reason);
        return $this->success('Title archived. It no longer appears in the public catalogue.', "/admin/books/$id");
    }

    public function restore(Request $req): Response
    {
        $id = (int) $req->param('id');
        CatalogService::restoreBook($id);
        return $this->success('Title restored.', "/admin/books/$id");
    }

    public function addCopies(Request $req): Response
    {
        $id = (int) $req->param('id');
        $d = Validator::validate($req->only(['count', 'barcode', 'accession_no', 'location_id', 'shelf', 'acquisition_date', 'acquisition_cost', 'condition', 'notes', 'source', 'supplier', 'invoice_no']), [
            'count' => 'required|int|between:1,200', 'barcode' => 'nullable|max:50|regex:/^[A-Za-z0-9-]+$/', 'accession_no' => 'nullable|max:50',
            'location_id' => 'nullable|int|exists:locations,id', 'shelf' => 'nullable|max:60', 'acquisition_date' => 'nullable|date',
            'acquisition_cost' => 'nullable|money', 'condition' => 'required|in:new,good,fair,poor', 'notes' => 'nullable|max:255',
            'source' => 'nullable|in:purchase,donation,exchange,import,other', 'supplier' => 'nullable|max:150', 'invoice_no' => 'nullable|max:60',
        ]);
        $d = array_map(fn ($v) => $v ?? '', $d);
        $ids = CatalogService::addCopies($id, (int) $d['count'], $d);
        return $this->success(count($ids) . ' cop' . (count($ids) === 1 ? 'y' : 'ies') . ' added. Use “Print labels” to print their barcodes.', "/admin/books/$id");
    }

    public function processQueue(Request $req): Response
    {
        $id = (int) $req->param('id');
        $n = HoldService::processQueue($id, $this->user()['id']);
        return $this->success($n ? "$n reservation(s) were allocated a copy." : 'No available copy could be matched to a waiting reservation.', "/admin/books/$id");
    }

    // ------------------------------------------------------------ CSV

    public function importForm(Request $req): Response
    {
        $result = Session::get('import_result');
        Session::forget('import_result');
        return $this->view('admin/books/import', ['result' => $result]);
    }

    public function import(Request $req): Response
    {
        $file = $req->file('csv');
        if (!$file || $file['error'] !== UPLOAD_ERR_OK) {
            throw new BusinessException('Please choose a CSV file to upload.');
        }
        if ($file['size'] > 5 * 1024 * 1024) {
            throw new BusinessException('The CSV file must be smaller than 5 MB.');
        }
        $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        if ($ext !== 'csv') {
            throw new BusinessException('Only .csv files are accepted.');
        }
        $rows = Csv::parse($file['tmp_name'], 2000);
        if (!$rows) {
            throw new BusinessException('The file has no data rows.');
        }
        if (!in_array('title', array_keys($rows[0]), true)) {
            throw new BusinessException('The header row must include at least a "title" column. Download the template for the expected format.');
        }
        $result = CatalogService::importCsv($rows);
        AuditService::log('book.import', 'book', null, "CSV import: {$result['created']} titles, {$result['copies']} copies, " . count($result['errors']) . ' error(s)');
        Session::set('import_result', $result);
        Session::flash($result['errors'] ? 'warning' : 'success', "Imported {$result['created']} title(s) and {$result['copies']} cop(ies)." . ($result['errors'] ? ' Some rows were skipped.' : ''));
        return $this->redirect('/admin/books/import');
    }

    public function template(Request $req): Response
    {
        $sample = [['9780132350884', 'Clean Code', 'A Handbook of Agile Software Craftsmanship', 'Robert C. Martin', 'Prentice Hall', '2008', '1st',
            'Computer Science', 'GEN', 'English', 'QA76.76 .M37 2008', '464', 'Software engineering; Programming', 'programming', '', '2', '2450.00', 'General Stacks', 'A-12']];
        return Response::download(Csv::build(CatalogService::CSV_HEADERS, $sample), 'book-import-template.csv', 'text/csv');
    }

    public function export(Request $req): Response
    {
        $f = $req->allQuery();
        [$sql, , $p] = CatalogService::searchQuery($f, true);
        $rows = array_map(fn ($b) => [$b['id'], $b['isbn'], $b['title'], $b['subtitle'], $b['authors'], $b['publisher'], $b['publication_year'], $b['edition'],
            $b['category'], $b['collection_type'], $b['language'], $b['call_number'], $b['total_copies'], $b['available_copies'], $b['loan_count'], $b['status']],
            Database::get()->fetchAll($sql, $p));
        return Response::download(Csv::build(['ID', 'ISBN', 'Title', 'Subtitle', 'Authors', 'Publisher', 'Year', 'Edition', 'Category', 'Collection',
            'Language', 'Call number', 'Copies', 'Available', 'Times borrowed', 'Status'], $rows), 'catalogue-' . date('Ymd') . '.csv', 'text/csv');
    }
}
