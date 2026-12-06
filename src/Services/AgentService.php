<?php

declare(strict_types=1);

namespace InfraPilot\Services;

use InfraPilot\Alerts\AlertEngine;
use InfraPilot\Core\Crypto;
use InfraPilot\Core\Database;
use InfraPilot\Monitoring\DeviceStatus;
use InfraPilot\Monitoring\Thresholds;

/** Agent enrolment and metric ingestion. */
final class AgentService
{
    public function __construct(private AlertEngine $alerts)
    {
    }

    /**
     * Issue a new agent token for a device (revokes any previous one).
     * The plain token is returned once and only its hash is stored.
     */
    public static function issueToken(int $deviceId, int $interval = 60): string
    {
        $token = 'ipa_' . random_token(32);
        Database::run('UPDATE agents SET revoked_at = ? WHERE device_id = ? AND revoked_at IS NULL', [now_utc(), $deviceId]);
        Database::insert('agents', [
            'device_id' => $deviceId,
            'token_hash' => Crypto::tokenHash($token),
            'token_prefix' => substr($token, 0, 10),
            'report_interval' => max(30, min(3600, $interval)),
            'created_at' => now_utc(),
        ]);
        return $token;
    }

    public static function findByToken(?string $token): ?array
    {
        if ($token === null || !str_starts_with($token, 'ipa_') || strlen($token) > 100) {
            return null;
        }
        return Database::one(
            'SELECT a.*, d.name AS device_name FROM agents a JOIN devices d ON d.id = a.device_id WHERE a.token_hash = ? AND a.revoked_at IS NULL',
            [Crypto::tokenHash($token)]
        );
    }

    /** Validate & normalise an agent report. @return array{0:?array,1:?string} [data, error] */
    public static function validateReport(array $p): array
    {
        $pct = static function ($v): ?float {
            if ($v === null || $v === '') {
                return null;
            }
            if (!is_numeric($v)) {
                throw new \InvalidArgumentException('Non-numeric metric');
            }
            return round(max(0.0, min(100.0, (float) $v)), 2);
        };
        try {
            $disks = [];
            foreach (array_slice(is_array($p['disks'] ?? null) ? $p['disks'] : [], 0, 64) as $d) {
                if (!is_array($d) || !isset($d['mount'], $d['total_gb'], $d['used_gb']) || !is_numeric($d['total_gb']) || !is_numeric($d['used_gb'])) {
                    continue;
                }
                $total = max(0.0, (float) $d['total_gb']);
                if ($total <= 0) {
                    continue;
                }
                $used = min($total, max(0.0, (float) $d['used_gb']));
                $disks[] = [
                    'mount' => mb_substr(preg_replace('/[^\P{C}]/u', '', (string) $d['mount']) ?? '', 0, 120),
                    'total_gb' => round($total, 2),
                    'used_gb' => round($used, 2),
                    'used_percent' => round($used / $total * 100, 2),
                ];
            }
            $data = [
                'cpu_percent' => $pct($p['cpu_percent'] ?? null),
                'mem_percent' => $pct($p['mem_percent'] ?? null),
                'mem_total_mb' => isset($p['mem_total_mb']) && is_numeric($p['mem_total_mb']) ? (int) $p['mem_total_mb'] : null,
                'uptime_seconds' => isset($p['uptime_seconds']) && is_numeric($p['uptime_seconds']) ? max(0, (int) $p['uptime_seconds']) : null,
                'hostname' => mb_substr((string) ($p['hostname'] ?? ''), 0, 255),
                'os_name' => mb_substr((string) ($p['os_name'] ?? ''), 0, 160),
                'kernel' => mb_substr((string) ($p['kernel'] ?? ''), 0, 160),
                'cpu_cores' => isset($p['cpu_cores']) && is_numeric($p['cpu_cores']) ? (int) $p['cpu_cores'] : null,
                'platform' => in_array($p['platform'] ?? '', ['linux', 'windows'], true) ? $p['platform'] : null,
                'agent_version' => mb_substr((string) ($p['agent_version'] ?? ''), 0, 20),
                'disks' => $disks,
            ];
        } catch (\InvalidArgumentException $e) {
            return [null, $e->getMessage()];
        }
        return [$data, null];
    }

