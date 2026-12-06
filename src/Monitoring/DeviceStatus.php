<?php

declare(strict_types=1);

namespace InfraPilot\Monitoring;

use InfraPilot\Core\Database;
use InfraPilot\Core\Settings;

/** Derives a device's overall status from its checks, agent and open alerts. */
final class DeviceStatus
{
    public static function compute(array $device, array $checks, ?array $agent, int $openWarnings, int $threshold, int $agentOfflineAfter): string
    {
        if ((int) $device['monitoring_enabled'] !== 1) {
            return 'paused';
        }
        $signals = [];
        $pingDown = false;
        foreach ($checks as $c) {
            if ((int) $c['enabled'] !== 1 || $c['last_checked_at'] === null) {
                continue;
            }
            $s = $c['last_status'];
            if ($s === 'down' && (int) $c['consecutive_failures'] < $threshold) {
                $s = 'warning'; // failing but not yet confirmed
            }
            if ($s === 'down' && $c['type'] === 'ping') {
                $pingDown = true;
            }
            if ($s !== 'unknown') {
                $signals[] = $s;
            }
        }
        if ($agent !== null && $agent['revoked_at'] === null) {
            if ($agent['last_heartbeat_at'] === null) {
                // Agent issued but never reported: not a signal yet.
            } elseif (time() - strtotime($agent['last_heartbeat_at'] . ' UTC') > max($agentOfflineAfter, 3 * (int) $agent['report_interval'])) {
                $signals[] = 'down';
            } else {
                $signals[] = 'up';
            }
        }
        if ($signals === []) {
            return 'unknown';
        }
        if ($pingDown || !in_array('up', $signals, true) && !in_array('warning', $signals, true)) {
            return 'down';
        }
        if (in_array('down', $signals, true) || in_array('warning', $signals, true) || $openWarnings > 0) {
            return 'warning';
        }
        return 'up';
    }

    public static function recompute(int $deviceId): string
    {
        $device = Database::one('SELECT * FROM devices WHERE id = ?', [$deviceId]);
        if ($device === null) {
            return 'unknown';
        }
        $checks = Database::all('SELECT * FROM checks WHERE device_id = ?', [$deviceId]);
        $agent = Database::one('SELECT * FROM agents WHERE device_id = ? AND revoked_at IS NULL ORDER BY id DESC LIMIT 1', [$deviceId]);
        $openAlerts = (int) Database::value("SELECT COUNT(*) FROM alerts WHERE device_id = ? AND status <> 'resolved'", [$deviceId]);
        $status = self::compute($device, $checks, $agent, $openAlerts, max(1, Settings::int('failure_threshold')), Settings::int('agent_offline_after'));
        if ($status !== $device['status']) {
            Database::update('devices', ['status' => $status, 'status_changed_at' => now_utc()], 'id = ?', [$deviceId]);
        }
        return $status;
    }
}
