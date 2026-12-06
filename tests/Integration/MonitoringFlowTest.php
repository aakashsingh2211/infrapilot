<?php

declare(strict_types=1);

namespace InfraPilot\Tests\Integration;

use InfraPilot\Alerts\AlertEngine;
use InfraPilot\Core\Database;
use InfraPilot\Core\Settings;
use InfraPilot\Monitoring\CheckResult;
use InfraPilot\Monitoring\CheckRunner;
use InfraPilot\Monitoring\Checks\CheckInterface;
use InfraPilot\Services\AgentService;
use InfraPilot\Services\Maintenance;
use InfraPilot\Tests\Support\RecordingNotifier;

final class MonitoringFlowTest extends DatabaseTestCase
{
    /** A check handler whose next result is controlled by the test. */
    private function scripted(array &$queue): CheckInterface
    {
        return new class ($queue) implements CheckInterface {
            public function __construct(private array &$queue)
            {
            }

            public function run(array $check): CheckResult
            {
                return array_shift($this->queue) ?? CheckResult::up('default');
            }
        };
    }

    private function addCheck(int $deviceId, string $type = 'ping'): array
    {
        $id = Database::insert('checks', ['device_id' => $deviceId, 'type' => $type, 'target' => '192.0.2.1', 'interval_seconds' => 60, 'timeout_seconds' => 1, 'enabled' => 1, 'created_at' => now_utc(), 'updated_at' => now_utc()]);
        return Database::one('SELECT * FROM checks WHERE id = ?', [$id]);
    }

    public function testFailureThresholdAlertDedupeAndRecovery(): void
    {
        Settings::set('failure_threshold', '2');
        $dev = $this->device(['name' => 'Core switch']);
        $check = $this->addCheck($dev);
        $queue = [CheckResult::down('No reply'), CheckResult::down('No reply'), CheckResult::down('No reply'), CheckResult::up('Reply in 1 ms', 1.0)];
        $notifier = new RecordingNotifier();
        $runner = new CheckRunner(new AlertEngine($notifier), ['ping' => $this->scripted($queue)]);

        $runner->runOne(Database::one('SELECT * FROM checks WHERE id = ?', [$check['id']]));
        $this->assertSame(0, (int) Database::value('SELECT COUNT(*) FROM alerts'), 'no alert after first failure');
        $this->assertSame('warning', Database::value('SELECT status FROM devices WHERE id = ?', [$dev]));

        $runner->runOne(Database::one('SELECT * FROM checks WHERE id = ?', [$check['id']]));
        $this->assertSame(1, (int) Database::value("SELECT COUNT(*) FROM alerts WHERE status = 'open' AND type = 'device_offline'"));
        $this->assertSame('down', Database::value('SELECT status FROM devices WHERE id = ?', [$dev]));

        $runner->runOne(Database::one('SELECT * FROM checks WHERE id = ?', [$check['id']]));
        $this->assertSame(1, (int) Database::value('SELECT COUNT(*) FROM alerts'), 'deduplicated');

        $runner->runOne(Database::one('SELECT * FROM checks WHERE id = ?', [$check['id']]));
        $this->assertSame('resolved', Database::value('SELECT status FROM alerts'));
        $this->assertSame('up', Database::value('SELECT status FROM devices WHERE id = ?', [$dev]));
        $this->assertSame(['triggered', 'resolved'], array_column($notifier->events, 0));
        $this->assertSame(4, (int) Database::value('SELECT COUNT(*) FROM check_results'));
    }

    public function testRunDueOnlyRunsDueChecksOnMonitoredDevices(): void
    {
        $a = $this->device();
        $paused = $this->device(['monitoring_enabled' => 0]);
        $this->addCheck($a);
        $this->addCheck($paused);
        $future = $this->addCheck($a);
        Database::update('checks', ['next_run_at' => gmdate('Y-m-d H:i:s', time() + 600)], 'id = ?', [$future['id']]);
        $queue = [];
        $runner = new CheckRunner(new AlertEngine(new RecordingNotifier()), ['ping' => $this->scripted($queue)]);
        $this->assertSame(1, $runner->runDue());
        $this->assertSame(0, $runner->runDue(), 'rescheduled');
    }

    public function testAgentIngestThresholdAlertsAndTokenSecurity(): void
    {
        $dev = $this->device(['name' => 'APP-01']);
        $token = AgentService::issueToken($dev, 60);
        $this->assertStringStartsWith('ipa_', $token);
        $this->assertNull(Database::value('SELECT id FROM agents WHERE token_hash = ?', [$token]), 'plain token never stored');
        $agent = AgentService::findByToken($token);
        $this->assertNotNull($agent);
        $this->assertNull(AgentService::findByToken('ipa_wrong'));

        $notifier = new RecordingNotifier();
        $svc = new AgentService(new AlertEngine($notifier));
        [$data] = AgentService::validateReport(['cpu_percent' => 97, 'mem_percent' => 50, 'platform' => 'linux', 'hostname' => 'app01', 'disks' => [['mount' => '/', 'total_gb' => 100, 'used_gb' => 85]]]);
        $svc->ingest($agent, $data, '192.0.2.5');

        $types = Database::all("SELECT type, severity FROM alerts WHERE status = 'open' ORDER BY type");
        $this->assertSame([['type' => 'high_cpu', 'severity' => 'critical'], ['type' => 'low_disk', 'severity' => 'warning']], $types);
        $this->assertSame('warning', Database::value('SELECT status FROM devices WHERE id = ?', [$dev]));

        [$data] = AgentService::validateReport(['cpu_percent' => 10, 'mem_percent' => 50, 'disks' => [['mount' => '/', 'total_gb' => 100, 'used_gb' => 20]]]);
        $svc->ingest($agent, $data, '192.0.2.5');
        $this->assertSame(0, (int) Database::value("SELECT COUNT(*) FROM alerts WHERE status <> 'resolved'"));
        $this->assertSame('up', Database::value('SELECT status FROM devices WHERE id = ?', [$dev]));

        // Re-issuing revokes the previous token
        AgentService::issueToken($dev, 60);
        $this->assertNull(AgentService::findByToken($token));
    }

