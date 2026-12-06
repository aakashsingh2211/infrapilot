<?php

declare(strict_types=1);

namespace InfraPilot\Core;

/** Hardened session handling and flash messages. */
final class Session
{
    public const IDLE_TIMEOUT = 7200;

    public static function start(bool $secure): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }
        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        ini_set('session.cookie_httponly', '1');
        session_name('infrapilot_sid');
        session_set_cookie_params([
            'lifetime' => 0,
            'path' => url('/'),
            'secure' => $secure,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        session_start();

        $now = time();
        if (isset($_SESSION['_last']) && $now - (int) $_SESSION['_last'] > self::IDLE_TIMEOUT) {
            $_SESSION = [];
            session_regenerate_id(true);
            $_SESSION['_flash'][] = ['warning', 'Your session expired. Please sign in again.'];
        }
        $_SESSION['_last'] = $now;
    }

    public static function regenerate(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        return $_SESSION[$key] ?? $default;
    }

    public static function set(string $key, mixed $value): void
    {
        $_SESSION[$key] = $value;
    }

    public static function forget(string $key): void
    {
        unset($_SESSION[$key]);
    }

    public static function destroy(): void
    {
        $_SESSION = [];
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_destroy();
        }
    }

    public static function flash(string $type, string $message): void
    {
        $_SESSION['_flash'][] = [$type, $message];
    }

    /** @return list<array{0:string,1:string}> */
    public static function takeFlash(): array
    {
        $f = $_SESSION['_flash'] ?? [];
        unset($_SESSION['_flash']);
        return $f;
    }

    public static function setOld(array $input): void
    {
        unset($input['_token'], $input['password'], $input['password_confirm'], $input['current_password']);
        $_SESSION['_old'] = $input;
    }

    public static function takeOld(): array
    {
        $o = $_SESSION['_old'] ?? [];
        unset($_SESSION['_old']);
        return is_array($o) ? $o : [];
    }
}
