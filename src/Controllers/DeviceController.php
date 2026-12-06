<?php

declare(strict_types=1);

namespace InfraPilot\Controllers;

use InfraPilot\Alerts\AlertEngine;
use InfraPilot\Core\Audit;
use InfraPilot\Core\Auth;
use InfraPilot\Core\Config;
use InfraPilot\Core\Database;
use InfraPilot\Core\Response;
use InfraPilot\Core\Session;
use InfraPilot\Core\Settings;
use InfraPilot\Core\Validator;
use InfraPilot\Monitoring\CheckRunner;
use InfraPilot\Monitoring\DeviceStatus;
use InfraPilot\Services\AgentService;

final class DeviceController extends Controller
{
    public const TYPES = [
        'server' => 'Server', 'virtual_machine' => 'Virtual machine', 'workstation' => 'Workstation',
        'switch' => 'Switch', 'router' => 'Router', 'firewall' => 'Firewall', 'access_point' => 'Access point',
        'nas' => 'NAS / Storage', 'printer' => 'Printer', 'ups' => 'UPS', 'camera' => 'IP camera',
        'website' => 'Website / Service', 'other' => 'Other',
    ];
    private const FIELDS = ['name', 'hostname', 'ip_address', 'device_type', 'location', 'department', 'os', 'device_group', 'tags', 'notes'];

