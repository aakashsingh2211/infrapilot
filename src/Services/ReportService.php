<?php

declare(strict_types=1);

namespace InfraPilot\Services;

use InfraPilot\Core\Database;

/** Report queries. All ranges are UTC "Y-m-d H:i:s" strings. */
final class ReportService
{
    public const TYPES = [
        'daily' => 'Daily infrastructure summary',
        'availability' => 'Weekly availability report',
        'uptime' => 'Device uptime report',
        'incidents' => 'Critical incident report',
        'disks' => 'Disk utilisation report',
    ];

    /** Availability per device: share of check samples that were up/warning. */
    public static function deviceAvailability(string $from, string $to): array
    {
        return Database::all(
            "SELECT * FROM (SELECT d.id, d.name, d.ip_address, d.device_type, d.location, d.status,
                    COUNT(r.id) AS samples,
                    SUM(r.status IN ('up','warning')) AS ok_samples,
                    ROUND(100 * SUM(r.status IN ('up','warning')) / NULLIF(COUNT(r.id),0), 3) AS availability,
                    ROUND(AVG(r.response_ms), 1) AS avg_ms
             FROM devices d
             LEFT JOIN checks c ON c.device_id = d.id
             LEFT JOIN check_results r ON r.check_id = c.id AND r.created_at BETWEEN ? AND ? AND r.status <> 'unknown'
             GROUP BY d.id, d.name, d.ip_address, d.device_type, d.location, d.status) x
             ORDER BY x.availability IS NULL, x.availability ASC, x.name",
            [$from, $to]
        );
    }

    /** Availability per check. */
    public static function checkAvailability(string $from, string $to): array
    {
        return Database::all(
            "SELECT * FROM (SELECT c.id, c.type, c.target, c.port, d.name AS device_name,
                    COUNT(r.id) AS samples,
                    ROUND(100 * SUM(r.status IN ('up','warning')) / NULLIF(COUNT(r.id),0), 3) AS availability,
                    ROUND(AVG(r.response_ms), 1) AS avg_ms,
                    MAX(r.response_ms) AS max_ms
             FROM checks c JOIN devices d ON d.id = c.device_id
             LEFT JOIN check_results r ON r.check_id = c.id AND r.created_at BETWEEN ? AND ? AND r.status <> 'unknown'
             GROUP BY c.id, c.type, c.target, c.port, d.name) x
             ORDER BY x.availability IS NULL, x.availability ASC",
            [$from, $to]
        );
    }

    public static function incidents(string $from, string $to, ?string $severity = 'critical'): array
    {
        $sql = 'SELECT a.*, d.name AS device_name, u.name AS ack_name,
                       TIMESTAMPDIFF(SECOND, a.created_at, COALESCE(a.resolved_at, UTC_TIMESTAMP())) AS duration_s
                FROM alerts a LEFT JOIN devices d ON d.id = a.device_id LEFT JOIN users u ON u.id = a.acknowledged_by
                WHERE a.created_at BETWEEN ? AND ?';
        $params = [$from, $to];
        if ($severity !== null) {
            $sql .= ' AND a.severity = ?';
            $params[] = $severity;
        }
        return Database::all($sql . ' ORDER BY a.created_at DESC LIMIT 1000', $params);
    }

    public static function disks(): array
    {
        return Database::all(
            'SELECT d.name AS device_name, d.id AS device_id, k.mount, k.total_gb, k.used_gb, k.used_percent, k.source, k.updated_at
             FROM device_disks k JOIN devices d ON d.id = k.device_id ORDER BY k.used_percent DESC'
        );
    }

    public static function summary(string $from, string $to): array
    {
        $counts = Database::one(
            "SELECT COUNT(*) AS total, SUM(status='up') AS up, SUM(status='down') AS down,
                    SUM(status='warning') AS warning, SUM(status IN ('unknown','paused')) AS other FROM devices"
        ) ?? [];
        $avail = Database::value(
            "SELECT ROUND(100 * SUM(status IN ('up','warning')) / NULLIF(COUNT(*),0), 3) FROM check_results WHERE created_at BETWEEN ? AND ? AND status <> 'unknown'",
            [$from, $to]
        );
        $alerts = Database::one(
            "SELECT COUNT(*) AS opened, SUM(severity='critical') AS critical, SUM(status='resolved') AS resolved FROM alerts WHERE created_at BETWEEN ? AND ?",
            [$from, $to]
        ) ?? [];
        return [
            'devices' => array_map('intval', $counts),
            'availability' => $avail !== null ? (float) $avail : null,
            'alerts' => array_map('intval', $alerts),
            'open_alerts' => (int) Database::value("SELECT COUNT(*) FROM alerts WHERE status <> 'resolved'"),
            'worst' => array_slice(array_filter(self::deviceAvailability($from, $to), static fn ($r) => $r['availability'] !== null && (float) $r['availability'] < 100), 0, 5),
            'incidents' => array_slice(self::incidents($from, $to), 0, 10),
            'disks' => array_values(array_filter(self::disks(), static fn ($d) => (float) $d['used_percent'] >= 80)),
        ];
    }

    /** Plain-text daily summary, used for the emailed report. */
    public static function dailyText(string $org): string
    {
        $to = now_utc();
        $from = gmdate('Y-m-d H:i:s', time() - 86400);
        $s = self::summary($from, $to);
        $lines = [
            "InfraPilot daily summary — $org",
            'Period: last 24 hours (to ' . fmt_time($to, 'Y-m-d H:i T') . ')',
            '',
            sprintf('Devices: %d total · %d online · %d offline · %d warning', $s['devices']['total'] ?? 0, $s['devices']['up'] ?? 0, $s['devices']['down'] ?? 0, $s['devices']['warning'] ?? 0),
            'Availability: ' . ($s['availability'] !== null ? number_format($s['availability'], 2) . '%' : 'no data'),
            sprintf('Alerts: %d opened (%d critical), %d currently open', $s['alerts']['opened'] ?? 0, $s['alerts']['critical'] ?? 0, $s['open_alerts']),
            '',
        ];
        if ($s['worst']) {
            $lines[] = 'Lowest availability:';
            foreach ($s['worst'] as $w) {
                $lines[] = sprintf('  - %s: %.2f%%', $w['name'], $w['availability']);
            }
            $lines[] = '';
        }
        if ($s['incidents']) {
            $lines[] = 'Critical incidents:';
            foreach ($s['incidents'] as $i) {
                $lines[] = '  - ' . fmt_time($i['created_at']) . ' ' . $i['title'] . ' [' . $i['status'] . ']';
            }
            $lines[] = '';
        }
        if ($s['disks']) {
            $lines[] = 'Disks above 80%:';
            foreach ($s['disks'] as $d) {
                $lines[] = sprintf('  - %s %s: %.1f%%', $d['device_name'], $d['mount'], $d['used_percent']);
            }
        }
        return implode("\n", $lines) . "\n";
    }
}
