<?php

declare(strict_types=1);

namespace InfraPilot\Controllers;

use InfraPilot\Core\Audit;
use InfraPilot\Core\Auth;
use InfraPilot\Core\Crypto;
use InfraPilot\Core\Database;
use InfraPilot\Core\Response;
use InfraPilot\Core\Session;

final class AccountController extends Controller
{
    public function index(): Response
    {
        $tokens = Database::all('SELECT id, name, token_prefix, last_used_at, created_at FROM api_tokens WHERE user_id = ? AND revoked_at IS NULL ORDER BY id DESC', [Auth::id()]);
        $logins = Database::all('SELECT * FROM login_history WHERE user_id = ? ORDER BY id DESC LIMIT 10', [Auth::id()]);
        $new = Session::get('new_api_token');
        Session::forget('new_api_token');
        return $this->view('account/index', ['title' => 'My account', 'tokens' => $tokens, 'logins' => $logins, 'newToken' => $new]);
    }

    public function password(): Response
    {
        $u = Database::one('SELECT * FROM users WHERE id = ?', [Auth::id()]);
        $p = $this->req->post;
        if (!$u || !password_verify((string) ($p['current_password'] ?? ''), $u['password_hash'])) {
            return $this->redirect('/account', 'error', 'Current password is incorrect.');
        }
        $problem = Auth::passwordProblem((string) ($p['password'] ?? ''));
        if ($problem === null && ($p['password'] ?? '') !== ($p['password_confirm'] ?? '')) {
            $problem = 'New passwords do not match.';
        }
        if ($problem) {
            return $this->redirect('/account', 'error', $problem);
        }
        Database::update('users', ['password_hash' => password_hash((string) $p['password'], PASSWORD_DEFAULT), 'updated_at' => now_utc()], 'id = ?', [$u['id']]);
        Session::regenerate();
        Audit::log('account.password_change', 'user', (int) $u['id']);
        return $this->redirect('/account', 'success', 'Password changed.');
    }

    public function createToken(): Response
    {
        $name = mb_substr($this->req->str('name'), 0, 80) ?: 'API token';
        $token = 'ipk_' . random_token(32);
        $id = Database::insert('api_tokens', [
            'user_id' => Auth::id(),
            'name' => $name,
            'token_hash' => Crypto::tokenHash($token),
            'token_prefix' => substr($token, 0, 10),
            'created_at' => now_utc(),
        ]);
        Session::set('new_api_token', $token);
        Audit::log('api_token.create', 'api_token', $id, ['name' => $name]);
        return $this->redirect('/account', 'success', 'API token created. Copy it now — it will not be shown again.');
    }

    public function revokeToken(int $id): Response
    {
        Database::run('UPDATE api_tokens SET revoked_at = ? WHERE id = ? AND user_id = ?', [now_utc(), $id, Auth::id()]);
        Audit::log('api_token.revoke', 'api_token', $id);
        return $this->redirect('/account', 'success', 'Token revoked.');
    }
}
