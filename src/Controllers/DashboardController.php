<?php

declare(strict_types=1);

namespace InfraPilot\Controllers;

use InfraPilot\Core\Database;
use InfraPilot\Core\Response;

final class DashboardController extends Controller
{
    public function index(): Response
    {
        return $this->view('dashboard', ['title' => 'Dashboard'] + self::stats());
    }

    /** JSON used for live refresh of the dashboard. */
    public function data(): Response
    {
        return Response::json(self::stats());
    }

    public static function stats(): array
    {
        $counts = Database::one(
            "SELECT COUNT(*) AS total, COALESCE(SUM(status='up'),0) AS up, COALESCE(SUM(status='down'),0) AS down,
                    COALESCE(SUM(status='warning'),0) AS warning, COALESCE(SUM(status IN ('unknown','paused')),0) AS other FROM devices"
        ) ?? [];
        $counts = array_map('intval', $counts);
        $since24 = gmdate('Y-m-d H:i:s', time() - 86400);

        $availability = Database::value(
            "SELECT ROUND(100 * SUM(status IN ('up','warning')) / NULLIF(COUNT(*),0), 2) FROM check_results WHERE created_at >= ? AND status <> 'unknown'",
            [$since24]
        );
        $netAvailability = Database::value(
            "SELECT ROUND(100 * SUM(r.status IN ('up','warning')) / NULLIF(COUNT(*),0), 2)
             FROM check_results r JOIN checks c ON c.id = r.check_id
             WHERE r.created_at >= ? AND r.status <> 'unknown' AND c.type IN ('ping','tcp','dns')",
            [$since24]
        );
        $alertCounts = array_map('intval', Database::one(
            "SELECT COALESCE(SUM(severity='critical'),0) AS critical, COALESCE(SUM(severity='warning'),0) AS warning, COUNT(*) AS total
             FROM alerts WHERE status <> 'resolved'"
        ) ?? []);

        // Latest CPU/RAM per agent device (avg across fleet + top consumers)
        $latest = Database::all(
            'SELECT m.device_id, d.name, m.cpu_percent, m.mem_percent FROM metrics m
             JOIN (SELECT device_id, MAX(id) AS id FROM metrics WHERE created_at >= ? GROUP BY device_id) x ON x.id = m.id
             JOIN devices d ON d.id = m.device_id ORDER BY m.cpu_percent DESC',
            [gmdate('Y-m-d H:i:s', time() - 1800)]
        );
        $avg = static fn (string $k) => $latest ? round(array_sum(array_map(static fn ($r) => (float) $r[$k], $latest)) / count($latest), 1) : null;

        $disk = Database::one('SELECT ROUND(100 * SUM(used_gb) / NULLIF(SUM(total_gb),0), 1) AS pct, ROUND(SUM(total_gb),0) AS total, ROUND(SUM(used_gb),0) AS used FROM device_disks') ?? [];
        $fullDisks = Database::all('SELECT k.*, d.name AS device_name FROM device_disks k JOIN devices d ON d.id = k.device_id ORDER BY k.used_percent DESC LIMIT 5');

        // Hourly availability & response time for last 24h
        $hourly = Database::all(
            "SELECT DATE_FORMAT(created_at, '%Y-%m-%d %H:00:00') AS hour,
                    ROUND(100 * SUM(status IN ('up','warning')) / COUNT(*), 2) AS availability,
                    ROUND(AVG(response_ms), 1) AS avg_ms
             FROM check_results WHERE created_at >= ? AND status <> 'unknown' GROUP BY hour ORDER BY hour",
            [$since24]
        );
        $incidents = Database::all(
            'SELECT a.id, a.title, a.severity, a.status, a.created_at, a.device_id, d.name AS device_name
             FROM alerts a LEFT JOIN devices d ON d.id = a.device_id ORDER BY a.created_at DESC LIMIT 8'
        );
        $problemDevices = Database::all(
            "SELECT id, name, ip_address, status, status_changed_at, device_type FROM devices WHERE status IN ('down','warning')
             ORDER BY status = 'down' DESC, status_changed_at DESC LIMIT 8"
        );
        $checkCount = (int) Database::value('SELECT COUNT(*) FROM checks WHERE enabled = 1');

        return [
            'counts' => $counts,
            'availability' => $availability !== null ? (float) $availability : null,
            'net_availability' => $netAvailability !== null ? (float) $netAvailability : null,
            'alerts' => $alertCounts,
            'cpu_avg' => $avg('cpu_percent'),
            'mem_avg' => $avg('mem_percent'),
            'top_cpu' => array_slice($latest, 0, 5),
            'disk' => $disk,
            'full_disks' => $fullDisks,
            'hourly' => $hourly,
            'incidents' => $incidents,
            'problems' => $problemDevices,
            'check_count' => $checkCount,
        ];
    }
}
