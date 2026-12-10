<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Auth;
use App\Core\BusinessException;
use App\Core\Clock;
use App\Core\Config;
use App\Core\Database;
use App\Core\Mailer;
use App\Core\Session;
use App\Core\Settings;

final class AuthService
{
    private const REMEMBER_COOKIE = 'amiels_remember';

    /**
     * Public self-registration. Role is ALWAYS student — no role input is accepted.
     * @return array{user_id:int, status:string, verify_link:?string}
     */
    public static function register(array $d): array
    {
        if (!Settings::get('registration_enabled', true)) {
            throw new BusinessException('Online registration is currently closed. Please visit the library.');
        }
        $needsApproval = (bool) Settings::get('require_admin_approval', false);
        $needsVerify = (bool) Settings::get('require_email_verification', false);
        return Database::get()->transaction(function (Database $db) use ($d, $needsApproval, $needsVerify): array {
            $catId = (int) ($db->fetchColumn("SELECT id FROM borrower_categories WHERE code = 'STUDENT'") ?: $db->fetchColumn('SELECT MIN(id) FROM borrower_categories'));
            $status = $needsApproval ? 'pending' : 'active';
            $uid = $db->insert('users', [
                'role' => 'student', 'is_admin' => 0, 'username' => $d['username'], 'email' => strtolower($d['email']),
                'password_hash' => password_hash($d['password'], PASSWORD_DEFAULT), 'first_name' => $d['first_name'],
                'middle_name' => $d['middle_name'] ?: null, 'last_name' => $d['last_name'], 'contact_number' => $d['contact_number'] ?: null,
                'status' => $status, 'email_verified_at' => $needsVerify ? null : Clock::nowSql(), 'created_at' => Clock::nowSql(),
            ]);
            $db->insert('student_profiles', [
                'user_id' => $uid, 'student_no' => $d['student_no'], 'department_id' => $d['department_id'] ?: null,
                'course' => $d['course'] ?: null, 'year_level' => $d['year_level'] ?: null, 'borrower_category_id' => $catId,
            ]);
            $link = $needsVerify ? self::sendVerification($uid) : null;
            AuditService::activity($uid, 'registered', $needsApproval ? 'Awaiting approval' : null);
            if ($needsApproval) {
                NotificationService::notifyStaff('New registration awaiting approval', "{$d['first_name']} {$d['last_name']} ({$d['student_no']}) registered.",
                    '/admin/students?status=pending', 'reg:' . $uid);
            }
            return ['user_id' => $uid, 'status' => $status, 'verify_link' => $link];
        });
    }

    public static function sendVerification(int $userId): string
    {
        $db = Database::get();
        $u = $db->fetch('SELECT * FROM users WHERE id = :id', ['id' => $userId]);
        $token = bin2hex(random_bytes(32));
        $db->query('UPDATE email_verifications SET used_at = :n WHERE user_id = :u AND used_at IS NULL', ['n' => Clock::nowSql(), 'u' => $userId]);
        $db->insert('email_verifications', ['user_id' => $userId, 'token_hash' => hash('sha256', $token),
            'expires_at' => Clock::now()->modify('+48 hours')->format('Y-m-d H:i:s'), 'created_at' => Clock::nowSql()]);
        $link = rtrim((string) Config::get('app.url'), '/') . '/verify-email?token=' . $token;
        Mailer::send($u['email'], 'Verify your e-mail address',
            "Hello {$u['first_name']},\n\nPlease confirm your e-mail address for your library account:\n$link\n\nThis link expires in 48 hours.");
        return $link;
    }

    public static function verifyEmail(string $token): bool
    {
        return Database::get()->transaction(function (Database $db) use ($token): bool {
            $row = $db->fetch('SELECT * FROM email_verifications WHERE token_hash = :h AND used_at IS NULL AND expires_at > :n FOR UPDATE',
                ['h' => hash('sha256', $token), 'n' => Clock::nowSql()]);
            if (!$row) {
                return false;
            }
            $db->query('UPDATE email_verifications SET used_at = :n WHERE id = :id', ['n' => Clock::nowSql(), 'id' => $row['id']]);
            $db->query('UPDATE users SET email_verified_at = :n WHERE id = :id', ['n' => Clock::nowSql(), 'id' => $row['user_id']]);
            AuditService::activity((int) $row['user_id'], 'email_verified');
            return true;
        });
    }

    // ------------------------------------------------------------ login

    public static function isLockedOut(string $identifier, string $ip): bool
    {
        $max = (int) Config::get('security.login_max_attempts', 5);
        $since = Clock::now()->modify('-' . (int) Config::get('security.login_lockout_minutes', 15) . ' minutes')->format('Y-m-d H:i:s');
        $db = Database::get();
        $byId = (int) $db->fetchColumn('SELECT COUNT(*) FROM login_attempts WHERE identifier = :i AND success = 0 AND attempted_at > :s', ['i' => strtolower($identifier), 's' => $since]);
        $byIp = (int) $db->fetchColumn('SELECT COUNT(*) FROM login_attempts WHERE ip_address = :ip AND success = 0 AND attempted_at > :s', ['ip' => $ip, 's' => $since]);
        return $byId >= $max || $byIp >= $max * 4;
    }

