<?php
declare(strict_types=1);

namespace App\Controllers\Student;

use App\Core\Controller;
use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Core\Validator;
use App\Services\AuthService;
use App\Services\NotificationService;
use App\Services\UserService;

final class ProfileController extends Controller
{
    public function index(Request $req): Response
    {
        $u = $this->user();
        $db = Database::get();
        $profile = $db->fetch('SELECT u.*, sp.*, d.name AS department, bc.name AS category FROM users u JOIN student_profiles sp ON sp.user_id = u.id
                               LEFT JOIN departments d ON d.id = sp.department_id JOIN borrower_categories bc ON bc.id = sp.borrower_category_id WHERE u.id = :id', ['id' => $u['id']]);
        $prefs = array_column($db->fetchAll('SELECT * FROM notification_preferences WHERE user_id = :u', ['u' => $u['id']]), null, 'type');
        return $this->view('student/profile', [
            'p' => $profile, 'prefs' => $prefs,
            'departments' => $db->fetchAll('SELECT id, name FROM departments WHERE is_active = 1 ORDER BY name'),
            'activity' => $db->fetchAll('SELECT * FROM activity_logs WHERE user_id = :u ORDER BY created_at DESC LIMIT 10', ['u' => $u['id']]),
        ]);
    }

    public function update(Request $req): Response
    {
        $u = $this->user();
        // Students may update contact & program details only; student ID, name changes and e-mail go through the library.
        $d = Validator::validate($req->only(['contact_number', 'course', 'year_level', 'department_id', 'middle_name']), [
            'contact_number' => 'nullable|max:30|regex:/^[0-9+() -]{7,30}$/', 'course' => 'nullable|max:120',
            'year_level' => 'nullable|int|between:1,6', 'department_id' => 'nullable|int|exists:departments,id', 'middle_name' => 'nullable|max:80',
        ]);
        UserService::updateStudent((int) $u['id'], array_map(fn ($v) => $v ?? '', $d), false);
        return $this->success('Profile updated.', '/student/profile');
    }

    public function password(Request $req): Response
    {
        $u = $this->user();
        $d = Validator::validate($req->only(['current_password', 'password', 'password_confirmation']),
            ['current_password' => 'required', 'password' => 'required|password|confirmed']);
        AuthService::changePassword((int) $u['id'], $d['current_password'], $d['password']);
        return $this->success('Password changed.', $u['role'] === 'staff' ? '/admin/profile' : '/student/profile');
    }

    public function preferences(Request $req): Response
    {
        $u = $this->user();
        $db = Database::get();
        $inApp = $req->array('in_app');
        $email = $req->array('email');
        foreach (array_keys(NotificationService::TYPES) as $t) {
            $db->query('REPLACE INTO notification_preferences (user_id, type, in_app, email) VALUES (:u, :t, :i, :e)',
                ['u' => $u['id'], 't' => $t, 'i' => isset($inApp[$t]) || $t === 'account' ? 1 : 0, 'e' => isset($email[$t]) ? 1 : 0]);
        }
        return $this->success('Notification preferences saved.', $u['role'] === 'staff' ? '/admin/profile' : '/student/profile');
    }
}
