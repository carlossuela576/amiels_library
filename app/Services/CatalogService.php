<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Auth;
use App\Core\BusinessException;
use App\Core\Clock;
use App\Core\Database;
use App\Core\Validator;

/** Titles (bibliographic records), physical copies, authors/tags, OPAC search, CSV import/export. */
final class CatalogService
{
    public static function saveBook(array $d, ?int $id = null): int
    {
        return Database::get()->transaction(function (Database $db) use ($d, $id): int {
            $isbn = !empty($d['isbn']) ? Validator::normalizeIsbn($d['isbn']) : null;
            if ($isbn !== null) {
                $dup = $db->fetchColumn('SELECT id FROM books WHERE isbn = :i' . ($id ? ' AND id <> :id' : ''), ['i' => $isbn] + ($id ? ['id' => $id] : []));
                if ($dup) {
                    throw new BusinessException("Another title already uses ISBN $isbn (book #$dup).");
                }
            }
            $publisherId = !empty($d['publisher']) ? self::lookupOrCreate('publishers', trim($d['publisher'])) : null;
            $row = [
                'isbn' => $isbn, 'title' => $d['title'], 'subtitle' => $d['subtitle'] ?: null, 'publisher_id' => $publisherId,
                'publication_year' => $d['publication_year'] ?: null, 'edition' => $d['edition'] ?: null,
                'category_id' => $d['category_id'] ?: null, 'collection_type_id' => (int) $d['collection_type_id'],
                'language' => $d['language'] ?: 'English', 'call_number' => $d['call_number'] ?: null,
                'description' => $d['description'] ?: null, 'pages' => $d['pages'] ?: null,
                'acquisition_source' => $d['acquisition_source'] ?: null, 'holds_allowed' => (int) ($d['holds_allowed'] ?? 1),
            ];
            if (!empty($d['cover_path'])) {
                $row['cover_path'] = $d['cover_path'];
            }
            if ($id) {
                $before = $db->fetch('SELECT * FROM books WHERE id = :id FOR UPDATE', ['id' => $id]);
                if (!$before) {
                    throw new BusinessException('Book not found.');
                }
                $db->update('books', $row, 'id = :id', ['id' => $id]);
                AuditService::log('book.update', 'book', $id, "Updated \"{$d['title']}\"", $before, $row);
            } else {
                $row['created_by'] = Auth::id();
                $row['created_at'] = Clock::nowSql();
                $id = $db->insert('books', $row);
                AuditService::log('book.create', 'book', $id, "Added \"{$d['title']}\"");
            }
            self::syncNames($id, 'authors', 'book_authors', 'author_id', self::splitList($d['authors'] ?? ''), true);
            self::syncNames($id, 'subjects', 'book_subjects', 'subject_id', self::splitList($d['subjects'] ?? ''));
            self::syncNames($id, 'tags', 'book_tags', 'tag_id', self::splitList($d['tags'] ?? ''));
            if (!empty($d['cover_path'])) {
                $db->query('UPDATE book_images SET is_primary = 0 WHERE book_id = :b', ['b' => $id]);
                $db->insert('book_images', ['book_id' => $id, 'path' => $d['cover_path'], 'is_primary' => 1, 'uploaded_by' => Auth::id(), 'created_at' => Clock::nowSql()]);
            }
            return $id;
        });
    }

    public static function splitList(string $s): array
    {
        $parts = preg_split('/[;\n]|,(?![^()]*\))/', $s) ?: [];
        return array_values(array_unique(array_filter(array_map(fn ($x) => mb_substr(trim($x), 0, 190), $parts), fn ($x) => $x !== '')));
    }

    private static function lookupOrCreate(string $table, string $name): int
    {
        $db = Database::get();
        $id = $db->fetchColumn("SELECT id FROM `$table` WHERE name = :n", ['n' => $name]);
        if ($id) {
            return (int) $id;
        }
        return $db->insert($table, ['name' => $name]);
    }

