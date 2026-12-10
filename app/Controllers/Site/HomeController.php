<?php
declare(strict_types=1);

namespace App\Controllers\Site;

use App\Core\Clock;
use App\Core\Controller;
use App\Core\Database;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;

final class HomeController extends Controller
{
    public static function visibleAnnouncements(int $limit, ?string $type = null): array
    {
        $u = \App\Core\Auth::user();
        $aud = ["'public'"];
        if ($u) {
            $aud[] = $u['role'] === 'staff' ? "'staff'" : "'students'";
            if ($u['role'] === 'staff') {
                $aud[] = "'students'";
            }
        }
        $sql = 'SELECT * FROM announcements WHERE is_published = 1 AND audience IN (' . implode(',', $aud) . ')
                AND (publish_at IS NULL OR publish_at <= :n) AND (expires_at IS NULL OR expires_at > :n2)';
        $p = ['n' => Clock::nowSql(), 'n2' => Clock::nowSql()];
        if ($type) {
            $sql .= ' AND type = :t';
            $p['t'] = $type;
        }
        return Database::get()->fetchAll($sql . " ORDER BY is_pinned DESC, COALESCE(publish_at, created_at) DESC LIMIT $limit", $p);
    }

    public function index(Request $req): Response
    {
        $db = Database::get();
        $bookCols = "b.id, b.title, b.cover_path, (SELECT GROUP_CONCAT(a.name SEPARATOR ', ') FROM book_authors ba JOIN authors a ON a.id = ba.author_id WHERE ba.book_id = b.id) AS authors,
                     (SELECT COUNT(*) FROM book_copies x WHERE x.book_id = b.id AND x.status = 'available') AS available_copies";
        return $this->view('site/home', [
            'announcements' => self::visibleAnnouncements(4),
            'newBooks' => $db->fetchAll("SELECT $bookCols FROM books b WHERE b.status = 'active' ORDER BY b.created_at DESC, b.id DESC LIMIT 6"),
            'popular' => $db->fetchAll("SELECT $bookCols, COUNT(l.id) AS n FROM books b JOIN book_copies c ON c.book_id = b.id JOIN loans l ON l.copy_id = c.id
                                        WHERE b.status = 'active' GROUP BY b.id, b.title, b.cover_path ORDER BY n DESC LIMIT 6"),
            'categories' => $db->fetchAll("SELECT c.id, c.name, COUNT(b.id) n FROM categories c LEFT JOIN books b ON b.category_id = c.id AND b.status = 'active'
                                           WHERE c.is_active = 1 GROUP BY c.id, c.name HAVING n > 0 ORDER BY c.name"),
            'stats' => [
                'titles' => (int) $db->fetchColumn("SELECT COUNT(*) FROM books WHERE status = 'active'"),
                'copies' => (int) $db->fetchColumn("SELECT COUNT(*) FROM book_copies WHERE status NOT IN ('archived','discarded','lost','missing')"),
                'available' => (int) $db->fetchColumn("SELECT COUNT(*) FROM book_copies WHERE status = 'available'"),
            ],
        ]);
    }

    public function page(Request $req): Response
    {
        $page = Database::get()->fetch('SELECT * FROM content_pages WHERE slug = :s AND is_published = 1', ['s' => $req->param('slug')]);
        if (!$page) {
            throw new HttpException(404);
        }
        return $this->view('site/page', ['page' => $page]);
    }

    public function faq(Request $req): Response
    {
        return $this->view('site/faq', ['faqs' => Database::get()->fetchAll('SELECT * FROM faqs WHERE is_published = 1 ORDER BY sort_order, id')]);
    }

    public function news(Request $req): Response
    {
        return $this->view('site/news', ['items' => self::visibleAnnouncements(50)]);
    }
}
