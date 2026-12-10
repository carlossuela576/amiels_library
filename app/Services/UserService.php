<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Auth;
use App\Core\BusinessException;
use App\Core\Clock;
use App\Core\Database;

/** Account management for students and librarians (staff). Users with history are archived, never deleted. */
final class UserService
{
    public static function createStudent(array $d): int
    {
        return Database::get()->transaction(function (Database $db) use ($d): int {
            $uid = $db->insert('users', [
                'role' => 'student', 'is_admin' => 0, 'username' => $d['username'], 'email' => strtolower($d['email']),
                'password_hash' => password_hash($d['password'], PASSWORD_DEFAULT), 'first_name' => $d['first_name'],
                'middle_name' => $d['middle_name'] ?: null, 'last_name' => $d['last_name'], 'contact_number' => $d['contact_number'] ?: null,
                'status' => 'active', 'email_verified_at' => Clock::nowSql(), 'created_by' => Auth::id(), 'created_at' => Clock::nowSql(),
            ]);
            $db->insert('student_profiles', [
                'user_id' => $uid, 'student_no' => $d['student_no'], 'department_id' => $d['department_id'] ?: null,
                'course' => $d['course'] ?: null, 'year_level' => $d['year_level'] ?: null,
                'borrower_category_id' => (int) $d['borrower_category_id'],
            ]);
            AuditService::log('student.create', 'user', $uid, "Created student {$d['student_no']} {$d['first_name']} {$d['last_name']}");
            return $uid;
        });
    }

    public static function updateStudent(int $uid, array $d, bool $byStaff): void
    {
        Database::get()->transaction(function (Database $db) use ($uid, $d, $byStaff): void {
            $before = $db->fetch('SELECT u.*, sp.* FROM users u JOIN student_profiles sp ON sp.user_id = u.id WHERE u.id = :id FOR UPDATE', ['id' => $uid]);
            if (!$before) {
                throw new BusinessException('Student not found.');
            }
            $userCols = ['first_name', 'middle_name', 'last_name', 'contact_number'];
            if ($byStaff) {
                $userCols = array_merge($userCols, ['email', 'username']);
            }
            $upd = [];
            foreach ($userCols as $c) {
                if (array_key_exists($c, $d)) {
                    $upd[$c] = $d[$c] === '' ? null : ($c === 'email' ? strtolower($d[$c]) : $d[$c]);
                }
            }
            if (isset($upd['email']) && strtolower((string) $before['email']) !== $upd['email']) {
                $upd['email_verified_at'] = Clock::nowSql(); // staff-verified change
            }
            if ($upd) {
                $db->update('users', $upd, 'id = :id', ['id' => $uid]);
            }
            $profCols = ['course', 'year_level', 'department_id'];
            if ($byStaff) {
                $profCols = array_merge($profCols, ['student_no', 'borrower_category_id']);
            }
            $p = [];
            foreach ($profCols as $c) {
                if (array_key_exists($c, $d)) {
                    $p[$c] = $d[$c] === '' ? null : $d[$c];
                }
            }
            if ($p) {
                $db->update('student_profiles', $p, 'user_id = :id', ['id' => $uid]);
            }
            $after = $db->fetch('SELECT u.*, sp.* FROM users u JOIN student_profiles sp ON sp.user_id = u.id WHERE u.id = :id', ['id' => $uid]);
            if ($byStaff) {
                AuditService::log('student.update', 'user', $uid, 'Updated student profile', $before, $after);
            } else {
                AuditService::activity($uid, 'profile_updated');
            }
        });
    }

    /** Status: active | suspended | archived | pending. */
    public static function setStatus(int $uid, string $status, string $reason = ''): void
    {
        if (!in_array($status, ['active', 'suspended', 'archived', 'pending'], true)) {
            throw new BusinessException('Invalid status.');
        }
        if ($uid === Auth::id()) {
            throw new BusinessException('You cannot change the status of your own account.');
        }
        Database::get()->transaction(function (Database $db) use ($uid, $status, $reason): void {
            $u = $db->fetch('SELECT * FROM users WHERE id = :id FOR UPDATE', ['id' => $uid]);
            if (!$u) {
                throw new BusinessException('User not found.');
            }
            if (in_array($status, ['suspended', 'archived'], true) && trim($reason) === '') {
                throw new BusinessException('Please give a reason.');
            }
            if ($u['role'] === 'staff' && (int) $u['is_admin'] === 1 && $status !== 'active') {
                $admins = (int) $db->fetchColumn("SELECT COUNT(*) FROM users WHERE role = 'staff' AND is_admin = 1 AND status = 'active' AND id <> :id", ['id' => $uid]);
                if ($admins === 0) {
                    throw new BusinessException('At least one active administrator must remain.');
                }
            }
            if ($status === 'archived' && $u['role'] === 'student') {
                $open = (int) $db->fetchColumn("SELECT COUNT(*) FROM loans WHERE user_id = :u AND returned_at IS NULL AND status IN ('borrowed','overdue')", ['u' => $uid]);
                if ($open > 0) {
                    throw new BusinessException("This borrower still has $open item(s) on loan. Process returns (or mark them lost) before archiving.");
                }
            }
            $db->update('users', ['status' => $status, 'status_reason' => $reason ?: null,
                'archived_at' => $status === 'archived' ? Clock::nowSql() : null], 'id = :id', ['id' => $uid]);

            if (in_array($status, ['suspended', 'archived'], true) && $u['role'] === 'student') {
                // Pending/approved requests are cancelled; waiting holds stay (skipped in queue) unless archived.
                foreach ($db->fetchAll("SELECT id FROM borrowing_requests WHERE user_id = :u AND status IN ('pending','approved','ready_for_pickup')", ['u' => $uid]) as $r) {
                    CirculationService::reject((int) $r['id'], 'Account ' . $status . ($reason ? ": $reason" : ''));
                }
                $holdStatuses = $status === 'archived' ? "('waiting','ready_for_pickup')" : "('ready_for_pickup')";
                foreach ($db->fetchAll("SELECT id FROM reservations WHERE user_id = :u AND status IN $holdStatuses", ['u' => $uid]) as $h) {
                    HoldService::cancel((int) $h['id'], (int) Auth::id(), true, 'Account ' . $status);
                }
                $db->query("DELETE FROM remember_tokens WHERE user_id = :u", ['u' => $uid]);
            }
            AuditService::log('user.status', 'user', $uid, "Status {$u['status']} → $status" . ($reason ? ": $reason" : ''));
            NotificationService::notify($uid, 'account', 'Account status changed',
                'Your account status is now: ' . ucfirst($status) . ($reason ? ". Reason: $reason" : '.'), null, null);
        });
    }

