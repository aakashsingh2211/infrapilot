<?php

declare(strict_types=1);

namespace InfraPilot\Controllers;

use InfraPilot\Alerts\AlertEngine;
use InfraPilot\Core\Audit;
use InfraPilot\Core\Auth;
use InfraPilot\Core\Config;
use InfraPilot\Core\Crypto;
use InfraPilot\Core\Database;
use InfraPilot\Core\HttpException;
use InfraPilot\Core\RateLimiter;
use InfraPilot\Core\Response;
use InfraPilot\Core\Settings;
use InfraPilot\Core\Validator;
use InfraPilot\Services\AgentService;

/**
 * REST API v1.
 *  - User endpoints authenticate with a personal API token (ipk_...).
 *  - Agent endpoints authenticate with a per-device agent token (ipa_...).
 */
final class ApiController extends Controller
{
    public function health(): Response
    {
        $db = true;
        try {
            Database::value('SELECT 1');
        } catch (\Throwable) {
            $db = false;
        }
        return Response::json(['status' => $db ? 'ok' : 'degraded', 'database' => $db, 'installed' => Config::isInstalled()], $db ? 200 : 503);
    }

    // ---- user API --------------------------------------------------------

    private function userAuth(string $minRole = 'viewer'): array
    {
        if (Settings::get('api_enabled', '1') !== '1') {
            throw new HttpException(403, 'The API is disabled in Settings.');
        }
        $token = $this->req->bearerToken();
        if ($token === null || !str_starts_with($token, 'ipk_')) {
            throw new HttpException(401, 'Missing or invalid API token. Send "Authorization: Bearer ipk_...".');
        }
        $row = Database::one(
            'SELECT t.id AS token_id, u.id, u.name, u.email, u.role, u.active FROM api_tokens t JOIN users u ON u.id = t.user_id
             WHERE t.token_hash = ? AND t.revoked_at IS NULL',
            [Crypto::tokenHash($token)]
        );
        if ($row === null || (int) $row['active'] !== 1) {
            throw new HttpException(401, 'Invalid or revoked API token.');
        }
        if (!RateLimiter::hit('api:' . $row['token_id'], max(10, Settings::int('api_rate_limit')), 60)) {
            throw new HttpException(429, 'Rate limit exceeded. Try again in a minute.');
        }
        Database::update('api_tokens', ['last_used_at' => now_utc()], 'id = ?', [$row['token_id']]);
        Auth::setUser($row);
        if (!Auth::can($minRole)) {
            throw new HttpException(403, 'Your role does not allow this action.');
        }
        return $row;
    }

    public function status(): Response
    {
        $this->userAuth();
        $stats = DashboardController::stats();
        return Response::json([
            'devices' => $stats['counts'],
            'availability_24h' => $stats['availability'],
            'open_alerts' => $stats['alerts'],
            'version' => IP_VERSION,
            'generated_at' => gmdate('c'),
        ]);
    }

    public function devices(): Response
    {
        $this->userAuth();
        $rows = Database::all('SELECT id, name, hostname, ip_address, device_type, location, department, os, device_group, tags, status, last_seen_at, monitoring_enabled FROM devices ORDER BY name');
        return Response::json(['data' => array_map([self::class, 'castDevice'], $rows)]);
    }

    public function device(int $id): Response
    {
        $this->userAuth();
        $d = Database::one('SELECT id, name, hostname, ip_address, device_type, location, department, os, device_group, tags, status, last_seen_at, monitoring_enabled FROM devices WHERE id = ?', [$id]);
        if ($d === null) {
            throw new HttpException(404, 'Device not found');
        }
        $checks = Database::all('SELECT id, type, target, port, interval_seconds, enabled, last_status, last_message, last_response_ms, last_checked_at FROM checks WHERE device_id = ?', [$id]);
        $metrics = Database::one('SELECT cpu_percent, mem_percent, uptime_seconds, created_at FROM metrics WHERE device_id = ? ORDER BY id DESC LIMIT 1', [$id]);
        $disks = Database::all('SELECT mount, total_gb, used_gb, used_percent, source, updated_at FROM device_disks WHERE device_id = ?', [$id]);
        return Response::json(['data' => self::castDevice($d) + ['checks' => $checks, 'latest_metrics' => $metrics, 'disks' => $disks]]);
    }

