<?php

declare(strict_types=1);

/**
 * Load SYNTHETIC demo data (for evaluation, screenshots and development).
 *   php bin/seed-demo.php [--days=7] [--force]
 *
 * - Every name, IP and domain is fictional. IPs come from the documentation
 *   ranges reserved by RFC 5737 (192.0.2.0/24, 198.51.100.0/24, 203.0.113.0/24)
 *   and domains use example.com / example.net (RFC 2606).
 * - Historical results are simulated; checks on these demo devices are
 *   scheduled far in the future so the real engine never probes those ranges.
 * - Three "live" devices (this server, its database and localhost) ARE
 *   monitored for real so you can watch the engine work.
 * Never run this on a production installation.
 */
require __DIR__ . '/_cli.php';
cli_require_installed();

use InfraPilot\Core\Auth;
use InfraPilot\Core\Config;
use InfraPilot\Core\Database;
use InfraPilot\Core\Settings;

$a = cli_args($_SERVER['argv'] ?? []);
$days = max(1, min(30, (int) ($a['days'] ?? 7)));
if ((int) Database::value('SELECT COUNT(*) FROM devices') > 0 && !isset($a['force'])) {
    fwrite(STDERR, "Devices already exist. Re-run with --force to add demo data anyway.\n");
    exit(1);
}
mt_srand(20261206);
$now = time();
$far = gmdate('Y-m-d H:i:s', $now + 10 * 365 * 86400);
$ts = static fn (int $t) => gmdate('Y-m-d H:i:s', $t);

Settings::set('org_name', Settings::get('org_name') === 'My Organisation' ? 'Northwind Demo Co.' : (string) Settings::get('org_name'));

$devices = [
    // name, type, ip, hostname, location, dept, os, group, tags, profile
    ['DC-01', 'server', '192.0.2.10', 'dc01.corp.example.com', 'HQ · Server room', 'IT', 'Windows Server 2022', 'Core infrastructure', 'production, active-directory', 'win'],
    ['DC-02', 'server', '192.0.2.11', 'dc02.corp.example.com', 'Branch · Rack B', 'IT', 'Windows Server 2022', 'Core infrastructure', 'production, active-directory', 'win'],
    ['FS-01 File Server', 'server', '192.0.2.20', 'fs01.corp.example.com', 'HQ · Server room', 'IT', 'Windows Server 2019', 'Core infrastructure', 'production, smb', 'win-busy'],
    ['APP-01 ERP', 'virtual_machine', '192.0.2.30', 'erp.corp.example.com', 'HQ · VM cluster', 'Finance', 'Ubuntu 24.04 LTS', 'Business apps', 'production, erp', 'linux'],
    ['WEB-01', 'virtual_machine', '192.0.2.40', 'web01.example.net', 'Cloud · Region A', 'Marketing', 'Debian 12', 'Web', 'production, nginx', 'linux'],
    ['BACKUP-01', 'server', '192.0.2.50', 'backup01.corp.example.com', 'HQ · Server room', 'IT', 'Ubuntu 22.04 LTS', 'Core infrastructure', 'backup', 'linux-full'],
    ['NAS-01', 'nas', '192.0.2.60', 'nas01.corp.example.com', 'HQ · Server room', 'IT', 'NAS OS', 'Storage', 'storage, snmp', 'nas'],
    ['FW-EDGE', 'firewall', '198.51.100.1', 'fw.corp.example.com', 'HQ · Network cabinet', 'IT', null, 'Network', 'edge, security', 'net'],
    ['SW-CORE-01', 'switch', '198.51.100.2', null, 'HQ · Network cabinet', 'IT', null, 'Network', 'core', 'net'],
    ['SW-FLOOR-2', 'switch', '198.51.100.12', null, 'HQ · Floor 2', 'IT', null, 'Network', 'access', 'net-flaky'],
    ['AP-LOBBY', 'access_point', '198.51.100.30', null, 'HQ · Lobby', 'IT', null, 'Network', 'wifi', 'net'],
    ['PRN-FIN-01', 'printer', '198.51.100.50', null, 'HQ · Finance', 'Finance', null, 'Peripherals', 'printer', 'down'],
    ['UPS-RACK-A', 'ups', '198.51.100.60', null, 'HQ · Server room', 'IT', null, 'Power', 'ups', 'net'],
    ['Intranet', 'website', null, 'intranet.example.com', 'HQ', 'HR', null, 'Web', 'portal', 'web'],
    ['Customer portal', 'website', null, 'portal.example.net', 'Cloud', 'Sales', null, 'Web', 'customer-facing', 'web-slow'],
];

