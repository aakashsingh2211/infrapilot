<?php

declare(strict_types=1);

namespace InfraPilot\Monitoring;

use InfraPilot\Alerts\AlertEngine;
use InfraPilot\Core\Database;
use InfraPilot\Core\Settings;

/** Threshold evaluation shared by agents (CPU/RAM/disk) and SNMP storage. */
final class Thresholds
{
    /** Returns 'critical', 'warning' or null. */
    public static function level(float $value, string $metric): ?string
    {
        $crit = (float) Settings::get($metric . '_critical', '95');
        $warn = (float) Settings::get($metric . '_warning', '80');
        if ($value >= $crit) {
            return 'critical';
        }
        if ($value >= $warn) {
            return 'warning';
        }
        return null;
    }

    public static function evaluateMetric(AlertEngine $alerts, int $deviceId, string $deviceName, string $metric, ?float $value): void
    {
        if ($value === null) {
            return;
        }
        $key = "$metric:$deviceId";
        $level = self::level($value, $metric);
        if ($level === null) {
            $alerts->resolve($key, sprintf('%s back to %.1f%%', strtoupper($metric), $value));
            return;
        }
        $label = $metric === 'cpu' ? 'CPU' : 'Memory';
        $alerts->raise(
            $key,
            $deviceId,
            null,
            $metric === 'cpu' ? 'high_cpu' : 'high_memory',
            $level,
            "High $label utilisation on $deviceName",
            sprintf('%s utilisation is %.1f%% (warning %s%%, critical %s%%)', $label, $value, Settings::get($metric . '_warning'), Settings::get($metric . '_critical'))
        );
    }

    /** @param list<array{mount:string,used_percent:float,total_gb:float,used_gb:float}> $disks */
    public static function evaluateDisks(AlertEngine $alerts, int $deviceId, string $deviceName, array $disks): void
    {
        foreach ($disks as $d) {
            $key = 'disk:' . $deviceId . ':' . substr(md5((string) $d['mount']), 0, 12);
            $level = self::level((float) $d['used_percent'], 'disk');
            if ($level === null) {
                $alerts->resolve($key, sprintf('%s at %.1f%%', $d['mount'], $d['used_percent']));
                continue;
            }
            $free = max(0, (float) $d['total_gb'] - (float) $d['used_gb']);
            $alerts->raise(
                $key,
                $deviceId,
                null,
                'low_disk',
                $level,
                "Low disk space on $deviceName ({$d['mount']})",
                sprintf('%s is %.1f%% full — %.1f GB free of %.1f GB', $d['mount'], $d['used_percent'], $free, $d['total_gb'])
            );
        }
    }

    /** Replace the stored disk snapshot for a device/source. */
    public static function storeDisks(int $deviceId, array $disks, string $source): void
    {
        $now = now_utc();
        $mounts = [];
        foreach ($disks as $d) {
            $mounts[] = (string) $d['mount'];
            Database::run(
                'INSERT INTO device_disks (device_id, mount, total_gb, used_gb, used_percent, source, updated_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE total_gb = VALUES(total_gb), used_gb = VALUES(used_gb), used_percent = VALUES(used_percent), source = VALUES(source), updated_at = VALUES(updated_at)',
                [$deviceId, $d['mount'], $d['total_gb'], $d['used_gb'], $d['used_percent'], $source, $now]
            );
        }
        if ($mounts !== []) {
            $in = implode(',', array_fill(0, count($mounts), '?'));
            Database::run("DELETE FROM device_disks WHERE device_id = ? AND source = ? AND mount NOT IN ($in)", [$deviceId, $source, ...$mounts]);
        }
    }
}
