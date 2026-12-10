<?php
declare(strict_types=1);

namespace App\Controllers\Site;

use App\Core\Auth;
use App\Core\BusinessException;
use App\Core\Config;
use App\Core\Controller;
use App\Core\Database;
use App\Core\Gate;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Settings;
use App\Core\Validator;
use App\Services\AuthService;

final class AuthController extends Controller
{
    public function loginForm(Request $req): Response
    {
        return $this->view('auth/login');
    }

    public function login(Request $req): Response
    {
        $d = Validator::validate($req->only(['login', 'password']), ['login' => 'required|max:190', 'password' => 'required|max:200'],
            ['login' => 'Username or e-mail']);
        try {
            $u = AuthService::attempt($d['login'], $d['password'], $req->ip(), $req->bool('remember'));
        } catch (BusinessException $e) {
            Session::flashInput(['login' => $d['login']], ['login' => $e->getMessage()]);
            Session::flash('danger', $e->getMessage());
            return $this->redirect('/login');
        }
        Session::flash('success', 'Welcome back, ' . $u['first_name'] . '!');
        return $this->redirect(AuthService::intended(Gate::home($u)));
    }

    public function logout(Request $req): Response
    {
        AuthService::logout();
        Session::start();
        Session::flash('success', 'You have been signed out.');
        return $this->redirect('/login');
    }

    public function registerForm(Request $req): Response
    {
        if (!Settings::get('registration_enabled', true)) {
            Session::flash('warning', 'Online registration is currently closed. Please visit the library to create an account.');
            return $this->redirect('/login');
        }
        $db = Database::get();
        return $this->view('auth/register', ['departments' => $db->fetchAll('SELECT id, name FROM departments WHERE is_active = 1 ORDER BY name')]);
    }

    public function register(Request $req): Response
    {
        $in = $req->only(['student_no', 'first_name', 'middle_name', 'last_name', 'email', 'contact_number', 'department_id', 'course',
            'year_level', 'username', 'password', 'password_confirmation', 'agree']);
        // Any attempt to send a role is simply ignored: registration always creates a student.
        $d = Validator::validate($in, [
            'student_no'     => 'required|max:30|regex:/^[A-Za-z0-9-]+$/|unique:student_profiles,student_no',
            'first_name'     => 'required|max:80',
            'middle_name'    => 'nullable|max:80',
            'last_name'      => 'required|max:80',
            'email'          => 'required|email|max:190|unique:users,email',
            'contact_number' => 'nullable|max:30|regex:/^[0-9+() -]{7,30}$/',
            'department_id'  => 'nullable|int|exists:departments,id',
            'course'         => 'nullable|max:120',
            'year_level'     => 'nullable|int|between:1,6',
            'username'       => 'required|alpha_dash|min:3|max:50|unique:users,username',
            'password'       => 'required|password|confirmed',
            'agree'          => 'required',
        ], ['student_no' => 'Student ID', 'department_id' => 'Department', 'agree' => 'Agreement to the privacy notice']);
        $res = AuthService::register($d);
        if ($res['status'] === 'pending') {
            Session::flash('success', 'Registration received! A librarian will review your account. You can sign in to check its status.');
        } else {
            Session::flash('success', 'Your account was created. You can now sign in.');
        }
        if ($res['verify_link']) {
            Session::flash('info', 'We sent a verification link to ' . $d['email'] . '.'
                . (Config::get('mail.driver') === 'log' ? ' (Offline mode: the e-mail was saved in storage/mail.)' : ''));
        }
        return $this->redirect('/login');
    }

    public function verify(Request $req): Response
    {
        $ok = AuthService::verifyEmail($req->str('token'));
        Session::flash($ok ? 'success' : 'danger', $ok ? 'Your e-mail address has been verified.' : 'This verification link is invalid or has expired.');
        return $this->redirect(Auth::check() ? Gate::home(Auth::user()) : '/login');
    }

    public function resendVerification(Request $req): Response
    {
        $u = $this->user();
        if (!$u['email_verified_at']) {
            AuthService::sendVerification((int) $u['id']);
        }
        return $this->success('A new verification link was sent to ' . $u['email'] . '.', Gate::home($u));
    }

    public function forgotForm(Request $req): Response
    {
        return $this->view('auth/forgot');
    }

    public function forgot(Request $req): Response
    {
        $d = Validator::validate($req->only(['email']), ['email' => 'required|email']);
        AuthService::requestReset($d['email'], $req->ip());
        // Same message whether or not the account exists (prevents account enumeration).
        Session::flash('success', 'If an account exists for that address, a password reset link has been sent. It expires in 60 minutes.'
            . (Config::get('mail.driver') === 'log' ? ' (Offline mode: e-mails are saved in storage/mail — ask the librarian.)' : ''));
        return $this->redirect('/login');
    }

    public function resetForm(Request $req): Response
    {
        $token = $req->str('token');
        if (!AuthService::validResetToken($token)) {
            Session::flash('danger', 'This reset link is invalid or has expired. Please request a new one.');
            return $this->redirect('/forgot-password');
        }
        return $this->view('auth/reset', ['token' => $token]);
    }

    public function reset(Request $req): Response
    {
        $d = Validator::validate($req->only(['token', 'password', 'password_confirmation']),
            ['token' => 'required|regex:/^[a-f0-9]{64}$/', 'password' => 'required|password|confirmed']);
        AuthService::resetPassword($d['token'], $d['password']);
        Session::flash('success', 'Your password has been reset. Please sign in.');
        return $this->redirect('/login');
    }
}