    private static function syncNames(int $bookId, string $table, string $pivot, string $fk, array $names, bool $ordered = false): void
    {
        $db = Database::get();
        $db->query("DELETE FROM `$pivot` WHERE book_id = :b", ['b' => $bookId]);
        foreach ($names as $i => $n) {
            $row = ['book_id' => $bookId, $fk => self::lookupOrCreate($table, $n)];
            if ($ordered) {
                $row['position'] = $i + 1;
            }
            $db->query('INSERT IGNORE INTO `' . $pivot . '` (' . implode(',', array_keys($row)) . ') VALUES (' . implode(',', array_map(fn ($k) => ":$k", array_keys($row))) . ')', $row);
        }
    }

    public static function authorsOf(int $bookId): string
    {
        $rows = Database::get()->fetchAll('SELECT a.name FROM book_authors ba JOIN authors a ON a.id = ba.author_id WHERE ba.book_id = :b ORDER BY ba.position', ['b' => $bookId]);
        return implode(', ', array_column($rows, 'name'));
    }

    public static function namesOf(int $bookId, string $table, string $pivot, string $fk): string
    {
        $rows = Database::get()->fetchAll("SELECT t.name FROM `$pivot` p JOIN `$table` t ON t.id = p.$fk WHERE p.book_id = :b ORDER BY t.name", ['b' => $bookId]);
        return implode(', ', array_column($rows, 'name'));
    }

    // ------------------------------------------------------------ copies

    public static function nextAccession(): string
    {
        $prefix = (string) \App\Core\Settings::get('accession_prefix', 'ACC');
        return $prefix . '-' . str_pad((string) Database::get()->nextSequence('accession'), 6, '0', STR_PAD_LEFT);
    }

    public static function nextBarcode(): string
    {
        $prefix = (string) \App\Core\Settings::get('barcode_prefix', 'AL');
        return $prefix . str_pad((string) Database::get()->nextSequence('barcode'), 8, '0', STR_PAD_LEFT);
    }

    /** Add N copies; barcodes/accession numbers auto-generated when not supplied. */
    public static function addCopies(int $bookId, int $count, array $d): array
    {
        if ($count < 1 || $count > 200) {
            throw new BusinessException('You can add between 1 and 200 copies at a time.');
        }
        return Database::get()->transaction(function (Database $db) use ($bookId, $count, $d): array {
            $book = $db->fetch('SELECT * FROM books WHERE id = :id FOR UPDATE', ['id' => $bookId]);
            if (!$book) {
                throw new BusinessException('Book not found.');
            }
            if ($book['status'] === 'archived') {
                throw new BusinessException('Restore the title before adding copies.');
            }
            $ids = [];
            for ($i = 0; $i < $count; $i++) {
                $barcode = ($count === 1 && !empty($d['barcode'])) ? trim($d['barcode']) : self::nextBarcode();
                $acc = ($count === 1 && !empty($d['accession_no'])) ? trim($d['accession_no']) : self::nextAccession();
                if ($db->fetchColumn('SELECT COUNT(*) FROM book_copies WHERE barcode = :b', ['b' => $barcode])) {
                    throw new BusinessException("Barcode $barcode is already in use.");
                }
                if ($db->fetchColumn('SELECT COUNT(*) FROM book_copies WHERE accession_no = :a', ['a' => $acc])) {
                    throw new BusinessException("Accession number $acc is already in use.");
                }
                $cid = $db->insert('book_copies', [
                    'book_id' => $bookId, 'accession_no' => $acc, 'barcode' => $barcode, 'location_id' => $d['location_id'] ?: null,
                    'shelf' => $d['shelf'] ?: null, 'acquisition_date' => $d['acquisition_date'] ?: Clock::today()->format('Y-m-d'),
                    'acquisition_cost' => ($d['acquisition_cost'] ?? '') !== '' ? $d['acquisition_cost'] : null,
                    'condition' => $d['condition'] ?: 'new', 'status' => 'available', 'notes' => $d['notes'] ?: null,
                    'created_at' => Clock::nowSql(),
                ]);
                $db->insert('copy_status_history', ['copy_id' => $cid, 'from_status' => null, 'to_status' => 'available',
                    'reason' => 'Copy added', 'changed_by' => Auth::id(), 'changed_at' => Clock::nowSql()]);
                $db->insert('inventory_logs', ['copy_id' => $cid, 'book_id' => $bookId, 'action' => 'added',
                    'details' => "Accession $acc, barcode $barcode", 'performed_by' => Auth::id(), 'created_at' => Clock::nowSql()]);
                $ids[] = $cid;
            }
            $cost = ($d['acquisition_cost'] ?? '') !== '' ? $d['acquisition_cost'] : null;
            $db->insert('acquisition_records', [
                'book_id' => $bookId, 'copies_added' => $count, 'source' => $d['source'] ?? ($book['acquisition_source'] ?: 'purchase'),
                'supplier' => $d['supplier'] ?? null ?: null, 'invoice_no' => $d['invoice_no'] ?? null ?: null,
                'unit_cost' => $cost, 'total_cost' => $cost !== null ? number_format((float) $cost * $count, 2, '.', '') : null,
                'acquired_on' => $d['acquisition_date'] ?: Clock::today()->format('Y-m-d'), 'recorded_by' => Auth::id(), 'created_at' => Clock::nowSql(),
            ]);
            AuditService::log('copy.add', 'book', $bookId, "Added $count cop" . ($count === 1 ? 'y' : 'ies') . " to \"{$book['title']}\"");
            // New copies serve the reservation queue first.
            HoldService::processQueue($bookId, Auth::id());
            return $ids;
        });
    }

