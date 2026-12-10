<?php
declare(strict_types=1);

namespace App\Core;

final class Csv
{
    /** Build CSV text (UTF-8 with BOM for Excel), neutralising spreadsheet formula injection. */
    public static function build(array $headers, iterable $rows): string
    {
        $fh = fopen('php://temp', 'r+');
        fwrite($fh, "\xEF\xBB\xBF");
        fputcsv($fh, $headers, ',', '"', '');
        foreach ($rows as $row) {
            fputcsv($fh, array_map([self::class, 'safe'], array_values($row)), ',', '"', '');
        }
        rewind($fh);
        $out = stream_get_contents($fh);
        fclose($fh);
        return $out;
    }

    public static function safe(mixed $v): string
    {
        $s = (string) ($v ?? '');
        return ($s !== '' && in_array($s[0], ['=', '+', '-', '@', "\t", "\r"], true) && !is_numeric($s)) ? "'" . $s : $s;
    }

    /** Parse an uploaded CSV into associative rows keyed by lower-cased header. */
    public static function parse(string $path, int $maxRows = 5000): array
    {
        $fh = fopen($path, 'r');
        if (!$fh) {
            throw new BusinessException('Unable to read the CSV file.');
        }
        $first = fgets($fh);
        if ($first === false) {
            return [];
        }
        $first = preg_replace('/^\xEF\xBB\xBF/', '', $first);
        $headers = array_map(fn ($h) => strtolower(trim($h)), str_getcsv($first, ',', '"', ''));
        $rows = [];
        while (($data = fgetcsv($fh, 0, ',', '"', '')) !== false) {
            if ($data === [null] || $data === ['']) {
                continue;
            }
            if (count($rows) >= $maxRows) {
                break;
            }
            $rows[] = array_combine($headers, array_pad(array_slice($data, 0, count($headers)), count($headers), ''));
        }
        fclose($fh);
        return $rows;
    }

    /** Excel-compatible export as an HTML table (.xls) — opens natively in Excel/LibreOffice. */
    public static function excel(string $title, array $headers, iterable $rows): string
    {
        $h = fn ($s) => htmlspecialchars((string) ($s ?? ''), ENT_QUOTES, 'UTF-8');
        $out = '<html xmlns:x="urn:schemas-microsoft-com:office:excel"><head><meta charset="UTF-8"></head><body>';
        $out .= '<table border="1"><caption><b>' . $h($title) . '</b></caption><tr>';
        foreach ($headers as $c) {
            $out .= '<th style="background:#dde4ee">' . $h($c) . '</th>';
        }
        $out .= '</tr>';
        foreach ($rows as $r) {
            $out .= '<tr>';
            foreach (array_values($r) as $c) {
                $out .= '<td>' . $h(self::safe($c)) . '</td>';
            }
            $out .= '</tr>';
        }
        return $out . '</table></body></html>';
    }
}
