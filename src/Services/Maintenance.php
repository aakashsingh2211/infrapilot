<?php

declare(strict_types=1);

namespace InfraPilot\Services;

use InfraPilot\Alerts\AlertEngine;
use InfraPilot\Core\Database;
use InfraPilot\Core\RateLimiter;
use InfraPilot\Core\Settings;
use InfraPilot\Monitoring\DeviceStatus;

/** Periodic housekeeping run by bin/monitor.php after checks. */
final class Maintenance
{
    public function __construct(private AlertEngine $alerts)
    {
    }

    /** Raise "agent disconnected" alerts for agents that stopped reporting. */
    public function staleAgents(): int
    {
        $after = max(60, Settings::int('agent_offline_after'));
        $rows = Database::all(
            'SELECT a.*, d.name AS device_name, d.monitoring_enabled FROM agents a JOIN devices d ON d.id = a.device_id
             WHERE a.revoked_at IS NULL AND a.last_heartbeat_at IS NOT NULL'
        );
        $n = 0;
        foreach ($rows as $a) {
            if ((int) $a['monitoring_enabled'] !== 1) {
                continue;
            }
            $limit = max($after, 3 * (int) $a['report_interval']);
            $age = time() - strtotime($a['last_heartbeat_at'] . ' UTC');
            if ($age > $limit) {
                $this->alerts->raise('agent:' . $a['device_id'], (int) $a['device_id'], null, 'agent_disconnected', 'critical',
                    "Agent disconnected on {$a['device_name']}", 'No report received for ' . format_duration($age) . '. Last seen ' . $a['last_heartbeat_at'] . ' UTC.');
                $n++;
            }
            DeviceStatus::recompute((int) $a['device_id']);
        }
        return $n;
    }

    public function overdueBackups(): int
    {
        $rows = Database::all('SELECT b.*, d.name AS device_name FROM backup_jobs b JOIN devices d ON d.id = b.device_id WHERE b.last_run_at IS NOT NULL');
        $n = 0;
        foreach ($rows as $b) {
            $limit = ((int) $b['expected_every_hours'] + 1) * 3600;
            if (time() - strtotime($b['last_run_at'] . ' UTC') > $limit) {
                $this->alerts->raise('backup_overdue:' . $b['id'], (int) $b['device_id'], null, 'backup_overdue', 'warning',
                    "Backup \"{$b['name']}\" overdue on {$b['device_name']}",
                    "Expected every {$b['expected_every_hours']}h; last run {$b['last_run_at']} UTC.");
                $n++;
            }
        }
        return $n;
    }

    /** Delete history older than the retention windows. At most once per hour. */
    public function purge(bool $force = false): array
    {
        $last = (int) (Settings::get('last_purge_at') ?? 0);
        if (!$force && time() - $last < 3600) {
            return [];
        }
        $days = max(1, Settings::int('retention_days'));
        $alertDays = max(7, Settings::int('alert_retention_days'));
        $cut = gmdate('Y-m-d H:i:s', time() - $days * 86400);
        $alertCut = gmdate('Y-m-d H:i:s', time() - $alertDays * 86400);
        $out = [
            'check_results' => Database::run('DELETE FROM check_results WHERE created_at < ?', [$cut])->rowCount(),
            'metrics' => Database::run('DELETE FROM metrics WHERE created_at < ?', [$cut])->rowCount(),
            'notification_log' => Database::run('DELETE FROM notification_log WHERE created_at < ?', [$alertCut])->rowCount(),
            'alerts' => Database::run("DELETE FROM alerts WHERE status = 'resolved' AND resolved_at < ?", [$alertCut])->rowCount(),
            'login_history' => Database::run('DELETE FROM login_history WHERE created_at < ?', [$alertCut])->rowCount(),
            'password_resets' => Database::run('DELETE FROM password_resets WHERE expires_at < ?', [now_utc()])->rowCount(),
        ];
        RateLimiter::purge();
        Settings::set('last_purge_at', (string) time());
        return $out;
    }
}
