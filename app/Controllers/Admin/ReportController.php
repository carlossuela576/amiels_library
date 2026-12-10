<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Controller;
use App\Core\Csv;
use App\Core\Database;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Services\AuditService;
use App\Services\DocumentService;
use App\Services\ReportService;

final class ReportController extends Controller
{
    public function index(Request $req): Response
    {
        return $this->view('admin/reports/index', ['groups' => ReportService::GROUPS]);
    }

    public function show(Request $req): Response
    {
        $key = (string) $req->param('key');
        if (ReportService::title($key) === null) {
            throw new HttpException(404);
        }
        $f = [
            'from' => $this->date($req->str('from')), 'to' => $this->date($req->str('to')),
            'status' => preg_replace('/[^a-z_]/', '', $req->str('status')), 'category' => $req->int('category'),
            'q' => mb_substr(trim($req->str('q')), 0, 100), 'mask' => $req->bool('mask'),
        ];
        $report = ReportService::run($key, $f);
        $format = $req->str('format');
        $slug = $key . '-' . date('Ymd');
        if (in_array($format, ['csv', 'xls', 'pdf'], true)) {
            AuditService::log('report.export', 'report', null, "Exported \"{$report['title']}\" as " . strtoupper($format) . ' (' . count($report['rows']) . ' rows)' . ($f['mask'] ? ', masked' : ''));
        }
        return match ($format) {
            'csv' => Response::download(Csv::build($report['headers'], $report['rows']), "$slug.csv", 'text/csv'),
            'xls' => Response::download(Csv::excel($report['title'], $report['headers'], $report['rows']), "$slug.xls", 'application/vnd.ms-excel'),
            'pdf' => Response::inline(DocumentService::report($report, $f), "$slug.pdf", 'application/pdf'),
            'print' => $this->view('admin/reports/print', ['r' => $report, 'f' => $f]),
            default => $this->view('admin/reports/show', ['r' => $report, 'key' => $key, 'f' => $f,
                'statuses' => ReportService::STATUS_OPTIONS[$this->statusGroup($key)] ?? [],
                'categories' => Database::get()->fetchAll('SELECT id, name FROM categories ORDER BY name')]),
        };
    }

    private function date(string $v): string
    {
        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) && strtotime($v) ? $v : '';
    }

    private function statusGroup(string $key): string
    {
        return match ($key) {
            'students', 'recent_students' => 'students',
            'requests' => 'requests',
            'fines', 'balances' => 'fines',
            'payments' => 'payments',
            'appointments' => 'appointments',
            'reservations' => 'reservations',
            'loans', 'overdue_tx' => 'loans',
            default => '',
        };
    }
}
