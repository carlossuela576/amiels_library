<?php
declare(strict_types=1);

namespace App\Core;

require_once BASE_PATH . '/lib/fpdf/fpdf.php';

/**
 * FPDF wrapper with a library letterhead, tabular reports, receipts and barcode drawing.
 * FPDF core fonts are Windows-1252, so text is transliterated; the peso sign is printed as "PHP".
 */
final class Pdf extends \FPDF
{
    private string $docTitle = '';
    private string $subtitle = '';

    public function __construct(string $orientation = 'P', string $size = 'A4')
    {
        parent::__construct($orientation, 'mm', $size);
        $this->SetMargins(12, 12, 12);
        $this->SetAutoPageBreak(true, 15);
        $this->AliasNbPages();
    }

    public static function t(?string $s): string
    {
        $s = str_replace('₱', 'PHP ', (string) $s);
        $out = @iconv('UTF-8', 'windows-1252//TRANSLIT', $s);
        return $out === false ? preg_replace('/[^\x20-\x7E]/', '?', $s) : $out;
    }

    public function setDocTitle(string $title, string $subtitle = ''): self
    {
        $this->docTitle = $title;
        $this->subtitle = $subtitle;
        $this->SetTitle(self::t($title));
        $this->SetCreator(self::t((string) Settings::get('library_name', "Amiel's Library")));
        return $this;
    }

    public function Header(): void
    {
        $this->SetFont('Helvetica', 'B', 13);
        $this->SetTextColor(23, 49, 79);
        $this->Cell(0, 6, self::t((string) Settings::get('library_name', "Amiel's Library")), 0, 1, 'L');
        $this->SetFont('Helvetica', '', 8);
        $this->SetTextColor(90, 90, 90);
        $inst = (string) Settings::get('institution_name', '');
        $addr = (string) Settings::get('library_address', '');
        $this->Cell(0, 4, self::t(trim($inst . ($inst && $addr ? ' - ' : '') . $addr)), 0, 1, 'L');
        $this->SetDrawColor(23, 49, 79);
        $this->SetLineWidth(0.5);
        $this->Line($this->lMargin, $this->GetY() + 1, $this->w - $this->rMargin, $this->GetY() + 1);
        $this->Ln(4);
        if ($this->docTitle !== '') {
            $this->SetFont('Helvetica', 'B', 12);
            $this->SetTextColor(0, 0, 0);
            $this->Cell(0, 6, self::t($this->docTitle), 0, 1, 'L');
            if ($this->subtitle !== '') {
                $this->SetFont('Helvetica', '', 8);
                $this->SetTextColor(90, 90, 90);
                $this->MultiCell(0, 4, self::t($this->subtitle), 0, 'L');
            }
            $this->Ln(2);
        }
        $this->SetTextColor(0, 0, 0);
    }

    public function Footer(): void
    {
        $this->SetY(-12);
        $this->SetFont('Helvetica', 'I', 7);
        $this->SetTextColor(120, 120, 120);
        $this->Cell(0, 5, self::t('Generated ' . Clock::now()->format('Y-m-d H:i') . ' - Page ' . $this->PageNo() . ' of {nb}'), 0, 0, 'R');
    }

    /** Render a table that auto-sizes columns to the page width and repeats headers on page breaks. */
    public function table(array $headers, array $rows, ?array $widths = null, array $align = []): void
    {
        $usable = $this->w - $this->lMargin - $this->rMargin;
        $n = count($headers);
        if ($widths === null) {
            $len = array_fill(0, $n, 4);
            foreach ($headers as $i => $h) {
                $len[$i] = max($len[$i], mb_strlen((string) $h));
            }
            foreach (array_slice($rows, 0, 200) as $r) {
                foreach (array_values($r) as $i => $c) {
                    if ($i < $n) {
                        $len[$i] = max($len[$i], min(40, mb_strlen((string) $c)));
                    }
                }
            }
            $sum = array_sum($len);
            $widths = array_map(fn ($l) => $usable * $l / $sum, $len);
        }
        $drawHeader = function () use ($headers, $widths): void {
            $this->SetFont('Helvetica', 'B', 7.5);
            $this->SetFillColor(23, 49, 79);
            $this->SetTextColor(255, 255, 255);
            foreach ($headers as $i => $h) {
                $this->Cell($widths[$i], 6, self::t((string) $h), 1, 0, 'L', true);
            }
            $this->Ln();
            $this->SetTextColor(0, 0, 0);
            $this->SetFont('Helvetica', '', 7.5);
        };
        $drawHeader();
        $fill = false;
        foreach ($rows as $r) {
            if ($this->GetY() + 6 > $this->PageBreakTrigger) {
                $this->AddPage($this->CurOrientation);
                $drawHeader();
            }
            $this->SetFillColor(242, 245, 249);
            foreach (array_values($r) as $i => $c) {
                if ($i >= $n) {
                    break;
                }
                $txt = self::t((string) $c);
                while ($this->GetStringWidth($txt) > $widths[$i] - 2 && strlen($txt) > 3) {
                    $txt = substr($txt, 0, -4) . '...';
                }
                $this->Cell($widths[$i], 5.5, $txt, 1, 0, $align[$i] ?? 'L', $fill);
            }
            $this->Ln();
            $fill = !$fill;
        }
        if ($rows === []) {
            $this->SetFont('Helvetica', 'I', 8);
            $this->Cell($usable, 6, 'No records found for the selected filters.', 1, 1, 'C');
        }
    }

    public function keyValue(array $pairs, float $labelWidth = 45): void
    {
        foreach ($pairs as $k => $v) {
            $this->SetFont('Helvetica', 'B', 9);
            $this->Cell($labelWidth, 6, self::t((string) $k), 0, 0);
            $this->SetFont('Helvetica', '', 9);
            $this->MultiCell(0, 6, self::t((string) $v), 0, 'L');
        }
    }

    public function barcode(float $x, float $y, string $code, float $height = 12, float $module = 0.3): void
    {
        $cx = $x;
        foreach (Barcode::modules($code) as $i => $w) {
            if ($i % 2 === 0) {
                $this->Rect($cx, $y, $w * $module, $height, 'F');
            }
            $cx += $w * $module;
        }
    }

    /** Return the PDF document as a binary string. */
    public function render(): string
    {
        return (string) $this->Output('S');
    }
}