$insertResult = Database::pdo()->prepare('INSERT INTO check_results (check_id, status, response_ms, packet_loss, message, created_at) VALUES (?, ?, ?, ?, ?, ?)');
$insertMetric = Database::pdo()->prepare('INSERT INTO metrics (device_id, cpu_percent, mem_percent, mem_total_mb, uptime_seconds, created_at) VALUES (?, ?, ?, ?, ?, ?)');
$step = 600; // one simulated sample every 10 minutes
$samples = intdiv($days * 86400, $step);

$mkCheck = static function (int $deviceId, string $type, string $target, ?int $port, array $params, string $profile) use ($far, $ts, $now, $samples, $step, $insertResult): int {
    $id = Database::insert('checks', [
        'device_id' => $deviceId, 'type' => $type, 'target' => $target, 'port' => $port,
        'params' => $params ? json_encode($params + ['demo' => true]) : json_encode(['demo' => true]),
        'interval_seconds' => 60, 'timeout_seconds' => 5, 'enabled' => 1, 'next_run_at' => $far,
        'created_at' => $ts($now - 30 * 86400), 'updated_at' => $ts($now),
    ]);
    $base = match ($type) { 'ping' => 2.0, 'tcp' => 3.0, 'http' => 180.0, 'dns' => 12.0, default => 8.0 };
    if ($profile === 'web-slow') { $base = 900.0; }
    $last = null;
    Database::pdo()->beginTransaction();
    for ($i = $samples; $i >= 0; $i--) {
        $t = $now - $i * $step;
        $hour = (int) gmdate('G', $t);
        $busy = ($hour >= 3 && $hour <= 12) ? 1.6 : 1.0; // business-hours load (UTC+5:30-ish)
        $status = 'up';
        $loss = $type === 'ping' ? 0.0 : null;
        $ms = round($base * $busy * (0.7 + mt_rand(0, 60) / 100), 2);
        if ($profile === 'net-flaky' && mt_rand(1, 100) <= 4) { $status = 'down'; $ms = null; $loss = 100.0; }
        if ($profile === 'down' && $i < 14) { $status = 'down'; $ms = null; $loss = 100.0; }
        if ($profile === 'web-slow' && $ms > 2000) { $status = 'warning'; }
        if (mt_rand(1, 1000) === 1 && $profile !== 'down') { $status = 'down'; $ms = null; }
        $msg = $status === 'down' ? ($type === 'http' ? 'Request failed: Connection timed out' : 'No reply') : ($ms !== null ? "OK in {$ms} ms" : 'OK');
        $insertResult->execute([$id, $status, $ms, $loss, $msg, $ts($t)]);
        $last = [$status, $ms, $msg, $t];
    }
    Database::pdo()->commit();
    $fails = $profile === 'down' ? 14 : 0;
    Database::update('checks', ['last_status' => $last[0], 'last_response_ms' => $last[1], 'last_message' => $last[2], 'last_checked_at' => $ts($last[3]), 'consecutive_failures' => $fails], 'id = ?', [$id]);
    return $id;
};

