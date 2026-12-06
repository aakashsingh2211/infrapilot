<?php

declare(strict_types=1);

namespace InfraPilot\Controllers;

use InfraPilot\Core\Audit;
use InfraPilot\Core\Auth;
use InfraPilot\Core\Database;
use InfraPilot\Core\RateLimiter;
use InfraPilot\Core\Response;
use InfraPilot\Core\Session;
use InfraPilot\Core\Settings;
use InfraPilot\Notify\Mailer;

final class AuthController extends Controller
{
    public function loginForm(): Response
    {
        if (Auth::check()) {
            return $this->redirect('/');
        }
        return $this->view('auth/login', ['title' => 'Sign in'], 'layout-plain');
    }

    public function login(): Response
    {
        $email = strtolower($this->req->str('email'));
        $password = (string) ($this->req->post['password'] ?? '');
        $ip = $this->req->ip();
        $bucketIp = 'login-ip:' . $ip;
        $bucketPair = 'login:' . $ip . ':' . $email;

        if (RateLimiter::tooMany($bucketIp, 20, 900) || RateLimiter::tooMany($bucketPair, 5, 900)) {
            Auth::recordLogin(null, $email, $ip, $this->req->userAgent(), false, 'rate_limited');
            Session::setOld(['email' => $email]);
            return $this->redirect('/login', 'error', 'Too many sign-in attempts. Please wait 15 minutes and try again.');
        }

        [$user, $reason] = Auth::attempt($email, $password);
        if ($user === null) {
            RateLimiter::hit($bucketIp, 20, 900);
            RateLimiter::hit($bucketPair, 5, 900);
            Auth::recordLogin(null, $email, $ip, $this->req->userAgent(), false, $reason);
            Session::setOld(['email' => $email]);
            $msg = match ($reason) {
                'locked' => 'This account is temporarily locked after repeated failed attempts. Try again in ' . Auth::LOCK_MINUTES . ' minutes.',
                'disabled' => 'This account has been disabled. Contact your administrator.',
                default => 'Invalid email or password.',
            };
            return $this->redirect('/login', 'error', $msg);
        }
        RateLimiter::clear($bucketPair);
        Auth::login($user);
        Auth::recordLogin((int) $user['id'], $email, $ip, $this->req->userAgent(), true, 'ok');
        Audit::log('auth.login', 'user', (int) $user['id']);
        $intended = (string) Session::get('intended', '/');
        Session::forget('intended');
        if (!str_starts_with($intended, '/') || str_starts_with($intended, '//')) {
            $intended = '/';
        }
        return $this->redirect($intended);
    }

    public function logout(): Response
    {
        Audit::log('auth.logout', 'user', Auth::id());
        Auth::logout();
        Session::start($this->req->isHttps());
        return $this->redirect('/login', 'success', 'You have been signed out.');
    }

    public function forgotForm(): Response
    {
        $smtp = Settings::get('smtp_host') !== '';
        return $this->view('auth/forgot', ['title' => 'Reset password', 'smtp' => $smtp], 'layout-plain');
    }

    public function forgot(): Response
    {
        $email = strtolower($this->req->str('email'));
        $generic = 'If an account exists for that address, a reset link has been sent.';
        if (!RateLimiter::hit('forgot:' . $this->req->ip(), 5, 3600)) {
            return $this->redirect('/forgot-password', 'error', 'Too many reset requests. Try again later.');
        }
        $user = filter_var($email, FILTER_VALIDATE_EMAIL) ? Database::one('SELECT id, name, email FROM users WHERE email = ? AND active = 1', [$email]) : null;
        if ($user !== null) {
            $token = random_token(32);
            Database::insert('password_resets', [
                'user_id' => $user['id'],
                'token_hash' => hash('sha256', $token),
                'expires_at' => gmdate('Y-m-d H:i:s', time() + 3600),
                'created_at' => now_utc(),
            ]);
            $base = rtrim((string) (\InfraPilot\Core\Config::get('APP_URL') ?? ''), '/');
            $link = $base . url('/reset-password') . '?token=' . urlencode($token);
            try {
                Mailer::fromSettings()->send($user['email'], 'InfraPilot password reset',
                    "Hello {$user['name']},\n\nA password reset was requested for your InfraPilot account.\nOpen this link within 1 hour to choose a new password:\n\n$link\n\nIf you did not request this, ignore this email.");
                Audit::log('auth.reset_requested', 'user', (int) $user['id']);
            } catch (\Throwable $e) {
                error_log('Password reset email failed: ' . $e->getMessage());
            }
        }
        return $this->redirect('/login', 'success', $generic);
    }

    public function resetForm(): Response
    {
        $token = $this->req->str('token');
        $valid = $token !== '' && $this->findReset($token) !== null;
        return $this->view('auth/reset', ['title' => 'Choose a new password', 'token' => $token, 'valid' => $valid], 'layout-plain');
    }

    public function reset(): Response
    {
        $token = $this->req->str('token');
        $reset = $token !== '' ? $this->findReset($token) : null;
        if ($reset === null) {
            return $this->redirect('/forgot-password', 'error', 'That reset link is invalid or has expired.');
        }
        $pw = (string) ($this->req->post['password'] ?? '');
        $problem = Auth::passwordProblem($pw);
        if ($problem === null && $pw !== ($this->req->post['password_confirm'] ?? '')) {
            $problem = 'Passwords do not match.';
        }
        if ($problem !== null) {
            return Response::redirect(url('/reset-password') . '?token=' . urlencode($token) . '&e=' . urlencode($problem));
        }
        Database::update('users', ['password_hash' => password_hash($pw, PASSWORD_DEFAULT), 'failed_logins' => 0, 'locked_until' => null, 'updated_at' => now_utc()], 'id = ?', [$reset['user_id']]);
        Database::update('password_resets', ['used_at' => now_utc()], 'user_id = ? AND used_at IS NULL', [$reset['user_id']]);
        Audit::log('auth.password_reset', 'user', (int) $reset['user_id']);
        return $this->redirect('/login', 'success', 'Password updated. You can now sign in.');
    }

    private function findReset(string $token): ?array
    {
        return Database::one('SELECT * FROM password_resets WHERE token_hash = ? AND used_at IS NULL AND expires_at > ?', [hash('sha256', $token), now_utc()]);
    }
}