    public function index(): Response
    {
        $where = [];
        $params = [];
        $q = $this->req->str('q');
        if ($q !== '') {
            $where[] = '(d.name LIKE ? OR d.hostname LIKE ? OR d.ip_address LIKE ? OR d.tags LIKE ? OR d.location LIKE ?)';
            $like = '%' . addcslashes($q, '%_\\') . '%';
            array_push($params, $like, $like, $like, $like, $like);
        }
        foreach (['status' => ['up', 'down', 'warning', 'unknown', 'paused'], 'device_type' => array_keys(self::TYPES)] as $f => $allowed) {
            $v = $this->req->str($f);
            if ($v !== '' && in_array($v, $allowed, true)) {
                $where[] = "d.$f = ?";
                $params[] = $v;
            }
        }
        $group = $this->req->str('group');
        if ($group !== '') {
            $where[] = 'd.device_group = ?';
            $params[] = $group;
        }
        $sql = 'SELECT d.*, (SELECT COUNT(*) FROM checks c WHERE c.device_id = d.id) AS check_count,
                       (SELECT COUNT(*) FROM agents a WHERE a.device_id = d.id AND a.revoked_at IS NULL) AS has_agent,
                       (SELECT ROUND(AVG(c.last_response_ms),1) FROM checks c WHERE c.device_id = d.id) AS avg_ms
                FROM devices d' . ($where ? ' WHERE ' . implode(' AND ', $where) : '') . '
                ORDER BY FIELD(d.status, \'down\', \'warning\', \'unknown\', \'up\', \'paused\'), d.name';
        $devices = Database::all($sql, $params);
        $groups = Database::all("SELECT DISTINCT device_group FROM devices WHERE device_group IS NOT NULL AND device_group <> '' ORDER BY device_group");
        return $this->view('devices/index', [
            'title' => 'Devices',
            'devices' => $devices,
            'groups' => array_column($groups, 'device_group'),
            'filters' => ['q' => $q, 'status' => $this->req->str('status'), 'device_type' => $this->req->str('device_type'), 'group' => $group],
        ]);
    }

    public function create(): Response
    {
        return $this->view('devices/form', ['title' => 'Add device', 'device' => null]);
    }

    public function store(): Response
    {
        $errors = $this->validate();
        if ($errors) {
            return $this->back('/devices/create', $errors);
        }
        $data = $this->data();
        $data['created_at'] = $data['updated_at'] = now_utc();
        $id = Database::insert('devices', $data);

        // Convenience: create default checks requested on the form.
        $target = $data['ip_address'] ?: $data['hostname'];
        if ($target && ($this->req->post['add_ping'] ?? '') === '1') {
            $this->insertCheck($id, 'ping', $target, null, []);
        }
        Audit::log('device.create', 'device', $id, ['name' => $data['name']]);
        return $this->redirect('/devices/' . $id, 'success', 'Device added. Add checks or install an agent to start monitoring.');
    }

    public function show(int $id): Response
    {
        $device = Database::one('SELECT * FROM devices WHERE id = ?', [$id]) ?? $this->notFound();
        $checks = Database::all('SELECT * FROM checks WHERE device_id = ? ORDER BY type, id', [$id]);
        $agent = Database::one('SELECT * FROM agents WHERE device_id = ? AND revoked_at IS NULL ORDER BY id DESC LIMIT 1', [$id]);
        $since = gmdate('Y-m-d H:i:s', time() - 86400);
        $metrics = Database::all('SELECT cpu_percent, mem_percent, created_at FROM metrics WHERE device_id = ? AND created_at >= ? ORDER BY created_at', [$id, $since]);
        $latest = Database::one('SELECT * FROM metrics WHERE device_id = ? ORDER BY id DESC LIMIT 1', [$id]);
        $facts = Database::one('SELECT * FROM device_facts WHERE device_id = ?', [$id]);
        $disks = Database::all('SELECT * FROM device_disks WHERE device_id = ? ORDER BY mount', [$id]);
        $backups = Database::all('SELECT * FROM backup_jobs WHERE device_id = ? ORDER BY name', [$id]);
        $alerts = Database::all('SELECT * FROM alerts WHERE device_id = ? ORDER BY created_at DESC LIMIT 15', [$id]);
        $series = [];
        foreach ($checks as $c) {
            $series[$c['id']] = Database::all(
                "SELECT DATE_FORMAT(created_at, '%Y-%m-%d %H:%i:00') AS t, response_ms, status FROM check_results WHERE check_id = ? AND created_at >= ? ORDER BY created_at",
                [$c['id'], $since]
            );
        }
        $uptime = [];
        foreach ([1 => '24h', 7 => '7d', 30 => '30d'] as $days => $label) {
            $v = Database::value(
                "SELECT ROUND(100 * SUM(r.status IN ('up','warning')) / NULLIF(COUNT(*),0), 2) FROM check_results r JOIN checks c ON c.id = r.check_id
                 WHERE c.device_id = ? AND r.created_at >= ? AND r.status <> 'unknown'",
                [$id, gmdate('Y-m-d H:i:s', time() - $days * 86400)]
            );
            $uptime[$label] = $v !== null ? (float) $v : null;
        }
        return $this->view('devices/show', [
            'title' => $device['name'],
            'device' => $device,
            'checks' => $checks,
            'agent' => $agent,
            'metrics' => $metrics,
            'latest' => $latest,
            'facts' => $facts,
            'disks' => $disks,
            'backups' => $backups,
            'alerts' => $alerts,
            'series' => $series,
            'uptime' => $uptime,
            'newToken' => Session::get('new_agent_token_' . $id) ? (function () use ($id) {
                $t = Session::get('new_agent_token_' . $id);
                Session::forget('new_agent_token_' . $id);
                return $t;
            })() : null,
            'serverUrl' => rtrim((string) (Config::get('APP_URL') ?? ''), '/'),
            'snmpAvailable' => \InfraPilot\Monitoring\Checks\SnmpCheck::available(),
        ]);
    }

    public function edit(int $id): Response
    {
        $device = Database::one('SELECT * FROM devices WHERE id = ?', [$id]) ?? $this->notFound();
        return $this->view('devices/form', ['title' => 'Edit ' . $device['name'], 'device' => $device]);
    }

    public function update(int $id): Response
    {
        $device = Database::one('SELECT * FROM devices WHERE id = ?', [$id]) ?? $this->notFound();
        $errors = $this->validate();
        if ($errors) {
            return $this->back("/devices/$id/edit", $errors);
        }
        $data = $this->data();
        $data['monitoring_enabled'] = ($this->req->post['monitoring_enabled'] ?? '0') === '1' ? 1 : 0;
        $data['updated_at'] = now_utc();
        Database::update('devices', $data, 'id = ?', [$id]);
        DeviceStatus::recompute($id);
        Audit::log('device.update', 'device', $id, ['name' => $data['name'], 'monitoring' => $data['monitoring_enabled']]);
        return $this->redirect("/devices/$id", 'success', 'Device updated.');
    }

    public function destroy(int $id): Response
    {
        $device = Database::one('SELECT id, name FROM devices WHERE id = ?', [$id]) ?? $this->notFound();
        Database::run('DELETE FROM devices WHERE id = ?', [$id]);
        Audit::log('device.delete', 'device', $id, ['name' => $device['name']]);
        return $this->redirect('/devices', 'success', 'Device "' . $device['name'] . '" deleted.');
    }

    public function addCheck(int $id): Response
    {
        $device = Database::one('SELECT * FROM devices WHERE id = ?', [$id]) ?? $this->notFound();
        $p = $this->req->post;
        $type = (string) ($p['type'] ?? '');
        $target = trim((string) ($p['target'] ?? '')) ?: (string) ($device['ip_address'] ?: $device['hostname']);
        $v = new Validator(['type' => $type, 'interval' => (string) ($p['interval'] ?? '60'), 'timeout' => (string) ($p['timeout'] ?? '5'), 'port' => (string) ($p['port'] ?? '')]);
        $v->in('type', CheckRunner::TYPES, 'Check type')->intRange('interval', 10, 86400, 'Interval')->intRange('timeout', 1, 60, 'Timeout');
        $err = $v->errors;
        $port = null;
        $params = [];
        switch ($type) {
            case 'ping':
                if (!Validator::isHost($target)) {
                    $err['target'] = 'Ping target must be a hostname or IP.';
                }
                break;
            case 'tcp':
                $v->required('port', 'Port')->intRange('port', 1, 65535, 'Port');
                $err += $v->errors;
                $port = (int) ($p['port'] ?? 0);
                if (!Validator::isHost($target)) {
                    $err['target'] = 'TCP target must be a hostname or IP.';
                }
                break;
            case 'http':
                if (!preg_match('#^https?://#i', $target)) {
                    $target = 'https://' . $target;
                }
                if (filter_var($target, FILTER_VALIDATE_URL) === false) {
                    $err['target'] = 'Enter a valid URL.';
                }
                $params = [
                    'expected_status' => preg_match('/^\d{3}(-\d{3})?$/', (string) ($p['expected_status'] ?? '')) ? $p['expected_status'] : '200-399',
                    'keyword' => mb_substr((string) ($p['keyword'] ?? ''), 0, 200),
                    'verify_tls' => ($p['verify_tls'] ?? '1') === '0' ? '0' : '1',
                ];
                break;
            case 'dns':
                if (!Validator::isHost($target) || filter_var($target, FILTER_VALIDATE_IP)) {
                    $err['target'] = 'DNS target must be a hostname to resolve.';
                }
                $server = trim((string) ($p['dns_server'] ?? ''));
                if ($server !== '' && !filter_var($server, FILTER_VALIDATE_IP)) {
                    $err['dns_server'] = 'DNS server must be an IP address.';
                }
                $params = ['record_type' => ($p['record_type'] ?? 'A') === 'AAAA' ? 'AAAA' : 'A', 'server' => $server, 'expected' => mb_substr((string) ($p['expected'] ?? ''), 0, 200)];
                break;
            case 'snmp':
                if (!Validator::isHost($target)) {
                    $err['target'] = 'SNMP target must be a hostname or IP.';
                }
                $oid = trim((string) ($p['oid'] ?? ''));
                if ($oid !== '' && !preg_match('/^\.?[0-9]+(\.[0-9]+)+$/', $oid)) {
                    $err['oid'] = 'OID must be numeric (e.g. 1.3.6.1.2.1.1.3.0).';
                }
                $params = ['community' => mb_substr((string) ($p['community'] ?? 'public'), 0, 64) ?: 'public', 'mode' => ($p['snmp_mode'] ?? 'get') === 'storage' ? 'storage' : 'get', 'oid' => $oid ?: '1.3.6.1.2.1.1.3.0'];
                break;
        }
        if ($err) {
            Session::flash('error', implode(' ', $err));
            return $this->redirect("/devices/$id#checks");
        }
        $checkId = $this->insertCheck($id, $type, $target, $port, $params, (int) ($p['interval'] ?? 60), (int) ($p['timeout'] ?? 5));
        Audit::log('check.create', 'check', $checkId, ['device' => $id, 'type' => $type, 'target' => $target]);
        return $this->redirect("/devices/$id#checks", 'success', strtoupper($type) . ' check added. It will run on the next monitoring cycle.');
    }

    public function deleteCheck(int $id): Response
    {
        $check = Database::one('SELECT * FROM checks WHERE id = ?', [$id]) ?? $this->notFound();
        (new AlertEngine())->resolve('check:' . $id, 'Check deleted');
        Database::run('DELETE FROM checks WHERE id = ?', [$id]);
        DeviceStatus::recompute((int) $check['device_id']);
        Audit::log('check.delete', 'check', $id, ['type' => $check['type'], 'target' => $check['target']]);
        return $this->redirect('/devices/' . $check['device_id'] . '#checks', 'success', 'Check removed.');
    }

    public function toggleCheck(int $id): Response
    {
        $check = Database::one('SELECT * FROM checks WHERE id = ?', [$id]) ?? $this->notFound();
        $enabled = (int) $check['enabled'] === 1 ? 0 : 1;
        Database::update('checks', ['enabled' => $enabled, 'next_run_at' => null, 'updated_at' => now_utc()], 'id = ?', [$id]);
        if ($enabled === 0) {
            (new AlertEngine())->resolve('check:' . $id, 'Check paused');
        }
        DeviceStatus::recompute((int) $check['device_id']);
        Audit::log($enabled ? 'check.enable' : 'check.disable', 'check', $id);
        return $this->redirect('/devices/' . $check['device_id'] . '#checks', 'success', $enabled ? 'Check enabled.' : 'Check paused.');
    }

    public function runChecks(int $id): Response
    {
        Database::one('SELECT id FROM devices WHERE id = ?', [$id]) ?? $this->notFound();
        $runner = new CheckRunner(new AlertEngine());
        $n = 0;
        foreach (Database::all('SELECT * FROM checks WHERE device_id = ? AND enabled = 1 LIMIT 20', [$id]) as $c) {
            $runner->runOne($c);
            $n++;
        }
        return $this->redirect("/devices/$id#checks", 'success', "Ran $n check(s) now.");
    }

    public function issueAgent(int $id): Response
    {
        Database::one('SELECT id FROM devices WHERE id = ?', [$id]) ?? $this->notFound();
        $interval = max(30, min(3600, $this->req->int('interval', 60)));
        $token = AgentService::issueToken($id, $interval);
        Session::set('new_agent_token_' . $id, $token);
        Audit::log('agent.issue_token', 'device', $id);
        return $this->redirect("/devices/$id#agent", 'success', 'Agent token generated. Copy it now — it will not be shown again.');
    }

    public function revokeAgent(int $id): Response
    {
        Database::run('UPDATE agents SET revoked_at = ? WHERE device_id = ? AND revoked_at IS NULL', [now_utc(), $id]);
        (new AlertEngine())->resolve('agent:' . $id, 'Agent revoked');
        DeviceStatus::recompute($id);
        Audit::log('agent.revoke', 'device', $id);
        return $this->redirect("/devices/$id#agent", 'success', 'Agent token revoked.');
    }

    public function export(): Response
    {
        $rows = Database::all("SELECT d.*, GROUP_CONCAT(CONCAT(c.type, IF(c.type = 'tcp', CONCAT(':', c.port), IF(c.type IN ('http','dns'), CONCAT(':', c.target), ''))) ORDER BY c.id SEPARATOR ';') AS check_list
                               FROM devices d LEFT JOIN checks c ON c.device_id = d.id GROUP BY d.id ORDER BY d.name");
        Audit::log('device.export', 'device', null, ['count' => count($rows)]);
        return Response::csv('infrapilot-devices-' . gmdate('Ymd') . '.csv',
            ['name', 'hostname', 'ip_address', 'device_type', 'location', 'department', 'os', 'device_group', 'tags', 'status', 'checks'],
            array_map(static fn ($r) => [$r['name'], $r['hostname'], $r['ip_address'], $r['device_type'], $r['location'], $r['department'], $r['os'], $r['device_group'], $r['tags'], $r['status'], $r['check_list']], $rows)
        );
    }

    public function import(): Response
    {
        $file = $this->req->files['csv'] ?? null;
        if (!is_array($file) || ($file['error'] ?? 1) !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) {
            return $this->redirect('/devices', 'error', 'Choose a CSV file to import.');
        }
        if ($file['size'] > 1_048_576) {
            return $this->redirect('/devices', 'error', 'CSV file is too large (max 1 MB).');
        }
        [$created, $skipped, $messages] = self::importCsv((string) file_get_contents($file['tmp_name']));
        Audit::log('device.import', 'device', null, ['created' => $created, 'skipped' => $skipped]);
        Session::flash($created > 0 ? 'success' : 'warning', "Imported $created device(s), skipped $skipped." . ($messages ? ' ' . implode(' ', array_slice($messages, 0, 5)) : ''));
        return $this->redirect('/devices');
    }

    /** @return array{0:int,1:int,2:list<string>} */
    public static function importCsv(string $csv): array
    {
        $csv = preg_replace('/^\xEF\xBB\xBF/', '', $csv) ?? '';
        $lines = preg_split('/\r\n|\n|\r/', trim($csv)) ?: [];
        if (count($lines) < 2) {
            return [0, 0, ['The file has no data rows.']];
        }
        $header = array_map(static fn ($h) => strtolower(trim($h)), str_getcsv(array_shift($lines), ',', '"', '\\'));
        if (!in_array('name', $header, true)) {
            return [0, 0, ['Missing required "name" column.']];
        }
        $created = $skipped = 0;
        $messages = [];
        foreach (array_slice($lines, 0, 1000) as $n => $line) {
            if (trim($line) === '') {
                continue;
            }
            $cells = str_getcsv($line, ',', '"', '\\');
            $row = [];
            foreach ($header as $i => $h) {
                $row[$h] = ltrim(trim((string) ($cells[$i] ?? '')), "'");
            }
            $v = new Validator($row);
            $v->required('name', 'Name')->max('name', 120, 'Name')->ip('ip_address', 'IP')->host('hostname', 'Hostname');
            $type = $row['device_type'] ?? '';
            if (!isset(self::TYPES[$type])) {
                $row['device_type'] = 'other';
            }
            if (!$v->ok()) {
                $skipped++;
                $messages[] = 'Row ' . ($n + 2) . ': ' . reset($v->errors);
                continue;
            }
            if (Database::value('SELECT id FROM devices WHERE name = ?', [$row['name']])) {
                $skipped++;
                $messages[] = 'Row ' . ($n + 2) . ': "' . $row['name'] . '" already exists.';
                continue;
            }
            $data = ['created_at' => now_utc(), 'updated_at' => now_utc()];
            foreach (['name', 'hostname', 'ip_address', 'device_type', 'location', 'department', 'os', 'device_group', 'tags'] as $f) {
                $data[$f] = mb_substr((string) ($row[$f] ?? ''), 0, $f === 'tags' ? 255 : 120) ?: null;
            }
            $id = Database::insert('devices', $data);
            $target = $data['ip_address'] ?: $data['hostname'];
            foreach (array_filter(array_map('trim', explode(';', (string) ($row['checks'] ?? '')))) as $spec) {
                [$ctype, $arg] = array_pad(explode(':', $spec, 2), 2, '');
                $ctype = strtolower($ctype);
                if ($ctype === 'ping' && $target) {
                    self::insertCheckStatic($id, 'ping', $target, null, []);
                } elseif ($ctype === 'tcp' && $target && ctype_digit($arg) && (int) $arg >= 1 && (int) $arg <= 65535) {
                    self::insertCheckStatic($id, 'tcp', $target, (int) $arg, []);
                } elseif ($ctype === 'http' && filter_var($arg, FILTER_VALIDATE_URL) && preg_match('#^https?://#i', $arg)) {
                    self::insertCheckStatic($id, 'http', $arg, null, ['expected_status' => '200-399', 'verify_tls' => '1']);
                } elseif ($ctype === 'dns' && Validator::isHost($arg)) {
                    self::insertCheckStatic($id, 'dns', $arg, null, ['record_type' => 'A']);
                }
            }
            $created++;
        }
        return [$created, $skipped, $messages];
    }

    private function insertCheck(int $deviceId, string $type, string $target, ?int $port, array $params, int $interval = 0, int $timeout = 5): int
    {
        return self::insertCheckStatic($deviceId, $type, $target, $port, $params, $interval, $timeout);
    }

    public static function insertCheckStatic(int $deviceId, string $type, string $target, ?int $port, array $params, int $interval = 0, int $timeout = 5): int
    {
        $interval = $interval > 0 ? $interval : max(10, Settings::int('default_check_interval'));
        return Database::insert('checks', [
            'device_id' => $deviceId,
            'type' => $type,
            'target' => $target,
            'port' => $port,
            'params' => $params ? json_encode($params) : null,
            'interval_seconds' => $interval,
            'timeout_seconds' => $timeout,
            'enabled' => 1,
            'created_at' => now_utc(),
            'updated_at' => now_utc(),
        ]);
    }

    private function validate(): array
    {
        $v = new Validator($this->req->post);
        $v->required('name', 'Name')->max('name', 120, 'Name')
          ->host('hostname', 'Hostname')->ip('ip_address', 'IP address')
          ->in('device_type', array_keys(self::TYPES), 'Device type')
          ->max('location', 120, 'Location')->max('department', 120, 'Department')
          ->max('os', 120, 'Operating system')->max('device_group', 80, 'Group')
          ->max('tags', 255, 'Tags')->max('notes', 2000, 'Notes');
        return $v->errors;
    }

    private function data(): array
    {
        $d = [];
        foreach (self::FIELDS as $f) {
            $val = trim((string) ($this->req->post[$f] ?? ''));
            $d[$f] = $val === '' ? null : $val;
        }
        if ($d['tags'] !== null) {
            $d['tags'] = implode(', ', array_unique(array_filter(array_map('trim', explode(',', $d['tags'])))));
        }
        $d['device_type'] ??= 'server';
        return $d;
    }
}