    /** Hard delete is only allowed for accounts with no history at all. */
    public static function hasHistory(int $uid): bool
    {
        $db = Database::get();
        foreach (['loans', 'borrowing_requests', 'reservations', 'fines', 'payments', 'appointments'] as $t) {
            if ((int) $db->fetchColumn("SELECT COUNT(*) FROM $t WHERE user_id = :u", ['u' => $uid]) > 0) {
                return true;
            }
        }
        return false;
    }

    public static function deleteIfNoHistory(int $uid): void
    {
        if (self::hasHistory($uid)) {
            throw new BusinessException('This account has transaction history and can only be archived.');
        }
        if ($uid === Auth::id()) {
            throw new BusinessException('You cannot delete your own account.');
        }
        $u = Database::get()->fetch('SELECT * FROM users WHERE id = :id', ['id' => $uid]);
        if (!$u || $u['role'] !== 'student' || $u['status'] !== 'pending') {
            throw new BusinessException('Only pending registrations without history can be deleted. Use archive instead.');
        }
        Database::get()->query('DELETE FROM users WHERE id = :id', ['id' => $uid]);
        AuditService::log('user.delete', 'user', $uid, 'Deleted pending registration', $u);
    }

    public static function createStaff(array $d): int
    {
        return Database::get()->transaction(function (Database $db) use ($d): int {
            $uid = $db->insert('users', [
                'role' => 'staff', 'is_admin' => (int) ($d['is_admin'] ?? 0), 'username' => $d['username'], 'email' => strtolower($d['email']),
                'password_hash' => password_hash($d['password'], PASSWORD_DEFAULT), 'first_name' => $d['first_name'],
                'middle_name' => $d['middle_name'] ?? null ?: null, 'last_name' => $d['last_name'], 'contact_number' => $d['contact_number'] ?? null ?: null,
                'status' => 'active', 'email_verified_at' => Clock::nowSql(), 'created_by' => Auth::id(), 'created_at' => Clock::nowSql(),
            ]);
            $db->insert('librarian_profiles', ['user_id' => $uid, 'employee_no' => $d['employee_no'], 'position' => $d['position'] ?? null ?: null]);
            AuditService::log('staff.create', 'user', $uid, "Created " . (($d['is_admin'] ?? 0) ? 'administrator' : 'librarian') . " {$d['username']}");
            return $uid;
        });
    }

    public static function updateStaff(int $uid, array $d): void
    {
        Database::get()->transaction(function (Database $db) use ($uid, $d): void {
            $before = $db->fetch("SELECT u.*, lp.employee_no, lp.position FROM users u JOIN librarian_profiles lp ON lp.user_id = u.id WHERE u.id = :id AND u.role = 'staff' FOR UPDATE", ['id' => $uid]);
            if (!$before) {
                throw new BusinessException('Librarian not found.');
            }
            if ($uid === Auth::id() && isset($d['is_admin']) && (int) $d['is_admin'] === 0) {
                throw new BusinessException('You cannot remove your own administrator rights.');
            }
            $db->update('users', [
                'first_name' => $d['first_name'], 'middle_name' => $d['middle_name'] ?: null, 'last_name' => $d['last_name'],
                'email' => strtolower($d['email']), 'username' => $d['username'], 'contact_number' => $d['contact_number'] ?: null,
                'is_admin' => (int) ($d['is_admin'] ?? $before['is_admin']),
            ], 'id = :id', ['id' => $uid]);
            $db->update('librarian_profiles', ['employee_no' => $d['employee_no'], 'position' => $d['position'] ?: null], 'user_id = :id', ['id' => $uid]);
            AuditService::log('staff.update', 'user', $uid, 'Updated librarian account', $before, $d);
        });
    }
}