$ids = [];
foreach ($devices as [$name, $type, $ip, $host, $loc, $dept, $os, $group, $tags, $profile]) {
    $id = Database::insert('devices', [
        'name' => $name, 'device_type' => $type, 'ip_address' => $ip, 'hostname' => $host, 'location' => $loc, 'department' => $dept,
        'os' => $os, 'device_group' => $group, 'tags' => $tags, 'notes' => 'Synthetic demo device.',
        'status' => 'up', 'status_changed_at' => $ts($now - mt_rand(3, 20) * 86400), 'last_seen_at' => $ts($now - 60),
        'created_at' => $ts($now - 30 * 86400), 'updated_at' => $ts($now),
    ]);
    $ids[$name] = $id;
    $target = $ip ?? $host;
    if (in_array($profile, ['web', 'web-slow'], true)) {
        $mkCheck($id, 'http', 'https://' . $host . '/', null, ['expected_status' => '200-399'], $profile);
        $mkCheck($id, 'dns', $host, null, ['record_type' => 'A'], $profile);
        continue;
    }
    $mkCheck($id, 'ping', $target, null, [], $profile);
    if (str_starts_with($profile, 'win')) {
        $mkCheck($id, 'tcp', $target, 3389, [], $profile);
    }
    if ($name === 'APP-01 ERP') {
        $mkCheck($id, 'http', 'https://erp.corp.example.com/login', null, ['expected_status' => '200'], $profile);
        $mkCheck($id, 'tcp', $target, 5432, [], $profile);
    }
    if ($name === 'WEB-01') {
        $mkCheck($id, 'tcp', $target, 443, [], $profile);
    }
    if ($profile === 'nas') {
        $mkCheck($id, 'snmp', $target, null, ['community' => 'public', 'mode' => 'storage'], $profile);
    }
}

// Agent metrics for servers
$agentProfiles = ['DC-01' => [18, 41, 16384], 'DC-02' => [12, 38, 16384], 'FS-01 File Server' => [55, 78, 32768], 'APP-01 ERP' => [37, 66, 65536], 'WEB-01' => [22, 52, 8192], 'BACKUP-01' => [15, 45, 16384]];
foreach ($agentProfiles as $name => [$cpu, $mem, $ramMb]) {
    $deviceId = $ids[$name];
    Database::insert('agents', [
        'device_id' => $deviceId, 'token_hash' => hash('sha256', random_bytes(32)), 'token_prefix' => 'ipa_demo00',
        'platform' => str_contains((string) Database::value('SELECT os FROM devices WHERE id = ?', [$deviceId]), 'Windows') ? 'windows' : 'linux',
        'agent_version' => '1.0.0', 'report_interval' => 60, 'last_heartbeat_at' => $ts($now - 30), 'last_ip' => (string) Database::value('SELECT ip_address FROM devices WHERE id = ?', [$deviceId]),
        'created_at' => $ts($now - 30 * 86400),
    ]);
    Database::pdo()->beginTransaction();
    $uptime = mt_rand(5, 60) * 86400;
    for ($i = $samples; $i >= 0; $i--) {
        $t = $now - $i * $step;
        $hour = (int) gmdate('G', $t);
        $busy = ($hour >= 3 && $hour <= 12) ? 1.5 : 0.8;
        $c = min(99, max(1, $cpu * $busy + mt_rand(-8, 8)));
        if ($name === 'FS-01 File Server' && $i < 6) { $c = 88 + mt_rand(0, 6); }
        $m = min(99, max(5, $mem + mt_rand(-4, 4) + ($busy > 1 ? 4 : 0)));
        $insertMetric->execute([$deviceId, $c, $m, $ramMb, $uptime + ($samples - $i) * $step, $ts($t)]);
    }
    Database::pdo()->commit();
    $isWin = str_starts_with($name, 'DC') || str_starts_with($name, 'FS');
    Database::run('INSERT INTO device_facts (device_id, hostname, os_name, kernel, cpu_cores, updated_at) VALUES (?, ?, ?, ?, ?, ?)',
        [$deviceId, strtolower(explode(' ', $name)[0]), Database::value('SELECT os FROM devices WHERE id = ?', [$deviceId]), $isWin ? '10.0.20348' : '6.8.0-generic', $isWin ? 8 : 4, $ts($now)]);
}

