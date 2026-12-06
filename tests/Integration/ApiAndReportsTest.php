<?php

declare(strict_types=1);

namespace InfraPilot\Tests\Integration;

use InfraPilot\App;
use InfraPilot\Controllers\DeviceController;
use InfraPilot\Core\Auth;
use InfraPilot\Core\Crypto;
use InfraPilot\Core\Database;
use InfraPilot\Core\Request;
use InfraPilot\Services\AgentService;
use InfraPilot\Services\BackupService;
use InfraPilot\Services\ReportService;

final class ApiAndReportsTest extends DatabaseTestCase
{
    private function token(string $role): string
    {
        $uid = Auth::createUser('U ' . $role, $role . '@example.com', 'Secure-Pass-1', $role);
        $t = 'ipk_' . random_token();
        Database::insert('api_tokens', ['user_id' => $uid, 'name' => 't', 'token_hash' => Crypto::tokenHash($t), 'token_prefix' => substr($t, 0, 10), 'created_at' => now_utc()]);
        return $t;
    }

    private function call(string $method, string $path, ?string $token = null, ?array $json = null): array
    {
        $server = ['REMOTE_ADDR' => '192.0.2.200'];
        if ($token !== null) {
            $server['HTTP_AUTHORIZATION'] = 'Bearer ' . $token;
        }
        $req = new Request($method, $path, [], [], $server, [], $json !== null ? json_encode($json) : '');
        $res = App::handle($req);
        Auth::setUser(null);
        return [$res->status, json_decode($res->body, true)];
    }

    public function testApiAuthenticationAndRoles(): void
    {
        $viewer = $this->token('viewer');
        $operator = $this->token('operator');
        $this->assertSame(401, $this->call('GET', '/api/v1/devices')[0]);
        $this->assertSame(401, $this->call('GET', '/api/v1/devices', 'ipk_bogus')[0]);
        $this->assertSame(200, $this->call('GET', '/api/v1/status', $viewer)[0]);
        $this->assertSame(403, $this->call('POST', '/api/v1/devices', $viewer, ['name' => 'x'])[0]);
        [$code, $body] = $this->call('POST', '/api/v1/devices', $operator, ['name' => 'Edge router', 'ip_address' => '198.51.100.1', 'device_type' => 'router', 'ping' => '1']);
        $this->assertSame(201, $code);
        $this->assertSame(1, (int) Database::value("SELECT COUNT(*) FROM checks WHERE type = 'ping'"));
        [$code, $body] = $this->call('GET', '/api/v1/devices/' . $body['data']['id'], $viewer);
        $this->assertSame('Edge router', $body['data']['name']);
        $this->assertSame(422, $this->call('POST', '/api/v1/devices', $operator, ['name' => 'Bad', 'ip_address' => '300.0.0.1'])[0]);
        $this->assertSame(404, $this->call('GET', '/api/v1/devices/9999', $viewer)[0]);
    }

    public function testAgentEndpoint(): void
    {
        $dev = $this->device();
        $token = AgentService::issueToken($dev);
        $this->assertSame(401, $this->call('POST', '/api/v1/agent/report', 'ipa_invalid', ['cpu_percent' => 1])[0]);
        $this->assertSame(422, $this->call('POST', '/api/v1/agent/report', $token, ['cpu_percent' => 'x'])[0]);
        [$code, $body] = $this->call('POST', '/api/v1/agent/report', $token, ['cpu_percent' => 12.5, 'mem_percent' => 40, 'platform' => 'windows']);
        $this->assertSame(200, $code);
        $this->assertSame($dev, $body['device_id']);
        $this->assertSame(12.5, (float) Database::value('SELECT cpu_percent FROM metrics'));
        $this->assertSame(200, $this->call('POST', '/api/v1/agent/backup', $token, ['job' => 'nightly', 'status' => 'success'])[0]);
    }

    public function testUserTokenCannotBeUsedAsAgentToken(): void
    {
        $viewer = $this->token('viewer');
        $this->assertSame(401, $this->call('POST', '/api/v1/agent/report', $viewer, ['cpu_percent' => 1])[0]);
    }

    public function testCsvImport(): void
    {
        $csv = "name,ip_address,device_type,location,tags,checks\n"
            . "SW-01,198.51.100.2,switch,HQ,core,ping;tcp:22\n"
            . "WEB,203.0.113.10,website,Cloud,,http:https://www.example.com\n"
            . "Bad,999.0.0.1,server,,,\n"
            . "SW-01,198.51.100.3,switch,,,\n"
            . "=cmd|' /C calc'!A0,192.0.2.7,unknown-type,,,\n";
        [$created, $skipped] = DeviceController::importCsv($csv);
        $this->assertSame(3, $created);
        $this->assertSame(2, $skipped);
        $this->assertSame(3, (int) Database::value('SELECT COUNT(*) FROM checks'));
        $this->assertSame('other', Database::value("SELECT device_type FROM devices WHERE ip_address = '192.0.2.7'"));
    }

    public function testAvailabilityReport(): void
    {
        $dev = $this->device(['name' => 'R1']);
        $cid = Database::insert('checks', ['device_id' => $dev, 'type' => 'ping', 'target' => 'x', 'created_at' => now_utc(), 'updated_at' => now_utc()]);
        foreach (['up', 'up', 'up', 'down'] as $s) {
            Database::insert('check_results', ['check_id' => $cid, 'status' => $s, 'response_ms' => 10, 'created_at' => gmdate('Y-m-d H:i:s', time() - 60)]);
        }
        $rows = ReportService::deviceAvailability(gmdate('Y-m-d H:i:s', time() - 3600), now_utc());
        $this->assertSame(75.0, (float) $rows[0]['availability']);
        $summary = ReportService::summary(gmdate('Y-m-d H:i:s', time() - 3600), now_utc());
        $this->assertSame(75.0, $summary['availability']);
        $this->assertStringContainsString('Availability: 75.00%', ReportService::dailyText('Test Org'));
    }

    public function testBackupAndRestoreRoundTrip(): void
    {
        $dir = sys_get_temp_dir() . '/ip-backup-' . bin2hex(random_bytes(3));
        putenv('BACKUP_DIR=' . $dir);
        try {
            $this->device(['name' => "O'Brien \"quoted\"\nnewline;"]);
            $file = BackupService::create();
            $this->assertFileExists($file);
            Database::run('DELETE FROM devices');
            BackupService::restore($file);
            $this->assertSame("O'Brien \"quoted\"\nnewline;", Database::value('SELECT name FROM devices'));
        } finally {
            putenv('BACKUP_DIR');
            array_map('unlink', glob($dir . '/*') ?: []);
            @rmdir($dir);
        }
    }

    public function testHealthEndpoint(): void
    {
        [$code, $body] = $this->call('GET', '/api/v1/../../health');
        $this->assertContains($code, [404, 302, 200]);
    }
}
