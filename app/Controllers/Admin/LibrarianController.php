<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Controller;
use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Core\Validator;
use App\Services\AuditService;
use App\Services\AuthService;
use App\Services\UserService;

/** Administrator-only management of staff accounts. */
final class LibrarianController extends Controller
{
    private const SQL = "SELECT u.*, lp.employee_no, lp.position FROM users u JOIN librarian_profiles lp ON lp.user_id = u.id WHERE u.role = 'staff'";
    private const FIELDS = ['employee_no', 'first_name', 'middle_name', 'last_name', 'email', 'username', 'contact_number', 'position', 'is_admin'];

    public function index(Request $req): Response
    {
        return $this->view('admin/librarians/index', ['rows' => Database::get()->fetchAll(self::SQL . ' ORDER BY u.status, u.last_name')]);
    }

    public function create(Request $req): Response
    {
        return $this->view('admin/librarians/form', ['s' => null]);
    }

    private function rules(?int $id): array
    {
        $ig = $id ? ",$id" : '';
        return [
            'employee_no' => 'required|max:30|unique:librarian_profiles,employee_no' . ($id ? ",$id,user_id" : ''),
            'first_name' => 'required|max:80', 'middle_name' => 'nullable|max:80', 'last_name' => 'required|max:80',
            'email' => "required|email|max:190|unique:users,email$ig", 'username' => "required|alpha_dash|min:3|max:50|unique:users,username$ig",
            'contact_number' => 'nullable|max:30|regex:/^[0-9+() -]{7,30}$/', 'position' => 'nullable|max:100', 'is_admin' => 'nullable|in:0,1',
        ];
    }

    public function store(Request $req): Response
    {
        $d = Validator::validate($req->only([...self::FIELDS, 'password', 'password_confirmation']), $this->rules(null) + ['password' => 'nullable|password|confirmed']);
        $d = array_map(fn ($v) => $v ?? '', $d);
        $d['is_admin'] = (int) $d['is_admin'];
        $link = $d['password'] === '';
        if ($link) {
            $d['password'] = bin2hex(random_bytes(24));
        }
        $id = UserService::createStaff($d);
        if ($link) {
            AuthService::createResetLink(Database::get()->fetch('SELECT * FROM users WHERE id = :id', ['id' => $id]));
        }
        return $this->success('Staff account created.' . ($link ? ' A password setup link was e-mailed.' : ''), '/admin/librarians');
    }

    private function find(int $id): array
    {
        return $this->notFoundUnless(Database::get()->fetch(self::SQL . ' AND u.id = :id', ['id' => $id]) ?: null);
    }

    public function edit(Request $req): Response
    {
        return $this->view('admin/librarians/form', ['s' => $this->find((int) $req->param('id'))]);
    }

    public function update(Request $req): Response
    {
        $id = (int) $req->param('id');
        $this->find($id);
        $d = Validator::validate($req->only(self::FIELDS), $this->rules($id));
        $d = array_map(fn ($v) => $v ?? '', $d);
        $d['is_admin'] = (int) $d['is_admin'];
        UserService::updateStaff($id, $d);
        return $this->success('Staff account updated.', '/admin/librarians');
    }

    public function status(Request $req): Response
    {
        $id = (int) $req->param('id');
        $this->find($id);
        $status = $req->str('status');
        if (!in_array($status, ['active', 'suspended', 'archived'], true)) {
            return $this->error('Invalid status.', '/admin/librarians');
        }
        UserService::setStatus($id, $status, trim($req->str('reason')));
        if ($status !== 'active') {
            Database::get()->query('DELETE FROM remember_tokens WHERE user_id = :u', ['u' => $id]);
        }
        return $this->success('Staff account status updated.', '/admin/librarians');
    }

    public function resetLink(Request $req): Response
    {
        $s = $this->find((int) $req->param('id'));
        AuthService::createResetLink($s);
        AuditService::log('user.reset_link', 'user', (int) $s['id'], 'Sent password reset link to staff');
        return $this->success('Password reset link e-mailed to ' . $s['email'] . '.', '/admin/librarians');
    }
}
