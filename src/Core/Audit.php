<?php

declare(strict_types=1);

namespace InfraPilot\Core;

/** Append-only audit trail of administrative actions. */
final class Audit
{
    public static ?string $ip = null;

    public static function log(string $action, ?string $entity = null, ?int $entityId = null, array $details = []): void
    {
        $user = Auth::user();
        foreach ($details as $k => $_) {
            if (preg_match('/pass|token|secret/i', (string) $k)) {
                $details[$k] = '[redacted]';
            }
        }
        try {
            Database::insert('audit_logs', [
                'user_id' => $user['id'] ?? null,
                'user_name' => $user['name'] ?? (PHP_SAPI === 'cli' ? 'cli' : 'system'),
                'action' => $action,
                'entity' => $entity,
                'entity_id' => $entityId,
                'details' => $details ? json_encode($details, JSON_UNESCAPED_SLASHES) : null,
                'ip_address' => self::$ip,
                'created_at' => now_utc(),
            ]);
        } catch (\Throwable $e) {
            error_log('Audit log failure: ' . $e->getMessage());
        }
    }
}
