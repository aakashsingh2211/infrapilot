<?php

declare(strict_types=1);

namespace InfraPilot\Tests\Unit;

use InfraPilot\Monitoring\Checks\DnsCheck;
use InfraPilot\Monitoring\Checks\HttpCheck;
use InfraPilot\Monitoring\Checks\PingCheck;
use InfraPilot\Monitoring\Checks\SnmpCheck;
use InfraPilot\Monitoring\Checks\TcpCheck;
use PHPUnit\Framework\TestCase;

final class ChecksParsingTest extends TestCase
{
    public function testPingParsesLinuxOutput(): void
    {
        $out = "3 packets transmitted, 3 received, 0% packet loss, time 402ms\nrtt min/avg/max/mdev = 0.031/0.045/0.061/0.012 ms";
        $this->assertSame([0.0, 0.045], PingCheck::parse($out));
    }

    public function testPingParsesWindowsOutput(): void
    {
        $out = "Packets: Sent = 4, Received = 3, Lost = 1 (25% loss),\nMinimum = 1ms, Maximum = 3ms, Average = 2ms";
        $this->assertSame([25.0, 2.0], PingCheck::parse($out));
    }

    public function testPingRejectsOptionInjection(): void
    {
        $r = (new PingCheck())->run(['target' => '-f', 'port' => null, 'timeout_seconds' => 1, 'params' => []]);
        $this->assertSame('unknown', $r->status);
    }

    public function testPingCommandEscapesHost(): void
    {
        $cmd = PingCheck::command('192.0.2.1', 3, 2);
        if ($cmd === null) {
            $this->markTestSkipped('ping binary not installed');
        }
        $this->assertStringContainsString("'192.0.2.1'", $cmd);
    }

    public function testHttpExpectedRange(): void
    {
        $this->assertSame([200, 399], HttpCheck::expectedRange('200-399'));
        $this->assertSame([204, 204], HttpCheck::expectedRange('204'));
        $this->assertSame([200, 399], HttpCheck::expectedRange('garbage'));
    }

    public function testHttpRejectsNonHttpSchemes(): void
    {
        foreach (['file:///etc/passwd', 'gopher://x', 'ftp://x'] as $url) {
            $r = (new HttpCheck())->run(['target' => $url, 'port' => null, 'timeout_seconds' => 1, 'params' => []]);
            $this->assertSame('unknown', $r->status, $url);
        }
    }

    public function testCertDaysLeft(): void
    {
        $exp = gmdate('M d H:i:s Y', time() + 10 * 86400 + 60) . ' GMT';
        $this->assertSame(10, HttpCheck::certDaysLeft([['Expire date' => $exp]]));
        $this->assertNull(HttpCheck::certDaysLeft([]));
    }

    public function testDnsQueryPacketAndResponseParsing(): void
    {
        $q = DnsCheck::buildQuery(0x1234, 'www.example.com', 1);
        $this->assertSame("\x12\x34", substr($q, 0, 2));
        $this->assertStringContainsString("\x03www\x07example\x03com\x00", $q);

        // Build a response: header + question + 1 A answer (compressed name pointer 0xC00C)
        $question = substr($q, 12);
        $resp = pack('nnnnnn', 0x1234, 0x8180, 1, 1, 0, 0) . $question
            . "\xC0\x0C" . pack('nnNn', 1, 1, 300, 4) . inet_pton('192.0.2.44');
        $this->assertSame(['192.0.2.44'], DnsCheck::parseResponse($resp, 0x1234, 1));
    }

    public function testDnsNxdomainAndIdMismatch(): void
    {
        $nx = pack('nnnnnn', 7, 0x8183, 0, 0, 0, 0);
        $this->assertSame([], DnsCheck::parseResponse($nx, 7, 1));
        $this->expectException(\RuntimeException::class);
        DnsCheck::parseResponse($nx, 8, 1);
    }

    public function testSnmpStorageParsing(): void
    {
        $walk = [
            '.1.3.6.1.2.1.25.2.3.1.3.1' => 'Physical memory', '.1.3.6.1.2.1.25.2.3.1.4.1' => '1024', '.1.3.6.1.2.1.25.2.3.1.5.1' => '1000', '.1.3.6.1.2.1.25.2.3.1.6.1' => '500',
            '.1.3.6.1.2.1.25.2.3.1.3.31' => 'STRING: "/volume1"', '.1.3.6.1.2.1.25.2.3.1.4.31' => 'INTEGER: 4096 Bytes', '.1.3.6.1.2.1.25.2.3.1.5.31' => '2621440', '.1.3.6.1.2.1.25.2.3.1.6.31' => '1966080',
        ];
        $disks = SnmpCheck::parseStorage($walk);
        $this->assertCount(1, $disks);
        $this->assertSame('/volume1', $disks[0]['mount']);
        $this->assertSame(10.0, $disks[0]['total_gb']);
        $this->assertSame(75.0, $disks[0]['used_percent']);
    }

    public function testTcpDetectsOpenAndClosedPorts(): void
    {
        $server = stream_socket_server('tcp://127.0.0.1:0');
        $port = (int) substr(strrchr(stream_socket_get_name($server, false), ':'), 1);
        $up = (new TcpCheck())->run(['target' => '127.0.0.1', 'port' => $port, 'timeout_seconds' => 2, 'params' => []]);
        $this->assertSame('up', $up->status);
        fclose($server);
        $down = (new TcpCheck())->run(['target' => '127.0.0.1', 'port' => $port, 'timeout_seconds' => 1, 'params' => []]);
        $this->assertSame('down', $down->status);
    }
}