    public static function updateCopy(int $copyId, array $d): void
    {
        Database::get()->transaction(function (Database $db) use ($copyId, $d): void {
            $c = CopyStatusService::lock($copyId);
            foreach (['barcode' => 'Barcode', 'accession_no' => 'Accession number'] as $col => $lbl) {
                if ($db->fetchColumn("SELECT COUNT(*) FROM book_copies WHERE $col = :v AND id <> :id", ['v' => $d[$col], 'id' => $copyId])) {
                    throw new BusinessException("$lbl {$d[$col]} is already in use.");
                }
            }
            $db->update('book_copies', [
                'barcode' => $d['barcode'], 'accession_no' => $d['accession_no'], 'location_id' => $d['location_id'] ?: null,
                'shelf' => $d['shelf'] ?: null, 'acquisition_date' => $d['acquisition_date'] ?: null,
                'acquisition_cost' => ($d['acquisition_cost'] ?? '') !== '' ? $d['acquisition_cost'] : null,
                'condition' => $d['condition'], 'notes' => $d['notes'] ?: null,
            ], 'id = :id', ['id' => $copyId]);
            if ($c['condition'] !== $d['condition']) {
                $db->insert('inventory_logs', ['copy_id' => $copyId, 'book_id' => $c['book_id'], 'action' => 'condition_changed',
                    'details' => "{$c['condition']} → {$d['condition']}", 'performed_by' => Auth::id(), 'created_at' => Clock::nowSql()]);
            }
            AuditService::log('copy.update', 'copy', $copyId, "Updated copy {$d['barcode']}", $c, $d);
        });
    }

