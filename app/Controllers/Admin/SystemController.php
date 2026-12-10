<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Auth;
use App\Core\BusinessException;
use App\Core\Config;
use App\Core\Controller;
use App\Core\Database;
use App\Core\HttpException;
use App\Core\Paginator;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Services\AuditService;
use App\Services\AuthService;
use App\Services\BackupService;
use App\Services\SchedulerService;

final class SystemController extends Controller
{
    public function index(Request $req): Response
    {
        $db = Database::get();
        $checks = [];
        $checks[] = ['PHP version', PHP_VERSION, version_compare(PHP_VERSION, '8.2.0', '>=')];
        foreach (['pdo_mysql', 'mbstring', 'gd', 'openssl', 'fileinfo', 'zlib'] as $ext) {
            $checks[] = ["Extension: $ext", extension_loaded($ext) ? 'loaded' : 'missing', extension_loaded($ext)];
        }
        $checks[] = ['Database server', (string) $db->fetchColumn('SELECT VERSION()'), true];
        $checks[] = ['Database size', number_format((float) $db->fetchColumn('SELECT COALESCE(SUM(data_length + index_length),0) / 1048576 FROM information_schema.tables WHERE table_schema = DATABASE()'), 2) . ' MB', true];
        foreach (['storage/logs', 'storage/backups', 'storage/mail', 'public/uploads/covers'] as $dir) {
            $path = BASE_PATH . '/' . $dir;
            $ok = is_dir($path) ? is_writable($path) : @mkdir($path, 0750, true);
            $checks[] = ["Writable: $dir", $ok ? 'yes' : 'no', $ok];
        }
        $checks[] = ['Debug mode', Config::get('app.debug') ? 'ON (disable in production)' : 'off', !Config::get('app.debug')];
        $checks[] = ['Mail driver', (string) Config::get('mail.driver', 'log'), true];
        $checks[] = ['HTTPS', ($_SERVER['HTTPS'] ?? '') === 'on' ? 'yes' : 'no (use HTTPS in production)', true];
        $logFile = STORAGE_PATH . '/logs/php-error.log';
        return $this->view('admin/system/index', [
            'checks' => $checks, 'jobs' => SchedulerService::JOBS,
            'last' => array_column(SchedulerService::lastRuns(), null, 'job'),
            'runs' => $db->fetchAll('SELECT * FROM scheduler_runs ORDER BY id DESC LIMIT 25'),
            'counts' => $db->fetch("SELECT (SELECT COUNT(*) FROM users) users, (SELECT COUNT(*) FROM books) books, (SELECT COUNT(*) FROM book_copies) copies,
                (SELECT COUNT(*) FROM loans) loans, (SELECT COUNT(*) FROM audit_logs) audit, (SELECT COUNT(*) FROM notifications) notifications"),
            'errors' => is_file($logFile) ? array_slice(file($logFile, FILE_IGNORE_NEW_LINES) ?: [], -15) : [],
        ]);
    }

    public function run(Request $req): Response
    {
        $job = $req->str('job');
        if ($job === 'all') {
            $res = SchedulerService::runAll('manual');
            $msg = implode(' · ', array_map(fn ($k, $v) => "$k: $v", array_keys($res), $res));
        } elseif (isset(SchedulerService::JOBS[$job])) {
            $msg = "$job: " . SchedulerService::run($job, 'manual');
        } else {
            throw new BusinessException('Unknown job.');
        }
        AuditService::log('system.run', 'scheduler', null, 'Ran scheduled task(s) manually: ' . $job);
        return $this->success(mb_strimwidth($msg, 0, 400, '…'), '/admin/system');
    }

    public function audit(Request $req): Response
    {
        $w = [];
        $p = [];
        if (($a = trim($req->str('action'))) !== '') {
            $w[] = 'a.action LIKE :a';
            $p['a'] = addcslashes($a, '%_\\') . '%';
        }
        if (($q = trim($req->str('q'))) !== '') {
            $w[] = '(a.summary LIKE :q OR u.username LIKE :q2)';
            $p += ['q' => '%' . addcslashes($q, '%_\\') . '%', 'q2' => '%' . addcslashes($q, '%_\\') . '%'];
        }
        if ($req->str('from') !== '' && strtotime($req->str('from'))) {
            $w[] = 'a.created_at >= :from';
            $p['from'] = date('Y-m-d', strtotime($req->str('from')));
        }
        if ($req->str('to') !== '' && strtotime($req->str('to'))) {
            $w[] = 'a.created_at < :to';
            $p['to'] = date('Y-m-d', strtotime($req->str('to') . ' +1 day'));
        }
        $where = $w ? 'WHERE ' . implode(' AND ', $w) : '';
        $from = 'FROM audit_logs a LEFT JOIN users u ON u.id = a.actor_id';
        $list = new Paginator("SELECT a.*, u.username $from $where ORDER BY a.id DESC", "SELECT COUNT(*) $from $where", $p, $req->int('page', 1), 40);
        $actions = Database::get()->fetchAll("SELECT DISTINCT SUBSTRING_INDEX(action, '.', 1) a FROM audit_logs ORDER BY a");
        return $this->view('admin/system/audit', ['list' => $list, 'actions' => array_column($actions, 'a'), 'detail' => Auth::isAdmin()]);
    }

    public function activity(Request $req): Response
    {
        $p = [];
        $where = '';
        if (($q = trim($req->str('q'))) !== '') {
            $where = 'WHERE (u.username LIKE :q OR l.activity LIKE :q2 OR l.ip_address = :q3)';
            $p = ['q' => '%' . addcslashes($q, '%_\\') . '%', 'q2' => '%' . addcslashes($q, '%_\\') . '%', 'q3' => $q];
        }
        $from = 'FROM activity_logs l LEFT JOIN users u ON u.id = l.user_id';
        return $this->view('admin/system/activity', [
            'list' => new Paginator("SELECT l.*, u.username, u.role $from $where ORDER BY l.id DESC", "SELECT COUNT(*) $from $where", $p, $req->int('page', 1), 50),
            'failed' => Database::get()->fetchAll('SELECT identifier, ip_address, COUNT(*) n, MAX(attempted_at) last FROM login_attempts WHERE success = 0
                AND attempted_at >= :d GROUP BY identifier, ip_address ORDER BY n DESC LIMIT 10', ['d' => \App\Core\Clock::now()->modify('-1 day')->format('Y-m-d H:i:s')]),
        ]);
    }

    public function backups(Request $req): Response
    {
        return $this->view('admin/system/backups', ['rows' => BackupService::list()]);
    }

    public function createBackup(Request $req): Response
    {
        $file = BackupService::create();
        AuditService::log('backup.create', 'backup', null, 'Created ' . basename($file));
        return $this->success('Backup created: ' . basename($file), '/admin/backups');
    }

    public function downloadBackup(Request $req): Response
    {
        $name = (string) $req->param('name');
        $path = BackupService::path($name);
        AuditService::log('backup.download', 'backup', null, "Downloaded $name");
        return Response::download((string) file_get_contents($path), $name, 'application/gzip');
    }

    public function restoreBackup(Request $req): Response
    {
        $u = $this->user();
        if (!AuthService::confirmPassword((int) $u['id'], $req->str('password'))) {
            AuditService::log('backup.restore_denied', 'backup', null, 'Restore refused: wrong password');
            throw new BusinessException('Your password was not correct. Nothing was restored.');
        }
        if ($req->str('confirm') !== 'RESTORE') {
            throw new BusinessException('Type RESTORE to confirm.');
        }
        $upload = $req->file('file');
        if ($upload && ($upload['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK) {
            if (!str_ends_with(strtolower($upload['name']), '.sql.gz') || $upload['size'] > 200 * 1024 * 1024) {
                throw new BusinessException('Upload a .sql.gz backup created by this system (max 200 MB).');
            }
            $path = $upload['tmp_name'];
            $label = 'uploaded file ' . basename($upload['name']);
        } else {
            $path = BackupService::path($req->str('name'));
            $label = $req->str('name');
        }
        $n = BackupService::restore($path);
        // The users table may have changed: start a fresh session for safety.
        AuditService::log('backup.restore', 'backup', null, "Restored $label ($n statements)");
        Auth::logout();
        Session::start();
        Session::flash('success', "Database restored from $label. Please sign in again.");
        return $this->redirect('/login');
    }

    public function deleteBackup(Request $req): Response
    {
        BackupService::delete((string) $req->param('name'));
        return $this->success('Backup deleted.', '/admin/backups');
    }
}
