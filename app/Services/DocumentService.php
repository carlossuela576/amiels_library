<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Clock;
use App\Core\Database;
use App\Core\HttpException;
use App\Core\Money;
use App\Core\Pdf;

/** Printable PDF documents: payment receipts, loan (checkout/return) receipts, borrower records, reports. */
final class DocumentService
{
    public static function paymentReceipt(int $paymentId, ?int $ownerId = null): string
    {
        $db = Database::get();
        $p = $db->fetch("SELECT p.*, u.first_name, u.last_name, sp.student_no, CONCAT(s.first_name,' ',s.last_name) AS staff
                         FROM payments p JOIN users u ON u.id = p.user_id LEFT JOIN student_profiles sp ON sp.user_id = u.id
                         LEFT JOIN users s ON s.id = p.processed_by WHERE p.id = :id", ['id' => $paymentId]);
        if (!$p || ($ownerId !== null && (int) $p['user_id'] !== $ownerId)) {
            throw new HttpException(404);
        }
        $alloc = $db->fetchAll('SELECT f.description, f.fine_type, a.amount FROM payment_allocations a JOIN fines f ON f.id = a.fine_id WHERE a.payment_id = :p', ['p' => $paymentId]);
        $pdf = new Pdf('P', 'A5');
        $pdf->setDocTitle('Official Receipt ' . $p['receipt_no'] . ($p['status'] === 'reversed' ? ' (REVERSED)' : ''));
        $pdf->AddPage();
        $pdf->keyValue([
            'Receipt no.' => $p['receipt_no'], 'Date' => date('M j, Y g:i A', strtotime($p['paid_at'])),
            'Received from' => $p['first_name'] . ' ' . $p['last_name'] . ' (' . $p['student_no'] . ')',
            'Amount' => Money::format($p['amount']), 'Method' => PaymentService::METHODS[$p['method']] ?? $p['method'],
            'Reference' => $p['reference_no'] ?: '-', 'Received by' => $p['staff'] ?: '-',
        ], 32);
        $pdf->Ln(3);
        $pdf->table(['Applied to', 'Type', 'Amount'], array_map(fn ($a) => [$a['description'], FineService::TYPES[$a['fine_type']] ?? $a['fine_type'], Money::format($a['amount'])], $alloc), [80, 25, 21], [2 => 'R']);
        if ($p['status'] === 'reversed') {
            $pdf->Ln(4);
            $pdf->SetTextColor(180, 0, 0);
            $pdf->MultiCell(0, 5, Pdf::t('This payment was reversed on ' . date('M j, Y', strtotime($p['reversed_at'])) . '. Reason: ' . $p['reversal_reason']));
        }
        return $pdf->render();
    }

    public static function loanReceipt(int $loanId): string
    {
        $db = Database::get();
        $l = $db->fetch("SELECT l.*, b.title, c.barcode, c.accession_no, u.first_name, u.last_name, sp.student_no,
                           CONCAT(so.first_name,' ',so.last_name) AS out_by, CONCAT(si.first_name,' ',si.last_name) AS in_by, rr.outcome, rr.days_late, rr.fine_assessed, rr.condition_after
                         FROM loans l JOIN book_copies c ON c.id = l.copy_id JOIN books b ON b.id = c.book_id JOIN users u ON u.id = l.user_id
                         LEFT JOIN student_profiles sp ON sp.user_id = u.id LEFT JOIN users so ON so.id = l.checked_out_by LEFT JOIN users si ON si.id = l.checked_in_by
                         LEFT JOIN return_records rr ON rr.loan_id = l.id WHERE l.id = :id", ['id' => $loanId]);
        if (!$l) {
            throw new HttpException(404);
        }
        $returned = $l['returned_at'] !== null || $l['status'] === 'lost';
        $pdf = new Pdf('P', 'A5');
        $pdf->setDocTitle($returned ? 'Return Receipt' : 'Borrowing Receipt', 'Loan #' . $l['id']);
        $pdf->AddPage();
        $pairs = [
            'Borrower' => $l['first_name'] . ' ' . $l['last_name'] . ' (' . $l['student_no'] . ')',
            'Title' => $l['title'], 'Barcode' => $l['barcode'] . '  /  ' . $l['accession_no'],
            'Checked out' => date('M j, Y g:i A', strtotime($l['checked_out_at'])), 'Due date' => date('D, M j, Y g:i A', strtotime($l['due_at'])),
            'Renewals' => $l['renewal_count'] . ' of ' . $l['max_renewals'], 'Issued by' => $l['out_by'] ?: '-',
        ];
        if ($returned) {
            $pairs += [
                'Returned' => $l['returned_at'] ? date('M j, Y g:i A', strtotime($l['returned_at'])) : '-',
                'Outcome' => ucfirst((string) $l['outcome']) . ($l['condition_after'] ? ' (condition: ' . $l['condition_after'] . ')' : ''),
                'Days late' => (string) (int) $l['days_late'], 'Charges' => Money::format($l['fine_assessed'] ?? '0'), 'Received by' => $l['in_by'] ?: '-',
            ];
        }
        $pdf->keyValue($pairs, 28);
        $pdf->Ln(4);
        $pdf->barcode(14, $pdf->GetY(), $l['barcode'], 10, 0.28);
        $pdf->Ln(14);
        $pdf->SetFont('Helvetica', 'I', 7.5);
        $pdf->MultiCell(0, 4, Pdf::t('Please return items on or before the due date. Overdue items are charged ' . Money::format($l['fine_per_day']) . ' per open day after a ' . $l['grace_days'] . '-day grace period.'));
        return $pdf->render();
    }

    public static function studentRecords(int $userId): string
    {
        $db = Database::get();
        $u = $db->fetch('SELECT u.*, sp.student_no FROM users u JOIN student_profiles sp ON sp.user_id = u.id WHERE u.id = :id', ['id' => $userId]);
        $pdf = new Pdf('L', 'A4');
        $pdf->setDocTitle('Library Transaction Record', $u['first_name'] . ' ' . $u['last_name'] . ' (' . $u['student_no'] . ') - as of ' . Clock::now()->format('M j, Y g:i A'));
        $pdf->AddPage();
        $loans = $db->fetchAll("SELECT b.title, c.barcode, l.checked_out_at, l.due_at, l.returned_at, l.renewal_count, l.status FROM loans l
                                JOIN book_copies c ON c.id = l.copy_id JOIN books b ON b.id = c.book_id WHERE l.user_id = :u ORDER BY l.checked_out_at DESC", ['u' => $userId]);
        $pdf->SetFont('Helvetica', 'B', 10);
        $pdf->Cell(0, 7, 'Borrowing history', 0, 1);
        $pdf->table(['Title', 'Barcode', 'Checked out', 'Due', 'Returned', 'Renewals', 'Status'],
            array_map(fn ($r) => [$r['title'], $r['barcode'], substr($r['checked_out_at'], 0, 10), substr($r['due_at'], 0, 10), $r['returned_at'] ? substr($r['returned_at'], 0, 10) : '-', $r['renewal_count'], ucfirst($r['status'])], $loans));
        $pdf->Ln(5);
        $fines = $db->fetchAll('SELECT created_at, description, amount, amount_paid, amount_waived, status FROM fines WHERE user_id = :u ORDER BY created_at DESC', ['u' => $userId]);
        $pdf->SetFont('Helvetica', 'B', 10);
        $pdf->Cell(0, 7, 'Fines', 0, 1);
        $pdf->table(['Date', 'Description', 'Amount', 'Paid', 'Waived', 'Status'],
            array_map(fn ($f) => [substr($f['created_at'], 0, 10), $f['description'], Money::format($f['amount']), Money::format($f['amount_paid']), Money::format($f['amount_waived']), str_replace('_', ' ', $f['status'])], $fines),
            null, [2 => 'R', 3 => 'R', 4 => 'R']);
        $pdf->Ln(5);
        $pays = $db->fetchAll('SELECT receipt_no, paid_at, amount, method, status FROM payments WHERE user_id = :u ORDER BY paid_at DESC', ['u' => $userId]);
        $pdf->SetFont('Helvetica', 'B', 10);
        $pdf->Cell(0, 7, 'Payments', 0, 1);
        $pdf->table(['Receipt', 'Date', 'Amount', 'Method', 'Status'],
            array_map(fn ($p) => [$p['receipt_no'], substr($p['paid_at'], 0, 16), Money::format($p['amount']), $p['method'], $p['status']], $pays), null, [2 => 'R']);
        $pdf->Ln(3);
        $pdf->SetFont('Helvetica', 'B', 9);
        $pdf->Cell(0, 6, Pdf::t('Outstanding balance: ' . Money::format(FineService::outstandingCents($userId), true)), 0, 1, 'R');
        return $pdf->render();
    }

    public static function report(array $report, array $filters): string
    {
        $pdf = new Pdf(count($report['headers']) > 6 ? 'L' : 'P', 'A4');
        $sub = [];
        if (!empty($filters['from']) || !empty($filters['to'])) {
            $sub[] = 'Period: ' . ($filters['from'] ?: 'beginning') . ' to ' . ($filters['to'] ?: 'today');
        }
        if (!empty($filters['status'])) {
            $sub[] = 'Status: ' . $filters['status'];
        }
        if (!empty($filters['q'])) {
            $sub[] = 'Search: ' . $filters['q'];
        }
        foreach ($report['summary'] as $k => $v) {
            $sub[] = "$k: $v";
        }
        $pdf->setDocTitle($report['title'], implode('   |   ', $sub));
        $pdf->AddPage();
        $align = [];
        foreach ($report['numeric'] as $i) {
            $align[$i] = 'R';
        }
        $rows = array_map(fn ($r) => array_map(fn ($v) => (string) ($v ?? ''), $r), $report['rows']);
        $pdf->table($report['headers'], $rows, null, $align);
        return $pdf->render();
    }
}