    /** @return array the authenticated user row */
    public static function attempt(string $identifier, string $password, string $ip, bool $remember = false): array
    {
        $db = Database::get();
        $identifier = trim($identifier);
        if (self::isLockedOut($identifier, $ip)) {
            throw new BusinessException('Too many failed sign-in attempts. Please wait ' . (int) Config::get('security.login_lockout_minutes', 15) . ' minutes and try again.');
        }
        $u = $db->fetch('SELECT * FROM users WHERE username = :a OR email = :b LIMIT 1', ['a' => $identifier, 'b' => strtolower($identifier)]);
        // Always run password_verify to keep timing similar for unknown users.
        $ok = password_verify($password, $u['password_hash'] ?? '$2y$10$usesomesillystringfore7hnbRJHxXVLeakoG8K30oukPsA.ztMG');
        $db->insert('login_attempts', ['identifier' => strtolower($identifier), 'ip_address' => $ip, 'success' => $ok && $u ? 1 : 0, 'attempted_at' => Clock::nowSql()]);
        if (!$u || !$ok) {
            throw new BusinessException('Invalid username/e-mail or password.');
        }
        if ($u['status'] === 'archived') {
            throw new BusinessException('This account has been archived. Please contact the library.');
        }
        if ($u['role'] === 'staff' && $u['status'] !== 'active') {
            throw new BusinessException('This staff account is inactive.');
        }
        if (password_needs_rehash($u['password_hash'], PASSWORD_DEFAULT)) {
            $db->query('UPDATE users SET password_hash = :h WHERE id = :id', ['h' => password_hash($password, PASSWORD_DEFAULT), 'id' => $u['id']]);
            $u = $db->fetch('SELECT * FROM users WHERE id = :id', ['id' => $u['id']]);
        }
        $db->query('UPDATE users SET last_login_at = :n, last_login_ip = :ip WHERE id = :id', ['n' => Clock::nowSql(), 'ip' => $ip, 'id' => $u['id']]);
        Auth::login($u);
        if ($remember && Settings::get('remember_me_enabled', true)) {
            self::issueRememberToken((int) $u['id']);
        }
        AuditService::activity((int) $u['id'], 'login');
        return $u;
    }

    public static function logout(): void
    {
        $id = Auth::id();
        if (isset($_COOKIE[self::REMEMBER_COOKIE])) {
            [$selector] = explode(':', (string) $_COOKIE[self::REMEMBER_COOKIE]) + [''];
            Database::get()->query('DELETE FROM remember_tokens WHERE selector = :s', ['s' => $selector]);
            self::clearCookie();
        }
        if ($id) {
            AuditService::activity($id, 'logout');
        }
        Auth::logout();
    }