// Storage
$disks = [
    'DC-01' => [['C:', 120, 61]], 'DC-02' => [['C:', 120, 58]],
    'FS-01 File Server' => [['C:', 150, 88], ['D: (Shares)', 4000, 3640]],
    'APP-01 ERP' => [['/', 80, 41], ['/var/lib/postgresql', 500, 402]],
    'WEB-01' => [['/', 40, 17]],
    'BACKUP-01' => [['/', 60, 22], ['/srv/backups', 8000, 7480]],
    'NAS-01' => [['Volume 1', 16000, 11200], ['Volume 2', 8000, 3100]],
];
foreach ($disks as $name => $list) {
    foreach ($list as [$mount, $total, $used]) {
        Database::insert('device_disks', ['device_id' => $ids[$name], 'mount' => $mount, 'total_gb' => $total, 'used_gb' => $used, 'used_percent' => round($used / $total * 100, 2), 'source' => $name === 'NAS-01' ? 'snmp' : 'agent', 'updated_at' => $ts($now - 60)]);
    }
}

// Backup jobs
Database::insert('backup_jobs', ['device_id' => $ids['BACKUP-01'], 'name' => 'Nightly VM backup', 'last_status' => 'success', 'last_message' => '14 VMs, 0 errors', 'last_size_mb' => 412000, 'last_run_at' => $ts($now - 6 * 3600), 'expected_every_hours' => 24, 'created_at' => $ts($now - 30 * 86400)]);
Database::insert('backup_jobs', ['device_id' => $ids['BACKUP-01'], 'name' => 'ERP database dump', 'last_status' => 'failed', 'last_message' => 'Destination share not reachable', 'last_size_mb' => null, 'last_run_at' => $ts($now - 2 * 3600), 'expected_every_hours' => 12, 'created_at' => $ts($now - 30 * 86400)]);

// Alerts (history + current)
$alert = static function (string $device, string $type, string $sev, string $title, string $msg, int $ago, ?int $resolvedAfter, string $status = 'resolved') use ($ids, $ts, $now): void {
    Database::insert('alerts', [
        'device_id' => $ids[$device], 'dedupe_key' => 'demo:' . bin2hex(random_bytes(4)), 'type' => $type, 'severity' => $sev, 'title' => $title, 'message' => $msg,
        'status' => $resolvedAfter !== null ? 'resolved' : $status, 'resolved_at' => $resolvedAfter !== null ? $ts($now - $ago + $resolvedAfter) : null,
        'acknowledged_at' => $status === 'acknowledged' ? $ts($now - $ago + 300) : null,
        'created_at' => $ts($now - $ago), 'updated_at' => $ts($now),
    ]);
};
$alert('PRN-FIN-01', 'device_offline', 'critical', 'PRN-FIN-01 is offline', 'Ping 198.51.100.50: 100% packet loss (14 consecutive failures)', 8400, null, 'open');
$alert('FS-01 File Server', 'low_disk', 'warning', 'Low disk space on FS-01 File Server (D: (Shares))', 'D: (Shares) is 91.0% full — 360.0 GB free of 4000.0 GB', 5 * 3600, null, 'acknowledged');
$alert('FS-01 File Server', 'high_cpu', 'warning', 'High CPU utilisation on FS-01 File Server', 'CPU utilisation is 91.2% (warning 80%, critical 95%)', 3000, null, 'open');
$alert('BACKUP-01', 'backup_failed', 'critical', 'Backup "ERP database dump" failed on BACKUP-01', 'Destination share not reachable', 7200, null, 'open');
$alert('BACKUP-01', 'low_disk', 'critical', 'Low disk space on BACKUP-01 (/srv/backups)', '/srv/backups is 93.5% full — 520.0 GB free of 8000.0 GB', 3 * 86400, null, 'acknowledged');
$alert('Customer portal', 'check_degraded', 'warning', 'HTTP https://portal.example.net/ degraded on Customer portal', 'HTTP 200 in 2350 ms · slow response', 2 * 86400, 5400);
$alert('SW-FLOOR-2', 'device_offline', 'critical', 'SW-FLOOR-2 is offline', 'Ping 198.51.100.12: No reply (2 consecutive failures)', 4 * 86400, 900);
$alert('SW-FLOOR-2', 'device_offline', 'critical', 'SW-FLOOR-2 is offline', 'Ping 198.51.100.12: No reply (3 consecutive failures)', 86400 + 7000, 1260);
$alert('WEB-01', 'http_failure', 'critical', 'HTTP service failure on WEB-01', 'HTTP 502 (expected 200-399)', 5 * 86400, 420);
$alert('DC-02', 'agent_disconnected', 'critical', 'Agent disconnected on DC-02', 'No report received for 6m. Planned reboot window.', 6 * 86400, 600);