    /**
     * Manual status change from the copy screen (validated by CopyStatusService::MANUAL).
     * Handles side effects: captured holds/allocated requests are re-queued; found copies re-enter circulation.
     */
    public static function setCopyStatus(int $copyId, string $to, string $reason): void
    {
        if (trim($reason) === '') {
            throw new BusinessException('Please give a reason for the status change.');
        }
        Database::get()->transaction(function (Database $db) use ($copyId, $to, $reason): void {
            $c = CopyStatusService::lock($copyId);
            $from = $c['status'];
            if (!in_array($to, CopyStatusService::MANUAL[$from] ?? [], true)) {
                throw new BusinessException('Status cannot be changed manually from ' . str_replace('_', ' ', $from) . ' to ' . str_replace('_', ' ', $to)
                    . (in_array($from, ['borrowed', 'overdue'], true) ? '. Use Returns (or mark the loan lost) instead.' : '.'));
            }
            if (in_array($from, ['lost', 'missing'], true) && $to === 'available') {
                CirculationService::copyFound($copyId, $reason);
                return;
            }
            if ($from === 'reserved') {
                HoldService::requeueCaptured($copyId, $to, Auth::id());
            }
            if ($from === 'requested') {
                $r = $db->fetch("SELECT * FROM borrowing_requests WHERE copy_id = :c AND status IN ('approved','ready_for_pickup') FOR UPDATE", ['c' => $copyId]);
                if ($r) {
                    $db->query("UPDATE borrowing_requests SET status = 'pending', copy_id = NULL, pickup_deadline = NULL WHERE id = :id", ['id' => $r['id']]);
                    NotificationService::notify((int) $r['user_id'], 'request', 'Request update',
                        'The copy allocated to your request is no longer available. Your request is back in the approval queue.', '/student/requests', 'req-requeue:' . $r['id'] . ':' . $copyId);
                }
            }
            if (in_array($to, ['available'], true) && in_array($from, ['damaged', 'under_repair', 'in_transit', 'on_hold', 'archived'], true)) {
                if ($from === 'archived') {
                    $bookStatus = $db->fetchColumn('SELECT status FROM books WHERE id = :b', ['b' => $c['book_id']]);
                    if ($bookStatus === 'archived') {
                        throw new BusinessException('Restore the title before restoring its copies.');
                    }
                }
                if (in_array($from, ['damaged', 'under_repair'], true)) {
                    $db->query("UPDATE book_copies SET `condition` = 'fair' WHERE id = :id AND `condition` = 'damaged'", ['id' => $copyId]);
                }
                HoldService::routeCopy($copyId, Auth::id(), $reason);
            } else {
                CopyStatusService::change($copyId, $to, $reason);
                if ($to === 'damaged') {
                    $db->query("UPDATE book_copies SET `condition` = 'damaged' WHERE id = :id", ['id' => $copyId]);
                }
            }
            $db->insert('inventory_logs', ['copy_id' => $copyId, 'book_id' => $c['book_id'], 'action' => 'status_changed',
                'details' => mb_substr("$from → $to: $reason", 0, 500), 'performed_by' => Auth::id(), 'created_at' => Clock::nowSql()]);
            AuditService::log('copy.status', 'copy', $copyId, "Copy {$c['barcode']}: $from → $to ($reason)");
        });
    }

    /** Archive a title. Refused while any copy is in circulation; waiting holds and pending requests are cancelled. */
    public static function archiveBook(int $bookId, string $reason): void
    {
        Database::get()->transaction(function (Database $db) use ($bookId, $reason): void {
            $b = $db->fetch('SELECT * FROM books WHERE id = :id FOR UPDATE', ['id' => $bookId]);
            if (!$b || $b['status'] === 'archived') {
                throw new BusinessException('This title is already archived.');
            }
            [$in, $p] = Database::in(CopyStatusService::IN_CIRCULATION, 's');
            $busy = (int) $db->fetchColumn("SELECT COUNT(*) FROM book_copies WHERE book_id = :b AND status IN $in", ['b' => $bookId] + $p);
            if ($busy > 0) {
                throw new BusinessException("$busy cop" . ($busy === 1 ? 'y is' : 'ies are') . ' currently borrowed, allocated or on the hold shelf. Archive after they are returned.');
            }
            foreach ($db->fetchAll("SELECT id FROM borrowing_requests WHERE book_id = :b AND status = 'pending'", ['b' => $bookId]) as $r) {
                CirculationService::reject((int) $r['id'], 'Title withdrawn from the collection');
            }
            foreach ($db->fetchAll("SELECT id FROM reservations WHERE book_id = :b AND status = 'waiting'", ['b' => $bookId]) as $r) {
                HoldService::cancel((int) $r['id'], (int) Auth::id(), true, 'Title withdrawn from the collection');
            }
            foreach ($db->fetchAll("SELECT id FROM book_copies WHERE book_id = :b AND status IN ('available','on_hold','damaged')", ['b' => $bookId]) as $c) {
                CopyStatusService::change((int) $c['id'], 'archived', 'Title archived: ' . $reason);
            }
            $db->query("UPDATE books SET status = 'archived', archived_at = :n WHERE id = :id", ['n' => Clock::nowSql(), 'id' => $bookId]);
            AuditService::log('book.archive', 'book', $bookId, "Archived \"{$b['title']}\": $reason");
        });
    }

    public static function restoreBook(int $bookId): void
    {
        Database::get()->transaction(function (Database $db) use ($bookId): void {
            $b = $db->fetch('SELECT * FROM books WHERE id = :id FOR UPDATE', ['id' => $bookId]);
            if (!$b || $b['status'] !== 'archived') {
                throw new BusinessException('This title is not archived.');
            }
            $db->query("UPDATE books SET status = 'active', archived_at = NULL WHERE id = :id", ['id' => $bookId]);
            foreach ($db->fetchAll("SELECT id FROM book_copies WHERE book_id = :b AND status = 'archived'", ['b' => $bookId]) as $c) {
                CopyStatusService::change((int) $c['id'], 'available', 'Title restored');
            }
            AuditService::log('book.restore', 'book', $bookId, "Restored \"{$b['title']}\"");
        });
    }

