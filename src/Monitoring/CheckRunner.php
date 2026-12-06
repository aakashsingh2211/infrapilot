<?php

declare(strict_types=1);

namespace InfraPilot\Monitoring;

use InfraPilot\Alerts\AlertEngine;
use InfraPilot\Core\Database;
use InfraPilot\Core\Settings;
use InfraPilot\Monitoring\Checks\CheckInterface;
use InfraPilot\Monitoring\Checks\DnsCheck;
use InfraPilot\Monitoring\Checks\HttpCheck;
use InfraPilot\Monitoring\Checks\PingCheck;
use InfraPilot\Monitoring\Checks\SnmpCheck;
use InfraPilot\Monitoring\Checks\TcpCheck;

/** Executes due checks, records results and drives alerting. */
final class CheckRunner
{
    public const TYPES = ['ping', 'http', 'tcp', 'dns', 'snmp'];

    /** @var array<string,CheckInterface> */
    private array $handlers;

    public function __construct(private AlertEngine $alerts, ?array $handlers = null)
    {
        $this->handlers = $handlers ?? [
            'ping' => new PingCheck(),
            'http' => new HttpCheck(),
            'tcp' => new TcpCheck(),
            'dns' => new DnsCheck(),
            'snmp' => new SnmpCheck(),
        ];
    }

    /** Run every check that is due. Returns number of checks executed. */
    public function runDue(int $limit = 500): int
    {
        $due = Database::all(
            "SELECT c.* FROM checks c JOIN devices d ON d.id = c.device_id
             WHERE c.enabled = 1 AND d.monitoring_enabled = 1 AND (c.next_run_at IS NULL OR c.next_run_at <= ?)
             ORDER BY c.next_run_at IS NULL DESC, c.next_run_at ASC LIMIT " . max(1, $limit),
            [now_utc()]
        );
        foreach ($due as $check) {
            $this->runOne($check);
        }
        return count($due);
    }

    public function runOne(array $check): CheckResult
    {
        $handler = $this->handlers[$check['type']] ?? null;
        $params = json_decode((string) ($check['params'] ?? ''), true) ?: [];
        try {
            $result = $handler === null
                ? CheckResult::unknown('Unsupported check type')
                : $handler->run([
                    'target' => (string) $check['target'],
                    'port' => $check['port'] !== null ? (int) $check['port'] : null,
                    'timeout_seconds' => (int) $check['timeout_seconds'],
                    'params' => $params,
                ]);
        } catch (\Throwable $e) {
            $result = CheckResult::unknown('Check error: ' . substr($e->getMessage(), 0, 150));
        }
        $this->record($check, $result);
        return $result;
    }

    public function record(array $check, CheckResult $r): void
    {
        $now = now_utc();
        $id = (int) $check['id'];
        $deviceId = (int) $check['device_id'];
        $failures = $r->status === 'down' ? (int) $check['consecutive_failures'] + 1 : 0;

        Database::insert('check_results', [
            'check_id' => $id,
            'status' => $r->status,
            'response_ms' => $r->responseMs,
            'packet_loss' => $r->packetLoss,
            'message' => substr($r->message, 0, 255),
            'created_at' => $now,
        ]);
        Database::update('checks', [
            'last_status' => $r->status,
            'last_message' => substr($r->message, 0, 255),
            'last_response_ms' => $r->responseMs,
            'last_checked_at' => $now,
            'next_run_at' => gmdate('Y-m-d H:i:s', time() + max(10, (int) $check['interval_seconds'])),
            'consecutive_failures' => $failures,
            'updated_at' => $now,
        ], 'id = ?', [$id]);

        $device = Database::one('SELECT id, name FROM devices WHERE id = ?', [$deviceId]);
        $name = $device['name'] ?? ('Device #' . $deviceId);
        $key = 'check:' . $id;
        $threshold = max(1, Settings::int('failure_threshold'));
        $label = self::label($check);

        if ($r->status === 'down' && $failures >= $threshold) {
            [$type, $title] = match ($check['type']) {
                'ping' => ['device_offline', "$name is offline"],
                'http' => ['http_failure', "HTTP service failure on $name"],
                'tcp' => ['port_closed', "Port {$check['port']} unreachable on $name"],
                'dns' => ['dns_failure', "DNS resolution failed on $name"],
                default => ['snmp_failure', "SNMP not responding on $name"],
            };
            $this->alerts->raise($key, $deviceId, $id, $type, 'critical', $title, "$label: {$r->message} ($failures consecutive failures)");
        } elseif ($r->status === 'warning') {
            $this->alerts->raise($key, $deviceId, $id, 'check_degraded', 'warning', "$label degraded on $name", $r->message);
        } elseif ($r->status === 'up') {
            $this->alerts->resolve($key, $r->message);
        }

        if ($check['type'] === 'snmp' && isset($r->extra['disks'])) {
            Thresholds::storeDisks($deviceId, $r->extra['disks'], 'snmp');
            Thresholds::evaluateDisks($this->alerts, $deviceId, $name, $r->extra['disks']);
        }
        if ($r->status === 'up' || $r->status === 'warning') {
            Database::update('devices', ['last_seen_at' => $now], 'id = ?', [$deviceId]);
        }
        DeviceStatus::recompute($deviceId);
    }

    public static function label(array $check): string
    {
        return match ($check['type']) {
            'ping' => 'Ping ' . $check['target'],
            'tcp' => 'TCP ' . $check['target'] . ':' . $check['port'],
            'http' => 'HTTP ' . $check['target'],
            'dns' => 'DNS ' . $check['target'],
            'snmp' => 'SNMP ' . $check['target'],
            default => strtoupper((string) $check['type']),
        };
    }
}
