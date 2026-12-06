<?php

declare(strict_types=1);

namespace InfraPilot\Tests\Unit;

use InfraPilot\Services\AgentService;
use PHPUnit\Framework\TestCase;

final class AgentPayloadTest extends TestCase
{
    public function testNormalisesAndClampsValues(): void
    {
        [$d, $err] = AgentService::validateReport([
            'cpu_percent' => 150, 'mem_percent' => '42.567', 'uptime_seconds' => -5, 'platform' => 'solaris',
            'disks' => [
                ['mount' => "/data\x07", 'total_gb' => 100, 'used_gb' => 250],
                ['mount' => '/zero', 'total_gb' => 0, 'used_gb' => 0],
                ['mount' => '/bad', 'total_gb' => 'x', 'used_gb' => 1],
                'not-an-array',
            ],
        ]);
        $this->assertNull($err);
        $this->assertSame(100.0, $d['cpu_percent']);
        $this->assertSame(42.57, $d['mem_percent']);
        $this->assertSame(0, $d['uptime_seconds']);
        $this->assertNull($d['platform']);
        $this->assertCount(1, $d['disks']);
        $this->assertSame('/data', $d['disks'][0]['mount']);
        $this->assertSame(100.0, $d['disks'][0]['used_percent']);
    }

    public function testRejectsNonNumericMetrics(): void
    {
        [$d, $err] = AgentService::validateReport(['cpu_percent' => 'DROP TABLE']);
        $this->assertNull($d);
        $this->assertNotNull($err);
    }
}
