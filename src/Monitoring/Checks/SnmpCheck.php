<?php

declare(strict_types=1);

namespace InfraPilot\Monitoring\Checks;

use InfraPilot\Core\Validator;
use InfraPilot\Monitoring\CheckResult;

/**
 * SNMP v2c check (beta).
 *  - mode "get":     read one OID (default sysUpTime) and report its value.
 *  - mode "storage": walk HOST-RESOURCES-MIB hrStorageTable to collect disk/volume
 *                    usage — works with most NAS devices (Synology, QNAP, TrueNAS)
 *                    and Linux/Windows hosts running an SNMP agent.
 * Uses the PHP snmp extension when present, otherwise the net-snmp CLI tools.
 */
final class SnmpCheck implements CheckInterface
{
    public const SYS_UPTIME = '1.3.6.1.2.1.1.3.0';
    private const HR_STORAGE = '1.3.6.1.2.1.25.2.3.1';

    public function run(array $check): CheckResult
    {
        $host = $check['target'];
        if (!Validator::isHost($host) || str_starts_with($host, '-')) {
            return CheckResult::unknown('Invalid host');
        }
        $p = $check['params'];
        $community = (string) ($p['community'] ?? 'public');
        $timeout = max(1, min(30, (int) $check['timeout_seconds']));
        $mode = ($p['mode'] ?? 'get') === 'storage' ? 'storage' : 'get';
        $start = hrtime(true);

        try {
            if ($mode === 'get') {
                $oid = (string) ($p['oid'] ?? self::SYS_UPTIME);
                if (!preg_match('/^\.?[0-9]+(\.[0-9]+)+$/', $oid)) {
                    return CheckResult::unknown('Invalid OID');
                }
                $value = self::get($host, $community, $oid, $timeout);
                $ms = round((hrtime(true) - $start) / 1e6, 2);
                return CheckResult::up('SNMP ' . $oid . ' = ' . substr($value, 0, 120), $ms);
            }
            $walk = self::walk($host, $community, self::HR_STORAGE, $timeout);
            $ms = round((hrtime(true) - $start) / 1e6, 2);
            $disks = self::parseStorage($walk);
            if ($disks === []) {
                return CheckResult::warning('SNMP reachable but no storage volumes reported', $ms);
            }
            $worst = max(array_column($disks, 'used_percent'));
            return CheckResult::up(sprintf('%d volumes, fullest %.1f%%', count($disks), $worst), $ms, null, ['disks' => $disks]);
        } catch (\RuntimeException $e) {
            return CheckResult::down($e->getMessage(), round((hrtime(true) - $start) / 1e6, 2));
        }
    }

    public static function available(): bool
    {
        return function_exists('snmp2_get') || is_executable('/usr/bin/snmpget');
    }

    private static function get(string $host, string $community, string $oid, int $timeout): string
    {
        if (function_exists('snmp2_get')) {
            $v = @snmp2_get($host, $community, $oid, $timeout * 1_000_000, 1);
            if ($v === false) {
                throw new \RuntimeException('No SNMP response');
            }
            return (string) $v;
        }
        if (!is_executable('/usr/bin/snmpget')) {
            throw new \RuntimeException('SNMP support not installed (php-snmp or snmp tools)');
        }
        $cmd = sprintf('/usr/bin/snmpget -v2c -c %s -t %d -r 1 -Oqv %s %s 2>&1', escapeshellarg($community), $timeout, escapeshellarg($host), escapeshellarg($oid));
        exec($cmd, $out, $code);
        if ($code !== 0 || $out === []) {
            throw new \RuntimeException('No SNMP response');
        }
        return trim(implode(' ', $out));
    }

    /** @return array<string,string> numeric OID => value */
    private static function walk(string $host, string $community, string $oid, int $timeout): array
    {
        if (function_exists('snmp2_real_walk')) {
            snmp_set_oid_output_format(SNMP_OID_OUTPUT_NUMERIC);
            snmp_set_valueretrieval(SNMP_VALUE_PLAIN);
            $r = @snmp2_real_walk($host, $community, $oid, $timeout * 1_000_000, 1);
            if ($r === false) {
                throw new \RuntimeException('No SNMP response');
            }
            return $r;
        }
        if (!is_executable('/usr/bin/snmpwalk')) {
            throw new \RuntimeException('SNMP support not installed (php-snmp or snmp tools)');
        }
        $cmd = sprintf('/usr/bin/snmpwalk -v2c -c %s -t %d -r 1 -On -Oq %s %s 2>&1', escapeshellarg($community), $timeout, escapeshellarg($host), escapeshellarg($oid));
        exec($cmd, $out, $code);
        if ($code !== 0) {
            throw new \RuntimeException('No SNMP response');
        }
        $r = [];
        foreach ($out as $line) {
            if (preg_match('/^(\.?[\d.]+)\s+(.*)$/', trim($line), $m)) {
                $r[$m[1]] = trim($m[2], '"');
            }
        }
        return $r;
    }

    /**
     * Turn an hrStorageTable walk into disk rows. Column 3=descr, 4=allocation
     * units, 5=size, 6=used. Only fixed-disk/network-disk style entries with a
     * non-zero size are kept; memory entries are skipped.
     */
    public static function parseStorage(array $walk): array
    {
        $cols = [];
        foreach ($walk as $oid => $value) {
            if (preg_match('/1\.3\.6\.1\.2\.1\.25\.2\.3\.1\.(\d+)\.(\d+)$/', (string) $oid, $m)) {
                $cols[(int) $m[2]][(int) $m[1]] = is_string($value) ? trim(preg_replace('/^[A-Za-z0-9-]+:\s*/', '', $value) ?? '', '" ') : (string) $value;
            }
        }
        $disks = [];
        foreach ($cols as $row) {
            $descr = (string) ($row[3] ?? '');
            $unit = (int) preg_replace('/\D/', '', (string) ($row[4] ?? '0'));
            $size = (float) ($row[5] ?? 0);
            $used = (float) ($row[6] ?? 0);
            if ($size <= 0 || $unit <= 0 || preg_match('/memory|swap|buffers|cached|shared/i', $descr)) {
                continue;
            }
            $totalGb = $size * $unit / 1073741824;
            if ($totalGb < 0.1) {
                continue;
            }
            $disks[] = [
                'mount' => substr($descr, 0, 120),
                'total_gb' => round($totalGb, 2),
                'used_gb' => round($used * $unit / 1073741824, 2),
                'used_percent' => round($used / $size * 100, 2),
            ];
        }
        return $disks;
    }
}