    // ------------------------------------------------------------ OPAC

    /** Public catalogue search with filters. Returns [sql, countSql, params]. */
    public static function searchQuery(array $f, bool $includeArchived = false): array
    {
        $where = [];
        $p = [];
        if (!$includeArchived) {
            $where[] = "b.status = 'active'";
        } elseif (!empty($f['status'])) {
            $where[] = 'b.status = :bstatus';
            $p['bstatus'] = $f['status'];
        }
        if (!empty($f['q'])) {
            $q = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $f['q']) . '%';
            $where[] = '(b.title LIKE :q1 OR b.subtitle LIKE :q2 OR b.isbn LIKE :q3 OR b.call_number LIKE :q4
                        OR EXISTS (SELECT 1 FROM book_authors ba JOIN authors a ON a.id = ba.author_id WHERE ba.book_id = b.id AND a.name LIKE :q5)
                        OR EXISTS (SELECT 1 FROM book_tags bt JOIN tags t ON t.id = bt.tag_id WHERE bt.book_id = b.id AND t.name LIKE :q6)
                        OR EXISTS (SELECT 1 FROM book_subjects bs JOIN subjects s ON s.id = bs.subject_id WHERE bs.book_id = b.id AND s.name LIKE :q7)
                        OR EXISTS (SELECT 1 FROM book_copies bc WHERE bc.book_id = b.id AND (bc.barcode = :q8 OR bc.accession_no = :q9)))';
            for ($i = 1; $i <= 7; $i++) {
                $p["q$i"] = $q;
            }
            $p['q8'] = $f['q'];
            $p['q9'] = $f['q'];
        }
        if (!empty($f['category'])) {
            $where[] = 'b.category_id = :cat';
            $p['cat'] = (int) $f['category'];
        }
        if (!empty($f['ctype'])) {
            $where[] = 'b.collection_type_id = :ct';
            $p['ct'] = (int) $f['ctype'];
        }
        if (!empty($f['language'])) {
            $where[] = 'b.language = :lang';
            $p['lang'] = $f['language'];
        }
        if (!empty($f['year_from'])) {
            $where[] = 'b.publication_year >= :yf';
            $p['yf'] = (int) $f['year_from'];
        }
        if (!empty($f['year_to'])) {
            $where[] = 'b.publication_year <= :yt';
            $p['yt'] = (int) $f['year_to'];
        }
        if (($f['availability'] ?? '') === 'available') {
            $where[] = "EXISTS (SELECT 1 FROM book_copies c2 WHERE c2.book_id = b.id AND c2.status = 'available')";
        } elseif (($f['availability'] ?? '') === 'unavailable') {
            $where[] = "NOT EXISTS (SELECT 1 FROM book_copies c2 WHERE c2.book_id = b.id AND c2.status = 'available')";
        }
        if (!empty($f['condition'])) {
            $where[] = 'EXISTS (SELECT 1 FROM book_copies c3 WHERE c3.book_id = b.id AND c3.`condition` = :cond)';
            $p['cond'] = $f['condition'];
        }
        $w = $where ? 'WHERE ' . implode(' AND ', $where) : '';
        $order = match ($f['sort'] ?? '') {
            'title'   => 'b.title ASC',
            'year'    => 'b.publication_year DESC, b.title',
            'popular' => 'loan_count DESC, b.title',
            default   => 'b.created_at DESC, b.id DESC',
        };
        $sql = "SELECT b.*, c.name AS category, ct.name AS collection_type, ct.is_loanable, p.name AS publisher,
                  (SELECT GROUP_CONCAT(a.name ORDER BY ba.position SEPARATOR ', ') FROM book_authors ba JOIN authors a ON a.id = ba.author_id WHERE ba.book_id = b.id) AS authors,
                  (SELECT COUNT(*) FROM book_copies x WHERE x.book_id = b.id AND x.status NOT IN ('archived','discarded')) AS total_copies,
                  (SELECT COUNT(*) FROM book_copies x WHERE x.book_id = b.id AND x.status = 'available') AS available_copies,
                  (SELECT COUNT(*) FROM loans l JOIN book_copies x ON x.id = l.copy_id WHERE x.book_id = b.id) AS loan_count
                FROM books b
                LEFT JOIN categories c ON c.id = b.category_id
                LEFT JOIN publishers p ON p.id = b.publisher_id
                JOIN collection_types ct ON ct.id = b.collection_type_id
                $w ORDER BY $order";
        return [$sql, "SELECT COUNT(*) FROM books b $w", $p];
    }

    public static function suggest(string $q, int $limit = 8): array
    {
        if (mb_strlen($q) < 2) {
            return [];
        }
        $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q) . '%';
        return Database::get()->fetchAll(
            "SELECT b.id, b.title, (SELECT GROUP_CONCAT(a.name SEPARATOR ', ') FROM book_authors ba JOIN authors a ON a.id = ba.author_id WHERE ba.book_id = b.id) AS authors
             FROM books b WHERE b.status = 'active' AND (b.title LIKE :q OR b.isbn LIKE :q2
               OR EXISTS (SELECT 1 FROM book_authors ba JOIN authors a ON a.id = ba.author_id WHERE ba.book_id = b.id AND a.name LIKE :q3))
             ORDER BY b.title LIMIT $limit", ['q' => $like, 'q2' => $like, 'q3' => $like]);
    }

    /** "Borrowers who borrowed this also borrowed" + same category fallback. */
    public static function recommendations(int $bookId, ?int $userId = null, int $limit = 6): array
    {
        $db = Database::get();
        $rows = $db->fetchAll(
            "SELECT b.id, b.title, b.cover_path, COUNT(DISTINCT l2.user_id) AS score
             FROM loans l1 JOIN book_copies c1 ON c1.id = l1.copy_id
             JOIN loans l2 ON l2.user_id = l1.user_id JOIN book_copies c2 ON c2.id = l2.copy_id
             JOIN books b ON b.id = c2.book_id
             WHERE c1.book_id = :b AND c2.book_id <> :b2 AND b.status = 'active'
             GROUP BY b.id, b.title, b.cover_path ORDER BY score DESC, b.title LIMIT $limit", ['b' => $bookId, 'b2' => $bookId]);
        if (count($rows) < $limit) {
            $have = array_merge([$bookId], array_column($rows, 'id'));
            [$in, $p] = Database::in($have, 'h');
            $more = $db->fetchAll("SELECT b.id, b.title, b.cover_path, 0 AS score FROM books b
                WHERE b.status = 'active' AND b.category_id = (SELECT category_id FROM books WHERE id = :b) AND b.id NOT IN $in
                ORDER BY b.created_at DESC LIMIT " . ($limit - count($rows)), ['b' => $bookId] + $p);
            $rows = array_merge($rows, $more);
        }
        return $rows;
    }

    /** Personalised suggestions for a student based on categories they borrow most. */
    public static function forStudent(int $userId, int $limit = 6): array
    {
        return Database::get()->fetchAll(
            "SELECT b.id, b.title, b.cover_path FROM books b
             WHERE b.status = 'active' AND b.category_id IN (
                 SELECT cat FROM (SELECT b2.category_id AS cat, COUNT(*) n FROM loans l JOIN book_copies c ON c.id = l.copy_id JOIN books b2 ON b2.id = c.book_id
                                  WHERE l.user_id = :u AND b2.category_id IS NOT NULL GROUP BY b2.category_id ORDER BY n DESC LIMIT 3) t)
               AND b.id NOT IN (SELECT c.book_id FROM loans l JOIN book_copies c ON c.id = l.copy_id WHERE l.user_id = :u2)
               AND EXISTS (SELECT 1 FROM book_copies x WHERE x.book_id = b.id AND x.status = 'available')
             ORDER BY RAND() LIMIT $limit", ['u' => $userId, 'u2' => $userId]);
    }

    // ------------------------------------------------------------ CSV

    public const CSV_HEADERS = ['isbn', 'title', 'subtitle', 'authors', 'publisher', 'publication_year', 'edition', 'category',
        'collection_type', 'language', 'call_number', 'pages', 'subjects', 'tags', 'description', 'copies', 'acquisition_cost', 'location', 'shelf'];

    /** @return array{created:int, copies:int, errors:array<int,string>} */
    public static function importCsv(array $rows): array
    {
        $db = Database::get();
        $result = ['created' => 0, 'copies' => 0, 'errors' => []];
        $cats = array_column($db->fetchAll('SELECT id, LOWER(name) n FROM categories'), 'id', 'n');
        $cts = array_column($db->fetchAll('SELECT id, LOWER(code) c FROM collection_types'), 'id', 'c');
        $ctNames = array_column($db->fetchAll('SELECT id, LOWER(name) n FROM collection_types'), 'id', 'n');
        $locs = array_column($db->fetchAll('SELECT id, LOWER(name) n FROM locations'), 'id', 'n');
        $defaultCt = (int) $db->fetchColumn("SELECT id FROM collection_types WHERE code = 'GEN'") ?: (int) $db->fetchColumn('SELECT MIN(id) FROM collection_types');
        foreach ($rows as $i => $r) {
            $line = $i + 2;
            try {
                $title = trim($r['title'] ?? '');
                if ($title === '') {
                    throw new BusinessException('title is required');
                }
                if (!empty($r['isbn']) && !Validator::isValidIsbn($r['isbn'])) {
                    throw new BusinessException("invalid ISBN {$r['isbn']}");
                }
                $year = trim($r['publication_year'] ?? '');
                if ($year !== '' && (!ctype_digit($year) || (int) $year < 1000 || (int) $year > (int) date('Y') + 1)) {
                    throw new BusinessException("invalid publication_year $year");
                }
                $ctKey = strtolower(trim($r['collection_type'] ?? ''));
                $catKey = strtolower(trim($r['category'] ?? ''));
                $copies = (int) ($r['copies'] ?? 0);
                $cost = trim($r['acquisition_cost'] ?? '');
                if ($cost !== '' && !preg_match('/^\d{1,8}(\.\d{1,2})?$/', $cost)) {
                    throw new BusinessException("invalid acquisition_cost $cost");
                }
                $db->transaction(function () use ($r, $title, $year, $ctKey, $catKey, $copies, $cost, $cats, $cts, $ctNames, $locs, $defaultCt, &$result): void {
                    $catId = $catKey !== '' ? ($cats[$catKey] ?? null) : null;
                    if ($catKey !== '' && $catId === null) {
                        $catId = Database::get()->insert('categories', ['name' => trim($r['category'])]);
                    }
                    $bookId = self::saveBook([
                        'isbn' => $r['isbn'] ?? '', 'title' => $title, 'subtitle' => $r['subtitle'] ?? '', 'publisher' => $r['publisher'] ?? '',
                        'publication_year' => $year, 'edition' => $r['edition'] ?? '', 'category_id' => $catId,
                        'collection_type_id' => $cts[$ctKey] ?? $ctNames[$ctKey] ?? $defaultCt, 'language' => $r['language'] ?? '',
                        'call_number' => $r['call_number'] ?? '', 'pages' => ctype_digit(trim($r['pages'] ?? '')) ? (int) $r['pages'] : null,
                        'description' => $r['description'] ?? '', 'acquisition_source' => 'import', 'authors' => $r['authors'] ?? '',
                        'subjects' => $r['subjects'] ?? '', 'tags' => $r['tags'] ?? '', 'holds_allowed' => 1,
                    ]);
                    $result['created']++;
                    if ($copies > 0) {
                        self::addCopies($bookId, min($copies, 200), [
                            'location_id' => $locs[strtolower(trim($r['location'] ?? ''))] ?? null, 'shelf' => $r['shelf'] ?? '',
                            'acquisition_date' => '', 'acquisition_cost' => $cost, 'condition' => 'new', 'notes' => '', 'source' => 'import',
                        ]);
                        $result['copies'] += min($copies, 200);
                    }
                });
            } catch (\Throwable $e) {
                $msg = $e instanceof BusinessException ? $e->getMessage() : 'could not be imported (' . $e->getMessage() . ')';
                $result['errors'][$line] = "Row $line: " . $msg;
            }
        }
        AuditService::log('book.import', 'book', null, "CSV import: {$result['created']} titles, {$result['copies']} copies, " . count($result['errors']) . ' errors');
        return $result;
    }
}
