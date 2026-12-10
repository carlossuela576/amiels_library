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

/** Staff member's own profile (name/contact + password). Role and admin flags are not self-editable. */
final class ProfileController extends Controller
{
    public function index(Request $req): Response
    {
        $u = $this->user();
        $db = Database::get();
        return $this->view('admin/profile', [
            'p' => $db->fetch('SELECT u.*, lp.employee_no, lp.position FROM users u LEFT JOIN librarian_profiles lp ON lp.user_id = u.id WHERE u.id = :id', ['id' => $u['id']]),
            'activity' => $db->fetchAll('SELECT * FROM audit_logs WHERE actor_id = :u ORDER BY id DESC LIMIT 10', ['u' => $u['id']]),
        ]);
    }

    public function update(Request $req): Response
    {
        $u = $this->user();
        $d = Validator::validate($req->only(['first_name', 'middle_name', 'last_name', 'contact_number']), [
            'first_name' => 'required|max:80', 'middle_name' => 'nullable|max:80', 'last_name' => 'required|max:80',
            'contact_number' => 'nullable|max:30|regex:/^[0-9+() -]{7,30}$/',
        ]);
        Database::get()->update('users', [
            'first_name' => $d['first_name'], 'middle_name' => $d['middle_name'] ?: null, 'last_name' => $d['last_name'],
            'contact_number' => $d['contact_number'] ?: null,
        ], 'id = :id', ['id' => $u['id']]);
        AuditService::log('profile.update', 'user', (int) $u['id'], 'Updated own profile');
        return $this->success('Profile updated.', '/admin/profile');
    }

    public function password(Request $req): Response
    {
        $u = $this->user();
        $d = Validator::validate($req->only(['current_password', 'password', 'password_confirmation']),
            ['current_password' => 'required', 'password' => 'required|password|confirmed']);
        AuthService::changePassword((int) $u['id'], $d['current_password'], $d['password']);
        return $this->success('Password changed.', '/admin/profile');
    }
}
