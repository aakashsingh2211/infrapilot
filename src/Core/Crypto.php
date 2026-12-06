<?php

declare(strict_types=1);

namespace InfraPilot\Core;

/**
 * Symmetric encryption for secrets stored in the database (SMTP password,
 * Telegram bot token). Uses AES-256-GCM keyed from APP_KEY in .env.
 */
final class Crypto
{
    private const PREFIX = 'enc:v1:';

    private static function key(): string
    {
        $key = Config::get('APP_KEY');
        if ($key === null || strlen($key) < 32) {
            throw new \RuntimeException('APP_KEY is missing or too short. Run the installer or bin/install.php.');
        }
        return hash('sha256', $key, true);
    }

    public static function encrypt(string $plain): string
    {
        if ($plain === '') {
            return '';
        }
        $iv = random_bytes(12);
        $tag = '';
        $cipher = openssl_encrypt($plain, 'aes-256-gcm', self::key(), OPENSSL_RAW_DATA, $iv, $tag);
        if ($cipher === false) {
            throw new \RuntimeException('Encryption failed');
        }
        return self::PREFIX . base64_encode($iv . $tag . $cipher);
    }

    public static function decrypt(string $value): string
    {
        if (!str_starts_with($value, self::PREFIX)) {
            return $value; // legacy/plain value
        }
        $raw = base64_decode(substr($value, strlen(self::PREFIX)), true);
        if ($raw === false || strlen($raw) < 29) {
            return '';
        }
        $plain = openssl_decrypt(substr($raw, 28), 'aes-256-gcm', self::key(), OPENSSL_RAW_DATA, substr($raw, 0, 12), substr($raw, 12, 16));
        return $plain === false ? '' : $plain;
    }

    /** SHA-256 hash used to store API/agent tokens (high-entropy, so no slow hash needed). */
    public static function tokenHash(string $token): string
    {
        return hash('sha256', $token);
    }
}
