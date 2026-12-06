<?php

declare(strict_types=1);

/**
 * Network discovery (ping sweep) for a subnet you own — /24 or smaller.
 *   php bin/discover.php 192.168.10.0/24            # list responding hosts
 *   php bin/discover.php 192.168.10.0/24 --add      # add new hosts as devices with a ping check
 * Only scan networks you are authorised to scan.
 */
require __DIR__ . '/_cli.php';
cli_require_installed();

use InfraPilot\Controllers\DeviceController;
use InfraPilot\Core\Database;

$a = cli_args($_SERVER['argv'] ?? []);
$cidr = $a['_'][0] ?? '';
if (!preg_match('#^(\d{1,3}(?:\.\d{1,3}){3})/(\d{1,2})$#', $cidr, $m) || !filter_var($m[1], FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) || (int) $m[2] < 24 || (int) $m[2] > 32) {
    fwrite(STDERR, "Usage: php bin/discover.php <IPv4 network>/<24-32> [--add]\n");
    exit(1);
}
$bits = (int) $m[2];
$base = ip2long($m[1]) & (-1 << (32 - $bits));
$count = 1 << (32 - $bits);
$hosts = [];
for ($i = ($count > 2 ? 1 : 0); $i < ($count > 2 ? $count - 1 : $count); $i++) {
    $hosts[] = long2ip($base + $i);
}
$found = [];
foreach (array_chunk($hosts, 32) as $chunk) {
    $procs = [];
    foreach ($chunk as $ip) {
        $cmd = InfraPilot\Monitoring\Checks\PingCheck::command($ip, 1, 1);
        if ($cmd === null) {
            fwrite(STDERR, "ping binary not available\n");
            exit(1);
        }
        $procs[$ip] = proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        $procs[$ip . '#'] = $pipes;
    }
    foreach ($chunk as $ip) {
        $out = stream_get_contents($procs[$ip . '#'][1]);
        fclose($procs[$ip . '#'][1]);
        fclose($procs[$ip . '#'][2]);
        proc_close($procs[$ip]);
        [$loss] = InfraPilot\Monitoring\Checks\PingCheck::parse((string) $out);
        if ($loss !== null && $loss < 100) {
            $name = gethostbyaddr($ip);
            $found[$ip] = $name !== false && $name !== $ip ? $name : null;
        }
    }
}
$added = 0;
foreach ($found as $ip => $name) {
    $exists = Database::value('SELECT id FROM devices WHERE ip_address = ?', [$ip]);
    printf("%-16s %-40s %s\n", $ip, $name ?? '-', $exists ? '(already monitored)' : '');
    if (isset($a['add']) && !$exists) {
        $id = Database::insert('devices', ['name' => $name ?? $ip, 'hostname' => $name, 'ip_address' => $ip, 'device_type' => 'other', 'tags' => 'discovered', 'created_at' => now_utc(), 'updated_at' => now_utc()]);
        DeviceController::insertCheckStatic($id, 'ping', $ip, null, []);
        $added++;
    }
}
printf("%d host(s) responded%s.\n", count($found), isset($a['add']) ? ", $added added" : '');
