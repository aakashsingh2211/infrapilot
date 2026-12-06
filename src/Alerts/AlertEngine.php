<?php

declare(strict_types=1);

namespace InfraPilot\Alerts;

use InfraPilot\Core\Database;
use InfraPilot\Notify\Notifier;

/**
 * Raises, de-duplicates, resolves and escalates alerts. Each alert condition
 * has a stable "dedupe key" (e.g. "check:12", "cpu:4", "disk:4:/var") so a
 * persisting problem stays one alert instead of flooding operators.
 */
final class AlertEngine
{
    public const SEVERITY_RANK = ['info' => 1, 'warning' => 2, 'critical' => 3];

    public function __construct(private ?Notifier $notifier = null)
    {
        $this->notifier ??= new Notifier();
    }

    public function active(string $key): ?array
    {
        return Database::one("SELECT * FROM alerts WHERE dedupe_key = ? AND status <> 'resolved' ORDER BY id DESC LIMIT 1", [$key]);
    }

    /** Raise (or update) an alert. Returns the alert id. */
    public function raise(string $key, ?int $deviceId, ?int $checkId, string $type, string $severity, string $title, string $message): int
    {
        $existing = $this->active($key);
        $now = now_utc();
        if ($existing !== null) {
            $upgraded = self::SEVERITY_RANK[$severity] > self::SEVERITY_RANK[$existing['severity']];
            Database::update('alerts', [
                'severity' => $severity,
                'title' => $title,
                'message' => $message,
                'updated_at' => $now,
            ], 'id = ?', [$existing['id']]);
            if ($upgraded) {
                $this->notifier->dispatch($this->load((int) $existing['id']), 'escalated');
            }
            return (int) $existing['id'];
        }
        $id = Database::insert('alerts', [
            'device_id' => $deviceId,
            'check_id' => $checkId,
            'dedupe_key' => $key,
            'type' => $type,
            'severity' => $severity,
            'title' => substr($title, 0, 190),
            'message' => $message,
            'status' => 'open',
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $this->notifier->dispatch($this->load($id), 'triggered');
        return $id;
    }

    /** Resolve the active alert for a key, if any. */
    public function resolve(string $key, string $note = 'Condition cleared'): bool
    {
        $existing = $this->active($key);
        if ($existing === null) {
            return false;
        }
        Database::update('alerts', [
            'status' => 'resolved',
            'resolved_at' => now_utc(),
            'message' => trim(($existing['message'] ?? '') . "\nResolved: " . $note),
            'updated_at' => now_utc(),
        ], 'id = ?', [$existing['id']]);
        $this->notifier->dispatch($this->load((int) $existing['id']), 'resolved');
        return true;
    }

    public function acknowledge(int $alertId, int $userId): bool
    {
        return Database::update('alerts', [
            'status' => 'acknowledged',
            'acknowledged_by' => $userId,
            'acknowledged_at' => now_utc(),
            'updated_at' => now_utc(),
        ], "id = ? AND status = 'open'", [$alertId]) > 0;
    }

    public function manualResolve(int $alertId): bool
    {
        return Database::update('alerts', [
            'status' => 'resolved',
            'resolved_at' => now_utc(),
            'updated_at' => now_utc(),
        ], "id = ? AND status <> 'resolved'", [$alertId]) > 0;
    }

    /** Notify escalation recipients for alerts still un-acknowledged after the rule's delay. */
    public function escalate(): int
    {
        $count = 0;
        $rules = Database::all('SELECT * FROM notification_rules WHERE enabled = 1 AND escalate_after_minutes IS NOT NULL AND escalate_after_minutes > 0');
        foreach ($rules as $rule) {
            $cutoff = gmdate('Y-m-d H:i:s', time() - (int) $rule['escalate_after_minutes'] * 60);
            $alerts = Database::all(
                "SELECT a.*, d.name AS device_name FROM alerts a LEFT JOIN devices d ON d.id = a.device_id
                 WHERE a.status = 'open' AND a.escalated_at IS NULL AND a.created_at <= ?",
                [$cutoff]
            );
            foreach ($alerts as $a) {
                if (self::SEVERITY_RANK[$a['severity']] < self::SEVERITY_RANK[$rule['min_severity']]) {
                    continue;
                }
                $this->notifier->sendForRule($rule, $a, 'escalated', true);
                Database::update('alerts', ['escalated_at' => now_utc()], 'id = ?', [$a['id']]);
                $count++;
            }
        }
        return $count;
    }

    private function load(int $id): array
    {
        return Database::one('SELECT a.*, d.name AS device_name FROM alerts a LEFT JOIN devices d ON d.id = a.device_id WHERE a.id = ?', [$id]) ?? [];
    }
}