    public function testStaleAgentRaisesDisconnectedAlert(): void
    {
        $dev = $this->device(['name' => 'DC-01']);
        $token = AgentService::issueToken($dev, 60);
        Database::run('UPDATE agents SET last_heartbeat_at = ?', [gmdate('Y-m-d H:i:s', time() - 3600)]);
        $engine = new AlertEngine(new RecordingNotifier());
        $this->assertSame(1, (new Maintenance($engine))->staleAgents());
        $this->assertSame('agent_disconnected', Database::value("SELECT type FROM alerts WHERE status = 'open'"));
        $this->assertSame('down', Database::value('SELECT status FROM devices WHERE id = ?', [$dev]));

        [$data] = AgentService::validateReport(['cpu_percent' => 5, 'mem_percent' => 5]);
        (new AgentService($engine))->ingest(AgentService::findByToken($token), $data, '192.0.2.9');
        $this->assertSame('resolved', Database::value("SELECT status FROM alerts WHERE type = 'agent_disconnected'"));
    }

    public function testBackupReportsAndOverdue(): void
    {
        $dev = $this->device(['name' => 'BACKUP-01']);
        $agent = AgentService::findByToken(AgentService::issueToken($dev));
        $engine = new AlertEngine(new RecordingNotifier());
        $svc = new AgentService($engine);
        $this->assertNotNull($svc->backupReport($agent, ['job' => '', 'status' => 'success']));
        $this->assertNull($svc->backupReport($agent, ['job' => 'Nightly', 'status' => 'failed', 'message' => 'disk full']));
        $this->assertSame('backup_failed', Database::value("SELECT type FROM alerts WHERE status = 'open'"));
        $this->assertNull($svc->backupReport($agent, ['job' => 'Nightly', 'status' => 'success', 'expected_every_hours' => 1]));
        $this->assertSame(0, (int) Database::value("SELECT COUNT(*) FROM alerts WHERE status = 'open'"));
        Database::run('UPDATE backup_jobs SET last_run_at = ?', [gmdate('Y-m-d H:i:s', time() - 3 * 3600)]);
        $this->assertSame(1, (new Maintenance($engine))->overdueBackups());
    }

    public function testEscalationAndAcknowledgement(): void
    {
        $dev = $this->device();
        Database::insert('notification_rules', ['name' => 'r', 'channel' => 'email', 'recipients' => 'a@example.com', 'min_severity' => 'warning', 'notify_on_resolve' => 1, 'escalate_after_minutes' => 5, 'escalate_recipients' => 'boss@example.com', 'enabled' => 1, 'created_at' => now_utc(), 'updated_at' => now_utc()]);
        $n = new RecordingNotifier();
        $engine = new AlertEngine($n);
        $id = $engine->raise('x:1', $dev, null, 'test', 'critical', 'T', 'M');
        $this->assertSame(0, $engine->escalate(), 'too early');
        Database::run('UPDATE alerts SET created_at = ?', [gmdate('Y-m-d H:i:s', time() - 600)]);
        $this->assertSame(1, $engine->escalate());
        $this->assertSame(0, $engine->escalate(), 'only once');

        $id2 = $engine->raise('x:2', $dev, null, 'test', 'critical', 'T2', 'M');
        $this->assertTrue($engine->acknowledge($id2, 1));
        $this->assertFalse($engine->acknowledge($id2, 1));
        Database::run('UPDATE alerts SET created_at = ? WHERE id = ?', [gmdate('Y-m-d H:i:s', time() - 600), $id2]);
        $this->assertSame(0, $engine->escalate(), 'acknowledged alerts are not escalated');
    }

    public function testRetentionPurge(): void
    {
        $dev = $this->device();
        $check = $this->addCheck($dev);
        Settings::set('retention_days', '7');
        Database::insert('check_results', ['check_id' => $check['id'], 'status' => 'up', 'created_at' => gmdate('Y-m-d H:i:s', time() - 10 * 86400)]);
        Database::insert('check_results', ['check_id' => $check['id'], 'status' => 'up', 'created_at' => now_utc()]);
        $out = (new Maintenance(new AlertEngine(new RecordingNotifier())))->purge(true);
        $this->assertSame(1, $out['check_results']);
        $this->assertSame(1, (int) Database::value('SELECT COUNT(*) FROM check_results'));
    }
}
