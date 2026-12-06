<?php

declare(strict_types=1);

namespace InfraPilot\Controllers;

use InfraPilot\Core\Audit;
use InfraPilot\Core\Auth;
use InfraPilot\Core\Database;
use InfraPilot\Core\Response;
use InfraPilot\Core\Validator;

final class UserController extends Controller
{
    public const ROLE_LABELS = ['admin' => 'Administrator', 'operator' => 'IT Operator', 'viewer' => 'Read-only'];

    public function index(): Response
    {
        $users = Database::all('SELECT id, name, email, role, active, last_login_at, locked_until, created_at FROM users ORDER BY name');
        return $this->view('users/index', ['title' => 'Users & access', 'users' => $users]);
    }

    public function create(): Response
    {
        return $this->view('users/form', ['title' => 'Add user', 'editUser' => null]);
    }

    public function store(): Response
    {
        $errors = $this->validate(null);
        if ($errors) {
            return $this->back('/users/create', $errors);
        }
        $p = $this->req->post;
        $id = Auth::createUser(trim($p['name']), trim($p['email']), (string) $p['password'], $p['role']);
        Audit::log('user.create', 'user', $id, ['email' => $p['email'], 'role' => $p['role']]);
        return $this->redirect('/users', 'success', 'User created.');
    }

    public function edit(int $id): Response
    {
        $u = Database::one('SELECT id, name, email, role, active FROM users WHERE id = ?', [$id]) ?? $this->notFound();
        return $this->view('users/form', ['title' => 'Edit user', 'editUser' => $u]);
    }

    public function update(int $id): Response
    {
        $u = Database::one('SELECT * FROM users WHERE id = ?', [$id]) ?? $this->notFound();
        $errors = $this->validate($id);
        if ($errors) {
            return $this->back("/users/$id/edit", $errors);
        }
        $p = $this->req->post;
        $active = ($p['active'] ?? '0') === '1' ? 1 : 0;
        if ($id === Auth::id() && ($p['role'] !== 'admin' || $active === 0)) {
            return $this->redirect("/users/$id/edit", 'error', 'You cannot demote or disable your own account.');
        }
        if ($u['role'] === 'admin' && ($p['role'] !== 'admin' || $active === 0) && $this->adminCount() <= 1) {
            return $this->redirect("/users/$id/edit", 'error', 'At least one active administrator is required.');
        }
        $data = ['name' => trim($p['name']), 'email' => strtolower(trim($p['email'])), 'role' => $p['role'], 'active' => $active, 'updated_at' => now_utc()];
        if (($p['password'] ?? '') !== '') {
            $data['password_hash'] = password_hash((string) $p['password'], PASSWORD_DEFAULT);
            $data['failed_logins'] = 0;
            $data['locked_until'] = null;
        }
        if (($p['unlock'] ?? '') === '1') {
            $data['failed_logins'] = 0;
            $data['locked_until'] = null;
        }
        Database::update('users', $data, 'id = ?', [$id]);
        Audit::log('user.update', 'user', $id, ['role' => $data['role'], 'active' => $active, 'password_changed' => isset($data['password_hash'])]);
        return $this->redirect('/users', 'success', 'User updated.');
    }

    public function destroy(int $id): Response
    {
        $u = Database::one('SELECT * FROM users WHERE id = ?', [$id]) ?? $this->notFound();
        if ($id === Auth::id()) {
            return $this->redirect('/users', 'error', 'You cannot delete your own account.');
        }
        if ($u['role'] === 'admin' && $this->adminCount() <= 1) {
            return $this->redirect('/users', 'error', 'At least one active administrator is required.');
        }
        Database::run('DELETE FROM users WHERE id = ?', [$id]);
        Audit::log('user.delete', 'user', $id, ['email' => $u['email']]);
        return $this->redirect('/users', 'success', 'User deleted.');
    }

    public function audit(): Response
    {
        $q = $this->req->str('q');
        $params = [];
        $where = '';
        if ($q !== '') {
            $where = ' WHERE action LIKE ? OR user_name LIKE ? OR details LIKE ?';
            $like = '%' . addcslashes($q, '%_\\') . '%';
            $params = [$like, $like, $like];
        }
        $logs = Database::all("SELECT * FROM audit_logs$where ORDER BY id DESC LIMIT 300", $params);
        return $this->view('users/audit', ['title' => 'Audit log', 'logs' => $logs, 'q' => $q]);
    }

    public function logins(): Response
    {
        $rows = Database::all('SELECT l.*, u.name FROM login_history l LEFT JOIN users u ON u.id = l.user_id ORDER BY l.id DESC LIMIT 300');
        return $this->view('users/logins', ['title' => 'Login history', 'rows' => $rows]);
    }

    private function adminCount(): int
    {
        return (int) Database::value("SELECT COUNT(*) FROM users WHERE role = 'admin' AND active = 1");
    }

    private function validate(?int $id): array
    {
        $v = new Validator($this->req->post);
        $v->required('name', 'Name')->max('name', 120, 'Name')->required('email', 'Email')->email('email', 'Email')
          ->in('role', array_keys(self::ROLE_LABELS), 'Role');
        $errors = $v->errors;
        $email = strtolower(trim((string) ($this->req->post['email'] ?? '')));
        $dupe = Database::value('SELECT id FROM users WHERE email = ? AND id <> ?', [$email, $id ?? 0]);
        if ($dupe) {
            $errors['email'] = 'A user with this email already exists.';
        }
        $pw = (string) ($this->req->post['password'] ?? '');
        if ($id === null || $pw !== '') {
            $problem = Auth::passwordProblem($pw);
            if ($problem) {
                $errors['password'] = $problem;
            }
        }
        return $errors;
    }
}
