<?php

declare(strict_types=1);

namespace InfraPilot\Monitoring\Checks;

use InfraPilot\Core\Validator;
use InfraPilot\Monitoring\CheckResult;

/**
 * DNS resolution check. Resolves the target name either with the system
 * resolver or by querying a specific DNS server directly over UDP (useful for
 * watching your own internal DNS servers). Optionally verifies the answer.
 */
final class DnsCheck implements CheckInterface
{
    private const TYPES = ['A' => 1, 'AAAA' => 28];

    public function run(array $check): CheckResult
    {
        $name = rtrim($check['target'], '.');
        $p = $check['params'];
        $type = strtoupper((string) ($p['record_type'] ?? 'A'));
        if (!isset(self::TYPES[$type])) {
            $type = 'A';
        }
        if (!Validator::isHost($name) || filter_var($name, FILTER_VALIDATE_IP)) {
            return CheckResult::unknown('Target must be a hostname to resolve');
        }
        $server = trim((string) ($p['server'] ?? ''));
        $timeout = max(1, min(15, (int) $check['timeout_seconds']));
        $start = hrtime(true);
        try {
            if ($server !== '') {
                if (!filter_var($server, FILTER_VALIDATE_IP)) {
                    return CheckResult::unknown('DNS server must be an IP address');
                }
                $answers = self::query($server, $name, $type, $timeout);
            } else {
                $records = @dns_get_record($name, $type === 'A' ? DNS_A : DNS_AAAA) ?: [];
                $answers = array_values(array_filter(array_map(static fn ($r) => $r['ip'] ?? $r['ipv6'] ?? null, $records)));
            }
        } catch (\RuntimeException $e) {
            return CheckResult::down($e->getMessage(), round((hrtime(true) - $start) / 1e6, 2));
        }
        $ms = round((hrtime(true) - $start) / 1e6, 2);
        if ($answers === []) {
            return CheckResult::down("No $type record for $name", $ms);
        }
        $expected = array_filter(array_map('trim', explode(',', (string) ($p['expected'] ?? ''))));
        if ($expected !== [] && array_intersect($expected, $answers) === []) {
            return CheckResult::down('Unexpected answer: ' . implode(', ', array_slice($answers, 0, 4)), $ms);
        }
        return CheckResult::up("$name → " . implode(', ', array_slice($answers, 0, 4)) . " ({$ms} ms)", $ms);
    }

    /** Send a single DNS query over UDP and return the address answers. */
    public static function query(string $server, string $name, string $type, int $timeout): array
    {
        $id = random_int(0, 0xFFFF);
        $packet = self::buildQuery($id, $name, self::TYPES[$type]);
        $addr = filter_var($server, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) ? "udp://[$server]:53" : "udp://$server:53";
        $sock = @stream_socket_client($addr, $errno, $errstr, $timeout);
        if ($sock === false) {
            throw new \RuntimeException("Cannot reach DNS server $server");
        }
        stream_set_timeout($sock, $timeout);
        fwrite($sock, $packet);
        $resp = fread($sock, 4096);
        $meta = stream_get_meta_data($sock);
        fclose($sock);
        if ($resp === false || $resp === '' || $meta['timed_out']) {
            throw new \RuntimeException("DNS server $server did not respond");
        }
        return self::parseResponse($resp, $id, self::TYPES[$type]);
    }

    public static function buildQuery(int $id, string $name, int $qtype): string
    {
        $q = pack('nnnnnn', $id, 0x0100, 1, 0, 0, 0);
        foreach (explode('.', $name) as $label) {
            $q .= chr(strlen($label)) . $label;
        }
        return $q . "\0" . pack('nn', $qtype, 1);
    }

    public static function parseResponse(string $resp, int $id, int $qtype): array
    {
        if (strlen($resp) < 12) {
            throw new \RuntimeException('Truncated DNS response');
        }
        $h = unpack('nid/nflags/nqd/nan/nns/nar', substr($resp, 0, 12));
        if ($h['id'] !== $id) {
            throw new \RuntimeException('DNS response ID mismatch');
        }
        $rcode = $h['flags'] & 0x0F;
        if ($rcode === 3) {
            return []; // NXDOMAIN
        }
        if ($rcode !== 0) {
            throw new \RuntimeException("DNS server returned error code $rcode");
        }
        $off = 12;
        for ($i = 0; $i < $h['qd']; $i++) {
            $off = self::skipName($resp, $off) + 4;
        }
        $out = [];
        for ($i = 0; $i < $h['an'] && $off < strlen($resp); $i++) {
            $off = self::skipName($resp, $off);
            $rr = unpack('ntype/nclass/Nttl/nlen', substr($resp, $off, 10));
            $off += 10;
            $data = substr($resp, $off, $rr['len']);
            $off += $rr['len'];
            if ($rr['type'] === $qtype && in_array($rr['len'], [4, 16], true)) {
                $ip = inet_ntop($data);
                if ($ip !== false) {
                    $out[] = $ip;
                }
            }
        }
        return $out;
    }

    private static function skipName(string $buf, int $off): int
    {
        $len = strlen($buf);
        while ($off < $len) {
            $b = ord($buf[$off]);
            if ($b === 0) {
                return $off + 1;
            }
            if (($b & 0xC0) === 0xC0) {
                return $off + 2;
            }
            $off += $b + 1;
        }
        throw new \RuntimeException('Malformed DNS response');
    }
}