    public function ingest(array $agent, array $data, string $ip): void
    {
        $now = now_utc();
        $deviceId = (int) $agent['device_id'];
        $name = (string) $agent['device_name'];

        Database::insert('metrics', [
            'device_id' => $deviceId,
            'cpu_percent' => $data['cpu_percent'],
            'mem_percent' => $data['mem_percent'],
            'mem_total_mb' => $data['mem_total_mb'],
            'uptime_seconds' => $data['uptime_seconds'],
            'created_at' => $now,
        ]);
        Database::run(
            'INSERT INTO device_facts (device_id, hostname, os_name, kernel, cpu_cores, updated_at) VALUES (?, ?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE hostname = VALUES(hostname), os_name = VALUES(os_name), kernel = VALUES(kernel), cpu_cores = VALUES(cpu_cores), updated_at = VALUES(updated_at)',
            [$deviceId, $data['hostname'], $data['os_name'], $data['kernel'], $data['cpu_cores'], $now]
        );
        Database::update('agents', [
            'last_heartbeat_at' => $now,
            'last_ip' => $ip,
            'platform' => $data['platform'],
            'agent_version' => $data['agent_version'],
        ], 'id = ?', [$agent['id']]);
        Database::update('devices', ['last_seen_at' => $now], 'id = ?', [$deviceId]);
        if ($data['os_name'] !== '') {
            Database::run("UPDATE devices SET os = ? WHERE id = ? AND (os IS NULL OR os = '')", [$data['os_name'], $deviceId]);
        }

        $this->alerts->resolve('agent:' . $deviceId, 'Agent reporting again');
        Thresholds::evaluateMetric($this->alerts, $deviceId, $name, 'cpu', $data['cpu_percent']);
        Thresholds::evaluateMetric($this->alerts, $deviceId, $name, 'mem', $data['mem_percent']);
        if ($data['disks'] !== []) {
            Thresholds::storeDisks($deviceId, $data['disks'], 'agent');
            Thresholds::evaluateDisks($this->alerts, $deviceId, $name, $data['disks']);
        }
        DeviceStatus::recompute($deviceId);
    }

    /** Record a backup job result reported by a backup script/agent. */
    public function backupReport(array $agent, array $p): ?string
    {
        $job = trim((string) ($p['job'] ?? ''));
        $status = (string) ($p['status'] ?? '');
        if ($job === '' || mb_strlen($job) > 120 || !in_array($status, ['success', 'warning', 'failed'], true)) {
            return 'Fields "job" (max 120 chars) and "status" (success|warning|failed) are required.';
        }
        $deviceId = (int) $agent['device_id'];
        $every = isset($p['expected_every_hours']) && is_numeric($p['expected_every_hours']) ? max(1, min(720, (int) $p['expected_every_hours'])) : 24;
        $now = now_utc();
        Database::run(
            'INSERT INTO backup_jobs (device_id, name, last_status, last_message, last_size_mb, last_run_at, expected_every_hours, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE last_status = VALUES(last_status), last_message = VALUES(last_message), last_size_mb = VALUES(last_size_mb),
             last_run_at = VALUES(last_run_at), expected_every_hours = VALUES(expected_every_hours)',
            [$deviceId, $job, $status, mb_substr((string) ($p['message'] ?? ''), 0, 255), is_numeric($p['size_mb'] ?? null) ? (float) $p['size_mb'] : null, $now, $every, $now]
        );
        $jobId = (int) Database::value('SELECT id FROM backup_jobs WHERE device_id = ? AND name = ?', [$deviceId, $job]);
        $key = 'backup:' . $jobId;
        $this->alerts->resolve('backup_overdue:' . $jobId, 'Backup reported');
        if ($status === 'success') {
            $this->alerts->resolve($key, 'Backup succeeded');
        } else {
            $this->alerts->raise($key, $deviceId, null, 'backup_failed', $status === 'failed' ? 'critical' : 'warning',
                "Backup \"$job\" " . ($status === 'failed' ? 'failed' : 'completed with warnings') . " on {$agent['device_name']}",
                (string) ($p['message'] ?? ''));
        }
        DeviceStatus::recompute($deviceId);
        return null;
    }
}
