<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Auth;
use App\Core\BusinessException;
use App\Core\Clock;
use App\Core\Database;

/**
 * Physical copy status state machine. Every change is validated against the transition matrix,
 * performed on a row-locked copy, and written to copy_status_history.
 *
 * Meanings:
 *   available    on the shelf, can be requested or checked out
 *   requested    allocated to an approved borrowing request (awaiting pickup)
 *   reserved     captured for a hold / reservation (awaiting pickup)
 *   on_hold      set aside by staff (processing, display, course reserve)
 *   borrowed     on loan; overdue = on loan past due date
 *   lost, damaged, under_repair, in_transit, missing, archived, discarded
 */
final class CopyStatusService
{
    public const STATUSES = ['available', 'requested', 'reserved', 'on_hold', 'borrowed', 'overdue', 'lost', 'damaged',
        'under_repair', 'in_transit', 'missing', 'archived', 'discarded'];

    /** Statuses that mean the copy is committed to a patron transaction. */
    public const IN_CIRCULATION = ['requested', 'reserved', 'borrowed', 'overdue'];

    public const TRANSITIONS = [
        'available'    => ['requested', 'reserved', 'on_hold', 'borrowed', 'lost', 'damaged', 'under_repair', 'in_transit', 'missing', 'archived', 'discarded'],
        'requested'    => ['available', 'reserved', 'borrowed', 'lost', 'missing', 'damaged'],
        'reserved'     => ['available', 'requested', 'reserved', 'borrowed', 'lost', 'missing', 'damaged'],
        'on_hold'      => ['available', 'reserved', 'requested', 'lost', 'missing', 'damaged', 'under_repair', 'in_transit', 'archived'],
        'borrowed'     => ['available', 'reserved', 'overdue', 'lost', 'damaged'],
        'overdue'      => ['available', 'reserved', 'borrowed', 'lost', 'damaged'],
        'lost'         => ['available', 'reserved', 'damaged', 'missing', 'discarded'],
        'damaged'      => ['under_repair', 'available', 'reserved', 'discarded', 'archived', 'lost'],
        'under_repair' => ['available', 'reserved', 'damaged', 'discarded'],
        'in_transit'   => ['available', 'reserved', 'missing', 'lost'],
        'missing'      => ['available', 'reserved', 'lost', 'damaged', 'discarded'],
        'archived'     => ['available', 'discarded'],
        'discarded'    => [],
    ];

    /** Transitions staff may set by hand from the copy screen (others happen only through circulation). */
    public const MANUAL = [
        'available'    => ['on_hold', 'damaged', 'under_repair', 'in_transit', 'missing', 'lost', 'archived', 'discarded'],
        'on_hold'      => ['available', 'damaged', 'under_repair', 'in_transit', 'missing', 'archived'],
        'requested'    => ['missing', 'damaged', 'lost'],
        'reserved'     => ['missing', 'damaged', 'lost'],
        'lost'         => ['available', 'damaged', 'discarded'],
        'damaged'      => ['under_repair', 'available', 'discarded', 'archived'],
        'under_repair' => ['available', 'damaged', 'discarded'],
        'in_transit'   => ['available', 'missing'],
        'missing'      => ['available', 'lost', 'damaged', 'discarded'],
        'archived'     => ['available', 'discarded'],
        'borrowed'     => [],
        'overdue'      => [],
        'discarded'    => [],
    ];

    public static function canTransition(string $from, string $to): bool
    {
        return in_array($to, self::TRANSITIONS[$from] ?? [], true);
    }

    /** Lock and return a copy row. Must be called inside a transaction. */
    public static function lock(int $copyId): array
    {
        $c = Database::get()->fetch('SELECT * FROM book_copies WHERE id = :id FOR UPDATE', ['id' => $copyId]);
        if (!$c) {
            throw new BusinessException('Copy not found.');
        }
        return $c;
    }

    /**
     * Change status (caller must hold the transaction). Returns the previous status.
     * $expectFrom guards against races: the change fails if the copy is no longer in that status.
     */
    public static function change(int $copyId, string $to, ?string $reason = null, ?string $refType = null,
        ?int $refId = null, ?array $expectFrom = null, ?int $by = null): string
    {
        $db = Database::get();
        $copy = self::lock($copyId);
        $from = $copy['status'];
        if ($expectFrom !== null && !in_array($from, $expectFrom, true)) {
            throw new BusinessException("Copy {$copy['barcode']} is currently " . str_replace('_', ' ', $from) . ' and cannot be used for this action.');
        }
        if ($from === $to) {
            return $from;
        }
        if (!self::canTransition($from, $to)) {
            throw new BusinessException("Copy {$copy['barcode']} cannot change from " . str_replace('_', ' ', $from)
                . ' to ' . str_replace('_', ' ', $to) . '.');
        }
        $db->query('UPDATE book_copies SET status = :s WHERE id = :id', ['s' => $to, 'id' => $copyId]);
        $db->insert('copy_status_history', [
            'copy_id' => $copyId, 'from_status' => $from, 'to_status' => $to,
            'reason' => $reason === null ? null : mb_substr($reason, 0, 255),
            'ref_type' => $refType, 'ref_id' => $refId,
            'changed_by' => $by ?? Auth::id(), 'changed_at' => Clock::nowSql(),
        ]);
        return $from;
    }
}