// Device status reflecting the above
foreach (['PRN-FIN-01' => 'down', 'FS-01 File Server' => 'warning', 'BACKUP-01' => 'warning', 'Customer portal' => 'warning', 'NAS-01' => 'warning'] as $n => $st) {
    Database::update('devices', ['status' => $st, 'status_changed_at' => $ts($now - mt_rand(1800, 9000))], 'id = ?', [$ids[$n]]);
}
Database::update('devices', ['last_seen_at' => $ts($now - 8400)], 'id = ?', [$ids['PRN-FIN-01']]);

// Live devices monitored for real
$appUrl = rtrim((string) Config::get('APP_URL', 'http://localhost'), '/');
$selfUrl = (string) (getenv('INFRAPILOT_SELF_URL') ?: 'http://127.0.0.1/health');
$live = Database::insert('devices', ['name' => 'InfraPilot server (live)', 'device_type' => 'server', 'hostname' => 'localhost', 'ip_address' => '127.0.0.1', 'location' => 'This host', 'department' => 'IT', 'device_group' => 'Live demo', 'tags' => 'live', 'created_at' => $ts($now), 'updated_at' => $ts($now)]);
InfraPilot\Controllers\DeviceController::insertCheckStatic($live, 'ping', '127.0.0.1', null, []);
InfraPilot\Controllers\DeviceController::insertCheckStatic($live, 'http', $selfUrl, null, ['expected_status' => '200', 'keyword' => '"status"', 'verify_tls' => '1']);
$dbDev = Database::insert('devices', ['name' => 'Database (live)', 'device_type' => 'server', 'hostname' => (string) Config::get('DB_HOST', '127.0.0.1'), 'location' => 'This host', 'department' => 'IT', 'device_group' => 'Live demo', 'tags' => 'live, mysql', 'created_at' => $ts($now), 'updated_at' => $ts($now)]);
InfraPilot\Controllers\DeviceController::insertCheckStatic($dbDev, 'tcp', (string) Config::get('DB_HOST', '127.0.0.1'), (int) Config::get('DB_PORT', '3306'), []);

// Notification rule example (disabled until SMTP is configured)
Database::insert('notification_rules', ['name' => 'IT team (example)', 'channel' => 'email', 'recipients' => 'it-team@example.com', 'min_severity' => 'warning', 'notify_on_resolve' => 1, 'escalate_after_minutes' => 30, 'escalate_recipients' => 'it-manager@example.com', 'enabled' => 0, 'created_at' => $ts($now), 'updated_at' => $ts($now)]);

// Demo users (only if they do not exist). Passwords printed once.
$demoUsers = [['Olivia Operator', 'operator@example.com', 'operator'], ['Victor Viewer', 'viewer@example.com', 'viewer']];
foreach ($demoUsers as [$n, $e, $r]) {
    if (!Database::value('SELECT id FROM users WHERE email = ?', [$e])) {
        $pw = 'Demo-' . bin2hex(random_bytes(4)) . '1';
        Auth::createUser($n, $e, $pw, $r);
        echo "Demo $r user: $e / $pw\n";
    }
}
Database::insert('audit_logs', ['user_name' => 'cli', 'action' => 'demo.seed', 'details' => json_encode(['devices' => count($devices) + 2, 'days' => $days]), 'created_at' => $ts($now)]);
printf("Seeded %d synthetic devices with %d days of simulated history, plus 2 live devices.\n", count($devices), $days);
