<?php

declare(strict_types=1);

namespace InfraPilot\Core;

/** Authentication, account lockout and role-based access control. */
final class Auth
{
    public const ROLES = ['viewer' => 1, 'operator' => 2, 'admin' => 3];
    public const MAX_FAILED = 5;
    public const LOCK_MINUTES = 15;

    private static ?array $user = null;
    private static bool $loaded = false;

    /** Set the acting user directly (API token auth, CLI, tests). */
    public static function setUser(?array $user): void
    {
        self::$user = $user;
        self::$loaded = true;
    }

    public static function user(): ?array
    {
        if (!self::$loaded) {
            self::$loaded = true;
            $id = $_SESSION['user_id'] ?? null;
            if ($id) {
                $u = Database::one('SELECT id, name, email, role, active FROM users WHERE id = ?', [(int) $id]);
                self::$user = ($u && (int) $u['active'] === 1) ? $u : null;
            }
        }
        return self::$user;
    }

    public static function id(): ?int
    {
        return isset(self::user()['id']) ? (int) self::user()['id'] : null;
    }

    public static function check(): bool
    {
        return self::user() !== null;
    }

    public static function can(string $minRole): bool
    {
        $u = self::user();
        if ($u === null) {
            return false;
        }
        return (self::ROLES[$u['role']] ?? 0) >= (self::ROLES[$minRole] ?? 99);
    }

    /**
     * Attempt a login. Returns [user|null, reason].
     * Reasons: ok, invalid, locked, disabled.
     */
    public static function attempt(string $email, string $password): array
    {
        $email = strtolower(trim($email));
        $u = Database::one('SELECT * FROM users WHERE email = ?', [$email]);
        if ($u === null) {
            $unused = password_verify($password, '$2y$10$nLblki/VFnJhF0dWvLtZkOf9pKkqKp0sovkKa666JDcWdDekBT0Sy'); // timing equalisation
            unset($unused);
            return [null, 'invalid'];
        }
        if ($u['locked_until'] !== null && strtotime($u['locked_until'] . ' UTC') > time()) {
            return [null, 'locked'];
        }
        if (!password_verify($password, $u['password_hash'])) {
            $failed = (int) $u['failed_logins'] + 1;
            $lock = $failed >= self::MAX_FAILED ? gmdate('Y-m-d H:i:s', time() + self::LOCK_MINUTES * 60) : null;
            Database::update('users', ['failed_logins' => $lock ? 0 : $failed, 'locked_until' => $lock], 'id = ?', [$u['id']]);
            return [null, $lock ? 'locked' : 'invalid'];
        }
        if ((int) $u['active'] !== 1) {
            return [null, 'disabled'];
        }
        $data = ['failed_logins' => 0, 'locked_until' => null, 'last_login_at' => now_utc()];
        if (password_needs_rehash($u['password_hash'], PASSWORD_DEFAULT)) {
            $data['password_hash'] = password_hash($password, PASSWORD_DEFAULT);
        }
        Database::update('users', $data, 'id = ?', [$u['id']]);
        return [$u, 'ok'];
    }

    public static function login(array $user): void
    {
        Session::regenerate();
        $_SESSION['user_id'] = (int) $user['id'];
        unset($_SESSION['_csrf']);
        self::$loaded = false;
    }

    public static function logout(): void
    {
        Session::destroy();
        self::$user = null;
        self::$loaded = true;
    }

    public static function recordLogin(?int $userId, string $email, string $ip, string $ua, bool $ok, string $reason): void
    {
        Database::insert('login_history', [
            'user_id' => $userId,
            'email' => substr(strtolower($email), 0, 190),
            'ip_address' => $ip,
            'user_agent' => $ua,
            'success' => $ok ? 1 : 0,
            'reason' => $reason,
            'created_at' => now_utc(),
        ]);
    }

    /** Password policy: at least 10 characters, containing a letter and a digit. */
    public static function passwordProblem(string $password): ?string
    {
        if (strlen($password) < 10) {
            return 'Password must be at least 10 characters.';
        }
        if (!preg_match('/[A-Za-z]/', $password) || !preg_match('/\d/', $password)) {
            return 'Password must contain at least one letter and one number.';
        }
        return null;
    }

    public static function createUser(string $name, string $email, string $password, string $role): int
    {
        return Database::insert('users', [
            'name' => $name,
            'email' => strtolower(trim($email)),
            'password_hash' => password_hash($password, PASSWORD_DEFAULT),
            'role' => $role,
            'active' => 1,
            'created_at' => now_utc(),
            'updated_at' => now_utc(),
        ]);
    }
}