    public function createDevice(): Response
    {
        $this->userAuth('operator');
        $p = array_map(static fn ($v) => is_scalar($v) ? (string) $v : '', $this->req->json());
        $v = new Validator($p);
        $v->required('name', 'name')->max('name', 120, 'name')->ip('ip_address', 'ip_address')->host('hostname', 'hostname');
        if (isset($p['device_type'])) {
            $v->in('device_type', array_keys(DeviceController::TYPES), 'device_type');
        }
        if (!$v->ok()) {
            return Response::json(['error' => 'Validation failed', 'fields' => $v->errors], 422);
        }
        $data = ['created_at' => now_utc(), 'updated_at' => now_utc()];
        foreach (['name', 'hostname', 'ip_address', 'device_type', 'location', 'department', 'os', 'device_group', 'tags'] as $f) {
            $data[$f] = ($p[$f] ?? '') !== '' ? mb_substr($p[$f], 0, 120) : null;
        }
        $data['device_type'] ??= 'server';
        $id = Database::insert('devices', $data);
        if (($p['ping'] ?? '') === '1' || ($p['ping'] ?? '') === 'true') {
            $target = $data['ip_address'] ?: $data['hostname'];
            if ($target) {
                DeviceController::insertCheckStatic($id, 'ping', $target, null, []);
            }
        }
        Audit::log('device.create', 'device', $id, ['name' => $data['name'], 'via' => 'api']);
        return Response::json(['data' => ['id' => $id] + $data], 201);
    }

    public function alerts(): Response
    {
        $this->userAuth();
        $status = $this->req->str('status', 'active');
        $where = $status === 'all' ? '' : ($status === 'active' ? "WHERE a.status <> 'resolved'" : 'WHERE a.status = ?');
        $params = in_array($status, ['open', 'acknowledged', 'resolved'], true) ? [$status] : [];
        if ($params === [] && !in_array($status, ['all', 'active'], true)) {
            $where = "WHERE a.status <> 'resolved'";
        }
        $rows = Database::all("SELECT a.id, a.device_id, d.name AS device_name, a.type, a.severity, a.title, a.message, a.status, a.created_at, a.acknowledged_at, a.resolved_at
                               FROM alerts a LEFT JOIN devices d ON d.id = a.device_id $where ORDER BY a.created_at DESC LIMIT 500", $params);
        return Response::json(['data' => $rows]);
    }

    public function ackAlert(int $id): Response
    {
        $u = $this->userAuth('operator');
        $ok = (new AlertEngine())->acknowledge($id, (int) $u['id']);
        if ($ok) {
            Audit::log('alert.acknowledge', 'alert', $id, ['via' => 'api']);
        }
        return Response::json(['acknowledged' => $ok], $ok ? 200 : 409);
    }

    // ---- agent API -------------------------------------------------------

    private function agentAuth(): array
    {
        if (RateLimiter::tooMany('agent-bad:' . $this->req->ip(), 30, 300)) {
            throw new HttpException(429, 'Too many failed attempts');
        }
        $agent = AgentService::findByToken($this->req->bearerToken());
        if ($agent === null) {
            RateLimiter::hit('agent-bad:' . $this->req->ip(), 30, 300);
            throw new HttpException(401, 'Invalid agent token');
        }
        if (!RateLimiter::hit('agent:' . $agent['id'], 30, 60)) {
            throw new HttpException(429, 'Too many requests');
        }
        if (strlen($this->req->body()) > 65536) {
            throw new HttpException(413, 'Payload too large');
        }
        return $agent;
    }

    public function agentReport(): Response
    {
        $agent = $this->agentAuth();
        [$data, $error] = AgentService::validateReport($this->req->json());
        if ($data === null) {
            return Response::json(['error' => $error], 422);
        }
        (new AgentService(new AlertEngine()))->ingest($agent, $data, $this->req->ip());
        return Response::json(['ok' => true, 'device_id' => (int) $agent['device_id'], 'next_report_seconds' => (int) $agent['report_interval']]);
    }

    public function backupReport(): Response
    {
        $agent = $this->agentAuth();
        $error = (new AgentService(new AlertEngine()))->backupReport($agent, $this->req->json());
        return $error ? Response::json(['error' => $error], 422) : Response::json(['ok' => true]);
    }

    // ---- agent script downloads -----------------------------------------

    public function downloadLinuxAgent(): Response
    {
        return new Response((string) file_get_contents(IP_ROOT . '/agents/linux/infrapilot-agent.sh'), 200, [
            'Content-Type' => 'text/x-shellscript; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="infrapilot-agent.sh"',
        ]);
    }

    public function downloadWindowsAgent(): Response
    {
        return new Response((string) file_get_contents(IP_ROOT . '/agents/windows/InfraPilot-Agent.ps1'), 200, [
            'Content-Type' => 'text/plain; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="InfraPilot-Agent.ps1"',
        ]);
    }

    public static function castDevice(array $d): array
    {
        $d['id'] = (int) $d['id'];
        $d['monitoring_enabled'] = (bool) $d['monitoring_enabled'];
        return $d;
    }
}
