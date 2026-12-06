<?php

declare(strict_types=1);

namespace InfraPilot\Tests\Unit;

use InfraPilot\Monitoring\DeviceStatus;
use PHPUnit\Framework\TestCase;

final class DeviceStatusTest extends TestCase
{
    private function check(string $type, string $status, int $fails = 0, int $enabled = 1): array
    {
        return ['type' => $type, 'last_status' => $status, 'consecutive_failures' => $fails, 'enabled' => $enabled, 'last_checked_at' => '2026-01-01 00:00:00'];
    }

    private function compute(array $checks, ?array $agent = null, int $openAlerts = 0, int $monitoring = 1): string
    {
        return DeviceStatus::compute(['monitoring_enabled' => $monitoring], $checks, $agent, $openAlerts, 2, 300);
    }

    public function testStatusRules(): void
    {
        $this->assertSame('unknown', $this->compute([]));
        $this->assertSame('paused', $this->compute([$this->check('ping', 'up')], null, 0, 0));
        $this->assertSame('up', $this->compute([$this->check('ping', 'up'), $this->check('http', 'up')]));
        $this->assertSame('down', $this->compute([$this->check('ping', 'down', 3), $this->check('tcp', 'up')]), 'ping down = device down');
        $this->assertSame('warning', $this->compute([$this->check('ping', 'up'), $this->check('http', 'down', 5)]), 'service down, host up');
        $this->assertSame('warning', $this->compute([$this->check('ping', 'down', 1)]), 'single failure below threshold');
        $this->assertSame('down', $this->compute([$this->check('http', 'down', 2), $this->check('tcp', 'down', 2)]), 'all checks down');
        $this->assertSame('warning', $this->compute([$this->check('ping', 'up')], null, 1), 'open alert');
        $this->assertSame('up', $this->compute([$this->check('ping', 'up', 0, 0), $this->check('tcp', 'up')]), 'disabled checks ignored');
    }

    public function testAgentHeartbeat(): void
    {
        $fresh = ['revoked_at' => null, 'last_heartbeat_at' => gmdate('Y-m-d H:i:s'), 'report_interval' => 60];
        $stale = ['revoked_at' => null, 'last_heartbeat_at' => gmdate('Y-m-d H:i:s', time() - 3600), 'report_interval' => 60];
        $this->assertSame('up', $this->compute([], $fresh));
        $this->assertSame('down', $this->compute([], $stale));
        $this->assertSame('warning', $this->compute([$this->check('ping', 'up')], $stale));
    }
}
