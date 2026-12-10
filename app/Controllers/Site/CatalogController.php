<?php
declare(strict_types=1);

namespace App\Controllers\Site;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Database;
use App\Core\HttpException;
use App\Core\Paginator;
use App\Core\Request;
use App\Core\Response;
use App\Services\CatalogService;
use App\Services\HoldService;
use App\Services\PolicyService;

final class CatalogController extends Controller
{
    public function index(Request $req): Response
    {
        $f = [
            'q' => mb_substr($req->str('q'), 0, 100), 'category' => $req->int('category'), 'ctype' => $req->int('ctype'),
            'language' => $req->str('language'), 'availability' => $req->str('availability'), 'sort' => $req->str('sort'),
            'year_from' => $req->int('year_from') ?: null, 'year_to' => $req->int('year_to') ?: null,
        ];
        [$sql, $count, $p] = CatalogService::searchQuery($f);
        $db = Database::get();
        return $this->view('site/catalog', [
            'f' => $f,
            'page' => new Paginator($sql, $count, $p, $req->int('page', 1), 12),
            'categories' => $db->fetchAll('SELECT id, name FROM categories WHERE is_active = 1 ORDER BY name'),
            'ctypes' => $db->fetchAll('SELECT id, name FROM collection_types ORDER BY name'),
            'languages' => array_column($db->fetchAll("SELECT DISTINCT language FROM books WHERE status = 'active' ORDER BY language"), 'language'),
        ]);
    }

    public function show(Request $req): Response
    {
        $db = Database::get();
        $id = (int) $req->param('id');
        $book = $db->fetch("SELECT b.*, c.name AS category, ct.name AS collection_type, ct.is_loanable, p.name AS publisher
                            FROM books b LEFT JOIN categories c ON c.id = b.category_id JOIN collection_types ct ON ct.id = b.collection_type_id
                            LEFT JOIN publishers p ON p.id = b.publisher_id WHERE b.id = :id", ['id' => $id]);
        $u = Auth::user();
        if (!$book || ($book['status'] !== 'active' && !Auth::isStaff())) {
            throw new HttpException(404);
        }
        $copies = $db->fetchAll("SELECT c.id, c.barcode, c.shelf, c.status, c.`condition`, l.name AS location, l.branch,
                                   (SELECT lo.due_at FROM loans lo WHERE lo.open_copy_id = c.id) AS due_at
                                 FROM book_copies c LEFT JOIN locations l ON l.id = c.location_id
                                 WHERE c.book_id = :id AND c.status NOT IN ('archived','discarded') ORDER BY c.id", ['id' => $id]);
        $available = count(array_filter($copies, fn ($c) => $c['status'] === 'available'));
        $state = ['request' => null, 'hold' => null, 'loan' => null, 'blockers' => [], 'position' => null];
        if ($u && $u['role'] === 'student') {
            $uid = (int) $u['id'];
            $state['request'] = $db->fetch("SELECT * FROM borrowing_requests WHERE user_id = :u AND book_id = :b AND active_book_id IS NOT NULL", ['u' => $uid, 'b' => $id]);
            $state['hold'] = $db->fetch("SELECT * FROM reservations WHERE user_id = :u AND book_id = :b AND active_book_id IS NOT NULL", ['u' => $uid, 'b' => $id]);
            $state['loan'] = $db->fetch("SELECT l.* FROM loans l JOIN book_copies c ON c.id = l.copy_id WHERE l.user_id = :u AND c.book_id = :b AND l.returned_at IS NULL AND l.status IN ('borrowed','overdue')", ['u' => $uid, 'b' => $id]);
            $state['blockers'] = PolicyService::blockers($uid, $available > 0 ? 'request' : 'hold', $available > 0);
            if ($state['hold']) {
                $state['position'] = HoldService::position((int) $state['hold']['id']);
            }
        }
        return $this->view('site/book', [
            'book' => $book,
            'authors' => CatalogService::authorsOf($id),
            'subjects' => CatalogService::namesOf($id, 'subjects', 'book_subjects', 'subject_id'),
            'tags' => CatalogService::namesOf($id, 'tags', 'book_tags', 'tag_id'),
            'copies' => $copies,
            'available' => $available,
            'waiting' => (int) $db->fetchColumn("SELECT COUNT(*) FROM reservations WHERE book_id = :b AND status = 'waiting'", ['b' => $id]),
            'nextDue' => $db->fetchColumn("SELECT MIN(l.due_at) FROM loans l JOIN book_copies c ON c.id = l.copy_id WHERE c.book_id = :b AND l.returned_at IS NULL AND l.status IN ('borrowed','overdue')", ['b' => $id]),
            'rule' => $u && $u['role'] === 'student' ? PolicyService::ruleForUserBook((int) $u['id'], $id) : PolicyService::rule(null, (int) $book['collection_type_id']),
            'state' => $state,
            'related' => CatalogService::recommendations($id),
            'pickupLocations' => $db->fetchAll('SELECT id, branch, name FROM locations WHERE is_pickup = 1 AND is_active = 1 ORDER BY branch, name'),
        ]);
    }

    public function suggest(Request $req): Response
    {
        return $this->json(['items' => CatalogService::suggest(mb_substr($req->str('q'), 0, 60))]);
    }
}
