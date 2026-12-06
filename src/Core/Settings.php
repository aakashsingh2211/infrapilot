<?php

declare(strict_types=1);

namespace InfraPilot\Core;

/** Key/value application settings stored in the database, with defaults. */
final class Settings
{
    public const DEFAULTS = [
        'org_name' => 'My Organisation',
        'timezone' => 'UTC',
        'default_check_interval' => '60',
        'failure_threshold' => '2',
        'agent_offline_after' => '300',
        'cpu_warning' => '80',
        'cpu_critical' => '95',
        'mem_warning' => '85',
        'mem_critical' => '95',
        'disk_warning' => '80',
        'disk_critical' => '90',
        'http_slow_ms' => '2000',
        'retention_days' => '30',
        'alert_retention_days' => '180',
        'smtp_host' => '',
        'smtp_port' => '587',
        'smtp_encryption' => 'tls',
        'smtp_username' => '',
        'smtp_password' => '',
        'smtp_from_email' => '',
        'smtp_from_name' => 'InfraPilot',
        'telegram_bot_token' => '',
        'api_enabled' => '1',
        'api_rate_limit' => '120',
        'backup_dir' => '',
        'backup_keep' => '7',
        'email_subject_template' => '[InfraPilot] [{severity}] {title}',
        'email_body_template' => "{event}: {title}\n\nDevice: {device}\nSeverity: {severity}\nTime: {time}\n\n{message}\n\n— InfraPilot ({org})",
        'daily_report_recipients' => '',
    ];

    /** Settings whose values are secrets and must never be echoed back to the browser. */
    public const SECRETS = ['smtp_password', 'telegram_bot_token'];

    /** @var array<string,string>|null */
    private static ?array $cache = null;

    public static function all(): array
    {
        if (self::$cache === null) {
            self::$cache = self::DEFAULTS;
            try {
                foreach (Database::all('SELECT name, value FROM settings') as $row) {
                    self::$cache[$row['name']] = (string) $row['value'];
                }
            } catch (\Throwable) {
                // Database not ready (e.g. during installation) — defaults only.
            }
        }
        return self::$cache;
    }

    public static function get(string $name, ?string $default = null): ?string
    {
        $value = self::all()[$name] ?? $default;
        if ($value !== null && in_array($name, self::SECRETS, true)) {
            return Crypto::decrypt($value);
        }
        return $value;
    }

    public static function int(string $name): int
    {
        return (int) (self::get($name) ?? 0);
    }

    public static function set(string $name, string $value): void
    {
        if (in_array($name, self::SECRETS, true)) {
            $value = Crypto::encrypt($value);
        }
        Database::run(
            'INSERT INTO settings (name, value, updated_at) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE value = VALUES(value), updated_at = VALUES(updated_at)',
            [$name, $value, now_utc()]
        );
        self::$cache = null;
    }

    public static function flush(): void
    {
        self::$cache = null;
    }
}
