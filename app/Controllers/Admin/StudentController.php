<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Controller;
use App\Core\Csv;
use App\Core\Database;
use App\Core\Paginator;
use App\Core\Request;
use App\Core\Response;
use App\Core\Validator;
use App\Services\AuditService;
use App\Services\AuthService;
use App\Services\FineService;
use App\Services\PolicyService;
use App\Services\UserService;

final class StudentController extends Controller
{
    private function filters(Request $req): array
    {
        $where = ["u.role = 'student'"];
        $p = [];
        if (($q = trim($req->str('q'))) !== '') {
            $where[] = '(sp.student_no LIKE :q1 OR u.username LIKE :q2 OR u.email LIKE :q3 OR CONCAT(u.first_name, " ", u.last_name) LIKE :q4 OR u.last_name LIKE :q5)';
            $like = '%' . addcslashes($q, '%_\\') . '%';
            $p += ['q1' => $like, 'q2' => $like, 'q3' => $like, 'q4' => $like, 'q5' => $like];
        }
        $status = $req->str('status');
        if (in_array($status, ['active', 'suspended', 'pending', 'archived'], true)) {
            $where[] = 'u.status = :st';
            $p['st'] = $status;
        } elseif ($status !== 'all') {
            $where[] = "u.status <> 'archived'";
        }
        if ($req->int('department')) {
            $where[] = 'sp.department_id = :dep';
            $p['dep'] = $req->int('department');
        }
        if ($req->int('category')) {
            $where[] = 'sp.borrower_category_id = :cat';
            $p['cat'] = $req->int('category');
        }
        if ($req->str('flag') === 'overdue') {
            $where[] = "EXISTS (SELECT 1 FROM loans l WHERE l.user_id = u.id AND l.returned_at IS NULL AND l.status IN ('borrowed','overdue') AND l.due_at < :nowts)";
            $p['nowts'] = \App\Core\Clock::nowSql();
        } elseif ($req->str('flag') === 'fines') {
            $where[] = "EXISTS (SELECT 1 FROM fines f WHERE f.user_id = u.id AND f.status IN ('accruing','unpaid','partially_paid','disputed'))";
        }
        return [implode(' AND ', $where), $p];
    }

    private const LIST_SQL = "SELECT u.*, sp.student_no, sp.course, sp.year_level, d.name AS department, bc.name AS category,
            (SELECT COUNT(*) FROM loans l WHERE l.user_id = u.id AND l.returned_at IS NULL AND l.status IN ('borrowed','overdue')) AS open_loans,
            (SELECT COALESCE(SUM(f.amount - f.amount_paid - f.amount_waived),0) FROM fines f WHERE f.user_id = u.id AND f.status IN ('accruing','unpaid','partially_paid','disputed')) AS balance
        FROM users u JOIN student_profiles sp ON sp.user_id = u.id LEFT JOIN departments d ON d.id = sp.department_id
        JOIN borrower_categories bc ON bc.id = sp.borrower_category_id";

    public function index(Request $req): Response
    {
        [$where, $p] = $this->filters($req);
        $sort = ['name' => 'u.last_name, u.first_name', 'newest' => 'u.created_at DESC', 'id' => 'sp.student_no'][$req->str('sort')] ?? 'u.last_name, u.first_name';
        $list = new Paginator(self::LIST_SQL . " WHERE $where ORDER BY $sort",
            "SELECT COUNT(*) FROM users u JOIN student_profiles sp ON sp.user_id = u.id WHERE $where", $p, $req->int('page', 1), 25);
        return $this->view('admin/students/index', ['list' => $list] + $this->lookups());
    }

    public function export(Request $req): Response
    {
        [$where, $p] = $this->filters($req);
        $mask = $req->bool('mask');
        $rows = array_map(fn ($r) => [$r['student_no'], $r['last_name'], $r['first_name'], $r['middle_name'],
            $mask ? mask_email($r['email']) : $r['email'], $mask ? mask_phone($r['contact_number']) : $r['contact_number'],
            $r['department'], $r['course'], $r['year_level'], $r['category'], $r['status'], $r['open_loans'], $r['balance'], $r['created_at']],
            Database::get()->fetchAll(self::LIST_SQL . " WHERE $where ORDER BY u.last_name, u.first_name", $p));
        AuditService::log('student.export', 'user', null, 'Exported ' . count($rows) . ' student record(s)' . ($mask ? ' (masked)' : ''));
        return Response::download(Csv::build(['Student ID', 'Last name', 'First name', 'Middle name', 'E-mail', 'Contact', 'Department', 'Course', 'Year',
            'Category', 'Status', 'Open loans', 'Balance', 'Registered'], $rows), 'students-' . date('Ymd') . '.csv', 'text/csv');
    }

    private function lookups(): array
    {
        $db = Database::get();
        return [
            'departments' => $db->fetchAll('SELECT id, name FROM departments WHERE is_active = 1 ORDER BY name'),
            'categories' => $db->fetchAll('SELECT id, name FROM borrower_categories ORDER BY name'),
        ];
    }

    public function create(Request $req): Response
    {
        return $this->view('admin/students/form', ['s' => null] + $this->lookups());
    }

    private function rules(?int $id): array
    {
        $ign = $id ? ",$id,user_id" : '';
        $ignU = $id ? ",$id" : '';
        return [
            'student_no'     => "required|max:30|regex:/^[A-Za-z0-9-]+$/|unique:student_profiles,student_no$ign",
            'first_name'     => 'required|max:80', 'middle_name' => 'nullable|max:80', 'last_name' => 'required|max:80',
            'email'          => "required|email|max:190|unique:users,email$ignU",
            'username'       => "required|alpha_dash|min:3|max:50|unique:users,username$ignU",
            'contact_number' => 'nullable|max:30|regex:/^[0-9+() -]{7,30}$/',
            'department_id'  => 'nullable|int|exists:departments,id', 'course' => 'nullable|max:120',
            'year_level'     => 'nullable|int|between:1,6', 'borrower_category_id' => 'required|int|exists:borrower_categories,id',
        ];
    }

