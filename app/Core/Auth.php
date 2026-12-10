<?php
declare(strict_types=1);

namespace App\Core;

/** Current-user accessor backed by the session (and remember-me cookie). */
final class Auth
{
    private static ?array $user = null;
    private static bool $loaded = false;

    public static function user(): ?array
    {
        if (!self::$loaded) {
            self::$loaded = true;
            $id = Session::get('user_id');
            if ($id === null) {
                $id = \App\Services\AuthService::resumeFromRememberCookie();
            }
            if ($id !== null) {
                $u = Database::get()->fetch(
                    'SELECT u.*, sp.student_no, sp.borrower_category_id FROM users u
                     LEFT JOIN student_profiles sp ON sp.user_id = u.id WHERE u.id = :id',
                    ['id' => (int) $id]
                );
                // Archived users and (non-student) suspended staff lose their session immediately.
                if ($u && $u['status'] !== 'archived' && !($u['role'] === 'staff' && $u['status'] !== 'active')
                    && (int) Session::get('auth_version', 0) === self::version($u)) {
                    self::$user = $u;
                } else {
                    Session::forget('user_id');
                }
            }
        }
        return self::$user;
    }

    /** Changes when the password or role changes, invalidating other sessions. */
    public static function version(array $u): int
    {
        return crc32($u['password_hash'] . '|' . $u['role'] . '|' . $u['is_admin']);
    }

    public static function login(array $u): void
    {
        Session::regenerate();
        Csrf::rotate();
        Session::set('user_id', (int) $u['id']);
        Session::set('auth_version', self::version($u));
        self::$user = null;
        self::$loaded = false;
    }

    public static function logout(): void
    {
        Session::destroy();
        self::$user = null;
        self::$loaded = true;
    }

    public static function id(): ?int
    {
        $u = self::user();
        return $u ? (int) $u['id'] : null;
    }

    public static function check(): bool
    {
        return self::user() !== null;
    }

    public static function isStaff(): bool
    {
        return (self::user()['role'] ?? null) === 'staff';
    }

    public static function isAdmin(): bool
    {
        $u = self::user();
        return $u !== null && $u['role'] === 'staff' && (int) $u['is_admin'] === 1;
    }

    public static function isStudent(): bool
    {
        return (self::user()['role'] ?? null) === 'student';
    }

    /** For CLI/tests: act as a user without a session. */
    public static function actAs(?array $u): void
    {
        self::$user = $u;
        self::$loaded = true;
    }

    public static function reset(): void
    {
        self::$user = null;
        self::$loaded = false;
    }
}
