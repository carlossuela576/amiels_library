<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Auth;
use App\Core\BusinessException;
use App\Core\Clock;
use App\Core\Database;

/**
 * Stocktaking: open a session (optionally per location), scan barcodes, record discrepancies,
 * then close the session — copies expected on the shelf but never scanned can be marked missing.
 */
final class InventoryService
{
    /** Statuses where a copy is expected to be physically in the library. */
    public const EXPECTED_ON_SHELF = ['available', 'on_hold', 'requested', 'reserved', 'damaged', 'under_repair'];

    public static function open(string $name, ?int $locationId, string $notes = ''): int
    {
        $db = Database::get();
        if ($db->fetchColumn("SELECT COUNT(*) FROM stocktaking_sessions WHERE status = 'open' AND (location_id <=> :l)", ['l' => $locationId])) {
            throw new BusinessException('A stocktaking session is already open for this location.');
        }
        $id = $db->insert('stocktaking_sessions', ['name' => $name, 'location_id' => $locationId, 'status' => 'open',
            'started_by' => Auth::id(), 'started_at' => Clock::nowSql(), 'notes' => $notes ?: null]);
        AuditService::log('stocktake.open', 'stocktaking_session', $id, "Opened stocktake \"$name\"");
        return $id;
    }

    /** @return array{result:string, message:string, copy:?array} */
    public static function scan(int $sessionId, string $code, ?string $note = null, bool $damaged = false): array
    {
        return Database::get()->transaction(function (Database $db) use ($sessionId, $code, $note, $damaged): array {
            $s = $db->fetch("SELECT * FROM stocktaking_sessions WHERE id = :id FOR UPDATE", ['id' => $sessionId]);
            if (!$s || $s['status'] !== 'open') {
                throw new BusinessException('This stocktaking session is closed.');
            }
            $code = trim($code);
            if ($code === '') {
                throw new BusinessException('Scan or type a barcode.');
            }
            $copy = $db->fetch('SELECT c.*, b.title FROM book_copies c JOIN books b ON b.id = c.book_id WHERE c.barcode = :b OR c.accession_no = :a FOR UPDATE',
                ['b' => $code, 'a' => $code]);
            if (!$copy) {
                $db->insert('stocktaking_records', ['session_id' => $sessionId, 'copy_id' => null, 'scanned_code' => $code,
                    'result' => 'not_found_in_system', 'note' => $note, 'scanned_by' => Auth::id(), 'scanned_at' => Clock::nowSql()]);
                return ['result' => 'not_found_in_system', 'message' => "Barcode $code is not in the catalogue.", 'copy' => null];
            }
            if ($db->fetchColumn('SELECT COUNT(*) FROM stocktaking_records WHERE session_id = :s AND copy_id = :c', ['s' => $sessionId, 'c' => $copy['id']])) {
                return ['result' => 'duplicate', 'message' => "{$copy['barcode']} was already scanned in this session.", 'copy' => $copy];
            }
            $result = 'verified';
            $msg = "Verified: {$copy['title']} ({$copy['barcode']}).";
            if ($damaged) {
                $result = 'damaged';
                $msg = "Recorded as damaged: {$copy['title']}.";
            } elseif ($s['location_id'] !== null && (int) $copy['location_id'] !== (int) $s['location_id']) {
                $result = 'wrong_location';
                $msg = "Found in the wrong location: {$copy['title']} belongs elsewhere.";
            } elseif (!in_array($copy['status'], self::EXPECTED_ON_SHELF, true)) {
                $result = 'unexpected_status';
                $msg = "Unexpected: {$copy['title']} is recorded as " . str_replace('_', ' ', $copy['status']) . ' but is physically here.';
            }
            $db->insert('stocktaking_records', ['session_id' => $sessionId, 'copy_id' => $copy['id'], 'scanned_code' => $code,
                'result' => $result, 'expected_status' => $copy['status'], 'note' => $note, 'scanned_by' => Auth::id(), 'scanned_at' => Clock::nowSql()]);
            $db->query('UPDATE book_copies SET last_seen_at = :n WHERE id = :id', ['n' => Clock::nowSql(), 'id' => $copy['id']]);
            if ($result !== 'verified') {
                $db->insert('inventory_logs', ['copy_id' => $copy['id'], 'book_id' => $copy['book_id'], 'action' => 'discrepancy',
                    'details' => mb_substr("Stocktake #$sessionId: $msg" . ($note ? " ($note)" : ''), 0, 500), 'performed_by' => Auth::id(), 'created_at' => Clock::nowSql()]);
            }
            if ($damaged && in_array($copy['status'], ['available', 'on_hold'], true)) {
                CatalogService::setCopyStatus((int) $copy['id'], 'damaged', 'Found damaged during stocktake #' . $sessionId);
            }
            // A copy recorded lost/missing but physically present is "found".
            if (in_array($copy['status'], ['lost', 'missing'], true)) {
                CirculationService::copyFound((int) $copy['id'], 'Found during stocktake #' . $sessionId);
                $msg .= ' It has been marked as found.';
            }
            return ['result' => $result, 'message' => $msg, 'copy' => $copy];
        });
    }

    /** Copies expected on the shelf for this session's scope that were not scanned. */
    public static function unscanned(int $sessionId): array
    {
        $db = Database::get();
        $s = $db->fetch('SELECT * FROM stocktaking_sessions WHERE id = :id', ['id' => $sessionId]);
        [$in, $p] = Database::in(['available', 'on_hold'], 'st');
        $sql = "SELECT c.*, b.title, l.name AS location FROM book_copies c JOIN books b ON b.id = c.book_id LEFT JOIN locations l ON l.id = c.location_id
                WHERE c.status IN $in AND NOT EXISTS (SELECT 1 FROM stocktaking_records r WHERE r.session_id = :s AND r.copy_id = c.id)";
        $p['s'] = $sessionId;
        if ($s && $s['location_id'] !== null) {
            $sql .= ' AND c.location_id = :loc';
            $p['loc'] = $s['location_id'];
        }
        return $db->fetchAll($sql . ' ORDER BY b.title', $p);
    }

    public static function close(int $sessionId, bool $markMissing): int
    {
        return Database::get()->transaction(function (Database $db) use ($sessionId, $markMissing): int {
            $s = $db->fetch("SELECT * FROM stocktaking_sessions WHERE id = :id AND status = 'open' FOR UPDATE", ['id' => $sessionId]);
            if (!$s) {
                throw new BusinessException('This session is already closed.');
            }
            $n = 0;
            if ($markMissing) {
                foreach (self::unscanned($sessionId) as $c) {
                    CopyStatusService::change((int) $c['id'], 'missing', "Not found during stocktake #$sessionId", 'stocktake', $sessionId);
                    $db->insert('inventory_logs', ['copy_id' => $c['id'], 'book_id' => $c['book_id'], 'action' => 'discrepancy',
                        'details' => "Marked missing — not scanned in stocktake #$sessionId", 'performed_by' => Auth::id(), 'created_at' => Clock::nowSql()]);
                    $n++;
                }
            }
            $db->query("UPDATE stocktaking_sessions SET status = 'closed', closed_by = :u, closed_at = :n WHERE id = :id",
                ['u' => Auth::id(), 'n' => Clock::nowSql(), 'id' => $sessionId]);
            AuditService::log('stocktake.close', 'stocktaking_session', $sessionId, "Closed stocktake; $n copies marked missing");
            return $n;
        });
    }
}