    private const FIELDS = ['student_no', 'first_name', 'middle_name', 'last_name', 'email', 'username', 'contact_number', 'department_id', 'course', 'year_level', 'borrower_category_id'];

    public function store(Request $req): Response
    {
        $rules = $this->rules(null) + ['password' => 'nullable|password|confirmed'];
        $d = Validator::validate($req->only([...self::FIELDS, 'password', 'password_confirmation']), $rules);
        $d = array_map(fn ($v) => $v ?? '', $d);
        $sendLink = $d['password'] === '';
        if ($sendLink) {
            $d['password'] = bin2hex(random_bytes(24)); // unusable random secret; the student sets their own via the e-mailed link
        }
        $id = UserService::createStudent($d);
        if ($sendLink) {
            AuthService::createResetLink(Database::get()->fetch('SELECT * FROM users WHERE id = :id', ['id' => $id]));
        }
        return $this->success('Student account created.' . ($sendLink ? ' A link to set their password was e-mailed to ' . $d['email'] . '.' : ''), "/admin/students/$id");
    }

    private function find(int $id): array
    {
        return $this->notFoundUnless(Database::get()->fetch(self::LIST_SQL . ' WHERE u.id = :id AND u.role = \'student\'', ['id' => $id]) ?: null);
    }

    public function show(Request $req): Response
    {
        $s = $this->find((int) $req->param('id'));
        $db = Database::get();
        $uid = (int) $s['id'];
        return $this->view('admin/students/show', [
            's' => $s,
            'loans' => $db->fetchAll("SELECT l.*, b.title, c.barcode FROM loans l JOIN book_copies c ON c.id = l.copy_id JOIN books b ON b.id = c.book_id
                                     WHERE l.user_id = :u ORDER BY l.returned_at IS NULL DESC, l.checked_out_at DESC LIMIT 50", ['u' => $uid]),
            'requests' => $db->fetchAll("SELECT r.*, b.title FROM borrowing_requests r JOIN books b ON b.id = r.book_id WHERE r.user_id = :u ORDER BY r.created_at DESC LIMIT 20", ['u' => $uid]),
            'holds' => $db->fetchAll("SELECT h.*, b.title FROM reservations h JOIN books b ON b.id = h.book_id WHERE h.user_id = :u ORDER BY h.queued_at DESC LIMIT 20", ['u' => $uid]),
            'fines' => $db->fetchAll('SELECT * FROM fines WHERE user_id = :u ORDER BY created_at DESC', ['u' => $uid]),
            'payments' => $db->fetchAll('SELECT * FROM payments WHERE user_id = :u ORDER BY paid_at DESC', ['u' => $uid]),
            'appts' => $db->fetchAll("SELECT a.*, sv.name service FROM appointments a JOIN appointment_services sv ON sv.id = a.service_id WHERE a.user_id = :u ORDER BY a.start_at DESC LIMIT 20", ['u' => $uid]),
            'audit' => $db->fetchAll("SELECT a.*, u.username actor FROM audit_logs a LEFT JOIN users u ON u.id = a.actor_id WHERE a.entity_type = 'user' AND a.entity_id = :u ORDER BY a.id DESC LIMIT 20", ['u' => $uid]),
            'blockers' => PolicyService::blockers($uid, 'request'),
            'outstanding' => FineService::outstandingCents($uid),
            'hasHistory' => UserService::hasHistory($uid),
        ]);
    }

    public function edit(Request $req): Response
    {
        return $this->view('admin/students/form', ['s' => $this->find((int) $req->param('id'))] + $this->lookups());
    }

    public function update(Request $req): Response
    {
        $id = (int) $req->param('id');
        $this->find($id);
        $d = Validator::validate($req->only(self::FIELDS), $this->rules($id));
        UserService::updateStudent($id, array_map(fn ($v) => $v ?? '', $d), true);
        return $this->success('Student updated.', "/admin/students/$id");
    }

    public function status(Request $req): Response
    {
        $id = (int) $req->param('id');
        $this->find($id);
        UserService::setStatus($id, $req->str('status'), trim($req->str('reason')));
        return $this->success('Account status updated.', "/admin/students/$id");
    }

    public function resetLink(Request $req): Response
    {
        $s = $this->find((int) $req->param('id'));
        AuthService::createResetLink($s);
        AuditService::log('user.reset_link', 'user', (int) $s['id'], 'Sent password reset link');
        return $this->success('A password reset link was e-mailed to ' . $s['email'] . ' (valid 60 minutes).', '/admin/students/' . $s['id']);
    }

    public function verifyEmail(Request $req): Response
    {
        $s = $this->find((int) $req->param('id'));
        $db = Database::get();
        $db->query('UPDATE users SET email_verified_at = COALESCE(email_verified_at, :n) WHERE id = :id', ['n' => \App\Core\Clock::nowSql(), 'id' => $s['id']]);
        if ($s['status'] === 'pending') {
            UserService::setStatus((int) $s['id'], 'active', 'Verified by librarian');
        }
        AuditService::log('user.verify', 'user', (int) $s['id'], 'Manually verified / approved registration');
        return $this->success('Account verified and activated.', '/admin/students/' . $s['id']);
    }

    public function delete(Request $req): Response
    {
        $id = (int) $req->param('id');
        $this->find($id);
        UserService::deleteIfNoHistory($id);
        return $this->success('Registration deleted.', '/admin/students');
    }
}