    private static function issueRememberToken(int $userId): void
    {
        $selector = bin2hex(random_bytes(12));
        $validator = bin2hex(random_bytes(32));
        $days = (int) Config::get('session.remember_days', 30);
        Database::get()->insert('remember_tokens', ['user_id' => $userId, 'selector' => $selector,
            'validator_hash' => hash('sha256', $validator), 'expires_at' => Clock::now()->modify("+$days days")->format('Y-m-d H:i:s'),
            'user_agent' => mb_substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255), 'created_at' => Clock::nowSql()]);
        if (PHP_SAPI !== 'cli') {
            setcookie(self::REMEMBER_COOKIE, "$selector:$validator", [
                'expires' => time() + $days * 86400, 'path' => '/', 'httponly' => true, 'samesite' => 'Lax',
                'secure' => (bool) Config::get('session.secure_cookie', false),
            ]);
        }
    }

    private static function clearCookie(): void
    {
        if (PHP_SAPI !== 'cli') {
            setcookie(self::REMEMBER_COOKIE, '', ['expires' => time() - 3600, 'path' => '/', 'httponly' => true, 'samesite' => 'Lax']);
        }
    }

    /** Selector/validator remember-me: the token is single-use and rotated on every resume. */
    public static function resumeFromRememberCookie(): ?int
    {
        $cookie = $_COOKIE[self::REMEMBER_COOKIE] ?? null;
        if (!is_string($cookie) || !str_contains($cookie, ':') || PHP_SAPI === 'cli') {
            return null;
        }
        [$selector, $validator] = explode(':', $cookie, 2);
        $db = Database::get();
        $row = $db->fetch('SELECT * FROM remember_tokens WHERE selector = :s', ['s' => $selector]);
        if (!$row || strtotime($row['expires_at']) < time() || !hash_equals($row['validator_hash'], hash('sha256', $validator))) {
            if ($row) {
                $db->query('DELETE FROM remember_tokens WHERE id = :id', ['id' => $row['id']]);
            }
            self::clearCookie();
            return null;
        }
        $db->query('DELETE FROM remember_tokens WHERE id = :id', ['id' => $row['id']]);
        $u = $db->fetch('SELECT * FROM users WHERE id = :id', ['id' => $row['user_id']]);
        if (!$u || $u['status'] === 'archived') {
            self::clearCookie();
            return null;
        }
        Auth::login($u);
        self::issueRememberToken((int) $u['id']);
        AuditService::activity((int) $u['id'], 'login', 'Remember-me');
        return (int) $u['id'];
    }

    // ------------------------------------------------------------ password reset

    /** Always behaves the same whether or not the e-mail exists (no account enumeration). Returns link for staff-initiated resets. */
    public static function requestReset(string $email, string $ip): ?string
    {
        $db = Database::get();
        $recent = (int) $db->fetchColumn('SELECT COUNT(*) FROM password_reset_tokens WHERE ip_address = :ip AND created_at > :s',
            ['ip' => $ip, 's' => Clock::now()->modify('-1 hour')->format('Y-m-d H:i:s')]);
        if ($recent >= 5) {
            return null;
        }
        $u = $db->fetch("SELECT * FROM users WHERE email = :e AND status <> 'archived'", ['e' => strtolower(trim($email))]);
        if (!$u) {
            return null;
        }
        return self::createResetLink($u, $ip);
    }

    public static function createResetLink(array $u, string $ip = 'staff'): string
    {
        $db = Database::get();
        $token = bin2hex(random_bytes(32));
        $db->query('UPDATE password_reset_tokens SET used_at = :n WHERE user_id = :u AND used_at IS NULL', ['n' => Clock::nowSql(), 'u' => $u['id']]);
        $db->insert('password_reset_tokens', ['user_id' => $u['id'], 'token_hash' => hash('sha256', $token),
            'expires_at' => Clock::now()->modify('+60 minutes')->format('Y-m-d H:i:s'), 'ip_address' => mb_substr($ip, 0, 45), 'created_at' => Clock::nowSql()]);
        $link = rtrim((string) Config::get('app.url'), '/') . '/reset-password?token=' . $token;
        Mailer::send($u['email'], 'Reset your library password',
            "Hello {$u['first_name']},\n\nA password reset was requested for your library account. Use this link within 60 minutes:\n$link\n\nIf you did not request this, you can ignore this message.");
        return $link;
    }

    public static function validResetToken(string $token): ?array
    {
        return Database::get()->fetch('SELECT * FROM password_reset_tokens WHERE token_hash = :h AND used_at IS NULL AND expires_at > :n',
            ['h' => hash('sha256', $token), 'n' => Clock::nowSql()]);
    }

    public static function resetPassword(string $token, string $password): void
    {
        Database::get()->transaction(function (Database $db) use ($token, $password): void {
            $row = $db->fetch('SELECT * FROM password_reset_tokens WHERE token_hash = :h AND used_at IS NULL AND expires_at > :n FOR UPDATE',
                ['h' => hash('sha256', $token), 'n' => Clock::nowSql()]);
            if (!$row) {
                throw new BusinessException('This reset link is invalid or has expired. Please request a new one.');
            }
            $db->query('UPDATE password_reset_tokens SET used_at = :n WHERE id = :id', ['n' => Clock::nowSql(), 'id' => $row['id']]);
            self::setPassword((int) $row['user_id'], $password);
            AuditService::activity((int) $row['user_id'], 'password_reset');
        });
    }

    public static function changePassword(int $userId, string $current, string $new): void
    {
        $u = Database::get()->fetch('SELECT * FROM users WHERE id = :id', ['id' => $userId]);
        if (!$u || !password_verify($current, $u['password_hash'])) {
            throw new BusinessException('Your current password is incorrect.');
        }
        self::setPassword($userId, $new);
        AuditService::activity($userId, 'password_changed');
        // Keep the current session valid with the new auth version.
        Auth::login(Database::get()->fetch('SELECT * FROM users WHERE id = :id', ['id' => $userId]));
    }

    public static function setPassword(int $userId, string $password): void
    {
        $db = Database::get();
        $db->query('UPDATE users SET password_hash = :h WHERE id = :id', ['h' => password_hash($password, PASSWORD_DEFAULT), 'id' => $userId]);
        // Invalidate persistent logins everywhere.
        $db->query('DELETE FROM remember_tokens WHERE user_id = :u', ['u' => $userId]);
        NotificationService::notify($userId, 'account', 'Password changed',
            'Your password was changed. If this was not you, contact the library immediately.', null, null);
    }

    public static function confirmPassword(int $userId, string $password): bool
    {
        $h = Database::get()->fetchColumn('SELECT password_hash FROM users WHERE id = :id', ['id' => $userId]);
        return is_string($h) && password_verify($password, $h);
    }

    public static function intended(string $default): string
    {
        $to = Session::get('intended');
        Session::forget('intended');
        return is_string($to) && str_starts_with($to, '/') && !str_starts_with($to, '//') ? $to : $default;
    }
}
