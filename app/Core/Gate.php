<?php
declare(strict_types=1);

namespace App\Core;

/** Role-based access control applied to every route. */
final class Gate
{
    public static function check(string $access, Request $req): ?Response
    {
        $user = Auth::user();
        switch ($access) {
            case 'public':
                return null;
            case 'guest':
                return $user ? Response::redirect(self::home($user)) : null;
        }

        if ($user === null) {
            if ($req->isAjax()) {
                throw new HttpException(401, 'Please sign in.');
            }
            Session::set('intended', $req->path);
            Session::flash('warning', 'Please sign in to continue.');
            return Response::redirect('/login');
        }

        $ok = match ($access) {
            'auth'    => true,
            'student' => $user['role'] === 'student',
            'staff'   => $user['role'] === 'staff' && $user['status'] === 'active',
            'admin'   => $user['role'] === 'staff' && $user['status'] === 'active' && (int) $user['is_admin'] === 1,
            default   => false,
        };
        if (!$ok) {
            throw new HttpException(403);
        }
        // Unverified/pending students may only see their dashboard & profile (enforced in controllers/services too).
        return null;
    }

    public static function home(array $user): string
    {
        return $user['role'] === 'staff' ? '/admin' : '/student';
    }

    /** Hard assertion helper used inside services/controllers. */
    public static function authorize(bool $condition, string $message = ''): void
    {
        if (!$condition) {
            throw new HttpException(403, $message);
        }
    }
}
